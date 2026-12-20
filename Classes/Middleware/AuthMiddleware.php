<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Middleware;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Rovitch\PagePassword\Event\BeforeAccessIsGrantedEvent;
use Rovitch\PagePassword\Service\AuthService;
use Rovitch\PagePassword\Service\LoginPageService;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly LoggerInterface $logger,
        private readonly SiteFinder $siteFinder,
        private readonly LoginPageService $loginPageService,
        private readonly LanguageServiceFactory $languageServiceFactory,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->logger->debug('Process PagePassword middleware');
        $authService = $this->authService->withRequest($request);

        $hasActiveProtection = $authService->hasActiveProtection();
        $isCurrentPageLoginForm = $authService->isCurrentPageLoginForm();
        $isPageUnlocked = $authService->isAccessGranted();

        $accessGranted = !$hasActiveProtection || $isCurrentPageLoginForm || $isPageUnlocked;

        /** @var BeforeAccessIsGrantedEvent $event */
        $event = $this->eventDispatcher->dispatch(
            new BeforeAccessIsGrantedEvent($accessGranted, $request, $authService),
        );

        $accessGrantedOverride = $event->isAccessGranted();
        if ($accessGranted || $accessGrantedOverride) {
            $this->logger->debug('Access granted, handle request', [
                'accessGranted' => $accessGranted,
                'accessGrantedOverride' => $accessGrantedOverride,
                'hasActiveProtection' => $hasActiveProtection,
                'isCurrentPageLoginForm' => $isCurrentPageLoginForm,
                'isPageUnlocked' => $isPageUnlocked,
            ]);
            return $handler->handle($request);
        }

        $loginPageIssue = $this->loginPageService->findIssue($request->getAttribute('site'));
        if ($loginPageIssue !== null) {
            return $this->createUnavailableResponse($request, $loginPageIssue);
        }

        $requestUri = $request->getUri();
        $redirectUri = (new Uri())
            ->withPath($requestUri->getPath())
            ->withQuery($requestUri->getQuery());

        try {
            $site = $this->siteFinder->getSiteByPageId($authService->getLoginPageId());
            $language = $site->getDefaultLanguage();
        } catch (SiteNotFoundException) {
            /** @var Site $site */
            $site = $request->getAttribute('site');
            $language = $request->getAttribute('language');
        }

        $queryParams = [
            '_language' => $language,
            'tx_pagepassword_form' => [
                'uid' => $request->getAttribute('routing')->getPageId(),
                'language' => $request->getAttribute('language')?->getLanguageId(),
                'redirect_uri' => $redirectUri->__toString(),
            ],
        ];

        try {
            $uri = $site->getRouter()
                ->generateUri($authService->getLoginPageId(), $queryParams, '', RouterInterface::ABSOLUTE_PATH);
        } catch (InvalidRouteArgumentsException $exception) {
            return $this->createUnavailableResponse($request, $exception->getMessage());
        }

        $this->logger->debug('Access denied, redirect to login page {uri}', [
            'uri' => $uri,
            'hasActiveProtection' => $hasActiveProtection,
            'isCurrentPageLoginForm' => $isCurrentPageLoginForm,
            'isPageUnlocked' => $isPageUnlocked,
        ]);

        return new RedirectResponse($uri, 303);
    }

    /**
     * The page stays protected, but there is no usable login page to send the visitor to.
     *
     * The response is self-contained: an error page of the site could be protected as well.
     */
    private function createUnavailableResponse(ServerRequestInterface $request, string $reason): ResponseInterface
    {
        /** @var Site $site */
        $site = $request->getAttribute('site');
        $this->logger->error('Protected page can not be unlocked, the login page of site "{site}" is not usable: {reason}', [
            'site' => $site->getIdentifier(),
            'reason' => $reason,
        ]);

        $language = $request->getAttribute('language');
        $language = $language instanceof SiteLanguage ? $language : $site->getDefaultLanguage();
        $languageService = $this->languageServiceFactory->createFromSiteLanguage($language);
        $languageFile = 'LLL:EXT:page_password/Resources/Private/Language/locallang.xlf:';

        $html = sprintf(
            '<!DOCTYPE html><html lang="%1$s"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>%2$s</title></head><body><main><h1>%2$s</h1><p>%3$s</p></main></body></html>',
            htmlspecialchars($language->getHreflang()),
            htmlspecialchars($languageService->sL($languageFile . 'unavailable.title')),
            htmlspecialchars($languageService->sL($languageFile . 'unavailable.message')),
        );

        return new HtmlResponse($html, 503, ['Cache-Control' => 'private, no-store']);
    }
}

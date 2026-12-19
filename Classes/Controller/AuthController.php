<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;
use Rovitch\PagePassword\RateLimiter\RateLimiterFactory;
use Rovitch\PagePassword\Service\AuthService;
use Rovitch\PagePassword\Utility\RequestUtility;
use Symfony\Component\RateLimiter\LimiterInterface;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\SecurityAspect;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\RateLimiter\RequestRateLimitedException;
use TYPO3\CMS\Core\Security\RequestToken;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\HttpUtility;
use TYPO3\CMS\Core\Utility\IpAnonymizationUtility;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

class AuthController extends ActionController
{
    protected LanguageService $languageService;

    protected string $redirectUri;

    public function __construct(
        private readonly Context $context,
        private readonly LoggerInterface $logger,
        private AuthService $authService,
        private readonly RateLimiterFactory $rateLimiterFactory
    ) {}

    protected function initializeAction(): void
    {
        $this->logger->debug('Init PagePassword action');
        $this->authService = $this->authService->withRequest($this->request);
        $this->redirectUri = $this->getRedirectUri()->__toString();
    }

    public function formAction(): ResponseInterface
    {
        $this->logger->debug('Check if access is already granted and redirect to target page');
        if (!$this->authService->hasActiveProtection() || $this->authService->isAccessGranted()) {
            $this->logger->debug('Access already granted, redirect to target uri {uri}', ['uri' => $this->redirectUri]);
            $response = new RedirectResponse($this->redirectUri);
            throw new PropagateResponseException($response, 303);
        }
        $this->logger->debug('Access not granted, render login form');
        return $this->renderForm();
    }

    /**
     * @return ResponseInterface
     * @throws ExtensionConfigurationExtensionNotConfiguredException
     * @throws ExtensionConfigurationPathDoesNotExistException
     * @throws PropagateResponseException
     */
    public function loginAction(): ResponseInterface
    {
        $securityAspect = SecurityAspect::provideIn($this->context);
        $requestToken = $securityAspect->getReceivedRequestToken();

        if ($requestToken === null || $requestToken === false || $requestToken->scope !== 'auth/login') {
            $this->logger->debug('Missing or invalid request token during login', ['requestToken' => $requestToken]);
            return $this->renderFormWithError(
                LocalizationUtility::translate('form.invalid_token', 'PagePassword'),
            );
        }

        if ($requestToken->getSigningSecretIdentifier() !== null) {
            $securityAspect->getSigningSecretResolver()->revokeIdentifier(
                $requestToken->getSigningSecretIdentifier(),
            );
        }

        try {
            $rateLimiter = $this->ensureLoginRateLimit($this->request);
        } catch (RequestRateLimitedException $e) {
            return $this->renderFormWithError($e->getMessage());
        }

        if ($this->authService->attemptPageUnlock(RequestUtility::extractPassword($this->request))) {
            $this->logger->info('Successful PagePassword unlock on page uid "{uid}" from "{ip}"', [
                'uid' => RequestUtility::extractProtectedPageId($this->request),
                'ip' => $this->getAnonymizedRemoteAddress(),
            ]);
            $rateLimiter->reset();
            $response =  new RedirectResponse($this->redirectUri);
            throw new PropagateResponseException($response, 303);
        }

        return $this->renderFormWithError(
            LocalizationUtility::translate('form.invalid_password', 'PagePassword'),
        );
    }

    protected function renderFormWithError(string $message): ResponseInterface
    {
        $this->logger->warning('PagePassword unlock failed on page uid "{uid}" from "{ip}" with message "{message}"', [
            'uid' => RequestUtility::extractProtectedPageId($this->request),
            'ip' => $this->getAnonymizedRemoteAddress(),
            'message' => $message,
        ]);

        $this->addFlashMessage(
            $message,
            LocalizationUtility::translate('form.error', 'PagePassword'),
            ContextualFeedbackSeverity::ERROR,
        );

        return $this->renderForm();
    }

    protected function renderForm(): ResponseInterface
    {
        $requestToken = RequestToken::create('auth/login');
        $protectedPageId = RequestUtility::extractProtectedPageId($this->request);

        // @extensionScannerIgnoreLine
        $record = $this->request->getAttribute('currentContentObject')->data;

        $this->view->assignMultiple([
            'record' => $record,
            'redirectUri' => $this->redirectUri,
            'protectedPageId' => $protectedPageId,
            'protectedPageLanguageId' => RequestUtility::extractProtectedPageLanguageId($this->request),
            'settings' => $this->settings,
            'requestToken' => $requestToken,
        ]);
        /** @phpstan-ignore method.notFound */
        $this->view->getRenderingContext()->setControllerAction('form');

        return $this->htmlResponse();
    }

    /**
     * Retrieves the redirect URI based on the request parameters. If the provided
     * redirect URI is invalid or does not match the host of the server URI, a fallback
     * URI is returned.
     *
     * @todo see https://github.com/TYPO3/typo3/blob/main/typo3/sysext/felogin/Classes/Validation/RedirectUrlValidator.php
     * for better url validation
     *
     * @return UriInterface The valid redirect URI or a fallback URI.
     */
    protected function getRedirectUri(): UriInterface
    {
        $redirectUri = RequestUtility::extractRedirectUri($this->request);
        return $this->isRelativeUrl($redirectUri) ? new Uri($redirectUri) : new Uri('/');
    }

    protected function isRelativeUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }
        // The request argument exists since TYPO3 v14.3 (deprecated without it), older versions ignore it
        $url = GeneralUtility::sanitizeLocalUrl($url, $this->request);
        if ($url === '') {
            return false;
        }
        $parsedUrl = parse_url($url);
        if ($parsedUrl === false || isset($parsedUrl['scheme']) || isset($parsedUrl['host'])) {
            return false;
        }
        $path = $parsedUrl['path'] ?? '';
        if ($path === '') {
            return false;
        }
        // If the relative URL starts with a slash, it has to be within the current site path
        return $path[0] !== '/' || str_starts_with($path, $this->getNormalizedParams()->getSitePath());
    }

    /**
     * IP addresses are personal data: log them anonymized, according to $GLOBALS['TYPO3_CONF_VARS']['SYS']['ipAnonymization'].
     */
    protected function getAnonymizedRemoteAddress(): string
    {
        return IpAnonymizationUtility::anonymizeIp($this->getNormalizedParams()->getRemoteAddress());
    }

    /**
     * GeneralUtility::getIndpEnv() is deprecated since TYPO3 v14.3, NormalizedParams is available in v12+.
     */
    protected function getNormalizedParams(): NormalizedParams
    {
        $normalizedParams = $this->request->getAttribute('normalizedParams');
        return $normalizedParams instanceof NormalizedParams
            ? $normalizedParams
            : NormalizedParams::createFromRequest($this->request);
    }

    /**
     * @param ServerRequestInterface $request
     * @return LimiterInterface
     * @throws RequestRateLimitedException
     * @throws ExtensionConfigurationExtensionNotConfiguredException
     * @throws ExtensionConfigurationPathDoesNotExistException
     */
    protected function ensureLoginRateLimit(ServerRequestInterface $request): LimiterInterface
    {
        $loginRateLimiter = $this->rateLimiterFactory->createPagePasswordRateLimiter($request);
        $limit = $loginRateLimiter->consume();
        if (!$limit->isAccepted()) {
            $this->logger->debug('PagePassword login request has been rate limited for IP address {ipAddress}', ['ipAddress' => $this->getAnonymizedRemoteAddress()]);
            throw new RequestRateLimitedException(
                HttpUtility::HTTP_STATUS_403,
                LocalizationUtility::translate('form.locked', 'PagePassword'),
                '',
                1773578940
            );
        }
        return $loginRateLimiter;
    }
}

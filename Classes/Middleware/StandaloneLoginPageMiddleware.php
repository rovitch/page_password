<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Middleware;

use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rovitch\PagePassword\Service\LoginPageService;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Displays the login page without the layout of the site, if its login form is set to do so.
 *
 * The page type is switched internally: the URL does not change, and the PAGE object of the site is left alone,
 * whatever the order in which TypoScript is loaded.
 */
class StandaloneLoginPageMiddleware implements MiddlewareInterface
{
    /**
     * Has to match pagepasswordLogin.typeNum in Configuration/TypoScript/setup.typoscript
     */
    public const PAGE_TYPE = '1766237400';

    public function __construct(private readonly LoginPageService $loginPageService) {}

    /**
     * @throws Exception
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $pageArguments = $request->getAttribute('routing');

        if ($site instanceof Site
            && $pageArguments instanceof PageArguments
            && $pageArguments->getPageType() === '0'
            && $this->loginPageService->isLoginPage($site, $pageArguments->getPageId())
            && $this->loginPageService->hasStandaloneForm($pageArguments->getPageId())
        ) {
            $request = $request->withAttribute('routing', new PageArguments(
                $pageArguments->getPageId(),
                self::PAGE_TYPE,
                $pageArguments->getRouteArguments(),
                $pageArguments->getStaticArguments(),
                $pageArguments->getDynamicArguments(),
            ));
        }

        return $handler->handle($request);
    }
}

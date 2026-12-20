<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Framework;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * Creates requests to the backend module for functional tests
 */
trait ModuleRequestTrait
{
    private function createModuleRequest(int $userId): ServerRequestInterface
    {
        if (BackendUtility::getRecord('be_users', $userId) === null) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/be_users.csv');
        }
        $backendUser = $this->setUpBackendUser($userId);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $module = $this->get(ModuleProvider::class)->getModule('web_pagepassword');
        self::assertNotNull($module);

        $request = new ServerRequest('https://localhost/typo3/module/web/page-password', 'GET');
        $request = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request))
            ->withAttribute('module', $module)
            ->withAttribute('route', new Route($module->getPath(), [
                'packageName' => 'rovitch/page-password',
                '_identifier' => 'web_pagepassword',
            ]));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $request;
    }
}

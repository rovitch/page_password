<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Controller\Backend;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Rovitch\PagePassword\Controller\Backend\ProtectedPagesController;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ProtectedPagesController::class)]
final class ProtectedPagesControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['typo3/cms-fluid-styled-content'];

    protected array $testExtensionsToLoad = ['rovitch/page-password'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/page_password/Tests/Functional/Fixtures/Sites/' => 'typo3conf/sites',
    ];

    #[Test]
    public function moduleRendersProtectedPages(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/protected_pages.csv');

        $body = $this->renderModule();

        self::assertStringContainsString('Alpha FR', $body);
        self::assertStringContainsString('/Home/Alpha/', $body);
        self::assertStringContainsString(date('Y', 1700000000), $body);
        self::assertStringContainsString('Unknown', $body);
        self::assertStringContainsString('edit%5Bpages%5D%5B10%5D=edit', $body);
        self::assertStringNotContainsString('Inherits only', $body);
        self::assertStringNotContainsString('secret-hash', $body);
    }

    #[Test]
    public function moduleRendersEmptyState(): void
    {
        self::assertStringContainsString('No protected pages found', $this->renderModule());
    }

    private function renderModule(): string
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/be_users.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $module = $this->get(ModuleProvider::class)->getModule('web_pagepassword', $backendUser);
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

        $response = $this->get(ProtectedPagesController::class)->handleRequest($request);
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }
}

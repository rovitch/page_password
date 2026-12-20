<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Controller\Backend;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Rovitch\PagePassword\Controller\Backend\ProtectedPagesController;
use Rovitch\PagePassword\Service\LoginPageCreator;
use Rovitch\PagePassword\Service\LoginPageService;
use Rovitch\PagePassword\Tests\Functional\Framework\ModuleRequestTrait;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The site "main" has no login page setting
 */
#[CoversClass(ProtectedPagesController::class)]
#[CoversClass(LoginPageCreator::class)]
final class LoginPageCreationTest extends FunctionalTestCase
{
    use ModuleRequestTrait;

    protected array $coreExtensionsToLoad = ['typo3/cms-fluid-styled-content'];

    protected array $testExtensionsToLoad = ['rovitch/page-password'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/page_password/Tests/Functional/Fixtures/SitesWithoutLoginPage/' => 'typo3conf/sites',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/pages_without_protection.csv');
    }

    #[Test]
    public function moduleOffersToCreateMissingLoginPage(): void
    {
        self::assertStringContainsString('Create the login page', $this->renderModule());
    }

    #[Test]
    public function loginPageIsCreatedAndDetected(): void
    {
        self::assertSame(303, $this->createLoginPage('main', 1)->getStatusCode());

        $loginForms = $this->fetchLoginForms();
        self::assertCount(1, $loginForms);
        $page = BackendUtility::getRecord('pages', (int)$loginForms[0]['pid']);
        self::assertNotNull($page);
        self::assertSame('Access to a protected page', $page['title']);
        self::assertSame([1, 0, 1], [(int)$page['pid'], (int)$page['hidden'], (int)$page['nav_hide']]);
        self::assertNotSame('', $page['slug']);

        $loginPageService = $this->get(LoginPageService::class);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('main');
        self::assertSame((int)$page['uid'], $loginPageService->getLoginPageId($site));
        self::assertTrue($loginPageService->hasStandaloneForm((int)$page['uid']));
        $html = $this->renderModule();
        self::assertStringNotContainsString('Create the login page', $html);
        self::assertStringContainsString('To protect a page', $html);

        // Submitting the form twice does not create a second page
        $this->createLoginPage('main', 1);
        self::assertCount(1, $this->fetchLoginForms());
    }

    #[Test]
    public function existingLoginFormsAreListedIfThereAreSeveral(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        foreach ([10, 12] as $pageId) {
            $connection->insert('tt_content', ['pid' => $pageId, 'CType' => 'pagepassword_form']);
        }

        $html = $this->renderModule();

        self::assertStringContainsString('Several pages of site &quot;main&quot; contain the login form', $html);
        self::assertStringContainsString('Alpha [10] – <strong>currently used</strong>', $html);
        self::assertStringContainsString('<li>Inherits only [12]</li>', $html);
    }

    #[Test]
    public function loginPageIsOnlyCreatedByAdministrators(): void
    {
        $html = (string)$this->get(ProtectedPagesController::class)->handleRequest($this->createModuleRequest(3))->getBody();
        self::assertStringNotContainsString('Create the login page', $html);

        $this->createLoginPage('main', 3);

        self::assertSame([], $this->fetchLoginForms());
    }

    #[Test]
    public function loginPageIsNotCreatedForUnknownSite(): void
    {
        $this->createLoginPage('unknown', 1);

        self::assertSame([], $this->fetchLoginForms());
    }

    private function renderModule(): string
    {
        return (string)$this->get(ProtectedPagesController::class)->handleRequest($this->createModuleRequest(1))->getBody();
    }

    private function createLoginPage(string $siteIdentifier, int $userId): ResponseInterface
    {
        $request = $this->createModuleRequest($userId)->withMethod('POST')->withParsedBody(['site' => $siteIdentifier]);

        return $this->get(ProtectedPagesController::class)->createLoginPageAction($request);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchLoginForms(): array
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->select(['*'], 'tt_content', ['CType' => 'pagepassword_form'])
            ->fetchAllAssociative();
    }
}

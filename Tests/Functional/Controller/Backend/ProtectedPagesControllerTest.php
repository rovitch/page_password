<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Controller\Backend;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Rovitch\PagePassword\Controller\Backend\ProtectedPagesController;
use Rovitch\PagePassword\Tests\Functional\Framework\ModuleRequestTrait;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ProtectedPagesController::class)]
final class ProtectedPagesControllerTest extends FunctionalTestCase
{
    use ModuleRequestTrait;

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
        self::assertStringContainsString('Protected subpages: 1', $body);
        self::assertStringContainsString('<li>Inherits only [12]</li>', $body);
        self::assertStringContainsString('No valid password is set', $body);
        self::assertStringContainsString('data-content="All visitors who unlocked &quot;Alpha&quot;', $body);
        self::assertStringContainsString('Only the &quot;French&quot; version of the page is affected', $body);
        // The login page of the test site does not exist in this fixture
        self::assertStringContainsString('does not exist or has been deleted', $body);
        self::assertStringNotContainsString('argon2id', $body);
    }

    #[Test]
    public function moduleRendersEmptyState(): void
    {
        self::assertStringContainsString('No protected pages found', $this->renderModule());
    }

    #[Test]
    public function accessIsRevokedWithoutChangingThePasswordDate(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/protected_pages.csv');

        $response = $this->revoke(10, 1);

        self::assertSame(303, $response->getStatusCode());
        self::assertGreaterThan(1700000000, $this->getPageField(10, 'tx_pagepassword_access_revoked_at'));
        self::assertSame(1700000000, $this->getPageField(10, 'tx_pagepassword_password_changed_at'));
        self::assertSame(0, $this->getPageField(11, 'tx_pagepassword_access_revoked_at'));
    }

    #[Test]
    public function accessIsNotRevokedWithoutEditPermission(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/protected_pages.csv');

        $this->revoke(21, 2);

        self::assertSame(0, $this->getPageField(21, 'tx_pagepassword_access_revoked_at'));
    }

    #[Test]
    public function editorWithEditPermissionCanRevokeAccess(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Database/protected_pages.csv');
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['perms_everybody' => 3], ['sys_language_uid' => 0]);

        $this->revoke(21, 3);

        self::assertGreaterThan(0, $this->getPageField(21, 'tx_pagepassword_access_revoked_at'));
    }

    private function getPageField(int $pageId, string $field): int
    {
        return (int)$this->get(ConnectionPool::class)
            ->getConnectionForTable('pages')
            ->select([$field], 'pages', ['uid' => $pageId])
            ->fetchOne();
    }

    private function revoke(int $pageId, int $userId): ResponseInterface
    {
        $request = $this->createModuleRequest($userId)->withMethod('POST')->withParsedBody(['uid' => (string)$pageId]);

        return $this->get(ProtectedPagesController::class)->revokeAction($request);
    }

    private function renderModule(): string
    {
        $response = $this->get(ProtectedPagesController::class)->handleRequest($this->createModuleRequest(1));
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }
}

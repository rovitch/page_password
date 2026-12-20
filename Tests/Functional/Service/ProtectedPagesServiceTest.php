<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Rovitch\PagePassword\Service\LoginPageService;
use Rovitch\PagePassword\Service\ProtectedPagesService;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Service\FlexFormService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ProtectedPagesService::class)]
final class ProtectedPagesServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['typo3/cms-fluid-styled-content'];

    protected array $testExtensionsToLoad = ['rovitch/page-password'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/page_password/Tests/Functional/Fixtures/Sites/' => 'typo3conf/sites',
    ];

    private ProtectedPagesService $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/protected_pages.csv');
        $this->subject = new ProtectedPagesService(
            $this->get(ConnectionPool::class),
            $this->get(SiteFinder::class),
            new LoginPageService(
                $this->get(LinkService::class),
                $this->get(ConnectionPool::class),
                $this->get(SiteFinder::class),
                $this->get(FlexFormService::class),
            ),
            new PasswordHashFactory(),
        );
    }

    #[Test]
    public function adminSeesAllPagesWithOwnProtection(): void
    {
        $pages = $this->subject->findAccessibleByUser($this->setUpBackendUser(1));

        self::assertSame(
            [10, 11, 13, 22, 21, 23],
            array_map(static fn(array $page): int => (int)$page['record']['uid'], $pages)
        );
    }

    #[Test]
    public function listExposesProtectionDetailsWithoutPasswordHash(): void
    {
        $pages = $this->subject->findAccessibleByUser($this->setUpBackendUser(1));

        self::assertSame('/Home/Alpha/', $pages[0]['path']);
        self::assertTrue($pages[0]['extendToSubpages']);
        self::assertSame(1700000000, $pages[0]['passwordChangedAt']);
        self::assertSame(0, $pages[0]['language']?->getLanguageId());
        self::assertTrue($pages[0]['editable']);

        self::assertFalse($pages[1]['extendToSubpages']);
        self::assertSame(0, $pages[1]['passwordChangedAt']);
        self::assertSame(1, $pages[1]['language']?->getLanguageId());

        foreach ($pages as $page) {
            self::assertArrayNotHasKey('tx_pagepassword_password', $page['record']);
        }
    }

    #[Test]
    public function previewUriMatchesLanguageAndIsOmittedForFolders(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->update('pages', ['slug' => '/alpha'], ['uid' => 10]);
        $connection->update('pages', ['slug' => '/alpha-fr'], ['uid' => 11]);
        $connection->update('pages', ['doktype' => 254], ['uid' => 23]);

        $previewUris = [];
        foreach ($this->subject->findAccessibleByUser($this->setUpBackendUser(1)) as $page) {
            $previewUris[(int)$page['record']['uid']] = $page['previewUri'];
        }

        self::assertStringEndsWith('/alpha', $previewUris[10]);
        self::assertStringEndsWith('/fr/alpha-fr', $previewUris[11]);
        self::assertNotSame('', $previewUris[13], 'hidden page');
        self::assertSame('', $previewUris[23]);
    }

    #[Test]
    public function pagesWithoutUsablePasswordAreReported(): void
    {
        $warnings = [];
        foreach ($this->subject->findAccessibleByUser($this->setUpBackendUser(1)) as $page) {
            $warnings[(int)$page['record']['uid']] = $page['warnings'];
        }

        self::assertSame([], $warnings[10]);
        self::assertSame(['unusablePassword'], $warnings[13], 'empty password');
        self::assertSame(['unusablePassword'], $warnings[23], 'invalid hash');
    }

    #[Test]
    public function protectedLoginPageIsReported(): void
    {
        // Page 4 is the login page of the test site
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', ['uid' => 4], ['uid' => 21]);

        $pages = $this->subject->findAccessibleByUser($this->setUpBackendUser(1));
        $loginPage = array_values(array_filter($pages, static fn(array $page): bool => (int)$page['record']['uid'] === 4));

        self::assertSame(['isLoginPage'], $loginPage[0]['warnings']);
    }

    #[Test]
    public function editorOnlySeesReadablePagesWithinMountPoints(): void
    {
        $pages = $this->subject->findAccessibleByUser($this->setUpBackendUser(2));

        self::assertCount(1, $pages);
        self::assertSame(21, (int)$pages[0]['record']['uid']);
        self::assertFalse($pages[0]['editable']);
    }
}

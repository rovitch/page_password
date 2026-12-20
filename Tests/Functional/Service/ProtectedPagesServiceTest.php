<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Rovitch\PagePassword\Service\ProtectedPagesService;
use TYPO3\CMS\Core\Database\ConnectionPool;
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
        $this->subject = new ProtectedPagesService($this->get(ConnectionPool::class), $this->get(SiteFinder::class));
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
    public function editorOnlySeesReadablePagesWithinMountPoints(): void
    {
        $pages = $this->subject->findAccessibleByUser($this->setUpBackendUser(2));

        self::assertCount(1, $pages);
        self::assertSame(21, (int)$pages[0]['record']['uid']);
        self::assertFalse($pages[0]['editable']);
    }
}

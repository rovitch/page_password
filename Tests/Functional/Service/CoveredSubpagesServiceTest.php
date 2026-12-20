<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Rovitch\PagePassword\Service\CoveredSubpagesService;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(CoveredSubpagesService::class)]
final class CoveredSubpagesServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['typo3/cms-fluid-styled-content'];

    protected array $testExtensionsToLoad = ['rovitch/page-password'];

    #[Test]
    public function subpagesAreAssignedToTheClosestExtendedProtection(): void
    {
        self::assertSame(
            [
                10 => [12, 14, 16, 18, 21],
                11 => [13],
                19 => [20],
            ],
            $this->findCoveredSubpageIds(1)
        );
    }

    #[Test]
    public function editorOnlySeesReadableSubpages(): void
    {
        self::assertSame([12, 14, 16, 18], $this->findCoveredSubpageIds(3)[10]);
    }

    /**
     * @return array<int, list<int>>
     */
    private function findCoveredSubpageIds(int $userId): array
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/covered_subpages.csv');
        $user = $this->setUpBackendUser($userId);

        $protectedRecords = array_map(
            static fn(int $pageId): array => BackendUtility::getRecord('pages', $pageId),
            [10, 11, 17, 19, 22]
        );
        $coveredSubpages = (new CoveredSubpagesService($this->get(ConnectionPool::class)))
            ->findReadableByUser($protectedRecords, $user);

        return array_map(
            static fn(array $pages): array => array_map(static fn(array $page): int => (int)$page['uid'], $pages),
            $coveredSubpages
        );
    }
}

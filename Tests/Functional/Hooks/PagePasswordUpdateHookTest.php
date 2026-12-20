<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Hooks;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Rovitch\PagePassword\Hooks\PagePasswordUpdateHook;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(PagePasswordUpdateHook::class)]
final class PagePasswordUpdateHookTest extends FunctionalTestCase
{
    private const REVOKED_AT = 1750000000;

    protected array $coreExtensionsToLoad = ['typo3/cms-fluid-styled-content'];

    protected array $testExtensionsToLoad = ['rovitch/page-password'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/be_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/protected_pages.csv');
        $this->get(ConnectionPool::class)
            ->getConnectionForTable('pages')
            ->update('pages', ['tx_pagepassword_access_revoked_at' => self::REVOKED_AT], ['uid' => 10]);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
    }

    #[Test]
    public function passwordChangeResetsRevocation(): void
    {
        $page = $this->updatePage(['tx_pagepassword_password' => 'new-Password-1!']);

        self::assertSame(0, (int)$page['tx_pagepassword_access_revoked_at']);
        self::assertGreaterThan(self::REVOKED_AT, (int)$page['tx_pagepassword_password_changed_at']);
    }

    #[Test]
    public function otherChangesKeepRevocation(): void
    {
        $page = $this->updatePage(['title' => 'New title']);

        self::assertSame('New title', $page['title']);
        self::assertSame(self::REVOKED_AT, (int)$page['tx_pagepassword_access_revoked_at']);
        self::assertSame(1700000000, (int)$page['tx_pagepassword_password_changed_at']);
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private function updatePage(array $fields): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => [10 => $fields]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        return $this->get(ConnectionPool::class)
            ->getConnectionForTable('pages')
            ->select(['*'], 'pages', ['uid' => 10])
            ->fetchAssociative();
    }
}

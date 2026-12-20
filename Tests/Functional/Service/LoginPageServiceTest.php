<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Rovitch\PagePassword\Service\LoginPageService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(LoginPageService::class)]
final class LoginPageServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['typo3/cms-fluid-styled-content'];

    protected array $testExtensionsToLoad = ['rovitch/page-password'];

    /**
     * @return array<string, array{string|null, array<string, int>, string|null}>
     */
    public static function loginPageProvider(): array
    {
        return [
            'valid' => ['t3://page?uid=4', [], null],
            'setting is missing' => [null, [], LoginPageService::ISSUE_NOT_CONFIGURED],
            'setting is empty' => ['', [], LoginPageService::ISSUE_NOT_CONFIGURED],
            'setting is not a page link' => ['https://example.com/', [], LoginPageService::ISSUE_NOT_CONFIGURED],
            'unknown page' => ['t3://page?uid=999', [], LoginPageService::ISSUE_NOT_FOUND],
            'deleted page' => ['t3://page?uid=4', ['deleted' => 1], LoginPageService::ISSUE_NOT_FOUND],
            'hidden page' => ['t3://page?uid=4', ['hidden' => 1], LoginPageService::ISSUE_NOT_VISIBLE],
            'not yet published' => ['t3://page?uid=4', ['starttime' => 4000000000], LoginPageService::ISSUE_NOT_VISIBLE],
            'expired page' => ['t3://page?uid=4', ['endtime' => 1000], LoginPageService::ISSUE_NOT_VISIBLE],
        ];
    }

    /**
     * @param array<string, int> $pageFields
     */
    #[Test]
    #[DataProvider('loginPageProvider')]
    public function issueIsDetected(?string $link, array $pageFields, ?string $expectedIssue): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/pages.csv');
        if ($pageFields !== []) {
            $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', $pageFields, ['uid' => 4]);
        }
        $site = new Site('main', 1, $link === null ? [] : ['pagepassword_default_login_page' => $link]);

        self::assertSame($expectedIssue, (new LoginPageService($this->get(LinkService::class)))->findIssue($site));
    }
}

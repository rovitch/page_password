<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Rovitch\PagePassword\Service\LoginPageService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Service\FlexFormService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(LoginPageService::class)]
final class LoginPageServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['typo3/cms-fluid-styled-content'];

    protected array $testExtensionsToLoad = ['rovitch/page-password'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/page_password/Tests/Functional/Fixtures/Sites/' => 'typo3conf/sites',
    ];

    /**
     * @return array<string, array{string|null, array<string, int>, string|null}>
     */
    public static function loginPageProvider(): array
    {
        return [
            'valid' => ['t3://page?uid=4', [], null],
            'setting is missing' => [null, [], LoginPageService::ISSUE_NOT_CONFIGURED],
            'setting is empty' => ['', [], LoginPageService::ISSUE_NOT_CONFIGURED],
            'setting is not a page link' => ['https://example.com/', [], LoginPageService::ISSUE_INVALID_LINK],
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

        self::assertSame($expectedIssue, $this->createSubject()->findIssue($site));
    }

    #[Test]
    public function pageWithLoginFormIsDetectedWithoutSetting(): void
    {
        $this->importLoginForm();
        $site = new Site('default', 1, []);

        self::assertSame(4, $this->createSubject()->getLoginPageId($site));
        self::assertNull($this->createSubject()->findIssue($site));
        self::assertTrue($this->createSubject()->isLoginPage($site, 4));
        self::assertFalse($this->createSubject()->isLoginPage($site, 2));
        self::assertFalse($this->createSubject()->hasStandaloneForm(4));
    }

    /**
     * @return array<string, array{string, int, array<string, int|string>}>
     */
    public static function unusableLoginFormProvider(): array
    {
        return [
            'hidden page' => ['pages', 4, ['hidden' => 1]],
            'expired page' => ['pages', 4, ['endtime' => 1000]],
            'page for logged in users' => ['pages', 4, ['fe_group' => '-2']],
            'folder' => ['pages', 4, ['doktype' => 254]],
            'shortcut' => ['pages', 4, ['doktype' => 4]],
            'page outside of the site' => ['pages', 4, ['pid' => 0]],
            'hidden form' => ['tt_content', 2, ['hidden' => 1]],
            'deleted form' => ['tt_content', 2, ['deleted' => 1]],
            'form in a translation only' => ['tt_content', 2, ['sys_language_uid' => 1]],
        ];
    }

    /**
     * @param array<string, int|string> $fields
     */
    #[Test]
    #[DataProvider('unusableLoginFormProvider')]
    public function unusableLoginFormIsNotDetected(string $table, int $uid, array $fields): void
    {
        $this->importLoginForm();
        $this->get(ConnectionPool::class)->getConnectionForTable($table)->update($table, $fields, ['uid' => $uid]);

        self::assertSame(
            LoginPageService::ISSUE_NOT_CONFIGURED,
            $this->createSubject()->findIssue(new Site('default', 1, []))
        );
    }

    #[Test]
    public function additionalLoginFormDoesNotExposeItsPage(): void
    {
        $this->importLoginForm();
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->insert('tt_content', ['pid' => 9, 'CType' => 'pagepassword_form']);
        $site = new Site('default', 1, []);

        self::assertSame([4, 9], array_column($this->createSubject()->findDetectedPages($site), 'uid'));
        self::assertTrue($this->createSubject()->isLoginPage($site, 4));
        // Only the login page is accessible without password
        self::assertFalse($this->createSubject()->isLoginPage($site, 9));
    }

    #[Test]
    public function settingTakesPrecedenceOverDetection(): void
    {
        $this->importLoginForm();
        $site = new Site('default', 1, ['pagepassword_default_login_page' => 't3://page?uid=9']);

        self::assertSame(9, $this->createSubject()->getLoginPageId($site));
        self::assertFalse($this->createSubject()->isLoginPage($site, 4));
    }

    private function importLoginForm(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/tt_content.csv');
    }

    private function createSubject(): LoginPageService
    {
        return new LoginPageService(
            $this->get(LinkService::class),
            $this->get(ConnectionPool::class),
            $this->get(SiteFinder::class),
            $this->get(FlexFormService::class),
        );
    }
}

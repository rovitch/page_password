<?php

namespace Rovitch\PagePassword\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Rovitch\PagePassword\Service\AuthService;
use Rovitch\PagePassword\Service\LoginPageService;
use TYPO3\CMS\Core\Crypto\PasswordHashing\InvalidPasswordHashException;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Service\FlexFormService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class AuthServiceTest extends UnitTestCase
{
    use ProphecyTrait;

    protected LoggerInterface $logger;

    protected function setUp(): void
    {
        parent::setUp();

        $linkService = $this->createMock(LinkService::class);
        $linkService->method('resolve')->willReturn(['pageuid' => 123]);
        GeneralUtility::setSingletonInstance(LinkService::class, $linkService);

        $this->logger = new class () implements LoggerInterface {
            use LoggerTrait;
            public function log($level, string|\Stringable $message, array $context = []): void {}
        };
    }

    /**
     * @return array<string, array<array<int, array<string|int>>>>
     */
    public static function pageAuthenticationStatusProvider(): array
    {
        return [
            'authenticated user accessing protected page' => [
                [
                    [
                        'uid' => 1,
                        'tx_pagepassword_enable' => 1,
                        'tx_pagepassword_password_changed_at' => time(),
                    ],
                ],
                true,
            ],
            'access unlocked after revocation' => [
                [
                    [
                        'uid' => 1,
                        'tx_pagepassword_enable' => 1,
                        'tx_pagepassword_password_changed_at' => time(),
                        'tx_pagepassword_access_revoked_at' => time(),
                    ],
                ],
                true,
            ],
            'unauthenticated user accessing protected page' => [
                [
                    [
                        'uid' => 2,
                        'tx_pagepassword_enable' => 1,
                        'tx_pagepassword_password_changed_at' => time(),
                    ],
                ],
                false,
            ],
            'authenticated user accessing page with parent protection' => [
                [
                    [
                        'uid' => 4,
                        'tx_pagepassword_enable' => 0,
                        'tx_pagepassword_extend_to_subpages' => 0,
                    ],
                    [
                        'uid' => 3,
                        'tx_pagepassword_enable' => 1,
                        'tx_pagepassword_extend_to_subpages' => 1,
                        'tx_pagepassword_password_changed_at' => time(),
                    ],
                ],
                true,
            ],
            'unauthenticated user accessing translated protected page' => [
                [
                    [
                        'uid' => 5,
                        '_LOCALIZED_UID' => 6,
                        'tx_pagepassword_enable' => 1,
                    ],
                ],
                false,
            ],
            'authenticated user accessing translated protected page' => [
                [
                    [
                        'uid' => 7,
                        '_LOCALIZED_UID' => 8,
                        'tx_pagepassword_enable' => 1,
                    ],
                ],
                true,
            ],
            'unauthenticated user accessing protected page with translated parent' => [
                [
                    [
                        'uid' => 11,
                        '_LOCALIZED_UID' => 12,
                        'tx_pagepassword_enable' => 0,
                        'tx_pagepassword_extend_to_subpages' => 0,
                    ],
                    [
                        'uid' => 9,
                        '_LOCALIZED_UID' => 10,
                        'tx_pagepassword_enable' => 1,
                        'tx_pagepassword_extend_to_subpages' => 1,
                        'tx_pagepassword_password_changed_at' => time(),
                    ],
                ],
                false,
            ],
            'authenticated user accessing translated page with protection' => [
                [
                    [
                        'uid' => 13,
                        '_LOCALIZED_UID' => 14,
                        'tx_pagepassword_enable' => 1,
                        'tx_pagepassword_extend_to_subpages' => 0,
                        'tx_pagepassword_password_changed_at' => time(),
                    ],
                ],
                true,
            ],
        ];
    }

    /**
     * @param array<int, array<int|string>> $pageHierarchy
     * @param bool $expectedAuthStatus
     * @throws Exception|\Doctrine\DBAL\Exception
     */
    #[Test]
    #[DataProvider('pageAuthenticationStatusProvider')]
    public function testUserAuthenticationStatus(array $pageHierarchy, bool $expectedAuthStatus): void
    {
        $this->resetSingletonInstances = true;

        $request = $this->createTestRequest();
        $frontendUser = $this->prophesize(FrontendUserAuthentication::class);
        $frontendUser->getSessionData('tx_pagepassword_unlocked_pages')
            ->shouldBeCalled()
            ->willReturn(
                [
                    [
                        'uid' => 1,
                        'timestamp' => time() + 60,
                    ],
                    [
                        'uid' => 3,
                        'timestamp' => time() + 60,
                    ],
                    [
                        'uid' => 8,
                        'timestamp' => time() + 60,
                    ],
                    [
                        'uid' => 9,
                        'timestamp' => time() + 60,
                    ],
                    [
                        'uid' => 14,
                        'timestamp' => time() + 60,
                    ],
                ],
            );

        $request = $request->withAttribute('frontend.user', $frontendUser->reveal());

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn($pageHierarchy);

        $authService = GeneralUtility::makeInstance(
            AuthService::class,
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        );
        $authService->setRootlineUtility($rootlineUtility);
        $authService = $authService->withRequest($request);
        $authStatus = $authService->isAccessGranted();

        self::assertEquals($expectedAuthStatus, $authStatus);
    }

    /**
     * @return array<string, array<array<int, array<string|int>>>>
     * @throws InvalidPasswordHashException
     */
    public static function pageUnlockScenarioProvider(): array
    {
        $passwordHashFactory = GeneralUtility::makeInstance(PasswordHashFactory::class);
        $hashInstance = $passwordHashFactory->getDefaultHashInstance('BE');
        $hashedPassword = $hashInstance->getHashedPassword('test');

        return [
            'unlocking directly protected page' => [
                [
                    [
                        'uid' => 1,
                        'tx_pagepassword_enable' => 1,
                        'tx_pagepassword_extend_to_subpages' => 0,
                        'tx_pagepassword_password' => $hashedPassword,
                    ],
                ],
            ],
            'unlocking page with inherited protection' => [
                [
                    [
                        'uid' => 2,
                        'tx_pagepassword_enable' => 0,
                        'tx_pagepassword_extend_to_subpages' => 0,
                    ],
                    [
                        'uid' => 1,
                        'tx_pagepassword_enable' => 1,
                        'tx_pagepassword_extend_to_subpages' => 1,
                        'tx_pagepassword_password' => $hashedPassword,
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<int, array<int|string>> $pageHierarchy
     * @throws Exception
     * @throws \Doctrine\DBAL\Exception
     */
    #[Test]
    #[DataProvider('pageUnlockScenarioProvider')]
    public function testUnlockPageWithValidPassword(array $pageHierarchy): void
    {
        $this->resetSingletonInstances = true;

        $request = $this->createTestRequest();

        $frontendUser = $this->prophesize(FrontendUserAuthentication::class);
        $frontendUser->getSessionData('tx_pagepassword_unlocked_pages')->shouldBeCalled();
        //$frontendUser->setAndSaveSessionData('tx_pagepassword_unlocked_pages', [['timestamp' => Argument::type('integer'), 'uid' => 1]])->shouldBeCalled();
        $frontendUser->setAndSaveSessionData('tx_pagepassword_unlocked_pages', Argument::type('array'))->shouldBeCalled();

        $request = $request->withAttribute('frontend.user', $frontendUser->reveal());

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn($pageHierarchy);

        $authService = GeneralUtility::makeInstance(
            AuthService::class,
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        );
        $authService->setRootlineUtility($rootlineUtility);
        $authService = $authService->withRequest($request);
        $unlockSuccessful = $authService->attemptPageUnlock('test');

        self::assertTrue($unlockSuccessful, 'Page should be unlocked with valid password');
    }

    #[Test]
    public function testUnlockFailsWithInvalidHash(): void
    {
        $this->resetSingletonInstances = true;

        $pageWithInvalidHash = [
            [
                'uid' => 1,
                'tx_pagepassword_enable' => 1,
                'tx_pagepassword_extend_to_subpages' => 0,
                'tx_pagepassword_password' => 'invalidHash',
            ],
        ];

        $request = $this->createTestRequest();

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn($pageWithInvalidHash);

        $authService = GeneralUtility::makeInstance(
            AuthService::class,
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        );
        $authService->setRootlineUtility($rootlineUtility);
        $authService = $authService->withRequest($request);
        $unlockResult = $authService->attemptPageUnlock('test');

        self::assertFalse($unlockResult, 'Page unlock should fail with invalid password hash');
    }

    #[Test]
    public function testIdentifySpecialPageTypes(): void
    {
        $this->resetSingletonInstances = true;

        $request = $this->createTestRequest('0', 123);

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn([]);

        $authService = GeneralUtility::makeInstance(
            AuthService::class,
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        );
        $authService->setRootlineUtility($rootlineUtility);
        $authService = $authService->withRequest($request);
        $isSpecialPage = $authService->isCurrentPageLoginForm();

        self::assertTrue($isSpecialPage, 'Should identify login/form page correctly');
    }

    #[Test]
    public function testLoginPageIdReturnCorrectValue(): void
    {
        $this->resetSingletonInstances = true;

        $request = $this->createTestRequest();

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn([]);

        $authService = GeneralUtility::makeInstance(
            AuthService::class,
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        );
        $authService->setRootlineUtility($rootlineUtility);
        $authService = $authService->withRequest($request);
        $loginPageId = $authService->getLoginPageId();

        self::assertEquals(123, $loginPageId, 'Should identify login page id correctly');
    }

    #[Test]
    public function testActiveProtection(): void
    {
        $this->resetSingletonInstances = true;

        $request = $this->createTestRequest();

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn([
            [
                'uid' => 1,
                'tx_pagepassword_enable' => 1,
            ],
        ]);

        $authService = GeneralUtility::makeInstance(
            AuthService::class,
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        );
        $authService->setRootlineUtility($rootlineUtility);
        $authService = $authService->withRequest($request);
        $hasActiveProtection = $authService->hasActiveProtection();

        self::assertTrue($hasActiveProtection, 'Protection should be active on page');
    }

    /**
     * @return array<string, array{int, array<string, string>, int, ?int}>
     */
    public static function protectedPageParameterProvider(): array
    {
        return [
            'uid parameter is ignored on a regular page' => [1, ['uid' => '99'], 1, null],
            'uid and language parameters are ignored on a regular page' => [1, ['uid' => '99', 'language' => '0'], 1, null],
            'uid parameter is used on the login page' => [123, ['uid' => '99'], 99, null],
            'uid and language parameters are used on the login page' => [123, ['uid' => '99', 'language' => '1'], 99, 1],
            'invalid uid parameter is ignored on the login page' => [123, ['uid' => 'abc'], 123, null],
        ];
    }

    /**
     * The rootline is resolved for the current page, form parameters are only used on the login page.
     *
     * @param array<string, string> $formParameters
     */
    #[Test]
    #[DataProvider('protectedPageParameterProvider')]
    public function testRootlineIsResolvedForTrustedPageOnly(int $currentPageId, array $formParameters, int $expectedRootlinePageId, ?int $expectedLanguageId): void
    {
        $this->resetSingletonInstances = true;

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn([]);

        $authService = new class (
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        ) extends AuthService {
            public ?int $requestedRootlinePageId = null;
            public ?int $requestedRootlineLanguageId = null;

            protected function getRootlineUtility(int $pageId, ?int $languageId = null): RootlineUtility
            {
                $this->requestedRootlinePageId = $pageId;
                $this->requestedRootlineLanguageId = $languageId;
                return parent::getRootlineUtility($pageId, $languageId);
            }
        };
        $authService->setRootlineUtility($rootlineUtility);

        foreach (['body', 'query'] as $source) {
            $request = $this->createTestRequest('0', $currentPageId);
            $request = $source === 'body'
                ? $request->withParsedBody(['tx_pagepassword_form' => $formParameters])
                : $request->withQueryParams(['tx_pagepassword_form' => $formParameters]);

            $requestAwareService = $authService->withRequest($request);

            self::assertSame($expectedRootlinePageId, $requestAwareService->requestedRootlinePageId, 'Rootline page id (' . $source . ')');
            self::assertSame($expectedLanguageId, $requestAwareService->requestedRootlineLanguageId, 'Rootline language id (' . $source . ')');
        }
    }

    #[Test]
    public function testWithRequestReturnsANewInstance(): void
    {
        $this->resetSingletonInstances = true;

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn([]);

        $authService = GeneralUtility::makeInstance(
            AuthService::class,
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        );
        $authService->setRootlineUtility($rootlineUtility);

        self::assertNotSame($authService, $authService->withRequest($this->createTestRequest()));
    }

    #[Test]
    public function testUnlockFailsWithoutProtectedPage(): void
    {
        $this->resetSingletonInstances = true;

        $rootlineUtility = $this->createMock(RootlineUtility::class);
        $rootlineUtility->method('get')->willReturn([['uid' => 1, 'tx_pagepassword_enable' => 0]]);

        $authService = GeneralUtility::makeInstance(
            AuthService::class,
            $this->createLoginPageService(),
            $this->logger,
            $this->createMock(SiteFinder::class)
        );
        $authService->setRootlineUtility($rootlineUtility);
        $authService = $authService->withRequest($this->createTestRequest());

        self::assertFalse($authService->attemptPageUnlock('test'));
    }

    private function createLoginPageService(): LoginPageService
    {
        return new LoginPageService(
            GeneralUtility::makeInstance(LinkService::class),
            $this->createMock(ConnectionPool::class),
            $this->createMock(SiteFinder::class),
            $this->createMock(FlexFormService::class),
        );
    }

    private function createTestRequest(string $pageType = '0', int $pageId = 1): ServerRequestInterface
    {
        $frontendUser = $this->createMock(FrontendUserAuthentication::class);
        $pageArguments = new PageArguments($pageId, $pageType, []);

        $request = new ServerRequest('https://example.com/');
        $site = $this->createMock(\TYPO3\CMS\Core\Site\Entity\Site::class);
        $siteRouter = $this->createMock(\TYPO3\CMS\Core\Routing\PageRouter::class);
        $site->method('getRouter')->willReturn($siteRouter);
        $site->method('getConfiguration')->willReturn(['pagepassword_default_login_page' => 't3://page?uid=123']);

        return $request->withAttribute('routing', $pageArguments)
            ->withAttribute('frontend.user', $frontendUser)
            ->withAttribute('site', $site);
    }
}

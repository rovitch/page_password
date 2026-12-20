<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Functional\Controller;

use GuzzleHttp\Cookie\SetCookie;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Rovitch\PagePassword\Controller\AuthController;
use Rovitch\PagePassword\Tests\Functional\Framework\FormHandling\FormDataFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(AuthController::class)]
final class AuthControllerTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'typo3/cms-fluid',
        'typo3/cms-extbase',
        'typo3/cms-frontend',
        'typo3/cms-fluid-styled-content',
    ];

    protected array $testExtensionsToLoad = ['rovitch/page-password'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/page_password/Tests/Functional/Fixtures/Sites/' => 'typo3conf/sites',
    ];

    /**
     * @return array<string, list<array<string, int|string>>>
     */
    public static function protectedPagesProvider(): array
    {
        return [
            'page has protection enabled' => [
                [
                    'uid' => 2,
                    'slug' => '/protected-page',
                ],
            ],
            'page inherit protection' => [
                [
                    'uid' => 3,
                    'slug' => '/subpage-inherit-protection',
                ],
            ],
            '[fr] page has protection enabled' => [
                [
                    'uid' => 2,
                    'slug' => '/fr/page-protegee',
                ],
            ],
            '[fr] page inherit protection' => [
                [
                    'uid' => 3,
                    'slug' => '/fr/sous-page-protege-herite-de-la-protection',
                ],
            ],
        ];
    }

    /**
     * @return array<string, list<array<string, int|string>>>
     */
    public static function translatedProtectedPagesProvider(): array
    {
        return [
            '[fr] page has protection enabled' => [
                [
                    'uid' => 2,
                    'slug' => '/fr/page-protegee',
                    'orig_slug' => '/protected-page',
                ],
            ],
            '[fr] page inherit protection' => [
                [
                    'uid' => 3,
                    'slug' => '/fr/sous-page-protege-herite-de-la-protection',
                    'orig_slug' => '/subpage-inherit-protection',
                ],
            ],
        ];
    }

    #[Test]
    public function pageIsNotProtected(): void
    {
        $request = new InternalRequest('/');
        $html = (string)$this->executeFrontendSubRequest($request)->getBody();
        self::assertStringContainsString('Home page not protected', $html);
    }

    /**
     * @param array<string, string|int> $page
     */
    #[Test]
    #[DataProvider('protectedPagesProvider')]
    public function protectedPageRedirectToLoginForm(array $page): void
    {
        $request = new InternalRequest($page['slug']);
        $response = $this->executeFrontendSubRequest($request);

        self::assertInstanceOf(RedirectResponse::class, $response);

        $location = $response->getHeader('Location')[0];
        $expectedQueryParameters = [
            [
                'tx_pagepassword_form' => [
                    'uid' => $page['uid'],
                ],
            ],
            [
                'tx_pagepassword_form' => [
                    'redirect_uri' => $page['slug'],
                ],
            ],
        ];

        foreach ($expectedQueryParameters as $params) {
            self::assertStringContainsString(http_build_query($params), $location);
        }
    }

    /**
     * @param array<string, string|int> $page
     */
    #[Test]
    #[DataProvider('translatedProtectedPagesProvider')]
    public function translatedProtectedPageWithUnlockedParentRedirectToLoginForm(array $page): void
    {
        // Login to the main language page
        $request = new InternalRequest($page['orig_slug']);
        $response = $this->executeFrontendSubRequest($request, null, true);
        $html = (string)$response->getBody();
        $nonceCookie = $this->extractCookieFromResponse($response, 'typo3nonce');

        $formData = (new FormDataFactory())->fromHtmlMarkupAndXpath($html);
        $postRequest = $formData
            ->with('tx_pagepassword_form.password', 'valid_password')
            ->toPostRequest($request->withUri(new Uri('/login'))->withCookieParams([$nonceCookie->getName() => $nonceCookie->getValue()]));

        $response = $this->executeFrontendSubRequest($postRequest);
        $feTypoUserCookie = $this->extractCookieFromResponse($response, 'fe_typo_user');

        // Fetch translated page with cookie from the main language unlocked page
        $request = (new InternalRequest($page['slug']))->withCookieParams([$feTypoUserCookie->getName() => $feTypoUserCookie->getValue()]);
        $response = $this->executeFrontendSubRequest($request);

        self::assertInstanceOf(RedirectResponse::class, $response);
    }

    /**
     * @param array<string, string|int> $page
     */
    #[Test]
    #[DataProvider('protectedPagesProvider')]
    public function loginActionWithValidPasswordRedirectsToTargetPage(array $page): void
    {
        $request = new InternalRequest($page['slug']);
        $response = $this->executeFrontendSubRequest($request, null, true);
        $html = (string)$response->getBody();
        $nonceCookie = $this->extractCookieFromResponse($response, 'typo3nonce');

        $formData = (new FormDataFactory())->fromHtmlMarkupAndXpath($html);
        $postRequest = $formData
            ->with('tx_pagepassword_form.password', 'valid_password')
            ->toPostRequest($request->withUri(new Uri('/login'))->withCookieParams([$nonceCookie->getName() => $nonceCookie->getValue()]));

        $response = $this->executeFrontendSubRequest($postRequest);
        $location = $response->getHeader('Location')[0];
        self::assertStringContainsString($page['slug'], $location);
    }

    /**
     * @param array<string, string|int> $page
     */
    #[Test]
    #[DataProvider('translatedProtectedPagesProvider')]
    public function translatedProtectedPageIsAccessibleAfterLogin(array $page): void
    {
        $feTypoUserCookie = $this->loginWithValidPassword($page['slug']);

        $request = (new InternalRequest($page['slug']))->withCookieParams([$feTypoUserCookie->getName() => $feTypoUserCookie->getValue()]);
        $response = $this->executeFrontendSubRequest($request);

        self::assertNotInstanceOf(RedirectResponse::class, $response);
        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function unlockedPageRequiresPasswordAgainAfterRevocation(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/be_users.csv');
        $cookie = $this->loginWithValidPassword('/protected-page');
        // The subpage inherits the protection: its cached rootline has to be renewed as well
        foreach (['/protected-page', '/subpage-inherit-protection'] as $slug) {
            $request = (new InternalRequest($slug))->withCookieParams([$cookie->getName() => $cookie->getValue()]);
            self::assertSame(200, $this->executeFrontendSubRequest($request)->getStatusCode());
        }

        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => [2 => ['tx_pagepassword_access_revoked_at' => time()]]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        foreach (['/protected-page', '/subpage-inherit-protection'] as $slug) {
            $request = (new InternalRequest($slug))->withCookieParams([$cookie->getName() => $cookie->getValue()]);
            self::assertSame(303, $this->executeFrontendSubRequest($request)->getStatusCode());
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function unusableLoginPageProvider(): array
    {
        return [
            'hidden login page' => [['hidden' => 1], '/protected-page', 'temporarily unavailable'],
            'deleted login page' => [['deleted' => 1], '/subpage-inherit-protection', 'temporarily unavailable'],
            'message in the language of the page' => [['hidden' => 1], '/fr/page-protegee', 'Page protégée'],
        ];
    }

    /**
     * @param array<string, mixed> $loginPageFields
     */
    #[Test]
    #[DataProvider('unusableLoginPageProvider')]
    public function protectedPageStaysClosedWithoutUsableLoginPage(array $loginPageFields, string $slug, string $message): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('pages')->update('pages', $loginPageFields, ['uid' => 4]);

        $response = $this->executeFrontendSubRequest(new InternalRequest($slug));

        self::assertSame(503, $response->getStatusCode());
        self::assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringContainsString($message, (string)$response->getBody());
    }

    #[Test]
    public function loginFormIsDisplayedInTheLayoutOfTheSiteByDefault(): void
    {
        $html = (string)$this->executeFrontendSubRequest(new InternalRequest('/protected-page'), null, true)->getBody();

        self::assertStringContainsString('Site header', $html);
        self::assertStringNotContainsString('reset.min.css', $html);
    }

    #[Test]
    public function standaloneLoginFormUnlocksThePage(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        $flexForm = (string)$connection->select(['pi_flexform'], 'tt_content', ['uid' => 2])->fetchOne();
        $standalone = '<field index="settings.standalone"><value index="vDEF">1</value></field>';
        $connection->update(
            'tt_content',
            ['pi_flexform' => str_replace('<language index="lDEF">', '<language index="lDEF">' . $standalone, $flexForm)],
            ['uid' => 2]
        );

        $html = (string)$this->executeFrontendSubRequest(new InternalRequest('/protected-page'), null, true)->getBody();
        self::assertStringNotContainsString('Site header', $html);
        self::assertStringContainsString('reset.min.css', $html);
        self::assertStringContainsString('pagePassword.addCustomStyles(`#db5151`, `#e79b32`);', $html);
        self::assertStringContainsString('/user_upload/your_logo_light.png', $html);
        self::assertStringNotContainsString('type=1766237400', $html);

        // Other pages keep the layout of the site
        self::assertStringContainsString(
            'Site header',
            (string)$this->executeFrontendSubRequest(new InternalRequest('/'))->getBody()
        );

        $cookie = $this->loginWithValidPassword('/protected-page');
        $request = (new InternalRequest('/protected-page'))->withCookieParams([$cookie->getName() => $cookie->getValue()]);
        self::assertSame(200, $this->executeFrontendSubRequest($request)->getStatusCode());
    }

    #[Test]
    public function pageProtectedInTranslationOnlyShowsLoginForm(): void
    {
        $request = new InternalRequest('/fr/protegee-seulement-en-traduction');
        $html = (string)$this->executeFrontendSubRequest($request, null, true)->getBody();

        self::assertStringContainsString('name="tx_pagepassword_form[__referrer][@action]" value="form"', $html);
        self::assertStringContainsString('name="tx_pagepassword_form[language]" value="1"', $html);
    }

    #[Test]
    public function pageProtectedInTranslationOnlyIsAccessibleAfterLogin(): void
    {
        $slug = '/fr/protegee-seulement-en-traduction';
        $feTypoUserCookie = $this->loginWithValidPassword($slug);

        $request = (new InternalRequest($slug))->withCookieParams([$feTypoUserCookie->getName() => $feTypoUserCookie->getValue()]);
        $response = $this->executeFrontendSubRequest($request);

        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * @param array<string, string|int> $page
     */
    #[Test]
    #[DataProvider('protectedPagesProvider')]
    public function loginActionWithInvalidPasswordShowFormWithError(array $page): void
    {
        $request = new InternalRequest($page['slug']);
        $response = $this->executeFrontendSubRequest($request, null, true);
        $html = (string)$response->getBody();
        $nonceCookie = $this->extractCookieFromResponse($response, 'typo3nonce');

        $formData = (new FormDataFactory())->fromHtmlMarkupAndXpath($html);
        $postRequest = $formData
            ->with('tx_pagepassword_form.password', 'invalid_password')
            ->toPostRequest($request->withUri(new Uri('/login'))->withCookieParams([$nonceCookie->getName() => $nonceCookie->getValue()]));

        $responseHtml = (string)$this->executeFrontendSubRequest($postRequest)->getBody();
        self::assertStringContainsString('Invalid password', $responseHtml);
    }

    /**
     * @param array<string, string|int> $page
     */
    #[Test]
    #[DataProvider('protectedPagesProvider')]
    public function loginActionWithInvalidRequestTokenShowFormWithError(array $page): void
    {
        $request = new InternalRequest($page['slug']);
        $response = $this->executeFrontendSubRequest($request, null, true);
        $html = (string)$response->getBody();
        $nonceCookie = $this->extractCookieFromResponse($response, 'typo3nonce');

        $formData = (new FormDataFactory())->fromHtmlMarkupAndXpath($html);
        $postRequest = $formData
            ->with('tx_pagepassword_form.password', 'valid_password')
            ->with('__RequestToken', 'invalid_token')
            ->toPostRequest($request->withUri(new Uri('/login'))->withCookieParams([$nonceCookie->getName() => $nonceCookie->getValue()]));

        $responseHtml = (string)$this->executeFrontendSubRequest($postRequest)->getBody();
        self::assertStringContainsString('Invalid request token', $responseHtml);
    }

    #[Test]
    public function loginActionWithToManyFailedAttemptsIsRateLimited(): void
    {
        for ($i = 0; $i <= 5; $i++) {
            $request = new InternalRequest('/protected-page');
            $response = $this->executeFrontendSubRequest($request, null, true);
            $html = (string)$response->getBody();
            $nonceCookie = $this->extractCookieFromResponse($response, 'typo3nonce');

            $formData = (new FormDataFactory())->fromHtmlMarkupAndXpath($html);
            $postRequest = $formData
                ->with('tx_pagepassword_form.password', 'invalid_password')
                ->toPostRequest($request->withUri(new Uri('/login'))->withCookieParams([$nonceCookie->getName() => $nonceCookie->getValue()]));
            $responseHtml = (string)$this->executeFrontendSubRequest($postRequest)->getBody();
        }

        self::assertStringContainsString('The login is locked due to too many failed login attempts', $responseHtml);
    }

    /**
     * @param array<string, string|int> $page
     */
    #[Test]
    #[DataProvider('protectedPagesProvider')]
    public function protectedPageRedirectToLoginFormShowForm(array $page): void
    {
        $request = (new InternalRequest())->withPageId($page['uid']);
        $html = (string)$this->executeFrontendSubRequest($request, null, true)->getBody();
        self::assertStringContainsString(
            'name="tx_pagepassword_form[__referrer][@extension]" value="PagePassword"',
            $html,
        );
        self::assertStringContainsString('name="tx_pagepassword_form[__referrer][@controller]" value="Auth"', $html);
        self::assertStringContainsString('name="tx_pagepassword_form[__referrer][@action]" value="form"', $html);
    }

    /**
     * @param array<string, string|int> $page
     */
    #[Test]
    #[DataProvider('protectedPagesProvider')]
    public function loginFormDisplayCorrectConfiguration(array $page): void
    {
        $request = new InternalRequest($page['slug']);
        $response = $this->executeFrontendSubRequest($request, null, true);
        $html = (string)$response->getBody();
        self::assertStringContainsString('pagePassword.addCustomStyles(`#db5151`, `#e79b32`);', $html);
        self::assertStringContainsString('dark:bg-gray-900', $html);
        self::assertStringContainsString('/user_upload/your_logo_light.png', $html);
        self::assertStringContainsString('/user_upload/your_logo_dark.png', $html);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function malformedParametersProvider(): array
    {
        return [
            'plugin parameters as a string' => [['tx_pagepassword_form' => 'foo']],
            'password as an array' => [['tx_pagepassword_form' => ['password' => ['a'], 'uid' => '2']]],
            'redirect uri as an array' => [['tx_pagepassword_form' => ['redirect_uri' => ['a'], 'uid' => '2']]],
            'uid as an array' => [['tx_pagepassword_form' => ['uid' => ['2']]]],
        ];
    }

    /**
     * @param array<string, mixed> $parsedBody
     */
    #[Test]
    #[DataProvider('malformedParametersProvider')]
    public function malformedParametersDoNotCauseServerError(array $parsedBody): void
    {
        $request = $this->createPostRequest('/login', $parsedBody);
        $response = $this->executeFrontendSubRequest($request);

        self::assertLessThan(500, $response->getStatusCode());
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/tt_content.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/sys_file.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Database/sys_file_reference.csv');
        $this->setUpFrontendRootPage(1, [
            'constants' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript',
            ],
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                'EXT:page_password/Tests/Functional/Fixtures/TypoScript/Setup/root.typoscript',
                'EXT:page_password/Configuration/TypoScript/setup.typoscript',
            ],
        ]);
    }

    /**
     * Builds a POST request whose body matches its parsed body. Without a body, the testing framework
     * serializes the parsed body with GuzzleHttp\Psr7\Query::build(), which does not support nested arrays.
     *
     * @param array<string, mixed> $parsedBody
     */
    protected function createPostRequest(string $path, array $parsedBody): InternalRequest
    {
        $request = new InternalRequest($path);
        $request->getBody()->write(http_build_query($parsedBody));
        return $request
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withParsedBody($parsedBody);
    }

    protected function loginWithValidPassword(string $slug): SetCookie
    {
        $request = new InternalRequest($slug);
        $response = $this->executeFrontendSubRequest($request, null, true);
        $html = (string)$response->getBody();
        $nonceCookie = $this->extractCookieFromResponse($response, 'typo3nonce');

        $formData = (new FormDataFactory())->fromHtmlMarkupAndXpath($html);
        $postRequest = $formData
            ->with('tx_pagepassword_form.password', 'valid_password')
            ->toPostRequest($request->withUri(new Uri('/login'))->withCookieParams([$nonceCookie->getName() => $nonceCookie->getValue()]));

        $response = $this->executeFrontendSubRequest($postRequest);
        return $this->extractCookieFromResponse($response, 'fe_typo_user');
    }

    protected function extractCookieFromResponse(ResponseInterface $response, string $name): SetCookie
    {
        foreach (explode(',', $response->getHeaderLine('Set-Cookie')) as $strCookie) {
            if (str_contains($strCookie, $name)) {
                return SetCookie::fromString($strCookie);
            }
        }
        return SetCookie::fromString("$name=");
    }
}

<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Tests\Unit\Utility;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Rovitch\PagePassword\Utility\RequestUtility;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RequestUtilityTest extends UnitTestCase
{
    #[Test]
    public function parametersAreReadFromBodyFirst(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withParsedBody(['tx_pagepassword_form' => ['uid' => '2']])
            ->withQueryParams(['tx_pagepassword_form' => ['uid' => '3']]);

        self::assertSame(2, RequestUtility::extractProtectedPageId($request));
    }

    #[Test]
    public function nonArrayParametersAreIgnored(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withParsedBody(['tx_pagepassword_form' => 'foo']);

        self::assertSame([], RequestUtility::extractParameters($request));
        self::assertSame('', RequestUtility::extractPassword($request));
        self::assertSame('', RequestUtility::extractRedirectUri($request));
        self::assertSame(0, RequestUtility::extractProtectedPageId($request));
        self::assertNull(RequestUtility::extractProtectedPageLanguageId($request));
    }

    #[Test]
    public function nonStringValuesAreIgnored(): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withParsedBody(['tx_pagepassword_form' => [
                'password' => ['a'],
                'redirect_uri' => ['b'],
                'uid' => ['2'],
                'language' => ['1'],
            ]]);

        self::assertSame('', RequestUtility::extractPassword($request));
        self::assertSame('', RequestUtility::extractRedirectUri($request));
        self::assertSame(0, RequestUtility::extractProtectedPageId($request));
        self::assertNull(RequestUtility::extractProtectedPageLanguageId($request));
    }

    /**
     * @return array<string, array{mixed, int}>
     */
    public static function uidProvider(): array
    {
        return [
            'valid uid' => ['5', 5],
            'integer uid' => [5, 5],
            'zero' => ['0', 0],
            'negative' => ['-1', 0],
            'not a number' => ['abc', 0],
            'float' => ['1.5', 0],
            'empty' => ['', 0],
        ];
    }

    #[Test]
    #[DataProvider('uidProvider')]
    public function protectedPageIdIsValidated(mixed $uid, int $expected): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withParsedBody(['tx_pagepassword_form' => ['uid' => $uid]]);

        self::assertSame($expected, RequestUtility::extractProtectedPageId($request));
    }

    /**
     * @return array<string, array{mixed, ?int}>
     */
    public static function languageProvider(): array
    {
        return [
            'default language' => ['0', 0],
            'other language' => ['2', 2],
            'negative' => ['-1', null],
            'not a number' => ['fr', null],
            'empty' => ['', null],
        ];
    }

    #[Test]
    #[DataProvider('languageProvider')]
    public function protectedPageLanguageIdIsValidated(mixed $language, ?int $expected): void
    {
        $request = (new ServerRequest('https://example.com/'))
            ->withParsedBody(['tx_pagepassword_form' => ['language' => $language]]);

        self::assertSame($expected, RequestUtility::extractProtectedPageLanguageId($request));
    }
}

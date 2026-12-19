<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Utility;

use Psr\Http\Message\ServerRequestInterface;

class RequestUtility
{
    /**
     * Returns the plugin parameters as an array, whatever the client sent.
     * A non-array value (e.g. tx_pagepassword_form=foo) is ignored instead of causing a TypeError.
     *
     * @param ServerRequestInterface $request
     * @return array<mixed>
     */
    public static function extractParameters(ServerRequestInterface $request): array
    {
        $parsedBody = $request->getParsedBody();
        $parameters = is_array($parsedBody) ? ($parsedBody['tx_pagepassword_form'] ?? null) : null;
        if (!is_array($parameters)) {
            $parameters = $request->getQueryParams()['tx_pagepassword_form'] ?? null;
        }
        return is_array($parameters) ? $parameters : [];
    }

    public static function extractPassword(ServerRequestInterface $request): string
    {
        $password = self::extractParameters($request)['password'] ?? '';
        return is_string($password) ? $password : '';
    }

    public static function extractRedirectUri(ServerRequestInterface $request): string
    {
        $redirectUri = self::extractParameters($request)['redirect_uri'] ?? '';
        return is_string($redirectUri) ? $redirectUri : '';
    }

    public static function extractProtectedPageId(ServerRequestInterface $request): int
    {
        $uid = self::extractParameters($request)['uid'] ?? null;
        return self::isUnsignedInteger($uid) && (int)$uid > 0 ? (int)$uid : 0;
    }

    /**
     * Language of the protected page the login form was requested for. The login page may live on another
     * site and is rendered in that site's default language, so the protected page's language is passed along.
     */
    public static function extractProtectedPageLanguageId(ServerRequestInterface $request): ?int
    {
        $language = self::extractParameters($request)['language'] ?? null;
        return self::isUnsignedInteger($language) ? (int)$language : null;
    }

    /**
     * Digits only, without relying on ext-ctype which is not required by TYPO3.
     */
    private static function isUnsignedInteger(mixed $value): bool
    {
        return (is_int($value) || is_string($value)) && preg_match('/^\d+$/D', (string)$value) === 1;
    }
}

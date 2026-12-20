<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Service;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Detects login page configurations that prevent visitors from unlocking protected pages
 */
class LoginPageService
{
    public const ISSUE_NOT_CONFIGURED = 'loginPageNotConfigured';
    public const ISSUE_NOT_FOUND = 'loginPageNotFound';
    public const ISSUE_NOT_VISIBLE = 'loginPageNotVisible';

    public function __construct(private readonly LinkService $linkService) {}

    public function getLoginPageId(Site $site): int
    {
        $link = (string)($site->getConfiguration()['pagepassword_default_login_page'] ?? '');
        if ($link === '') {
            return 0;
        }
        try {
            return (int)($this->linkService->resolve($link)['pageuid'] ?? 0);
        } catch (\Exception) {
            return 0;
        }
    }

    /**
     * @return self::ISSUE_*|null
     */
    public function findIssue(Site $site): ?string
    {
        $loginPageId = $this->getLoginPageId($site);
        if ($loginPageId === 0) {
            return self::ISSUE_NOT_CONFIGURED;
        }

        $loginPage = BackendUtility::getRecord('pages', $loginPageId);
        if ($loginPage === null) {
            return self::ISSUE_NOT_FOUND;
        }

        $now = (int)$GLOBALS['EXEC_TIME'];
        $endTime = (int)($loginPage['endtime'] ?? 0);
        $isVisible = empty($loginPage['hidden'])
            && (int)($loginPage['starttime'] ?? 0) <= $now
            && ($endTime === 0 || $endTime > $now);

        return $isVisible ? null : self::ISSUE_NOT_VISIBLE;
    }
}

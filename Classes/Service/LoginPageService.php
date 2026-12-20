<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Service;

use Doctrine\DBAL\Exception;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\EndTimeRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendGroupRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Service\FlexFormService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Finds the login page of a site: the page set in the site configuration or, without this setting,
 * the page of the site that contains the login form.
 */
class LoginPageService
{
    public const ISSUE_NOT_CONFIGURED = 'loginPageNotConfigured';
    public const ISSUE_INVALID_LINK = 'loginPageInvalidLink';
    public const ISSUE_NOT_FOUND = 'loginPageNotFound';
    public const ISSUE_NOT_VISIBLE = 'loginPageNotVisible';

    public const CONTENT_TYPE = 'pagepassword_form';

    public function __construct(
        private readonly LinkService $linkService,
        private readonly ConnectionPool $connectionPool,
        private readonly SiteFinder $siteFinder,
        private readonly FlexFormService $flexFormService,
    ) {}

    /**
     * @return int 0 if the site has no login page
     * @throws Exception
     */
    public function getLoginPageId(Site $site): int
    {
        if ($this->isConfigured($site)) {
            return $this->getConfiguredPageId($site);
        }

        return $this->findDetectedPages($site)[0]['uid'] ?? 0;
    }

    /**
     * The setting always takes precedence, even if it is invalid: a typo must not silently activate another page.
     */
    public function isConfigured(Site $site): bool
    {
        return $this->getConfiguredLink($site) !== '';
    }

    /**
     * Called on every frontend request: the whole site is only searched if the page contains a login form.
     *
     * @throws Exception
     */
    public function isLoginPage(Site $site, int $pageId): bool
    {
        if ($pageId <= 0) {
            return false;
        }
        if ($this->isConfigured($site)) {
            return $this->getConfiguredPageId($site) === $pageId;
        }

        return $this->fetchLoginForms($pageId) !== [] && $this->getLoginPageId($site) === $pageId;
    }

    /**
     * Pages of the site that visitors can open and that contain a login form. The first one is used as login page.
     *
     * @return list<array{uid: int, title: string}>
     * @throws Exception
     */
    public function findDetectedPages(Site $site): array
    {
        $pages = [];
        foreach ($this->fetchLoginForms() as $loginForm) {
            $pageId = (int)$loginForm['pid'];
            if (!isset($pages[$pageId]) && $this->belongsToSite($pageId, $site)) {
                $pages[$pageId] = ['uid' => $pageId, 'title' => (string)$loginForm['title']];
            }
        }

        return array_values($pages);
    }

    /**
     * Whether the login form of the page is set to be displayed without the layout of the site
     *
     * @throws Exception
     */
    public function hasStandaloneForm(int $pageId): bool
    {
        foreach ($this->fetchLoginForms($pageId) as $loginForm) {
            $flexForm = $this->flexFormService->convertFlexFormContentToArray((string)$loginForm['pi_flexform']);
            if (!empty($flexForm['settings']['standalone'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return self::ISSUE_*|null
     * @throws Exception
     */
    public function findIssue(Site $site): ?string
    {
        $loginPageId = $this->getLoginPageId($site);
        if (!$this->isConfigured($site)) {
            // Only pages that visitors can open are detected
            return $loginPageId === 0 ? self::ISSUE_NOT_CONFIGURED : null;
        }
        if ($loginPageId === 0) {
            return self::ISSUE_INVALID_LINK;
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

    private function getConfiguredLink(Site $site): string
    {
        return trim((string)($site->getConfiguration()['pagepassword_default_login_page'] ?? ''));
    }

    private function getConfiguredPageId(Site $site): int
    {
        try {
            return (int)($this->linkService->resolve($this->getConfiguredLink($site))['pageuid'] ?? 0);
        } catch (\Exception) {
            return 0;
        }
    }

    private function belongsToSite(int $pageId, Site $site): bool
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId)->getIdentifier() === $site->getIdentifier();
        } catch (SiteNotFoundException) {
            return false;
        }
    }

    /**
     * Visible login forms on visible pages, in a stable order. Visitors are always sent to the login page in its
     * default language, so forms that only exist in a translation are left out.
     *
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    private function fetchLoginForms(?int $pageId = null): array
    {
        $queryBuilder = $this->createQueryBuilder();
        $expression = $queryBuilder->expr();
        $queryBuilder
            ->select('content.pid', 'content.pi_flexform', 'page.title')
            ->from('tt_content', 'content')
            ->join('content', 'pages', 'page', $expression->eq('page.uid', $queryBuilder->quoteIdentifier('content.pid')))
            ->where(
                $expression->eq('content.CType', $queryBuilder->createNamedParameter(self::CONTENT_TYPE)),
                $expression->in('content.sys_language_uid', [0, -1]),
                $expression->notIn('page.doktype', [PageRepository::DOKTYPE_LINK, PageRepository::DOKTYPE_SHORTCUT]),
                // Spacers, folders and other types without a frontend page
                $expression->lt('page.doktype', PageRepository::DOKTYPE_SPACER),
            )
            ->orderBy('content.pid')
            ->addOrderBy('content.sorting');
        if ($pageId !== null) {
            $queryBuilder->andWhere(
                $expression->eq('content.pid', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT))
            );
        }

        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }

    /**
     * Uses the same restrictions in frontend and backend: what a visitor without frontend login can see
     */
    private function createQueryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(HiddenRestriction::class))
            ->add(GeneralUtility::makeInstance(StartTimeRestriction::class))
            ->add(GeneralUtility::makeInstance(EndTimeRestriction::class))
            ->add(GeneralUtility::makeInstance(FrontendGroupRestriction::class, [0, -1]))
            ->add(GeneralUtility::makeInstance(WorkspaceRestriction::class, 0));

        return $queryBuilder;
    }
}

<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Service;

use Doctrine\DBAL\Exception;
use Rovitch\PagePassword\Utility\PageUtility;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Crypto\PasswordHashing\InvalidPasswordHashException;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Lists the pages that have their own password protection, for use in the backend
 */
class ProtectedPagesService
{
    public const WARNING_UNUSABLE_PASSWORD = 'unusablePassword';
    public const WARNING_IS_LOGIN_PAGE = 'isLoginPage';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SiteFinder $siteFinder,
        private readonly LoginPageService $loginPageService,
        private readonly PasswordHashFactory $passwordHashFactory,
    ) {}

    /**
     * Translations are listed separately, since protection fields may differ per language.
     *
     * @param BackendUserAuthentication $user
     * @return list<array{record: array<string, mixed>, path: string, site: Site|null, language: SiteLanguage|null, languageId: int, extendToSubpages: bool, passwordChangedAt: int, accessRevokedAt: int, editable: bool, previewUri: string, warnings: list<self::WARNING_*>}>
     * @throws Exception
     */
    public function findAccessibleByUser(BackendUserAuthentication $user): array
    {
        $protectedPages = [];
        $loginPageIds = [];
        foreach ($this->fetchProtectedPageRecords() as $record) {
            $languageId = (int)$record['sys_language_uid'];
            $defaultLanguagePageId = $languageId > 0 ? (int)$record['l10n_parent'] : (int)$record['uid'];

            // Page permissions and mount points are defined by the default language record
            $accessiblePage = $defaultLanguagePageId > 0
                ? BackendUtility::readPageAccess($defaultLanguagePageId, $user->getPagePermsClause(Permission::PAGE_SHOW))
                : false;
            if ($accessiblePage === false) {
                continue;
            }

            $site = $this->resolveSite($defaultLanguagePageId);
            if ($site !== null) {
                $loginPageIds[$site->getIdentifier()] ??= $this->loginPageService->getLoginPageId($site);
            }
            $warnings = $this->findWarnings(
                $record,
                $site !== null && $loginPageIds[$site->getIdentifier()] === $defaultLanguagePageId
            );
            // The password hash must never reach the view
            unset($record['tx_pagepassword_password']);

            $protectedPages[] = [
                'record' => $record,
                'path' => (string)($accessiblePage['_thePathFull'] ?? ''),
                'site' => $site,
                'language' => $this->resolveLanguage($site, $languageId),
                'languageId' => $languageId,
                'extendToSubpages' => PageUtility::extendsProtectionToSubpages($record),
                'passwordChangedAt' => PageUtility::extractPagePasswordChangedAt($record),
                'accessRevokedAt' => PageUtility::extractAccessRevokedAt($record),
                'editable' => $this->isEditable($user, $accessiblePage, $record),
                'previewUri' => $this->buildPreviewUri($accessiblePage, $defaultLanguagePageId, $languageId),
                'warnings' => $warnings,
            ];
        }

        usort(
            $protectedPages,
            static fn(array $a, array $b): int => strnatcasecmp($a['path'], $b['path']) ?: $a['languageId'] <=> $b['languageId']
        );

        return $protectedPages;
    }

    /**
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    private function fetchProtectedPageRecords(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        // Hidden and scheduled pages are part of the overview
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(WorkspaceRestriction::class, 0));

        return $queryBuilder
            ->select('*')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('tx_pagepassword_enable', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param array<string, mixed> $defaultLanguagePage
     * @return string Empty if the page can not be displayed in the frontend
     */
    private function buildPreviewUri(array $defaultLanguagePage, int $pageId, int $languageId): string
    {
        $doktype = (int)$defaultLanguagePage['doktype'];
        if ($doktype === PageRepository::DOKTYPE_SYSFOLDER || $doktype === PageRepository::DOKTYPE_SPACER) {
            return '';
        }

        return (string)PreviewUriBuilder::create($pageId)->withLanguage($languageId)->buildUri();
    }

    /**
     * @param array<string, mixed> $record
     * @return list<self::WARNING_*>
     */
    private function findWarnings(array $record, bool $isLoginPage): array
    {
        $warnings = [];
        if (!$this->hasUsablePassword($record)) {
            $warnings[] = self::WARNING_UNUSABLE_PASSWORD;
        }
        // The login page always stays accessible, see AuthMiddleware
        if ($isLoginPage) {
            $warnings[] = self::WARNING_IS_LOGIN_PAGE;
        }

        return $warnings;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function hasUsablePassword(array $record): bool
    {
        $hash = PageUtility::extractPagePassword($record);
        if ($hash === '') {
            return false;
        }
        try {
            $this->passwordHashFactory->get($hash, 'BE');
            return true;
        } catch (InvalidPasswordHashException) {
            return false;
        }
    }

    private function resolveSite(int $pageId): ?Site
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return null;
        }
    }

    private function resolveLanguage(?Site $site, int $languageId): ?SiteLanguage
    {
        try {
            return $site?->getLanguageById($languageId);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $defaultLanguagePage
     * @param array<string, mixed> $record
     */
    private function isEditable(BackendUserAuthentication $user, array $defaultLanguagePage, array $record): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->check('tables_modify', 'pages')
            && $user->doesUserHaveAccess($defaultLanguagePage, Permission::PAGE_EDIT)
            && $user->checkLanguageAccess((int)$record['sys_language_uid'])
            && empty($defaultLanguagePage['editlock'])
            && empty($record['editlock']);
    }
}

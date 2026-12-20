<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Service;

use Doctrine\DBAL\Exception;
use Rovitch\PagePassword\Utility\PageUtility;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Lists the pages that have their own password protection, for use in the backend
 */
class ProtectedPagesService
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * Translations are listed separately, since protection fields may differ per language.
     *
     * @param BackendUserAuthentication $user
     * @return list<array{record: array<string, mixed>, path: string, language: SiteLanguage|null, languageId: int, extendToSubpages: bool, passwordChangedAt: int, editable: bool}>
     * @throws Exception
     */
    public function findAccessibleByUser(BackendUserAuthentication $user): array
    {
        $protectedPages = [];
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

            $protectedPages[] = [
                'record' => $record,
                'path' => (string)($accessiblePage['_thePathFull'] ?? ''),
                'language' => $this->resolveLanguage($defaultLanguagePageId, $languageId),
                'languageId' => $languageId,
                'extendToSubpages' => PageUtility::extendsProtectionToSubpages($record),
                'passwordChangedAt' => PageUtility::extractPagePasswordChangedAt($record),
                'editable' => $this->isEditable($user, $accessiblePage, $record),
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

        $records = $queryBuilder
            ->select('*')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('tx_pagepassword_enable', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAllAssociative();

        // The password hash must never reach the view
        return array_map(static function (array $record): array {
            unset($record['tx_pagepassword_password']);
            return $record;
        }, $records);
    }

    private function resolveLanguage(int $pageId, int $languageId): ?SiteLanguage
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId)->getLanguageById($languageId);
        } catch (SiteNotFoundException|\InvalidArgumentException) {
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

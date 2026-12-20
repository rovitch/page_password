<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Service;

use Doctrine\DBAL\Exception;
use Rovitch\PagePassword\Utility\PageUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Finds the subpages that are protected by the password of a parent page. This is the top-down
 * counterpart of PageUtility::findProtectedPageInRootLine().
 */
class CoveredSubpagesService
{
    private const QUERY_CHUNK_SIZE = 500;

    /**
     * Page types that visitors can not open
     */
    private const IGNORED_PAGE_TYPES = [
        PageRepository::DOKTYPE_SPACER,
        PageRepository::DOKTYPE_SYSFOLDER,
    ];

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    /**
     * @param list<array<string, mixed>> $protectedRecords Protected page records, in any language
     * @param BackendUserAuthentication $user
     * @return array<int, list<array<string, mixed>>> Covered page records, indexed by the uid of the protected record
     * @throws Exception
     */
    public function findReadableByUser(array $protectedRecords, BackendUserAuthentication $user): array
    {
        $rootIds = [];
        foreach ($protectedRecords as $record) {
            if (PageUtility::extendsProtectionToSubpages($record)) {
                $rootIds[(int)$record['uid']] = (int)($record['sys_language_uid'] > 0 ? $record['l10n_parent'] : $record['uid']);
            }
        }

        [$children, $translations] = $this->fetchSubtrees(array_values(array_unique($rootIds)));

        $coveredSubpages = [];
        foreach ($protectedRecords as $record) {
            $recordId = (int)$record['uid'];
            if (isset($rootIds[$recordId])) {
                $visited = [$rootIds[$recordId] => true];
                $coveredSubpages[$recordId] = $this->collect(
                    $rootIds[$recordId],
                    (int)$record['sys_language_uid'],
                    $children,
                    $translations,
                    $user,
                    $visited,
                );
            }
        }

        return $coveredSubpages;
    }

    /**
     * @param array<int, list<array<string, mixed>>> $children
     * @param array<int, array<int, array<string, mixed>>> $translations
     * @param array<int, true> $visited
     * @return list<array<string, mixed>>
     */
    private function collect(
        int $parentId,
        int $languageId,
        array $children,
        array $translations,
        BackendUserAuthentication $user,
        array &$visited,
    ): array {
        $covered = [];
        foreach ($children[$parentId] ?? [] as $page) {
            $pageId = (int)$page['uid'];
            if (isset($visited[$pageId])) {
                continue;
            }
            $visited[$pageId] = true;

            $translation = $translations[$pageId][$languageId] ?? null;
            $localizedPage = $translation ?? $page;
            $hasOwnProtection = PageUtility::hasPageProtection($localizedPage);

            if ($hasOwnProtection && PageUtility::extendsProtectionToSubpages($localizedPage)) {
                // The password of this page takes over for the whole branch
                continue;
            }

            if (!$hasOwnProtection
                && ($languageId === 0 || $translation !== null)
                && !in_array((int)$page['doktype'], self::IGNORED_PAGE_TYPES, true)
                && $user->doesUserHaveAccess($page, Permission::PAGE_SHOW)
            ) {
                $covered[] = $localizedPage;
            }

            array_push($covered, ...$this->collect($pageId, $languageId, $children, $translations, $user, $visited));
        }

        return $covered;
    }

    /**
     * Loads the page tree below the given pages level by level
     *
     * @param list<int> $rootIds
     * @return array{array<int, list<array<string, mixed>>>, array<int, array<int, array<string, mixed>>>}
     * @throws Exception
     */
    private function fetchSubtrees(array $rootIds): array
    {
        $children = [];
        $translations = [];
        $fetched = [];
        $parentIds = $rootIds;

        while ($parentIds !== []) {
            $fetched += array_fill_keys($parentIds, true);
            $nextParentIds = [];
            foreach (array_chunk($parentIds, self::QUERY_CHUNK_SIZE) as $chunk) {
                foreach ($this->fetchChildren($chunk) as $page) {
                    if ((int)$page['sys_language_uid'] > 0) {
                        $translations[(int)$page['l10n_parent']][(int)$page['sys_language_uid']] = $page;
                        continue;
                    }
                    $children[(int)$page['pid']][] = $page;
                    if (!isset($fetched[(int)$page['uid']])) {
                        $nextParentIds[] = (int)$page['uid'];
                    }
                }
            }
            $parentIds = $nextParentIds;
        }

        return [$children, $translations];
    }

    /**
     * @param list<int> $parentIds
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    private function fetchChildren(array $parentIds): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(WorkspaceRestriction::class, 0));

        return $queryBuilder
            ->select(
                'uid',
                'pid',
                'title',
                'doktype',
                'sys_language_uid',
                'l10n_parent',
                'perms_userid',
                'perms_groupid',
                'perms_user',
                'perms_group',
                'perms_everybody',
                'tx_pagepassword_enable',
                'tx_pagepassword_extend_to_subpages',
            )
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($parentIds, Connection::PARAM_INT_ARRAY))
            )
            ->orderBy('sorting')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }
}

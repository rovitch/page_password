<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Service;

use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Creates a ready to use login page
 */
class LoginPageCreator
{
    public function __construct(private readonly LanguageServiceFactory $languageServiceFactory) {}

    /**
     * Acts on behalf of the current backend user. The new page needs no site configuration, see LoginPageService.
     *
     * @return string|null Title of the new page, null if it could not be created
     */
    public function create(Site $site): ?string
    {
        $title = $this->languageServiceFactory
            ->createFromSiteLanguage($site->getDefaultLanguage())
            ->sL('LLL:EXT:page_password/Resources/Private/Language/locallang.xlf:page.title');

        $page = [
            'pid' => $site->getRootPageId(),
            'title' => $title,
            'hidden' => 0,
            'nav_hide' => 1,
            'no_search' => 1,
        ];
        // Provided by EXT:seo
        if (isset($GLOBALS['TCA']['pages']['columns']['no_index'])) {
            $page['no_index'] = 1;
        }

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([
            'pages' => ['NEWloginpage' => $page],
            'tt_content' => [
                'NEWloginform' => [
                    'pid' => 'NEWloginpage',
                    'CType' => LoginPageService::CONTENT_TYPE,
                    'colPos' => 0,
                    'hidden' => 0,
                    'sys_language_uid' => 0,
                    'pi_flexform' => ['data' => ['sDEF' => ['lDEF' => ['settings.standalone' => ['vDEF' => 1]]]]],
                ],
            ],
        ], []);
        $dataHandler->process_datamap();

        $isCreated = $dataHandler->errorLog === []
            && isset($dataHandler->substNEWwithIDs['NEWloginpage'], $dataHandler->substNEWwithIDs['NEWloginform']);

        return $isCreated ? $title : null;
    }
}

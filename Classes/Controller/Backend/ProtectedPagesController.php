<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Controller\Backend;

use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Rovitch\PagePassword\Service\CoveredSubpagesService;
use Rovitch\PagePassword\Service\LoginPageService;
use Rovitch\PagePassword\Service\ProtectedPagesService;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

#[AsController]
final class ProtectedPagesController
{
    private const LANGUAGE_FILE = 'LLL:EXT:page_password/Resources/Private/Language/locallang_mod.xlf:';
    private const MAXIMUM_LISTED_SUBPAGES = 50;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly ProtectedPagesService $protectedPagesService,
        private readonly CoveredSubpagesService $coveredSubpagesService,
        private readonly LoginPageService $loginPageService,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $protectedPages = $this->protectedPagesService->findAccessibleByUser($GLOBALS['BE_USER']);

        $loginPageIssues = [];
        foreach ($protectedPages as $protectedPage) {
            $site = $protectedPage['site'];
            if ($site !== null && !array_key_exists($site->getIdentifier(), $loginPageIssues)) {
                $loginPageIssues[$site->getIdentifier()] = $this->loginPageService->findIssue($site);
            }
        }

        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle($this->translate('module.title'));
        $view->assignMultiple([
            'protectedPages' => $protectedPages,
            'coveredSubpages' => $this->coveredSubpagesService->findReadableByUser(
                array_column($protectedPages, 'record'),
                $GLOBALS['BE_USER'],
            ),
            'maximumSubpages' => self::MAXIMUM_LISTED_SUBPAGES,
            'loginPageIssues' => array_filter($loginPageIssues),
            'dateTimeFormat' => $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] . ' ' . $GLOBALS['TYPO3_CONF_VARS']['SYS']['hhmm'],
        ]);

        return $view->renderResponse('Backend/ProtectedPages');
    }

    /**
     * Forces all visitors who unlocked a page to enter its password again
     */
    public function revokeAction(ServerRequestInterface $request): ResponseInterface
    {
        $parsedBody = $request->getParsedBody();
        $pageTitle = $this->revokeAccess((int)(is_array($parsedBody) ? $parsedBody['uid'] ?? 0 : 0));

        $view = $this->moduleTemplateFactory->create($request);
        if ($pageTitle === null) {
            $view->addFlashMessage($this->translate('revoke.error'), '', ContextualFeedbackSeverity::ERROR);
        } else {
            $view->addFlashMessage(sprintf($this->translate('revoke.success'), $pageTitle));
        }

        return new RedirectResponse($this->uriBuilder->buildUriFromRoute('web_pagepassword'), 303);
    }

    /**
     * @param int $pageId
     * @return string|null Title of the page, null if access could not be revoked
     * @throws Exception
     */
    private function revokeAccess(int $pageId): ?string
    {
        foreach ($this->protectedPagesService->findAccessibleByUser($GLOBALS['BE_USER']) as $protectedPage) {
            if ((int)$protectedPage['record']['uid'] !== $pageId || !$protectedPage['editable']) {
                continue;
            }

            // DataHandler checks permissions, writes the record history and clears the page caches
            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start(['pages' => [$pageId => ['tx_pagepassword_access_revoked_at' => time()]]], []);
            $dataHandler->process_datamap();

            return $dataHandler->errorLog === [] ? (string)$protectedPage['record']['title'] : null;
        }

        return null;
    }

    private function translate(string $key): string
    {
        return $GLOBALS['LANG']->sL(self::LANGUAGE_FILE . $key);
    }
}

<?php

declare(strict_types=1);

namespace Rovitch\PagePassword\Controller\Backend;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Rovitch\PagePassword\Service\ProtectedPagesService;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;

#[AsController]
final class ProtectedPagesController
{
    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly ProtectedPagesService $protectedPagesService,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $view = $this->moduleTemplateFactory->create($request);
        $view->setTitle(
            $GLOBALS['LANG']->sL('LLL:EXT:page_password/Resources/Private/Language/locallang_mod.xlf:module.title')
        );
        $view->assignMultiple([
            'protectedPages' => $this->protectedPagesService->findAccessibleByUser($GLOBALS['BE_USER']),
            'dateTimeFormat' => $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] . ' ' . $GLOBALS['TYPO3_CONF_VARS']['SYS']['hhmm'],
        ]);

        return $view->renderResponse('Backend/ProtectedPages');
    }
}

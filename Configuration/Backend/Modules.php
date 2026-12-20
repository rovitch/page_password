<?php

use Rovitch\PagePassword\Controller\Backend\ProtectedPagesController;
use TYPO3\CMS\Core\Information\Typo3Version;

$languageFile = 'LLL:EXT:page_password/Resources/Private/Language/locallang_mod.xlf:';

return [
    'web_pagepassword' => [
        'parent' => (new Typo3Version())->getMajorVersion() >= 14 ? 'content' : 'web',
        'position' => ['bottom'],
        'access' => 'user',
        'workspaces' => 'live',
        'path' => '/module/web/page-password',
        'iconIdentifier' => 'pagepassword-module',
        'labels' => [
            'title' => $languageFile . 'module.title',
            'shortDescription' => $languageFile . 'module.shortDescription',
            'description' => $languageFile . 'module.description',
        ],
        'inheritNavigationComponentFromMainModule' => false,
        'routes' => [
            '_default' => [
                'target' => ProtectedPagesController::class . '::handleRequest',
            ],
            'revoke' => [
                'target' => ProtectedPagesController::class . '::revokeAction',
                'methods' => ['POST'],
            ],
            'createLoginPage' => [
                'target' => ProtectedPagesController::class . '::createLoginPageAction',
                'methods' => ['POST'],
            ],
        ],
    ],
];

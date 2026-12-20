<?php

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;
use TYPO3\CMS\Core\Imaging\IconProvider\SvgSpriteIconProvider;
use TYPO3\CMS\Core\Information\Typo3Version;

return [
    'pagepassword-form' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:page_password/Resources/Public/Icons/Extension.svg',
    ],
    'pagepassword-module' => (new Typo3Version())->getMajorVersion() >= 14
        ? [
            'provider' => SvgSpriteIconProvider::class,
            'source' => 'EXT:page_password/Resources/Public/Icons/Module.svg',
            'sprite' => 'EXT:page_password/Resources/Public/Icons/Module.svg#module',
        ]
        : [
            'provider' => SvgIconProvider::class,
            'source' => 'EXT:page_password/Resources/Public/Icons/Extension.svg',
        ],
];

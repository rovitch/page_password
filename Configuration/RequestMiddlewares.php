<?php

use Rovitch\PagePassword\Middleware\AuthMiddleware;
use Rovitch\PagePassword\Middleware\StandaloneLoginPageMiddleware;

return [
    'frontend' => [
        // Has to run before TypoScript is prepared for the requested page type
        'rovitch/page-password-standalone-login-page' => [
            'target' => StandaloneLoginPageMiddleware::class,
            'after' => [
                'typo3/cms-frontend/page-argument-validator',
            ],
            'before' => [
                // v12 and v13 only
                'typo3/cms-frontend/tsfe',
                'typo3/cms-frontend/prepare-tsfe-rendering',
            ],
        ],
        'rovitch/quick-auth-middleware' => [
            'target' => AuthMiddleware::class,
            'after' => [
                'typo3/cms-frontend/content-length-headers',
            ],
        ],
    ],
];

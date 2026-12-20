<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Page Password',
    'description' => 'Protect a page, or a whole page tree, with a shared password: visitors do not need an account. A backend module creates the login page in one click, lists protected pages, reports configuration problems and revokes access. Includes login rate limiting, per-language passwords and a customizable login page. Perfect for client previews, work-in-progress sections and pre-production sites.',
    'state' => 'stable',
    'author' => 'rovitch',
    'author_email' => '',
    'category' => 'fe',
    'version' => '1.4.2',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];

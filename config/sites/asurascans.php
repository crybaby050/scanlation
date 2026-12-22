<?php

return [
    'key' => 'asurascans',

    'name' => 'Asura Scans',

    'enabled' => true,

    'allowed_hosts' => [
        'asurascans.com',
        '*.asurascans.com',
    ],

    'extraction' => [
        'strategy' => 'html_selector',

        'selectors' => [
            '.reading-content img',
            '.chapter-content img',
            '.chapter-images img',
        ],

        'attributes' => [
            'data-src',
            'data-lazy-src',
            'src',
        ],
    ],
];
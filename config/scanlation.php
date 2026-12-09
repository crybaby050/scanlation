<?php

return [
    // Combinaisons de langues actuellement activées (version 1 : anglais -> français).
    'language_pairs' => [
        'en' => ['fr'],
    ],

    'languages' => [
        'en' => 'Anglais',
        'fr' => 'Français',
        'ko' => 'Coréen',
        'ja' => 'Japonais',
    ],

    // Statuts d'un chapitre pour lesquels les pages peuvent être modifiées.
    'pages_editable_statuses' => ['created', 'imported'],

    'import' => [
        'staging_ttl_minutes' => 120,
        'staging_grace_minutes' => 5,

        // Attente maximale du verrou d'un chapitre avant d'abandonner.
        'lock_timeout_seconds' => 10,

        // Limites par image.
        'max_image_kb' => 15360,   // 15 Mo
        'max_width' => 6000,
        'max_height' => 60000,

        // Limites par chapitre et par envoi.
        'max_pages_per_chapter' => 500,
        'max_files_per_request' => 50,
    ],
];
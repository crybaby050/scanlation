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

        // Archives ZIP.
        'zip' => [
            'max_archive_mb' => 200,    // doit rester inférieur à upload_max_filesize (PHP)
            'max_entries' => 2000,
            'max_total_mb' => 1024,     // somme des tailles décompressées annoncées
            'max_ratio' => 100,         // taux de compression maximal toléré
            'ratio_floor_kb' => 1024,   // le taux n'est contrôlé que pour les fichiers d'au moins 1 Mo
        ],
    ],

    'thumbnail' => [
        'width' => 400,
        // Marge de sécurité de l'estimation mémoire (GD décode l'image entière : largeur x hauteur x 4 octets).
        'memory_factor' => 1.8,
        // Plafond absolu de mémoire acceptée pour une miniature, utile quand memory_limit est illimitée.
        'max_memory_mb' => 128,
        // Part maximale de la mémoire PHP restante que l'on accepte d'utiliser.
        'memory_fraction' => 0.5,
        'jpeg_quality' => 80,
    ],

    // Import par URL (Phase 2E). Aucun site n'est autorisé tant qu'un profil ne le déclare pas.
    'url_import' => [
        // https uniquement par défaut. Si true : http sur le port 80 est aussi accepté.
        'allow_http' => false,
        'user_agent' => 'ScanlationLocal/1.0',
        'connect_timeout_seconds' => 5,
        'request_timeout_seconds' => 20,
        'max_redirects' => 3,
        'max_attempts' => 3,       // tentative initiale comprise
        'retry_delays' => [2, 5],
        'max_retry_after_seconds' => 30,
        'max_html_bytes' => 2 * 1024 * 1024,
    ],
];
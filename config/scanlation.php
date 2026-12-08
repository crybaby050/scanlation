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

    // Statuts d'un chapitre pour lesquels les pages peuvent être modifiées
    // (import, suppression, réorganisation). Un futur statut qui doit verrouiller
    // les pages (par exemple "OCR terminé") ne sera simplement pas ajouté ici.
    'pages_editable_statuses' => ['created', 'imported'],

    'import' => [
        // Un dossier temporaire sans propriétaire actif est supprimé après ce délai.
        'staging_ttl_minutes' => 120,
        // Un dossier plus récent que ce délai n'est jamais touché (création en cours).
        'staging_grace_minutes' => 5,
    ],
];
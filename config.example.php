<?php
// Copier ce fichier en config.php et l'adapter.
return [
    // URL publique, sans slash final
    'base_url'      => 'https://singularite.example.org',
    'site_name'     => 'Singularité',
    'timezone'      => 'Europe/Paris',

    // Secret long et aléatoire (php -r 'echo bin2hex(random_bytes(32));')
    // Sert à hasher les emails, signer les liens admin, etc. NE JAMAIS LE CHANGER après mise en production.
    'secret'        => 'CHANGE-ME',

    // Emails
    'admin_email'   => 'admin@example.org',
    'mail_from'     => 'Singularité <noreply@singularite.example.org>',
    // Adresse dédiée qui reçoit les photos (redirigée vers bin/mail-in.php)
    'inbox_address' => 'photo@singularite.example.org',

    // SMTP optionnel (sinon mail() PHP, qui fonctionne sur o2switch)
    'smtp' => [
        'enabled'  => false,
        'host'     => 'mail.example.org',
        'port'     => 465,          // 465 = SSL implicite, 587 = STARTTLS
        'user'     => 'noreply@singularite.example.org',
        'pass'     => '',
    ],

    // Vérifie que le domaine de l'expéditeur a un enregistrement MX/A (désactivable hors ligne)
    'check_mx' => true,

    // Développement uniquement : écrit les emails dans storage/logs/mail-debug.log au lieu de les envoyer
    'mail_debug' => false,

    // Images
    'max_upload_bytes' => 5 * 1024 * 1024,
    'hd_max_side'      => 2048,
    'thumb_height'     => 480,
    'webp_quality'     => 82,

    // Pagination de la home : nombre de jours par page statique
    'days_per_page'    => 30,

    // Durée de session (jours)
    'session_days'     => 90,
];

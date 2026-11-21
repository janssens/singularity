<?php
// Configuration de test local (docker compose). Ne pas utiliser en production.
$cfg = require __DIR__ . '/../config.example.php';
return array_replace($cfg, [
    'base_url'      => getenv('BASE_URL') ?: 'http://localhost:8090',
    'secret'        => 'dev-secret-local-uniquement-0123456789abcdef0123456789abcdef',
    'admin_email'   => 'admin@singularite.test',
    'mail_from'     => 'Singularité <noreply@singularite.test>',
    'inbox_address' => 'photo@singularite.test',
    'check_mx'      => false,  // pas de DNS requis : adresses @*.test acceptées
    'mail_debug'    => false,  // les emails partent vraiment, vers MailHog
]);

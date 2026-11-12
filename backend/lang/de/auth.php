<?php

declare(strict_types=1);

return [
    'failed' => 'Diese Anmeldedaten stimmen nicht mit unseren Aufzeichnungen überein.',
    'two_factor_invalid' => 'Der Code ist ungültig oder abgelaufen.',
    'two_factor_already_enabled' => 'Die Zwei-Faktor-Authentifizierung ist bereits aktiv.',
    'two_factor_locked' => 'Zu viele falsche Codes. Versuche es später erneut.',
    'two_factor_email_unverified' => 'Bestätige zuerst deine E-Mail-Adresse, bevor du sie für Zwei-Faktor-Codes nutzt.',
    'reset_link_sent' => 'Falls ein Konto mit dieser E-Mail existiert, ist ein Link unterwegs.',
    'reset_failed' => 'Dieser Link zum Zurücksetzen des Passworts ist ungültig oder abgelaufen.',
    'reset_mail' => [
        'subject' => 'Geldos-Passwort zurücksetzen',
        'greeting' => 'Hallo!',
        'intro' => 'Du erhältst diese E-Mail, weil für dein Konto das Zurücksetzen des Passworts angefordert wurde.',
        'action' => 'Passwort zurücksetzen',
        'expiry' => 'Dieser Link läuft in :count Minuten ab.',
        'ignore' => 'Falls du das nicht angefordert hast, ist keine weitere Aktion nötig.',
    ],
    'verify_email' => [
        'subject' => 'Bestätige deine E-Mail-Adresse',
        'greeting' => 'Hallo :username,',
        'intro' => 'Bitte bestätige deine E-Mail-Adresse, um Geldos zu nutzen.',
        'action' => 'E-Mail-Adresse bestätigen',
        'expiry' => 'Dieser Link ist :minutes Minuten gültig.',
        'outro' => 'Falls du kein Konto erstellt hast, kannst du diese E-Mail ignorieren.',
    ],
];

<?php

declare(strict_types=1);

return [
    'failed' => 'Diese Anmeldedaten stimmen nicht mit unseren Aufzeichnungen überein.',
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
];

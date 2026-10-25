<?php

declare(strict_types=1);

return [
    'failed' => 'These credentials do not match our records.',
    'two_factor_invalid' => 'The code is invalid or expired.',
    'two_factor_already_enabled' => 'Two-factor authentication is already enabled.',
    'two_factor_locked' => 'Too many wrong codes. Try again later.',
    'verify_email' => [
        'subject' => 'Verify your email address',
        'greeting' => 'Hello :username,',
        'intro' => 'Please confirm your email address to start using Geldos.',
        'action' => 'Verify email address',
        'expiry' => 'This link expires in :minutes minutes.',
        'outro' => 'If you did not create an account, you can ignore this email.',
    ],
];

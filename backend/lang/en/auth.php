<?php

declare(strict_types=1);

return [
    'failed' => 'These credentials do not match our records.',
    'two_factor_invalid' => 'The code is invalid or expired.',
    'two_factor_already_enabled' => 'Two-factor authentication is already enabled.',
    'two_factor_locked' => 'Too many wrong codes. Try again later.',
    'two_factor_email_unverified' => 'Verify your email address before you use it for two-factor codes.',
    'two_factor_mail' => [
        'subject' => 'Your Geldos login code',
        'greeting' => 'Hello :username,',
        'intro' => 'Your login code is:',
        'expiry' => 'The code is valid for :minutes minutes and works once.',
        'outro' => 'If you did not try to log in, change your password now.',
    ],
    'reset_link_sent' => 'If an account with this email exists, a reset link is on its way.',
    'reset_failed' => 'This password reset link is invalid or has expired.',
    'reset_mail' => [
        'subject' => 'Reset your Geldos password',
        'greeting' => 'Hello!',
        'intro' => 'You are receiving this email because we got a password reset request for your account.',
        'action' => 'Reset password',
        'expiry' => 'This link expires in :count minutes.',
        'ignore' => 'If you did not request a password reset, no further action is needed.',
    ],
    'verify_email' => [
        'subject' => 'Verify your email address',
        'greeting' => 'Hello :username,',
        'intro' => 'Please confirm your email address to start using Geldos.',
        'action' => 'Verify email address',
        'expiry' => 'This link expires in :minutes minutes.',
        'outro' => 'If you did not create an account, you can ignore this email.',
    ],
];

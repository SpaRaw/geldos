<?php

declare(strict_types=1);

return [
    'two_factor_code' => [
        'subject' => 'Your Geldos code: :code',
        'preheader' => 'Enter the code in the app. It is valid for :minutes minutes.',
        'kicker' => 'Sign in',
        'headline' => 'Your login code',
        'greeting' => 'Hello :username, enter this code in Geldos to finish signing in.',
        'caption' => 'Valid for :minutes minutes and works once.',
        'note' => 'Did not sign in? Ignore this email and change your password. Geldos never asks for your code by email or phone.',
        'reason' => 'You receive this email because someone is trying to sign in to Geldos with :email.',
    ],
];

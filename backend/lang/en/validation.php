<?php

declare(strict_types=1);

return [
    'ascii' => 'The :attribute may only contain ASCII characters (no accents or other special letters).',
    'between' => [
        'numeric' => 'The :attribute must be between :min and :max.',
    ],
    'boolean' => 'The :attribute field must be true or false.',
    'confirmed' => 'The :attribute confirmation does not match.',
    'current_password' => 'The password is incorrect.',
    'email' => 'The :attribute must be a valid email address.',
    'integer' => 'The :attribute must be an integer.',
    'max' => [
        'string' => 'The :attribute must not be greater than :max characters.',
    ],
    'min' => [
        'string' => 'The :attribute must be at least :min characters.',
    ],
    'not_regex' => 'The :attribute format is invalid.',
    'regex' => 'The :attribute format is invalid.',
    'required' => 'The :attribute field is required.',
    'string' => 'The :attribute must be a string.',
    'unique' => 'The :attribute has already been taken.',

    'attributes' => [
        'archived' => 'archived',
        'code' => 'code',
        'email' => 'email',
        'name' => 'name',
        'opening_balance_cents' => 'opening balance',
        'password' => 'password',
        'per_page' => 'page size',
        'remember' => 'remember me',
        'q' => 'search term',
        'username' => 'username',
    ],
];

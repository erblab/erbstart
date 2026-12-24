<?php

use App\Support\Places;

return [

    'default' => env('DB_CONNECTION', 'sqlite'),

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', Places::data().'/erbstart.sqlite'),
            'prefix' => '',
            'foreign_key_constraints' => true,
            // Readers do not block the writer, and a second writer waits instead of failing.
            'journal_mode' => 'WAL',
            'busy_timeout' => 5000,
            'synchronous' => 'NORMAL',
            // The write lock is taken at the start of the transaction, so nobody can slip in between a check and a write.
            'transaction_mode' => 'IMMEDIATE',
        ],

    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

];

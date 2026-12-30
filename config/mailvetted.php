<?php

return [
    // Create a key at https://mailvetted.com/account#api. A test key (ev_test_...) is free and returns sample results.
    'key' => env('MAILVETTED_API_KEY'),

    // Seconds to wait for a result. Keep it short in forms: on timeout the address is accepted (see fail_open).
    'timeout' => (int) env('MAILVETTED_TIMEOUT', 10),

    // When the API can't answer (timeout, no credits, network), accept the address instead of blocking the user.
    'fail_open' => true,

    // What the "mailvetted" rule rejects, besides addresses that don't exist (always rejected).
    'reject' => [
        'disposable' => true,  // throwaway inboxes like mailinator
        'role' => false,       // info@, sales@ ...
        'risky' => false,      // e.g. full mailbox, spam-trap signals
        'catch_all' => false,  // domain accepts every address; can't be confirmed
        'unknown' => false,    // the mail server didn't answer
    ],

    // Cache results so a re-submitted form doesn't use another credit. Seconds; 0 = off.
    'cache_ttl' => 86400,

    'base_url' => env('MAILVETTED_BASE_URL'),
];

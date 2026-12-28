<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API keys
    |--------------------------------------------------------------------------
    |
    | Create both in the iAlert panel under App → API keys. The secret key
    | (ia_sk_…) sends notifications and must stay on your server. The public
    | key (ia_pk_…) is only used to configure the web SDK in your pages.
    |
    */

    'secret_key' => env('IALERT_SECRET_KEY'),

    'public_key' => env('IALERT_PUBLIC_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Verified users
    |--------------------------------------------------------------------------
    |
    | The app's identity secret (panel → App → Verified users). It signs your
    | user ids so that a device cannot register as somebody else.
    |
    */

    'identity_secret' => env('IALERT_IDENTITY_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | HTTP client
    |--------------------------------------------------------------------------
    |
    | "retries" is how often a request is tried again after a connection
    | error, a rate limit or a server error. Repeated sends carry the same
    | Idempotency-Key, so a retry never sends a notification twice.
    |
    */

    'base_url' => env('IALERT_BASE_URL', 'https://api.ialert.ir/api/v1'),

    'timeout' => (int) env('IALERT_TIMEOUT', 10),

    'retries' => (int) env('IALERT_RETRIES', 2),

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | With a signing secret set, the package registers a POST route at "path"
    | that verifies iAlert's signature and dispatches an event. Separate two
    | secrets with a comma while you change them.
    |
    */

    'webhook' => [
        'secret' => env('IALERT_WEBHOOK_SECRET'),
        'path' => env('IALERT_WEBHOOK_PATH', 'ialert/webhook'),
        'middleware' => [],
        // Seconds a signature stays valid.
        'tolerance' => 300,
    ],

];

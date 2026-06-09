<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Outbound HTTPS verification
    |--------------------------------------------------------------------------
    |
    | Controls Laravel's HTTP client SSL verification for all outbound requests
    | (including Prism → Anthropic). Set to "false" to disable, or a path to a
    | CA bundle .pem file. When null, the app auto-uses bootstrap/certs/cacert.pem
    | if php.ini does not define curl.cainfo / openssl.cafile.
    |
    */
    'verify' => env('HTTP_VERIFY'),
];

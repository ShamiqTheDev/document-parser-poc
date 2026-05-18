<?php

return [
    /*
    |--------------------------------------------------------------------------
    | PDF renderer
    |--------------------------------------------------------------------------
    |
    | 'browsershot' — production: HTML→Chromium→PDF via Spatie Browsershot.
    |                 Requires Node + Puppeteer/Chromium (see README).
    | 'stub'        — returns a fixed placeholder PDF. Used in tests and as a
    |                 fallback when Chromium is unavailable.
    */
    'renderer' => env('PDF_RENDERER', 'stub'),

    'browsershot' => [
        'node_binary' => env('PDF_NODE_BINARY'),
        'chrome_path' => env('PDF_CHROME_PATH'),
        'npm_binary' => env('PDF_NPM_BINARY'),
    ],
];

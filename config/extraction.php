<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Extraction script time limit
    |--------------------------------------------------------------------------
    |
    | The Extractor agent runs multiple Prism + Anthropic tool-use rounds per
    | document chunk. Override php.ini max_execution_time for that endpoint.
    |
    */
    'max_execution_time' => (int) env('EXTRACTION_MAX_EXECUTION_TIME', 600),
];

<?php

return [
    'path' => env('CASE_CATALOG_JSON_PATH', storage_path('app/data/return_cases.json')),
    'supplemental_markdown_path' => env('CASE_CATALOG_MARKDOWN_PATH', storage_path('app/data/cases_all_screenshots_long.md')),
    'featured_limit' => 6,
];

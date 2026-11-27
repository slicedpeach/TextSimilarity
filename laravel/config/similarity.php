<?php

return [
    'python_api_url' => env('PYTHON_API_URL', 'http://127.0.0.1:8001'),
    'python_api_timeout' => (int) env('PYTHON_API_TIMEOUT', 60),
    'python_api_crawl_timeout' => (int) env('PYTHON_API_CRAWL_TIMEOUT', 300),
];
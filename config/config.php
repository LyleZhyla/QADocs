<?php

declare(strict_types=1);

$scriptDirectory = isset($_SERVER['SCRIPT_NAME'])
    ? rtrim(str_replace('\\', '/', dirname((string) $_SERVER['SCRIPT_NAME'])), '/')
    : '/QADocs';
$requestScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$requestHost = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$detectedUrl = $requestScheme . '://' . $requestHost . ($scriptDirectory === '/' ? '' : $scriptDirectory);

return [
    'app_name' => 'QA-Docs',
    'app_url' => rtrim((string) (getenv('APP_URL') ?: $detectedUrl), '/'),
    'db' => [
        'host' => (string) (getenv('DB_HOST') ?: '127.0.0.1'),
        'port' => (int) (getenv('DB_PORT') ?: 3307),
        'name' => (string) (getenv('DB_NAME') ?: 'qadocs'),
        'user' => (string) (getenv('DB_USER') ?: 'root'),
        'pass' => (string) (getenv('DB_PASS') ?: ''),
    ],
    'upload_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads',
    'max_upload_bytes' => 10 * 1024 * 1024,
];


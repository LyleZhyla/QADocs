<?php

declare(strict_types=1);

$scriptDirectory = isset($_SERVER['SCRIPT_NAME'])
    ? rtrim(str_replace('\\', '/', dirname((string) $_SERVER['SCRIPT_NAME'])), '/')
    : '/QADocs';
$requestScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$requestHost = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$detectedUrl = $requestScheme . '://' . $requestHost . ($scriptDirectory === '/' ? '' : $scriptDirectory);
$dbHost = (string) (getenv('DB_HOST') ?: '127.0.0.1');
$dbPortValue = getenv('DB_PORT');
$dbPortExplicit = $dbPortValue !== false && trim((string) $dbPortValue) !== '';
$autoSetupValue = getenv('AUTO_SETUP');
$localDatabaseHost = in_array(strtolower($dbHost), ['127.0.0.1', 'localhost', '::1'], true);

return [
    'app_name' => 'QA-Docs',
    'app_url' => rtrim((string) (getenv('APP_URL') ?: $detectedUrl), '/'),
    'db' => [
        'host' => $dbHost,
        'port' => (int) ($dbPortExplicit ? $dbPortValue : 3306),
        'port_explicit' => $dbPortExplicit,
        'name' => (string) (getenv('DB_NAME') ?: 'qadocs'),
        'user' => (string) (getenv('DB_USER') ?: 'root'),
        'pass' => (string) (getenv('DB_PASS') ?: ''),
        'auto_setup' => $autoSetupValue === false
            ? $localDatabaseHost
            : filter_var($autoSetupValue, FILTER_VALIDATE_BOOL),
    ],
    'upload_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads',
    'max_upload_bytes' => 10 * 1024 * 1024,
];


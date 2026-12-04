<?php

declare(strict_types=1);

function db(): PDO
{
    static $connection = null;
    global $config;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $db = $config['db'];
    $ports = [(int) $db['port']];
    if (!$db['port_explicit']) {
        foreach ([3306, 3307] as $fallbackPort) {
            if (!in_array($fallbackPort, $ports, true)) {
                $ports[] = $fallbackPort;
            }
        }
    }

    $lastException = null;
    foreach ($ports as $port) {
        try {
            $serverDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $port);
            $candidate = new PDO($serverDsn, $db['user'], $db['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $exception) {
            $lastException = $exception;
            continue;
        }

        prepare_database($candidate, $db);
        $config['db']['port'] = $port;
        return $connection = $candidate;
    }

    throw $lastException ?? new RuntimeException('MySQL is not available.');
}

function prepare_database(PDO $connection, array $db): void
{
    $databaseName = (string) $db['name'];
    if (!preg_match('/^[A-Za-z0-9_]+$/', $databaseName)) {
        throw new RuntimeException('DB_NAME may contain only letters, numbers, and underscores.');
    }

    if ($db['auto_setup']) {
        $connection->exec("CREATE DATABASE IF NOT EXISTS `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
    $connection->exec("USE `{$databaseName}`");

    $tableCount = qadocs_table_count($connection);
    if ($tableCount === 8) {
        return;
    }
    if (!$db['auto_setup']) {
        throw new RuntimeException('The QA-Docs database has not been initialized.');
    }
    if ($tableCount !== 0) {
        throw new RuntimeException('The QA-Docs database is incomplete. Use the manual recovery installer to repair it.');
    }

    $lockAcquired = (int) $connection->query("SELECT GET_LOCK('qadocs_first_run_setup', 15)")->fetchColumn() === 1;
    if (!$lockAcquired) {
        throw new RuntimeException('The first-run database setup is busy. Refresh the page in a few seconds.');
    }

    try {
        $tableCount = qadocs_table_count($connection);
        if ($tableCount === 0) {
            $schemaPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql';
            $schema = file_get_contents($schemaPath);
            if ($schema === false || trim($schema) === '') {
                throw new RuntimeException('The database schema could not be read.');
            }
            $connection->exec($schema);
        } elseif ($tableCount !== 8) {
            throw new RuntimeException('The QA-Docs database is incomplete. Use the manual recovery installer to repair it.');
        }
    } finally {
        $connection->query("SELECT RELEASE_LOCK('qadocs_first_run_setup')");
    }
}

function qadocs_table_count(PDO $connection): int
{
    $tables = [
        'users', 'documents', 'document_versions', 'document_comments',
        'template_requests', 'quality_manual_sections', 'qa_events', 'activity_logs',
    ];
    $placeholders = implode(',', array_fill(0, count($tables), '?'));
    $statement = $connection->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ({$placeholders})");
    $statement->execute($tables);
    return (int) $statement->fetchColumn();
}

function db_available(): bool
{
    try {
        db()->query('SELECT 1');
        return true;
    } catch (Throwable) {
        return false;
    }
}


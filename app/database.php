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
        migrate_workflow_schema($connection);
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
            migrate_workflow_schema($connection);
        } elseif ($tableCount !== 8) {
            throw new RuntimeException('The QA-Docs database is incomplete. Use the manual recovery installer to repair it.');
        }
    } finally {
        $connection->query("SELECT RELEASE_LOCK('qadocs_first_run_setup')");
    }
}

/** Keep existing installations current without destroying user data. */
function migrate_workflow_schema(PDO $connection): void
{
    $roleType = (string) $connection->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'role'")->fetchColumn();
    if (!str_contains($roleType, 'qa_director')) {
        $connection->exec("ALTER TABLE users MODIFY role ENUM('admin','qa_director','dco','dcc','office') NOT NULL DEFAULT 'office'");
    }

    $statusType = (string) $connection->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'documents' AND column_name = 'status'")->fetchColumn();
    if (!str_contains($statusType, 'for_dcc_review')) {
        $connection->exec("ALTER TABLE documents MODIFY status ENUM('draft','under_review','changes_requested','approved','active','superseded','for_dcc_review','returned_by_dcc','for_dco_review','under_dco_review','for_revision','resubmitted','endorsed_to_qa_director','under_final_review','returned_by_qa_director','rejected','approved_for_printing','released','archived') NOT NULL DEFAULT 'draft'");
        $connection->exec("UPDATE documents SET status = CASE status WHEN 'under_review' THEN 'for_dco_review' WHEN 'changes_requested' THEN 'for_revision' WHEN 'approved' THEN 'approved_for_printing' WHEN 'active' THEN 'released' WHEN 'superseded' THEN 'archived' ELSE status END");
        $connection->exec("ALTER TABLE documents MODIFY status ENUM('draft','for_dcc_review','returned_by_dcc','for_dco_review','under_dco_review','for_revision','resubmitted','endorsed_to_qa_director','under_final_review','returned_by_qa_director','rejected','approved_for_printing','released','archived') NOT NULL DEFAULT 'draft'");
    }

    foreach (['released_at' => 'DATETIME NULL', 'archived_at' => 'DATETIME NULL'] as $column => $definition) {
        if (!database_column_exists($connection, 'documents', $column)) {
            $connection->exec("ALTER TABLE documents ADD {$column} {$definition}");
        }
    }
    if (!database_column_exists($connection, 'document_versions', 'is_locked')) {
        $connection->exec('ALTER TABLE document_versions ADD is_locked TINYINT(1) NOT NULL DEFAULT 0');
    }

    $connection->exec("CREATE TABLE IF NOT EXISTS approvals (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, document_id BIGINT UNSIGNED NOT NULL,
        document_version_id BIGINT UNSIGNED NOT NULL, submission_id BIGINT UNSIGNED NULL,
        approver_id BIGINT UNSIGNED NOT NULL, approval_level ENUM('FINAL_APPROVAL') NOT NULL DEFAULT 'FINAL_APPROVAL',
        decision ENUM('APPROVED','RETURNED','REJECTED') NOT NULL, remarks TEXT NULL,
        decided_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_approval_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
        CONSTRAINT fk_approval_version FOREIGN KEY (document_version_id) REFERENCES document_versions(id),
        CONSTRAINT fk_approval_user FOREIGN KEY (approver_id) REFERENCES users(id),
        INDEX idx_approval_document (document_id, decided_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $connection->exec("CREATE TABLE IF NOT EXISTS document_status_history (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, document_id BIGINT UNSIGNED NOT NULL,
        document_version_id BIGINT UNSIGNED NULL, from_status VARCHAR(40) NULL, to_status VARCHAR(40) NOT NULL,
        changed_by BIGINT UNSIGNED NOT NULL, remarks TEXT NULL, changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_history_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
        CONSTRAINT fk_history_version FOREIGN KEY (document_version_id) REFERENCES document_versions(id) ON DELETE SET NULL,
        CONSTRAINT fk_history_user FOREIGN KEY (changed_by) REFERENCES users(id),
        INDEX idx_history_document (document_id, changed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $connection->exec("CREATE TABLE IF NOT EXISTS notifications (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
        document_id BIGINT UNSIGNED NULL, message VARCHAR(255) NOT NULL, read_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        CONSTRAINT fk_notification_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
        INDEX idx_notification_user (user_id, read_at, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $check = $connection->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $check->execute(['qa.director@tau.edu.ph']);
    if (!$check->fetchColumn()) {
        $hash = '$2y$10$mmPNyLF/Bani4Y69GzBzIOBu5LiwS98OBzwnbkFA2LR2us3/DS0Fm';
        $connection->prepare("INSERT INTO users (name,email,password,role,office,avatar_color) VALUES ('QA Director', ?, ?, 'qa_director', 'Quality Assurance Office', '#9D174D')")
            ->execute(['qa.director@tau.edu.ph', $hash]);
    }
}

function database_column_exists(PDO $connection, string $table, string $column): bool
{
    $stmt = $connection->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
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


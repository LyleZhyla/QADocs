<?php

declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('The installer is available only from localhost.');
}

$message = null;
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $dbConfig = $config['db'];
        $serverDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbConfig['host'], $dbConfig['port']);
        $pdo = new PDO($serverDsn, $dbConfig['user'], $dbConfig['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $databaseName = str_replace('`', '', $dbConfig['name']);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$databaseName}`");
        $schema = file_get_contents(__DIR__ . '/database/schema.sql');
        if ($schema === false) {
            throw new RuntimeException('The database schema could not be read.');
        }
        $pdo->exec($schema);
        $message = 'Installation complete. You can now sign in using any demo account.';
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Install QA-Docs</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="setup-body">
<main class="setup-card">
    <div class="brand-mark">QA</div>
    <p class="eyebrow">Local setup</p>
    <h1>Install QA-Docs</h1>
    <p>This creates the <strong><?= e($config['db']['name']) ?></strong> database, tables, demo users, and sample records. Existing QA-Docs tables will be replaced.</p>
    <?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <?php if ($message): ?>
        <a class="btn btn-primary btn-block" href="<?= e(page_url('login')) ?>">Go to sign in</a>
    <?php else: ?>
        <form method="post">
            <?= csrf_field() ?>
            <button class="btn btn-primary btn-block" type="submit">Create database and sample data</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>


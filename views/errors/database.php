<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QA-Docs Setup</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="setup-body">
<main class="setup-card">
    <div class="brand-mark">QA</div>
    <p class="eyebrow">Database connection needed</p>
    <h1>Finish the local setup</h1>
    <p>QA-Docs could not connect to MySQL. Start Apache and MySQL in XAMPP, then run the guided installer.</p>
    <a class="btn btn-primary btn-block" href="<?= e(url('install.php')) ?>">Open installer</a>
    <p class="setup-note">Using custom credentials? Set the DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS environment variables first.</p>
</main>
</body>
</html>


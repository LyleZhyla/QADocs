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
    <p class="eyebrow">MySQL connection needed</p>
    <h1>Start the database service</h1>
    <p>QA-Docs sets itself up automatically. Start <strong>Apache</strong> and <strong>MySQL</strong> in XAMPP, then refresh this page.</p>
    <a class="btn btn-primary btn-block" href="<?= e(url()) ?>">Try again</a>
    <p class="setup-note">Ports 3306 and 3307 are detected automatically. For a custom MySQL server, configure DB_HOST, DB_PORT, DB_NAME, DB_USER, and DB_PASS.</p>
</main>
</body>
</html>


<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b3b2e">
    <title>Sign in | QA-Docs</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="login-body">
<main class="login-shell">
    <section class="login-story">
        <div class="login-brand">
            <div class="brand-mark brand-mark-light">QA</div>
            <div><strong>QA-Docs</strong><span>Tarlac Agricultural University</span></div>
        </div>
        <div class="login-copy">
            <p class="eyebrow eyebrow-light">Document control, made accountable</p>
            <h1>One trusted place for every quality document.</h1>
            <p>Route reviews, control versions, request editable forms, and monitor the Quality Manual without passing paper from office to office.</p>
        </div>
        <div class="login-proof">
            <div><strong>Controlled</strong><span>Only current approved copies stay active.</span></div>
            <div><strong>Traceable</strong><span>Every upload, comment, and decision has a trail.</span></div>
            <div><strong>Accessible</strong><span>Simple workflows for every campus office.</span></div>
        </div>
    </section>

    <section class="login-panel">
        <div class="login-form-wrap">
            <p class="eyebrow">Secure campus workspace</p>
            <h2>Welcome back</h2>
            <p class="muted">Use your assigned QA-Docs account to continue.</p>

            <?php foreach (consume_flashes() as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endforeach; ?>

            <form class="stack-form" method="post" action="<?= e(url('index.php?action=login')) ?>">
                <?= csrf_field() ?>
                <label>Email address
                    <input type="email" name="email" autocomplete="email" placeholder="name@tau.edu.ph" required autofocus>
                </label>
                <label>Password
                    <div class="password-field">
                        <input id="login-password" type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required>
                        <button class="text-button" type="button" data-toggle-password="login-password">Show</button>
                    </div>
                </label>
                <button class="btn btn-primary btn-block btn-large" type="submit">Sign in to QA-Docs</button>
            </form>

            <div class="demo-accounts">
                <div class="demo-heading"><span>Demo access</span><small>Password: password</small></div>
                <button type="button" data-demo-email="admin@qadocs.test"><span class="demo-role">Administrator</span><span>admin@qadocs.test</span></button>
                <button type="button" data-demo-email="dco@qadocs.test"><span class="demo-role">DCO reviewer</span><span>dco@qadocs.test</span></button>
                <button type="button" data-demo-email="dcc@qadocs.test"><span class="demo-role">Coordinator</span><span>dcc@qadocs.test</span></button>
                <button type="button" data-demo-email="office@qadocs.test"><span class="demo-role">Office user</span><span>office@qadocs.test</span></button>
            </div>
        </div>
    </section>
</main>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>


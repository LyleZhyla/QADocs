<?php
$oldEmail = (string) ($_SESSION['old_email'] ?? '');
unset($_SESSION['old_email']);
?>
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
        <div class="login-grid" aria-hidden="true"></div>
        <div class="login-orb login-orb-one" aria-hidden="true"></div>
        <div class="login-orb login-orb-two" aria-hidden="true"></div>
        <div class="login-brand">
            <div class="brand-mark brand-mark-light">QA</div>
            <div><strong>QA-Docs</strong><span>Tarlac Agricultural University</span></div>
            <span class="campus-system-badge">Quality Assurance Office</span>
        </div>

        <div class="login-copy">
            <p class="eyebrow eyebrow-light">Secure document control workspace</p>
            <h1>Every quality document, under control.</h1>
            <p>Route reviews, control versions, request editable forms, and monitor the Quality Manual from one accountable campus workspace.</p>

            <div class="login-workflow" aria-label="Document approval workflow">
                <div class="workflow-preview-item complete"><span>1</span><div><strong>Submitted</strong><small>Registered by campus office</small></div></div>
                <i aria-hidden="true"></i>
                <div class="workflow-preview-item current"><span>2</span><div><strong>DCO review</strong><small>Checked and commented</small></div></div>
                <i aria-hidden="true"></i>
                <div class="workflow-preview-item"><span>3</span><div><strong>Approved</strong><small>Released as controlled copy</small></div></div>
            </div>
        </div>

        <div class="login-proof">
            <div><span class="proof-icon">✓</span><p><strong>Controlled</strong><span>Current versions only</span></p></div>
            <div><span class="proof-icon">⌁</span><p><strong>Traceable</strong><span>Complete decision trail</span></p></div>
            <div><span class="proof-icon">◈</span><p><strong>Role-based</strong><span>Access by responsibility</span></p></div>
        </div>
    </section>

    <section class="login-panel">
        <div class="login-form-wrap login-card">
            <div class="login-card-heading">
                <span class="secure-login-icon" aria-hidden="true"><?= icon('document', 22) ?></span>
                <div><p class="eyebrow">Authorized access</p><span>TAU Quality Assurance Office</span></div>
            </div>
            <h2>Sign in to QA-Docs</h2>
            <p class="muted">Enter your assigned account to open your document workspace.</p>

            <?php foreach (consume_flashes() as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert" aria-live="polite"><?= e($flash['message']) ?></div>
            <?php endforeach; ?>

            <form class="stack-form login-form" method="post" action="<?= e(url('index.php?action=login')) ?>" data-login-form>
                <?= csrf_field() ?>
                <label>Email address
                    <span class="login-input-wrap">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v16H4zM4 7l8 6 8-6"/></svg>
                        <input type="email" name="email" autocomplete="email" value="<?= e($oldEmail) ?>" placeholder="name@tau.edu.ph" required autofocus>
                    </span>
                </label>
                <label>Password
                    <div class="password-field">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 10h12v10H6zM8 10V7a4 4 0 0 1 8 0v3"/></svg>
                        <input id="login-password" type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required>
                        <button class="text-button" type="button" data-toggle-password="login-password">Show</button>
                    </div>
                </label>
                <div class="login-options">
                    <label class="check-control"><input type="checkbox" name="remember_email" value="1" data-remember-email><span></span>Remember my email</label>
                    <small>Need help? Contact your DCO.</small>
                </div>
                <button class="btn btn-primary btn-block btn-large" type="submit">Sign in securely</button>
            </form>

            <div class="demo-accounts">
                <div class="demo-heading"><span>Try a demo role</span><small>All use: <b>password</b></small></div>
                <div class="demo-account-grid">
                    <button type="button" data-demo-email="admin@qadocs.test"><span class="demo-avatar admin">AD</span><span><b>Administrator</b><small>Full access</small></span></button>
                    <button type="button" data-demo-email="dco@qadocs.test"><span class="demo-avatar dco">DO</span><span><b>DCO reviewer</b><small>Review & approve</small></span></button>
                    <button type="button" data-demo-email="dcc@qadocs.test"><span class="demo-avatar dcc">DC</span><span><b>Coordinator</b><small>Route & request</small></span></button>
                    <button type="button" data-demo-email="office@qadocs.test"><span class="demo-avatar office">OU</span><span><b>Office user</b><small>Submit & track</small></span></button>
                </div>
            </div>

            <p class="login-privacy"><span aria-hidden="true">●</span> Protected by role-based access and secure session controls.</p>
        </div>
    </section>
</main>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>

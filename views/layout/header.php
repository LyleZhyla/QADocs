<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b3b2e">
    <title><?= e($pageTitle) ?> | QA-Docs</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="sidebar-brand" href="<?= e(page_url('dashboard')) ?>">
            <div class="brand-mark brand-mark-light">QA</div>
            <div><strong>QA-Docs</strong><span>Document Control</span></div>
        </a>
        <nav class="sidebar-nav" aria-label="Main navigation">
            <p class="nav-label">Workspace</p>
            <a class="<?= $page === 'dashboard' ? 'active' : '' ?>" href="<?= e(page_url('dashboard')) ?>"><?= icon('dashboard') ?><span>Overview</span></a>
            <a class="<?= in_array($page, ['documents', 'document', 'new-document'], true) ? 'active' : '' ?>" href="<?= e(page_url('documents')) ?>"><?= icon('document') ?><span>Documents</span></a>
            <a class="<?= $page === 'requests' ? 'active' : '' ?>" href="<?= e(page_url('requests')) ?>"><?= icon('request') ?><span>Template Requests</span></a>
            <?php if (has_role('dco', 'dcc', 'qa_director')): ?>
                <?php
                if (has_role('dcc')) { $countStmt=db()->prepare("SELECT COUNT(*) FROM documents WHERE office=? AND status IN ('for_dcc_review','resubmitted')"); $countStmt->execute([user()['office']]); $reviewCount=(int)$countStmt->fetchColumn(); }
                elseif (has_role('qa_director')) { $reviewCount=(int)db()->query("SELECT COUNT(*) FROM documents WHERE status IN ('endorsed_to_qa_director','under_final_review')")->fetchColumn(); }
                else { $reviewCount=(int)db()->query("SELECT COUNT(*) FROM documents WHERE status IN ('for_dco_review','under_dco_review','returned_by_qa_director','approved_for_printing')")->fetchColumn(); }
                ?>
                <a class="<?= $page === 'approvals' ? 'active' : '' ?>" href="<?= e(page_url('approvals')) ?>"><?= icon('approval') ?><span><?= has_role('qa_director') ? 'Final Approvals' : 'Review Queue' ?></span><?php if ($reviewCount): ?><b class="nav-count"><?= $reviewCount ?></b><?php endif; ?></a>
            <?php endif; ?>
            <p class="nav-label">Monitor</p>
            <a class="<?= $page === 'manual' ? 'active' : '' ?>" href="<?= e(page_url('manual')) ?>"><?= icon('manual') ?><span>Quality Manual</span></a>
            <a class="<?= $page === 'calendar' ? 'active' : '' ?>" href="<?= e(page_url('calendar')) ?>"><?= icon('calendar') ?><span>QA Calendar</span></a>
            <a class="<?= $page === 'reports' ? 'active' : '' ?>" href="<?= e(page_url('reports')) ?>"><?= icon('report') ?><span>Reports</span></a>
            <?php if (has_role('admin')): ?>
                <p class="nav-label">Administration</p>
                <a class="<?= $page === 'users' ? 'active' : '' ?>" href="<?= e(page_url('users')) ?>"><?= icon('users') ?><span>Users & Roles</span></a>
                <a class="<?= $page === 'audit-logs' ? 'active' : '' ?>" href="<?= e(page_url('audit-logs')) ?>"><?= icon('report') ?><span>Audit Logs</span></a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-foot">
            <div class="mini-profile">
                <span class="avatar" style="--avatar: <?= e(user()['avatar_color']) ?>"><?= e(initials(user()['name'])) ?></span>
                <span><strong><?= e(user()['name']) ?></strong><small><?= e(role_label(user()['role'])) ?></small></span>
            </div>
            <a class="logout-link" href="<?= e(page_url('logout')) ?>" title="Sign out"><?= icon('logout') ?></a>
        </div>
    </aside>

    <div class="main-shell">
        <header class="topbar">
            <button class="icon-button menu-toggle" type="button" data-sidebar-toggle aria-label="Open navigation"><?= icon('menu') ?></button>
            <div class="global-search">
                <?= icon('search', 18) ?>
                <input id="global-search" type="search" placeholder="Search documents by title or code" aria-label="Search documents">
                <span class="keyboard-hint">/</span>
            </div>
            <div class="topbar-actions">
                <?php $notificationStmt=db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL'); $notificationStmt->execute([user()['id']]); $notificationCount=(int)$notificationStmt->fetchColumn(); ?>
                <a class="icon-button notification-button" href="<?= e(page_url('notifications')) ?>" aria-label="Notifications"><?= icon('bell') ?><?php if($notificationCount): ?><b class="nav-count"><?= $notificationCount ?></b><?php endif; ?></a>
                <div class="topbar-user"><span class="avatar" style="--avatar: <?= e(user()['avatar_color']) ?>"><?= e(initials(user()['name'])) ?></span><span><strong><?= e(user()['name']) ?></strong><small><?= e(user()['office']) ?></small></span></div>
            </div>
        </header>

        <main class="content">
            <?php foreach ($flashes as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" data-dismissible><?= e($flash['message']) ?><button type="button" aria-label="Dismiss">×</button></div>
            <?php endforeach; ?>


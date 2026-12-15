<?php

declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

if (!db_available()) {
    require __DIR__ . '/views/errors/database.php';
    exit;
}

$action = trim((string) ($_GET['action'] ?? ''));
if ($action !== '') {
    handle_action($action);
}

$page = trim((string) ($_GET['page'] ?? (logged_in() ? 'dashboard' : 'login')));

if ($page === 'logout') {
    $_SESSION = [];
    session_destroy();
    redirect(page_url('login'));
}

if ($page === 'login') {
    if (logged_in()) {
        redirect(page_url('dashboard'));
    }
    require __DIR__ . '/views/login.php';
    exit;
}

require_auth();

$allowedPages = ['dashboard', 'documents', 'document', 'new-document', 'requests', 'approvals', 'manual', 'calendar', 'reports', 'users', 'audit-logs', 'notifications'];
if (!in_array($page, $allowedPages, true)) {
    http_response_code(404);
    $page = 'dashboard';
}

if (in_array($page, ['users', 'audit-logs'], true) && !has_role('admin')) {
    http_response_code(403);
    require __DIR__ . '/views/errors/403.php';
    exit;
}

if ($page === 'new-document' && !has_role('office', 'dcc', 'dco')) {
    http_response_code(403);
    require __DIR__ . '/views/errors/403.php';
    exit;
}

if ($page === 'approvals' && !has_role('dco', 'dcc', 'qa_director')) {
    http_response_code(403);
    require __DIR__ . '/views/errors/403.php';
    exit;
}

if ($page === 'document') {
    $accessStmt = db()->prepare('SELECT id,status,confidentiality,office,owner_id FROM documents WHERE id=?');
    $accessStmt->execute([(int) ($_GET['id'] ?? 0)]);
    $accessDocument = $accessStmt->fetch();
    if ($accessDocument && !can_access_document($accessDocument)) {
        http_response_code(403);
        require __DIR__ . '/views/errors/403.php';
        exit;
    }
}

$titles = [
    'dashboard' => 'Overview',
    'documents' => 'Document Repository',
    'document' => 'Document Details',
    'new-document' => 'Register Document',
    'requests' => 'Template Requests',
    'approvals' => 'Review & Approvals',
    'manual' => 'Quality Manual',
    'calendar' => 'QA Calendar',
    'reports' => 'Reports & Analytics',
    'users' => 'User Management',
    'audit-logs' => 'Audit Logs',
    'notifications' => 'Notifications',
];
$pageTitle = $titles[$page] ?? 'QA-Docs';
$flashes = consume_flashes();

require __DIR__ . '/views/layout/header.php';
require __DIR__ . '/views/pages/' . $page . '.php';
require __DIR__ . '/views/layout/footer.php';


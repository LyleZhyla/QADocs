<?php

declare(strict_types=1);

function handle_action(string $action): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Method not allowed.');
    }

    verify_csrf();

    try {
        match ($action) {
            'login' => action_login(),
            'create_document' => action_create_document(),
            'add_comment' => action_add_comment(),
            'upload_version' => action_upload_version(),
            'request_template' => action_request_template(),
            'review_document' => action_review_document(),
            'update_request' => action_update_request(),
            'create_event' => action_create_event(),
            'create_user' => action_create_user(),
            'export_report' => action_export_report(),
            default => throw new RuntimeException('Unknown action.'),
        };
    } catch (Throwable $exception) {
        flash('danger', $exception->getMessage());
        redirect($_SERVER['HTTP_REFERER'] ?? page_url('dashboard'));
    }
}

function action_export_report(): never
{
    require_auth();

    $filters = apply_report_access_scope(report_filters($_POST));
    [$where, $params] = report_document_conditions($filters);
    $sql = "SELECT d.code, d.title, d.category, d.office, d.current_version, d.status,
                   d.confidentiality, u.name owner_name, d.effective_date, d.review_date,
                   d.created_at, d.updated_at
            FROM documents d
            JOIN users u ON u.id = d.owner_id
            WHERE {$where}
            ORDER BY d.updated_at DESC";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $scope = $filters['office'] !== '' ? $filters['office'] : 'all offices';
    log_activity('exported', 'report', null, sprintf(
        'exported document report from %s to %s for %s',
        $filters['dateFrom'],
        $filters['dateTo'],
        $scope
    ));

    $filename = sprintf('qadocs-document-report-%s.csv', date('Y-m-d-His'));
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $output = fopen('php://output', 'wb');
    if ($output === false) {
        throw new RuntimeException('The report export could not be created.');
    }
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Document Code', 'Title', 'Category', 'Owner Office', 'Version', 'Status', 'Confidentiality', 'Owner', 'Effective Date', 'Review Date', 'Created', 'Last Updated']);
    while ($row = $stmt->fetch()) {
        $cells = [
            $row['code'], $row['title'], status_label($row['category']), $row['office'],
            $row['current_version'], status_label($row['status']), status_label($row['confidentiality']),
            $row['owner_name'], $row['effective_date'], $row['review_date'], $row['created_at'], $row['updated_at'],
        ];
        fputcsv($output, array_map('report_csv_cell', $cells));
    }
    fclose($output);
    exit;
}

function report_csv_cell(mixed $value): string
{
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}

function action_login(): never
{
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = db()->prepare('SELECT id, password, is_active FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $account = $stmt->fetch();

    if (!$account || !(bool) $account['is_active'] || !password_verify($password, $account['password'])) {
        $_SESSION['old_email'] = $email;
        throw new RuntimeException('The email or password is incorrect.');
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $account['id'];
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$account['id']]);
    flash('success', 'Welcome back. Your document workspace is ready.');
    redirect(page_url('dashboard'));
}

function action_create_document(): never
{
    require_auth();
    $title = trim((string) ($_POST['title'] ?? ''));
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $category = (string) ($_POST['category'] ?? 'other');
    $office = trim((string) ($_POST['office'] ?? user()['office']));
    $description = trim((string) ($_POST['description'] ?? ''));
    $confidentiality = (string) ($_POST['confidentiality'] ?? 'internal');
    $version = trim((string) ($_POST['version'] ?? '1.0'));

    $allowedCategories = ['quality_manual', 'procedure', 'form', 'policy', 'accreditation', 'report', 'other'];
    $allowedConfidentiality = ['public', 'internal', 'restricted'];
    if ($title === '' || $code === '' || $office === '') {
        throw new RuntimeException('Document code, title, and owner office are required.');
    }
    if (!in_array($category, $allowedCategories, true) || !in_array($confidentiality, $allowedConfidentiality, true)) {
        throw new RuntimeException('Invalid document classification.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO documents (code, title, category, office, description, current_version, status, confidentiality, owner_id, reviewer_id, review_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $reviewer = find_default_reviewer();
        $status = !empty($_FILES['document_file']['name']) ? 'under_review' : 'draft';
        $reviewDate = $_POST['review_date'] ?: null;
        $stmt->execute([$code, $title, $category, $office, $description, $version, $status, $confidentiality, user()['id'], $reviewer, $reviewDate]);
        $documentId = (int) $pdo->lastInsertId();

        if (!empty($_FILES['document_file']['name'])) {
            $file = store_uploaded_file($_FILES['document_file']);
            $versionStmt = $pdo->prepare('INSERT INTO document_versions (document_id, version, file_name, stored_name, mime_type, file_size, change_summary, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $versionStmt->execute([$documentId, $version, $file['original'], $file['stored'], $file['mime'], $file['size'], 'Initial submission', user()['id']]);
        }

        log_activity('registered', 'document', $documentId, 'registered ' . $code . ' — ' . $title);
        $pdo->commit();
        flash('success', 'Document registered successfully.');
        redirect(page_url('document', ['id' => $documentId]));
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function action_add_comment(): never
{
    require_auth();
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if ($documentId < 1 || $comment === '') {
        throw new RuntimeException('Write a comment before submitting.');
    }
    $stmt = db()->prepare('INSERT INTO document_comments (document_id, user_id, comment, comment_type) VALUES (?, ?, ?, ?)');
    $type = has_role('admin', 'dco') ? 'revision' : 'comment';
    $stmt->execute([$documentId, user()['id'], $comment, $type]);
    log_activity('commented', 'document', $documentId, 'added a review comment');
    flash('success', 'Comment added to the review trail.');
    redirect(page_url('document', ['id' => $documentId]));
}

function action_upload_version(): never
{
    require_auth();
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $version = trim((string) ($_POST['version'] ?? ''));
    $summary = trim((string) ($_POST['change_summary'] ?? ''));
    if ($documentId < 1 || $version === '' || empty($_FILES['document_file']['name'])) {
        throw new RuntimeException('Version number and file are required.');
    }

    $file = store_uploaded_file($_FILES['document_file']);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO document_versions (document_id, version, file_name, stored_name, mime_type, file_size, change_summary, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$documentId, $version, $file['original'], $file['stored'], $file['mime'], $file['size'], $summary, user()['id']]);
        $pdo->prepare("UPDATE documents SET current_version = ?, status = 'under_review', reviewer_id = ? WHERE id = ?")
            ->execute([$version, find_default_reviewer(), $documentId]);
        log_activity('uploaded', 'document', $documentId, 'uploaded document version ' . $version);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
    flash('success', 'New version uploaded and routed for review.');
    redirect(page_url('document', ['id' => $documentId]));
}

function action_request_template(): never
{
    require_auth();
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $purpose = trim((string) ($_POST['purpose'] ?? ''));
    $neededBy = $_POST['needed_by'] ?: null;
    if ($documentId < 1 || $purpose === '') {
        throw new RuntimeException('Select a template and explain how it will be used.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO template_requests (request_number, document_id, requester_id, purpose, needed_by) VALUES (?, ?, ?, ?, ?)');
        $temporaryNumber = 'TMP-' . bin2hex(random_bytes(5));
        $stmt->execute([$temporaryNumber, $documentId, user()['id'], $purpose, $neededBy]);
        $id = (int) $pdo->lastInsertId();
        $requestNumber = sprintf('TR-%s-%04d', date('Y'), $id);
        $pdo->prepare('UPDATE template_requests SET request_number = ? WHERE id = ?')->execute([$requestNumber, $id]);
        log_activity('requested', 'template_request', $id, 'submitted template request ' . $requestNumber);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
    flash('success', 'Template request submitted for DCO review.');
    redirect(page_url('requests'));
}

function action_review_document(): never
{
    require_role('admin', 'dco');
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $decision = (string) ($_POST['decision'] ?? '');
    $note = trim((string) ($_POST['note'] ?? ''));
    if (!in_array($decision, ['approved', 'changes_requested'], true)) {
        throw new RuntimeException('Choose a valid review decision.');
    }
    if ($decision === 'changes_requested' && $note === '') {
        throw new RuntimeException('Add a revision note when requesting changes.');
    }

    $approvedAt = $decision === 'approved' ? date('Y-m-d H:i:s') : null;
    db()->prepare('UPDATE documents SET status = ?, approved_at = ? WHERE id = ?')->execute([$decision, $approvedAt, $documentId]);
    if ($note !== '') {
        db()->prepare('INSERT INTO document_comments (document_id, user_id, comment, comment_type) VALUES (?, ?, ?, ?)')
            ->execute([$documentId, user()['id'], $note, $decision === 'approved' ? 'approval' : 'revision']);
    }
    log_activity($decision === 'approved' ? 'approved' : 'returned', 'document', $documentId, status_label($decision) . ' after document review');
    flash('success', $decision === 'approved' ? 'Document approved.' : 'Document returned with revision notes.');
    redirect(page_url('document', ['id' => $documentId]));
}

function action_update_request(): never
{
    require_role('admin', 'dco');
    $requestId = (int) ($_POST['request_id'] ?? 0);
    $status = (string) ($_POST['status'] ?? '');
    $note = trim((string) ($_POST['response_note'] ?? ''));
    if (!in_array($status, ['approved', 'released', 'rejected', 'completed'], true)) {
        throw new RuntimeException('Choose a valid request status.');
    }
    db()->prepare('UPDATE template_requests SET status = ?, processed_by = ?, processed_at = NOW(), response_note = ? WHERE id = ?')
        ->execute([$status, user()['id'], $note, $requestId]);
    log_activity('processed', 'template_request', $requestId, status_label($status) . ' a template request');
    flash('success', 'Template request updated.');
    redirect(page_url('requests'));
}

function action_create_event(): never
{
    require_role('admin', 'dco');
    $title = trim((string) ($_POST['title'] ?? ''));
    $type = (string) ($_POST['event_type'] ?? 'meeting');
    $start = (string) ($_POST['start_at'] ?? '');
    $returnMonth = (string) ($_POST['return_month'] ?? date('Y-m'));
    if ($title === '' || $start === '') {
        throw new RuntimeException('Event title and start schedule are required.');
    }
    if (!in_array($type, ['audit', 'review', 'training', 'deadline', 'meeting'], true)) {
        throw new RuntimeException('Choose a valid QA activity type.');
    }
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $returnMonth)) {
        $returnMonth = date('Y-m');
    }
    db()->prepare('INSERT INTO qa_events (title, event_type, start_at, end_at, location, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$title, $type, $start, $_POST['end_at'] ?: null, trim((string) ($_POST['location'] ?? '')), trim((string) ($_POST['description'] ?? '')), user()['id']]);
    flash('success', 'QA calendar event created.');
    redirect(page_url('calendar', ['month' => $returnMonth]));
}

function action_create_user(): never
{
    require_role('admin');
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $office = trim((string) ($_POST['office'] ?? ''));
    $role = (string) ($_POST['role'] ?? 'office');
    $password = (string) ($_POST['password'] ?? '');
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $office === '' || strlen($password) < 8) {
        throw new RuntimeException('Complete all account fields and use a password of at least 8 characters.');
    }
    if (!in_array($role, ['admin', 'dco', 'dcc', 'office'], true)) {
        throw new RuntimeException('Invalid account role.');
    }
    db()->prepare('INSERT INTO users (name, email, password, role, office) VALUES (?, ?, ?, ?, ?)')
        ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $office]);
    flash('success', 'User account created.');
    redirect(page_url('users'));
}

function store_uploaded_file(array $file): array
{
    global $config;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The selected file could not be uploaded.');
    }
    if ((int) $file['size'] > $config['max_upload_bytes']) {
        throw new RuntimeException('The file exceeds the 10 MB upload limit.');
    }

    $allowed = [
        'application/pdf' => 'pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/msword' => 'doc',
        'application/vnd.ms-excel' => 'xls',
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only PDF, Word, and Excel documents are allowed.');
    }

    $directory = $config['upload_path'] . DIRECTORY_SEPARATOR . date('Y') . DIRECTORY_SEPARATOR . date('m');
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Upload storage could not be prepared.');
    }
    $stored = date('Y/m/') . bin2hex(random_bytes(18)) . '.' . $allowed[$mime];
    $destination = $config['upload_path'] . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $stored);
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('The file could not be saved.');
    }
    return ['original' => basename((string) $file['name']), 'stored' => $stored, 'mime' => $mime, 'size' => (int) $file['size']];
}

function find_default_reviewer(): ?int
{
    $id = db()->query("SELECT id FROM users WHERE role = 'dco' AND is_active = 1 ORDER BY id LIMIT 1")->fetchColumn();
    return $id ? (int) $id : null;
}

function log_activity(string $action, string $subjectType, ?int $subjectId, string $description): void
{
    $stmt = db()->prepare('INSERT INTO activity_logs (user_id, action, subject_type, subject_id, description) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([user()['id'] ?? null, $action, $subjectType, $subjectId, $description]);
}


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
            'workflow_document' => action_workflow_document(),
            'assign_document_code' => action_assign_document_code(),
            'update_request' => action_update_request(),
            'create_event' => action_create_event(),
            'update_event' => action_update_event(),
            'delete_event' => action_delete_event(),
            'create_user' => action_create_user(),
            'update_user' => action_update_user(),
            'delete_user' => action_delete_user(),
            'mark_notifications_read' => action_mark_notifications_read(),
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
    require_role('office', 'dcc', 'dco');
    $title = trim((string) ($_POST['title'] ?? ''));
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $category = (string) ($_POST['category'] ?? 'other');
    $office = has_role('dco') ? trim((string) ($_POST['office'] ?? user()['office'])) : (string) user()['office'];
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
        $status = !empty($_FILES['document_file']['name']) ? initial_routing_status() : 'draft';
        $reviewDate = $_POST['review_date'] ?: null;
        $stmt->execute([$code, $title, $category, $office, $description, $version, $status, $confidentiality, user()['id'], $reviewer, $reviewDate]);
        $documentId = (int) $pdo->lastInsertId();

        if (!empty($_FILES['document_file']['name'])) {
            $file = store_uploaded_file($_FILES['document_file']);
            $versionStmt = $pdo->prepare('INSERT INTO document_versions (document_id, version, file_name, stored_name, mime_type, file_size, change_summary, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $versionStmt->execute([$documentId, $version, $file['original'], $file['stored'], $file['mime'], $file['size'], 'Initial submission', user()['id']]);
            record_status_history($documentId, null, $status, 'Initial document submission');
            notify_document_transition($documentId, $status);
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
    require_role('office', 'dcc', 'dco', 'qa_director');
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if ($documentId < 1 || $comment === '') {
        throw new RuntimeException('Write a comment before submitting.');
    }
    $document = workflow_document($documentId);
    if (!can_access_document($document)) {
        throw new RuntimeException('You are not authorized to comment on this document.');
    }
    $stmt = db()->prepare('INSERT INTO document_comments (document_id, user_id, comment, comment_type) VALUES (?, ?, ?, ?)');
    $type = has_role('dco', 'qa_director') ? 'revision' : 'comment';
    $stmt->execute([$documentId, user()['id'], $comment, $type]);
    log_activity('commented', 'document', $documentId, 'added a review comment');
    flash('success', 'Comment added to the review trail.');
    redirect(page_url('document', ['id' => $documentId]));
}

function action_upload_version(): never
{
    require_role('office', 'dcc');
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $version = trim((string) ($_POST['version'] ?? ''));
    $summary = trim((string) ($_POST['change_summary'] ?? ''));
    if ($documentId < 1 || $version === '' || empty($_FILES['document_file']['name'])) {
        throw new RuntimeException('Version number and file are required.');
    }

    $document = workflow_document($documentId);
    if (!($document['owner_id'] == user()['id'] || (has_role('dcc') && $document['office'] === user()['office']))) {
        throw new RuntimeException('Only the document owner or the assigned office DCC may upload a revision.');
    }
    if (in_array($document['status'], ['approved_for_printing', 'released', 'archived', 'endorsed_to_qa_director', 'under_final_review'], true)) {
        throw new RuntimeException('This document is locked at its current workflow stage.');
    }

    $file = store_uploaded_file($_FILES['document_file']);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO document_versions (document_id, version, file_name, stored_name, mime_type, file_size, change_summary, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$documentId, $version, $file['original'], $file['stored'], $file['mime'], $file['size'], $summary, user()['id']]);
        $nextStatus = $document['status'] === 'returned_by_dcc' && has_role('office')
            ? 'resubmitted'
            : initial_routing_status();
        $pdo->prepare('UPDATE documents SET current_version = ?, status = ?, reviewer_id = ?, approved_at = NULL WHERE id = ?')
            ->execute([$version, $nextStatus, find_default_reviewer(), $documentId]);
        record_status_history($documentId, $document['status'], $nextStatus, $summary ?: 'Revision uploaded');
        notify_document_transition($documentId, $nextStatus);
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
    require_role('office', 'dcc');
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
    action_workflow_document();
}

function action_workflow_document(): never
{
    require_auth();
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $decision = (string) ($_POST['decision'] ?? '');
    $remarks = trim((string) ($_POST['note'] ?? ''));
    $document = workflow_document($documentId, true);
    $role = (string) user()['role'];
    $status = (string) $document['status'];

    $rules = [
        'dcc' => [
            'return_by_dcc' => [['for_dcc_review', 'resubmitted'], 'returned_by_dcc'],
            'submit_to_dco' => [['for_dcc_review', 'resubmitted'], 'for_dco_review'],
        ],
        'dco' => [
            'start_dco_review' => [['for_dco_review', 'resubmitted', 'returned_by_qa_director'], 'under_dco_review'],
            'request_revision' => [['for_dco_review', 'under_dco_review', 'returned_by_qa_director'], 'for_revision'],
            'reject' => [['for_dco_review', 'under_dco_review', 'returned_by_qa_director'], 'rejected'],
            'endorse' => [['under_dco_review'], 'endorsed_to_qa_director'],
            'release' => [['approved_for_printing'], 'released'],
            'archive' => [['released'], 'archived'],
        ],
        'qa_director' => [
            'start_final_review' => [['endorsed_to_qa_director'], 'under_final_review'],
            'return_by_director' => [['endorsed_to_qa_director', 'under_final_review'], 'returned_by_qa_director'],
            'reject' => [['endorsed_to_qa_director', 'under_final_review'], 'rejected'],
            'final_approve' => [['endorsed_to_qa_director', 'under_final_review'], 'approved_for_printing'],
        ],
    ];
    if (!isset($rules[$role][$decision])) {
        throw new RuntimeException('Your role is not authorized to perform this workflow action.');
    }
    [$allowedFrom, $nextStatus] = $rules[$role][$decision];
    if (!in_array($status, $allowedFrom, true)) {
        throw new RuntimeException('This action is not valid for the document’s current status.');
    }
    if ($role === 'dcc' && $document['office'] !== user()['office']) {
        throw new RuntimeException('DCC users may review documents only from their assigned office.');
    }
    if (in_array($decision, ['return_by_dcc', 'request_revision', 'return_by_director', 'reject', 'final_approve'], true) && $remarks === '') {
        throw new RuntimeException('Remarks are required for returns, rejections, and final approval.');
    }

    $versionId = (int) ($document['latest_version_id'] ?? 0);
    if (in_array($decision, ['submit_to_dco', 'endorse', 'final_approve'], true) && $versionId < 1) {
        throw new RuntimeException('A document version must be uploaded before it can proceed.');
    }
    if ($decision === 'final_approve' && (string) $document['latest_version'] !== (string) $document['current_version']) {
        throw new RuntimeException('Only the latest document version may receive final approval.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $extra = '';
        if ($decision === 'final_approve') {
            $extra = ', approved_at = NOW()';
        } elseif ($decision === 'release') {
            $extra = ', released_at = NOW()';
        } elseif ($decision === 'archive') {
            $extra = ', archived_at = NOW()';
        }
        $transition = $pdo->prepare("UPDATE documents SET status = ?{$extra} WHERE id = ? AND status = ?");
        $transition->execute([$nextStatus, $documentId, $status]);
        if ($transition->rowCount() !== 1) {
            throw new RuntimeException('The document status changed while you were reviewing it. Refresh and try again.');
        }

        if (in_array($decision, ['final_approve', 'return_by_director', 'reject'], true) && $role === 'qa_director') {
            $approvalDecision = match ($decision) { 'final_approve' => 'APPROVED', 'return_by_director' => 'RETURNED', default => 'REJECTED' };
            $pdo->prepare("INSERT INTO approvals (document_id, document_version_id, approver_id, approval_level, decision, remarks) VALUES (?, ?, ?, 'FINAL_APPROVAL', ?, ?)")
                ->execute([$documentId, $versionId, user()['id'], $approvalDecision, $remarks]);
        }
        if ($decision === 'final_approve') {
            $pdo->prepare('UPDATE document_versions SET is_locked = 1 WHERE id = ?')->execute([$versionId]);
        }
        if ($remarks !== '') {
            $type = $decision === 'final_approve' ? 'approval' : (str_contains($decision, 'return') || $decision === 'request_revision' ? 'revision' : 'comment');
            $pdo->prepare('INSERT INTO document_comments (document_id, user_id, comment, comment_type) VALUES (?, ?, ?, ?)')
                ->execute([$documentId, user()['id'], $remarks, $type]);
        }
        record_status_history($documentId, $status, $nextStatus, $remarks ?: status_label($decision));
        notify_document_transition($documentId, $nextStatus);
        log_activity($decision, 'document', $documentId, status_label($decision) . ' — ' . $document['code']);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
    flash('success', 'Document moved to “' . status_label($nextStatus) . '”.');
    redirect(page_url('document', ['id' => $documentId]));
}

function action_assign_document_code(): never
{
    require_role('dco');
    $documentId = (int) ($_POST['document_id'] ?? 0);
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    if ($documentId < 1 || $code === '' || strlen($code) > 50 || !preg_match('/^[A-Z0-9._\/-]+$/', $code)) {
        throw new RuntimeException('Enter a valid document control number using letters, numbers, dots, slashes, underscores, or hyphens.');
    }
    $document = workflow_document($documentId);
    if (!in_array($document['status'], ['for_dco_review', 'under_dco_review', 'returned_by_qa_director'], true)) {
        throw new RuntimeException('The document code may be assigned only during DCO control review.');
    }
    db()->prepare('UPDATE documents SET code=? WHERE id=?')->execute([$code, $documentId]);
    log_activity('assigned_code', 'document', $documentId, 'assigned document control number ' . $code);
    flash('success', 'Document control number assigned.');
    redirect(page_url('document', ['id' => $documentId]));
}

function action_update_request(): never
{
    require_role('dco');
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
    log_activity('created', 'qa_event', (int) db()->lastInsertId(), 'created QA calendar activity ' . $title);
    flash('success', 'QA calendar event created.');
    redirect(page_url('calendar', ['month' => $returnMonth]));
}

function action_update_event(): never
{
    require_role('admin', 'dco');
    $eventId = (int) ($_POST['event_id'] ?? 0);
    $title = trim((string) ($_POST['title'] ?? ''));
    $type = (string) ($_POST['event_type'] ?? 'meeting');
    $start = (string) ($_POST['start_at'] ?? '');
    $end = trim((string) ($_POST['end_at'] ?? '')) ?: null;
    $returnMonth = valid_return_month((string) ($_POST['return_month'] ?? date('Y-m')));
    if ($eventId < 1 || $title === '' || $start === '') {
        throw new RuntimeException('Event title and start schedule are required.');
    }
    if (!in_array($type, ['audit', 'review', 'training', 'deadline', 'meeting'], true)) {
        throw new RuntimeException('Choose a valid QA activity type.');
    }
    if ($end !== null && strtotime($end) < strtotime($start)) {
        throw new RuntimeException('The event end must be after its start.');
    }
    $stmt = db()->prepare('UPDATE qa_events SET title = ?, event_type = ?, start_at = ?, end_at = ?, location = ?, description = ? WHERE id = ?');
    $stmt->execute([$title, $type, $start, $end, trim((string) ($_POST['location'] ?? '')), trim((string) ($_POST['description'] ?? '')), $eventId]);
    if ($stmt->rowCount() < 1) {
        $check = db()->prepare('SELECT 1 FROM qa_events WHERE id = ?');
        $check->execute([$eventId]);
        if (!$check->fetchColumn()) {
            throw new RuntimeException('The calendar activity no longer exists.');
        }
    }
    log_activity('updated', 'qa_event', $eventId, 'updated QA calendar activity ' . $title);
    flash('success', 'QA calendar activity updated.');
    redirect(page_url('calendar', ['month' => $returnMonth]));
}

function action_delete_event(): never
{
    require_role('admin', 'dco');
    $eventId = (int) ($_POST['event_id'] ?? 0);
    $returnMonth = valid_return_month((string) ($_POST['return_month'] ?? date('Y-m')));
    $stmt = db()->prepare('SELECT title FROM qa_events WHERE id = ? LIMIT 1');
    $stmt->execute([$eventId]);
    $event = $stmt->fetch();
    if (!$event) {
        throw new RuntimeException('The calendar activity no longer exists.');
    }
    db()->prepare('DELETE FROM qa_events WHERE id = ?')->execute([$eventId]);
    log_activity('deleted', 'qa_event', $eventId, 'deleted QA calendar activity ' . $event['title']);
    flash('success', 'QA calendar activity deleted.');
    redirect(page_url('calendar', ['month' => $returnMonth]));
}

function valid_return_month(string $month): string
{
    return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : date('Y-m');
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
    if (!in_array($role, ['admin', 'qa_director', 'dco', 'dcc', 'office'], true)) {
        throw new RuntimeException('Invalid account role.');
    }
    db()->prepare('INSERT INTO users (name, email, password, role, office) VALUES (?, ?, ?, ?, ?)')
        ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $office]);
    log_activity('created', 'user', (int) db()->lastInsertId(), 'created account ' . $email);
    flash('success', 'User account created.');
    redirect(page_url('users'));
}

function action_update_user(): never
{
    require_role('admin');
    $accountId = (int) ($_POST['user_id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $office = trim((string) ($_POST['office'] ?? ''));
    $role = (string) ($_POST['role'] ?? 'office');
    $isActive = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
    $password = (string) ($_POST['password'] ?? '');
    if ($accountId < 1 || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $office === '') {
        throw new RuntimeException('Complete the user name, email, and office.');
    }
    if (!in_array($role, ['admin', 'qa_director', 'dco', 'dcc', 'office'], true)) {
        throw new RuntimeException('Invalid account role.');
    }
    if ($accountId === (int) user()['id'] && ($role !== 'admin' || $isActive !== 1)) {
        throw new RuntimeException('You cannot remove your own administrator access or deactivate your own account.');
    }
    if ($password !== '' && strlen($password) < 8) {
        throw new RuntimeException('A replacement password must contain at least 8 characters.');
    }
    $sql = 'UPDATE users SET name=?, email=?, office=?, role=?, is_active=?';
    $params = [$name, $email, $office, $role, $isActive];
    if ($password !== '') {
        $sql .= ', password=?';
        $params[] = password_hash($password, PASSWORD_DEFAULT);
    }
    $sql .= ' WHERE id=?';
    $params[] = $accountId;
    db()->prepare($sql)->execute($params);
    log_activity('updated', 'user', $accountId, 'updated account access for ' . $email);
    flash('success', 'User account and role assignment updated.');
    redirect(page_url('users'));
}

function action_delete_user(): never
{
    require_role('admin');
    $accountId = (int) ($_POST['user_id'] ?? 0);
    if ($accountId < 1) {
        throw new RuntimeException('Choose a valid user account.');
    }
    if ($accountId === (int) user()['id']) {
        throw new RuntimeException('You cannot delete or deactivate your own account.');
    }

    $pdo = db();
    $accountStmt = $pdo->prepare('SELECT id, name, email, role, is_active FROM users WHERE id = ? LIMIT 1');
    $accountStmt->execute([$accountId]);
    $account = $accountStmt->fetch();
    if (!$account) {
        throw new RuntimeException('The user account no longer exists.');
    }

    if ($account['role'] === 'admin' && (bool) $account['is_active']) {
        $activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
        if ($activeAdmins <= 1) {
            throw new RuntimeException('The last active administrator cannot be removed.');
        }
    }

    $references = [
        ['documents', 'owner_id'],
        ['document_versions', 'uploaded_by'],
        ['approvals', 'approver_id'],
        ['document_status_history', 'changed_by'],
        ['document_comments', 'user_id'],
        ['template_requests', 'requester_id'],
        ['template_requests', 'processed_by'],
        ['qa_events', 'created_by'],
    ];
    $hasHistory = false;
    foreach ($references as [$table, $column]) {
        $referenceStmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$column} = ? LIMIT 1");
        $referenceStmt->execute([$accountId]);
        if ($referenceStmt->fetchColumn()) {
            $hasHistory = true;
            break;
        }
    }

    $pdo->beginTransaction();
    try {
        if ($hasHistory) {
            $pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$accountId]);
            log_activity('deactivated', 'user', $accountId, 'deactivated account ' . $account['email'] . ' to preserve its transaction history');
            $message = 'The account has transaction history, so it was safely deactivated instead of permanently deleted.';
        } else {
            log_activity('deleted', 'user', $accountId, 'deleted unused account ' . $account['email']);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$accountId]);
            $message = 'Unused user account permanently deleted.';
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    flash('success', $message);
    redirect(page_url('users'));
}

function action_mark_notifications_read(): never
{
    require_auth();
    db()->prepare('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL')->execute([user()['id']]);
    redirect(page_url('notifications'));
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

function initial_routing_status(): string
{
    return match (user()['role'] ?? 'office') {
        'dcc' => 'for_dco_review',
        'dco' => 'under_dco_review',
        default => 'for_dcc_review',
    };
}

function workflow_document(int $documentId, bool $forUpdate = false): array
{
    if ($documentId < 1) {
        throw new RuntimeException('Invalid document record.');
    }
    $sql = "SELECT d.*,
                   (SELECT v.id FROM document_versions v WHERE v.document_id=d.id ORDER BY v.id DESC LIMIT 1) latest_version_id,
                   (SELECT v.version FROM document_versions v WHERE v.document_id=d.id ORDER BY v.id DESC LIMIT 1) latest_version,
                   (SELECT v.is_locked FROM document_versions v WHERE v.document_id=d.id ORDER BY v.id DESC LIMIT 1) latest_locked
            FROM documents d WHERE d.id = ?" . ($forUpdate ? ' FOR UPDATE' : '');
    $stmt = db()->prepare($sql);
    $stmt->execute([$documentId]);
    $document = $stmt->fetch();
    if (!$document) {
        throw new RuntimeException('Document record not found.');
    }
    return $document;
}

function record_status_history(int $documentId, ?string $from, string $to, ?string $remarks = null): void
{
    $versionStmt = db()->prepare('SELECT id FROM document_versions WHERE document_id = ? ORDER BY id DESC LIMIT 1');
    $versionStmt->execute([$documentId]);
    $versionId = $versionStmt->fetchColumn() ?: null;
    db()->prepare('INSERT INTO document_status_history (document_id, document_version_id, from_status, to_status, changed_by, remarks) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$documentId, $versionId, $from, $to, user()['id'], $remarks]);
}

function notify_document_transition(int $documentId, string $status): void
{
    $stmt = db()->prepare('SELECT id,code,title,owner_id,office FROM documents WHERE id=?');
    $stmt->execute([$documentId]); $document = $stmt->fetch();
    if (!$document) { return; }
    $roleTargets = match ($status) {
        'for_dcc_review', 'resubmitted' => ['dcc'],
        'for_dco_review', 'under_dco_review', 'returned_by_qa_director' => ['dco'],
        'endorsed_to_qa_director', 'under_final_review' => ['qa_director'],
        'approved_for_printing' => ['dco', 'dcc'],
        default => [],
    };
    $targets = [(int) $document['owner_id']];
    if ($roleTargets) {
        $placeholders = implode(',', array_fill(0, count($roleTargets), '?'));
        $sql = "SELECT id FROM users WHERE is_active=1 AND role IN ({$placeholders})";
        $params = $roleTargets;
        if (in_array('dcc', $roleTargets, true)) { $sql .= ' AND (role<>\'dcc\' OR office=?)'; $params[] = $document['office']; }
        $targetStmt = db()->prepare($sql); $targetStmt->execute($params);
        $targets = array_merge($targets, array_map('intval', $targetStmt->fetchAll(PDO::FETCH_COLUMN)));
    }
    if (in_array($status, ['returned_by_dcc', 'for_revision', 'rejected', 'released', 'archived'], true)) {
        $officeStmt = db()->prepare("SELECT id FROM users WHERE is_active=1 AND role='dcc' AND office=?");
        $officeStmt->execute([$document['office']]);
        $targets = array_merge($targets, array_map('intval', $officeStmt->fetchAll(PDO::FETCH_COLUMN)));
    }
    $message = $document['code'] . ' — ' . $document['title'] . ' is now ' . status_label($status) . '.';
    $insert = db()->prepare('INSERT INTO notifications(user_id,document_id,message) VALUES(?,?,?)');
    foreach (array_unique($targets) as $targetId) {
        if ($targetId > 0 && $targetId !== (int) user()['id']) { $insert->execute([$targetId, $documentId, $message]); }
    }
}

function log_activity(string $action, string $subjectType, ?int $subjectId, string $description): void
{
    $stmt = db()->prepare('INSERT INTO activity_logs (user_id, action, subject_type, subject_id, description) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([user()['id'] ?? null, $action, $subjectType, $subjectId, $description]);
}


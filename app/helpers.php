<?php

declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    global $config;
    return $config['app_url'] . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

function page_url(string $page, array $params = []): string
{
    return url('index.php?' . http_build_query(['page' => $page] + $params));
}

function redirect(string $target): never
{
    header('Location: ' . $target);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Your session token has expired. Please go back and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function consume_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function status_class(string $status): string
{
    return match ($status) {
        'approved_for_printing', 'completed', 'released' => 'success',
        'for_dcc_review', 'for_dco_review', 'under_dco_review', 'endorsed_to_qa_director', 'under_final_review', 'in_review', 'pending', 'resubmitted' => 'warning',
        'returned_by_dcc', 'for_revision', 'returned_by_qa_director', 'rejected', 'expired' => 'danger',
        'draft', 'archived' => 'neutral',
        default => 'info',
    };
}

function status_label(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    return strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[count($parts) - 1] ?? '', 0, 1));
}

function format_date(?string $date, string $format = 'M j, Y'): string
{
    return $date ? date($format, strtotime($date)) : '—';
}

function role_label(string $role): string
{
    return match ($role) {
        'admin' => 'System Administrator',
        'qa_director' => 'QA Director',
        'dco' => 'Document Control Officer',
        'dcc' => 'Document Control Coordinator',
        default => 'Office User',
    };
}

function report_filters(array $source): array
{
    $today = date('Y-m-d');
    $yearStart = date('Y-01-01');
    $dateFrom = trim((string) ($source['date_from'] ?? $yearStart));
    $dateTo = trim((string) ($source['date_to'] ?? $today));
    $status = trim((string) ($source['status'] ?? ''));
    $category = trim((string) ($source['category'] ?? ''));
    $office = trim((string) ($source['office'] ?? ''));
    $reportType = trim((string) ($source['report_type'] ?? 'document_inventory'));
    $userId = max(0, (int) ($source['user_id'] ?? 0));
    $role = trim((string) ($source['role'] ?? ''));
    $accountStatus = trim((string) ($source['account_status'] ?? ''));
    $decision = strtoupper(trim((string) ($source['decision'] ?? '')));
    $requestStatus = trim((string) ($source['request_status'] ?? ''));
    $eventType = trim((string) ($source['event_type'] ?? ''));

    if (!report_date_is_valid($dateFrom)) {
        $dateFrom = $yearStart;
    }
    if (!report_date_is_valid($dateTo)) {
        $dateTo = $today;
    }
    if ($dateFrom > $dateTo) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    }

    $statuses = document_statuses();
    $categories = ['quality_manual', 'procedure', 'form', 'policy', 'accreditation', 'report', 'other'];
    if (!in_array($status, $statuses, true)) {
        $status = '';
    }
    if (!in_array($category, $categories, true)) {
        $category = '';
    }

    if (strlen($office) > 160) {
        $office = '';
    }

    $catalog = report_catalog();
    if (!isset($catalog[$reportType])) {
        $reportType = 'document_inventory';
    }
    if (!in_array($role, ['', 'admin', 'qa_director', 'dco', 'dcc', 'office'], true)) {
        $role = '';
    }
    if (!in_array($accountStatus, ['', 'active', 'inactive'], true)) {
        $accountStatus = '';
    }
    if (!in_array($decision, ['', 'APPROVED', 'RETURNED', 'REJECTED'], true)) {
        $decision = '';
    }
    if (!in_array($requestStatus, ['', 'pending', 'approved', 'released', 'rejected', 'completed'], true)) {
        $requestStatus = '';
    }
    if (!in_array($eventType, ['', 'audit', 'review', 'training', 'deadline', 'meeting'], true)) {
        $eventType = '';
    }

    return compact('dateFrom', 'dateTo', 'status', 'category', 'office', 'reportType', 'userId', 'role', 'accountStatus', 'decision', 'requestStatus', 'eventType');
}

function report_catalog(): array
{
    $reports = [
        'document_inventory' => 'Document inventory',
        'users' => 'User accounts',
        'office_documents' => 'Documents per office',
        'document_status' => 'Document status summary',
        'pending' => 'Pending documents',
        'review_due' => 'Review due and overdue',
        'approvals' => 'Approval decisions',
        'revisions' => 'Document revision history',
        'activity' => 'User activity and audit trail',
        'template_requests' => 'Template requests',
        'calendar' => 'QA calendar activities',
        'office_performance' => 'Office performance overview',
        'processing_time' => 'Document processing time',
        'archived' => 'Archived and superseded documents',
    ];
    if (!has_role('admin')) {
        unset($reports['users'], $reports['activity']);
    }
    return $reports;
}

function document_statuses(): array
{
    return ['draft', 'for_dcc_review', 'returned_by_dcc', 'for_dco_review', 'under_dco_review', 'for_revision', 'resubmitted', 'endorsed_to_qa_director', 'under_final_review', 'returned_by_qa_director', 'rejected', 'approved_for_printing', 'released', 'archived'];
}

function report_date_is_valid(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function apply_report_access_scope(array $filters): array
{
    require_auth();
    if (!has_role('admin', 'dco', 'qa_director')) {
        $filters['office'] = (string) user()['office'];
    }
    return $filters;
}

function report_document_conditions(array $filters): array
{
    $conditions = ['DATE(d.created_at) BETWEEN ? AND ?'];
    $params = [$filters['dateFrom'], $filters['dateTo']];
    if ($filters['status'] !== '') {
        $conditions[] = 'd.status = ?';
        $params[] = $filters['status'];
    }
    if ($filters['category'] !== '') {
        $conditions[] = 'd.category = ?';
        $params[] = $filters['category'];
    }
    if ($filters['office'] !== '') {
        $conditions[] = 'd.office = ?';
        $params[] = $filters['office'];
    }
    return [implode(' AND ', $conditions), $params];
}

function icon(string $name, int $size = 20): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'document' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>',
        'request' => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'approval' => '<path d="M20 6L9 17l-5-5"/>',
        'manual' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'report' => '<path d="M3 3v18h18"/><path d="M7 16v-4M12 16V8M17 16V5"/>',
        'printer' => '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 7-3 9h18c0-2-3-2-3-9M13.73 21a2 2 0 0 1-3.46 0"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'chevron' => '<path d="m9 18 6-6-6-6"/>',
    ];
    $path = $paths[$name] ?? $paths['document'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}


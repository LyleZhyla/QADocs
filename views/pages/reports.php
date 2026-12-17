<?php
$canViewAllReports = has_role('admin', 'dco', 'qa_director');
$filters = apply_report_access_scope(report_filters($_GET));
$reportCatalog = report_catalog();
$dataset = report_dataset($filters);
[$where, $params] = report_document_conditions($filters);

$documentSql = "SELECT d.*, u.name owner_name,
                       (SELECT COUNT(*) FROM document_versions v WHERE v.document_id = d.id) version_count
                FROM documents d JOIN users u ON u.id = d.owner_id
                WHERE {$where} ORDER BY d.updated_at DESC";
$documentStmt = db()->prepare($documentSql);
$documentStmt->execute($params);
$reportDocuments = $documentStmt->fetchAll();

$summarySql = "SELECT COUNT(*) total,
                      SUM(d.status IN ('approved_for_printing','released')) controlled,
                      SUM(d.status IN ('for_dcc_review','for_dco_review','under_dco_review','for_revision','endorsed_to_qa_director','under_final_review','returned_by_qa_director')) attention,
                      SUM(d.review_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)) due_soon
               FROM documents d WHERE {$where}";
$summaryStmt = db()->prepare($summarySql);
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch() ?: [];

$statusSql = "SELECT d.status label, COUNT(*) total FROM documents d WHERE {$where} GROUP BY d.status ORDER BY total DESC";
$statusStmt = db()->prepare($statusSql);
$statusStmt->execute($params);
$statusRows = $statusStmt->fetchAll();

$categorySql = "SELECT d.category label, COUNT(*) total FROM documents d WHERE {$where} GROUP BY d.category ORDER BY total DESC";
$categoryStmt = db()->prepare($categorySql);
$categoryStmt->execute($params);
$categoryRows = $categoryStmt->fetchAll();

$requestConditions = ['DATE(r.created_at) BETWEEN ? AND ?'];
$requestParams = [$filters['dateFrom'], $filters['dateTo']];
if ($filters['office'] !== '') {
    $requestConditions[] = 'u.office = ?';
    $requestParams[] = $filters['office'];
}
$requestSql = 'SELECT r.status label, COUNT(*) total FROM template_requests r JOIN users u ON u.id = r.requester_id WHERE ' . implode(' AND ', $requestConditions) . ' GROUP BY r.status ORDER BY total DESC';
$requestStmt = db()->prepare($requestSql);
$requestStmt->execute($requestParams);
$requestRows = $requestStmt->fetchAll();
$requestTotal = array_sum(array_map('intval', array_column($requestRows, 'total')));

$offices = $canViewAllReports
    ? db()->query('SELECT office FROM (SELECT office FROM documents UNION SELECT office FROM users) offices ORDER BY office')->fetchAll(PDO::FETCH_COLUMN)
    : [(string) user()['office']];
$reportUsersSql = 'SELECT id,name,office FROM users WHERE is_active=1';
$reportUserParams = [];
if (!$canViewAllReports) { $reportUsersSql .= ' AND office=?'; $reportUserParams[] = user()['office']; }
$reportUsersSql .= ' ORDER BY name';
$reportUsersStmt = db()->prepare($reportUsersSql); $reportUsersStmt->execute($reportUserParams); $reportUsers = $reportUsersStmt->fetchAll();
$total = (int) ($summary['total'] ?? 0);
$maxStatus = max([1, ...array_map('intval', array_column($statusRows, 'total'))]);
$maxCategory = max([1, ...array_map('intval', array_column($categoryRows, 'total'))]);
$activeFilters = $filters['reportType'] !== 'document_inventory' || $filters['status'] !== '' || $filters['category'] !== '' || ($canViewAllReports && $filters['office'] !== '') || $filters['userId'] || $filters['role'] !== '' || $filters['accountStatus'] !== '' || $filters['decision'] !== '' || $filters['requestStatus'] !== '' || $filters['eventType'] !== '' || $filters['dateFrom'] !== date('Y-01-01') || $filters['dateTo'] !== date('Y-m-d');
?>
<section class="page-head report-page-head">
    <div><p class="eyebrow">Management insight</p><h1>Reports &amp; Analytics</h1><p>Generate operational, compliance, account, workflow, and office-level reports from one workspace.</p></div>
    <div class="report-actions no-print">
        <button class="btn btn-secondary" type="button" onclick="window.print()"><?= icon('printer', 18) ?> Print report</button>
        <form method="post" action="<?= e(url('index.php?action=export_report')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="date_from" value="<?= e($filters['dateFrom']) ?>">
            <input type="hidden" name="date_to" value="<?= e($filters['dateTo']) ?>">
            <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
            <input type="hidden" name="category" value="<?= e($filters['category']) ?>">
            <input type="hidden" name="office" value="<?= e($filters['office']) ?>">
            <input type="hidden" name="report_type" value="<?= e($filters['reportType']) ?>">
            <input type="hidden" name="user_id" value="<?= (int) $filters['userId'] ?>">
            <input type="hidden" name="role" value="<?= e($filters['role']) ?>">
            <input type="hidden" name="account_status" value="<?= e($filters['accountStatus']) ?>">
            <input type="hidden" name="decision" value="<?= e($filters['decision']) ?>">
            <input type="hidden" name="request_status" value="<?= e($filters['requestStatus']) ?>">
            <input type="hidden" name="event_type" value="<?= e($filters['eventType']) ?>">
            <button class="btn btn-secondary" type="submit" name="format" value="xlsx"><?= icon('download', 16) ?> Excel</button>
            <button class="btn btn-secondary" type="submit" name="format" value="pdf"><?= icon('download', 16) ?> PDF</button>
            <button class="btn btn-secondary" type="submit" name="format" value="docx"><?= icon('download', 16) ?> Word</button>
            <button class="btn btn-primary" type="submit" name="format" value="csv"><?= icon('download', 16) ?> CSV</button>
        </form>
    </div>
</section>

<section class="panel report-filter-panel no-print">
    <form class="report-filter-grid" method="get">
        <input type="hidden" name="page" value="reports">
        <label class="report-type-field"><span>Report type</span><select name="report_type"><?php foreach ($reportCatalog as $value=>$label): ?><option value="<?= e($value) ?>" <?= $filters['reportType']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span>From</span><input type="date" name="date_from" value="<?= e($filters['dateFrom']) ?>"></label>
        <label><span>To</span><input type="date" name="date_to" value="<?= e($filters['dateTo']) ?>"></label>
        <label><span>Status</span><select name="status"><option value="">All statuses</option><?php foreach (document_statuses() as $value): ?><option value="<?= e($value) ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= e(status_label($value)) ?></option><?php endforeach; ?></select></label>
        <label><span>Category</span><select name="category"><option value="">All categories</option><?php foreach (['quality_manual','procedure','form','policy','accreditation','report','other'] as $value): ?><option value="<?= e($value) ?>" <?= $filters['category'] === $value ? 'selected' : '' ?>><?= e(status_label($value)) ?></option><?php endforeach; ?></select></label>
        <label><span>Owner office <?= !$canViewAllReports ? '· access limited' : '' ?></span><select name="office" <?= !$canViewAllReports ? 'disabled' : '' ?>><?php if ($canViewAllReports): ?><option value="">All offices</option><?php endif; ?><?php foreach ($offices as $office): ?><option value="<?= e($office) ?>" <?= $filters['office'] === $office ? 'selected' : '' ?>><?= e($office) ?></option><?php endforeach; ?></select></label>
        <label><span>User / owner / actor</span><select name="user_id"><option value="0">All users</option><?php foreach($reportUsers as $reportUser): ?><option value="<?= (int)$reportUser['id'] ?>" <?= $filters['userId']==(int)$reportUser['id']?'selected':'' ?>><?= e($reportUser['name'].' · '.$reportUser['office']) ?></option><?php endforeach; ?></select></label>
        <label><span>User role</span><select name="role"><option value="">All roles</option><?php foreach(['admin','qa_director','dco','dcc','office'] as $value): ?><option value="<?= e($value) ?>" <?= $filters['role']===$value?'selected':'' ?>><?= e(role_label($value)) ?></option><?php endforeach; ?></select></label>
        <label><span>Account status</span><select name="account_status"><option value="">Any account status</option><option value="active" <?= $filters['accountStatus']==='active'?'selected':'' ?>>Active</option><option value="inactive" <?= $filters['accountStatus']==='inactive'?'selected':'' ?>>Inactive</option></select></label>
        <label><span>Approval decision</span><select name="decision"><option value="">All decisions</option><?php foreach(['APPROVED','RETURNED','REJECTED'] as $value): ?><option value="<?= e($value) ?>" <?= $filters['decision']===$value?'selected':'' ?>><?= e(status_label(strtolower($value))) ?></option><?php endforeach; ?></select></label>
        <label><span>Request status</span><select name="request_status"><option value="">All request statuses</option><?php foreach(['pending','approved','released','rejected','completed'] as $value): ?><option value="<?= e($value) ?>" <?= $filters['requestStatus']===$value?'selected':'' ?>><?= e(status_label($value)) ?></option><?php endforeach; ?></select></label>
        <label><span>Calendar activity</span><select name="event_type"><option value="">All activity types</option><?php foreach(['audit','review','training','deadline','meeting'] as $value): ?><option value="<?= e($value) ?>" <?= $filters['eventType']===$value?'selected':'' ?>><?= e(status_label($value)) ?></option><?php endforeach; ?></select></label>
        <div class="report-filter-actions"><button class="btn btn-primary" type="submit">Generate report</button><?php if ($activeFilters): ?><a class="text-link" href="<?= e(page_url('reports')) ?>">Reset</a><?php endif; ?></div>
    </form>
</section>

<div class="print-report-title"><strong>QA-Docs — <?= e($dataset['title']) ?></strong><span><?= e(format_date($filters['dateFrom'])) ?> to <?= e(format_date($filters['dateTo'])) ?> · Generated <?= e(date('M j, Y g:i A')) ?></span></div>

<section class="metric-grid report-metrics" aria-label="Report summary">
    <article class="metric-card metric-green"><div class="metric-icon"><?= icon('document') ?></div><div><span>Documents created</span><strong><?= $total ?></strong><small>Within selected period</small></div></article>
    <article class="metric-card metric-blue"><div class="metric-icon"><?= icon('approval') ?></div><div><span>Controlled</span><strong><?= (int) ($summary['controlled'] ?? 0) ?></strong><small>Approved for printing or released</small></div></article>
    <article class="metric-card metric-violet"><div class="metric-icon"><?= icon('report') ?></div><div><span>Needs attention</span><strong><?= (int) ($summary['attention'] ?? 0) ?></strong><small>In review or for revision</small></div></article>
    <article class="metric-card metric-amber"><div class="metric-icon"><?= icon('calendar') ?></div><div><span>Reviews due soon</span><strong><?= (int) ($summary['due_soon'] ?? 0) ?></strong><small>Within the next 30 days</small></div></article>
</section>

<section class="report-grid">
    <article class="panel report-chart-panel"><div class="panel-head"><div><p class="eyebrow">Workflow health</p><h2>Documents by status</h2></div><span class="report-total"><?= $total ?> total</span></div><div class="report-bars"><?php foreach ($statusRows as $row): ?><div class="report-bar"><span><?= e(status_label($row['label'])) ?></span><i><b style="width: <?= (int) round(((int) $row['total'] / $maxStatus) * 100) ?>%"></b></i><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?><?php if (!$statusRows): ?><p class="report-empty">No document data for this period.</p><?php endif; ?></div></article>
    <article class="panel report-chart-panel"><div class="panel-head"><div><p class="eyebrow">Repository mix</p><h2>Documents by category</h2></div></div><div class="report-bars category-bars"><?php foreach ($categoryRows as $row): ?><div class="report-bar"><span><?= e(status_label($row['label'])) ?></span><i><b style="width: <?= (int) round(((int) $row['total'] / $maxCategory) * 100) ?>%"></b></i><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?><?php if (!$categoryRows): ?><p class="report-empty">No category data for this period.</p><?php endif; ?></div></article>
    <article class="panel request-report-panel"><div class="panel-head"><div><p class="eyebrow">Service demand</p><h2>Template requests</h2></div><strong class="request-report-total"><?= $requestTotal ?></strong></div><div class="request-status-grid"><?php foreach ($requestRows as $row): ?><div><span class="badge badge-<?= e(status_class($row['label'])) ?>"><?= e(status_label($row['label'])) ?></span><strong><?= (int) $row['total'] ?></strong></div><?php endforeach; ?><?php if (!$requestRows): ?><p class="report-empty">No template requests for this period.</p><?php endif; ?></div></article>
</section>

<section class="panel report-table-panel">
    <div class="panel-head"><div><p class="eyebrow">Generated report · <?= count($dataset['rows']) ?> record<?= count($dataset['rows'])===1?'':'s' ?></p><h2><?= e($dataset['title']) ?></h2><p class="report-description"><?= e($dataset['description']) ?></p></div><span class="report-period"><?= e(format_date($filters['dateFrom'])) ?> — <?= e(format_date($filters['dateTo'])) ?></span></div>
    <div class="responsive-table"><table><thead><tr><?php foreach($dataset['columns'] as $label): ?><th><?= e($label) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($dataset['rows'] as $row): ?><tr><?php foreach($dataset['columns'] as $key=>$label): ?><td><?php if(in_array($key,['status','decision','account_status','due_status','schedule_status','version_status'],true)): ?><span class="badge badge-<?= e(status_class(strtolower((string)($row[$key]??'')))) ?>"><?= e(report_display_value($key,$row[$key]??null)) ?></span><?php else: ?><?= e(report_display_value($key,$row[$key]??null)) ?><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    <?php if (!$dataset['rows']): ?><tr><td colspan="<?= count($dataset['columns']) ?>"><div class="empty-state"><div class="empty-icon"><?= icon('report', 28) ?></div><h3>No report records</h3><p>Adjust the date range or remove a filter to include more records.</p></div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>

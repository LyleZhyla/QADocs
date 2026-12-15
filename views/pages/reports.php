<?php
$canViewAllReports = has_role('admin', 'dco', 'qa_director');
$filters = apply_report_access_scope(report_filters($_GET));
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
    ? db()->query('SELECT DISTINCT office FROM documents ORDER BY office')->fetchAll(PDO::FETCH_COLUMN)
    : [(string) user()['office']];
$total = (int) ($summary['total'] ?? 0);
$maxStatus = max([1, ...array_map('intval', array_column($statusRows, 'total'))]);
$maxCategory = max([1, ...array_map('intval', array_column($categoryRows, 'total'))]);
$activeFilters = $filters['status'] !== '' || $filters['category'] !== '' || ($canViewAllReports && $filters['office'] !== '') || $filters['dateFrom'] !== date('Y-01-01') || $filters['dateTo'] !== date('Y-m-d');
?>
<section class="page-head report-page-head">
    <div><p class="eyebrow">Management insight</p><h1>Reports &amp; Analytics</h1><p>Monitor document control performance, review workload, and repository activity from one report.</p></div>
    <div class="report-actions no-print">
        <button class="btn btn-secondary" type="button" onclick="window.print()"><?= icon('printer', 18) ?> Print report</button>
        <form method="post" action="<?= e(url('index.php?action=export_report')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="date_from" value="<?= e($filters['dateFrom']) ?>">
            <input type="hidden" name="date_to" value="<?= e($filters['dateTo']) ?>">
            <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
            <input type="hidden" name="category" value="<?= e($filters['category']) ?>">
            <input type="hidden" name="office" value="<?= e($filters['office']) ?>">
            <button class="btn btn-primary" type="submit"><?= icon('download', 18) ?> Export CSV</button>
        </form>
    </div>
</section>

<section class="panel report-filter-panel no-print">
    <form class="report-filter-grid" method="get">
        <input type="hidden" name="page" value="reports">
        <label><span>From</span><input type="date" name="date_from" value="<?= e($filters['dateFrom']) ?>"></label>
        <label><span>To</span><input type="date" name="date_to" value="<?= e($filters['dateTo']) ?>"></label>
        <label><span>Status</span><select name="status"><option value="">All statuses</option><?php foreach (document_statuses() as $value): ?><option value="<?= e($value) ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= e(status_label($value)) ?></option><?php endforeach; ?></select></label>
        <label><span>Category</span><select name="category"><option value="">All categories</option><?php foreach (['quality_manual','procedure','form','policy','accreditation','report','other'] as $value): ?><option value="<?= e($value) ?>" <?= $filters['category'] === $value ? 'selected' : '' ?>><?= e(status_label($value)) ?></option><?php endforeach; ?></select></label>
        <label><span>Owner office <?= !$canViewAllReports ? '· access limited' : '' ?></span><select name="office" <?= !$canViewAllReports ? 'disabled' : '' ?>><?php if ($canViewAllReports): ?><option value="">All offices</option><?php endif; ?><?php foreach ($offices as $office): ?><option value="<?= e($office) ?>" <?= $filters['office'] === $office ? 'selected' : '' ?>><?= e($office) ?></option><?php endforeach; ?></select></label>
        <div class="report-filter-actions"><button class="btn btn-primary" type="submit">Generate report</button><?php if ($activeFilters): ?><a class="text-link" href="<?= e(page_url('reports')) ?>">Reset</a><?php endif; ?></div>
    </form>
</section>

<div class="print-report-title"><strong>QA-Docs — Document Control Report</strong><span><?= e(format_date($filters['dateFrom'])) ?> to <?= e(format_date($filters['dateTo'])) ?> · Generated <?= e(date('M j, Y g:i A')) ?></span></div>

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
    <div class="panel-head"><div><p class="eyebrow">Report detail</p><h2>Document register</h2></div><span class="report-period"><?= e(format_date($filters['dateFrom'])) ?> — <?= e(format_date($filters['dateTo'])) ?></span></div>
    <div class="responsive-table"><table><thead><tr><th>Document</th><th>Category</th><th>Owner office</th><th>Version</th><th>Status</th><th>Review date</th><th>Updated</th></tr></thead><tbody>
    <?php foreach ($reportDocuments as $doc): ?><tr><td><a class="doc-cell" href="<?= e(page_url('document', ['id' => $doc['id']])) ?>"><span class="file-type"><?= e(strtoupper(substr($doc['code'], 4, 2))) ?></span><span><strong><?= e($doc['title']) ?></strong><small><?= e($doc['code']) ?></small></span></a></td><td><?= e(status_label($doc['category'])) ?></td><td><?= e($doc['office']) ?></td><td><strong>v<?= e($doc['current_version']) ?></strong><small class="block-muted"><?= (int) $doc['version_count'] ?> version<?= (int) $doc['version_count'] === 1 ? '' : 's' ?></small></td><td><span class="badge badge-<?= e(status_class($doc['status'])) ?>"><?= e(status_label($doc['status'])) ?></span></td><td><?= e(format_date($doc['review_date'])) ?></td><td><?= e(format_date($doc['updated_at'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$reportDocuments): ?><tr><td colspan="7"><div class="empty-state"><div class="empty-icon"><?= icon('report', 28) ?></div><h3>No report records</h3><p>Adjust the date range or remove a filter to include more documents.</p></div></td></tr><?php endif; ?>
    </tbody></table></div>
</section>

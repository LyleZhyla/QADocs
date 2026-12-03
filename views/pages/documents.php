<?php
$query = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$sql = 'SELECT d.*, u.name owner_name, (SELECT COUNT(*) FROM document_versions v WHERE v.document_id = d.id) version_count FROM documents d JOIN users u ON u.id = d.owner_id WHERE 1=1';
$params = [];
if ($query !== '') { $sql .= ' AND (d.code LIKE ? OR d.title LIKE ? OR d.description LIKE ?)'; $like = '%' . $query . '%'; array_push($params, $like, $like, $like); }
if ($status !== '') { $sql .= ' AND d.status = ?'; $params[] = $status; }
if ($category !== '') { $sql .= ' AND d.category = ?'; $params[] = $category; }
$sql .= ' ORDER BY d.updated_at DESC';
$stmt = db()->prepare($sql); $stmt->execute($params); $documents = $stmt->fetchAll();
?>
<section class="page-head">
    <div><p class="eyebrow">Controlled repository</p><h1>Documents</h1><p>Find current references, review document status, and open complete version histories.</p></div>
    <a class="btn btn-primary" href="<?= e(page_url('new-document')) ?>"><?= icon('plus', 18) ?> Register document</a>
</section>

<section class="panel repository-panel">
    <form class="filter-bar" method="get">
        <input type="hidden" name="page" value="documents">
        <label class="search-field"><?= icon('search', 18) ?><input type="search" name="q" value="<?= e($query) ?>" placeholder="Search title, code, or keyword"><span class="sr-only">Search documents</span></label>
        <select name="category" aria-label="Filter by category">
            <option value="">All categories</option>
            <?php foreach (['quality_manual' => 'Quality Manual', 'procedure' => 'Procedures', 'form' => 'Forms', 'policy' => 'Policies', 'accreditation' => 'Accreditation', 'report' => 'Reports'] as $value => $label): ?><option value="<?= e($value) ?>" <?= $category === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
        <select name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (['active', 'approved', 'under_review', 'changes_requested', 'draft', 'archived'] as $value): ?><option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e(status_label($value)) ?></option><?php endforeach; ?></select>
        <button class="btn btn-secondary" type="submit">Apply filters</button>
        <?php if ($query || $status || $category): ?><a class="text-link" href="<?= e(page_url('documents')) ?>">Clear</a><?php endif; ?>
    </form>
    <div class="table-meta"><p><strong><?= count($documents) ?></strong> documents found</p><span>Latest update first</span></div>
    <div class="responsive-table">
        <table>
            <thead><tr><th>Document</th><th>Category</th><th>Owner</th><th>Version</th><th>Status</th><th>Updated</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
            <?php foreach ($documents as $doc): ?>
                <tr>
                    <td><a class="doc-cell" href="<?= e(page_url('document', ['id' => $doc['id']])) ?>"><span class="file-type"><?= e(strtoupper(substr($doc['code'], 4, 2))) ?></span><span><strong><?= e($doc['title']) ?></strong><small><?= e($doc['code']) ?></small></span></a></td>
                    <td><?= e(status_label($doc['category'])) ?></td><td><?= e($doc['office']) ?></td><td><strong>v<?= e($doc['current_version']) ?></strong><small class="block-muted"><?= (int) $doc['version_count'] ?> version<?= (int) $doc['version_count'] === 1 ? '' : 's' ?></small></td>
                    <td><span class="badge badge-<?= e(status_class($doc['status'])) ?>"><?= e(status_label($doc['status'])) ?></span></td><td><?= e(format_date($doc['updated_at'])) ?></td>
                    <td><a class="icon-button" href="<?= e(page_url('document', ['id' => $doc['id']])) ?>" aria-label="Open <?= e($doc['title']) ?>"><?= icon('chevron', 17) ?></a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$documents): ?><tr><td colspan="7"><div class="empty-state"><div class="empty-icon"><?= icon('search', 28) ?></div><h3>No matching documents</h3><p>Try a broader keyword or clear the active filters.</p></div></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>


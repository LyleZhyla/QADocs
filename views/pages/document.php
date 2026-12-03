<?php
$documentId = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT d.*, owner.name owner_name, reviewer.name reviewer_name FROM documents d JOIN users owner ON owner.id = d.owner_id LEFT JOIN users reviewer ON reviewer.id = d.reviewer_id WHERE d.id = ?');
$stmt->execute([$documentId]); $document = $stmt->fetch();
if (!$document) { echo '<div class="empty-state"><h1>Document not found</h1><p>The requested controlled record does not exist.</p></div>'; return; }
$versionsStmt = db()->prepare('SELECT v.*, u.name uploader FROM document_versions v JOIN users u ON u.id = v.uploaded_by WHERE v.document_id = ? ORDER BY v.created_at DESC'); $versionsStmt->execute([$documentId]); $versions = $versionsStmt->fetchAll();
$commentsStmt = db()->prepare('SELECT c.*, u.name, u.role, u.avatar_color FROM document_comments c JOIN users u ON u.id = c.user_id WHERE c.document_id = ? ORDER BY c.created_at DESC'); $commentsStmt->execute([$documentId]); $comments = $commentsStmt->fetchAll();
?>
<section class="document-hero">
    <div>
        <a class="back-link" href="<?= e(page_url('documents')) ?>">‹ Back to repository</a>
        <div class="title-line"><span class="file-type large"><?= e(strtoupper(substr($document['code'], 4, 2))) ?></span><div><div class="title-meta"><span><?= e($document['code']) ?></span><span>Version <?= e($document['current_version']) ?></span><span class="badge badge-<?= e(status_class($document['status'])) ?>"><?= e(status_label($document['status'])) ?></span></div><h1><?= e($document['title']) ?></h1><p><?= e($document['description']) ?></p></div></div>
    </div>
    <div class="hero-actions">
        <?php if ($versions): ?><a class="btn btn-secondary" href="<?= e(url('download.php?version=' . $versions[0]['id'])) ?>"><?= icon('download', 18) ?> Download current</a><?php endif; ?>
        <button class="btn btn-primary" type="button" data-modal-open="upload-version"><?= icon('upload', 18) ?> Upload revision</button>
    </div>
</section>

<section class="document-layout">
    <div class="document-content">
        <div class="tabs" role="tablist"><button class="active" type="button" data-tab="overview">Overview</button><button type="button" data-tab="versions">Version history <span><?= count($versions) ?></span></button><button type="button" data-tab="comments">Review comments <span><?= count($comments) ?></span></button></div>

        <div class="tab-panel active" data-tab-panel="overview">
            <article class="panel">
                <div class="panel-head"><div><p class="eyebrow">Document profile</p><h2>Control information</h2></div></div>
                <dl class="detail-grid">
                    <div><dt>Category</dt><dd><?= e(status_label($document['category'])) ?></dd></div><div><dt>Confidentiality</dt><dd><?= e(status_label($document['confidentiality'])) ?></dd></div>
                    <div><dt>Owner office</dt><dd><?= e($document['office']) ?></dd></div><div><dt>Document owner</dt><dd><?= e($document['owner_name']) ?></dd></div>
                    <div><dt>Effective date</dt><dd><?= e(format_date($document['effective_date'])) ?></dd></div><div><dt>Next review</dt><dd><?= e(format_date($document['review_date'])) ?></dd></div>
                    <div><dt>Assigned reviewer</dt><dd><?= e($document['reviewer_name'] ?: 'Not assigned') ?></dd></div><div><dt>Last updated</dt><dd><?= e(format_date($document['updated_at'], 'M j, Y · g:i A')) ?></dd></div>
                </dl>
            </article>
            <article class="panel workflow-card">
                <div class="panel-head"><div><p class="eyebrow">Approval route</p><h2>Workflow progress</h2></div></div>
                <?php $step = match ($document['status']) { 'draft' => 1, 'under_review', 'changes_requested' => 2, 'approved' => 3, 'active' => 4, default => 2 }; ?>
                <div class="workflow-steps">
                    <?php foreach ([1 => ['Registered', 'Document record created'], 2 => ['DCO review', 'Content and control check'], 3 => ['Approved', 'Authorized for release'], 4 => ['Active', 'Current controlled copy']] as $number => $item): ?>
                        <div class="workflow-step <?= $number < $step ? 'complete' : ($number === $step ? 'current' : '') ?>"><span><?= $number < $step ? '✓' : $number ?></span><div><strong><?= e($item[0]) ?></strong><small><?= e($item[1]) ?></small></div></div>
                    <?php endforeach; ?>
                </div>
            </article>
        </div>

        <div class="tab-panel" data-tab-panel="versions">
            <article class="panel"><div class="panel-head"><div><p class="eyebrow">Audit-ready history</p><h2>All document versions</h2></div><button class="btn btn-secondary btn-small" type="button" data-modal-open="upload-version"><?= icon('plus', 16) ?> Add version</button></div>
                <div class="version-list">
                    <?php foreach ($versions as $index => $version): ?><div class="version-item"><div class="version-node"><?= $index === 0 ? '●' : '○' ?></div><div class="version-info"><div><strong>Version <?= e($version['version']) ?></strong><?php if ($index === 0): ?><span class="badge badge-success">Current</span><?php endif; ?></div><p><?= e($version['change_summary'] ?: 'No change summary provided.') ?></p><small><?= e($version['file_name']) ?> · <?= number_format($version['file_size'] / 1024, 0) ?> KB · Uploaded by <?= e($version['uploader']) ?> on <?= e(format_date($version['created_at'], 'M j, Y · g:i A')) ?></small></div><a class="icon-button" href="<?= e(url('download.php?version=' . $version['id'])) ?>" aria-label="Download version <?= e($version['version']) ?>"><?= icon('download', 18) ?></a></div><?php endforeach; ?>
                    <?php if (!$versions): ?><div class="empty-state"><div class="empty-icon"><?= icon('upload') ?></div><h3>No file uploaded yet</h3><p>Add the initial controlled copy to begin version tracking.</p></div><?php endif; ?>
                </div>
            </article>
        </div>

        <div class="tab-panel" data-tab-panel="comments">
            <article class="panel"><div class="panel-head"><div><p class="eyebrow">Collaborative review</p><h2>Comments and revision notes</h2></div></div>
                <form class="comment-form" method="post" action="<?= e(url('index.php?action=add_comment')) ?>"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= $documentId ?>"><span class="avatar" style="--avatar: <?= e(user()['avatar_color']) ?>"><?= e(initials(user()['name'])) ?></span><div><textarea name="comment" rows="3" placeholder="Add a focused comment or revision note..." required></textarea><button class="btn btn-primary btn-small" type="submit">Post comment</button></div></form>
                <div class="comment-list"><?php foreach ($comments as $comment): ?><div class="comment-item"><span class="avatar" style="--avatar: <?= e($comment['avatar_color']) ?>"><?= e(initials($comment['name'])) ?></span><div><div class="comment-meta"><strong><?= e($comment['name']) ?></strong><span><?= e(role_label($comment['role'])) ?></span><time><?= e(format_date($comment['created_at'], 'M j, Y · g:i A')) ?></time></div><p><?= nl2br(e($comment['comment'])) ?></p><?php if ($comment['comment_type'] !== 'comment'): ?><span class="comment-type <?= e($comment['comment_type']) ?>"><?= e(status_label($comment['comment_type'])) ?></span><?php endif; ?></div></div><?php endforeach; ?></div>
            </article>
        </div>
    </div>

    <aside class="document-aside">
        <?php if (has_role('admin', 'dco') && in_array($document['status'], ['under_review', 'changes_requested'], true)): ?>
            <article class="panel decision-card"><p class="eyebrow">Reviewer action</p><h3>Complete this review</h3><p>Record a clear decision. Revision notes become part of the audit trail.</p><form method="post" action="<?= e(url('index.php?action=review_document')) ?>"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= $documentId ?>"><textarea name="note" rows="4" placeholder="Decision note or required revisions..."></textarea><button class="btn btn-primary btn-block" name="decision" value="approved">Approve document</button><button class="btn btn-danger-soft btn-block" name="decision" value="changes_requested">Request changes</button></form></article>
        <?php endif; ?>
        <article class="panel quick-info"><p class="eyebrow">Current copy</p><div class="current-version"><strong>v<?= e($document['current_version']) ?></strong><span class="badge badge-<?= e(status_class($document['status'])) ?>"><?= e(status_label($document['status'])) ?></span></div><dl><div><dt>File</dt><dd><?= e($versions[0]['file_name'] ?? 'No file yet') ?></dd></div><div><dt>Approved</dt><dd><?= e(format_date($document['approved_at'])) ?></dd></div></dl><?php if ($versions): ?><a class="btn btn-secondary btn-block" href="<?= e(url('download.php?version=' . $versions[0]['id'])) ?>"><?= icon('download', 17) ?> Download copy</a><?php endif; ?></article>
    </aside>
</section>

<div class="modal" id="upload-version" hidden><div class="modal-backdrop" data-modal-close></div><div class="modal-dialog"><button class="modal-close" type="button" data-modal-close aria-label="Close">×</button><p class="eyebrow">Version control</p><h2>Upload a new revision</h2><p class="muted">The file will be routed to the assigned DCO and marked under review.</p><form class="stack-form" method="post" enctype="multipart/form-data" action="<?= e(url('index.php?action=upload_version')) ?>"><?= csrf_field() ?><input type="hidden" name="document_id" value="<?= $documentId ?>"><label>Version number<input name="version" placeholder="<?= e($document['current_version']) ?>.1" required></label><label>Summary of changes<textarea name="change_summary" rows="3" placeholder="What changed in this revision?"></textarea></label><label class="upload-zone compact"><input type="file" name="document_file" accept=".pdf,.doc,.docx,.xls,.xlsx" required><span><?= icon('upload') ?></span><strong>Select file</strong><small>Maximum 10 MB</small></label><button class="btn btn-primary btn-block" type="submit">Upload and route for review</button></form></div></div>


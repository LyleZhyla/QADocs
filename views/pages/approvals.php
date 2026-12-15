<?php
$role = (string) user()['role'];
$where = match ($role) {
    'dcc' => "d.office = ? AND d.status IN ('for_dcc_review','resubmitted')",
    'dco' => "d.status IN ('for_dco_review','under_dco_review','returned_by_qa_director','approved_for_printing','released')",
    'qa_director' => "d.status IN ('endorsed_to_qa_director','under_final_review')",
    default => '1=0',
};
$params = $role === 'dcc' ? [user()['office']] : [];
$stmt = db()->prepare("SELECT d.*,u.name owner_name,(SELECT COUNT(*) FROM document_comments c WHERE c.document_id=d.id AND c.is_resolved=0) open_comments FROM documents d JOIN users u ON u.id=d.owner_id WHERE {$where} ORDER BY d.updated_at");
$stmt->execute($params); $queue = $stmt->fetchAll();
$workspaceTitle = match($role) { 'dcc'=>'DCC internal review', 'dco'=>'DCO document control', 'qa_director'=>'QA Director final review', default=>'Review queue' };
?>
<section class="page-head"><div><p class="eyebrow"><?= e($workspaceTitle) ?> workspace</p><h1>Review queue</h1><p>Open a document to inspect its version, findings, status trail, and available role-authorized decisions.</p></div><span class="queue-total"><strong><?= count($queue) ?></strong> awaiting action</span></section>
<section class="review-board"><div class="review-column" style="grid-column:1/-1"><div class="column-head"><div><span class="status-dot warning"></span><h2><?= e($workspaceTitle) ?></h2></div><b><?= count($queue) ?></b></div>
<?php foreach($queue as $doc): ?><a class="review-card" href="<?= e(page_url('document',['id'=>$doc['id']])) ?>"><div class="review-card-top"><span class="file-type"><?= e(strtoupper(substr($doc['code'],4,2))) ?></span><span class="badge badge-<?= e(status_class($doc['status'])) ?>"><?= e(status_label($doc['status'])) ?></span></div><h3><?= e($doc['title']) ?></h3><p><?= e($doc['code']) ?> · Version <?= e($doc['current_version']) ?></p><dl><div><dt>Owner</dt><dd><?= e($doc['owner_name']) ?></dd></div><div><dt>Office</dt><dd><?= e($doc['office']) ?></dd></div><div><dt>Waiting since</dt><dd><?= e(format_date($doc['updated_at'])) ?></dd></div><div><dt>Open comments</dt><dd><?= (int)$doc['open_comments'] ?></dd></div></dl><span class="review-open">Open review <?= icon('chevron',16) ?></span></a><?php endforeach; ?>
<?php if(!$queue): ?><div class="empty-state"><h3>Queue is clear</h3><p>New documents will appear here when they reach your review stage.</p></div><?php endif; ?>
</div></section>

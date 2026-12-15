<?php
$stats = [
    'active' => (int) db()->query("SELECT COUNT(*) FROM documents WHERE status IN ('approved_for_printing', 'released')")->fetchColumn(),
    'review' => (int) db()->query("SELECT COUNT(*) FROM documents WHERE status IN ('for_dcc_review','for_dco_review','under_dco_review','endorsed_to_qa_director','under_final_review')")->fetchColumn(),
    'requests' => (int) db()->query("SELECT COUNT(*) FROM template_requests WHERE status = 'pending'")->fetchColumn(),
    'due' => (int) db()->query("SELECT COUNT(*) FROM documents WHERE review_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetchColumn(),
];
$recentDocs = db()->query('SELECT d.id, d.code, d.title, d.current_version, d.status, d.updated_at, u.name owner_name FROM documents d JOIN users u ON u.id = d.owner_id ORDER BY d.updated_at DESC LIMIT 5')->fetchAll();
$activity = db()->query('SELECT a.*, u.name, u.avatar_color FROM activity_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.created_at DESC LIMIT 5')->fetchAll();
$manual = db()->query('SELECT * FROM quality_manual_sections ORDER BY section_code')->fetchAll();
$manualProgress = $manual ? (int) round(array_sum(array_column($manual, 'progress')) / count($manual)) : 0;
$upcoming = db()->query('SELECT * FROM qa_events WHERE start_at >= NOW() ORDER BY start_at LIMIT 3')->fetchAll();
?>
<section class="page-head welcome-head">
    <div>
        <p class="eyebrow"><?= e(date('l, F j')) ?></p>
        <h1>Good <?= (int) date('H') < 12 ? 'morning' : ((int) date('H') < 18 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', user()['name'])[0]) ?>.</h1>
        <p>Here is what needs attention across the quality document workflow.</p>
    </div>
    <?php if (has_role('office','dcc','dco')): ?><a class="btn btn-primary" href="<?= e(page_url('new-document')) ?>"><?= icon('plus', 18) ?> Register document</a><?php endif; ?>
</section>

<section class="metric-grid" aria-label="Document summary">
    <article class="metric-card metric-green"><div class="metric-icon"><?= icon('document') ?></div><div><span>Controlled documents</span><strong><?= $stats['active'] ?></strong><small>Approved for printing or released</small></div></article>
    <article class="metric-card metric-blue"><div class="metric-icon"><?= icon('approval') ?></div><div><span>Awaiting review</span><strong><?= $stats['review'] ?></strong><small><?= $stats['review'] ? 'Action required' : 'Queue is clear' ?></small></div></article>
    <article class="metric-card metric-violet"><div class="metric-icon"><?= icon('request') ?></div><div><span>Template requests</span><strong><?= $stats['requests'] ?></strong><small>Pending DCO response</small></div></article>
    <article class="metric-card metric-amber"><div class="metric-icon"><?= icon('calendar') ?></div><div><span>Reviews due soon</span><strong><?= $stats['due'] ?></strong><small>Within the next 30 days</small></div></article>
</section>

<section class="dashboard-grid">
    <article class="panel span-2">
        <div class="panel-head"><div><p class="eyebrow">Repository activity</p><h2>Recently updated documents</h2></div><a class="text-link" href="<?= e(page_url('documents')) ?>">View all</a></div>
        <div class="document-list compact-list">
            <?php foreach ($recentDocs as $doc): ?>
                <a class="document-row" href="<?= e(page_url('document', ['id' => $doc['id']])) ?>">
                    <span class="file-type"><?= e(strtoupper(substr($doc['code'], 4, 2))) ?></span>
                    <span class="document-main"><strong><?= e($doc['title']) ?></strong><small><?= e($doc['code']) ?> · Version <?= e($doc['current_version']) ?> · <?= e($doc['owner_name']) ?></small></span>
                    <span class="badge badge-<?= e(status_class($doc['status'])) ?>"><?= e(status_label($doc['status'])) ?></span>
                    <span class="row-date"><?= e(format_date($doc['updated_at'], 'M j')) ?></span>
                    <?= icon('chevron', 17) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </article>

    <article class="panel manual-progress-card">
        <div class="panel-head"><div><p class="eyebrow">Live status</p><h2>Quality Manual</h2></div><span class="badge badge-info">2026 cycle</span></div>
        <div class="progress-hero"><div class="progress-ring" style="--progress: <?= $manualProgress ?>"><span><strong><?= $manualProgress ?>%</strong><small>complete</small></span></div><div><strong><?= count(array_filter($manual, fn($item) => $item['progress'] === 100)) ?> of <?= count($manual) ?></strong><p>sections complete</p><small>Next review: Dec 9</small></div></div>
        <div class="section-bars">
            <?php foreach (array_slice($manual, 0, 4) as $section): ?>
                <div><span><b><?= e($section['section_code']) ?></b><small><?= e($section['title']) ?></small></span><span class="mini-bar"><i style="width: <?= (int) $section['progress'] ?>%"></i></span><strong><?= (int) $section['progress'] ?>%</strong></div>
            <?php endforeach; ?>
        </div>
        <a class="btn btn-secondary btn-block" href="<?= e(page_url('manual')) ?>">Open manual dashboard</a>
    </article>

    <article class="panel">
        <div class="panel-head"><div><p class="eyebrow">Audit trail</p><h2>Recent activity</h2></div></div>
        <div class="activity-list">
            <?php foreach ($activity as $item): ?>
                <div class="activity-item"><span class="avatar small" style="--avatar: <?= e($item['avatar_color'] ?: '#64748b') ?>"><?= e(initials($item['name'] ?: 'System')) ?></span><p><strong><?= e($item['name'] ?: 'System') ?></strong> <?= e($item['description']) ?><small><?= e(format_date($item['created_at'], 'M j, g:i A')) ?></small></p></div>
            <?php endforeach; ?>
        </div>
    </article>

    <article class="panel span-2">
        <div class="panel-head"><div><p class="eyebrow">Plan ahead</p><h2>Upcoming QA activities</h2></div><a class="text-link" href="<?= e(page_url('calendar')) ?>">Full calendar</a></div>
        <div class="event-strip">
            <?php foreach ($upcoming as $event): ?>
                <div class="event-card"><time><strong><?= e(date('d', strtotime($event['start_at']))) ?></strong><span><?= e(strtoupper(date('M', strtotime($event['start_at'])))) ?></span></time><div><span class="event-type"><?= e(status_label($event['event_type'])) ?></span><h3><?= e($event['title']) ?></h3><p><?= e(date('g:i A', strtotime($event['start_at']))) ?><?= $event['location'] ? ' · ' . e($event['location']) : '' ?></p></div></div>
            <?php endforeach; ?>
        </div>
    </article>
</section>


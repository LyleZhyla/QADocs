<?php
$requestedMonth = (string) ($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedMonth)) {
    $requestedMonth = date('Y-m');
}

$allowedTypes = ['audit', 'review', 'training', 'deadline', 'meeting'];
$selectedType = (string) ($_GET['type'] ?? '');
if (!in_array($selectedType, $allowedTypes, true)) {
    $selectedType = '';
}

$monthStart = new DateTimeImmutable($requestedMonth . '-01');
$monthEnd = $monthStart->modify('first day of next month');
$previousMonth = $monthStart->modify('-1 month')->format('Y-m');
$nextMonth = $monthStart->modify('+1 month')->format('Y-m');
$isCurrentMonth = $requestedMonth === date('Y-m');

$eventSql = 'SELECT e.*, u.name creator FROM qa_events e JOIN users u ON u.id = e.created_by WHERE e.start_at >= ? AND e.start_at < ?';
$eventParams = [$monthStart->format('Y-m-d 00:00:00'), $monthEnd->format('Y-m-d 00:00:00')];
if ($selectedType !== '') {
    $eventSql .= ' AND e.event_type = ?';
    $eventParams[] = $selectedType;
}
$eventSql .= ' ORDER BY e.start_at';
$eventStmt = db()->prepare($eventSql);
$eventStmt->execute($eventParams);
$events = $eventStmt->fetchAll();

$eventsByDate = [];
foreach ($events as $event) {
    $eventsByDate[date('Y-m-d', strtotime($event['start_at']))][] = $event;
}

$counts = array_fill_keys($allowedTypes, 0);
$countStmt = db()->prepare('SELECT event_type, COUNT(*) total FROM qa_events WHERE start_at >= ? AND start_at < ? GROUP BY event_type');
$countStmt->execute([$monthStart->format('Y-m-d 00:00:00'), $monthEnd->format('Y-m-d 00:00:00')]);
foreach ($countStmt->fetchAll() as $row) {
    $counts[$row['event_type']] = (int) $row['total'];
}

$leadingDays = (int) $monthStart->format('N') - 1;
$daysInMonth = (int) $monthStart->format('t');
$cellCount = (int) ceil(($leadingDays + $daysInMonth) / 7) * 7;
$previousMonthDays = (int) $monthStart->modify('-1 month')->format('t');
$defaultStartDate = $isCurrentMonth ? date('Y-m-d') : $monthStart->format('Y-m-d');

function calendar_url(string $month, string $type = ''): string
{
    $params = ['month' => $month];
    if ($type !== '') {
        $params['type'] = $type;
    }
    return page_url('calendar', $params);
}

function calendar_event_payload(array $event): string
{
    return e(json_encode([
        'id' => (int) $event['id'],
        'title' => $event['title'],
        'type' => status_label($event['event_type']),
        'typeKey' => $event['event_type'],
        'date' => date('l, F j, Y', strtotime($event['start_at'])),
        'time' => date('g:i A', strtotime($event['start_at'])) . ($event['end_at'] ? ' – ' . date('g:i A', strtotime($event['end_at'])) : ''),
        'location' => $event['location'] ?: 'Location not specified',
        'description' => $event['description'] ?: 'No additional details provided.',
        'creator' => $event['creator'],
        'startValue' => date('Y-m-d\TH:i', strtotime($event['start_at'])),
        'endValue' => $event['end_at'] ? date('Y-m-d\TH:i', strtotime($event['end_at'])) : '',
        'locationValue' => $event['location'] ?: '',
        'descriptionValue' => $event['description'] ?: '',
    ], JSON_HEX_APOS | JSON_HEX_QUOT));
}
?>

<section class="page-head calendar-page-head">
    <div>
        <p class="eyebrow">Quality assurance planning</p>
        <h1>QA calendar</h1>
        <p>Coordinate audits, document reviews, training, meetings, and compliance deadlines.</p>
    </div>
    <div class="calendar-head-actions">
        <a class="btn btn-secondary" href="<?= e(calendar_url(date('Y-m'), $selectedType)) ?>"><?= icon('calendar', 17) ?> Today</a>
        <?php if (has_role('admin', 'dco')): ?><button class="btn btn-primary" type="button" data-modal-open="new-event"><?= icon('plus', 18) ?> Add activity</button><?php endif; ?>
    </div>
</section>

<section class="calendar-kpis" aria-label="Monthly activity summary">
    <?php foreach ([
        'audit' => ['Audits', 'Assurance checks'],
        'review' => ['Reviews', 'Document decisions'],
        'training' => ['Training', 'Capability building'],
        'deadline' => ['Deadlines', 'Required submissions'],
    ] as $type => $copy): ?>
        <a class="calendar-kpi <?= $selectedType === $type ? 'active' : '' ?>" href="<?= e(calendar_url($requestedMonth, $selectedType === $type ? '' : $type)) ?>">
            <span class="calendar-type-icon <?= e($type) ?>"><?= icon($type === 'deadline' ? 'calendar' : ($type === 'review' ? 'approval' : ($type === 'training' ? 'users' : 'document')), 18) ?></span>
            <span><strong><?= $counts[$type] ?></strong><b><?= e($copy[0]) ?></b><small><?= e($copy[1]) ?></small></span>
        </a>
    <?php endforeach; ?>
</section>

<section class="calendar-workspace">
    <article class="panel calendar-panel calendar-panel-refined">
        <div class="calendar-toolbar">
            <div class="month-navigation">
                <a class="icon-button" href="<?= e(calendar_url($previousMonth, $selectedType)) ?>" aria-label="Previous month"><span aria-hidden="true">‹</span></a>
                <div><h2><?= e($monthStart->format('F Y')) ?></h2><span><?= count($events) ?> scheduled activit<?= count($events) === 1 ? 'y' : 'ies' ?><?= $selectedType ? ' · ' . e(status_label($selectedType)) : '' ?></span></div>
                <a class="icon-button" href="<?= e(calendar_url($nextMonth, $selectedType)) ?>" aria-label="Next month"><span aria-hidden="true">›</span></a>
            </div>
            <div class="calendar-filters" aria-label="Filter activities">
                <a class="<?= $selectedType === '' ? 'active' : '' ?>" href="<?= e(calendar_url($requestedMonth)) ?>">All</a>
                <?php foreach ($allowedTypes as $type): ?><a class="<?= $selectedType === $type ? 'active' : '' ?>" href="<?= e(calendar_url($requestedMonth, $type)) ?>"><i class="event-dot <?= e($type) ?>"></i><?= e(status_label($type)) ?></a><?php endforeach; ?>
            </div>
        </div>

        <div class="calendar-scroll">
            <div class="calendar-grid weekdays">
                <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day): ?><div><span class="weekday-full"><?= e($day) ?></span><span class="weekday-short"><?= e(substr($day, 0, 3)) ?></span></div><?php endforeach; ?>
            </div>
            <div class="calendar-grid days calendar-days-refined">
                <?php for ($cell = 0; $cell < $cellCount; $cell++):
                    $dayNumber = $cell - $leadingDays + 1;
                    $outside = false;
                    if ($dayNumber < 1) {
                        $displayDay = $previousMonthDays + $dayNumber;
                        $cellDate = $monthStart->modify($dayNumber - 1 . ' days');
                        $outside = true;
                    } elseif ($dayNumber > $daysInMonth) {
                        $displayDay = $dayNumber - $daysInMonth;
                        $cellDate = $monthEnd->modify('+' . ($displayDay - 1) . ' days');
                        $outside = true;
                    } else {
                        $displayDay = $dayNumber;
                        $cellDate = $monthStart->modify('+' . ($dayNumber - 1) . ' days');
                    }
                    $dateKey = $cellDate->format('Y-m-d');
                    $dayEvents = $outside ? [] : ($eventsByDate[$dateKey] ?? []);
                    $isToday = $dateKey === date('Y-m-d');
                ?>
                    <div class="calendar-day <?= $outside ? 'outside' : '' ?> <?= $isToday ? 'today' : '' ?> <?= $dayEvents ? 'has-events' : '' ?>">
                        <div class="calendar-day-head"><time datetime="<?= e($dateKey) ?>"><?= $displayDay ?></time><?php if ($isToday): ?><small>Today</small><?php endif; ?></div>
                        <div class="calendar-day-events">
                            <?php foreach (array_slice($dayEvents, 0, 3) as $event): ?>
                                <button class="calendar-event-card <?= e($event['event_type']) ?>" type="button" data-calendar-event='<?= calendar_event_payload($event) ?>'>
                                    <span><?= e(date('g:i', strtotime($event['start_at']))) ?></span><strong><?= e($event['title']) ?></strong>
                                </button>
                            <?php endforeach; ?>
                            <?php if (count($dayEvents) > 3): ?><small class="more-events">+<?= count($dayEvents) - 3 ?> more</small><?php endif; ?>
                        </div>
                    </div>
                <?php endfor; ?>
            </div>
        </div>

        <div class="calendar-legend">
            <span>Activity types</span>
            <?php foreach ($allowedTypes as $type): ?><small><i class="event-dot <?= e($type) ?>"></i><?= e(status_label($type)) ?></small><?php endforeach; ?>
        </div>
    </article>

    <aside class="panel agenda-panel agenda-panel-refined">
        <div class="panel-head">
            <div><p class="eyebrow"><?= $isCurrentMonth ? 'Coming up' : 'Selected month' ?></p><h2><?= e($monthStart->format('F')) ?> agenda</h2></div>
            <span class="agenda-count"><?= count($events) ?></span>
        </div>
        <?php if ($selectedType): ?><div class="active-calendar-filter"><span>Showing <?= e(status_label($selectedType)) ?></span><a href="<?= e(calendar_url($requestedMonth)) ?>">Clear</a></div><?php endif; ?>
        <div class="agenda-list agenda-list-refined">
            <?php foreach ($events as $event): ?>
                <button class="agenda-item agenda-item-refined" type="button" data-calendar-event='<?= calendar_event_payload($event) ?>'>
                    <time datetime="<?= e($event['start_at']) ?>"><strong><?= e(date('d', strtotime($event['start_at']))) ?></strong><span><?= e(strtoupper(date('D', strtotime($event['start_at'])))) ?></span></time>
                    <span class="agenda-copy"><span class="agenda-type <?= e($event['event_type']) ?>"><i class="event-dot <?= e($event['event_type']) ?>"></i><?= e(status_label($event['event_type'])) ?></span><strong><?= e($event['title']) ?></strong><small><?= e(date('g:i A', strtotime($event['start_at']))) ?><?= $event['location'] ? ' · ' . e($event['location']) : '' ?></small></span>
                    <span class="agenda-chevron" aria-hidden="true">›</span>
                </button>
            <?php endforeach; ?>
            <?php if (!$events): ?><div class="empty-state calendar-empty"><div class="empty-icon"><?= icon('calendar') ?></div><h3>No scheduled activities</h3><p><?= $selectedType ? 'Clear the filter or choose another month.' : 'This month is clear. Add a QA activity when you are ready.' ?></p></div><?php endif; ?>
        </div>
        <?php if ($events): ?><div class="agenda-foot"><span><?= icon('calendar', 16) ?> <?= count($events) ?> activit<?= count($events) === 1 ? 'y' : 'ies' ?> planned</span><small>Times shown in Asia/Manila</small></div><?php endif; ?>
    </aside>
</section>

<div class="modal" id="event-details" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog event-detail-dialog">
        <button class="modal-close" type="button" data-modal-close aria-label="Close">×</button>
        <div class="event-detail-label"><i class="event-dot" data-event-dot></i><span data-event-type></span></div>
        <h2 data-event-title></h2>
        <div class="event-detail-meta">
            <div><?= icon('calendar', 18) ?><span><small>Date and time</small><strong data-event-schedule></strong></span></div>
            <div><?= icon('document', 18) ?><span><small>Location</small><strong data-event-location></strong></span></div>
        </div>
        <div class="event-detail-description"><small>Activity details</small><p data-event-description></p></div>
        <p class="event-detail-owner">Created by <strong data-event-creator></strong></p>
        <?php if (has_role('admin', 'dco')): ?><div class="table-actions"><button class="btn btn-secondary" type="button" data-event-edit>Edit activity</button><form method="post" action="<?= e(url('index.php?action=delete_event')) ?>" data-confirm="Delete this calendar activity permanently?"><?= csrf_field() ?><input type="hidden" name="event_id" data-event-delete-id><input type="hidden" name="return_month" value="<?= e($requestedMonth) ?>"><button class="btn btn-danger-soft" type="submit">Delete activity</button></form></div><?php endif; ?>
    </div>
</div>

<?php if (has_role('admin', 'dco')): ?>
<div class="modal" id="edit-event" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog calendar-event-form">
        <button class="modal-close" type="button" data-modal-close aria-label="Close">×</button>
        <p class="eyebrow">QA schedule</p><h2>Edit activity</h2>
        <form class="stack-form" method="post" action="<?= e(url('index.php?action=update_event')) ?>">
            <?= csrf_field() ?><input type="hidden" name="event_id" data-edit-event-id><input type="hidden" name="return_month" value="<?= e($requestedMonth) ?>">
            <label>Activity title<input name="title" data-edit-event-title required></label>
            <label>Activity type<select name="event_type" data-edit-event-type><option value="audit">Audit</option><option value="review">Review</option><option value="training">Training</option><option value="deadline">Deadline</option><option value="meeting">Meeting</option></select></label>
            <div class="form-grid two-col"><label>Starts<input type="datetime-local" name="start_at" data-edit-event-start required></label><label>Ends<input type="datetime-local" name="end_at" data-edit-event-end></label></div>
            <label>Location<input name="location" data-edit-event-location></label>
            <label>Description<textarea name="description" rows="3" data-edit-event-description></textarea></label>
            <button class="btn btn-primary btn-block" type="submit">Save activity changes</button>
        </form>
    </div>
</div>
<div class="modal" id="new-event" hidden>
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog calendar-event-form">
        <button class="modal-close" type="button" data-modal-close aria-label="Close">×</button>
        <p class="eyebrow">QA schedule</p><h2>Add an activity</h2><p class="muted">Publish an audit, review, training session, meeting, or required deadline.</p>
        <form class="stack-form" method="post" action="<?= e(url('index.php?action=create_event')) ?>">
            <?= csrf_field() ?><input type="hidden" name="return_month" value="<?= e($requestedMonth) ?>">
            <label>Activity title<input name="title" placeholder="e.g. Internal quality audit" required></label>
            <label>Activity type<select name="event_type"><option value="audit">Audit</option><option value="review">Review</option><option value="training">Training</option><option value="deadline">Deadline</option><option value="meeting">Meeting</option></select></label>
            <div class="form-grid two-col"><label>Starts<input type="datetime-local" name="start_at" value="<?= e($defaultStartDate) ?>T09:00" required></label><label>Ends<input type="datetime-local" name="end_at"></label></div>
            <label>Location<input name="location" placeholder="Building, room, or online"></label>
            <label>Description<textarea name="description" rows="3" placeholder="Purpose, participants, or preparation notes"></textarea></label>
            <button class="btn btn-primary btn-block" type="submit">Add to QA calendar</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_login('admin');

$counts = ['pending' => 0, 'under_review' => 0, 'documents_required' => 0, 'approved' => 0, 'rejected' => 0];
foreach (q_all('SELECT status, COUNT(*) n FROM applications GROUP BY status') as $r) {
    $counts[$r['status']] = (int) $r['n'];
}
$total = array_sum($counts);
$today = (int) q_value('SELECT COUNT(*) FROM applications WHERE DATE(submitted_at) = CURDATE()');
$citizens = (int) q_value('SELECT COUNT(*) FROM citizens');
$byService = q_all("SELECT s.name, s.code, COUNT(a.id) AS n,
                           SUM(a.status = 'approved') AS approved, SUM(a.status IN ('pending','under_review','documents_required')) AS open_n
                    FROM services s LEFT JOIN applications a ON a.service_id = s.id
                    GROUP BY s.id ORDER BY s.id");
$queue = q_all("SELECT a.id, a.reference_no, a.status, a.submitted_at, s.name AS service_name, c.full_name,
                       DATEDIFF(NOW(), a.submitted_at) AS age_days, s.processing_days
                FROM applications a JOIN services s ON s.id = a.service_id JOIN citizens c ON c.id = a.citizen_id
                WHERE a.status IN ('pending','under_review')
                ORDER BY a.submitted_at ASC LIMIT 8");
$recentDecisions = q_all("SELECT a.id, a.reference_no, a.status, a.decided_at, s.name AS service_name, ad.full_name AS officer
                          FROM applications a JOIN services s ON s.id = a.service_id LEFT JOIN administrators ad ON ad.id = a.processed_by
                          WHERE a.status IN ('approved','rejected') ORDER BY a.decided_at DESC LIMIT 5");
$maxService = max(1, ...array_map(fn($r) => (int) $r['n'], $byService ?: [['n' => 1]]));

$pageTitle = 'Admin Dashboard';
$layout = 'app';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p class="sub"><?= e($user['name']) ?>, <?= e($user['designation']) ?> &middot; <?= date('l, d F Y') ?></p>
    </div>
    <a href="<?= url('admin/applications.php?status=pending') ?>" class="btn btn-primary"><i class="bi bi-inboxes me-1"></i>Open pending queue</a>
</div>

<div class="row g-3 mb-4">
    <?php
    $kpis = [
        ['New (pending)', $counts['pending'], 'hourglass-split', 'secondary', 'pending'],
        ['Under review', $counts['under_review'], 'search', 'info', 'under_review'],
        ['Waiting for citizen', $counts['documents_required'], 'file-earmark-arrow-up', 'warning', 'documents_required'],
        ['Approved', $counts['approved'], 'patch-check', 'success', 'approved'],
        ['Rejected', $counts['rejected'], 'x-octagon', 'danger', 'rejected'],
        ['Received today', $today, 'calendar-check', 'primary', ''],
    ];
    foreach ($kpis as [$label, $num, $icon, $color, $status]): ?>
        <div class="col-6 col-lg-4 col-xxl-2">
            <a class="kpi text-decoration-none text-reset" href="<?= url('admin/applications.php' . ($status ? '?status=' . $status : '?date_from=' . date('Y-m-d'))) ?>">
                <div class="kpi-icon bg-soft-<?= $color ?>"><i class="bi bi-<?= $icon ?>"></i></div>
                <div><div class="kpi-num"><?= $num ?></div><div class="kpi-label"><?= e($label) ?></div></div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between">
                <span><i class="bi bi-list-task me-2 text-primary"></i>Work queue (oldest first)</span>
                <a class="small" href="<?= url('admin/applications.php') ?>">All applications</a>
            </div>
            <?php if ($queue): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Reference</th><th>Applicant</th><th>Service</th><th>Status</th><th>Waiting</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($queue as $q): $late = (int) $q['age_days'] > (int) $q['processing_days']; ?>
                            <tr>
                                <td class="ref-no"><?= e($q['reference_no']) ?></td>
                                <td><?= e($q['full_name']) ?></td>
                                <td class="small"><?= e($q['service_name']) ?></td>
                                <td><?= status_badge($q['status']) ?></td>
                                <td class="small <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= (int) $q['age_days'] ?> day(s)<?= $late ? ' (late)' : '' ?></td>
                                <td class="text-end"><a class="btn btn-sm btn-primary" href="<?= url('admin/view_application.php?id=' . $q['id']) ?>">Review</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state"><i class="bi bi-check2-circle"></i>No applications are waiting. The queue is clear.</div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-clock-history me-2 text-primary"></i>Recent decisions</div>
            <div class="list-group list-group-flush">
                <?php foreach ($recentDecisions as $r): ?>
                    <a class="list-group-item list-group-item-action d-flex flex-wrap justify-content-between gap-2" href="<?= url('admin/view_application.php?id=' . $r['id']) ?>">
                        <span><span class="ref-no"><?= e($r['reference_no']) ?></span> <span class="small text-muted ms-1"><?= e($r['service_name']) ?></span></span>
                        <span class="small"><?= status_badge($r['status']) ?> <span class="text-muted ms-1"><?= format_date($r['decided_at'], true) ?> &middot; <?= e($r['officer'] ?? '-') ?></span></span>
                    </a>
                <?php endforeach; ?>
                <?php if (!$recentDecisions): ?><div class="list-group-item small text-muted">No decisions yet.</div><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-bar-chart me-2 text-primary"></i>Applications by service</div>
            <div class="card-body">
                <?php foreach ($byService as $s): ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold"><i class="bi bi-<?= service_icon($s['code']) ?> me-1 text-primary"></i><?= e($s['name']) ?></span>
                            <span><?= (int) $s['n'] ?></span>
                        </div>
                        <div class="bar-track"><div class="bar-fill" style="width: <?= round((int) $s['n'] / $maxService * 100) ?>%"></div></div>
                        <div class="small text-muted mt-1"><?= (int) $s['open_n'] ?> open &middot; <?= (int) $s['approved'] ?> approved</div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-body d-flex gap-3 align-items-center">
                <div class="kpi-icon bg-soft-primary rounded-3 d-grid" style="width:48px;height:48px;place-items:center;font-size:1.3rem"><i class="bi bi-people"></i></div>
                <div class="flex-grow-1"><div class="kpi-num fs-4 fw-bold"><?= $citizens ?></div><div class="small text-muted">Registered citizens</div></div>
                <a href="<?= url('admin/citizens.php') ?>" class="btn btn-sm btn-outline-primary">Manage</a>
            </div>
            <div class="card-footer bg-white small text-muted">Total applications: <?= $total ?></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

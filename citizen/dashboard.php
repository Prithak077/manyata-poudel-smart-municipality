<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_login('citizen');
$cid = (int) $user['citizen_id'];

$counts = ['total' => 0, 'pending' => 0, 'under_review' => 0, 'documents_required' => 0, 'approved' => 0, 'rejected' => 0];
foreach (q_all('SELECT status, COUNT(*) n FROM applications WHERE citizen_id = ? GROUP BY status', [$cid]) as $r) {
    $counts[$r['status']] = (int) $r['n'];
    $counts['total'] += (int) $r['n'];
}
$recent = q_all('SELECT a.id, a.reference_no, a.status, a.submitted_at, a.updated_at, s.name AS service_name, s.code
                 FROM applications a JOIN services s ON s.id = a.service_id
                 WHERE a.citizen_id = ? ORDER BY a.updated_at DESC, a.id DESC LIMIT 5', [$cid]);
$needsAction = q_all("SELECT a.id, a.reference_no, s.name AS service_name FROM applications a JOIN services s ON s.id = a.service_id
                      WHERE a.citizen_id = ? AND a.status = 'documents_required'", [$cid]);
$notes = q_all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 4', [$user['id']]);
$services = q_all('SELECT * FROM services WHERE is_active = 1 ORDER BY id');

$pageTitle = 'Dashboard';
$layout = 'app';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Namaste, <?= e(explode(' ', $user['name'])[0]) ?></h1>
        <p class="sub">Here is the status of your applications.</p>
    </div>
    <a href="<?= url('citizen/apply.php') ?>" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i>New application</a>
</div>

<?php foreach ($needsAction as $n): ?>
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span><i class="bi bi-exclamation-triangle me-2"></i>The office needs documents for your <?= e($n['service_name']) ?> application <strong><?= e($n['reference_no']) ?></strong>.</span>
        <a href="<?= url('citizen/view_application.php?id=' . $n['id']) ?>" class="btn btn-sm btn-warning">Upload now</a>
    </div>
<?php endforeach; ?>

<div class="row g-3 mb-4">
    <?php
    $kpis = [
        ['Total applications', $counts['total'], 'folder2-open', 'primary'],
        ['In progress', $counts['pending'] + $counts['under_review'], 'hourglass-split', 'info'],
        ['Need documents', $counts['documents_required'], 'file-earmark-arrow-up', 'warning'],
        ['Approved', $counts['approved'], 'patch-check', 'success'],
    ];
    foreach ($kpis as [$label, $num, $icon, $color]): ?>
        <div class="col-6 col-xl-3">
            <div class="kpi">
                <div class="kpi-icon bg-soft-<?= $color ?>"><i class="bi bi-<?= $icon ?>"></i></div>
                <div><div class="kpi-num"><?= $num ?></div><div class="kpi-label"><?= e($label) ?></div></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clock-history me-2 text-primary"></i>Recent applications</span>
                <a href="<?= url('citizen/applications.php') ?>" class="small">View all</a>
            </div>
            <?php if ($recent): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Reference</th><th>Service</th><th>Status</th><th>Updated</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($recent as $r): ?>
                            <tr>
                                <td class="ref-no"><?= e($r['reference_no']) ?></td>
                                <td><?= e($r['service_name']) ?></td>
                                <td><?= status_badge($r['status']) ?></td>
                                <td class="small text-muted"><?= format_date($r['updated_at']) ?></td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= url('citizen/view_application.php?id=' . $r['id']) ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state"><i class="bi bi-folder2-open"></i>You have not applied for anything yet.<br>
                    <a href="<?= url('citizen/apply.php') ?>" class="btn btn-primary btn-sm mt-3">Apply for a service</a></div>
            <?php endif; ?>
        </div>

        <h2 class="h6 fw-bold text-muted text-uppercase small mb-3">Quick apply</h2>
        <div class="row g-3">
            <?php foreach ($services as $s): ?>
                <div class="col-md-4">
                    <a class="service-card d-flex align-items-center gap-3 p-3 text-decoration-none text-reset" href="<?= url('citizen/apply.php?service=' . urlencode($s['code'])) ?>">
                        <div class="service-icon" style="width:44px;height:44px;font-size:1.2rem"><i class="bi bi-<?= service_icon($s['code']) ?>"></i></div>
                        <div class="fw-semibold small"><?= e($s['name']) ?></div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-bell me-2 text-primary"></i>Latest notifications</span>
                <a href="<?= url('citizen/notifications.php') ?>" class="small">All</a>
            </div>
            <div class="list-group list-group-flush">
                <?php foreach ($notes as $n): ?>
                    <div class="list-group-item notif-item <?= $n['is_read'] ? '' : 'unread' ?>">
                        <div class="fw-semibold small"><?= e($n['title']) ?></div>
                        <div class="small text-muted"><?= e(mb_strimwidth($n['message'], 0, 110, '...')) ?></div>
                        <div class="small text-muted mt-1"><?= format_date($n['created_at'], true) ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$notes): ?><div class="list-group-item small text-muted">No notifications yet.</div><?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

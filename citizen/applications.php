<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_login('citizen');
$cid = (int) $user['citizen_id'];
$status = get('status');
$validStatuses = ['pending', 'under_review', 'documents_required', 'approved', 'rejected'];

$where = 'a.citizen_id = ?';
$params = [$cid];
if (in_array($status, $validStatuses, true)) {
    $where .= ' AND a.status = ?';
    $params[] = $status;
}
$p = paginate((int) q_value("SELECT COUNT(*) FROM applications a WHERE $where", $params), 10);
$rows = q_all("SELECT a.id, a.reference_no, a.status, a.submitted_at, a.updated_at, a.certificate_no, s.name AS service_name, s.code
               FROM applications a JOIN services s ON s.id = a.service_id
               WHERE $where ORDER BY a.submitted_at DESC, a.id DESC LIMIT {$p['limit']} OFFSET {$p['offset']}", $params);

$pageTitle = 'My Applications';
$layout = 'app';
$active = 'applications';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>My applications</h1><p class="sub"><?= $p['total'] ?> application(s)</p></div>
    <a href="<?= url('citizen/apply.php') ?>" class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i>New application</a>
</div>

<ul class="nav nav-pills mb-3 gap-1 flex-wrap">
    <li class="nav-item"><a class="nav-link <?= $status === '' ? 'active' : '' ?>" href="?">All</a></li>
    <?php foreach ($validStatuses as $s): [$label] = status_info($s); ?>
        <li class="nav-item"><a class="nav-link <?= $status === $s ? 'active' : '' ?>" href="?status=<?= $s ?>"><?= e($label) ?></a></li>
    <?php endforeach; ?>
</ul>

<div class="card">
    <?php if ($rows): ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Reference</th><th>Service</th><th>Submitted</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="ref-no"><?= e($r['reference_no']) ?></td>
                        <td><i class="bi bi-<?= service_icon($r['code']) ?> text-primary me-1"></i><?= e($r['service_name']) ?></td>
                        <td class="small"><?= format_date($r['submitted_at'], true) ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td class="text-end text-nowrap">
                            <?php if ($r['status'] === 'approved'): ?>
                                <a class="btn btn-sm btn-success" href="<?= url('certificate.php?id=' . $r['id']) ?>" title="Download certificate"><i class="bi bi-download"></i> Certificate</a>
                            <?php endif; ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= url('citizen/view_application.php?id=' . $r['id']) ?>">Open</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white"><?= render_pagination($p) ?></div>
    <?php else: ?>
        <div class="empty-state"><i class="bi bi-folder2-open"></i>No applications found.</div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

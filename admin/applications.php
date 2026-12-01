<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_login('admin');
$validStatuses = ['pending', 'under_review', 'documents_required', 'approved', 'rejected'];
$services = q_all('SELECT id, name FROM services ORDER BY id');

$f = ['q' => get('q'), 'status' => get('status'), 'service' => get('service'), 'date_from' => get('date_from'), 'date_to' => get('date_to'), 'citizen' => get('citizen')];
$where = ['1=1'];
$params = [];
if ($f['q'] !== '') {
    $where[] = '(a.reference_no LIKE ? OR c.full_name LIKE ? OR c.citizenship_no LIKE ? OR c.phone LIKE ? OR a.certificate_no LIKE ?)';
    $like = '%' . $f['q'] . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($f['status'], $validStatuses, true)) {
    $where[] = 'a.status = ?';
    $params[] = $f['status'];
}
if (ctype_digit($f['service'])) {
    $where[] = 'a.service_id = ?';
    $params[] = (int) $f['service'];
}
if (valid_date($f['date_from'])) {
    $where[] = 'a.submitted_at >= ?';
    $params[] = $f['date_from'] . ' 00:00:00';
}
if (valid_date($f['date_to'])) {
    $where[] = 'a.submitted_at <= ?';
    $params[] = $f['date_to'] . ' 23:59:59';
}
if (ctype_digit($f['citizen'])) {
    $where[] = 'a.citizen_id = ?';
    $params[] = (int) $f['citizen'];
}
$whereSql = implode(' AND ', $where);
$from = 'FROM applications a JOIN services s ON s.id = a.service_id JOIN citizens c ON c.id = a.citizen_id';

// CSV export of the current filter
if (get('export') === 'csv') {
    $rows = q_all("SELECT a.reference_no, s.name AS service, c.full_name, c.citizenship_no, c.phone, a.status, a.submitted_at, a.decided_at, a.certificate_no
                   $from WHERE $whereSql ORDER BY a.submitted_at DESC", $params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="applications-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8
    fputcsv($out, ['Reference', 'Service', 'Applicant', 'Citizenship no.', 'Mobile', 'Status', 'Submitted', 'Decided', 'Certificate no.']);
    foreach ($rows as $r) {
        // stop spreadsheet formula injection
        $r = array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r);
        $r['status'] = status_info($r['status'])[0];
        fputcsv($out, $r);
    }
    exit;
}

$p = paginate((int) q_value("SELECT COUNT(*) $from WHERE $whereSql", $params), 15);
$rows = q_all("SELECT a.id, a.reference_no, a.status, a.submitted_at, a.updated_at, s.name AS service_name, s.code,
                      c.full_name, c.phone, (SELECT COUNT(*) FROM documents d WHERE d.application_id = a.id) AS doc_count,
                      (SELECT COUNT(*) FROM applications x WHERE x.duplicate_key = a.duplicate_key AND x.id <> a.id) AS dup_count
               $from WHERE $whereSql ORDER BY a.submitted_at DESC, a.id DESC LIMIT {$p['limit']} OFFSET {$p['offset']}", $params);

$pageTitle = 'Applications';
$layout = 'app';
$active = 'applications';
require __DIR__ . '/../includes/header.php';
$exportParams = array_filter($f) + ['export' => 'csv'];
?>
<div class="page-head">
    <div><h1>Applications</h1><p class="sub"><?= $p['total'] ?> found</p></div>
    <a class="btn btn-outline-primary" href="?<?= e(http_build_query($exportParams)) ?>"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>
</div>

<form class="card card-body mb-4" method="get">
    <div class="row g-2 align-items-end">
        <div class="col-lg-3">
            <label class="form-label small" for="q">Search</label>
            <input type="search" class="form-control" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Reference, name, citizenship, mobile">
        </div>
        <div class="col-6 col-lg-2">
            <label class="form-label small" for="status">Status</label>
            <select class="form-select" id="status" name="status">
                <option value="">All</option>
                <?php foreach ($validStatuses as $s): ?><option value="<?= $s ?>" <?= selected($f['status'], $s) ?>><?= e(status_info($s)[0]) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-lg-2">
            <label class="form-label small" for="service">Service</label>
            <select class="form-select" id="service" name="service">
                <option value="">All</option>
                <?php foreach ($services as $s): ?><option value="<?= $s['id'] ?>" <?= selected($f['service'], $s['id']) ?>><?= e($s['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-lg-2">
            <label class="form-label small" for="date_from">From</label>
            <input type="date" class="form-control" id="date_from" name="date_from" value="<?= e($f['date_from']) ?>">
        </div>
        <div class="col-6 col-lg-2">
            <label class="form-label small" for="date_to">To</label>
            <input type="date" class="form-control" id="date_to" name="date_to" value="<?= e($f['date_to']) ?>">
        </div>
        <div class="col-lg-1 d-flex gap-1">
            <?php if ($f['citizen'] !== ''): ?><input type="hidden" name="citizen" value="<?= e($f['citizen']) ?>"><?php endif; ?>
            <button class="btn btn-primary flex-grow-1" type="submit" aria-label="Filter"><i class="bi bi-funnel"></i></button>
            <a class="btn btn-light" href="?" aria-label="Clear filters"><i class="bi bi-x-lg"></i></a>
        </div>
    </div>
</form>

<div class="card">
    <?php if ($rows): ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Reference</th><th>Applicant</th><th>Service</th><th>Submitted</th><th>Docs</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><span class="ref-no"><?= e($r['reference_no']) ?></span>
                            <?php if ((int) $r['dup_count'] > 0): ?><span class="badge text-bg-danger ms-1" title="Possible duplicate"><i class="bi bi-files"></i> dup</span><?php endif; ?></td>
                        <td><?= e($r['full_name']) ?><div class="small text-muted"><?= e($r['phone']) ?></div></td>
                        <td class="small"><i class="bi bi-<?= service_icon($r['code']) ?> text-primary me-1"></i><?= e($r['service_name']) ?></td>
                        <td class="small"><?= format_date($r['submitted_at'], true) ?></td>
                        <td class="small"><?= (int) $r['doc_count'] ?></td>
                        <td><?= status_badge($r['status']) ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-primary" href="<?= url('admin/view_application.php?id=' . $r['id']) ?>">Review</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">Page <?= $p['page'] ?> of <?= $p['pages'] ?></span>
            <?= render_pagination($p) ?>
        </div>
    <?php else: ?>
        <div class="empty-state"><i class="bi bi-inboxes"></i>No applications match these filters.</div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

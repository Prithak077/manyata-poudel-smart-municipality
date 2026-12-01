<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_login('admin');

$year = (int) (get('year') ?: date('Y'));
if ($year < 2000 || $year > 2100) $year = (int) date('Y');
$years = array_column(q_all('SELECT DISTINCT YEAR(submitted_at) y FROM applications ORDER BY y DESC'), 'y');
if (!in_array($year, $years)) array_unshift($years, $year);

$services = q_all('SELECT id, name, code FROM services ORDER BY id');

// monthly counts per service
$monthly = [];
foreach (q_all('SELECT MONTH(submitted_at) m, service_id, COUNT(*) n FROM applications WHERE YEAR(submitted_at) = ? GROUP BY m, service_id', [$year]) as $r) {
    $monthly[(int) $r['m']][(int) $r['service_id']] = (int) $r['n'];
}
$maxMonth = 1;
for ($m = 1; $m <= 12; $m++) $maxMonth = max($maxMonth, array_sum($monthly[$m] ?? []));

// status per service
$statusRows = q_all("SELECT s.name,
        COUNT(a.id) total,
        SUM(a.status = 'pending') pending, SUM(a.status = 'under_review') under_review,
        SUM(a.status = 'documents_required') documents_required,
        SUM(a.status = 'approved') approved, SUM(a.status = 'rejected') rejected,
        ROUND(AVG(CASE WHEN a.decided_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, a.submitted_at, a.decided_at) END) / 24, 1) avg_days
    FROM services s LEFT JOIN applications a ON a.service_id = s.id AND YEAR(a.submitted_at) = ?
    GROUP BY s.id ORDER BY s.id", [$year]);

// officer workload
$officers = q_all("SELECT ad.full_name, ad.designation,
        SUM(a.status = 'approved') approved, SUM(a.status = 'rejected') rejected,
        (SELECT COUNT(*) FROM documents d WHERE d.verified_by = ad.id) docs_checked
    FROM administrators ad LEFT JOIN applications a ON a.processed_by = ad.id AND YEAR(a.submitted_at) = ?
    GROUP BY ad.id ORDER BY approved DESC", [$year]);

// births and deaths by ward
$wards = q_all("SELECT ward_no, SUM(kind = 'b') births, SUM(kind = 'd') deaths FROM (
        SELECT b.ward_no, 'b' kind FROM birth_details b JOIN applications a ON a.id = b.application_id WHERE a.status = 'approved' AND YEAR(a.decided_at) = ?
        UNION ALL
        SELECT d.ward_no, 'd' kind FROM death_details d JOIN applications a ON a.id = d.application_id WHERE a.status = 'approved' AND YEAR(a.decided_at) = ?
    ) x GROUP BY ward_no ORDER BY ward_no", [$year, $year]);

$pageTitle = 'Reports';
$layout = 'app';
$active = 'reports';
require __DIR__ . '/../includes/header.php';
$colors = ['#0b3d91', '#dc143c', '#0a7ea4', '#d39e00', '#198754'];
?>
<div class="page-head">
    <div><h1>Reports</h1><p class="sub">Figures for <?= $year ?>, calculated from the live database.</p></div>
    <form method="get" class="d-flex gap-2 no-print">
        <select class="form-select" name="year" aria-label="Year" onchange="this.form.submit()">
            <?php foreach ($years as $y): ?><option <?= selected($year, $y) ?>><?= (int) $y ?></option><?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-outline-primary text-nowrap" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>
    </form>
</div>

<div class="card mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2">
        <span><i class="bi bi-bar-chart me-2 text-primary"></i>Applications per month</span>
        <span class="small d-flex flex-wrap gap-3">
            <?php foreach ($services as $i => $s): ?><span><span class="d-inline-block rounded-1 me-1" style="width:10px;height:10px;background:<?= $colors[$i % 5] ?>"></span><?= e($s['name']) ?></span><?php endforeach; ?>
        </span>
    </div>
    <div class="card-body">
        <div class="d-flex align-items-end gap-2" style="height: 220px" role="img" aria-label="Monthly applications chart">
            <?php for ($m = 1; $m <= 12; $m++): $tot = array_sum($monthly[$m] ?? []); ?>
                <div class="flex-fill d-flex flex-column align-items-center h-100 justify-content-end" title="<?= date('F', mktime(0, 0, 0, $m, 1)) ?>: <?= $tot ?>">
                    <div class="small fw-semibold mb-1"><?= $tot ?: '' ?></div>
                    <div class="w-100 d-flex flex-column-reverse rounded-top overflow-hidden" style="height: <?= round($tot / $maxMonth * 170) ?>px; max-width: 42px; background:#eef2f9">
                        <?php foreach ($services as $i => $s): $n = $monthly[$m][$s['id']] ?? 0; if (!$n) continue; ?>
                            <div style="height: <?= $n / max(1, $tot) * 100 ?>%; background: <?= $colors[$i % 5] ?>"></div>
                        <?php endforeach; ?>
                    </div>
                    <div class="small text-muted mt-1"><?= date('M', mktime(0, 0, 0, $m, 1)) ?></div>
                </div>
            <?php endfor; ?>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><i class="bi bi-table me-2 text-primary"></i>Status by service</div>
    <div class="table-responsive">
        <table class="table mb-0">
            <thead><tr><th>Service</th><th>Total</th><th>Pending</th><th>Under review</th><th>Need documents</th><th>Approved</th><th>Rejected</th><th>Approval rate</th><th>Avg. days to decide</th></tr></thead>
            <tbody>
            <?php $sum = ['total' => 0, 'pending' => 0, 'under_review' => 0, 'documents_required' => 0, 'approved' => 0, 'rejected' => 0];
            foreach ($statusRows as $r): foreach ($sum as $k => $v) $sum[$k] += (int) $r[$k];
                $decided = (int) $r['approved'] + (int) $r['rejected']; ?>
                <tr>
                    <td class="fw-semibold"><?= e($r['name']) ?></td>
                    <td><?= (int) $r['total'] ?></td><td><?= (int) $r['pending'] ?></td><td><?= (int) $r['under_review'] ?></td>
                    <td><?= (int) $r['documents_required'] ?></td><td class="text-success fw-semibold"><?= (int) $r['approved'] ?></td>
                    <td class="text-danger"><?= (int) $r['rejected'] ?></td>
                    <td><?= $decided ? round((int) $r['approved'] / $decided * 100) . '%' : '-' ?></td>
                    <td><?= $r['avg_days'] !== null ? e($r['avg_days']) : '-' ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="table-light fw-bold">
                <td>All services</td><td><?= $sum['total'] ?></td><td><?= $sum['pending'] ?></td><td><?= $sum['under_review'] ?></td>
                <td><?= $sum['documents_required'] ?></td><td><?= $sum['approved'] ?></td><td><?= $sum['rejected'] ?></td>
                <td><?= ($sum['approved'] + $sum['rejected']) ? round($sum['approved'] / ($sum['approved'] + $sum['rejected']) * 100) . '%' : '-' ?></td><td></td>
            </tr>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-person-badge me-2 text-primary"></i>Officer workload</div>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead><tr><th>Officer</th><th>Approved</th><th>Rejected</th><th>Documents checked</th></tr></thead>
                    <tbody>
                    <?php foreach ($officers as $o): ?>
                        <tr><td><?= e($o['full_name']) ?><div class="small text-muted"><?= e($o['designation']) ?></div></td>
                            <td><?= (int) $o['approved'] ?></td><td><?= (int) $o['rejected'] ?></td><td><?= (int) $o['docs_checked'] ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-geo me-2 text-primary"></i>Registered births and deaths by ward</div>
            <?php if ($wards): ?>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th>Ward</th><th>Births</th><th>Deaths</th></tr></thead>
                        <tbody>
                        <?php foreach ($wards as $w): ?><tr><td>Ward <?= (int) $w['ward_no'] ?></td><td><?= (int) $w['births'] ?></td><td><?= (int) $w['deaths'] ?></td></tr><?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state"><i class="bi bi-geo"></i>No approved births or deaths in <?= $year ?>.</div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

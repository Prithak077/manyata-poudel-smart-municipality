<?php
/**
 * Public certificate verification. Anyone (a bank, a school, another office)
 * can check that a certificate number was really issued by the municipality.
 */
require __DIR__ . '/includes/bootstrap.php';

$no = strtoupper(get('no'));
$cert = null;
$subject = null;
$searched = $no !== '';
if ($searched && preg_match('/^[A-Z0-9-]{5,40}$/', $no)) {
    $cert = q_one("SELECT a.id, a.certificate_no, a.decided_at, a.service_id, s.code AS service_code, s.name AS service_name,
                          c.full_name AS citizen_name, ad.full_name AS officer_name, ad.designation
                   FROM applications a
                   JOIN services s ON s.id = a.service_id
                   JOIN citizens c ON c.id = a.citizen_id
                   LEFT JOIN administrators ad ON ad.id = a.processed_by
                   WHERE a.certificate_no = ? AND a.status = 'approved'", [$no]);
    if ($cert) {
        $subject = match ($cert['service_code']) {
            'BIRTH' => q_value('SELECT child_name FROM birth_details WHERE application_id = ?', [$cert['id']]),
            'DEATH' => q_value('SELECT deceased_name FROM death_details WHERE application_id = ?', [$cert['id']]),
            default => $cert['citizen_name'],
        };
    }
}

$pageTitle = 'Verify Certificate';
$active = 'verify';
require __DIR__ . '/includes/header.php';
?>
<div class="container py-5" style="max-width: 760px">
    <div class="text-center mb-4">
        <div class="eyebrow mb-2">Certificate check</div>
        <h1 class="section-title h2">Verify a certificate</h1>
        <p class="text-muted">Enter the certificate number printed at the top of the certificate.</p>
    </div>
    <form class="card p-3 mb-4" method="get">
        <div class="input-group input-group-lg">
            <span class="input-group-text bg-white"><i class="bi bi-patch-question"></i></span>
            <input type="text" class="form-control" name="no" value="<?= e($no) ?>" placeholder="e.g. SMC-BIRTH-2026-000001" required maxlength="40" aria-label="Certificate number">
            <button class="btn btn-primary px-4" type="submit">Verify</button>
        </div>
    </form>

    <?php if ($searched && !$cert): ?>
        <div class="alert alert-danger d-flex gap-2 fade-in"><i class="bi bi-x-octagon mt-1"></i>
            <div><strong>Not valid.</strong> No certificate with number <strong><?= e($no) ?></strong> has been issued by <?= e(MUNICIPALITY_NAME) ?>.</div>
        </div>
    <?php elseif ($cert): ?>
        <div class="card border-success fade-in">
            <div class="card-body p-4">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="kpi-icon bg-soft-success rounded-3 d-grid" style="width:52px;height:52px;place-items:center;font-size:1.5rem"><i class="bi bi-patch-check-fill"></i></div>
                    <div>
                        <div class="fw-bold text-success fs-5">Valid certificate</div>
                        <div class="small text-muted">Issued by <?= e(MUNICIPALITY_NAME) ?></div>
                    </div>
                </div>
                <dl class="row detail-list mb-0">
                    <dt class="col-sm-4">Certificate no.</dt><dd class="col-sm-8 ref-no"><?= e($cert['certificate_no']) ?></dd>
                    <dt class="col-sm-4">Type</dt><dd class="col-sm-8"><?= e($cert['service_name']) ?></dd>
                    <dt class="col-sm-4">Issued for</dt><dd class="col-sm-8"><?= e($subject) ?></dd>
                    <dt class="col-sm-4">Date of issue</dt><dd class="col-sm-8"><?= format_date($cert['decided_at']) ?></dd>
                    <dt class="col-sm-4">Approved by</dt><dd class="col-sm-8"><?= e(($cert['officer_name'] ?? '-') . ($cert['designation'] ? ', ' . $cert['designation'] : '')) ?></dd>
                </dl>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
/**
 * Public application tracking by reference number.
 * Shows only the service, dates and status, never personal details.
 */
require __DIR__ . '/includes/bootstrap.php';

$ref = strtoupper(get('ref'));
$app = null;
$history = [];
$searched = $ref !== '';
if ($searched && preg_match('/^[A-Z0-9-]{5,30}$/', $ref)) {
    $app = q_one('SELECT a.id, a.reference_no, a.status, a.submitted_at, a.updated_at, a.decided_at, s.name AS service_name, s.processing_days
                  FROM applications a JOIN services s ON s.id = a.service_id WHERE a.reference_no = ?', [$ref]);
    if ($app) {
        $history = q_all('SELECT new_status, changed_at FROM status_history WHERE application_id = ? ORDER BY changed_at, id', [$app['id']]);
    }
}

$pageTitle = 'Track Application';
$active = 'track';
require __DIR__ . '/includes/header.php';
?>
<div class="container py-5" style="max-width: 820px">
    <div class="text-center mb-4">
        <div class="eyebrow mb-2">No login needed</div>
        <h1 class="section-title h2">Track your application</h1>
        <p class="text-muted">Enter the reference number shown when you submitted the application.</p>
    </div>
    <form class="card p-3 mb-4" method="get">
        <div class="input-group input-group-lg">
            <span class="input-group-text bg-white"><i class="bi bi-upc-scan"></i></span>
            <input type="text" class="form-control" name="ref" value="<?= e($ref) ?>" placeholder="e.g. SM-BIR-261202-7F3A" required maxlength="30" aria-label="Reference number">
            <button class="btn btn-primary px-4" type="submit">Track</button>
        </div>
    </form>

    <?php if ($searched && !$app): ?>
        <div class="alert alert-warning d-flex gap-2"><i class="bi bi-search mt-1"></i>
            <div>No application was found with reference number <strong><?= e($ref) ?></strong>. Check the number and try again.</div>
        </div>
    <?php elseif ($app): ?>
        <?php
        $s = $app['status'];
        $reached = ['submitted' => true, 'review' => $s !== 'pending' || count($history) > 1, 'decision' => in_array($s, ['approved', 'rejected'], true)];
        ?>
        <div class="card fade-in">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <div class="small text-muted">Reference number</div>
                        <div class="ref-no fs-5"><?= e($app['reference_no']) ?></div>
                        <div class="fw-semibold mt-1"><?= e($app['service_name']) ?></div>
                    </div>
                    <div class="text-end"><?= status_badge($s) ?></div>
                </div>

                <div class="tracker" aria-label="Progress">
                    <div class="t-step done"><div class="t-dot"><i class="bi bi-send"></i></div>Submitted</div>
                    <div class="t-step <?= $reached['review'] ? 'done' : '' ?>"><div class="t-dot"><i class="bi bi-search"></i></div>Verification</div>
                    <div class="t-step <?= $s === 'approved' ? 'done' : ($s === 'rejected' ? 'bad' : '') ?>">
                        <div class="t-dot"><i class="bi bi-<?= $s === 'rejected' ? 'x-lg' : 'patch-check' ?>"></i></div><?= $s === 'rejected' ? 'Rejected' : 'Approved' ?>
                    </div>
                </div>

                <div class="row text-center g-3 mt-2 small">
                    <div class="col-4"><div class="text-muted">Submitted</div><div class="fw-semibold"><?= format_date($app['submitted_at']) ?></div></div>
                    <div class="col-4"><div class="text-muted">Last update</div><div class="fw-semibold"><?= format_date($app['updated_at']) ?></div></div>
                    <div class="col-4"><div class="text-muted"><?= $app['decided_at'] ? 'Decided' : 'Usual time' ?></div><div class="fw-semibold"><?= $app['decided_at'] ? format_date($app['decided_at']) : (int) $app['processing_days'] . ' working days' ?></div></div>
                </div>

                <?php if ($s === 'documents_required'): ?>
                    <div class="alert alert-warning mt-4 mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i>The municipality has asked for documents. Log in and open the application to see what is needed.</div>
                <?php elseif ($s === 'approved'): ?>
                    <div class="alert alert-success mt-4 mb-0 small"><i class="bi bi-download me-1"></i>The certificate is ready. Log in to download it.</div>
                <?php elseif ($s === 'rejected'): ?>
                    <div class="alert alert-danger mt-4 mb-0 small"><i class="bi bi-info-circle me-1"></i>Log in to see the reason for rejection.</div>
                <?php endif; ?>

                <?php if ($history): ?>
                    <h2 class="h6 fw-bold mt-4">History</h2>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($history as $h): [$label] = status_info($h['new_status']); ?>
                            <li class="list-group-item d-flex justify-content-between px-0"><span><?= e($label) ?></span><span class="text-muted"><?= format_date($h['changed_at'], true) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

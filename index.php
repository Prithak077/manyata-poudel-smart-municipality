<?php
require __DIR__ . '/includes/bootstrap.php';

$services = q_all('SELECT * FROM services WHERE is_active = 1 ORDER BY id');
$docs = [];
foreach (q_all('SELECT service_id, name, is_required FROM document_types WHERE is_active = 1 ORDER BY is_required DESC, id') as $d) {
    $docs[$d['service_id']][] = $d;
}
$stats = q_one("SELECT
    (SELECT COUNT(*) FROM applications) AS total,
    (SELECT COUNT(*) FROM applications WHERE status = 'approved') AS approved,
    (SELECT COUNT(*) FROM citizens) AS citizens,
    (SELECT COUNT(*) FROM services WHERE is_active = 1) AS services");

$pageTitle = 'Home';
$active = 'home';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-7 fade-in">
                <span class="badge bg-light text-primary fw-semibold mb-3 px-3 py-2"><i class="bi bi-globe2 me-1"></i>Online Municipality Service Portal</span>
                <h1 class="display-5 mb-3">Municipal services from home, without the queue.</h1>
                <p class="lead mb-4">Register a birth or death, request a recommendation letter, upload your documents and download your certificate once the ward office approves it.</p>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($me): ?>
                        <a href="<?= url(dashboard_path($me)) ?>" class="btn btn-light btn-lg fw-semibold text-primary"><i class="bi bi-speedometer2 me-2"></i>Go to my dashboard</a>
                    <?php else: ?>
                        <a href="<?= url('register.php') ?>" class="btn btn-light btn-lg fw-semibold text-primary"><i class="bi bi-person-plus me-2"></i>Create an account</a>
                        <a href="<?= url('login.php') ?>" class="btn btn-outline-light btn-lg"><i class="bi bi-box-arrow-in-right me-2"></i>Login</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-5 fade-in">
                <div class="hero-card p-4">
                    <h2 class="h5 fw-bold mb-1"><i class="bi bi-search text-primary me-2"></i>Track your application</h2>
                    <p class="small text-muted">Enter the reference number you received when you applied.</p>
                    <form action="<?= url('track.php') ?>" method="get">
                        <label for="ref" class="form-label">Reference number</label>
                        <input type="text" class="form-control form-control-lg mb-3" id="ref" name="ref" placeholder="e.g. SM-BIR-261202-7F3A" required maxlength="30">
                        <button class="btn btn-primary btn-lg w-100" type="submit">Check status</button>
                    </form>
                    <hr>
                    <a href="<?= url('verify.php') ?>" class="small"><i class="bi bi-patch-check me-1"></i>Verify a certificate issued by the municipality</a>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="container">
    <div class="stat-strip row g-0">
        <div class="col-6 col-md-3 stat"><div class="num"><?= number_format((int) $stats['services']) ?></div><div class="small text-muted">Online services</div></div>
        <div class="col-6 col-md-3 stat"><div class="num"><?= number_format((int) $stats['citizens']) ?></div><div class="small text-muted">Registered citizens</div></div>
        <div class="col-6 col-md-3 stat"><div class="num"><?= number_format((int) $stats['total']) ?></div><div class="small text-muted">Applications received</div></div>
        <div class="col-6 col-md-3 stat"><div class="num"><?= number_format((int) $stats['approved']) ?></div><div class="small text-muted">Certificates issued</div></div>
    </div>
</div>

<section class="section" id="services">
    <div class="container">
        <div class="text-center mb-5">
            <div class="eyebrow mb-2">What you can apply for</div>
            <h2 class="section-title">Online services</h2>
        </div>
        <div class="row g-4">
            <?php foreach ($services as $s): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="service-card d-flex flex-column">
                        <div class="service-icon mb-3"><i class="bi bi-<?= service_icon($s['code']) ?>"></i></div>
                        <h3 class="h5 fw-bold"><?= e($s['name']) ?></h3>
                        <p class="text-muted small"><?= e($s['description']) ?></p>
                        <div class="d-flex gap-3 small mb-3">
                            <span><i class="bi bi-cash-coin text-primary me-1"></i><?= e(money($s['fee'])) ?></span>
                            <span><i class="bi bi-clock-history text-primary me-1"></i><?= (int) $s['processing_days'] ?> working days</span>
                        </div>
                        <?php if (!empty($docs[$s['id']])): ?>
                            <div class="small fw-semibold mb-1">Documents to upload</div>
                            <ul class="small text-muted ps-3 mb-3">
                                <?php foreach ($docs[$s['id']] as $d): ?>
                                    <li><?= e($d['name']) ?><?= $d['is_required'] ? '' : ' <em>(if available)</em>' ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <a href="<?= url('citizen/apply.php?service=' . urlencode($s['code'])) ?>" class="btn btn-outline-primary mt-auto">Apply now <i class="bi bi-arrow-right ms-1"></i></a>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!$services): ?>
                <div class="col-12"><div class="empty-state"><i class="bi bi-inboxes"></i>No services are open for online applications at the moment.</div></div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="section bg-white border-top border-bottom">
    <div class="container">
        <div class="text-center mb-5">
            <div class="eyebrow mb-2">How it works</div>
            <h2 class="section-title">Four steps to your certificate</h2>
        </div>
        <div class="row g-4">
            <?php
            $steps = [
                ['person-plus', 'Register', 'Create an account with your citizenship number and mobile number.'],
                ['file-earmark-arrow-up', 'Apply and upload', 'Fill in the form for the service and upload scans of the required documents.'],
                ['shield-check', 'Verification', 'Ward staff check your documents. If something is missing you will be asked to upload it again.'],
                ['download', 'Download', 'Once approved, download the certificate as a PDF. Anyone can verify it online.'],
            ];
            foreach ($steps as $i => [$icon, $title, $text]): ?>
                <div class="col-sm-6 col-lg-3">
                    <div class="d-flex gap-3">
                        <div class="step-num"><?= $i + 1 ?></div>
                        <div>
                            <h3 class="h6 fw-bold mb-1"><i class="bi bi-<?= $icon ?> text-primary me-1"></i><?= e($title) ?></h3>
                            <p class="small text-muted mb-0"><?= e($text) ?></p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-6">
                <div class="eyebrow mb-2">Notice</div>
                <h2 class="section-title h3">Before you apply</h2>
                <ul class="text-muted">
                    <li>Births and deaths should be registered within 35 days of the event.</li>
                    <li>Upload clear scans or photos. Each file must be a PDF, JPG or PNG of up to 2 MB.</li>
                    <li>Keep your reference number. You can track the application without logging in.</li>
                    <li>Applications that repeat an earlier registration are detected and not accepted twice.</li>
                </ul>
            </div>
            <div class="col-lg-6">
                <div class="card p-4">
                    <h3 class="h5 fw-bold"><i class="bi bi-headset text-primary me-2"></i>Need help?</h3>
                    <p class="text-muted small mb-3">Visit the ward office or contact the municipality help desk.</p>
                    <div class="small"><i class="bi bi-telephone me-2 text-primary"></i><?= e(MUNICIPALITY_PHONE) ?></div>
                    <div class="small"><i class="bi bi-envelope me-2 text-primary"></i><?= e(MUNICIPALITY_EMAIL) ?></div>
                    <div class="small"><i class="bi bi-clock me-2 text-primary"></i>Sunday to Friday, 10:00 AM to 5:00 PM</div>
                </div>
            </div>
        </div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

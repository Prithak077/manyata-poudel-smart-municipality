<?php if (($layout ?? 'public') === 'app' && current_user()): ?>
    </main>
</div>
<footer class="app-footer">
    &copy; <?= date('Y') ?> <?= e(MUNICIPALITY_NAME) ?> &middot; Online Municipality Service Portal
</footer>
<?php else: ?>
</main>
<footer class="site-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-5">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <img src="<?= url('assets/img/logo.svg') ?>" alt="" width="40" height="40">
                    <div>
                        <div class="small opacity-75"><?= e(MUNICIPALITY_OFFICE) ?></div>
                        <div class="fw-semibold"><?= e(MUNICIPALITY_NAME) ?></div>
                    </div>
                </div>
                <p class="small opacity-75 mb-0">Apply for municipal services online, upload your documents and follow your application until the certificate is ready.</p>
            </div>
            <div class="col-6 col-md-3">
                <h6 class="text-uppercase small fw-bold opacity-75">Services</h6>
                <ul class="list-unstyled small">
                    <li><a href="<?= url('citizen/apply.php?service=BIRTH') ?>">Birth Certificate</a></li>
                    <li><a href="<?= url('citizen/apply.php?service=DEATH') ?>">Death Certificate</a></li>
                    <li><a href="<?= url('citizen/apply.php?service=RECOMMEND') ?>">Recommendation Letter</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-4">
                <h6 class="text-uppercase small fw-bold opacity-75">Contact</h6>
                <ul class="list-unstyled small">
                    <li><i class="bi bi-geo-alt me-2"></i><?= e(MUNICIPALITY_ADDRESS) ?></li>
                    <li><i class="bi bi-telephone me-2"></i><?= e(MUNICIPALITY_PHONE) ?></li>
                    <li><i class="bi bi-envelope me-2"></i><?= e(MUNICIPALITY_EMAIL) ?></li>
                    <li><i class="bi bi-clock me-2"></i>Sunday to Friday, 10:00 AM to 5:00 PM</li>
                </ul>
            </div>
        </div>
        <hr class="border-light opacity-25">
        <div class="d-flex flex-column flex-md-row justify-content-between small opacity-75 gap-2">
            <span>&copy; <?= date('Y') ?> <?= e(MUNICIPALITY_NAME) ?>. All rights reserved.</span>
            <span>Academic project by Manyata Poudel</span>
        </div>
    </div>
</footer>
<?php endif; ?>
<script src="<?= url('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= url('assets/js/app.js') ?>"></script>
</body>
</html>

<?php
require __DIR__ . '/includes/bootstrap.php';
http_response_code(404);
$pageTitle = 'Page not found';
require __DIR__ . '/includes/header.php';
?>
<div class="container py-5 text-center" style="max-width: 560px">
    <div class="display-1 fw-bold text-primary">404</div>
    <h1 class="h4 fw-bold">Page not found</h1>
    <p class="text-muted">The page you are looking for does not exist or has moved.</p>
    <a href="<?= url('index.php') ?>" class="btn btn-primary"><i class="bi bi-house me-1"></i>Back to home</a>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

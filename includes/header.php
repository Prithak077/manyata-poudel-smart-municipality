<?php
/**
 * Page header. Set before including:
 *   $pageTitle  page title
 *   $layout     'public' (default) or 'app' (dashboard with sidebar)
 *   $active     key of the current sidebar/nav item
 */
$pageTitle = $pageTitle ?? APP_NAME;
$layout    = $layout ?? 'public';
$active    = $active ?? '';
$me        = current_user();
$unread    = $me ? unread_count((int) $me['id']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <meta name="description" content="Online services of <?= e(MUNICIPALITY_NAME) ?>: birth and death registration, recommendation letters and application tracking.">
    <link rel="icon" href="<?= url('assets/img/logo.svg') ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body class="layout-<?= e($layout) ?>">
<a class="visually-hidden-focusable skip-link" href="#main">Skip to main content</a>

<div class="gov-strip">
    <div class="container-fluid px-3 px-lg-4 d-flex justify-content-between align-items-center">
        <span><i class="bi bi-geo-alt me-1"></i><?= e(MUNICIPALITY_ADDRESS) ?></span>
        <span class="d-none d-md-inline"><i class="bi bi-telephone me-1"></i><?= e(MUNICIPALITY_PHONE) ?>
            <span class="mx-2 opacity-50">|</span><i class="bi bi-envelope me-1"></i><?= e(MUNICIPALITY_EMAIL) ?></span>
    </div>
</div>

<header class="site-header">
    <nav class="navbar navbar-expand-lg">
        <div class="container-fluid px-3 px-lg-4">
            <?php if ($layout === 'app'): ?>
                <button class="btn btn-light d-lg-none me-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Open menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
            <?php endif; ?>
            <a class="navbar-brand d-flex align-items-center gap-2" href="<?= url('index.php') ?>">
                <img src="<?= url('assets/img/logo.svg') ?>" alt="" width="42" height="42">
                <span class="brand-text">
                    <span class="brand-office"><?= e(MUNICIPALITY_OFFICE) ?></span>
                    <span class="brand-name"><?= e(MUNICIPALITY_NAME) ?></span>
                </span>
            </a>

            <?php if ($layout === 'public'): ?>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav" aria-controls="publicNav" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="publicNav">
                    <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                        <li class="nav-item"><a class="nav-link <?= $active === 'home' ? 'active' : '' ?>" href="<?= url('index.php') ?>">Home</a></li>
                        <li class="nav-item"><a class="nav-link <?= $active === 'services' ? 'active' : '' ?>" href="<?= url('index.php#services') ?>">Services</a></li>
                        <li class="nav-item"><a class="nav-link <?= $active === 'track' ? 'active' : '' ?>" href="<?= url('track.php') ?>">Track Application</a></li>
                        <li class="nav-item"><a class="nav-link <?= $active === 'verify' ? 'active' : '' ?>" href="<?= url('verify.php') ?>">Verify Certificate</a></li>
                        <?php if ($me): ?>
                            <li class="nav-item ms-lg-2"><a class="btn btn-primary" href="<?= url(dashboard_path($me)) ?>"><i class="bi bi-speedometer2 me-1"></i>My Dashboard</a></li>
                        <?php else: ?>
                            <li class="nav-item ms-lg-2"><a class="btn btn-outline-primary" href="<?= url('login.php') ?>">Login</a></li>
                            <li class="nav-item ms-lg-1 mt-2 mt-lg-0"><a class="btn btn-primary" href="<?= url('register.php') ?>">Register</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php elseif ($me): ?>
                <div class="ms-auto d-flex align-items-center gap-2">
                    <a href="<?= url($me['role'] === 'admin' ? 'admin/notifications.php' : 'citizen/notifications.php') ?>" class="btn btn-light position-relative" aria-label="Notifications (<?= $unread ?> unread)">
                        <i class="bi bi-bell"></i>
                        <?php if ($unread > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= $unread > 99 ? '99+' : $unread ?></span>
                        <?php endif; ?>
                    </a>
                    <div class="dropdown">
                        <button class="btn btn-light dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="avatar-circle"><?= e(mb_strtoupper(mb_substr($me['name'] ?? '?', 0, 1))) ?></span>
                            <span class="d-none d-sm-inline text-truncate" style="max-width:160px"><?= e($me['name']) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><h6 class="dropdown-header"><?= e($me['role'] === 'admin' ? ($me['designation'] ?? 'Administrator') : 'Citizen') ?></h6></li>
                            <li><a class="dropdown-item" href="<?= url($me['role'] === 'admin' ? 'admin/profile.php' : 'citizen/profile.php') ?>"><i class="bi bi-person me-2"></i>My Profile</a></li>
                            <li><a class="dropdown-item" href="<?= url('index.php') ?>"><i class="bi bi-house me-2"></i>Public Website</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="post" action="<?= url('logout.php') ?>"><?= csrf_field() ?>
                                    <button class="dropdown-item text-danger" type="submit"><i class="bi bi-box-arrow-right me-2"></i>Logout</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </nav>
</header>

<?php if ($layout === 'app' && $me): ?>
<div class="app-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <main id="main" class="app-main">
        <?= render_flashes() ?>
<?php else: ?>
<main id="main" class="public-main">
    <?php $flashes = render_flashes(); if ($flashes): ?>
        <div class="container pt-3"><?= $flashes ?></div>
    <?php endif; ?>
<?php endif; ?>

<?php
/** Sidebar navigation for the citizen and admin dashboards. */
if ($me['role'] === 'admin') {
    $pendingCount = (int) q_value("SELECT COUNT(*) FROM applications WHERE status IN ('pending','under_review')");
    $menu = [
        ['dashboard', 'admin/dashboard.php', 'speedometer2', 'Dashboard'],
        ['applications', 'admin/applications.php', 'inboxes', 'Applications', $pendingCount],
        ['citizens', 'admin/citizens.php', 'people', 'Citizens'],
        ['services', 'admin/services.php', 'gear', 'Services & Documents'],
        ['reports', 'admin/reports.php', 'bar-chart-line', 'Reports'],
    ];
    if ((int) $me['is_super'] === 1) {
        $menu[] = ['admins', 'admin/admins.php', 'shield-lock', 'Administrators'];
    }
    $menu[] = ['notifications', 'admin/notifications.php', 'bell', 'Notifications', $unread];
    $menu[] = ['profile', 'admin/profile.php', 'person-gear', 'My Profile'];
} else {
    $menu = [
        ['dashboard', 'citizen/dashboard.php', 'speedometer2', 'Dashboard'],
        ['apply', 'citizen/apply.php', 'plus-circle', 'Apply for a Service'],
        ['applications', 'citizen/applications.php', 'folder2-open', 'My Applications'],
        ['notifications', 'citizen/notifications.php', 'bell', 'Notifications', $unread],
        ['profile', 'citizen/profile.php', 'person-gear', 'My Profile'],
    ];
}
?>
<aside class="offcanvas-lg offcanvas-start app-sidebar" tabindex="-1" id="sidebar" aria-labelledby="sidebarLabel">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="sidebarLabel">Menu</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body flex-column p-0">
        <div class="sidebar-role">
            <i class="bi bi-<?= $me['role'] === 'admin' ? 'shield-check' : 'person-badge' ?>"></i>
            <?= $me['role'] === 'admin' ? 'Administration' : 'Citizen Portal' ?>
        </div>
        <nav class="nav flex-column sidebar-nav">
            <?php foreach ($menu as $item): ?>
                <a class="nav-link <?= $active === $item[0] ? 'active' : '' ?>" href="<?= url($item[1]) ?>" <?= $active === $item[0] ? 'aria-current="page"' : '' ?>>
                    <i class="bi bi-<?= $item[2] ?>"></i><span><?= e($item[3]) ?></span>
                    <?php if (!empty($item[4])): ?><span class="badge rounded-pill bg-warning text-dark ms-auto"><?= (int) $item[4] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <form method="post" action="<?= url('logout.php') ?>" class="mt-auto p-3"><?= csrf_field() ?>
            <button class="btn btn-outline-light btn-sm w-100" type="submit"><i class="bi bi-box-arrow-right me-1"></i>Logout</button>
        </form>
    </div>
</aside>

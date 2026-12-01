<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_login('admin');

if (is_post()) {
    verify_csrf();
    $c = q_one('SELECT c.*, u.is_active, u.email FROM citizens c JOIN users u ON u.id = c.user_id WHERE c.id = ?', [(int) post('citizen_id')]);
    if (!$c) {
        flash('danger', 'Citizen not found.');
        redirect('admin/citizens.php');
    }
    $action = post('action');
    if ($action === 'toggle') {
        $new = (int) $c['is_active'] === 1 ? 0 : 1;
        q('UPDATE users SET is_active = ? WHERE id = ?', [$new, $c['user_id']]);
        flash('success', $c['full_name'] . "'s account has been " . ($new ? 'activated' : 'deactivated') . '.');
    } elseif ($action === 'reset_password') {
        // a readable temporary password, shown once to the officer at the counter
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz';
        $temp = '';
        for ($i = 0; $i < 6; $i++) $temp .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        $temp .= random_int(10, 99);
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($temp, PASSWORD_DEFAULT), $c['user_id']]);
        q('DELETE FROM login_attempts WHERE email = ?', [$c['email']]);
        notify((int) $c['user_id'], 'Password reset by the office', 'Your password was reset at the municipality office. Log in with the temporary password you were given and change it from My Profile.');
        flash('warning', 'Temporary password for ' . $c['full_name'] . ': ' . $temp . '  (give it to the citizen in person; they should change it after logging in).');
    }
    redirect('admin/citizens.php?' . http_build_query(array_filter(['q' => post('q'), 'page' => post('page')])));
}

$search = get('q');
$where = '1=1';
$params = [];
if ($search !== '') {
    $where = '(c.full_name LIKE ? OR c.citizenship_no LIKE ? OR c.phone LIKE ? OR u.email LIKE ?)';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
}
$p = paginate((int) q_value("SELECT COUNT(*) FROM citizens c JOIN users u ON u.id = c.user_id WHERE $where", $params), 15);
$rows = q_all("SELECT c.*, u.email, u.is_active, u.last_login_at, u.created_at AS joined,
                      (SELECT COUNT(*) FROM applications a WHERE a.citizen_id = c.id) AS app_count
               FROM citizens c JOIN users u ON u.id = c.user_id
               WHERE $where ORDER BY c.created_at DESC LIMIT {$p['limit']} OFFSET {$p['offset']}", $params);

$pageTitle = 'Citizens';
$layout = 'app';
$active = 'citizens';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div><h1>Registered citizens</h1><p class="sub"><?= $p['total'] ?> found</p></div>
    <form class="d-flex gap-2" method="get" role="search">
        <input type="search" class="form-control" name="q" value="<?= e($search) ?>" placeholder="Name, citizenship, mobile, email" aria-label="Search citizens">
        <button class="btn btn-primary" type="submit" aria-label="Search"><i class="bi bi-search"></i></button>
    </form>
</div>
<div class="card">
    <?php if ($rows): ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Name</th><th>Citizenship no.</th><th>Contact</th><th>Address</th><th>Applications</th><th>Account</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $c): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($c['full_name']) ?><div class="small text-muted fw-normal"><?= e($c['gender']) ?>, born <?= format_date($c['date_of_birth']) ?></div></td>
                        <td><?= e($c['citizenship_no']) ?></td>
                        <td class="small"><?= e($c['phone']) ?><div class="text-muted"><?= e($c['email']) ?></div></td>
                        <td class="small"><?= e($c['municipality'] . '-' . $c['ward_no'] . ', ' . $c['district']) ?></td>
                        <td><a href="<?= url('admin/applications.php?citizen=' . $c['id']) ?>"><?= (int) $c['app_count'] ?></a></td>
                        <td><?= (int) $c['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Deactivated</span>' ?>
                            <div class="small text-muted">Last login <?= format_date($c['last_login_at']) ?></div></td>
                        <td class="text-end text-nowrap">
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?><input type="hidden" name="citizen_id" value="<?= $c['id'] ?>"><input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="q" value="<?= e($search) ?>"><input type="hidden" name="page" value="<?= $p['page'] ?>">
                                <button class="btn btn-sm <?= (int) $c['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" data-confirm="<?= (int) $c['is_active'] ? 'Deactivate this account? The citizen will not be able to log in.' : 'Activate this account?' ?>">
                                    <?= (int) $c['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                            </form>
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?><input type="hidden" name="citizen_id" value="<?= $c['id'] ?>"><input type="hidden" name="action" value="reset_password">
                                <input type="hidden" name="q" value="<?= e($search) ?>"><input type="hidden" name="page" value="<?= $p['page'] ?>">
                                <button class="btn btn-sm btn-outline-secondary" data-confirm="Reset this citizen's password? Do this only after checking their citizenship certificate in person.">Reset password</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white"><?= render_pagination($p) ?></div>
    <?php else: ?>
        <div class="empty-state"><i class="bi bi-people"></i>No citizens found.</div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

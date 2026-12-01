<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_super_admin();
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = post('action');
    if ($action === 'create') {
        $name = post('full_name');
        $designation = post('designation');
        $email = mb_strtolower(post('email'));
        $phone = post('phone');
        $password = $_POST['password'] ?? '';
        if (!valid_name($name)) $errors[] = 'Enter the officer\'s full name.';
        if (mb_strlen($designation) < 3 || mb_strlen($designation) > 100) $errors[] = 'Enter the designation (e.g. Ward Secretary).';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
        if ($phone !== '' && !valid_phone($phone)) $errors[] = 'Enter a valid mobile number or leave it empty.';
        if (!valid_password($password)) $errors[] = 'The password must be at least 8 characters with letters and numbers.';
        if (!$errors && q_value('SELECT 1 FROM users WHERE email = ?', [$email])) $errors[] = 'An account with this email already exists.';
        if (!$errors) {
            db()->beginTransaction();
            q("INSERT INTO users (email, password_hash, role) VALUES (?, ?, 'admin')", [$email, password_hash($password, PASSWORD_DEFAULT)]);
            $uid = (int) db()->lastInsertId();
            q('INSERT INTO administrators (user_id, full_name, designation, phone, is_super) VALUES (?,?,?,?,?)',
                [$uid, $name, $designation, $phone !== '' ? $phone : null, empty($_POST['is_super']) ? 0 : 1]);
            notify($uid, 'Welcome', 'Your administrator account was created. Please change your password from My Profile.', 'admin/profile.php');
            db()->commit();
            flash('success', 'Administrator account created for ' . $name . '.');
            redirect('admin/admins.php');
        }
    } elseif ($action === 'toggle') {
        $target = q_one('SELECT a.*, u.is_active FROM administrators a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [(int) post('admin_id')]);
        if (!$target) {
            flash('danger', 'Administrator not found.');
        } elseif ((int) $target['user_id'] === (int) $user['id']) {
            flash('danger', 'You cannot deactivate your own account.');
        } else {
            q('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$target['user_id']]);
            flash('success', $target['full_name'] . "'s account has been " . ((int) $target['is_active'] ? 'deactivated' : 'activated') . '.');
        }
        redirect('admin/admins.php');
    }
}

$admins = q_all('SELECT a.*, u.email, u.is_active, u.last_login_at,
                        (SELECT COUNT(*) FROM applications x WHERE x.processed_by = a.id) AS handled
                 FROM administrators a JOIN users u ON u.id = a.user_id ORDER BY a.is_super DESC, a.full_name');

$pageTitle = 'Administrators';
$layout = 'app';
$active = 'admins';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Administrators</h1><p class="sub">Municipality staff who can review applications.</p></div></div>
<div class="row g-4">
    <div class="col-xl-8">
        <div class="card">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Handled</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($admins as $a): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($a['full_name']) ?><div class="small text-muted fw-normal"><?= e($a['designation']) ?></div></td>
                            <td class="small"><?= e($a['email']) ?><div class="text-muted"><?= e($a['phone'] ?? '') ?></div></td>
                            <td><?= $a['is_super'] ? '<span class="badge text-bg-primary">Super admin</span>' : '<span class="badge text-bg-light">Officer</span>' ?></td>
                            <td><?= (int) $a['handled'] ?></td>
                            <td><?= $a['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Deactivated</span>' ?>
                                <div class="small text-muted">Last login <?= format_date($a['last_login_at']) ?></div></td>
                            <td class="text-end">
                                <?php if ((int) $a['user_id'] !== (int) $user['id']): ?>
                                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="admin_id" value="<?= $a['id'] ?>">
                                        <button class="btn btn-sm <?= $a['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" data-confirm="Change this account's access?"><?= $a['is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
                                <?php else: ?><span class="small text-muted">You</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header"><i class="bi bi-person-plus me-2 text-primary"></i>Add an administrator</div>
            <div class="card-body">
                <?= render_errors($errors) ?>
                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create">
                    <div class="mb-2"><label class="form-label required" for="full_name">Full name</label>
                        <input class="form-control" id="full_name" name="full_name" value="<?= old('full_name') ?>" required maxlength="120"></div>
                    <div class="mb-2"><label class="form-label required" for="designation">Designation</label>
                        <input class="form-control" id="designation" name="designation" value="<?= old('designation') ?>" required maxlength="100" placeholder="e.g. Ward Secretary, Ward 4"></div>
                    <div class="mb-2"><label class="form-label required" for="email">Email</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= old('email') ?>" required maxlength="150"></div>
                    <div class="mb-2"><label class="form-label" for="phone">Mobile</label>
                        <input type="tel" class="form-control" id="phone" name="phone" value="<?= old('phone') ?>" pattern="9[678][0-9]{8}" maxlength="10"></div>
                    <div class="mb-2"><label class="form-label required" for="password">Initial password</label>
                        <input type="text" class="form-control" id="password" name="password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" autocomplete="off">
                        <div class="form-text">Give it to the officer; they should change it after logging in.</div></div>
                    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="is_super" name="is_super" value="1">
                        <label class="form-check-label small" for="is_super">Super admin (can manage administrators)</label></div>
                    <button class="btn btn-primary w-100" type="submit">Create account</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

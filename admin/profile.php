<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/password_form.php';

$user = require_login('admin');
$a = q_one('SELECT a.*, u.email, u.last_login_at FROM administrators a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$user['admin_id']]);
$errors = [];
$pwErrors = [];

if (is_post()) {
    verify_csrf();
    if (post('action') === 'password') {
        $pwErrors = handle_password_change($user);
        if (!$pwErrors) {
            flash('success', 'Your password has been changed.');
            redirect('admin/profile.php');
        }
    } elseif (post('action') === 'profile') {
        $name = post('full_name');
        $designation = post('designation');
        $email = mb_strtolower(post('email'));
        $phone = post('phone');
        if (!valid_name($name)) $errors[] = 'Enter your full name.';
        if (mb_strlen($designation) < 3 || mb_strlen($designation) > 100) $errors[] = 'Enter your designation.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
        if ($phone !== '' && !valid_phone($phone)) $errors[] = 'Enter a valid mobile number or leave it empty.';
        if (!$errors && q_value('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $user['id']])) $errors[] = 'Another account already uses this email.';
        if (!$errors) {
            db()->beginTransaction();
            q('UPDATE users SET email = ? WHERE id = ?', [$email, $user['id']]);
            q('UPDATE administrators SET full_name = ?, designation = ?, phone = ? WHERE id = ?', [$name, $designation, $phone !== '' ? $phone : null, $a['id']]);
            db()->commit();
            flash('success', 'Your profile has been updated.');
            redirect('admin/profile.php');
        }
    }
}

$pageTitle = 'My Profile';
$layout = 'app';
$active = 'profile';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>My profile</h1><p class="sub">Last login <?= format_date($a['last_login_at'], true) ?></p></div></div>
<div class="row g-4">
    <div class="col-xl-7">
        <div class="card">
            <div class="card-header"><i class="bi bi-person me-2 text-primary"></i>Details</div>
            <div class="card-body">
                <?= render_errors($errors) ?>
                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label required" for="full_name">Full name</label>
                            <input class="form-control" id="full_name" name="full_name" value="<?= old('full_name', $a['full_name']) ?>" required maxlength="120"></div>
                        <div class="col-md-6"><label class="form-label required" for="designation">Designation</label>
                            <input class="form-control" id="designation" name="designation" value="<?= old('designation', $a['designation']) ?>" required maxlength="100"></div>
                        <div class="col-md-6"><label class="form-label required" for="email">Email</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= old('email', $a['email']) ?>" required maxlength="150"></div>
                        <div class="col-md-6"><label class="form-label" for="phone">Mobile</label>
                            <input type="tel" class="form-control" id="phone" name="phone" value="<?= old('phone', (string) $a['phone']) ?>" pattern="9[678][0-9]{8}" maxlength="10"></div>
                    </div>
                    <p class="small text-muted mt-3 mb-0">Your name and designation are printed on the certificates you approve.</p>
                    <button class="btn btn-primary mt-3" type="submit"><i class="bi bi-check2 me-1"></i>Save changes</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-xl-5">
        <div class="card">
            <div class="card-header"><i class="bi bi-key me-2 text-primary"></i>Change password</div>
            <div class="card-body"><?= render_errors($pwErrors) ?><?php render_password_form(); ?></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

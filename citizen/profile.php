<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/password_form.php';

$user = require_login('citizen');
$c = q_one('SELECT c.*, u.email, u.created_at AS joined, u.last_login_at FROM citizens c JOIN users u ON u.id = c.user_id WHERE c.id = ?', [$user['citizen_id']]);
$errors = [];
$pwErrors = [];

if (is_post()) {
    verify_csrf();
    if (post('action') === 'password') {
        $pwErrors = handle_password_change($user);
        if (!$pwErrors) {
            flash('success', 'Your password has been changed.');
            redirect('citizen/profile.php');
        }
    } elseif (post('action') === 'profile') {
        $email = mb_strtolower(post('email'));
        $phone = post('phone');
        $district = post('district');
        $municipality = post('municipality');
        $ward = post('ward_no');
        $tole = post('tole');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) $errors[] = 'Enter a valid email address.';
        if (!valid_phone($phone)) $errors[] = 'Enter a 10-digit Nepali mobile number.';
        if (!in_array($district, nepal_districts(), true)) $errors[] = 'Select your district.';
        if ($municipality === '' || mb_strlen($municipality) > 100) $errors[] = 'Enter your municipality.';
        if (!ctype_digit($ward) || (int) $ward < 1 || (int) $ward > 35) $errors[] = 'Enter a ward number between 1 and 35.';
        if (mb_strlen($tole) > 100) $errors[] = 'Tole is too long.';
        if (!$errors && q_value('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $user['id']])) $errors[] = 'Another account already uses this email.';
        if (!$errors && q_value('SELECT 1 FROM citizens WHERE phone = ? AND id <> ?', [$phone, $c['id']])) $errors[] = 'Another account already uses this mobile number.';
        if (!$errors) {
            db()->beginTransaction();
            q('UPDATE users SET email = ? WHERE id = ?', [$email, $user['id']]);
            q('UPDATE citizens SET phone = ?, district = ?, municipality = ?, ward_no = ?, tole = ? WHERE id = ?',
                [$phone, $district, $municipality, (int) $ward, $tole !== '' ? $tole : null, $c['id']]);
            db()->commit();
            flash('success', 'Your profile has been updated.');
            redirect('citizen/profile.php');
        }
    }
}

$pageTitle = 'My Profile';
$layout = 'app';
$active = 'profile';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>My profile</h1><p class="sub">Member since <?= format_date($c['joined']) ?> &middot; Last login <?= format_date($c['last_login_at'], true) ?></p></div></div>
<div class="row g-4">
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-person-vcard me-2 text-primary"></i>Identity</div>
            <div class="card-body">
                <div class="row">
                    <div class="col-sm-6"><dl class="detail-list"><dt>Full name</dt><dd><?= e($c['full_name']) ?></dd><dt>Citizenship no.</dt><dd><?= e($c['citizenship_no']) ?></dd></dl></div>
                    <div class="col-sm-6"><dl class="detail-list"><dt>Date of birth</dt><dd><?= format_date($c['date_of_birth']) ?></dd><dt>Gender</dt><dd><?= e($c['gender']) ?></dd></dl></div>
                </div>
                <p class="small text-muted mb-0"><i class="bi bi-lock me-1"></i>Identity details are locked because certificates are issued from them. To correct them, visit the ward office with your citizenship certificate.</p>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><i class="bi bi-pencil me-2 text-primary"></i>Contact and address</div>
            <div class="card-body">
                <?= render_errors($errors) ?>
                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label required" for="email">Email</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= old('email', $c['email']) ?>" required maxlength="150">
                            <div class="invalid-feedback">Enter a valid email.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="phone">Mobile number</label>
                            <input type="tel" class="form-control" id="phone" name="phone" value="<?= old('phone', $c['phone']) ?>" required pattern="9[678][0-9]{8}" maxlength="10">
                            <div class="invalid-feedback">10 digits starting with 96, 97 or 98.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="district">District</label>
                            <select class="form-select" id="district" name="district" required>
                                <?php foreach (nepal_districts() as $d): ?><option <?= selected($_POST['district'] ?? $c['district'], $d) ?>><?= e($d) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="municipality">Municipality</label>
                            <input class="form-control" id="municipality" name="municipality" value="<?= old('municipality', $c['municipality']) ?>" required maxlength="100">
                            <div class="invalid-feedback">Enter your municipality.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label required" for="ward_no">Ward no.</label>
                            <input type="number" class="form-control" id="ward_no" name="ward_no" value="<?= old('ward_no', (string) $c['ward_no']) ?>" required min="1" max="35">
                            <div class="invalid-feedback">1 to 35.</div>
                        </div>
                        <div class="col-md-9">
                            <label class="form-label" for="tole">Tole / street</label>
                            <input class="form-control" id="tole" name="tole" value="<?= old('tole', (string) $c['tole']) ?>" maxlength="100">
                        </div>
                    </div>
                    <button class="btn btn-primary mt-4" type="submit"><i class="bi bi-check2 me-1"></i>Save changes</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header"><i class="bi bi-key me-2 text-primary"></i>Change password</div>
            <div class="card-body"><?= render_errors($pwErrors) ?><?php render_password_form(); ?></div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

<?php
require __DIR__ . '/includes/bootstrap.php';

if ($me = current_user()) {
    redirect(dashboard_path($me));
}

$error = '';
$email = '';
if (is_post()) {
    verify_csrf();
    $email = mb_strtolower(post('email'));
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } elseif (login_locked($email)) {
        $error = 'Too many failed attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes and try again.';
    } else {
        $user = q_one('SELECT id, password_hash, role, is_active FROM users WHERE email = ?', [$email]);
        // same message for wrong email and wrong password, so emails cannot be guessed
        if (!$user || !password_verify($password, $user['password_hash'])) {
            record_failed_login($email);
            $error = 'Incorrect email or password.';
        } elseif ((int) $user['is_active'] !== 1) {
            $error = 'This account has been deactivated. Please contact the municipality office.';
        } else {
            clear_failed_logins($email);
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            login_user((int) $user['id']);
            $next = $_SESSION['after_login'] ?? '';
            unset($_SESSION['after_login']);
            $area = $user['role'] === 'admin' ? '/admin/' : '/citizen/';
            // only return to a page inside this site and inside the user's own area
            if (is_string($next) && str_starts_with($next, base_path() . $area) && !str_contains($next, '//')) {
                header('Location: ' . $next);
                exit;
            }
            redirect($user['role'] === 'admin' ? 'admin/dashboard.php' : 'citizen/dashboard.php');
        }
    }
}

$pageTitle = 'Login';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
    <div class="container" style="max-width: 460px">
        <div class="card auth-card">
            <div class="card-header text-center">
                <img src="<?= url('assets/img/logo.svg') ?>" alt="" width="54" height="54" class="mb-2">
                <h1 class="h4 mb-0">Login</h1>
                <p class="mb-0 small opacity-75">Citizens and municipality staff</p>
            </div>
            <div class="card-body p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger d-flex gap-2" role="alert"><i class="bi bi-exclamation-octagon mt-1"></i><div><?= e($error) ?></div></div>
                <?php endif; ?>
                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required autocomplete="username" autofocus>
                            <div class="invalid-feedback">Enter your email.</div>
                        </div>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text"><i class="bi bi-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
                            <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                            <div class="invalid-feedback">Enter your password.</div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 btn-lg" data-loading="Logging in...">Login</button>
                </form>
                <hr>
                <p class="small text-center mb-1">New here? <a href="<?= url('register.php') ?>">Create a citizen account</a></p>
                <p class="small text-center text-muted mb-0">Forgot your password? Visit the ward office or call <?= e(MUNICIPALITY_PHONE) ?>. Staff can reset it after checking your citizenship certificate.</p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

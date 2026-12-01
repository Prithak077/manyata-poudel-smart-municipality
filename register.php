<?php
require __DIR__ . '/includes/bootstrap.php';

if ($me = current_user()) {
    redirect(dashboard_path($me));
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $f = [
        'full_name'      => post('full_name'),
        'email'          => mb_strtolower(post('email')),
        'phone'          => post('phone'),
        'citizenship_no' => post('citizenship_no'),
        'gender'         => post('gender'),
        'date_of_birth'  => post('date_of_birth'),
        'district'       => post('district'),
        'municipality'   => post('municipality'),
        'ward_no'        => post('ward_no'),
        'tole'           => post('tole'),
    ];
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if (!valid_name($f['full_name'])) $errors[] = 'Enter your full name using letters only.';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || strlen($f['email']) > 150) $errors[] = 'Enter a valid email address.';
    if (!valid_phone($f['phone'])) $errors[] = 'Enter a 10-digit Nepali mobile number starting with 96, 97 or 98.';
    if (!preg_match('#^[0-9][0-9/\-]{3,29}$#', $f['citizenship_no'])) $errors[] = 'Enter your citizenship number (digits, / and - only).';
    if (!in_array($f['gender'], ['Male', 'Female', 'Other'], true)) $errors[] = 'Select your gender.';
    if (!valid_date($f['date_of_birth'])) {
        $errors[] = 'Enter a valid date of birth.';
    } elseif ($f['date_of_birth'] > date('Y-m-d', strtotime('-16 years'))) {
        $errors[] = 'You must be at least 16 years old (the minimum age for a citizenship certificate).';
    } elseif ($f['date_of_birth'] < '1900-01-01') {
        $errors[] = 'Enter a valid date of birth.';
    }
    if (!in_array($f['district'], nepal_districts(), true)) $errors[] = 'Select your district.';
    if ($f['municipality'] === '' || mb_strlen($f['municipality']) > 100) $errors[] = 'Enter your municipality or rural municipality.';
    if (!ctype_digit($f['ward_no']) || (int) $f['ward_no'] < 1 || (int) $f['ward_no'] > 35) $errors[] = 'Enter a ward number between 1 and 35.';
    if (mb_strlen($f['tole']) > 100) $errors[] = 'Tole / street is too long.';
    if (!valid_password($password)) $errors[] = 'Password must be at least 8 characters and contain letters and numbers.';
    if ($password !== $confirm) $errors[] = 'The two passwords do not match.';
    if (empty($_POST['agree'])) $errors[] = 'Please confirm that the information is correct.';

    if (!$errors) {
        if (q_value('SELECT 1 FROM users WHERE email = ?', [$f['email']])) $errors[] = 'An account with this email already exists. Please log in.';
        if (q_value('SELECT 1 FROM citizens WHERE phone = ?', [$f['phone']])) $errors[] = 'This mobile number is already registered.';
        if (q_value('SELECT 1 FROM citizens WHERE citizenship_no = ?', [$f['citizenship_no']])) $errors[] = 'This citizenship number is already registered.';
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            q("INSERT INTO users (email, password_hash, role) VALUES (?, ?, 'citizen')", [$f['email'], password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();
            q('INSERT INTO citizens (user_id, full_name, gender, date_of_birth, phone, citizenship_no, district, municipality, ward_no, tole)
               VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$userId, $f['full_name'], $f['gender'], $f['date_of_birth'], $f['phone'], $f['citizenship_no'],
                 $f['district'], $f['municipality'], (int) $f['ward_no'], $f['tole'] !== '' ? $f['tole'] : null]);
            notify($userId, 'Welcome to ' . APP_NAME, 'Your account is ready. You can now apply for municipal services online.', 'citizen/apply.php');
            $pdo->commit();
        } catch (PDOException $ex) {
            $pdo->rollBack();
            if ($ex->getCode() === '23000') {
                $errors[] = 'This email, mobile number or citizenship number is already registered.';
            } else {
                throw $ex;
            }
        }
        if (!$errors) {
            login_user($userId);
            flash('success', 'Welcome, ' . $f['full_name'] . '! Your account has been created.');
            redirect('citizen/dashboard.php');
        }
    }
}

$pageTitle = 'Register';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-wrap">
    <div class="container" style="max-width: 860px">
        <div class="card auth-card">
            <div class="card-header">
                <h1 class="h4 mb-1"><i class="bi bi-person-plus me-2"></i>Create a citizen account</h1>
                <p class="mb-0 small opacity-75">Use the details from your citizenship certificate.</p>
            </div>
            <div class="card-body p-4">
                <?= render_errors($errors) ?>
                <form method="post" class="needs-validation" novalidate>
                    <?= csrf_field() ?>
                    <h2 class="h6 text-primary fw-bold mb-3">Personal details</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="full_name" class="form-label required">Full name</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" value="<?= old('full_name') ?>" required maxlength="120" autocomplete="name">
                            <div class="invalid-feedback">Enter your full name.</div>
                        </div>
                        <div class="col-md-3">
                            <label for="gender" class="form-label required">Gender</label>
                            <select class="form-select" id="gender" name="gender" required>
                                <option value="">Select</option>
                                <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                    <option <?= selected($_POST['gender'] ?? '', $g) ?>><?= $g ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Select your gender.</div>
                        </div>
                        <div class="col-md-3">
                            <label for="date_of_birth" class="form-label required">Date of birth (AD)</label>
                            <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" value="<?= old('date_of_birth') ?>" required max="<?= date('Y-m-d', strtotime('-16 years')) ?>">
                            <div class="invalid-feedback">You must be at least 16.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="citizenship_no" class="form-label required">Citizenship certificate no.</label>
                            <input type="text" class="form-control" id="citizenship_no" name="citizenship_no" value="<?= old('citizenship_no') ?>" required maxlength="30" pattern="[0-9][0-9/\-]{3,29}" placeholder="e.g. 27-01-75-01234">
                            <div class="invalid-feedback">Digits, / and - only.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="phone" class="form-label required">Mobile number</label>
                            <input type="tel" class="form-control" id="phone" name="phone" value="<?= old('phone') ?>" required pattern="9[678][0-9]{8}" maxlength="10" placeholder="98XXXXXXXX" autocomplete="tel">
                            <div class="invalid-feedback">10 digits starting with 96, 97 or 98.</div>
                        </div>
                    </div>

                    <h2 class="h6 text-primary fw-bold mt-4 mb-3">Permanent address</h2>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="district" class="form-label required">District</label>
                            <select class="form-select" id="district" name="district" required>
                                <option value="">Select district</option>
                                <?php foreach (nepal_districts() as $d): ?>
                                    <option <?= selected($_POST['district'] ?? '', $d) ?>><?= e($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback">Select your district.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="municipality" class="form-label required">Municipality / Rural municipality</label>
                            <input type="text" class="form-control" id="municipality" name="municipality" value="<?= old('municipality') ?>" required maxlength="100">
                            <div class="invalid-feedback">Enter your municipality.</div>
                        </div>
                        <div class="col-md-2">
                            <label for="ward_no" class="form-label required">Ward no.</label>
                            <input type="number" class="form-control" id="ward_no" name="ward_no" value="<?= old('ward_no') ?>" required min="1" max="35">
                            <div class="invalid-feedback">1 to 35.</div>
                        </div>
                        <div class="col-md-2">
                            <label for="tole" class="form-label">Tole</label>
                            <input type="text" class="form-control" id="tole" name="tole" value="<?= old('tole') ?>" maxlength="100">
                        </div>
                    </div>

                    <h2 class="h6 text-primary fw-bold mt-4 mb-3">Login details</h2>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="email" class="form-label required">Email</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= old('email') ?>" required maxlength="150" autocomplete="email">
                            <div class="invalid-feedback">Enter a valid email.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="password" class="form-label required">Password</label>
                            <div class="input-group has-validation">
                                <input type="password" class="form-control" id="password" name="password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" autocomplete="new-password">
                                <button class="btn btn-outline-secondary" type="button" data-toggle-password="password" aria-label="Show password"><i class="bi bi-eye"></i></button>
                                <div class="invalid-feedback">At least 8 characters with letters and numbers.</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label for="password_confirm" class="form-label required">Confirm password</label>
                            <input type="password" class="form-control" id="password_confirm" name="password_confirm" required autocomplete="new-password">
                            <div class="invalid-feedback">Passwords do not match.</div>
                        </div>
                    </div>

                    <div class="form-check mt-4">
                        <input class="form-check-input" type="checkbox" id="agree" name="agree" value="1" required <?= !empty($_POST['agree']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="agree">I confirm that the information above is true and matches my citizenship certificate.</label>
                        <div class="invalid-feedback">Please confirm.</div>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-4">
                        <span class="small">Already registered? <a href="<?= url('login.php') ?>">Login here</a></span>
                        <button type="submit" class="btn btn-primary px-4" data-loading="Creating account..."><i class="bi bi-check2-circle me-1"></i>Create account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>

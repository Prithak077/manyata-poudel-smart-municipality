<?php
/**
 * Change-password handling and form, shared by both profile pages.
 */

/** Handles the change-password POST. Returns a list of errors (empty on success). */
function handle_password_change(array $user): array
{
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';
    $hash = q_value('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);
    $errors = [];
    if (!password_verify($current, $hash)) $errors[] = 'Your current password is not correct.';
    if (!valid_password($new)) $errors[] = 'The new password must be at least 8 characters and contain letters and numbers.';
    if ($new !== $confirm) $errors[] = 'The two new passwords do not match.';
    if (!$errors && password_verify($new, $hash)) $errors[] = 'The new password must be different from the current one.';
    if (!$errors) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        session_regenerate_id(true);
        notify((int) $user['id'], 'Password changed', 'Your password was changed. If this was not you, contact the municipality office immediately.');
    }
    return $errors;
}

function render_password_form(): void
{ ?>
    <form method="post" class="needs-validation" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="mb-3">
            <label class="form-label required" for="current_password">Current password</label>
            <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password">
            <div class="invalid-feedback">Enter your current password.</div>
        </div>
        <div class="mb-3">
            <label class="form-label required" for="password">New password</label>
            <input type="password" class="form-control" id="password" name="password" required minlength="8" pattern="(?=.*[A-Za-z])(?=.*\d).{8,}" autocomplete="new-password">
            <div class="invalid-feedback">At least 8 characters with letters and numbers.</div>
        </div>
        <div class="mb-3">
            <label class="form-label required" for="password_confirm">Confirm new password</label>
            <input type="password" class="form-control" id="password_confirm" name="password_confirm" required autocomplete="new-password">
            <div class="invalid-feedback">Passwords do not match.</div>
        </div>
        <button class="btn btn-primary" type="submit"><i class="bi bi-key me-1"></i>Change password</button>
    </form>
<?php }

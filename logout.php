<?php
require __DIR__ . '/includes/bootstrap.php';

// Logout only by POST with a CSRF token, so a link on another site cannot log users out
if (is_post()) {
    verify_csrf();
    logout_user();
    flash('success', 'You have been logged out.');
}
redirect('login.php');

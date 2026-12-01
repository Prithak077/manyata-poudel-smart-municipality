<?php
/**
 * Downloads the certificate PDF of an approved application.
 * Citizens can download their own; administrators can download any.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/certificate.php';

$user = require_login();
$app = load_application((int) get('id'));

if (!$app || !can_access_application($user, $app)) {
    http_response_code(404);
    flash('danger', 'Application not found.');
    redirect(dashboard_path($user));
}
if ($app['status'] !== 'approved' || !$app['certificate_no']) {
    flash('warning', 'The certificate is available only after the application is approved.');
    redirect(($user['role'] === 'admin' ? 'admin/view_application.php?id=' : 'citizen/view_application.php?id=') . $app['id']);
}

$pdf = build_certificate_pdf($app, load_details($app));
$filename = $app['certificate_no'] . '.pdf';
header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdf));
header('Content-Disposition: ' . (get('view') === '1' ? 'inline' : 'attachment') . '; filename="' . $filename . '"');
header('Cache-Control: private, no-store');
echo $pdf;

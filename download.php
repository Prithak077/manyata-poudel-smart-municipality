<?php
/**
 * Serves an uploaded document after checking that the logged-in user may
 * see it (the citizen who owns the application, or an administrator).
 */
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$id = (int) get('id');
$doc = q_one('SELECT d.*, a.citizen_id FROM documents d JOIN applications a ON a.id = d.application_id WHERE d.id = ?', [$id]);

if (!$doc || !can_access_application($user, $doc)) {
    http_response_code(404);
    exit('Document not found.');
}

$path = realpath(UPLOAD_DIR . '/' . $doc['stored_name']);
$dir  = realpath(UPLOAD_DIR);
if ($path === false || $dir === false || !str_starts_with($path, $dir . DIRECTORY_SEPARATOR) || !is_file($path)) {
    http_response_code(404);
    exit('The file is missing on the server.');
}

$inline = get('download') !== '1';
$name = preg_replace('/[^\w .()-]/', '_', $doc['original_name']);
header('Content-Type: ' . $doc['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
if ($doc['mime_type'] !== 'application/pdf') {
    // images: no scripts can ever run (browsers' built-in PDF viewer needs this off)
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
}
header('Cache-Control: private, no-store');
readfile($path);

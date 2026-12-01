<?php
/**
 * Secure document uploads.
 *
 * - only PDF, JPG and PNG, up to UPLOAD_MAX_BYTES
 * - the real file type is checked from the file contents, not the name
 * - files are saved under a random name in /uploads, which the web server
 *   does not serve directly; they are only reachable through download.php,
 *   which checks who is asking
 */

/** One file from a multi-file input such as documents[5], or null if none was chosen. */
function uploaded_file(string $field, $key): ?array
{
    if (!isset($_FILES[$field]['error'][$key])) {
        return null;
    }
    if ($_FILES[$field]['error'][$key] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    return [
        'name'     => $_FILES[$field]['name'][$key],
        'tmp_name' => $_FILES[$field]['tmp_name'][$key],
        'error'    => $_FILES[$field]['error'][$key],
        'size'     => $_FILES[$field]['size'][$key],
    ];
}

/** Returns an error message, or null when the file is acceptable. */
function validate_upload(array $file, string $label): ?string
{
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return "$label: the file is larger than " . (UPLOAD_MAX_BYTES / 1024 / 1024) . ' MB.';
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return "$label: the upload failed (error {$file['error']}). Please try again.";
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return "$label: invalid upload.";
    }
    if ($file['size'] <= 0) {
        return "$label: the file is empty.";
    }
    if ($file['size'] > UPLOAD_MAX_BYTES) {
        return "$label: the file is larger than " . (UPLOAD_MAX_BYTES / 1024 / 1024) . ' MB.';
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset(UPLOAD_ALLOWED[$ext])) {
        return "$label: only PDF, JPG and PNG files are accepted.";
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if ($mime !== UPLOAD_ALLOWED[$ext]) {
        return "$label: the file content does not match its type (.{$ext}).";
    }
    if ($mime === 'application/pdf') {
        $head = file_get_contents($file['tmp_name'], false, null, 0, 5);
        if ($head !== '%PDF-') {
            return "$label: this is not a valid PDF file.";
        }
    } elseif (@getimagesize($file['tmp_name']) === false) {
        return "$label: this is not a valid image.";
    }
    return null;
}

/**
 * Moves a validated file into /uploads and records it in `documents`.
 * Returns [document id, stored path] so a caller can clean up on failure.
 */
function store_upload(array $file, int $appId, ?int $docTypeId): array
{
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
    $ext    = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $ext    = $ext === 'jpeg' ? 'jpg' : $ext;
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    $path   = UPLOAD_DIR . '/' . $stored;
    if (!move_uploaded_file($file['tmp_name'], $path)) {
        throw new RuntimeException('Could not save the uploaded file.');
    }
    $original = mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '_', basename($file['name'])), 0, 200);
    q('INSERT INTO documents (application_id, document_type_id, original_name, stored_name, mime_type, file_size, sha256)
       VALUES (?,?,?,?,?,?,?)',
        [$appId, $docTypeId, $original, $stored, UPLOAD_ALLOWED[$ext], (int) $file['size'], hash_file('sha256', $path)]);
    return [(int) db()->lastInsertId(), $path];
}

function human_size(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
}

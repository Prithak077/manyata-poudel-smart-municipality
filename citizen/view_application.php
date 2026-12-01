<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/view_parts.php';

$user = require_login('citizen');
$id = (int) (get('id') ?: post('id'));
$app = load_application($id);
if (!$app || !can_access_application($user, $app)) {
    http_response_code(404);
    flash('danger', 'Application not found.');
    redirect('citizen/applications.php');
}

$docs = documents_for($id);
$docTypes = document_types_for((int) $app['service_id']);
$rejectedDocs = array_values(array_filter($docs, fn($d) => $d['status'] === 'rejected'));
$uploadedTypes = array_column(array_filter($docs, fn($d) => $d['status'] !== 'rejected'), 'document_type_id');
$missingTypes = array_values(array_filter($docTypes, fn($t) => $t['is_required'] && !in_array($t['id'], $uploadedTypes) && !in_array($t['id'], array_column($rejectedDocs, 'document_type_id'))));
$optionalTypes = array_values(array_filter($docTypes, fn($t) => !$t['is_required'] && !in_array($t['id'], $uploadedTypes) && !in_array($t['id'], array_column($rejectedDocs, 'document_type_id'))));
$errors = [];

if (is_post() && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash('danger', 'The files were too large to upload. Each file must be 2 MB or less.');
    redirect('citizen/view_application.php?id=' . $id);
}

// ---- Re-submit documents (only when the office asked for them) ----------
if (is_post() && post('action') === 'resubmit') {
    verify_csrf();
    if ($app['status'] !== 'documents_required') {
        flash('warning', 'Documents can only be re-submitted when the office asks for them.');
        redirect('citizen/view_application.php?id=' . $id);
    }
    $replace = [];
    foreach ($rejectedDocs as $d) {
        $file = uploaded_file('replace', $d['id']);
        $label = $d['type_name'] ?: $d['original_name'];
        if (!$file) {
            $errors[] = 'Upload a new file for: ' . $label . '.';
        } elseif ($err = validate_upload($file, $label)) {
            $errors[] = $err;
        } else {
            $replace[$d['id']] = [$file, $d];
        }
    }
    $added = [];
    foreach (array_merge($missingTypes, $optionalTypes) as $t) {
        $file = uploaded_file('add', $t['id']);
        if (!$file) {
            if ($t['is_required']) $errors[] = 'Upload: ' . $t['name'] . '.';
            continue;
        }
        if ($err = validate_upload($file, $t['name'])) {
            $errors[] = $err;
        } else {
            $added[$t['id']] = $file;
        }
    }
    $note = post('note');
    if (mb_strlen($note) > 500) $errors[] = 'The note is too long (500 characters at most).';
    if (!$errors && !$replace && !$added) $errors[] = 'Choose at least one file to upload.';

    if (!$errors) {
        $pdo = db();
        $saved = [];
        $oldFiles = [];
        try {
            $pdo->beginTransaction();
            foreach ($replace as $docId => [$file, $old]) {
                [, $path] = store_upload($file, $id, $old['document_type_id'] ? (int) $old['document_type_id'] : null);
                $saved[] = $path;
                q('DELETE FROM documents WHERE id = ? AND application_id = ?', [$docId, $id]);
                $oldFiles[] = UPLOAD_DIR . '/' . $old['stored_name'];
            }
            foreach ($added as $typeId => $file) {
                [, $path] = store_upload($file, $id, (int) $typeId);
                $saved[] = $path;
            }
            $count = count($replace) + count($added);
            change_status_by_citizen($app, $user, $count . ' document(s) uploaded by the citizen.' . ($note !== '' ? ' Note: ' . $note : ''));
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            foreach ($saved as $p) @unlink($p);
            throw $ex;
        }
        foreach ($oldFiles as $p) @unlink($p);
        flash('success', 'Your documents were uploaded and the application was sent back to the office for verification.');
        redirect('citizen/view_application.php?id=' . $id);
    }
}

/** Citizen re-submission: back to pending, history, notify admins. */
function change_status_by_citizen(array $app, array $user, string $remarks): void
{
    q("UPDATE applications SET status = 'pending' WHERE id = ?", [$app['id']]);
    add_history((int) $app['id'], $app['status'], 'pending', $remarks, (int) $user['id']);
    notify_admins('Documents re-submitted: ' . $app['reference_no'], $app['citizen_name'] . ' uploaded the requested documents.',
        'admin/view_application.php?id=' . $app['id']);
}

$details = details_for_display($app, load_details($app));
$history = history_for($id);

$pageTitle = 'Application ' . $app['reference_no'];
$layout = 'app';
$active = 'applications';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <a href="<?= url('citizen/applications.php') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> My applications</a>
        <h1 class="mt-1"><?= e($app['service_name']) ?></h1>
        <p class="sub">Reference <span class="ref-no"><?= e($app['reference_no']) ?></span> &middot; Submitted <?= format_date($app['submitted_at'], true) ?></p>
    </div>
    <div class="d-flex align-items-center gap-2"><?= status_badge($app['status']) ?></div>
</div>

<?php if ($app['status'] === 'approved'): ?>
    <div class="alert alert-success d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div><i class="bi bi-patch-check-fill me-2"></i><strong>Approved.</strong> Certificate no. <span class="ref-no"><?= e($app['certificate_no']) ?></span> issued on <?= format_date($app['decided_at']) ?>.</div>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-success btn-sm" href="<?= url('certificate.php?id=' . $id . '&view=1') ?>" target="_blank" rel="noopener"><i class="bi bi-eye me-1"></i>View</a>
            <a class="btn btn-success btn-sm" href="<?= url('certificate.php?id=' . $id) ?>"><i class="bi bi-download me-1"></i>Download certificate (PDF)</a>
        </div>
    </div>
<?php elseif ($app['status'] === 'rejected'): ?>
    <div class="alert alert-danger"><i class="bi bi-x-octagon me-2"></i><strong>Rejected.</strong> Reason: <?= nl2br(e($app['rejection_reason'])) ?>
        <div class="small mt-1">You can submit a new application with the correct details and documents.</div></div>
<?php elseif ($app['status'] === 'documents_required'): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i><strong>The office needs documents from you.</strong>
        <?php if ($app['admin_remarks']): ?><div class="mt-1">Message from the office: <?= nl2br(e($app['admin_remarks'])) ?></div><?php endif; ?>
        <div class="small mt-1">Upload the files in the form below.</div></div>
<?php endif; ?>

<?= render_errors($errors) ?>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-card-list me-2 text-primary"></i>Application details</div>
            <div class="card-body">
                <?= render_detail_rows($details) ?>
                <?php if ($app['citizen_remarks']): ?>
                    <hr><div class="small text-muted">Your note to the office</div><div><?= nl2br(e($app['citizen_remarks'])) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-paperclip me-2 text-primary"></i>Documents (<?= count($docs) ?>)</div>
            <div class="card-body">
                <?php foreach ($docs as $d): ?>
                    <div class="doc-row d-flex flex-wrap align-items-center gap-3">
                        <div class="doc-icon"><i class="bi bi-<?= doc_icon($d['mime_type']) ?>"></i></div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold"><?= e($d['type_name'] ?: 'Document') ?></div>
                            <div class="small text-muted text-truncate"><?= e($d['original_name']) ?> &middot; <?= human_size((int) $d['file_size']) ?></div>
                            <?php if ($d['status'] === 'rejected' && $d['remarks']): ?><div class="small text-danger mt-1"><i class="bi bi-info-circle me-1"></i><?= e($d['remarks']) ?></div><?php endif; ?>
                        </div>
                        <?= doc_badge($d['status']) ?>
                        <a class="btn btn-sm btn-outline-primary" href="<?= url('download.php?id=' . $d['id']) ?>" target="_blank" rel="noopener"><i class="bi bi-eye"></i> View</a>
                    </div>
                <?php endforeach; ?>
                <?php if (!$docs): ?><p class="text-muted small mb-0">No documents uploaded.</p><?php endif; ?>
            </div>
        </div>

        <?php if ($app['status'] === 'documents_required'): ?>
            <div class="card mb-4 border-warning">
                <div class="card-header bg-warning-subtle"><i class="bi bi-upload me-2"></i>Upload the requested documents</div>
                <div class="card-body">
                    <form method="post" enctype="multipart/form-data" class="needs-validation" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="action" value="resubmit">
                        <?php foreach ($rejectedDocs as $d): ?>
                            <div class="mb-3">
                                <label class="form-label required" for="rep<?= $d['id'] ?>">New file for: <?= e($d['type_name'] ?: $d['original_name']) ?></label>
                                <?php if ($d['remarks']): ?><div class="small text-danger mb-1">Office: <?= e($d['remarks']) ?></div><?php endif; ?>
                                <input type="file" class="form-control" id="rep<?= $d['id'] ?>" name="replace[<?= $d['id'] ?>]" accept=".pdf,.jpg,.jpeg,.png" data-doc required>
                                <div class="invalid-feedback">Choose a PDF, JPG or PNG file of up to 2 MB.</div>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach (array_merge($missingTypes, $optionalTypes) as $t): ?>
                            <div class="mb-3">
                                <label class="form-label <?= $t['is_required'] ? 'required' : '' ?>" for="add<?= $t['id'] ?>"><?= e($t['name']) ?><?= $t['is_required'] ? '' : ' <span class="text-muted fw-normal">(if available)</span>' ?></label>
                                <input type="file" class="form-control" id="add<?= $t['id'] ?>" name="add[<?= $t['id'] ?>]" accept=".pdf,.jpg,.jpeg,.png" data-doc <?= $t['is_required'] ? 'required' : '' ?>>
                                <div class="invalid-feedback">Choose a PDF, JPG or PNG file of up to 2 MB.</div>
                            </div>
                        <?php endforeach; ?>
                        <div class="mb-3">
                            <label class="form-label" for="note">Note to the office</label>
                            <textarea class="form-control" id="note" name="note" rows="2" maxlength="500"></textarea>
                        </div>
                        <button class="btn btn-primary" type="submit" data-loading="Uploading..."><i class="bi bi-send me-1"></i>Upload and send back for verification</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-clock-history me-2 text-primary"></i>Status history</div>
            <div class="card-body"><?= render_timeline($history) ?></div>
        </div>
        <div class="card">
            <div class="card-header"><i class="bi bi-info-circle me-2 text-primary"></i>Summary</div>
            <div class="card-body small">
                <dl class="detail-list mb-0">
                    <dt>Fee</dt><dd><?= e(money($app['fee'])) ?><?= (float) $app['fee'] > 0 ? ' (pay at the ward office when collecting)' : '' ?></dd>
                    <dt>Usual processing time</dt><dd><?= (int) $app['processing_days'] ?> working days</dd>
                    <dt>Last updated</dt><dd><?= format_date($app['updated_at'], true) ?></dd>
                    <?php if ($app['officer_name']): ?><dt>Handled by</dt><dd class="mb-0"><?= e($app['officer_name']) ?>, <?= e($app['officer_designation']) ?></dd><?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

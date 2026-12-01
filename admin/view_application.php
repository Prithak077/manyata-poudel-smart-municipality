<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/view_parts.php';

$user = require_login('admin');
$id = (int) (get('id') ?: post('id'));
$app = load_application($id);
if (!$app) {
    http_response_code(404);
    flash('danger', 'Application not found.');
    redirect('admin/applications.php');
}
$final = in_array($app['status'], ['approved', 'rejected'], true);
$back = 'admin/view_application.php?id=' . $id;
$rawDetails = load_details($app);
$duplicates = find_possible_duplicates($app, $rawDetails);
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = post('action');

    // ---- Verify or reject one document -------------------------------
    if ($action === 'verify_doc') {
        $doc = q_one('SELECT * FROM documents WHERE id = ? AND application_id = ?', [(int) post('doc_id'), $id]);
        $decision = post('decision');
        $remarks = post('doc_remarks');
        if ($final) {
            $errors[] = 'This application is already closed.';
        } elseif (!$doc || !in_array($decision, ['verified', 'rejected'], true)) {
            $errors[] = 'Invalid document action.';
        } elseif ($decision === 'rejected' && $remarks === '') {
            $errors[] = 'Write why the document is rejected, so the citizen knows what to upload.';
        } elseif (mb_strlen($remarks) > 255) {
            $errors[] = 'The document remark is too long (255 characters at most).';
        } else {
            db()->beginTransaction();
            q('UPDATE documents SET status = ?, remarks = ?, verified_by = ?, verified_at = NOW() WHERE id = ?',
                [$decision, $remarks !== '' ? $remarks : null, $user['admin_id'], $doc['id']]);
            if ($app['status'] === 'pending') {
                change_status($app, 'under_review', 'Document verification started.', $user, ['processed_by' => $user['admin_id']]);
            }
            db()->commit();
            flash('success', 'Document marked as ' . ($decision === 'verified' ? 'verified' : 'rejected') . '.');
            redirect($back);
        }
    }

    // ---- Change the application status ---------------------------------
    if ($action === 'decision') {
        $new = post('new_status');
        $remarks = post('remarks');
        $docs = documents_for($id);
        if (!in_array($new, allowed_admin_transitions($app['status']), true)) {
            $errors[] = 'That status change is not allowed from the current status.';
        }
        if (mb_strlen($remarks) > 1000) $errors[] = 'Remarks are too long (1000 characters at most).';

        if (!$errors && $new === 'rejected' && $remarks === '') {
            $errors[] = 'A reason is required to reject an application.';
        }
        if (!$errors && $new === 'documents_required') {
            $hasRejected = (bool) array_filter($docs, fn($d) => $d['status'] === 'rejected');
            if ($remarks === '' && !$hasRejected) {
                $errors[] = 'Reject the wrong document(s) or write which documents are needed.';
            }
        }
        if (!$errors && $new === 'approved') {
            $requiredTypes = array_column(array_filter(document_types_for((int) $app['service_id']), fn($t) => $t['is_required']), 'id');
            $present = array_column($docs, 'document_type_id');
            $notVerified = array_filter($docs, fn($d) => $d['status'] !== 'verified');
            if (!$docs && $requiredTypes) {
                $errors[] = 'There are no documents to verify.';
            } elseif ($notVerified) {
                $errors[] = 'Verify every document before approving (' . count($notVerified) . ' not verified).';
            } elseif (array_diff($requiredTypes, $present)) {
                $errors[] = 'A required document is missing. Ask the citizen for it first.';
            }
            $approvedDup = array_filter($duplicates, fn($d) => $d['status'] === 'approved' && in_array('Same registration details', $d['reasons'], true));
            if ($approvedDup) {
                $errors[] = 'The same event is already registered and approved (' . reset($approvedDup)['reference_no'] . '). Reject this application as a duplicate.';
            } elseif ($duplicates && empty($_POST['duplicates_checked'])) {
                $errors[] = 'Possible duplicates were found. Check them and tick the confirmation box before approving.';
            }
        }

        if (!$errors) {
            $extra = ['processed_by' => $user['admin_id']];
            if ($new === 'approved') {
                $extra += ['decided_at' => date('Y-m-d H:i:s'), 'certificate_no' => generate_certificate_no($app['service_code'], $id),
                           'admin_remarks' => $remarks !== '' ? $remarks : null];
            } elseif ($new === 'rejected') {
                $extra += ['decided_at' => date('Y-m-d H:i:s'), 'rejection_reason' => $remarks];
            } elseif ($new === 'documents_required') {
                $docNotes = [];
                foreach ($docs as $d) {
                    if ($d['status'] === 'rejected') $docNotes[] = ($d['type_name'] ?: 'Document') . ': ' . ($d['remarks'] ?: 'please upload again');
                }
                $msg = trim($remarks . ($docNotes ? "\n" . implode("\n", $docNotes) : ''));
                $extra += ['admin_remarks' => $msg];
                $remarks = $msg;
            }
            db()->beginTransaction();
            change_status($app, $new, $remarks !== '' ? $remarks : null, $user, $extra);
            db()->commit();
            [$label] = status_info($new);
            flash('success', "Application {$app['reference_no']} is now: $label. The citizen has been notified.");
            redirect($back);
        }
    }
}

$app = load_application($id); // reload after changes
$docs = documents_for($id);
$history = history_for($id);
$details = details_for_display($app, $rawDetails);
$transitions = allowed_admin_transitions($app['status']);
$verifiedCount = count(array_filter($docs, fn($d) => $d['status'] === 'verified'));

$pageTitle = 'Review ' . $app['reference_no'];
$layout = 'app';
$active = 'applications';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <a href="<?= url('admin/applications.php') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> All applications</a>
        <h1 class="mt-1"><?= e($app['service_name']) ?> <span class="ref-no fs-6 ms-1"><?= e($app['reference_no']) ?></span></h1>
        <p class="sub">Submitted <?= format_date($app['submitted_at'], true) ?> by <?= e($app['citizen_name']) ?></p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?= status_badge($app['status']) ?>
        <?php if ($app['status'] === 'approved'): ?>
            <a href="<?= url('certificate.php?id=' . $id . '&view=1') ?>" target="_blank" rel="noopener" class="btn btn-success btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>Certificate</a>
        <?php endif; ?>
    </div>
</div>

<?= render_errors($errors) ?>

<?php if ($duplicates): ?>
    <div class="alert alert-<?= $final ? 'secondary' : 'danger' ?>">
        <div class="fw-bold mb-2"><i class="bi bi-files me-2"></i>Possible duplicate<?= count($duplicates) > 1 ? 's' : '' ?> found (<?= count($duplicates) ?>)</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 bg-transparent">
                <thead><tr><th>Reference</th><th>Applicant</th><th>Submitted</th><th>Status</th><th>Why it matches</th></tr></thead>
                <tbody>
                <?php foreach ($duplicates as $d): ?>
                    <tr>
                        <td><a class="ref-no" href="<?= url('admin/view_application.php?id=' . $d['id']) ?>"><?= e($d['reference_no']) ?></a></td>
                        <td><?= e($d['citizen_name']) ?></td>
                        <td class="small"><?= format_date($d['submitted_at']) ?></td>
                        <td><?= status_badge($d['status']) ?></td>
                        <td class="small"><?= e(implode('; ', $d['reasons'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-xxl-8">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-card-list me-2 text-primary"></i>Application details</div>
            <div class="card-body">
                <?= render_detail_rows($details) ?>
                <?php if ($app['citizen_remarks']): ?>
                    <hr><div class="small text-muted">Note from the citizen</div><div><?= nl2br(e($app['citizen_remarks'])) ?></div>
                <?php endif; ?>
                <?php if ($app['rejection_reason']): ?>
                    <hr><div class="small text-danger fw-semibold">Rejection reason</div><div><?= nl2br(e($app['rejection_reason'])) ?></div>
                <?php elseif ($app['admin_remarks']): ?>
                    <hr><div class="small text-muted">Office remarks</div><div><?= nl2br(e($app['admin_remarks'])) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between">
                <span><i class="bi bi-shield-check me-2 text-primary"></i>Document verification</span>
                <span class="small text-muted"><?= $verifiedCount ?> of <?= count($docs) ?> verified</span>
            </div>
            <div class="card-body">
                <?php foreach ($docs as $d): ?>
                    <div class="doc-row">
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="doc-icon"><i class="bi bi-<?= doc_icon($d['mime_type']) ?>"></i></div>
                            <div class="flex-grow-1" style="min-width:200px">
                                <div class="fw-semibold"><?= e($d['type_name'] ?: 'Document') ?></div>
                                <div class="small text-muted"><?= e($d['original_name']) ?> &middot; <?= human_size((int) $d['file_size']) ?> &middot; uploaded <?= format_date($d['uploaded_at'], true) ?></div>
                                <?php if ($d['verifier']): ?><div class="small text-muted">Checked by <?= e($d['verifier']) ?>, <?= format_date($d['verified_at'], true) ?></div><?php endif; ?>
                                <?php if ($d['remarks']): ?><div class="small <?= $d['status'] === 'rejected' ? 'text-danger' : '' ?>"><i class="bi bi-chat-left-text me-1"></i><?= e($d['remarks']) ?></div><?php endif; ?>
                            </div>
                            <?= doc_badge($d['status']) ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= url('download.php?id=' . $d['id']) ?>" target="_blank" rel="noopener"><i class="bi bi-eye"></i> Open</a>
                        </div>
                        <?php if (!$final): ?>
                            <form method="post" class="row g-2 mt-2 align-items-center">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= $id ?>">
                                <input type="hidden" name="action" value="verify_doc">
                                <input type="hidden" name="doc_id" value="<?= $d['id'] ?>">
                                <div class="col-md">
                                    <input type="text" class="form-control form-control-sm" name="doc_remarks" maxlength="255" placeholder="Remark (required when rejecting)" aria-label="Remark for <?= e($d['type_name'] ?: 'document') ?>">
                                </div>
                                <div class="col-md-auto d-flex gap-2">
                                    <button class="btn btn-sm btn-success" name="decision" value="verified" data-no-disable="1"><i class="bi bi-check-lg"></i> Verify</button>
                                    <button class="btn btn-sm btn-outline-danger" name="decision" value="rejected" data-no-disable="1"><i class="bi bi-x-lg"></i> Reject</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$docs): ?><p class="text-muted small mb-0">No documents were uploaded.</p><?php endif; ?>
            </div>
        </div>

        <?php if ($transitions): ?>
            <div class="card mb-4 border-primary">
                <div class="card-header bg-primary text-white"><i class="bi bi-hammer me-2"></i>Decision</div>
                <div class="card-body">
                    <form method="post" class="needs-validation" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <input type="hidden" name="action" value="decision">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label required" for="decision_action">Action</label>
                                <select class="form-select" id="decision_action" name="new_status" required>
                                    <option value="">Choose an action</option>
                                    <?php $names = ['under_review' => 'Start review', 'documents_required' => 'Ask for documents', 'approved' => 'Approve and issue certificate', 'rejected' => 'Reject application'];
                                    foreach ($transitions as $t): ?>
                                        <option value="<?= $t ?>" <?= selected($_POST['new_status'] ?? '', $t) ?>><?= e($names[$t]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Choose an action.</div>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label" for="decision_remarks">Remarks / reason</label>
                                <textarea class="form-control" id="decision_remarks" name="remarks" rows="3" maxlength="1000"><?= old('remarks') ?></textarea>
                                <div class="form-text" id="remarks_hint">Optional: the citizen will see this message.</div>
                                <div class="invalid-feedback">A reason is required for this action.</div>
                            </div>
                        </div>
                        <?php if ($duplicates): ?>
                            <div class="form-check mt-3">
                                <input class="form-check-input" type="checkbox" id="duplicates_checked" name="duplicates_checked" value="1">
                                <label class="form-check-label small" for="duplicates_checked">I have checked the possible duplicates listed above and this application is not a duplicate.</label>
                            </div>
                        <?php endif; ?>
                        <div class="small text-muted mt-3"><i class="bi bi-info-circle me-1"></i>To approve, every document must be verified. Approving issues a certificate number and lets the citizen download the certificate.</div>
                        <button class="btn btn-primary mt-3" type="submit" data-confirm="Save this decision? The citizen will be notified."><i class="bi bi-check2-circle me-1"></i>Save decision</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="col-xxl-4">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-person-vcard me-2 text-primary"></i>Applicant</div>
            <div class="card-body small">
                <dl class="detail-list mb-0">
                    <dt>Name</dt><dd><?= e($app['citizen_name']) ?></dd>
                    <dt>Citizenship no.</dt><dd><?= e($app['citizen_ctz']) ?></dd>
                    <dt>Mobile</dt><dd><?= e($app['citizen_phone']) ?></dd>
                    <dt>Email</dt><dd><?= e($app['citizen_email']) ?></dd>
                    <dt>Address</dt><dd><?= e(($app['tole'] ? $app['tole'] . ', ' : '') . $app['municipality'] . '-' . $app['citizen_ward'] . ', ' . $app['district']) ?></dd>
                    <dt>Other applications</dt>
                    <dd class="mb-0"><a href="<?= url('admin/applications.php?citizen=' . $app['citizen_id']) ?>"><?= (int) q_value('SELECT COUNT(*) FROM applications WHERE citizen_id = ? AND id <> ?', [$app['citizen_id'], $id]) ?> other(s)</a></dd>
                </dl>
            </div>
        </div>
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-clock-history me-2 text-primary"></i>Status history</div>
            <div class="card-body"><?= render_timeline($history) ?></div>
        </div>
        <?php if ($app['certificate_no']): ?>
            <div class="card">
                <div class="card-header"><i class="bi bi-patch-check me-2 text-success"></i>Certificate</div>
                <div class="card-body small">
                    <div class="ref-no mb-1"><?= e($app['certificate_no']) ?></div>
                    <div class="text-muted mb-2">Issued <?= format_date($app['decided_at'], true) ?> by <?= e($app['officer_name']) ?></div>
                    <a class="btn btn-sm btn-success" href="<?= url('certificate.php?id=' . $id) ?>"><i class="bi bi-download me-1"></i>Download PDF</a>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= url('verify.php?no=' . urlencode($app['certificate_no'])) ?>" target="_blank" rel="noopener">Public check</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

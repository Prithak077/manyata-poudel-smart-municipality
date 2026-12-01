<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_login('admin');
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $service = q_one('SELECT * FROM services WHERE id = ?', [(int) post('service_id')]);
    if (!$service) {
        flash('danger', 'Service not found.');
        redirect('admin/services.php');
    }

    if ($action === 'update_service') {
        $desc = post('description');
        $fee = post('fee');
        $days = post('processing_days');
        if (mb_strlen($desc) < 10 || mb_strlen($desc) > 1000) $errors[] = 'The description must be 10 to 1000 characters.';
        if (!is_numeric($fee) || (float) $fee < 0 || (float) $fee > 100000) $errors[] = 'The fee must be a number from 0 to 100000.';
        if (!ctype_digit($days) || (int) $days < 1 || (int) $days > 60) $errors[] = 'Processing days must be from 1 to 60.';
        if (!$errors) {
            q('UPDATE services SET description = ?, fee = ?, processing_days = ?, is_active = ? WHERE id = ?',
                [$desc, round((float) $fee, 2), (int) $days, empty($_POST['is_active']) ? 0 : 1, $service['id']]);
            flash('success', $service['name'] . ' has been updated.');
            redirect('admin/services.php');
        }
    } elseif ($action === 'add_doc') {
        $name = post('doc_name');
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $errors[] = 'The document name must be 3 to 120 characters.';
        } elseif (q_value('SELECT 1 FROM document_types WHERE service_id = ? AND name = ? AND is_active = 1', [$service['id'], $name])) {
            $errors[] = 'This service already asks for that document.';
        } else {
            q('INSERT INTO document_types (service_id, name, is_required) VALUES (?,?,?)', [$service['id'], $name, empty($_POST['doc_required']) ? 0 : 1]);
            flash('success', 'Document "' . $name . '" added to ' . $service['name'] . '.');
            redirect('admin/services.php');
        }
    } elseif ($action === 'toggle_required' || $action === 'remove_doc') {
        $dt = q_one('SELECT * FROM document_types WHERE id = ? AND service_id = ?', [(int) post('doc_type_id'), $service['id']]);
        if ($dt) {
            if ($action === 'toggle_required') {
                q('UPDATE document_types SET is_required = 1 - is_required WHERE id = ?', [$dt['id']]);
                flash('success', '"' . $dt['name'] . '" is now ' . ($dt['is_required'] ? 'optional' : 'required') . '.');
            } else {
                // keep the row (old uploads refer to it); just stop asking for it
                q('UPDATE document_types SET is_active = 0 WHERE id = ?', [$dt['id']]);
                flash('success', '"' . $dt['name'] . '" removed from the form.');
            }
        }
        redirect('admin/services.php');
    }
}

$services = q_all('SELECT s.*, (SELECT COUNT(*) FROM applications a WHERE a.service_id = s.id) AS app_count FROM services s ORDER BY s.id');
$docTypes = [];
foreach (q_all('SELECT * FROM document_types WHERE is_active = 1 ORDER BY is_required DESC, id') as $d) {
    $docTypes[$d['service_id']][] = $d;
}

$pageTitle = 'Services & Documents';
$layout = 'app';
$active = 'services';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Services and required documents</h1><p class="sub">Changes apply to new applications straight away.</p></div></div>
<?= render_errors($errors) ?>
<div class="row g-4">
    <?php foreach ($services as $s): ?>
        <div class="col-xxl-4 col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-<?= service_icon($s['code']) ?> me-2 text-primary"></i><?= e($s['name']) ?></span>
                    <?= $s['is_active'] ? '<span class="badge text-bg-success">Open</span>' : '<span class="badge text-bg-secondary">Closed</span>' ?>
                </div>
                <div class="card-body">
                    <form method="post" class="mb-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_service">
                        <input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                        <div class="mb-2">
                            <label class="form-label small" for="desc<?= $s['id'] ?>">Description</label>
                            <textarea class="form-control form-control-sm" id="desc<?= $s['id'] ?>" name="description" rows="3" required maxlength="1000"><?= e($s['description']) ?></textarea>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label small" for="fee<?= $s['id'] ?>">Fee (Rs.)</label>
                                <input type="number" class="form-control form-control-sm" id="fee<?= $s['id'] ?>" name="fee" value="<?= e($s['fee']) ?>" min="0" max="100000" step="0.01" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label small" for="days<?= $s['id'] ?>">Processing days</label>
                                <input type="number" class="form-control form-control-sm" id="days<?= $s['id'] ?>" name="processing_days" value="<?= (int) $s['processing_days'] ?>" min="1" max="60" required>
                            </div>
                        </div>
                        <div class="form-check form-switch mt-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="active<?= $s['id'] ?>" name="is_active" value="1" <?= $s['is_active'] ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="active<?= $s['id'] ?>">Accept online applications</label>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <span class="small text-muted"><?= (int) $s['app_count'] ?> application(s) so far</span>
                            <button class="btn btn-sm btn-primary" type="submit">Save</button>
                        </div>
                    </form>

                    <h3 class="h6 fw-bold">Documents asked for</h3>
                    <ul class="list-group list-group-flush mb-3">
                        <?php foreach ($docTypes[$s['id']] ?? [] as $d): ?>
                            <li class="list-group-item px-0 d-flex align-items-center gap-2">
                                <span class="flex-grow-1 small"><?= e($d['name']) ?></span>
                                <form method="post" class="d-inline"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_required"><input type="hidden" name="service_id" value="<?= $s['id'] ?>"><input type="hidden" name="doc_type_id" value="<?= $d['id'] ?>">
                                    <button class="badge border-0 <?= $d['is_required'] ? 'text-bg-primary' : 'text-bg-light' ?>" title="Click to switch">
                                        <?= $d['is_required'] ? 'Required' : 'Optional' ?></button>
                                </form>
                                <form method="post" class="d-inline"><?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove_doc"><input type="hidden" name="service_id" value="<?= $s['id'] ?>"><input type="hidden" name="doc_type_id" value="<?= $d['id'] ?>">
                                    <button class="btn btn-sm btn-link text-danger p-0" aria-label="Remove <?= e($d['name']) ?>" data-confirm="Stop asking for this document?"><i class="bi bi-trash"></i></button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                        <?php if (empty($docTypes[$s['id']])): ?><li class="list-group-item px-0 small text-muted">No documents.</li><?php endif; ?>
                    </ul>
                    <form method="post" class="input-group input-group-sm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_doc">
                        <input type="hidden" name="service_id" value="<?= $s['id'] ?>">
                        <input type="text" class="form-control" name="doc_name" placeholder="Add a document" required minlength="3" maxlength="120" aria-label="New document name for <?= e($s['name']) ?>">
                        <span class="input-group-text"><input class="form-check-input mt-0 me-1" type="checkbox" name="doc_required" value="1" checked id="req<?= $s['id'] ?>"><label for="req<?= $s['id'] ?>" class="small">Required</label></span>
                        <button class="btn btn-outline-primary" type="submit">Add</button>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

<?php
require __DIR__ . '/../includes/bootstrap.php';

$user = require_login('citizen');
$citizen = q_one('SELECT * FROM citizens WHERE id = ?', [$user['citizen_id']]);

$code = strtoupper(get('service') ?: post('service'));
$service = $code !== '' ? q_one('SELECT * FROM services WHERE code = ? AND is_active = 1', [$code]) : null;
if ($code !== '' && !$service) {
    flash('warning', 'That service is not available online at the moment.');
    redirect('citizen/apply.php');
}

$errors = [];
$docTypes = $service ? document_types_for((int) $service['id']) : [];
$relations = ['Son', 'Daughter', 'Husband', 'Wife', 'Father', 'Mother', 'Brother', 'Sister', 'Grandson', 'Granddaughter', 'Other relative', 'Ward representative'];

if (is_post() && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    // the whole request was bigger than PHP's post_max_size, so PHP dropped it
    flash('danger', 'The files were too large to upload. Each file must be 2 MB or less.');
    redirect('citizen/apply.php' . ($code !== '' ? '?service=' . urlencode($code) : ''));
}

if ($service && is_post()) {
    verify_csrf();
    $f = [];
    $today = date('Y-m-d');
    $ward = post('ward_no');
    $wardOk = ctype_digit($ward) && (int) $ward >= 1 && (int) $ward <= TOTAL_WARDS;

    switch ($service['code']) {
        case 'BIRTH':
            $f = ['child_name' => post('child_name'), 'gender' => post('gender'), 'date_of_birth' => post('date_of_birth'),
                  'place_of_birth' => post('place_of_birth'), 'father_name' => post('father_name'), 'mother_name' => post('mother_name'),
                  'grandfather_name' => post('grandfather_name'), 'ward_no' => $ward, 'permanent_address' => post('permanent_address')];
            if (!valid_name($f['child_name'])) $errors[] = "Enter the child's full name using letters only.";
            if (!in_array($f['gender'], ['Male', 'Female', 'Other'], true)) $errors[] = "Select the child's gender.";
            if (!valid_date($f['date_of_birth']) || $f['date_of_birth'] > $today || $f['date_of_birth'] < '1900-01-01') $errors[] = 'Enter a valid date of birth that is not in the future.';
            if ($f['place_of_birth'] === '' || mb_strlen($f['place_of_birth']) > 150) $errors[] = 'Enter the place of birth (hospital or address).';
            if (!valid_name($f['father_name'])) $errors[] = "Enter the father's full name.";
            if (!valid_name($f['mother_name'])) $errors[] = "Enter the mother's full name.";
            if ($f['grandfather_name'] !== '' && !valid_name($f['grandfather_name'])) $errors[] = "Enter the grandfather's name using letters only.";
            if (!$wardOk) $errors[] = 'Select the ward number.';
            if ($f['permanent_address'] === '' || mb_strlen($f['permanent_address']) > 200) $errors[] = 'Enter the permanent address.';
            break;

        case 'DEATH':
            $f = ['deceased_name' => post('deceased_name'), 'gender' => post('gender'), 'deceased_citizenship_no' => post('deceased_citizenship_no'),
                  'date_of_death' => post('date_of_death'), 'place_of_death' => post('place_of_death'), 'cause_of_death' => post('cause_of_death'),
                  'age_at_death' => post('age_at_death'), 'informant_relation' => post('informant_relation'), 'ward_no' => $ward];
            if (!valid_name($f['deceased_name'])) $errors[] = 'Enter the full name of the deceased.';
            if (!in_array($f['gender'], ['Male', 'Female', 'Other'], true)) $errors[] = 'Select the gender of the deceased.';
            if ($f['deceased_citizenship_no'] !== '' && !preg_match('#^[0-9][0-9/\-]{3,29}$#', $f['deceased_citizenship_no'])) $errors[] = 'The citizenship number may contain digits, / and - only.';
            if ($f['deceased_citizenship_no'] !== '' && $f['deceased_citizenship_no'] === $citizen['citizenship_no']) $errors[] = 'The citizenship number of the deceased cannot be your own.';
            if (!valid_date($f['date_of_death']) || $f['date_of_death'] > $today || $f['date_of_death'] < '1900-01-01') $errors[] = 'Enter a valid date of death that is not in the future.';
            if ($f['place_of_death'] === '' || mb_strlen($f['place_of_death']) > 150) $errors[] = 'Enter the place of death.';
            if ($f['cause_of_death'] === '' || mb_strlen($f['cause_of_death']) > 200) $errors[] = 'Enter the cause of death.';
            if (!ctype_digit($f['age_at_death']) || (int) $f['age_at_death'] > 130) $errors[] = 'Enter the age at death in years (0 to 130).';
            if (!in_array($f['informant_relation'], $relations, true)) $errors[] = 'Select your relation to the deceased.';
            if (!$wardOk) $errors[] = 'Select the ward number.';
            break;

        case 'RECOMMEND':
            $f = ['recommendation_type' => post('recommendation_type'), 'purpose' => post('purpose'),
                  'addressed_to' => post('addressed_to'), 'details' => post('details')];
            if (!in_array($f['recommendation_type'], recommendation_types(), true)) $errors[] = 'Select the type of recommendation.';
            if (mb_strlen($f['purpose']) < 5 || mb_strlen($f['purpose']) > 200) $errors[] = 'Describe the purpose in 5 to 200 characters.';
            if (mb_strlen($f['addressed_to']) < 3 || mb_strlen($f['addressed_to']) > 150) $errors[] = 'Enter the office or organisation the letter is for.';
            if (mb_strlen($f['details']) < 10 || mb_strlen($f['details']) > 2000) $errors[] = 'Give details in 10 to 2000 characters.';
            break;
    }
    $remarks = post('citizen_remarks');
    if (mb_strlen($remarks) > 500) $errors[] = 'The note to the office is too long (500 characters at most).';

    // documents: required ones must be present, every file must pass the checks
    $files = [];
    foreach ($docTypes as $dt) {
        $file = uploaded_file('documents', $dt['id']);
        if (!$file) {
            if ($dt['is_required']) $errors[] = 'Upload: ' . $dt['name'] . '.';
            continue;
        }
        if ($err = validate_upload($file, $dt['name'])) {
            $errors[] = $err;
        } else {
            $files[$dt['id']] = $file;
        }
    }
    if (empty($_POST['declare'])) $errors[] = 'Please accept the declaration.';

    // duplicate check
    $dupKey = '';
    if (!$errors) {
        $dupKey = duplicate_key($service['code'], $f, (int) $citizen['id']);
        if ($dup = find_active_duplicate((int) $service['id'], $dupKey)) {
            [$label] = status_info($dup['status']);
            $errors[] = 'This ' . strtolower($service['name']) . ' has already been applied for (reference ' . $dup['reference_no']
                      . ', status: ' . $label . '). The same event cannot be registered twice.';
        }
    }

    if (!$errors) {
        $pdo = db();
        $saved = [];
        try {
            $pdo->beginTransaction();
            $ref = generate_reference($service['code']);
            q('INSERT INTO applications (reference_no, citizen_id, service_id, duplicate_key, citizen_remarks) VALUES (?,?,?,?,?)',
                [$ref, $citizen['id'], $service['id'], $dupKey, $remarks !== '' ? $remarks : null]);
            $appId = (int) $pdo->lastInsertId();

            if ($service['code'] === 'BIRTH') {
                q('INSERT INTO birth_details (application_id, child_name, gender, date_of_birth, place_of_birth, father_name, mother_name, grandfather_name, ward_no, permanent_address)
                   VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [$appId, $f['child_name'], $f['gender'], $f['date_of_birth'], $f['place_of_birth'], $f['father_name'],
                     $f['mother_name'], $f['grandfather_name'] !== '' ? $f['grandfather_name'] : null, (int) $f['ward_no'], $f['permanent_address']]);
            } elseif ($service['code'] === 'DEATH') {
                q('INSERT INTO death_details (application_id, deceased_name, gender, deceased_citizenship_no, date_of_death, place_of_death, cause_of_death, age_at_death, informant_relation, ward_no)
                   VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [$appId, $f['deceased_name'], $f['gender'], $f['deceased_citizenship_no'] !== '' ? $f['deceased_citizenship_no'] : null,
                     $f['date_of_death'], $f['place_of_death'], $f['cause_of_death'], (int) $f['age_at_death'], $f['informant_relation'], (int) $f['ward_no']]);
            } else {
                q('INSERT INTO recommendation_details (application_id, recommendation_type, purpose, addressed_to, details) VALUES (?,?,?,?,?)',
                    [$appId, $f['recommendation_type'], $f['purpose'], $f['addressed_to'], $f['details']]);
            }

            foreach ($files as $typeId => $file) {
                [, $path] = store_upload($file, $appId, (int) $typeId);
                $saved[] = $path;
            }
            add_history($appId, null, 'pending', 'Application submitted online.', (int) $user['id']);
            notify((int) $user['id'], 'Application submitted: ' . $ref,
                'We received your ' . $service['name'] . ' application. Keep the reference number ' . $ref . ' to track it.',
                'citizen/view_application.php?id=' . $appId);
            notify_admins('New application: ' . $ref, $citizen['full_name'] . ' applied for ' . $service['name'] . '.',
                'admin/view_application.php?id=' . $appId);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            foreach ($saved as $p) {
                @unlink($p);
            }
            throw $ex;
        }
        flash('success', 'Your application has been submitted. Reference number: ' . $ref);
        redirect('citizen/view_application.php?id=' . $appId);
    }
}

$pageTitle = $service ? 'Apply: ' . $service['name'] : 'Apply for a Service';
$layout = 'app';
$active = 'apply';
require __DIR__ . '/../includes/header.php';
$services = q_all('SELECT * FROM services WHERE is_active = 1 ORDER BY id');
?>
<?php if (!$service): ?>
    <div class="page-head">
        <div><h1>Apply for a service</h1><p class="sub">Choose the service you need.</p></div>
    </div>
    <div class="row g-4">
        <?php foreach ($services as $s): ?>
            <div class="col-md-6 col-xl-4">
                <a class="service-card d-block text-decoration-none text-reset" href="?service=<?= e($s['code']) ?>">
                    <div class="service-icon mb-3"><i class="bi bi-<?= service_icon($s['code']) ?>"></i></div>
                    <h2 class="h5 fw-bold"><?= e($s['name']) ?></h2>
                    <p class="small text-muted"><?= e($s['description']) ?></p>
                    <div class="d-flex gap-3 small">
                        <span><i class="bi bi-cash-coin text-primary me-1"></i><?= e(money($s['fee'])) ?></span>
                        <span><i class="bi bi-clock-history text-primary me-1"></i><?= (int) $s['processing_days'] ?> working days</span>
                    </div>
                    <div class="mt-3 fw-semibold text-primary">Start application <i class="bi bi-arrow-right"></i></div>
                </a>
            </div>
        <?php endforeach; ?>
        <?php if (!$services): ?>
            <div class="col-12"><div class="empty-state card"><i class="bi bi-inboxes"></i>No services are open for online applications right now.</div></div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="page-head">
        <div>
            <a href="<?= url('citizen/apply.php') ?>" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> All services</a>
            <h1 class="mt-1"><i class="bi bi-<?= service_icon($service['code']) ?> me-2"></i><?= e($service['name']) ?></h1>
            <p class="sub">Fee: <?= e(money($service['fee'])) ?> &middot; Usually processed in <?= (int) $service['processing_days'] ?> working days</p>
        </div>
    </div>
    <?= render_errors($errors) ?>

    <form method="post" enctype="multipart/form-data" class="needs-validation" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="service" value="<?= e($service['code']) ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= UPLOAD_MAX_BYTES ?>">
        <div class="row g-4">
            <div class="col-xl-8">
                <div class="card mb-4">
                    <div class="card-header"><i class="bi bi-pencil-square me-2 text-primary"></i>Application details</div>
                    <div class="card-body">
                        <div class="row g-3">
                        <?php if ($service['code'] === 'BIRTH'): ?>
                            <div class="col-md-8">
                                <label class="form-label required" for="child_name">Full name of the child</label>
                                <input class="form-control" id="child_name" name="child_name" value="<?= old('child_name') ?>" required maxlength="120">
                                <div class="invalid-feedback">Enter the child's name.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label required" for="gender">Gender</label>
                                <select class="form-select" id="gender" name="gender" required>
                                    <option value="">Select</option>
                                    <?php foreach (['Male', 'Female', 'Other'] as $g): ?><option <?= selected($_POST['gender'] ?? '', $g) ?>><?= $g ?></option><?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Select a gender.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label required" for="date_of_birth">Date of birth (AD)</label>
                                <input type="date" class="form-control" id="date_of_birth" name="date_of_birth" value="<?= old('date_of_birth') ?>" required max="<?= date('Y-m-d') ?>">
                                <div class="invalid-feedback">Enter a date that is not in the future.</div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label required" for="place_of_birth">Place of birth</label>
                                <input class="form-control" id="place_of_birth" name="place_of_birth" value="<?= old('place_of_birth') ?>" required maxlength="150" placeholder="Hospital name or home address">
                                <div class="invalid-feedback">Enter the place of birth.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="father_name">Father's full name</label>
                                <input class="form-control" id="father_name" name="father_name" value="<?= old('father_name') ?>" required maxlength="120">
                                <div class="invalid-feedback">Enter the father's name.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="mother_name">Mother's full name</label>
                                <input class="form-control" id="mother_name" name="mother_name" value="<?= old('mother_name') ?>" required maxlength="120">
                                <div class="invalid-feedback">Enter the mother's name.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="grandfather_name">Grandfather's full name</label>
                                <input class="form-control" id="grandfather_name" name="grandfather_name" value="<?= old('grandfather_name') ?>" maxlength="120">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="ward_no">Ward no.</label>
                                <select class="form-select" id="ward_no" name="ward_no" required>
                                    <option value="">Select ward</option>
                                    <?php for ($w = 1; $w <= TOTAL_WARDS; $w++): ?><option value="<?= $w ?>" <?= selected($_POST['ward_no'] ?? '', $w) ?>>Ward <?= $w ?></option><?php endfor; ?>
                                </select>
                                <div class="invalid-feedback">Select the ward.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label required" for="permanent_address">Permanent address</label>
                                <input class="form-control" id="permanent_address" name="permanent_address" value="<?= old('permanent_address', $citizen['tole'] ? $citizen['tole'] . ', ' . $citizen['municipality'] . '-' . $citizen['ward_no'] . ', ' . $citizen['district'] : $citizen['municipality'] . '-' . $citizen['ward_no'] . ', ' . $citizen['district']) ?>" required maxlength="200">
                                <div class="invalid-feedback">Enter the address.</div>
                            </div>

                        <?php elseif ($service['code'] === 'DEATH'): ?>
                            <div class="col-md-8">
                                <label class="form-label required" for="deceased_name">Full name of the deceased</label>
                                <input class="form-control" id="deceased_name" name="deceased_name" value="<?= old('deceased_name') ?>" required maxlength="120">
                                <div class="invalid-feedback">Enter the name.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label required" for="gender">Gender</label>
                                <select class="form-select" id="gender" name="gender" required>
                                    <option value="">Select</option>
                                    <?php foreach (['Male', 'Female', 'Other'] as $g): ?><option <?= selected($_POST['gender'] ?? '', $g) ?>><?= $g ?></option><?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Select a gender.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="deceased_citizenship_no">Citizenship no. of the deceased</label>
                                <input class="form-control" id="deceased_citizenship_no" name="deceased_citizenship_no" value="<?= old('deceased_citizenship_no') ?>" maxlength="30" pattern="[0-9][0-9/\-]{3,29}">
                                <div class="form-text">Leave empty if the person had no citizenship certificate.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label required" for="date_of_death">Date of death</label>
                                <input type="date" class="form-control" id="date_of_death" name="date_of_death" value="<?= old('date_of_death') ?>" required max="<?= date('Y-m-d') ?>">
                                <div class="invalid-feedback">Not in the future.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label required" for="age_at_death">Age at death</label>
                                <input type="number" class="form-control" id="age_at_death" name="age_at_death" value="<?= old('age_at_death') ?>" required min="0" max="130">
                                <div class="invalid-feedback">0 to 130.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="place_of_death">Place of death</label>
                                <input class="form-control" id="place_of_death" name="place_of_death" value="<?= old('place_of_death') ?>" required maxlength="150">
                                <div class="invalid-feedback">Enter the place.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="cause_of_death">Cause of death</label>
                                <input class="form-control" id="cause_of_death" name="cause_of_death" value="<?= old('cause_of_death') ?>" required maxlength="200">
                                <div class="invalid-feedback">Enter the cause.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="informant_relation">Your relation to the deceased</label>
                                <select class="form-select" id="informant_relation" name="informant_relation" required>
                                    <option value="">Select</option>
                                    <?php foreach ($relations as $r): ?><option <?= selected($_POST['informant_relation'] ?? '', $r) ?>><?= e($r) ?></option><?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Select your relation.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="ward_no">Ward no.</label>
                                <select class="form-select" id="ward_no" name="ward_no" required>
                                    <option value="">Select ward</option>
                                    <?php for ($w = 1; $w <= TOTAL_WARDS; $w++): ?><option value="<?= $w ?>" <?= selected($_POST['ward_no'] ?? '', $w) ?>>Ward <?= $w ?></option><?php endfor; ?>
                                </select>
                                <div class="invalid-feedback">Select the ward.</div>
                            </div>

                        <?php else: ?>
                            <div class="col-md-6">
                                <label class="form-label required" for="recommendation_type">Type of recommendation</label>
                                <select class="form-select" id="recommendation_type" name="recommendation_type" required>
                                    <option value="">Select</option>
                                    <?php foreach (recommendation_types() as $t): ?><option <?= selected($_POST['recommendation_type'] ?? '', $t) ?>><?= e($t) ?></option><?php endforeach; ?>
                                </select>
                                <div class="invalid-feedback">Select a type.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label required" for="addressed_to">Letter addressed to</label>
                                <input class="form-control" id="addressed_to" name="addressed_to" value="<?= old('addressed_to') ?>" required minlength="3" maxlength="150" placeholder="e.g. District Administration Office, Kathmandu">
                                <div class="invalid-feedback">Enter the office or organisation.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label required" for="purpose">Purpose</label>
                                <input class="form-control" id="purpose" name="purpose" value="<?= old('purpose') ?>" required minlength="5" maxlength="200" placeholder="e.g. To apply for citizenship by descent">
                                <div class="invalid-feedback">5 to 200 characters.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label required" for="details">Details</label>
                                <textarea class="form-control" id="details" name="details" rows="4" required minlength="10" maxlength="2000"><?= old('details') ?></textarea>
                                <div class="invalid-feedback">10 to 2000 characters.</div>
                            </div>
                        <?php endif; ?>
                            <div class="col-12">
                                <label class="form-label" for="citizen_remarks">Note to the office</label>
                                <textarea class="form-control" id="citizen_remarks" name="citizen_remarks" rows="2" maxlength="500" placeholder="Anything the office should know (optional)"><?= old('citizen_remarks') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><i class="bi bi-paperclip me-2 text-primary"></i>Documents</div>
                    <div class="card-body">
                        <p class="small text-muted">PDF, JPG or PNG, up to 2 MB each. Make sure the text is readable.</p>
                        <?php foreach ($docTypes as $dt): ?>
                            <div class="mb-3">
                                <label class="form-label <?= $dt['is_required'] ? 'required' : '' ?>" for="doc<?= (int) $dt['id'] ?>"><?= e($dt['name']) ?><?= $dt['is_required'] ? '' : ' <span class="text-muted fw-normal">(if available)</span>' ?></label>
                                <input type="file" class="form-control" id="doc<?= (int) $dt['id'] ?>" name="documents[<?= (int) $dt['id'] ?>]" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" data-doc <?= $dt['is_required'] ? 'required' : '' ?>>
                                <div class="invalid-feedback">Choose a PDF, JPG or PNG file of up to 2 MB.</div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$docTypes): ?><p class="mb-0 small">No documents are needed for this service.</p><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card mb-4">
                    <div class="card-header"><i class="bi bi-person-vcard me-2 text-primary"></i>Applicant</div>
                    <div class="card-body small">
                        <dl class="detail-list">
                            <dt>Name</dt><dd><?= e($citizen['full_name']) ?></dd>
                            <dt>Citizenship no.</dt><dd><?= e($citizen['citizenship_no']) ?></dd>
                            <dt>Mobile</dt><dd><?= e($citizen['phone']) ?></dd>
                            <dt>Address</dt><dd class="mb-0"><?= e($citizen['municipality'] . '-' . $citizen['ward_no'] . ', ' . $citizen['district']) ?></dd>
                        </dl>
                    </div>
                </div>
                <div class="card">
                    <div class="card-body">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="declare" name="declare" value="1" required>
                            <label class="form-check-label small" for="declare">I declare that the information and documents are true. I understand that false information is punishable by law.</label>
                            <div class="invalid-feedback">Please accept the declaration.</div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 btn-lg" data-loading="Submitting..."><i class="bi bi-send me-2"></i>Submit application</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

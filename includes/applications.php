<?php
/**
 * Application logic shared by the citizen and admin pages:
 * loading, access checks, service details, duplicate detection
 * and status changes.
 */

/** Loads one application with its service, citizen and processing officer. */
function load_application(int $id): ?array
{
    return q_one('SELECT a.*, s.code AS service_code, s.name AS service_name, s.fee, s.processing_days,
                         c.full_name AS citizen_name, c.phone AS citizen_phone, c.citizenship_no AS citizen_ctz,
                         c.district, c.municipality, c.ward_no AS citizen_ward, c.tole, c.user_id AS citizen_user_id,
                         u.email AS citizen_email, ad.full_name AS officer_name, ad.designation AS officer_designation
                  FROM applications a
                  JOIN services s ON s.id = a.service_id
                  JOIN citizens c ON c.id = a.citizen_id
                  JOIN users u ON u.id = c.user_id
                  LEFT JOIN administrators ad ON ad.id = a.processed_by
                  WHERE a.id = ?', [$id]);
}

/** Admins see every application; citizens only their own. */
function can_access_application(array $user, array $app): bool
{
    return $user['role'] === 'admin' || (int) $user['citizen_id'] === (int) $app['citizen_id'];
}

/** The service-specific record (birth_details, death_details or recommendation_details). */
function load_details(array $app): array
{
    $table = ['BIRTH' => 'birth_details', 'DEATH' => 'death_details', 'RECOMMEND' => 'recommendation_details'][$app['service_code']] ?? null;
    if (!$table) {
        return [];
    }
    return q_one("SELECT * FROM $table WHERE application_id = ?", [$app['id']]) ?? [];
}

/** Details as label => value pairs, for display and for the certificate. */
function details_for_display(array $app, array $d): array
{
    if (!$d) {
        return [];
    }
    switch ($app['service_code']) {
        case 'BIRTH':
            return [
                'Name of child'     => $d['child_name'],
                'Gender'            => $d['gender'],
                'Date of birth'     => format_date($d['date_of_birth']),
                'Place of birth'    => $d['place_of_birth'],
                "Father's name"     => $d['father_name'],
                "Mother's name"     => $d['mother_name'],
                "Grandfather's name" => $d['grandfather_name'] ?: '-',
                'Ward no.'          => $d['ward_no'],
                'Permanent address' => $d['permanent_address'],
            ];
        case 'DEATH':
            return [
                'Name of deceased'   => $d['deceased_name'],
                'Gender'             => $d['gender'],
                'Citizenship no.'    => $d['deceased_citizenship_no'] ?: '-',
                'Age at death'       => $d['age_at_death'] . ' years',
                'Date of death'      => format_date($d['date_of_death']),
                'Place of death'     => $d['place_of_death'],
                'Cause of death'     => $d['cause_of_death'],
                'Ward no.'           => $d['ward_no'],
                'Informant relation' => $d['informant_relation'],
            ];
        case 'RECOMMEND':
            return [
                'Recommendation type' => $d['recommendation_type'],
                'Purpose'             => $d['purpose'],
                'Addressed to'        => $d['addressed_to'],
                'Details'             => $d['details'],
            ];
    }
    return [];
}

/** Document types a service asks for. */
function document_types_for(int $serviceId): array
{
    return q_all('SELECT * FROM document_types WHERE service_id = ? AND is_active = 1 ORDER BY is_required DESC, id', [$serviceId]);
}

function documents_for(int $appId): array
{
    return q_all('SELECT d.*, dt.name AS type_name, ad.full_name AS verifier
                  FROM documents d
                  LEFT JOIN document_types dt ON dt.id = d.document_type_id
                  LEFT JOIN administrators ad ON ad.id = d.verified_by
                  WHERE d.application_id = ? ORDER BY d.id', [$appId]);
}

function history_for(int $appId): array
{
    return q_all("SELECT h.*, COALESCE(ad.full_name, c.full_name) AS changed_by_name, u.role AS changed_by_role
                  FROM status_history h
                  LEFT JOIN users u ON u.id = h.changed_by
                  LEFT JOIN administrators ad ON ad.user_id = u.id
                  LEFT JOIN citizens c ON c.user_id = u.id
                  WHERE h.application_id = ? ORDER BY h.changed_at, h.id", [$appId]);
}

// =====================================================================
// Duplicate detection
// =====================================================================

/** Key for the exact event an application is about. Same key = same event. */
function duplicate_key(string $serviceCode, array $f, int $citizenId): string
{
    switch ($serviceCode) {
        case 'BIRTH':   // one birth = one child, born on one day, to one mother
            $parts = [normalize($f['child_name']), $f['date_of_birth'], normalize($f['mother_name'])];
            break;
        case 'DEATH':   // one death per person: citizenship no. when known, else name + date
            $parts = $f['deceased_citizenship_no'] !== ''
                ? ['ctz', normalize($f['deceased_citizenship_no'])]
                : [normalize($f['deceased_name']), $f['date_of_death']];
            break;
        default:        // one open request per citizen, type and purpose
            $parts = [$citizenId, normalize($f['recommendation_type']), normalize($f['purpose'])];
    }
    return sha1($serviceCode . '|' . implode('|', $parts));
}

/** An application with the same key that is still open or already approved. */
function find_active_duplicate(int $serviceId, string $key, int $excludeId = 0): ?array
{
    return q_one("SELECT id, reference_no, status FROM applications
                  WHERE service_id = ? AND duplicate_key = ? AND status <> 'rejected' AND id <> ?
                  ORDER BY id LIMIT 1", [$serviceId, $key, $excludeId]);
}

/**
 * Possible duplicates shown to the admin: exact key matches, close matches
 * on names/dates, and identical document files used in other applications.
 */
function find_possible_duplicates(array $app, array $details): array
{
    $found = [];
    $add = function (array $rows, string $reason) use (&$found) {
        foreach ($rows as $r) {
            $found[$r['id']] = $found[$r['id']] ?? $r + ['reasons' => []];
            $found[$r['id']]['reasons'][] = $reason;
        }
    };
    $select = 'SELECT a.id, a.reference_no, a.status, a.submitted_at, c.full_name AS citizen_name FROM applications a JOIN citizens c ON c.id = a.citizen_id';

    $add(q_all("$select WHERE a.duplicate_key = ? AND a.id <> ?", [$app['duplicate_key'], $app['id']]), 'Same registration details');

    if ($app['service_code'] === 'BIRTH' && $details) {
        $add(q_all("$select JOIN birth_details b ON b.application_id = a.id
                    WHERE a.id <> ? AND b.date_of_birth = ? AND (LOWER(b.child_name) = LOWER(?) OR (LOWER(b.father_name) = LOWER(?) AND LOWER(b.mother_name) = LOWER(?)))",
            [$app['id'], $details['date_of_birth'], $details['child_name'], $details['father_name'], $details['mother_name']]),
            'Same date of birth with the same child or parents');
    } elseif ($app['service_code'] === 'DEATH' && $details) {
        $add(q_all("$select JOIN death_details d ON d.application_id = a.id
                    WHERE a.id <> ? AND (LOWER(d.deceased_name) = LOWER(?) OR (d.deceased_citizenship_no IS NOT NULL AND d.deceased_citizenship_no = ?))",
            [$app['id'], $details['deceased_name'], $details['deceased_citizenship_no'] ?? '']),
            'Same deceased person (name or citizenship no.)');
    } elseif ($app['service_code'] === 'RECOMMEND' && $details) {
        $add(q_all("$select JOIN recommendation_details r ON r.application_id = a.id
                    WHERE a.id <> ? AND a.citizen_id = ? AND r.recommendation_type = ? AND ABS(DATEDIFF(a.submitted_at, ?)) <= 30",
            [$app['id'], $app['citizen_id'], $details['recommendation_type'], $app['submitted_at']]),
            'Same citizen asked for the same type within 30 days');
    }

    $add(q_all("$select WHERE a.id <> ? AND a.id IN (
                    SELECT d2.application_id FROM documents d1 JOIN documents d2 ON d2.sha256 = d1.sha256
                    WHERE d1.application_id = ? AND d2.application_id <> d1.application_id)",
        [$app['id'], $app['id']]), 'An identical document file was uploaded');

    foreach ($found as &$f) {
        $f['reasons'] = array_values(array_unique($f['reasons']));
    }
    return array_values($found);
}

// =====================================================================
// Status changes
// =====================================================================

/** Which statuses an admin may move an application to from its current status. */
function allowed_admin_transitions(string $status): array
{
    return [
        'pending'            => ['under_review', 'documents_required', 'approved', 'rejected'],
        'under_review'       => ['documents_required', 'approved', 'rejected'],
        'documents_required' => ['under_review', 'rejected'],
    ][$status] ?? [];
}

/** Changes status, writes history and notifies the citizen. Caller wraps in a transaction. */
function change_status(array $app, string $new, ?string $remarks, array $actor, array $extra = []): void
{
    $sets = ['status = ?'];
    $params = [$new];
    foreach ($extra as $col => $val) {
        $sets[] = "$col = ?";
        $params[] = $val;
    }
    $params[] = $app['id'];
    q('UPDATE applications SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    add_history((int) $app['id'], $app['status'], $new, $remarks, (int) $actor['id']);

    [$label] = status_info($new);
    $messages = [
        'under_review'       => 'Your application is now being reviewed by the municipality.',
        'documents_required' => 'Some documents need your attention. Please open the application and upload the requested documents.',
        'approved'           => 'Your application has been approved. You can now download your certificate.',
        'rejected'           => 'Your application was rejected.',
    ];
    $msg = ($messages[$new] ?? "Status changed to $label.") . ($remarks ? ' Remarks: ' . $remarks : '');
    notify((int) $app['citizen_user_id'], "{$app['service_name']} {$app['reference_no']}: $label", $msg,
        'citizen/view_application.php?id=' . $app['id']);
}

<?php
/**
 * Shared helper functions: database, output, URLs, flash messages,
 * CSRF protection, validation, notifications and status history.
 */

// =====================================================================
// Database
// =====================================================================

/** Returns the shared PDO connection (prepared statements only). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec("SET time_zone = '+05:45'"); // Nepal time
        } catch (PDOException $ex) {
            http_response_code(500);
            $detail = APP_DEBUG ? '<p style="color:#666">' . e($ex->getMessage()) . '</p>' : '';
            exit('<div style="font-family:sans-serif;max-width:640px;margin:60px auto">'
                . '<h2>Cannot connect to the database</h2>'
                . '<p>Start MySQL in the XAMPP Control Panel, import <code>database/smart_municipality.sql</code> '
                . 'and check the settings in <code>config/config.php</code>.</p>' . $detail . '</div>');
        }
    }
    return $pdo;
}

/** Runs a prepared query and returns the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_value(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

// =====================================================================
// Output and URLs
// =====================================================================

/** Escapes text for HTML output. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Web path of the project folder, e.g. "/smart_municipality" on XAMPP. */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $app = str_replace('\\', '/', realpath(__DIR__ . '/..'));
        $doc = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $base = ($doc !== '' && stripos($app, $doc) === 0) ? substr($app, strlen($doc)) : '';
        $base = rtrim($base, '/');
    }
    return $base;
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

/** Full URL including the host (used on certificates). */
function absolute_url(string $path = ''): string
{
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . url($path);
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Trimmed POST value. */
function post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/** Trimmed GET value. */
function get(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

/** Re-fills a form field after a failed submit. */
function old(string $key, string $default = ''): string
{
    return e($_POST[$key] ?? $default);
}

function selected($a, $b): string
{
    return (string) $a === (string) $b ? 'selected' : '';
}

function format_date(?string $date, bool $withTime = false): string
{
    if (!$date) {
        return '-';
    }
    return date($withTime ? 'd M Y, h:i A' : 'd M Y', strtotime($date));
}

function money($amount): string
{
    return (float) $amount > 0 ? 'Rs. ' . number_format((float) $amount, 2) : 'Free';
}

// =====================================================================
// Flash messages
// =====================================================================

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [$type, $message];
}

function render_flashes(): string
{
    $html = '';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        $icon = ['success' => 'check-circle', 'danger' => 'exclamation-octagon', 'warning' => 'exclamation-triangle', 'info' => 'info-circle'][$type] ?? 'info-circle';
        $html .= '<div class="alert alert-' . e($type) . ' alert-dismissible fade show d-flex align-items-start gap-2" role="alert">'
               . '<i class="bi bi-' . $icon . ' mt-1"></i><div>' . e($msg) . '</div>'
               . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

/** Shows a list of validation errors. */
function render_errors(array $errors): string
{
    if (!$errors) {
        return '';
    }
    $items = '';
    foreach ($errors as $err) {
        $items .= '<li>' . e($err) . '</li>';
    }
    return '<div class="alert alert-danger" role="alert"><strong>Please correct the following:</strong><ul class="mb-0 mt-1">' . $items . '</ul></div>';
}

// =====================================================================
// CSRF protection
// =====================================================================

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Stops the request if a POST has no valid CSRF token. */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        flash('danger', 'Your session form expired. Please try again.');
        $back = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($back !== '' && parse_url($back, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
            header('Location: ' . $back);
        } else {
            header('Location: ' . url('index.php'));
        }
        exit;
    }
}

// =====================================================================
// Validation
// =====================================================================

function valid_phone(string $phone): bool
{
    return (bool) preg_match('/^9[678]\d{8}$/', $phone); // Nepali mobile numbers
}

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function valid_name(string $name): bool
{
    return (bool) preg_match("/^[\p{L}][\p{L} .'-]{1,118}$/u", $name);
}

function valid_password(string $pw): bool
{
    return strlen($pw) >= 8 && preg_match('/[A-Za-z]/', $pw) && preg_match('/\d/', $pw);
}

/** Lower-cases and collapses spaces, for comparing names. */
function normalize(string $s): string
{
    return preg_replace('/\s+/', ' ', mb_strtolower(trim($s)));
}

function nepal_districts(): array
{
    return ['Achham', 'Arghakhanchi', 'Baglung', 'Baitadi', 'Bajhang', 'Bajura', 'Banke', 'Bara', 'Bardiya', 'Bhaktapur',
        'Bhojpur', 'Chitwan', 'Dadeldhura', 'Dailekh', 'Dang', 'Darchula', 'Dhading', 'Dhankuta', 'Dhanusha', 'Dolakha',
        'Dolpa', 'Doti', 'Gorkha', 'Gulmi', 'Humla', 'Ilam', 'Jajarkot', 'Jhapa', 'Jumla', 'Kailali', 'Kalikot',
        'Kanchanpur', 'Kapilvastu', 'Kaski', 'Kathmandu', 'Kavrepalanchok', 'Khotang', 'Lalitpur', 'Lamjung', 'Mahottari',
        'Makwanpur', 'Manang', 'Morang', 'Mugu', 'Mustang', 'Myagdi', 'Nawalparasi East', 'Nawalparasi West', 'Nuwakot',
        'Okhaldhunga', 'Palpa', 'Panchthar', 'Parbat', 'Parsa', 'Pyuthan', 'Ramechhap', 'Rasuwa', 'Rautahat', 'Rolpa',
        'Rukum East', 'Rukum West', 'Rupandehi', 'Salyan', 'Sankhuwasabha', 'Saptari', 'Sarlahi', 'Sindhuli',
        'Sindhupalchok', 'Siraha', 'Solukhumbu', 'Sunsari', 'Surkhet', 'Syangja', 'Tanahun', 'Taplejung', 'Terhathum',
        'Udayapur'];
}

function recommendation_types(): array
{
    return ['Permanent Residence', 'Temporary Residence', 'Relationship Verification', 'Citizenship Recommendation',
        'Income Source Verification', 'Bank Account Opening', 'Scholarship / Education', 'Unmarried Status',
        'Business Registration', 'Other'];
}

// =====================================================================
// Application status
// =====================================================================

function status_info(string $status): array
{
    return [
        'pending'            => ['Pending', 'secondary', 'hourglass-split'],
        'under_review'       => ['Under Review', 'info', 'search'],
        'documents_required' => ['Documents Required', 'warning', 'file-earmark-arrow-up'],
        'approved'           => ['Approved', 'success', 'patch-check'],
        'rejected'           => ['Rejected', 'danger', 'x-octagon'],
    ][$status] ?? [ucfirst($status), 'secondary', 'circle'];
}

function status_badge(string $status): string
{
    [$label, $color, $icon] = status_info($status);
    return '<span class="badge status-badge text-bg-' . $color . '"><i class="bi bi-' . $icon . ' me-1"></i>' . e($label) . '</span>';
}

function doc_badge(string $status): string
{
    $map = ['pending' => ['Not checked', 'secondary'], 'verified' => ['Verified', 'success'], 'rejected' => ['Rejected', 'danger']];
    [$label, $color] = $map[$status] ?? [$status, 'secondary'];
    return '<span class="badge text-bg-' . $color . '">' . e($label) . '</span>';
}

function service_icon(string $code): string
{
    return ['BIRTH' => 'person-heart', 'DEATH' => 'flower1', 'RECOMMEND' => 'file-earmark-text'][$code] ?? 'file-earmark';
}

/** Records a status change in status_history. */
function add_history(int $appId, ?string $old, string $new, ?string $remarks, ?int $userId): void
{
    q('INSERT INTO status_history (application_id, old_status, new_status, remarks, changed_by) VALUES (?,?,?,?,?)',
        [$appId, $old, $new, $remarks !== '' ? $remarks : null, $userId]);
}

/** Unique reference number such as SM-BIR-260412-7F3A. */
function generate_reference(string $serviceCode): string
{
    $prefix = 'SM-' . substr($serviceCode, 0, 3) . '-' . date('ymd') . '-';
    do {
        $ref = $prefix . strtoupper(bin2hex(random_bytes(2)));
    } while (q_value('SELECT 1 FROM applications WHERE reference_no = ?', [$ref]));
    return $ref;
}

/** Certificate number such as SMC-BIRTH-2026-000014 (based on the application id). */
function generate_certificate_no(string $serviceCode, int $appId): string
{
    return 'SMC-' . $serviceCode . '-' . date('Y') . '-' . str_pad((string) $appId, 6, '0', STR_PAD_LEFT);
}

// =====================================================================
// Notifications
// =====================================================================

function notify(int $userId, string $title, string $message, ?string $link = null): void
{
    q('INSERT INTO notifications (user_id, title, message, link) VALUES (?,?,?,?)', [$userId, $title, $message, $link]);
}

/** Sends a notification to every active administrator. */
function notify_admins(string $title, string $message, ?string $link = null): void
{
    foreach (q_all("SELECT id FROM users WHERE role = 'admin' AND is_active = 1") as $row) {
        notify((int) $row['id'], $title, $message, $link);
    }
}

function unread_count(int $userId): int
{
    return (int) q_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$userId]);
}

// =====================================================================
// Pagination
// =====================================================================

function paginate(int $total, int $perPage = 15): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page  = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    return ['page' => $page, 'pages' => $pages, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage, 'total' => $total];
}

function render_pagination(array $p): string
{
    if ($p['pages'] <= 1) {
        return '';
    }
    $params = $_GET;
    $html = '<nav aria-label="Pages"><ul class="pagination pagination-sm justify-content-end mb-0">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        $params['page'] = $i;
        $html .= '<li class="page-item' . ($i === $p['page'] ? ' active' : '') . '"><a class="page-link" href="?' . e(http_build_query($params)) . '">' . $i . '</a></li>';
    }
    return $html . '</ul></nav>';
}

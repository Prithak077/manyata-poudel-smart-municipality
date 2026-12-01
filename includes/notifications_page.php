<?php
/**
 * Notifications page, shared by citizens and admins.
 * The including file must set $role ('citizen' or 'admin').
 */
$user = require_login($role);
$uid = (int) $user['id'];

if (is_post()) {
    verify_csrf();
    $action = post('action');
    if ($action === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$uid]);
        flash('success', 'All notifications marked as read.');
        redirect("$role/notifications.php");
    }
    if ($action === 'open' || $action === 'read') {
        $n = q_one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [(int) post('id'), $uid]);
        if ($n) {
            q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$n['id']]);
            // only follow links inside this user's own area
            if ($action === 'open' && $n['link'] && preg_match('#^' . $role . '/[a-z_]+\.php(\?[\w=&]*)?$#', $n['link'])) {
                redirect($n['link']);
            }
        }
        redirect("$role/notifications.php");
    }
    if ($action === 'clear_read') {
        q('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$uid]);
        flash('success', 'Read notifications deleted.');
        redirect("$role/notifications.php");
    }
}

$p = paginate((int) q_value('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$uid]), 15);
$rows = q_all("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT {$p['limit']} OFFSET {$p['offset']}", [$uid]);

$pageTitle = 'Notifications';
$layout = 'app';
$active = 'notifications';
require __DIR__ . '/header.php';
?>
<div class="page-head">
    <div><h1>Notifications</h1><p class="sub"><?= $unread ?> unread of <?= $p['total'] ?></p></div>
    <div class="d-flex gap-2">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all">
            <button class="btn btn-outline-primary btn-sm" <?= $unread ? '' : 'disabled' ?>><i class="bi bi-check2-all me-1"></i>Mark all as read</button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_read">
            <button class="btn btn-outline-danger btn-sm" data-confirm="Delete all read notifications?"><i class="bi bi-trash me-1"></i>Delete read</button></form>
    </div>
</div>
<div class="card">
    <div class="list-group list-group-flush">
        <?php foreach ($rows as $n): ?>
            <div class="list-group-item notif-item <?= $n['is_read'] ? '' : 'unread' ?> d-flex flex-wrap gap-3 align-items-start py-3">
                <div class="doc-icon"><i class="bi bi-<?= $n['is_read'] ? 'envelope-open' : 'envelope' ?>"></i></div>
                <div class="flex-grow-1" style="min-width:220px">
                    <div class="fw-semibold"><?= e($n['title']) ?></div>
                    <div class="small"><?= e($n['message']) ?></div>
                    <div class="small text-muted mt-1"><?= format_date($n['created_at'], true) ?></div>
                </div>
                <div class="d-flex gap-2">
                    <?php if ($n['link']): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="open"><input type="hidden" name="id" value="<?= $n['id'] ?>">
                            <button class="btn btn-sm btn-primary">Open</button></form>
                    <?php endif; ?>
                    <?php if (!$n['is_read']): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?= $n['id'] ?>">
                            <button class="btn btn-sm btn-outline-secondary">Mark read</button></form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$rows): ?><div class="empty-state"><i class="bi bi-bell-slash"></i>You have no notifications.</div><?php endif; ?>
    </div>
    <?php if ($p['pages'] > 1): ?><div class="card-footer bg-white"><?= render_pagination($p) ?></div><?php endif; ?>
</div>
<?php require __DIR__ . '/footer.php'; ?>

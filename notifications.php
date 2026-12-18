<?php
require_once 'config.php';
$user = require_login($pdo);
$pageTitle = 'Notifications';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'read_all') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        set_flash('success', 'All notifications marked as read.');
    } elseif (($_POST['action'] ?? '') === 'read_one' && ctype_digit($_POST['notification_id'] ?? '')) {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([(int)$_POST['notification_id'], $user['id']]);
        set_flash('success', 'Notification marked as read.');
    }
    redirect('notifications.php');
}
$stmt = $pdo->prepare('SELECT id, title, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC');
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();
require 'partials_header.php';
?>
<section class="content-card">
    <div class="section-heading"><div><p class="eyebrow">STAY UPDATED</p><h1>Notification Centre</h1></div>
    <?php if ($notifications): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="read_all"><button class="btn btn-light" type="submit">Mark all as read</button></form><?php endif; ?>
    </div>
    <?php show_flash(); ?>
    <?php if (!$notifications): ?><div class="empty-state">You don't have any notifications yet.</div>
    <?php else: foreach ($notifications as $notification): ?>
        <article class="notification <?= $notification['is_read'] ? 'read' : 'unread' ?>">
            <div class="notification-dot"></div>
            <div class="notification-body"><strong><?= e($notification['title']) ?></strong><p><?= e($notification['message']) ?></p><small><?= e(date('d M Y, g:i A', strtotime($notification['created_at']))) ?></small></div>
            <?php if (!$notification['is_read']): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="read_one"><input type="hidden" name="notification_id" value="<?= (int)$notification['id'] ?>"><button class="text-button" type="submit">Mark read</button></form><?php endif; ?>
        </article>
    <?php endforeach; endif; ?>
</section>
<?php require 'partials_footer.php'; ?>

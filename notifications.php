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

<link rel="stylesheet" href="styles/notifications.css">

<style>

/* =========================
   NOTIFICATIONS
========================= */
.content-card {
  position: static;
  width: 100%;
  max-width: 780px;
  margin: 24px auto 0;
  padding: 24px 28px;
}

.notifications-list {
  max-width: 780px;
  width: 100%;
  margin: 16px auto 0;
  background: #fff;
  border: 1px solid var(--line, #ece2e7);
  border-radius: 12px;
  overflow: hidden;
}

.notification {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 12px;
  width: 100%;
  box-sizing: border-box;
  border-bottom: 1px solid var(--line, #ece2e7);
}

.notification:last-child {
  border-bottom: none;
}

.notification-dot {
  width: 8px;
  height: 8px;
  margin-top: 6px;
  flex: none;
  background: var(--pink, #e11d74);
  border-radius: 50%;
}

.notification.read .notification-dot {
  background: #d9cbd2;
}

.notification-body {
  flex: 1;
  min-width: 0; 
}

.notification-body p {
  margin: 2px 0 4px;
  color: #806b76;
  font-size: 13.5px;
  line-height: 1.45;
}

.notification-body small {
  color: #a58b98;
  font-size: 11px;
}

.notification-action {
  flex: none;
  white-space: nowrap;
  font-size: 12px;
}

.notification.read {
  opacity: 0.72;
}

@media (max-width: 700px) {
  .content-card {
    max-width: 100%;
    margin: 16px auto 0;
    padding: 18px;
  }

  .notification {
    gap: 8px;
    padding: 9px 4px;
  }
}

</style>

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

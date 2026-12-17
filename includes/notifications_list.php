<?php
/**
 * CampusHire — Shared Notifications List (Hardening Item 4)
 * Rendered by {role}/notifications.php after POST handling.
 * Expects: $notifications (list), $notificationsAction (form action URL).
 */
?>

<?php if (empty($notifications)): ?>
    <div class="card p-6 text-center">
        <p class="text-muted mb-0">No notifications yet. You'll be notified here when something happens with your placement activity.</p>
    </div>
<?php else: ?>
    <div class="card p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="heading-sm">Notifications</h2>
            <?php if (count(array_filter($notifications, fn($n) => !$n['is_read'])) > 0): ?>
                <form method="POST" action="<?= e($notificationsAction) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="mark_all_read">
                    <button type="submit" class="btn btn-ghost btn-sm">Mark All as Read</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="activity-feed">
            <?php foreach ($notifications as $n): ?>
                <div class="card p-4 mb-3" style="<?= $n['is_read'] ? 'opacity:0.65;' : 'border-left:3px solid var(--color-secondary);'; ?>">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="body-sm font-semibold mb-1">
                                <?= $n['is_read'] ? '' : '<span class="badge badge-info mr-2" style="font-size:0.7rem;">NEW</span>' ?>
                                <?= e($n['title']) ?>
                            </p>
                            <p class="body-sm text-muted mb-1"><?= e($n['message']) ?></p>
                            <p class="body-sm text-muted mb-0" style="font-size:0.75rem;"><?= e(format_datetime($n['created_at'])) ?></p>
                        </div>
                        <div class="flex flex-col items-end gap-2">
                            <span class="badge <?= $n['type'] === 'success' ? 'badge-success' : ($n['type'] === 'danger' ? 'badge-danger' : ($n['type'] === 'warning' ? 'badge-warning' : 'badge-info')) ?>">
                                <?= e(ucfirst($n['type'])) ?>
                            </span>
                            <div class="flex gap-2">
                                <?php if (!empty($n['link'])): ?>
                                    <a href="<?= url($n['link']) ?>" class="btn btn-ghost btn-sm">View</a>
                                <?php endif; ?>
                                <?php if (!$n['is_read']): ?>
                                    <form method="POST" action="<?= e($notificationsAction) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="form" value="mark_read">
                                        <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">Mark Read</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

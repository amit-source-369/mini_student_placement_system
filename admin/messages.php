<?php
/**
 * CampusHire — Admin Contact Message Inbox (Phase 6)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../controllers/AdminController.php';

require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        redirect_with_message('admin/messages.php', 'danger', 'Security token mismatch. Please try again.');
    }
    if (($_POST['form'] ?? '') === 'message_status') {
        $r = AdminController::setMessageStatus((int)($_POST['message_id'] ?? 0), $_POST['status'] ?? '');
        redirect_with_message('admin/messages.php', $r['ok'] ? 'success' : 'danger',
            $r['ok'] ? 'Message status updated.' : ($r['errors'][0] ?? 'Action failed.'));
    }
    redirect('admin/messages.php');
}

$messages = AdminController::listMessages();

$pageTitle = 'Inquiries';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Inquiries</h1>
                <p class="page-subtitle">Messages from the public landing page contact form.</p>
            </div>
        </div>

        <?= render_flash_messages() ?>

        <?php if (empty($messages)): ?>
            <div class="card p-6 text-center"><p class="text-muted">No messages yet.</p></div>
        <?php else: ?>
            <?php foreach ($messages as $m): ?>
                <div class="card p-6 mb-4">
                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div>
                            <h2 class="heading-sm"><?= e($m['subject']) ?></h2>
                            <p class="body-sm text-muted mt-1">
                                From <strong><?= e($m['name']) ?></strong> &lt;<?= e($m['email']) ?>&gt; · <?= e(format_datetime($m['created_at'])) ?>
                            </p>
                        </div>
                        <span class="badge <?= $m['status'] === 'unread' ? 'badge-warning' : ($m['status'] === 'replied' ? 'badge-success' : 'badge-neutral') ?>">
                            <?= e(ucfirst($m['status'])) ?>
                        </span>
                    </div>

                    <p class="mt-3" style="white-space:pre-wrap;"><?= e($m['message']) ?></p>

                    <div class="flex gap-2 mt-4 pt-4" style="border-top:1px solid var(--color-outline-variant);">
                        <?php if ($m['status'] === 'unread'): ?>
                            <form method="POST" action="<?= url('admin/messages.php') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="form" value="message_status">
                                <input type="hidden" name="message_id" value="<?= (int)$m['id'] ?>">
                                <input type="hidden" name="status" value="read">
                                <button type="submit" class="btn btn-secondary btn-sm">Mark as Read</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($m['status'] !== 'replied'): ?>
                            <form method="POST" action="<?= url('admin/messages.php') ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="form" value="message_status">
                                <input type="hidden" name="message_id" value="<?= (int)$m['id'] ?>">
                                <input type="hidden" name="status" value="replied">
                                <button type="submit" class="btn btn-primary btn-sm">Mark as Replied</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

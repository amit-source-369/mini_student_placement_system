<?php
/**
 * CampusHire — Shared Account Settings Form (Hardening Item 2)
 * Rendered by student/settings.php, company/settings.php, admin/settings.php.
 * The page must have handled the POST before including this partial.
 * Expected: $settingsAction (form action URL), $user (current_user()).
 */
?>

<div class="card p-6">
    <h2 class="heading-sm mb-4">Account Settings</h2>

    <form method="POST" action="<?= e($settingsAction) ?>" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="change_password">

        <fieldset class="form-fieldset">
            <legend class="form-fieldset-legend">Change Password</legend>

            <div class="form-group">
                <label for="current_password" class="form-label">Current Password <span class="text-error">*</span></label>
                <input type="password" id="current_password" name="current_password" class="form-control" required
                       autocomplete="current-password">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="new_password" class="form-label">New Password <span class="text-error">*</span></label>
                    <input type="password" id="new_password" name="new_password" class="form-control" required
                           autocomplete="new-password" placeholder="Min 8 characters">
                </div>
                <div class="form-group">
                    <label for="confirm_password" class="form-label">Confirm New Password <span class="text-error">*</span></label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" required
                           autocomplete="new-password">
                </div>
            </div>
        </fieldset>

        <button type="submit" class="btn btn-primary">Update Password</button>
        <p class="body-sm text-muted mt-2 mb-0">
            Signed in as <strong><?= e($user['email'] ?? '') ?></strong>. Passwords are stored only as BCrypt hashes.
        </p>
    </form>
</div>

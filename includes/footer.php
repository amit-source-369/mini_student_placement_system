<?php
/**
 * CampusHire — College Student Placement Management System
 * Shared Footer Partial
 */
?>
    <footer class="app-footer">
        <div class="container flex flex-col md:flex-row items-center justify-between gap-4">
            <div>
                <p class="body-sm text-muted">
                    &copy; <?= date('Y') ?> <strong><?= e(APP_NAME) ?></strong>. <?= e(APP_TAGLINE) ?>.
                </p>
                <p class="body-sm text-muted">
                    Strict adherence to institutional placement norms & verified recruiting lifecycle.
                </p>
            </div>
            <div class="flex items-center gap-4">
                <a href="<?= url('index.php#about') ?>" class="body-sm text-muted hover:text-primary">About</a>
                <a href="<?= url('index.php#how-it-works') ?>" class="body-sm text-muted hover:text-primary">Guidelines</a>
                <a href="<?= url('index.php#contact') ?>" class="body-sm text-muted hover:text-primary">Help & Support</a>
                <a href="<?= url('privacy.php') ?>" class="body-sm text-muted hover:text-primary">Privacy</a>
                <a href="<?= url('terms.php') ?>" class="body-sm text-muted hover:text-primary">Terms</a>
            </div>
        </div>
    </footer>

    <!-- Global Application JS -->
    <script src="<?= url('assets/js/app.js') ?>"></script>

    <?php if (!empty($extraJs)): ?>
        <?php foreach ($extraJs as $js): ?>
            <script src="<?= url($js) ?>"></script>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>

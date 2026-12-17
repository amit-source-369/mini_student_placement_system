<?php
/**
 * CampusHire — Terms of Use (project informational page)
 * Plain-language usage expectations for the placement platform.
 * No legal claims — this is a college project, not legal advice.
 */

require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Terms';
require_once __DIR__ . '/includes/header.php';
?>

<div class="landing-section" style="max-width:820px;">
    <div class="landing-section__head" style="text-align:left;">
        <h1 class="landing-section__title">Terms of Use</h1>
        <p class="landing-section__sub">Project informational page — CampusHire college placement platform.</p>
    </div>

    <div class="card p-6">
        <h2 class="heading-sm">1. Purpose</h2>
        <p class="body-sm text-muted">CampusHire is provided by the institution's Placement Cell to manage campus placement activity: drives, applications, interviews, and placements. Use the platform for placement activities only.</p>

        <h2 class="heading-sm mt-4">2. Accounts</h2>
        <p class="body-sm text-muted">
            Provide accurate information when registering. Students and companies register through the public forms;
            admin accounts are provisioned by the institution. Keep your password confidential and use a unique password.
            The Placement Cell may deactivate accounts that misuse the platform.
        </p>

        <h2 class="heading-sm mt-4">3. Placement rules</h2>
        <ul class="body-sm text-muted" style="line-height:1.8;">
            <li>You may apply only to drives you are eligible for; eligibility is evaluated server-side.</li>
            <li>One application per student per drive.</li>
            <li>Accepting an official placement offer freezes new applications, per institutional placement policy.</li>
            <li>Companies post drives only after Placement Cell verification (approval).</li>
        </ul>

        <h2 class="heading-sm mt-4">4. Content you upload</h2>
        <p class="body-sm text-muted">Upload only your own documents (resume, photo) or your company's branding. Do not upload harmful, misleading, or irrelevant files — uploads are validated and monitored.</p>

        <h2 class="heading-sm mt-4">5. No warranty</h2>
        <p class="body-sm text-muted">The platform is provided as-is for institutional use. These terms describe expected usage; they are not a legal contract and make no legal claims.</p>

        <a href="<?= url('index.php') ?>" class="btn btn-secondary mt-4">&larr; Back to Home</a>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

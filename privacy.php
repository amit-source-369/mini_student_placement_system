<?php
/**
 * CampusHire — Privacy Notice (project informational page)
 * Plain-language summary of what this local institutional platform stores.
 * No legal claims — this is a college project, not legal advice.
 */

require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Privacy';
require_once __DIR__ . '/includes/header.php';
?>

<div class="landing-section" style="max-width:820px;">
    <div class="landing-section__head" style="text-align:left;">
        <h1 class="landing-section__title">Privacy Notice</h1>
        <p class="landing-section__sub">Project informational page — CampusHire college placement platform.</p>
    </div>

    <div class="card p-6">
        <h2 class="heading-sm">What this platform stores</h2>
        <p class="body-sm text-muted">CampusHire stores only what it needs to run the placement process:</p>
        <ul class="body-sm text-muted" style="line-height:1.8;">
            <li><strong>Account data</strong> — email and a BCrypt password hash (passwords are never stored in readable form).</li>
            <li><strong>Student profiles</strong> — academic details (department, degree, batch, CGPA, percentages, backlogs), contact details you enter, skills, and your uploaded resume PDF / profile photo.</li>
            <li><strong>Company profiles</strong> — company name, industry, website, location, contact person details, and your uploaded logo.</li>
            <li><strong>Placement activity</strong> — drives, applications, interview records, offers, and placement records needed to track the pipeline.</li>
            <li><strong>Contact messages</strong> — what visitors submit through the public contact form.</li>
        </ul>

        <h2 class="heading-sm mt-4">Who can see your data</h2>
        <p class="body-sm text-muted">
            Access is role-based. Students see only their own records; companies see only the applicants on their own drives;
            the Placement Cell (admin) has institutional oversight. Password reset links are single-use and expire after 60 minutes.
        </p>

        <h2 class="heading-sm mt-4">Uploads</h2>
        <p class="body-sm text-muted">
            Uploaded files are validated server-side (content-type sniffing, size limits) and stored with random filenames.
            Uploaded content is never executed by the platform.
        </p>

        <h2 class="heading-sm mt-4">This is a college project</h2>
        <p class="body-sm text-muted">
            CampusHire is an educational placement-management system. This notice describes how the application handles data
            within the institution's own deployment; it is not a legal document and makes no legal claims.
        </p>

        <a href="<?= url('index.php') ?>" class="btn btn-secondary mt-4">&larr; Back to Home</a>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

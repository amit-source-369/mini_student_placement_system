<?php
/**
 * CampusHire — College Student Placement Management System
 * Public Landing Page (Phase 3, redesigned structure)
 *
 * Institutional entry point per PRD §11: brand, positioning, stats,
 * how-it-works, featured drives, role CTAs, contact form, footer.
 * The contact form persists to `contact_messages` (status 'unread').
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/controllers/ContactController.php';

$contactResult = null;

// Handle public contact form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'contact') {
    if (!verify_csrf_token()) {
        $contactResult = ['ok' => false, 'errors' => ['Security token mismatch. Please try again.']];
    } else {
        $contactResult = ContactController::submit($_POST);
        if ($contactResult['ok']) {
            set_flash('success', 'Thank you! Your message has been sent to the Placement Cell. We will get back to you soon.');
            redirect('index.php#contact');
        }
    }
}

$db = get_db();

// ── Landing statistics ──
$statStudents   = (int)$db->query('SELECT COUNT(*) FROM students')->fetchColumn();
$statCompanies  = (int)$db->query("SELECT COUNT(*) FROM companies WHERE approval_status = 'approved'")->fetchColumn();
$statDrives     = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE status = 'active'")->fetchColumn();
$statApplications = (int)$db->query('SELECT COUNT(*) FROM applications')->fetchColumn();

// ── Featured drives: latest published drives from approved companies ──
$featuredStmt = $db->query(
    "SELECT j.id, j.title, j.job_type, j.location, j.salary_package, j.deadline,
            c.name AS company_name, c.logo_path
       FROM jobs j
       JOIN companies c ON c.id = j.company_id
      WHERE j.status = 'active' AND c.approval_status = 'approved'
      ORDER BY j.deadline ASC
      LIMIT 3"
);
$featuredDrives = $featuredStmt->fetchAll();

$pageTitle = 'Home';
$extraCss  = ['assets/css/landing.css?v=3'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="landing">

<!-- ═══════════ HERO ═══════════ -->
<section class="lp-hero">
    <div class="lp-container">

        <div class="lp-hero__copy">
            <span class="lp-hero__eyebrow">🎓 College Placement Portal</span>
            <h1 class="lp-hero__title">
                Connecting talent with <em>opportunity</em>, on campus.
            </h1>
            <p class="lp-hero__sub">
                <?= e(APP_NAME) ?> unites students, recruiters, and the Placement Cell in one
                institutional platform — from drive discovery and eligibility verification
                to interviews and placement outcomes.
            </p>

            <div class="lp-hero__actions">
                <?php if (is_logged_in()): ?>
                    <a href="<?= url(get_role_dashboard_url()) ?>" class="btn-hero-primary">
                        Go to My Dashboard
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                    </a>
                <?php else: ?>
                    <a href="<?= url('register-student.php') ?>" class="btn-hero-primary">
                        Register as Student
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                    </a>
                    <a href="<?= url('register-company.php') ?>" class="btn-hero-ghost">Register as Recruiter</a>
                    <a href="<?= url('login.php') ?>" class="btn-hero-ghost">Sign In</a>
                <?php endif; ?>
            </div>

            <div class="lp-hero__trust">
                <span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    Server-side eligibility checks
                </span>
                <span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    Verified companies only
                </span>
                <span>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    Real-time pipeline tracking
                </span>
            </div>
        </div>

        <!-- Visual: pipeline preview card -->
        <div class="lp-hero__visual">
            <div class="lp-pipeline-card">
                <div class="lp-pipeline-card__head">
                    <span class="lp-pipeline-card__title">Placement Pipeline</span>
                    <span class="lp-pipeline-card__live">Live</span>
                </div>

                <div class="lp-stage lp-stage--done">
                    <span class="lp-stage__dot">✓</span>
                    <span class="lp-stage__label">Applied</span>
                    <span class="lp-stage__meta">SDE-1 @ TechCorp</span>
                </div>
                <div class="lp-stage lp-stage--done">
                    <span class="lp-stage__dot">✓</span>
                    <span class="lp-stage__label">OA Round</span>
                    <span class="lp-stage__meta">Cleared</span>
                </div>
                <div class="lp-stage lp-stage--active">
                    <span class="lp-stage__dot">3</span>
                    <span class="lp-stage__label">Technical Interview</span>
                    <span class="lp-stage__meta">Fri, 2:00 PM</span>
                </div>
                <div class="lp-stage">
                    <span class="lp-stage__dot">4</span>
                    <span class="lp-stage__label">HR Round</span>
                    <span class="lp-stage__meta">Upcoming</span>
                </div>
                <div class="lp-stage">
                    <span class="lp-stage__dot">5</span>
                    <span class="lp-stage__label">Placed</span>
                    <span class="lp-stage__meta">—</span>
                </div>
            </div>

            <span class="lp-chip lp-chip--drive">
                📢 <span><strong>8 vacancies</strong> · SDE-1 drive open</span>
            </span>
            <span class="lp-chip lp-chip--placed">
                🎉 <span><strong>Offer accepted</strong> — applications frozen per policy</span>
            </span>
        </div>

    </div>
</section>

<!-- ═══════════ STATS BAND (overlaps hero) ═══════════ -->
<div class="lp-container lp-stats-band" id="about">
    <div class="lp-stats">
        <div class="lp-stat">
            <div class="lp-stat__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
            </div>
            <div class="lp-stat__value"><?= $statStudents ?></div>
            <div class="lp-stat__label">Registered Students</div>
        </div>
        <div class="lp-stat">
            <div class="lp-stat__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
            </div>
            <div class="lp-stat__value"><?= $statCompanies ?></div>
            <div class="lp-stat__label">Approved Companies</div>
        </div>
        <div class="lp-stat">
            <div class="lp-stat__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
            </div>
            <div class="lp-stat__value"><?= $statDrives ?></div>
            <div class="lp-stat__label">Active Placement Drives</div>
        </div>
        <div class="lp-stat">
            <div class="lp-stat__icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
            </div>
            <div class="lp-stat__value"><?= $statApplications ?></div>
            <div class="lp-stat__label">Applications Submitted</div>
        </div>
    </div>
</div>

<!-- ═══════════ HOW IT WORKS ═══════════ -->
<section class="lp-section lp-section--tint" id="how-it-works" style="margin-top: var(--space-2xl);">
    <div class="lp-container">
        <div class="lp-head">
            <span class="lp-eyebrow">How it works</span>
            <h2 class="lp-title">From registration to placement, in four steps</h2>
            <p class="lp-sub">A guided pipeline for every role — no spreadsheets, no disconnected messages, no guessing where you stand.</p>
        </div>

        <div class="lp-steps">
            <div class="lp-step">
                <div class="lp-step__num">1</div>
                <h3 class="lp-step__title">Register &amp; Profile</h3>
                <p class="lp-step__text">Students build academic profiles with resumes; recruiters register and get verified by the Placement Cell before posting.</p>
            </div>
            <div class="lp-step">
                <div class="lp-step__num">2</div>
                <h3 class="lp-step__title">Discover Drives</h3>
                <p class="lp-step__text">Approved companies publish drives with transparent eligibility — CGPA, branch, batch, and backlogs — checked automatically.</p>
            </div>
            <div class="lp-step">
                <div class="lp-step__num">3</div>
                <h3 class="lp-step__title">Apply &amp; Interview</h3>
                <p class="lp-step__text">Students apply to eligible drives and follow every round — assessments, technical, HR — on a live pipeline.</p>
            </div>
            <div class="lp-step">
                <div class="lp-step__num">4</div>
                <h3 class="lp-step__title">Get Placed</h3>
                <p class="lp-step__text">Offers are confirmed institutionally. Accepting an offer freezes new applications, per placement policy.</p>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════ FEATURED DRIVES ═══════════ -->
<section class="lp-section" id="companies">
    <div class="lp-container">
        <div class="lp-head">
            <span class="lp-eyebrow">Companies &amp; drives</span>
            <h2 class="lp-title">Latest placement drives</h2>
            <p class="lp-sub">Recently published opportunities from Placement-Cell-approved recruiters.</p>
        </div>

        <?php if (empty($featuredDrives)): ?>
            <div class="alert alert-info" role="alert">No active placement drives right now. Check back soon!</div>
        <?php else: ?>
            <div class="lp-drives">
                <?php foreach ($featuredDrives as $drive): ?>
                    <article class="lp-drive">
                        <div class="lp-drive__top">
                            <span class="lp-drive__avatar">
                                <?php if (!empty($drive['logo_path']) && is_file(ROOT_DIR . '/' . $drive['logo_path'])): ?>
                                    <img src="<?= url($drive['logo_path']) ?>" alt="">
                                <?php else: ?>
                                    <?= e(mb_strtoupper(mb_substr($drive['company_name'], 0, 1))) ?>
                                <?php endif; ?>
                            </span>
                            <span class="lp-drive__company"><?= e($drive['company_name']) ?></span>
                        </div>

                        <h3 class="lp-drive__title"><?= e($drive['title']) ?></h3>

                        <span class="lp-drive__package">💰 <?= e($drive['salary_package']) ?></span>

                        <div class="lp-drive__meta">
                            <span>📍 <?= e($drive['location']) ?></span>
                            <span>💼 <?= e(ucwords(str_replace('_', ' ', $drive['job_type']))) ?></span>
                            <span><?= deadline_urgency_badge($drive['deadline']) ?: ('⏳ Apply by ' . e(format_date($drive['deadline']))) ?></span>
                        </div>

                        <div class="lp-drive__foot">
                            <?php if (is_logged_in() && current_user_role() === 'student'): ?>
                                <a href="<?= url('student/job-details.php?id=' . (int)$drive['id']) ?>" class="btn btn-secondary btn-sm">View Details</a>
                            <?php elseif (!is_logged_in()): ?>
                                <a href="<?= url('login.php') ?>" class="btn btn-ghost btn-sm">Sign in to apply</a>
                            <?php endif; ?>
                            <span class="body-sm text-muted">Open for applications</span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ═══════════ ROLE CTAs ═══════════ -->
<section class="lp-section lp-section--tint">
    <div class="lp-container">
        <div class="lp-head">
            <span class="lp-eyebrow">Built for your role</span>
            <h2 class="lp-title">One platform, two journeys</h2>
        </div>

        <div class="lp-roles">
            <div class="lp-role lp-role--student">
                <div class="lp-role__icon">🎓</div>
                <h3 class="lp-role__title">For Students</h3>
                <p class="lp-role__text">Discover eligible drives, maintain your placement profile, and follow every application from submission to offer in real time.</p>
                <ul class="lp-role__list">
                    <li><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Automatic eligibility checking</li>
                    <li><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Five-stage application pipeline</li>
                    <li><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Interview schedules &amp; offer tracking</li>
                </ul>
                <a href="<?= url('register-student.php') ?>" class="lp-role__btn">
                    Create Student Account
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                </a>
            </div>

            <div class="lp-role lp-role--company">
                <div class="lp-role__icon">🏢</div>
                <h3 class="lp-role__title">For Recruiters</h3>
                <p class="lp-role__text">Register your company, publish drives after Placement Cell verification, and manage applicants and interviews from one workspace.</p>
                <ul class="lp-role__list">
                    <li><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Verified recruiter workspace</li>
                    <li><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Applicant funnel with resume access</li>
                    <li><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Interview scheduling &amp; offer management</li>
                </ul>
                <a href="<?= url('register-company.php') ?>" class="lp-role__btn">
                    Register Your Company
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════ CONTACT ═══════════ -->
<section class="lp-section" id="contact">
    <div class="lp-container">
        <div class="lp-head">
            <span class="lp-eyebrow">Contact</span>
            <h2 class="lp-title">Contact the Placement Cell</h2>
            <p class="lp-sub">Questions about drives, eligibility, or partnerships? Send us a message — we respond to the email you provide.</p>
        </div>

        <div class="lp-contact">
            <div class="lp-contact__info">
                <h3>Placement Cell Office</h3>
                <div class="lp-contact__row">
                    <span class="lp-contact__row-icon">🕒</span>
                    <span>Monday – Friday<br>09:30 – 17:30 IST</span>
                </div>
                <div class="lp-contact__row">
                    <span class="lp-contact__row-icon">🎯</span>
                    <span>Drive scheduling, eligibility queries, and student placement support</span>
                </div>
                <div class="lp-contact__row">
                    <span class="lp-contact__row-icon">🤝</span>
                    <span>Recruiters: partnership and drive-posting questions welcome</span>
                </div>
                <div class="lp-contact__row">
                    <span class="lp-contact__row-icon">✅</span>
                    <span>Every message is tracked in the Placement Cell inbox until resolved</span>
                </div>
            </div>

            <div class="lp-contact__form">
                <?= render_flash_messages() ?>

                <?php if (!empty($contactResult['errors'])): ?>
                    <div class="alert alert-danger" role="alert"><?= e(implode(' ', $contactResult['errors'])) ?></div>
                <?php endif; ?>

                <form method="POST" action="<?= url('index.php') ?>#contact" class="auth-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="form" value="contact">

                    <div class="form-row">
                        <div class="form-group">
                            <label for="c_name" class="form-label">Your Name <span class="text-error">*</span></label>
                            <input type="text" id="c_name" name="name" class="form-control" required
                                   placeholder="Full name"
                                   value="<?= e($_POST['name'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="c_email" class="form-label">Email Address <span class="text-error">*</span></label>
                            <input type="email" id="c_email" name="email" class="form-control" required
                                   placeholder="you@example.com"
                                   value="<?= e($_POST['email'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="c_subject" class="form-label">Subject <span class="text-error">*</span></label>
                        <input type="text" id="c_subject" name="subject" class="form-control" required
                               placeholder="e.g. Placement drive partnership inquiry"
                               value="<?= e($_POST['subject'] ?? '') ?>">
                    </div>

                    <div class="form-group">
                        <label for="c_message" class="form-label">Message <span class="text-error">*</span></label>
                        <textarea id="c_message" name="message" class="form-control" rows="5" required
                                  placeholder="How can the Placement Cell help you? (min. 10 characters)"><?= e($_POST['message'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">Send Message</button>
                </form>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════ FOOTER ═══════════ -->
<footer class="lp-footer">
    <div class="lp-container">
        <div class="lp-footer__grid">
            <div>
                <div class="lp-footer__brand">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 10v6M2 10l10-5 10 5-10 5z"></path>
                        <path d="M6 12v5c3 3 9 3 12 0v-5"></path>
                    </svg>
                    <?= e(APP_NAME) ?>
                </div>
                <p class="lp-footer__tag">
                    <?= e(APP_TAGLINE) ?>. One platform for students, recruiters, and the Placement Cell —
                    from drive discovery to confirmed placements.
                </p>
            </div>

            <div>
                <h4 class="lp-footer__heading">Platform</h4>
                <ul class="lp-footer__links">
                    <li><a href="<?= url('index.php#about') ?>">About</a></li>
                    <li><a href="<?= url('index.php#how-it-works') ?>">How It Works</a></li>
                    <li><a href="<?= url('index.php#companies') ?>">Companies</a></li>
                    <li><a href="<?= url('index.php#contact') ?>">Contact</a></li>
                </ul>
            </div>

            <div>
                <h4 class="lp-footer__heading">Get Started</h4>
                <ul class="lp-footer__links">
                    <li><a href="<?= url('register-student.php') ?>">Student Registration</a></li>
                    <li><a href="<?= url('register-company.php') ?>">Company Registration</a></li>
                    <li><a href="<?= url('login.php') ?>">Sign In</a></li>
                </ul>
            </div>
        </div>

        <div class="lp-footer__bottom">
            <span>&copy; <?= date('Y') ?> <?= e(APP_NAME) ?>. Institutional placement platform.</span>
            <span>
                <a href="<?= url('privacy.php') ?>">Privacy</a>
                <a href="<?= url('terms.php') ?>">Terms</a>
            </span>
        </div>
    </div>
</footer>

</div><!-- /.landing -->

<?php require_once __DIR__ . '/includes/footer.php'; ?>

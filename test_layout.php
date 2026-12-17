<?php
/**
 * CampusHire — Design System & Layout Verification Page
 * Verifies design tokens, typography, components, navbar, sidebar, and 5-stage stepper.
 */

$pageTitle = 'Design System & Layout Verification';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/stepper.php';

// Simulate a logged-in student or recruiter for sidebar demonstration if query param set
$simulateRole = $_GET['role'] ?? 'student';
if (in_array($simulateRole, ['student', 'admin', 'company'])) {
    $_SESSION['user'] = [
        'id' => 999,
        'role_id' => 2,
        'role' => $simulateRole,
        'email' => "demo.{$simulateRole}@campushire.edu",
        'name' => 'Demo ' . ucfirst($simulateRole)
    ];
}
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="app-main">
        <div class="mb-6 flex flex-col md:flex-row items-start md:items-center justify-between gap-4">
            <div>
                <h1 class="headline-xl">Design System & Layout Verification</h1>
                <p class="body-md text-muted mt-1">
                    Verifying DESIGN.md tokens, institutional cobalt color (#00288E), typography hierarchy, and shared partials.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="?role=student" class="btn btn-sm <?= ($simulateRole === 'student') ? 'btn-primary' : 'btn-secondary' ?>">Student Role</a>
                <a href="?role=company" class="btn btn-sm <?= ($simulateRole === 'company') ? 'btn-primary' : 'btn-secondary' ?>">Company Role</a>
                <a href="?role=admin" class="btn btn-sm <?= ($simulateRole === 'admin') ? 'btn-primary' : 'btn-secondary' ?>">Admin Role</a>
            </div>
        </div>

        <!-- 1. KPI Metric Cards (Tabular Numerics) -->
        <h2 class="headline-md mb-4">1. Dashboard Metric Cards</h2>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="metric-card">
                <div class="metric-label">Active Drives</div>
                <div class="metric-value">14</div>
                <div class="metric-helper text-muted">2 closing this week</div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Applications</div>
                <div class="metric-value">48</div>
                <div class="metric-helper text-muted">Across 8 companies</div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Interviews Scheduled</div>
                <div class="metric-value">06</div>
                <div class="metric-helper text-muted">Next round in 2 days</div>
            </div>
            <div class="metric-card">
                <div class="metric-label">Confirmed CTC</div>
                <div class="metric-value">₹ 14.5 LPA</div>
                <div class="metric-helper text-muted">Highest verified offer</div>
            </div>
        </div>

        <!-- 2. Application Pipeline Stepper (DESIGN.md) -->
        <h2 class="headline-md mb-4">2. Application Pipeline Stepper (Domain-Specific)</h2>
        <div class="card mb-6">
            <div class="card-header">
                <div>
                    <h3 class="font-semibold body-lg">Associate Software Engineer — TechCorp Solutions</h3>
                    <p class="body-sm text-muted">Applied on 08 Sep 2026 &bull; Roll: CS2022001</p>
                </div>
                <span class="badge badge-success">Shortlisted</span>
            </div>

            <!-- Pipeline Stepper in Technical Interview Stage -->
            <?= render_pipeline_stepper('technical_interview', 'in_progress') ?>

            <div class="card-footer flex items-center justify-between">
                <span class="body-sm text-muted">Current Step: Technical Round 1 with Lead Architect</span>
                <button type="button" class="btn btn-primary btn-sm">View Schedule</button>
            </div>
        </div>

        <!-- 3. Status Badges & Pill Chips -->
        <h2 class="headline-md mb-4">3. Semantic Status Badges & Pill Chips</h2>
        <div class="card mb-6 flex flex-wrap items-center gap-3">
            <span class="badge badge-success">Placed</span>
            <span class="badge badge-success">Shortlisted</span>
            <span class="badge badge-warning">Under Review</span>
            <span class="badge badge-warning">Approaching Deadline</span>
            <span class="badge badge-info">Pending Cell Verification</span>
            <span class="badge badge-danger">Application Rejected</span>
            <span class="badge badge-neutral">Drive Closed</span>
        </div>

        <!-- 4. Interactive Buttons -->
        <h2 class="headline-md mb-4">4. Buttons & Controls</h2>
        <div class="card mb-6 flex flex-wrap items-center gap-3">
            <button type="button" class="btn btn-primary">Primary Action (#00288E)</button>
            <button type="button" class="btn btn-secondary">Secondary Outline</button>
            <button type="button" class="btn btn-ghost">Ghost Subtle</button>
            <button type="button" class="btn btn-danger">Destructive Action</button>
            <button type="button" class="btn btn-primary btn-sm">Small Button</button>
            <button type="button" class="btn btn-secondary btn-sm" disabled>Disabled State</button>
        </div>

        <!-- 5. Form Fields & Design Harmony -->
        <h2 class="headline-md mb-4">5. Form Inputs & Design Harmony</h2>
        <div class="card mb-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="form-group m-0">
                    <label class="form-label">Full Name <span class="required">*</span></label>
                    <input type="text" class="form-control" value="Aarav Sharma" placeholder="Enter full name">
                    <div class="form-hint">Must match college enrollment records.</div>
                </div>
                <div class="form-group m-0">
                    <label class="form-label">Department / Branch</label>
                    <select class="form-select">
                        <option selected>Computer Science & Engineering</option>
                        <option>Information Technology</option>
                        <option>Electronics & Communication</option>
                    </select>
                </div>
                <div class="form-group m-0">
                    <label class="form-label">Cumulative CGPA</label>
                    <input type="number" step="0.01" class="form-control tabular-nums" value="8.85" placeholder="0.00">
                    <div class="form-hint">Scale of 10.00</div>
                </div>
            </div>
        </div>

        <!-- 6. Data Table Layout -->
        <h2 class="headline-md mb-4">6. Placement Drives Table</h2>
        <div class="card p-0 mb-6 table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Company & Role</th>
                        <th>Type</th>
                        <th>CTC / Stipend</th>
                        <th>Min CGPA</th>
                        <th>Deadline</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <strong>TechCorp Solutions</strong><br>
                            <span class="body-sm text-muted">Associate Software Engineer</span>
                        </td>
                        <td>Full-Time</td>
                        <td class="tabular-nums">INR 12.0 LPA</td>
                        <td class="tabular-nums">7.50</td>
                        <td class="tabular-nums">25 Oct 2026</td>
                        <td><span class="badge badge-success">Active</span></td>
                    </tr>
                    <tr>
                        <td>
                            <strong>Apex Cloud Innovations</strong><br>
                            <span class="body-sm text-muted">DevOps Intern</span>
                        </td>
                        <td>Internship</td>
                        <td class="tabular-nums">INR 35,000 / mo</td>
                        <td class="tabular-nums">7.00</td>
                        <td class="tabular-nums">18 Oct 2026</td>
                        <td><span class="badge badge-info">Interviewing</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </main>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

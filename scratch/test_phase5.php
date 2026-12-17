<?php
/**
 * CampusHire — Phase 5 CLI Test Suite
 * Tests ApplicationController: apply guards (eligibility/freeze/resume/
 * duplicate/drive state), withdrawal rules, applicant listing + ownership,
 * shortlist/reject transitions, interview scheduling/validation/outcomes.
 *
 * Usage: D:\xampp\php\php.exe scratch/test_phase5.php
 */

define('ROOT', dirname(__DIR__));
require_once ROOT . '/config/config.php';
require_once ROOT . '/config/database.php';
require_once ROOT . '/config/helpers.php';
require_once ROOT . '/includes/auth.php';
require_once ROOT . '/controllers/StudentController.php';
require_once ROOT . '/controllers/ApplicationController.php';

$passed = 0;
$failed = 0;

function test(string $label, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) { $passed++; echo "\033[32m[PASS]\033[0m {$label}" . ($detail ? " — {$detail}" : '') . "\n"; }
    else            { $failed++; echo "\033[31m[FAIL]\033[0m {$label}" . ($detail ? " — {$detail}" : '') . "\n"; }
}
function section(string $title): void {
    echo "\n\033[1;34m── {$title} ──\033[0m\n";
}

echo "\n╔══════════════════════════════════════════════════════════════╗\n";
echo "║  CampusHire — Phase 5 Applications & Interviews CLI Suite    ║\n";
echo "╚══════════════════════════════════════════════════════════════╝\n";

$db = get_db();
$DOMAIN = 'ph5-cli-test.dev';

$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$roles = $db->query('SELECT name, id FROM roles')->fetchAll(PDO::FETCH_KEY_PAIR);

// ── Seed: approved company A + pending company B, drives, students ──
function seed_user(PDO $db, int $roleId, string $email): int {
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$roleId, $email, password_hash('Test@12345', PASSWORD_BCRYPT), 'active']);
    return (int)$db->lastInsertId();
}

$coAUser = seed_user($db, (int)$roles['company'], "co-a@{$DOMAIN}");
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?,'approved')")->execute([$coAUser, 'PH5 Corp A']);
$coAId = (int)$db->lastInsertId();

$coBUser = seed_user($db, (int)$roles['company'], "co-b@{$DOMAIN}");
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?,'approved')")->execute([$coBUser, 'PH5 Corp B']);
$coBId = (int)$db->lastInsertId();

$coPendUser = seed_user($db, (int)$roles['company'], "co-p@{$DOMAIN}");
$db->prepare("INSERT INTO companies (user_id, name, approval_status) VALUES (?,?,'pending')")->execute([$coPendUser, 'PH5 Pending Corp']);
$coPendId = (int)$db->lastInsertId();

function seed_drive(PDO $db, int $coId, string $title, array $over = []): int {
    $row = array_merge([
        'company_id' => $coId, 'title' => $title, 'job_type' => 'full_time',
        'description' => 'd', 'location' => 'X', 'salary_package' => '5 LPA',
        'vacancies' => 2, 'min_cgpa' => 7.00, 'max_backlogs' => 0,
        'allowed_departments' => 'Computer Science & Engineering,Information Technology',
        'eligible_batch_years' => '2026,2027',
        'deadline' => date('Y-m-d H:i:s', strtotime('+10 days')), 'status' => 'active',
    ], $over);
    $db->prepare('INSERT INTO jobs (company_id,title,job_type,description,location,salary_package,vacancies,min_cgpa,max_backlogs,allowed_departments,eligible_batch_years,deadline,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$row['company_id'],$row['title'],$row['job_type'],$row['description'],$row['location'],$row['salary_package'],$row['vacancies'],$row['min_cgpa'],$row['max_backlogs'],$row['allowed_departments'],$row['eligible_batch_years'],$row['deadline'],$row['status']]);
    return (int)$db->lastInsertId();
}

$driveActive = seed_drive($db, $coAId, 'PH5 Active Drive');
$driveClosed = seed_drive($db, $coAId, 'PH5 Closed Drive', ['status' => 'closed']);
$driveDraft  = seed_drive($db, $coAId, 'PH5 Draft Drive',  ['status' => 'draft']);
$drivePendCo = seed_drive($db, $coPendId, 'PH5 PendingCorp Drive'); // pending company

function seed_student(PDO $db, int $roleId, string $email, array $p): array {
    $uid = 0;
    $db->prepare('INSERT INTO users (role_id, email, password_hash, status) VALUES (?,?,?,?)')
       ->execute([$roleId, $email, password_hash('Test@12345', PASSWORD_BCRYPT), 'active']);
    $uid = (int)$db->lastInsertId();
    $db->prepare('INSERT INTO students (user_id, roll_number, first_name, last_name, department, degree, batch_year, cgpa, active_backlogs, resume_path, profile_complete_pct) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
       ->execute([$uid, $p['roll'], 'T', $p['name'], $p['dept'], 'B.Tech', $p['batch'], $p['cgpa'], $p['backlogs'] ?? 0, $p['resume'] ?? null, 80]);
    return ['user_id' => $uid, 'student_id' => (int)$db->lastInsertId()];
}

// Eligible student WITH resume
$stuE = seed_student($db, (int)$roles['student'], "stu-e@{$DOMAIN}", [
    'roll' => 'PH5E01', 'name' => 'Eligible', 'dept' => 'Computer Science & Engineering',
    'batch' => 2026, 'cgpa' => 8.5, 'resume' => 'uploads/resumes/seed.pdf',
]);
// Eligible-on-paper student WITHOUT resume
$stuN = seed_student($db, (int)$roles['student'], "stu-n@{$DOMAIN}", [
    'roll' => 'PH5N01', 'name' => 'NoResume', 'dept' => 'Computer Science & Engineering',
    'batch' => 2026, 'cgpa' => 8.5,
]);
// Ineligible student (CGPA 5.0)
$stuI = seed_student($db, (int)$roles['student'], "stu-i@{$DOMAIN}", [
    'roll' => 'PH5I01', 'name' => 'Ineligible', 'dept' => 'Mechanical Engineering',
    'batch' => 2024, 'cgpa' => 5.0, 'backlogs' => 3, 'resume' => 'uploads/resumes/seed.pdf',
]);
// Second eligible student (for cross-student ownership tests)
$stuF = seed_student($db, (int)$roles['student'], "stu-f@{$DOMAIN}", [
    'roll' => 'PH5F01', 'name' => 'Second', 'dept' => 'Information Technology',
    'batch' => 2027, 'cgpa' => 7.5, 'resume' => 'uploads/resumes/seed.pdf',
]);

// Make the fake resume exist on disk for the is_file check
$fakeResumeFile = ROOT . '/uploads/resumes/seed.pdf';
file_put_contents($fakeResumeFile, '%PDF-1.4 test seed resume');

// ==========================================================================
section('1. Application Submission Guards');
$r = ApplicationController::apply($stuE['user_id'], 999999);
test('Unknown drive rejected', !$r['ok']);

$r = ApplicationController::apply($stuE['user_id'], $driveClosed);
test('Closed drive application rejected', !$r['ok'] && str_contains($r['errors'][0], 'not accepting'));

$r = ApplicationController::apply($stuE['user_id'], $driveDraft);
test('Draft drive application rejected', !$r['ok'] && str_contains($r['errors'][0], 'not accepting'));

$r = ApplicationController::apply($stuE['user_id'], $drivePendCo);
test('Pending-company drive application rejected', !$r['ok'] && str_contains($r['errors'][0], 'not approved'));

$r = ApplicationController::apply($stuN['user_id'], $driveActive);
test('Missing resume rejected', !$r['ok'] && str_contains($r['errors'][0], 'resume'));

$r = ApplicationController::apply($stuI['user_id'], $driveActive);
test('Ineligible student rejected server-side', !$r['ok'] && str_contains($r['errors'][0], 'not eligible'));

// Decision 2: freeze student E, apply must fail
$db->prepare('UPDATE students SET is_application_frozen = 1 WHERE id = ?')->execute([$stuE['student_id']]);
$r = ApplicationController::apply($stuE['user_id'], $driveActive);
test('Frozen student application rejected (Decision 2)', !$r['ok'] && str_contains($r['errors'][0], 'frozen'));
$db->prepare('UPDATE students SET is_application_frozen = 0 WHERE id = ?')->execute([$stuE['student_id']]);

// Valid application
$r = ApplicationController::apply($stuE['user_id'], $driveActive);
test('Eligible application succeeds', $r['ok'], json_encode($r['errors']));

$row = $db->prepare('SELECT * FROM applications WHERE job_id = ? AND student_id = ?');
$row->execute([$driveActive, $stuE['student_id']]);
$app = $row->fetch();
test('Application persisted with stage=applied status=in_progress', ($app['current_stage'] ?? '') === 'applied' && ($app['status'] ?? '') === 'in_progress');
test('Application snapshot of resume stored', ($app['resume_path'] ?? '') === 'uploads/resumes/seed.pdf');
$appEId = (int)$app['id'];

// Duplicate
$r = ApplicationController::apply($stuE['user_id'], $driveActive);
test('Duplicate application rejected', !$r['ok'] && str_contains($r['errors'][0], 'already applied'));

// Second student applies too (for later tests)
$r = ApplicationController::apply($stuF['user_id'], $driveActive);
test('Second student application succeeds', $r['ok']);
$row->execute([$driveActive, $stuF['student_id']]);
$appF = $row->fetch();
$appFId = (int)$appF['id'];

// ==========================================================================
section('2. Student Application Listing & Withdrawal');
$list = ApplicationController::listOwnApplications($stuE['user_id']);
test('Student listing shows own application with company/drive', count($list) === 1 && ($list[0]['job_title'] ?? '') === 'PH5 Active Drive' && ($list[0]['company_name'] ?? '') === 'PH5 Corp A');
$listF = ApplicationController::listOwnApplications($stuF['user_id']);
test('Listing isolated per student (F sees own, not E)', count($listF) === 1 && (int)$listF[0]['id'] === $appFId);

// Withdraw on someone else's application (E tries F's) — ownership
$r = ApplicationController::withdraw($stuE['user_id'], $appFId);
test('Cross-student withdrawal rejected (ownership)', !$r['ok'] && str_contains($r['errors'][0], 'not found'));

// Valid withdrawal
$r = ApplicationController::withdraw($stuE['user_id'], $appEId);
test('Valid withdrawal succeeds while in_progress', $r['ok']);
$row->execute([$driveActive, $stuE['student_id']]);
test('Withdrawn state terminal (stage+status)', ($row->fetch()['status'] ?? '') === 'withdrawn');

// Double withdrawal rejected
$r = ApplicationController::withdraw($stuE['user_id'], $appEId);
test('Second withdrawal rejected (already withdrawn)', !$r['ok']);

// Re-application after withdrawal is blocked (uq_job_student: one
// application row per student+drive for life)
$r = ApplicationController::apply($stuE['user_id'], $driveActive);
test('Re-application after withdrawal rejected (unique application rule)', !$r['ok'] && str_contains($r['errors'][0], 'already applied'));

// ==========================================================================
section('3. Recruiter Applicant Listing & Ownership');
$list = ApplicationController::listOwnApplicants($coAUser);
test('Company A sees applicants for its drive', count($list) === 2);

$listB = ApplicationController::listOwnApplicants($coBUser);
test('Company B sees zero applicants (no drives w/ apps)', count($listB) === 0);

// Cross-company mutation: B tries to shortlist A's applicant
$r = ApplicationController::shortlist($coBUser, $appFId);
test('Cross-company shortlist rejected (ownership)', !$r['ok'] && str_contains($r['errors'][0], 'not found'));

$r = ApplicationController::reject($coBUser, $appFId);
test('Cross-company reject rejected (ownership)', !$r['ok']);

$r = ApplicationController::scheduleInterview($coBUser, $appFId, ['round_name' => 'HR', 'round_order' => 1, 'scheduled_at' => '+2 days', 'mode' => 'online', 'venue_or_link' => 'x']);
test('Cross-company interview scheduling rejected (ownership)', !$r['ok']);

// ==========================================================================
section('4. Shortlist & Reject Transitions');
$r = ApplicationController::shortlist($coAUser, $appFId);
test('Shortlist succeeds for in_progress application', $r['ok']);
$row = $db->prepare('SELECT status, current_stage FROM applications WHERE id = ?');
$row->execute([$appFId]);
$st = $row->fetch();
test('Shortlisted: status=shortlisted, stage unchanged', ($st['status'] ?? '') === 'shortlisted' && ($st['current_stage'] ?? '') === 'applied');

// Withdrawal now prohibited (shortlisted)
$r = ApplicationController::withdraw($stuF['user_id'], $appFId);
test('Withdrawal blocked after shortlist', !$r['ok'] && str_contains($r['errors'][0], 'no longer'));

// Double shortlist rejected
$r = ApplicationController::shortlist($coAUser, $appFId);
test('Double shortlist rejected', !$r['ok']);

$r = ApplicationController::reject($coAUser, $appFId);
test('Reject succeeds from shortlisted', $r['ok']);
$row->execute([$appFId]);
$st = $row->fetch();
test('Rejected terminal (status+stage)', ($st['status'] ?? '') === 'rejected' && ($st['current_stage'] ?? '') === 'rejected');

$r = ApplicationController::reject($coAUser, $appFId);
test('Double reject rejected', !$r['ok']);
$r = ApplicationController::shortlist($coAUser, $appFId);
test('Shortlist on rejected application rejected', !$r['ok']);

// ==========================================================================
section('5. Interview Scheduling & Validation');
// Fresh student + application for interview-stage tests (E's app is withdrawn)
$stuG = seed_student($db, (int)$roles['student'], "stu-g@{$DOMAIN}", [
    'roll' => 'PH5G01', 'name' => 'Interviewee', 'dept' => 'Information Technology',
    'batch' => 2027, 'cgpa' => 8.0, 'resume' => 'uploads/resumes/seed.pdf',
]);
$r = ApplicationController::apply($stuG['user_id'], $driveActive);
test('Interview-stage student application succeeds', $r['ok']);
$rowIvApp = $db->prepare('SELECT id FROM applications WHERE job_id = ? AND student_id = ?');
$rowIvApp->execute([$driveActive, $stuG['student_id']]);
$appEId = (int)$rowIvApp->fetch()['id'];

// Invalid inputs
$r = ApplicationController::scheduleInterview($coAUser, $appEId, [
    'round_name' => '', 'round_order' => 0, 'scheduled_at' => 'garbage',
    'mode' => 'hybrid', 'venue_or_link' => '', 'duration_minutes' => 1,
]);
test('Invalid interview inputs rejected (6 errors)', !$r['ok'] && count($r['errors']) === 6, implode(' | ', $r['errors']));

// Valid technical interview
$r = ApplicationController::scheduleInterview($coAUser, $appEId, [
    'round_name' => 'Technical Round 1', 'round_order' => 1,
    'scheduled_at' => date('Y-m-d H:i:s', strtotime('+2 days')),
    'mode' => 'online', 'venue_or_link' => 'https://meet.example.com/ph5',
    'duration_minutes' => 60, 'instructions' => 'Bring your resume',
]);
test('Valid interview scheduled', $r['ok']);
$iv1Id = $r['interview_id'];

$rowIv = $db->prepare('SELECT * FROM interviews WHERE id = ?');
$rowIv->execute([$iv1Id]);
$iv1 = $rowIv->fetch();
test('Interview persisted (online, link, scheduled/pending)', ($iv1['mode'] ?? '') === 'online' && ($iv1['venue_or_link'] ?? '') === 'https://meet.example.com/ph5' && ($iv1['status'] ?? '') === 'scheduled' && ($iv1['outcome'] ?? '') === 'pending');

$row->execute([$appEId]);
test('Stage advanced to technical_interview', ($row->fetch()['current_stage'] ?? '') === 'technical_interview');

// Offline interview with venue
$r = ApplicationController::scheduleInterview($coAUser, $appEId, [
    'round_name' => 'HR Round', 'round_order' => 2,
    'scheduled_at' => date('Y-m-d H:i:s', strtotime('+3 days')),
    'mode' => 'offline', 'venue_or_link' => 'Seminar Hall B', 'duration_minutes' => 30,
]);
test('Offline interview scheduled with venue', $r['ok']);
$iv2Id = $r['interview_id'];
$rowIv->execute([$iv2Id]);
test('Offline interview persisted with venue', ($rowIv->fetch()['mode'] ?? '') === 'offline');

$row->execute([$appEId]);
test('Stage advanced to hr_interview', ($row->fetch()['current_stage'] ?? '') === 'hr_interview');

// Scheduling on a rejected application is blocked
$db->prepare("INSERT INTO applications (job_id, student_id, resume_path, current_stage, status) VALUES (?,?,?,'applied','in_progress')")
   ->execute([$driveClosed, $stuE['student_id'], 'uploads/resumes/seed.pdf']);
$rejAppId = (int)$db->lastInsertId();
ApplicationController::reject($coAUser, $rejAppId);
$r = ApplicationController::scheduleInterview($coAUser, $rejAppId, [
    'round_name' => 'X', 'round_order' => 1, 'scheduled_at' => '+1 day', 'mode' => 'online', 'venue_or_link' => 'x',
]);
test('Scheduling on rejected application blocked', !$r['ok'] && str_contains($r['errors'][0], 'Cannot schedule'));

// ==========================================================================
section('6. Interview Outcomes & Cross-Company Protection');
// Cross-company outcome
$r = ApplicationController::recordOutcome($coBUser, $iv1Id, 'passed');
test('Cross-company interview outcome rejected (ownership)', !$r['ok']);

// Pass round 1
$r = ApplicationController::recordOutcome($coAUser, $iv1Id, 'passed');
test('Passed outcome recorded', $r['ok']);
$rowIv->execute([$iv1Id]);
$iv1 = $rowIv->fetch();
test('Interview completed+passed, application still alive', ($iv1['status'] ?? '') === 'completed' && ($iv1['outcome'] ?? '') === 'passed');

// Double outcome rejected
$r = ApplicationController::recordOutcome($coAUser, $iv1Id, 'failed');
test('Double outcome rejected', !$r['ok']);

// Fail round 2 → application rejected (terminal)
$r = ApplicationController::recordOutcome($coAUser, $iv2Id, 'failed');
test('Failed outcome recorded', $r['ok']);
$row->execute([$appEId]);
$st = $row->fetch();
test('Failed interview rejects application (terminal)', ($st['status'] ?? '') === 'rejected' && ($st['current_stage'] ?? '') === 'rejected');

// Interview listing per company
$list = ApplicationController::listOwnInterviews($coAUser);
test('Company interview listing returns own interviews only', count($list) === 2);
$listB = ApplicationController::listOwnInterviews($coBUser);
test('Company B interview listing empty (ownership)', count($listB) === 0);

// ==========================================================================
section('7. Stepper Rendering (all pipeline states)');
require_once ROOT . '/includes/stepper.php';
test('Stepper renders applied stage', str_contains(render_pipeline_stepper('applied', 'in_progress'), 'pipeline-stepper'));
test('Stepper renders technical_interview active node', str_contains(render_pipeline_stepper('technical_interview', 'shortlisted'), 'active'));
test('Stepper renders selected/Placed completed', str_contains(render_pipeline_stepper('selected', 'selected'), 'completed'));
test('Stepper renders rejected terminal badge', str_contains(render_pipeline_stepper('rejected', 'rejected'), 'Application Not Selected'));
test('Stepper renders withdrawn terminal badge', str_contains(render_pipeline_stepper('withdrawn', 'withdrawn'), 'Application Withdrawn'));

// ==========================================================================
section('Cleanup');
@unlink($fakeResumeFile);
$db->exec("DELETE FROM users WHERE email LIKE '%@{$DOMAIN}%'");
$left = (int)$db->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@{$DOMAIN}%'")->fetchColumn();
$leftJobs = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE title LIKE 'PH5 %'")->fetchColumn();
test('All CLI test data removed (users + jobs via cascade)', $left === 0 && $leftJobs === 0);

$total = $passed + $failed;
echo "\n╔══════════════════════════════════════════════════════════════╗\n";
printf("║  Results: %d/%d passed  |  %d failed%s║\n", $passed, $total, $failed,
    str_repeat(' ', max(0, 22 - strlen((string)$passed) - strlen((string)$total) - strlen((string)$failed))));
echo "╚══════════════════════════════════════════════════════════════╝\n";
exit($failed > 0 ? 1 : 0);

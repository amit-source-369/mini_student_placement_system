<?php
/**
 * CampusHire — College Student Placement Management System
 * DriveController — Placement Drive (jobs) CRUD with Decision 1 Guard
 *
 * OWNERSHIP RULE: every drive operation resolves the authenticated
 * company via the session `user_id` and joins `jobs.company_id` to that
 * company row. Request-supplied ids only ever select WITHIN the caller's
 * own drives, so a company cannot read or modify another company's drive.
 *
 * DECISION 1 (Approval Guard — enforced server-side):
 *   - Pending companies  → may SAVE DRAFTS (status = 'draft'); any
 *     publish attempt is rejected.
 *   - Approved companies → may publish (status = 'active'), close, and
 *     manage their drives.
 * A drive with student applications cannot be hard-deleted; it must be
 * closed instead (protects application history integrity).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

class DriveController
{
    /** Batch years offered on the drive form. */
    public const BATCH_YEARS = [2025, 2026, 2027, 2028, 2029, 2030];

    private const JOB_TYPES = ['full_time', 'internship', 'internship_plus_fte'];

    // =====================================================
    // READ HELPERS
    // =====================================================

    /**
     * Fetch the authenticated company's own drive by id, or null when the
     * drive does not exist or belongs to another company.
     */
    public static function getOwnDrive(int $userId, int $jobId): ?array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT j.*
               FROM jobs j
               JOIN companies c ON c.id = j.company_id
              WHERE j.id = ? AND c.user_id = ?
              LIMIT 1'
        );
        $stmt->execute([$jobId, $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * All drives belonging to the authenticated company, newest first.
     *
     * @return array Each row gains `application_count` for list views.
     */
    public static function listOwnDrives(int $userId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT j.*,
                    (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) AS application_count
               FROM jobs j
               JOIN companies c ON c.id = j.company_id
              WHERE c.user_id = ?
              ORDER BY j.created_at DESC, j.id DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Count of applications across the company's drives (dashboard KPI).
     */
    public static function countOwnApplications(int $userId): int
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT COUNT(*)
               FROM applications a
               JOIN jobs j ON j.id = a.job_id
               JOIN companies c ON c.id = j.company_id
              WHERE c.user_id = ?'
        );
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    }

    // =====================================================
    // CREATE / UPDATE
    // =====================================================

    /**
     * Create a new drive for the authenticated company.
     *
     * $post['action']: 'draft' (default) or 'publish'.
     * Pending companies attempting to publish receive a validation error
     * and the drive is NOT created as published (Decision 1).
     *
     * @return array ['ok' => bool, 'errors' => string[], 'job_id' => ?int]
     */
    public static function create(int $userId, array $post): array
    {
        $company = CompanyController::getOwnCompany($userId);
        if (!$company) {
            return ['ok' => false, 'errors' => ['Company profile not found.'], 'job_id' => null];
        }

        $data = self::validateDriveInput($post);
        $action = ($post['action'] ?? 'draft') === 'publish' ? 'publish' : 'draft';

        if ($action === 'publish' && $company['approval_status'] !== 'approved') {
            // Decision 1: pending companies must not publish
            $data['errors'][] = 'Your company account is pending approval. You can save this drive as a draft, but publishing is disabled until the Placement Cell approves your account.';
        }

        if (!empty($data['errors'])) {
            return ['ok' => false, 'errors' => $data['errors'], 'job_id' => null];
        }

        $status = ($action === 'publish') ? 'active' : 'draft';

        try {
            $db   = get_db();
            $stmt = $db->prepare(
                'INSERT INTO jobs
                    (company_id, title, job_type, description, location, salary_package,
                     vacancies, min_cgpa, max_backlogs, allowed_departments,
                     eligible_batch_years, deadline, drive_date, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                (int)$company['id'],
                $data['title'],
                $data['job_type'],
                $data['description'],
                $data['location'],
                $data['salary_package'],
                $data['vacancies'],
                $data['min_cgpa'],
                $data['max_backlogs'],
                $data['allowed_departments'],
                $data['eligible_batch_years'],
                $data['deadline'],
                $data['drive_date'] ?: null,
                $status,
            ]);
        } catch (PDOException $e) {
            return ['ok' => false, 'errors' => ['Could not create the drive right now. Please try again.'], 'job_id' => null];
        }

        return ['ok' => true, 'errors' => [], 'job_id' => (int)$db->lastInsertId()];
    }

    /**
     * Update an existing drive owned by the authenticated company.
     *
     * Publishing follows the same Decision 1 guard as create. Passing
     * $post['action'] = 'close' marks the drive closed (PRD 7.3).
     *
     * @return array ['ok' => bool, 'errors' => string[], 'not_found' => bool]
     */
    public static function update(int $userId, int $jobId, array $post): array
    {
        $job = self::getOwnDrive($userId, $jobId);
        if (!$job) {
            return ['ok' => false, 'errors' => ['Drive not found among your company drives.'], 'not_found' => true];
        }

        $company = CompanyController::getOwnCompany($userId);
        if (!$company) {
            return ['ok' => false, 'errors' => ['Company profile not found.'], 'not_found' => false];
        }

        // Close action is a simple status change, no field validation needed
        if (($post['action'] ?? '') === 'close') {
            $db   = get_db();
            $stmt = $db->prepare(
                'UPDATE jobs SET status = ? WHERE id = ? AND company_id = ?'
            );
            $stmt->execute(['closed', $jobId, (int)$company['id']]);
            return ['ok' => true, 'errors' => [], 'not_found' => false];
        }

        $data   = self::validateDriveInput($post);
        $action = ($post['action'] ?? 'draft') === 'publish' ? 'publish' : 'draft';

        if ($action === 'publish' && $company['approval_status'] !== 'approved') {
            // Decision 1: pending companies must not publish
            $data['errors'][] = 'Your company account is pending approval. Publishing is disabled until the Placement Cell approves your account.';
        }

        if (!empty($data['errors'])) {
            return ['ok' => false, 'errors' => $data['errors'], 'not_found' => false];
        }

        $status = ($action === 'publish') ? 'active' : 'draft';

        try {
            $db   = get_db();
            $stmt = $db->prepare(
                'UPDATE jobs
                    SET title = ?, job_type = ?, description = ?, location = ?,
                        salary_package = ?, vacancies = ?, min_cgpa = ?, max_backlogs = ?,
                        allowed_departments = ?, eligible_batch_years = ?,
                        deadline = ?, drive_date = ?, status = ?
                  WHERE id = ? AND company_id = ?'
            );
            $stmt->execute([
                $data['title'],
                $data['job_type'],
                $data['description'],
                $data['location'],
                $data['salary_package'],
                $data['vacancies'],
                $data['min_cgpa'],
                $data['max_backlogs'],
                $data['allowed_departments'],
                $data['eligible_batch_years'],
                $data['deadline'],
                $data['drive_date'] ?: null,
                $status,
                $jobId,
                (int)$company['id'],
            ]);
        } catch (PDOException $e) {
            return ['ok' => false, 'errors' => ['Could not update the drive right now. Please try again.'], 'not_found' => false];
        }

        return ['ok' => true, 'errors' => [], 'not_found' => false];
    }

    /**
     * Delete one of the authenticated company's drives.
     * Only allowed when the drive has zero applications — drives with
     * applicant history must be closed instead (data-integrity guard).
     *
     * @return array ['ok' => bool, 'errors' => string[], 'not_found' => bool]
     */
    public static function delete(int $userId, int $jobId): array
    {
        $job = self::getOwnDrive($userId, $jobId);
        if (!$job) {
            return ['ok' => false, 'errors' => ['Drive not found among your company drives.'], 'not_found' => true];
        }

        $db   = get_db();
        $stmt = $db->prepare('SELECT COUNT(*) FROM applications WHERE job_id = ?');
        $stmt->execute([$jobId]);

        if ((int)$stmt->fetchColumn() > 0) {
            return ['ok' => false, 'errors' => ['This drive has received applications and cannot be deleted. Close it instead to stop new applications.'], 'not_found' => false];
        }

        $stmt = $db->prepare('DELETE FROM jobs WHERE id = ? AND company_id = ?');
        $stmt->execute([$jobId, (int)$job['company_id']]);

        return ['ok' => true, 'errors' => [], 'not_found' => false];
    }

    // =====================================================
    // VALIDATION
    // =====================================================

    /**
     * Validate drive form input.
     *
     * @param array $post
     * @return array Field values plus accumulated 'errors' list.
     */
    private static function validateDriveInput(array $post): array
    {
        $title          = sanitize_input($post['title'] ?? '');
        $jobType        = sanitize_input($post['job_type'] ?? 'full_time');
        $description    = sanitize_input($post['description'] ?? '');
        $location       = sanitize_input($post['location'] ?? '');
        $salaryPackage  = sanitize_input($post['salary_package'] ?? '');
        $vacancies      = (int)($post['vacancies'] ?? 0);
        $minCgpa        = (float)($post['min_cgpa'] ?? 0);
        $maxBacklogs    = (int)($post['max_backlogs'] ?? 0);
        $deadlineRaw    = sanitize_input($post['deadline'] ?? '');
        $driveDateRaw   = sanitize_input($post['drive_date'] ?? '');

        // Departments / batch years arrive as arrays of checked values
        $departments    = array_values(array_filter(array_map(
            'sanitize_input',
            (array)($post['allowed_departments'] ?? [])
        )));
        $batchYears     = array_values(array_filter(array_map(
            'intval',
            (array)($post['eligible_batch_years'] ?? [])
        )));

        $errors = [];

        if ($title === '')                    $errors[] = 'Drive title is required.';
        if (mb_strlen($title) > 150)          $errors[] = 'Drive title must be 150 characters or fewer.';
        if (!in_array($jobType, self::JOB_TYPES, true)) $errors[] = 'Please choose a valid job type.';
        if ($description === '')              $errors[] = 'Drive description is required.';
        if ($location === '')                 $errors[] = 'Location is required.';
        if ($salaryPackage === '')            $errors[] = 'Salary / package information is required.';
        if ($vacancies < 1 || $vacancies > 1000) $errors[] = 'Vacancies must be between 1 and 1000.';
        if ($minCgpa < 0 || $minCgpa > 10)    $errors[] = 'Minimum CGPA must be between 0.00 and 10.00.';
        if ($maxBacklogs < 0 || $maxBacklogs > 50) $errors[] = 'Maximum backlogs must be between 0 and 50.';
        if (empty($departments))              $errors[] = 'Select at least one eligible department.';
        if (empty($batchYears))               $errors[] = 'Select at least one eligible batch year.';

        $deadline = '';
        if ($deadlineRaw === '') {
            $errors[] = 'Application deadline is required.';
        } else {
            $ts = strtotime($deadlineRaw);
            if ($ts === false) {
                $errors[] = 'Please enter a valid application deadline.';
            } else {
                $deadline = date('Y-m-d H:i:s', $ts);
            }
        }

        $driveDate = '';
        if ($driveDateRaw !== '') {
            $ts = strtotime($driveDateRaw);
            if ($ts === false) {
                $errors[] = 'Please enter a valid drive date.';
            } else {
                $driveDate = date('Y-m-d', $ts);
            }
        }

        return [
            'errors'              => $errors,
            'title'               => $title,
            'job_type'            => $jobType,
            'description'         => $description,
            'location'            => $location,
            'salary_package'      => $salaryPackage,
            'vacancies'           => $vacancies,
            'min_cgpa'            => $minCgpa,
            'max_backlogs'        => $maxBacklogs,
            'allowed_departments' => implode(',', $departments),
            'eligible_batch_years'=> implode(',', $batchYears),
            'deadline'            => $deadline,
            'drive_date'          => $driveDate,
        ];
    }
}

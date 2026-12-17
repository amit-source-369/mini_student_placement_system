<?php
/**
 * CampusHire — PlacementController — Offer Lifecycle (Phase 6)
 *
 * DECISION 2 (Placement Freeze — the authoritative trigger):
 *   students.is_application_frozen is set to 1 ONLY inside the same
 *   transaction that flips placements.status from 'offered' to 'accepted'.
 *   Shortlisting, marking selected, or merely creating an offer NEVER
 *   freezes a student. A declined offer never freezes a student.
 *
 * OWNERSHIP:
 *   - Company operations join placements/application → job → company.user_id
 *     = session user id. Cross-company access is impossible by construction.
 *   - respond() joins placements → students.user_id = session user id, so
 *     only the offered student can accept or decline their own offer.
 *
 * DUPLICATE/CONFLICT GUARD: one placement per application (an application
 * leads to at most one offer) and only one OPEN (offered/accepted) offer
 * per student + job pair.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';

class PlacementController
{
    // =====================================================
    // COMPANY: CREATE OFFER
    // =====================================================

    /**
     * Validate offer input (pure check — safe to unit test).
     * Expected keys: package_offered, designation, selection_date
     */
    public static function validateOfferInput(array $post): array
    {
        $errors = [];
        $package     = sanitize_input($post['package_offered'] ?? '');
        $designation = sanitize_input($post['designation'] ?? '');
        $date        = sanitize_input($post['selection_date'] ?? '');

        if ($package === '')                          $errors[] = 'Package offered is required.';
        if (mb_strlen($package) > 100)                $errors[] = 'Package must be 100 characters or fewer.';
        if ($designation === '')                      $errors[] = 'Designation is required.';
        if (mb_strlen($designation) > 150)            $errors[] = 'Designation must be 150 characters or fewer.';
        if ($date === '')                             $errors[] = 'Selection date is required.';
        elseif (strtotime($date) === false)           $errors[] = 'Please enter a valid selection date.';

        return $errors;
    }

    /**
     * Create a placement offer for an application on the authenticated
     * company's drive. Allowed only for shortlisted or selected applicants.
     *
     * @return array ['ok' => bool, 'errors' => string[], 'placement_id' => ?int]
     */
    public static function createOffer(int $companyUserId, int $applicationId, array $post): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT a.id AS application_id, a.status AS app_status, a.student_id, a.job_id, j.company_id
               FROM applications a
               JOIN jobs j      ON j.id = a.job_id
               JOIN companies c ON c.id = j.company_id
              WHERE a.id = ? AND c.user_id = ? LIMIT 1'
        );
        $stmt->execute([$applicationId, $companyUserId]);
        $app = $stmt->fetch();

        if (!$app) {
            return ['ok' => false, 'errors' => ['Application not found among your company drives.'], 'placement_id' => null];
        }

        if (!in_array($app['app_status'], ['shortlisted', 'selected'], true)) {
            return ['ok' => false, 'errors' => ['Offers can only be made for shortlisted or selected applicants (status: ' . $app['app_status'] . ').'], 'placement_id' => null];
        }

        $errors = self::validateOfferInput($post);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors, 'placement_id' => null];
        }

        // Duplicate / conflict guards
        $stmt = $db->prepare('SELECT id, status FROM placements WHERE application_id = ? LIMIT 1');
        $stmt->execute([$applicationId]);
        $existing = $stmt->fetch();

        if ($existing && in_array($existing['status'], ['offered', 'accepted'], true)) {
            return ['ok' => false, 'errors' => ['An offer already exists for this application (status: ' . $existing['status'] . ').'], 'placement_id' => null];
        }

        $stmt = $db->prepare(
            "SELECT id FROM placements
              WHERE student_id = ? AND job_id = ? AND status IN ('offered', 'accepted')
                AND application_id <> ?
              LIMIT 1"
        );
        $stmt->execute([(int)$app['student_id'], (int)$app['job_id'], (int)$app['application_id']]);
        if ($stmt->fetch()) {
            return ['ok' => false, 'errors' => ['An open offer already exists for this student on this drive.'], 'placement_id' => null];
        }

        try {
            if ($existing && $existing['status'] === 'declined') {
                // Re-offer after a declined offer: revive the same record
                $stmt = $db->prepare(
                    "UPDATE placements
                        SET package_offered = ?, designation = ?, selection_date = ?,
                            status = 'offered', accepted_at = NULL
                      WHERE id = ?"
                );
                $stmt->execute([
                    sanitize_input($post['package_offered']),
                    sanitize_input($post['designation']),
                    date('Y-m-d', strtotime($post['selection_date'])),
                    (int)$existing['id'],
                ]);

                // Notify the student about the revived offer (real domain event)
                $stmt = $db->prepare('SELECT user_id FROM students WHERE id = ? LIMIT 1');
                $stmt->execute([(int)$app['student_id']]);
                notify(
                    (int)($stmt->fetchColumn() ?: 0),
                    'Placement offer received',
                    'You received a placement offer: ' . sanitize_input($post['designation']) . '. Respond from your Offers page.',
                    'success',
                    'student/offers.php'
                );

                return ['ok' => true, 'errors' => [], 'placement_id' => (int)$existing['id']];
            }

            $stmt = $db->prepare(
                "INSERT INTO placements
                    (student_id, job_id, company_id, application_id, package_offered, designation, selection_date, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'offered')"
            );
            $stmt->execute([
                (int)$app['student_id'],
                (int)$app['job_id'],
                (int)$app['company_id'],
                (int)$app['application_id'],
                sanitize_input($post['package_offered']),
                sanitize_input($post['designation']),
                date('Y-m-d', strtotime($post['selection_date'])),
            ]);
        } catch (PDOException $e) {
            return ['ok' => false, 'errors' => ['Could not create the offer right now. Please try again.'], 'placement_id' => null];
        }

        // Capture the placement id BEFORE notify() inserts a notification row
        $placementId = (int)$db->lastInsertId();

        // Notify the student about the new offer (real domain event)
        $stmt = $db->prepare('SELECT user_id FROM students WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$app['student_id']]);
        notify(
            (int)($stmt->fetchColumn() ?: 0),
            'Placement offer received',
            'You received a placement offer: ' . sanitize_input($post['designation']) . '. Respond from your Offers page.',
            'success',
            'student/offers.php'
        );

        return ['ok' => true, 'errors' => [], 'placement_id' => $placementId];
    }

    /**
     * Mark a shortlisted applicant as selected (shortlisted → selected).
     * Explicit pipeline transition on the company's own application.
     */
    public static function markSelected(int $companyUserId, int $applicationId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT a.id, a.status
               FROM applications a
               JOIN jobs j      ON j.id = a.job_id
               JOIN companies c ON c.id = j.company_id
              WHERE a.id = ? AND c.user_id = ? LIMIT 1'
        );
        $stmt->execute([$applicationId, $companyUserId]);
        $app = $stmt->fetch();

        if (!$app) {
            return ['ok' => false, 'errors' => ['Application not found among your company drives.']];
        }
        if ($app['status'] !== 'shortlisted') {
            return ['ok' => false, 'errors' => ['Only shortlisted applicants can be marked selected (status: ' . $app['status'] . ').']];
        }

        $db->prepare("UPDATE applications SET status = 'selected', current_stage = 'selected' WHERE id = ? AND status = 'shortlisted'")
           ->execute([$applicationId]);
        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // STUDENT: RESPOND TO OFFER
    // =====================================================

    /**
     * Student accepts or declines their own offer.
     * accept → status 'accepted', accepted_at, and (same transaction)
     * students.is_application_frozen = 1 — the ONLY freeze trigger.
     * decline → status 'declined', student stays unfrozen.
     *
     * @param int    $studentUserId Session user id
     * @param int    $placementId
     * @param string $action        'accept' | 'decline'
     */
    public static function respond(int $studentUserId, int $placementId, string $action): array
    {
        if (!in_array($action, ['accept', 'decline'], true)) {
            return ['ok' => false, 'errors' => ['Invalid action.']];
        }

        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT p.id, p.status, p.student_id
               FROM placements p
               JOIN students s ON s.id = p.student_id
              WHERE p.id = ? AND s.user_id = ? LIMIT 1'
        );
        $stmt->execute([$placementId, $studentUserId]);
        $placement = $stmt->fetch();

        if (!$placement) {
            return ['ok' => false, 'errors' => ['Offer not found among your placement offers.']];
        }
        if ($placement['status'] !== 'offered') {
            return ['ok' => false, 'errors' => ['This offer has already been ' . $placement['status'] . '.']];
        }

        $db->beginTransaction();
        try {
            if ($action === 'accept') {
                $db->prepare("UPDATE placements SET status = 'accepted', accepted_at = NOW() WHERE id = ? AND status = 'offered'")
                   ->execute([$placementId]);
                // Decision 2: freeze ONLY on accepted placement
                $db->prepare('UPDATE students SET is_application_frozen = 1 WHERE id = ?')
                   ->execute([(int)$placement['student_id']]);
            } else {
                $db->prepare("UPDATE placements SET status = 'declined' WHERE id = ? AND status = 'offered'")
                   ->execute([$placementId]);
            }

            // Notify the company user of the student's response (real domain event)
            $cu = $db->prepare(
                'SELECT c.user_id, c.name FROM placements p JOIN companies c ON c.id = p.company_id WHERE p.id = ? LIMIT 1'
            );
            $cu->execute([$placementId]);
            if ($companyRow = $cu->fetch()) {
                notify(
                    (int)$companyRow['user_id'],
                    'Placement offer ' . ($action === 'accept' ? 'accepted' : 'declined'),
                    ($action === 'accept' ? 'The student ACCEPTED' : 'The student declined') . ' your placement offer' .
                        ($action === 'accept' ? ' — applications are now frozen for this student per placement policy.' : '.'),
                    $action === 'accept' ? 'success' : 'info',
                    'company/placements.php'
                );
            }

            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            return ['ok' => false, 'errors' => ['Could not record your response right now. Please try again.']];
        }

        return ['ok' => true, 'errors' => []];
    }

    // =====================================================
    // LISTINGS
    // =====================================================

    /** All placement offers on the authenticated company's drives. */
    public static function listOwnCompanyPlacements(int $companyUserId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT p.*, s.first_name, s.last_name, s.roll_number, s.department,
                    j.title AS job_title
               FROM placements p
               JOIN students s  ON s.id = p.student_id
               JOIN jobs j      ON j.id = p.job_id
               JOIN companies c ON c.id = p.company_id
              WHERE c.user_id = ?
              ORDER BY p.created_at DESC, p.id DESC'
        );
        $stmt->execute([$companyUserId]);
        return $stmt->fetchAll();
    }

    /** All placement offers belonging to the authenticated student. */
    public static function listOwnStudentPlacements(int $studentUserId): array
    {
        $db   = get_db();
        $stmt = $db->prepare(
            'SELECT p.*, c.name AS company_name, j.title AS job_title,
                    j.location AS job_location, j.salary_package
               FROM placements p
               JOIN students s  ON s.id = p.student_id
               JOIN companies c ON c.id = p.company_id
               JOIN jobs j      ON j.id = p.job_id
              WHERE s.user_id = ?
              ORDER BY p.created_at DESC, p.id DESC'
        );
        $stmt->execute([$studentUserId]);
        return $stmt->fetchAll();
    }
}

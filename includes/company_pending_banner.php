<?php
/**
 * CampusHire — Shared Pending-Approval Banner (Decision 1)
 * Include on every company workspace page. Expects $company to be the
 * authenticated company's profile row (CompanyController::getOwnCompany()).
 */

if (!empty($company) && ($company['approval_status'] ?? '') !== 'approved'):
    $rejected = ($company['approval_status'] ?? '') === 'rejected';
?>
<div class="alert <?= $rejected ? 'alert-danger' : 'alert-warning' ?> mb-4" role="alert">
    <?php if ($rejected): ?>
        <strong>Account Not Approved.</strong>
        Your company registration was not approved by the Placement Cell. Please contact the Placement Cell office for details.
    <?php else: ?>
        <strong>Account Pending Approval.</strong>
        Your company registration is under review by the Placement Cell. You can complete your profile and save drive drafts, but you will be able to publish placement drives only after approval.
    <?php endif; ?>
</div>
<?php endif; ?>

<?php
/**
 * CampusHire — College Student Placement Management System
 * Domain-Specific Application Pipeline Stepper Component (DESIGN.md)
 */

/**
 * Render the 5-stage Application Pipeline Stepper
 *
 * Stages:
 * 1. Applied
 * 2. Assessment (OA)
 * 3. Technical Interview
 * 4. HR Interview
 * 5. Placed / Selected
 *
 * @param string $currentStage The current stage key
 * @param string $status 'in_progress', 'shortlisted', 'selected', 'rejected', 'withdrawn'
 * @return string HTML output
 */
function render_pipeline_stepper(string $currentStage = 'applied', string $status = 'in_progress'): string {
    $stages = [
        'applied'             => ['num' => 1, 'label' => 'Applied'],
        'assessment'          => ['num' => 2, 'label' => 'OA Round'],
        'technical_interview' => ['num' => 3, 'label' => 'Tech Interview'],
        'hr_interview'        => ['num' => 4, 'label' => 'HR Round'],
        'selected'            => ['num' => 5, 'label' => 'Placed']
    ];

    $isRejected = ($status === 'rejected');
    $isWithdrawn = ($status === 'withdrawn');
    $currentNum = $stages[$currentStage]['num'] ?? 1;

    // Calculate percentage width for the progress fill bar
    if ($isRejected || $isWithdrawn) {
        $fillPercent = max(0, ($currentNum - 1) * 25);
    } else {
        $fillPercent = min(100, max(0, ($currentNum - 1) * 25));
    }

    ob_start();
    ?>
    <div class="pipeline-stepper-wrapper my-4">
        <div class="pipeline-stepper">
            <!-- Background connecting line -->
            <div class="pipeline-track">
                <div class="pipeline-track-fill" style="width: <?= (int)$fillPercent ?>%;"></div>
            </div>

            <!-- Stage nodes -->
            <?php foreach ($stages as $key => $meta): ?>
                <?php
                $nodeNum = $meta['num'];
                $nodeClass = '';
                $nodeIcon = $nodeNum;

                if ($isRejected && $key === $currentStage) {
                    $nodeClass = 'rejected';
                    $nodeIcon = '&times;';
                } elseif ($nodeNum < $currentNum || ($nodeNum === 5 && ($currentStage === 'selected' || $status === 'selected'))) {
                    $nodeClass = 'completed';
                    $nodeIcon = '&#10003;'; // Checkmark
                } elseif ($nodeNum === $currentNum) {
                    $nodeClass = 'active';
                } else {
                    $nodeClass = 'upcoming';
                }
                ?>
                <div class="pipeline-step <?= $nodeClass ?>">
                    <div class="pipeline-step-node"><?= $nodeIcon ?></div>
                    <div class="pipeline-step-title"><?= e($meta['label']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($isRejected): ?>
            <div class="text-center mt-2">
                <span class="badge badge-danger">Application Not Selected</span>
            </div>
        <?php elseif ($isWithdrawn): ?>
            <div class="text-center mt-2">
                <span class="badge badge-neutral">Application Withdrawn</span>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

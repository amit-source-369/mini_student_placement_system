<?php
/**
 * CampusHire — College Student Placement Management System
 * Shared Header Partial
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = $pageTitle ?? APP_NAME;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>

    <!-- Design System CSS (DESIGN.md Tokens & Components) -->
    <link rel="stylesheet" href="<?= url('assets/css/design-tokens.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/base.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/components.css') ?>?v=2">

    <?php if (!empty($extraCss)): ?>
        <?php foreach ($extraCss as $css): ?>
            <link rel="stylesheet" href="<?= url($css) ?>">
        <?php endforeach; ?>
    <?php endif; ?>
</head>
<body>

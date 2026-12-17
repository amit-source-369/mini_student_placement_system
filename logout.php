<?php
/**
 * CampusHire — College Student Placement Management System
 * Secure Logout Handler
 */

require_once __DIR__ . '/includes/auth.php';

// Perform secure session termination
logout_user();

// Flash notification is set before session is destroyed; set it fresh
// (Since session is destroyed we cannot use set_flash, so just redirect with param)
redirect('login.php?logged_out=1');

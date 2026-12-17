/**
 * CampusHire — College Student Placement Management System
 * Core UI Script (Sidebar Toggle, Flash Alerts, Modals)
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile Sidebar Navigation Toggle
    const sidebarToggle = document.getElementById('sidebarToggle');
    const appSidebar = document.getElementById('appSidebar');

    if (sidebarToggle && appSidebar) {
        sidebarToggle.addEventListener('click', function () {
            if (appSidebar.style.display === 'block') {
                appSidebar.style.display = '';
            } else {
                appSidebar.style.display = 'block';
            }
        });
    }

    // 2. Auto-Dismiss Flash Alerts after 5 seconds
    const flashAlerts = document.querySelectorAll('.flash-container .alert');
    if (flashAlerts.length > 0) {
        setTimeout(function () {
            flashAlerts.forEach(function (alert) {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(function () {
                    alert.remove();
                }, 500);
            });
        }, 5000);
    }
});

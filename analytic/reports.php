<?php
// test page
$requiredRole = 'Analytic';
$pageTitle    = 'Reports';
$activePage   = 'reports';
$unreadCount  = 3;                 // test only. Later: count from the database

include '../includes/head.php';
include '../includes/header.php';
?>

    <main class="role-main">
        <h1 class="section-title">Analytic Dashboard</h1>
        <p class="section-subtitle">Header and footer test page.</p>
    </main>

<?php include '../includes/footer.php'; ?>
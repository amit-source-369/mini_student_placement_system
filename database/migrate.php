<?php
// Simple Migration & Seeder CLI Runner for CampusHire
$host = '127.0.0.1';
$port = '3306';
$user = 'root';
$pass = 'root';

try {
    $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);

    echo "Preparing database 'campushire_db'...\n";
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `campushire_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");
    $pdo->exec("USE `campushire_db`;");

    // Clean drop to ensure clean schema recreation
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
    $tables = [
        'password_resets', 'contact_messages', 'notifications', 'placements',
        'interviews', 'applications', 'jobs', 'companies', 'students', 'users', 'roles'
    ];
    foreach ($tables as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `$t`;");
    }
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

    echo "Running schema.sql...\n";
    $schemaSql = file_get_contents(__DIR__ . '/schema.sql');
    $pdo->exec($schemaSql);
    echo "Schema migrated successfully!\n";

    echo "Running seed.sql...\n";
    $seedSql = file_get_contents(__DIR__ . '/seed.sql');
    $pdo->exec($seedSql);
    echo "Seed data populated successfully!\n";

} catch (Exception $e) {
    echo "Migration error: " . $e->getMessage() . "\n";
    exit(1);
}

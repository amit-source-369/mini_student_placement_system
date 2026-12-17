<?php
/**
 * CampusHire — College Student Placement Management System
 * Database Connection Handler (PDO Singleton)
 */

require_once __DIR__ . '/config.php';

class Database {
    private static ?PDO $instance = null;

    /**
     * Private constructor to prevent direct instantiation.
     */
    private function __construct() {}

    /**
     * Private clone to prevent duplicating instance.
     */
    private function __clone() {}

    /**
     * Get the active PDO database connection.
     *
     * @return PDO
     * @throws RuntimeException
     */
    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                DB_HOST,
                DB_PORT,
                DB_NAME,
                DB_CHARSET
            );

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES '" . DB_CHARSET . "' COLLATE 'utf8mb4_unicode_ci'"
            ];

            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // In production, avoid leaking sensitive DSN/credentials to public screens
                error_log('Database Connection Failure: ' . $e->getMessage());
                throw new RuntimeException('Unable to establish a secure database connection. Please check server logs.');
            }
        }

        return self::$instance;
    }

    /**
     * Reset connection instance (useful during testing/reconnects).
     */
    public static function resetConnection(): void {
        self::$instance = null;
    }
}

/**
 * Global helper function to retrieve the active database connection.
 *
 * @return PDO
 */
function get_db(): PDO {
    return Database::getConnection();
}

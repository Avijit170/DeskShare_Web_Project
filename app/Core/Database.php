<?php
namespace App\Core;

use PDO;

/**
 * Database - PDO singleton for DeskShare.
 * Reads connection params from config/database.php constants.
 */
class Database
{
    private static ?PDO $instance = null;

    private function __construct() {}
    private function __clone() {}

    /**
     * Returns the shared PDO connection, creating it on first call.
     */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $port = defined('DB_PORT') ? DB_PORT : '3306';
            $dsn = 'mysql:host=' . DB_HOST
                 . ';port='      . $port
                 . ';dbname='    . DB_NAME
                 . ';charset='   . DB_CHARSET;

            self::$instance = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }

        return self::$instance;
    }

    /**
     * Set or reset the shared PDO connection instance (used by test suites).
     */
    public static function setInstance(?PDO $instance): void
    {
        self::$instance = $instance;
    }
}

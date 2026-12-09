<?php

/**
 * MySQLi Database Connection
 * UTF-8 support for Marathi, Hindi and English
 */

error_reporting(E_ERROR);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Kolkata");

/**
 * Title-case text using multibyte rules.
 *
 * ucfirst() is byte-based, so it silently does nothing for Devanagari
 * and other multibyte scripts. This keeps English behaviour identical
 * while handling Unicode correctly.
 */
if (!function_exists('mvv_mb_title_case')) {
    function mvv_mb_title_case($value)
    {
        $value = (string) $value;

        if ($value === '' || !function_exists('mb_substr')) {
            return ucfirst($value);
        }

        // Uppercase only the first character, matching the previous
        // ucfirst() behaviour. mb_convert_case(MB_CASE_TITLE) would also
        // uppercase after every uncased character, which corrupts mixed
        // Latin/Devanagari names (e.g. "Ak<Deva>ay" -> "Ak<Deva>Ay").
        $first = mb_substr($value, 0, 1, 'UTF-8');

        if ($first === '') {
            return $value;
        }

        return mb_strtoupper($first, 'UTF-8') . mb_substr($value, 1, null, 'UTF-8');
    }
}

/**
 * Load settings from .env (apis/.env next to the API scripts, or .env beside
 * this file). Existing environment values win, so server-level settings can
 * override the file. Values may be wrapped in single or double quotes.
 */
if (!function_exists('vj_load_env')) {
    function vj_load_env(array $paths): void
    {
        foreach ($paths as $path) {
            if (!is_readable($path)) {
                continue;
            }
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                [$key, $value] = array_map('trim', explode('=', $line, 2));
                $len = strlen($value);
                if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
                    $value = substr($value, 1, -1);
                }
                if ($key === '' || (isset($_ENV[$key]) && $_ENV[$key] !== '')) {
                    continue;
                }
                $_ENV[$key] = $value;
                putenv($key . '=' . $value);
            }
        }
    }
}
vj_load_env([__DIR__ . '/apis/.env', __DIR__ . '/.env']);

class Database
{
    private $_connection;
    private static $_instance;

    private $_host;
    private $_database;
    private $_username;
    private $_password;

    /**
     * Get database instance
     */
    public static function getInstance()
    {
        if (!self::$_instance) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    /**
     * Establish database connection
     */
    private function __construct()
    {
        $this->_host = (string) ($_ENV['DB_HOST'] ?? 'localhost');
        $this->_database = (string) ($_ENV['DB_NAME'] ?? '');
        $this->_username = (string) ($_ENV['DB_USER'] ?? '');
        $this->_password = (string) ($_ENV['DB_PASS'] ?? '');

        $this->_connection = new mysqli(
            $this->_host,
            $this->_username,
            $this->_password,
            $this->_database
        );

        if ($this->_connection->connect_error) {
            error_log(
                "MySQL connection failed: " .
                    $this->_connection->connect_error
            );

            die("Database connection failed.");
        }

        // Enable Marathi, Hindi and other Unicode characters.
        if (!$this->_connection->set_charset("utf8mb4")) {
            error_log(
                "Failed to set database charset: " .
                    $this->_connection->error
            );

            die("Database encoding error.");
        }
    }

    /**
     * Prevent cloning
     */
    private function __clone() {}

    /**
     * Return database connection
     */
    public function getConnection()
    {
        return $this->_connection;
    }

    /**
     * Escape input for legacy SQL queries.
     *
     * Do not use this method for prepared-statement
     * parameters, which should receive unescaped values.
     */
    public function setfilter($data)
    {
        if ($data === null || !is_scalar($data)) {
            return null;
        }

        $data = trim((string) $data);

        if ($data === '') {
            return null;
        }

        return mysqli_real_escape_string(
            $this->_connection,
            $data
        );
    }

    /**
     * Existing retrieval helper
     */
    public function getfilter($data)
    {
        if ($data === null || !is_scalar($data)) {
            return '';
        }

        $data = trim((string) $data);
        $data = stripslashes($data);

        return mysqli_real_escape_string(
            $this->_connection,
            $data
        );
    }

    /**
     * Get site configuration
     */
    public function get_siteconfig()
    {
        $result = mysqli_query(
            $this->_connection,
            "SELECT * FROM siteconfig LIMIT 1"
        );

        if (!$result) {
            error_log(
                "Site configuration query failed: " .
                    $this->_connection->error
            );

            return null;
        }

        return mysqli_fetch_object($result) ?: null;
    }

    /**
     * Check email verification status
     */
    public function Check_EmailVerifyORNot($matriid = null)
    {
        if ($matriid === null || trim((string) $matriid) === '') {
            return false;
        }

        $matriid = trim((string) $matriid);

        $stmt = $this->_connection->prepare(
            "SELECT COUNT(*) AS isnotverify
             FROM emailverify
             WHERE MatriID = ?
               AND verification = 'No'"
        );

        if (!$stmt) {
            error_log($this->_connection->error);
            return false;
        }

        $stmt->bind_param("s", $matriid);
        $stmt->execute();

        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        $stmt->close();

        if ((int) ($row['isnotverify'] ?? 0) === 0) {
            return true;
        }

        $stmt = $this->_connection->prepare(
            "SELECT COUNT(register.MatriID) AS is_emailverify
             FROM register
             LEFT JOIN emailverify
               ON register.MatriID = emailverify.MatriID
             WHERE CURRENT_DATE() =
                   DATE_ADD(register.Regdate, INTERVAL 4 DAY)
               AND emailverify.verification = 'Yes'
               AND register.MatriID = ?"
        );

        if (!$stmt) {
            error_log($this->_connection->error);
            return false;
        }

        $stmt->bind_param("s", $matriid);
        $stmt->execute();

        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        $stmt->close();

        return (int) ($row['is_emailverify'] ?? 0) === 1;
    }
}

// Initialize database connection.
$db = Database::getInstance();
$con = $db->getConnection();

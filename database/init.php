<?php
/**
 * DeskShare — Database Initialisation Script
 * -------------------------------------------------
 * Run once from the command line or via browser:
 *   php database/init.php
 *
 * What this script does:
 *   1. Connects to MySQL (no database selected yet).
 *   2. Creates the `deskshare` database if it doesn't exist.
 *   3. Selects the database and applies schema.sql.
 *   4. Seeds 3 user accounts with bcrypt-hashed passwords
 *      (skipped automatically if users already exist).
 */

declare(strict_types=1);

// ── Helpers ──────────────────────────────────────────────────────────────────

function log_msg(string $msg): void
{
    $ts = date('Y-m-d H:i:s');
    echo "[{$ts}] {$msg}" . PHP_EOL;
}

// ── Connection (no dbname yet) ────────────────────────────────────────────────

$host    = 'localhost';
$user    = 'root';
$pass    = '';
$charset = 'utf8mb4';
$dbName  = 'deskshare';

try {
    $pdo = new PDO(
        "mysql:host={$host};charset={$charset}",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    log_msg("Connected to MySQL server at '{$host}'.");
} catch (PDOException $e) {
    log_msg("ERROR: Could not connect to MySQL — " . $e->getMessage());
    exit(1);
}

// ── Create database ───────────────────────────────────────────────────────────

try {
    $pdo->exec(
        "CREATE DATABASE IF NOT EXISTS `{$dbName}`
         CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    );
    log_msg("Database '{$dbName}' is ready.");
} catch (PDOException $e) {
    log_msg("ERROR: Could not create database — " . $e->getMessage());
    exit(1);
}

// ── Select database ───────────────────────────────────────────────────────────

try {
    $pdo->exec("USE `{$dbName}`");
    log_msg("Using database '{$dbName}'.");
} catch (PDOException $e) {
    log_msg("ERROR: Could not select database — " . $e->getMessage());
    exit(1);
}

// ── Apply schema.sql ──────────────────────────────────────────────────────────

$schemaFile = __DIR__ . '/schema.sql';

if (!file_exists($schemaFile)) {
    log_msg("ERROR: schema.sql not found at '{$schemaFile}'.");
    exit(1);
}

$sql = file_get_contents($schemaFile);

// Split on semicolons, execute each non-empty statement individually
$statements = array_filter(
    array_map('trim', explode(';', $sql)),
    fn(string $s): bool => $s !== ''
);

$count = 0;
foreach ($statements as $stmt) {
    try {
        $pdo->exec($stmt);
        $count++;
    } catch (PDOException $e) {
        log_msg("WARNING: Statement skipped — " . $e->getMessage());
        log_msg("  Statement: " . substr($stmt, 0, 120) . "...");
    }
}

log_msg("Schema applied ({$count} statement(s) executed from schema.sql).");

// ── Seed users (skip if already seeded) ──────────────────────────────────────

$existingUsers = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

if ($existingUsers > 0) {
    log_msg("Users table already has {$existingUsers} row(s) — skipping user seed.");
} else {
    $insertUser = $pdo->prepare(
        "INSERT INTO users (name, email, password_hash, role)
         VALUES (:name, :email, :password_hash, :role)"
    );

    $users = [
        [
            'name'  => 'Dr. Rahman (Admin)',
            'email' => 'admin@metrouni.edu.bd',
            'pass'  => 'Admin@1234',
            'role'  => 'admin',
        ],
        [
            'name'  => 'Ayesha Siddiqua',
            'email' => 'ayesha@student.metrouni.edu.bd',
            'pass'  => 'Student@1234',
            'role'  => 'student',
        ],
        [
            'name'  => 'Rafiqul Islam',
            'email' => 'rafiq@student.metrouni.edu.bd',
            'pass'  => 'Student@1234',
            'role'  => 'student',
        ],
    ];

    foreach ($users as $u) {
        try {
            $insertUser->execute([
                ':name'          => $u['name'],
                ':email'         => $u['email'],
                ':password_hash' => password_hash($u['pass'], PASSWORD_DEFAULT),
                ':role'          => $u['role'],
            ]);
            log_msg("  Seeded user: {$u['name']} <{$u['email']}> [{$u['role']}]");
        } catch (PDOException $e) {
            log_msg("  ERROR seeding user '{$u['email']}' — " . $e->getMessage());
        }
    }

    log_msg("User seed complete.");
}

// ── Done ──────────────────────────────────────────────────────────────────────

log_msg("DeskShare initialisation finished successfully.");

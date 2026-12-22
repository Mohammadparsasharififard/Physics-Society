<?php
/**
 * QUANTUM CUT — Idempotent local schema alignment.
 *
 * Creates every runtime table the site expects but that older seed databases
 * never shipped: card-to-card payments, system settings, auth rate limits,
 * the Paradox event tables, and the columns used for membership tiers.
 * Safe to run any number of times; existing data is never touched.
 *
 * Usage: php migrations/apply_local.php [path-to-sqlite-db]
 * Without an argument it aligns the private database configured in .env.
 */
declare(strict_types=1);

require_once __DIR__ . '/../backend/database.php';

function qcatColumnExists(PDO $db, string $table, string $column): bool
{
    foreach ($db->query("PRAGMA table_info($table)") as $row) {
        if ($row['name'] === $column) return true;
    }
    return false;
}

function qcatTableExists(PDO $db, string $table): bool
{
    return (bool)$db->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=" . $db->quote($table))->fetchColumn();
}

/** Apply CREATE/ALTER statements one by one; skip when the object already exists. */
function qcatAlignSchema(PDO $db): array
{
    $applied = [];
    $exec = function (string $sql, string $name) use ($db, &$applied): void {
        $db->exec($sql);
        $applied[] = $name;
    };

    if (!qcatTableExists($db, 'system_settings')) {
        $exec('CREATE TABLE system_settings (
            setting_key TEXT PRIMARY KEY,
            setting_value TEXT NOT NULL DEFAULT "",
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )', 'system_settings');
    }
    if (!qcatTableExists($db, 'payments')) {
        $exec('CREATE TABLE payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            plan_requested TEXT NOT NULL,
            amount_toman INTEGER NOT NULL,
            tracking_code TEXT NOT NULL UNIQUE,
            card_last4 TEXT NOT NULL,
            receipt_image_path TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT "PENDING" CHECK (status IN ("PENDING","APPROVED","REJECTED")),
            admin_note TEXT,
            reviewed_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
            reviewed_at TEXT,
            created_at TEXT NOT NULL
        )', 'payments');
        $exec('CREATE INDEX payments_user_recent ON payments(user_id, created_at DESC)', 'payments_user_recent');
        $exec('CREATE INDEX payments_pending ON payments(status, id)', 'payments_pending');
    }
    if (!qcatTableExists($db, 'qcat_auth_limits')) {
        $exec('CREATE TABLE qcat_auth_limits (
            bucket TEXT PRIMARY KEY,
            since INTEGER NOT NULL,
            attempts INTEGER NOT NULL
        )', 'qcat_auth_limits');
    }
    if (!qcatTableExists($db, 'qcat_paradox_event')) {
        $exec('CREATE TABLE qcat_paradox_event (
            id INTEGER PRIMARY KEY CHECK (id=1),
            cutoff INTEGER,
            policy_hash TEXT,
            closed_at INTEGER,
            revision INTEGER NOT NULL DEFAULT 0
        )', 'qcat_paradox_event');
        $exec('INSERT INTO qcat_paradox_event (id) VALUES (1)', 'qcat_paradox_event.seed');
    }
    if (!qcatTableExists($db, 'qcat_paradox_entries')) {
        $exec('CREATE TABLE qcat_paradox_entries (
            user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE RESTRICT,
            full_name TEXT,
            grade TEXT,
            class_name TEXT,
            accepted_policy TEXT NOT NULL,
            registered_at INTEGER NOT NULL
        )', 'qcat_paradox_entries');
        $exec('CREATE INDEX qcat_paradox_grade_class ON qcat_paradox_entries (grade, class_name)', 'qcat_paradox_grade_class');
    }
    if (!qcatTableExists($db, 'qcat_paradox_limits')) {
        $exec('CREATE TABLE qcat_paradox_limits (
            user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
            window_start INTEGER NOT NULL,
            attempts INTEGER NOT NULL
        )', 'qcat_paradox_limits');
    }
    if (!qcatTableExists($db, 'qcat_paradox_audit')) {
        $exec('CREATE TABLE qcat_paradox_audit (
            id INTEGER PRIMARY KEY,
            admin_id INTEGER NOT NULL,
            action TEXT NOT NULL,
            occurred_at INTEGER NOT NULL,
            value INTEGER
        )', 'qcat_paradox_audit');
    }
    if (!qcatTableExists($db, 'handout_progress')) {
        // Interactive handout units finished by a student (Duolingo-style study guides).
        $exec('CREATE TABLE handout_progress (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            handout TEXT NOT NULL,
            unit_id TEXT NOT NULL,
            best_score INTEGER NOT NULL DEFAULT 0,
            completed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (user_id, handout, unit_id)
        )', 'handout_progress');
    }

    $userColumns = [
        'plan_tier' => "ALTER TABLE users ADD COLUMN plan_tier TEXT NOT NULL DEFAULT 'UNPAID'",
        'plan_expires_at' => 'ALTER TABLE users ADD COLUMN plan_expires_at TEXT',
        'is_member' => 'ALTER TABLE users ADD COLUMN is_member INTEGER NOT NULL DEFAULT 0',
        'ai_daily_count' => 'ALTER TABLE users ADD COLUMN ai_daily_count INTEGER NOT NULL DEFAULT 0',
        'ai_last_reset_date' => 'ALTER TABLE users ADD COLUMN ai_last_reset_date TEXT',
        'auth_revision' => 'ALTER TABLE users ADD COLUMN auth_revision INTEGER NOT NULL DEFAULT 0',
    ];
    foreach ($userColumns as $column => $sql) {
        if (!qcatColumnExists($db, 'users', $column)) $exec($sql, 'users.' . $column);
    }

    // Every user should expose a student profile row for XP / streak tracking.
    $db->exec('INSERT INTO student_profiles (user_id, grade_id, total_xp, current_level, current_streak, max_streak, updated_at)
        SELECT u.id, NULL, 0, 1, 0, 0, CURRENT_TIMESTAMP FROM users u
        WHERE NOT EXISTS (SELECT 1 FROM student_profiles p WHERE p.user_id = u.id)');

    return $applied;
}

// ---- entry point -----------------------------------------------------------
if (PHP_SAPI === 'cli') {
    $target = $argv[1] ?? null;
    if ($target !== null) {
        $pdo = new PDO('sqlite:' . $target, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } else {
        $pdo = DB::getConnection();
    }
    $applied = qcatAlignSchema($pdo);
    echo $applied === [] ? "schema already aligned\n" : ("applied: " . implode(', ', $applied) . "\n");
}

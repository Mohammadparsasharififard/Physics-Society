<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../backend/database.php';

$db = DB::getConnection();
if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') throw new RuntimeException('SQLite is required.');
$columns = array_column($db->query('PRAGMA table_info(users)')->fetchAll(), 'name');
if (!in_array('hashed_password', $columns, true)) throw new RuntimeException('Use an existing Quantum Cat database.');
$filename = $db->query('PRAGMA database_list')->fetch()['file'];
$backup = $filename . '.pre-auth-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sqlite';
$db->exec('VACUUM INTO ' . $db->quote($backup));
chmod($backup,0600);
$db->beginTransaction();
try {
    foreach ([
        'auth_revision'=>'INTEGER NOT NULL DEFAULT 0','must_change_password'=>'INTEGER NOT NULL DEFAULT 0','is_member'=>'INTEGER NOT NULL DEFAULT 0',
        'plan_tier'=>"TEXT NOT NULL DEFAULT 'UNPAID'",'plan_expires_at'=>'DATETIME',
        'ai_daily_count'=>'INTEGER NOT NULL DEFAULT 0','ai_last_reset_date'=>'TEXT'
    ] as $col=>$type) {
        if (!in_array($col,$columns,true)) $db->exec("ALTER TABLE users ADD COLUMN $col $type");
    }
    $db->exec("CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        plan_requested TEXT NOT NULL, amount_toman INTEGER NOT NULL, tracking_code TEXT NOT NULL UNIQUE,
        card_last4 TEXT NOT NULL, receipt_image_path TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'PENDING',
        admin_note TEXT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,reviewed_at DATETIME,reviewed_by INTEGER
    )");
    $db->exec('CREATE TABLE IF NOT EXISTS system_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT NOT NULL,updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS qcat_auth_limits (bucket TEXT PRIMARY KEY, since INTEGER NOT NULL, attempts INTEGER NOT NULL)');
    $db->commit();
    fwrite(STDOUT, "Account schema ready. Private rollback copy: $backup\n");
} catch (Throwable $error) {
    $db->rollBack();
    throw $error;
}

<?php
/**
 * Protected Database Migration & Initial Admin Seeder
 * Run once after deployment via CLI (`php migrate.php`) or HTTP with `SETUP_TOKEN`:
 *   GET/POST /api/migrate.php?token=YOUR_SETUP_TOKEN
 *   or header `X-Setup-Token: YOUR_SETUP_TOKEN`
 */

define('MIGRATE_DEFER_DB', true);
require_once 'config.php';

$isCli = (php_sapi_name() === 'cli');
if (!$isCli) {
    if (!$ENV_FILE_LOADED && getenv('DB_NAME') === false) {
        jsonResponse([
            'error' => 'لم يتم العثور على ملف env.php على الخادم',
            'env_loaded' => false
        ], 500);
    }

    $expectedToken = (string) envVal('SETUP_TOKEN', '');
    $providedToken = (string) ($_SERVER['HTTP_X_SETUP_TOKEN'] ?? ($_GET['token'] ?? ''));

    if ($expectedToken === '' || $providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
        jsonResponse(['error' => 'غير مصرح بتنفيذ الترحيل'], 403);
    }
}

try {
    $pdo = createPdoConnection();
} catch (PDOException $e) {
    error_log('Migration DB connection failed: ' . $e->getMessage());
    jsonResponse([
        'error' => 'فشل الاتصال بقاعدة البيانات',
        'db_error' => $e->getMessage(),
        'db_host' => envVal('DB_HOST', 'localhost'),
        'db_name' => envVal('DB_NAME', ''),
        'db_user' => envVal('DB_USER', '')
    ], 500);
}

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(100) UNIQUE NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        trial_ends_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        subscription_status ENUM('trial', 'active', 'expired') DEFAULT 'trial',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        slug VARCHAR(50) UNIQUE NOT NULL,
        baby_name VARCHAR(100) DEFAULT 'لم يُحدد',
        sub_baby_name VARCHAR(100) DEFAULT '',
        revealed_gender ENUM('boy', 'girl', 'twins_boys', 'twins_girls', 'twins_mixed') DEFAULT 'girl',
        target_date DATETIME NULL,
        admin_pin VARCHAR(20) DEFAULT '2030',
        suspense_messages TEXT NULL,
        custom_card_image LONGTEXT NULL,
        card_theme VARCHAR(30) DEFAULT 'auto',
        reveal_mode ENUM('auto', 'balloon') DEFAULT 'auto',
        music_enabled TINYINT(1) DEFAULT 1,
        trivia_questions TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_slug (slug),
        INDEX idx_user_id (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        setting_key VARCHAR(50) PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS predictions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT DEFAULT NULL,
        name VARCHAR(100) NOT NULL,
        relation VARCHAR(100) DEFAULT '',
        gender ENUM('boy','girl') NOT NULL,
        date_text VARCHAR(100) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_gender (gender),
        INDEX idx_created (created_at),
        INDEX idx_event_id (event_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS live_chat (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT DEFAULT NULL,
        name VARCHAR(100) NOT NULL,
        text VARCHAR(500) NOT NULL,
        sender_id VARCHAR(50) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_created (created_at),
        INDEX idx_event_id (event_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS reactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT DEFAULT NULL,
        emoji VARCHAR(10) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_created (created_at),
        INDEX idx_event_id (event_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS presence (
        session_id VARCHAR(50) PRIMARY KEY,
        event_id INT DEFAULT NULL,
        last_seen TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_last_seen (last_seen),
        INDEX idx_event_id (event_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS payments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        charge_id VARCHAR(100) UNIQUE NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        currency VARCHAR(3) NOT NULL,
        status VARCHAR(20) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        code_hash VARCHAR(255) NOT NULL,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_user_expires (user_id, expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Self-healing schema updates for older installations
    $alterChecks = [
        ['events', 'target_date', "ALTER TABLE events ADD COLUMN target_date DATETIME NULL AFTER revealed_gender"],
        ['events', 'admin_pin', "ALTER TABLE events ADD COLUMN admin_pin VARCHAR(20) DEFAULT '2030' AFTER target_date"],
        ['events', 'suspense_messages', "ALTER TABLE events ADD COLUMN suspense_messages TEXT NULL AFTER admin_pin"],
        ['events', 'custom_card_image', "ALTER TABLE events ADD COLUMN custom_card_image LONGTEXT NULL"],
        ['events', 'card_theme', "ALTER TABLE events ADD COLUMN card_theme VARCHAR(30) DEFAULT 'auto'"],
        ['events', 'reveal_mode', "ALTER TABLE events ADD COLUMN reveal_mode ENUM('auto', 'balloon') DEFAULT 'auto'"],
        ['events', 'music_enabled', "ALTER TABLE events ADD COLUMN music_enabled TINYINT(1) DEFAULT 1"],
        ['events', 'trivia_questions', "ALTER TABLE events ADD COLUMN trivia_questions TEXT NULL"],
        ['users', 'subscription_status', "ALTER TABLE users ADD COLUMN subscription_status ENUM('trial', 'active', 'expired') DEFAULT 'trial'"],
        ['users', 'trial_ends_at', "ALTER TABLE users ADD COLUMN trial_ends_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP"],
        ['predictions', 'event_id', "ALTER TABLE predictions ADD COLUMN event_id INT DEFAULT NULL AFTER id, ADD INDEX idx_event_id (event_id)"],
        ['live_chat', 'event_id', "ALTER TABLE live_chat ADD COLUMN event_id INT DEFAULT NULL AFTER id, ADD INDEX idx_event_id (event_id)"],
        ['reactions', 'event_id', "ALTER TABLE reactions ADD COLUMN event_id INT DEFAULT NULL AFTER id, ADD INDEX idx_event_id (event_id)"],
        ['presence', 'event_id', "ALTER TABLE presence ADD COLUMN event_id INT DEFAULT NULL AFTER session_id, ADD INDEX idx_event_id (event_id)"],
    ];

    foreach ($alterChecks as [$table, $column, $sql]) {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        if ($stmt->rowCount() === 0) {
            $pdo->exec($sql);
        }
    }

    // Ensure trial_ends_at and target_date use DATETIME so dates beyond 2038 work in MySQL 8+
    $pdo->exec("ALTER TABLE users MODIFY COLUMN trial_ends_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    $pdo->exec("ALTER TABLE events MODIFY COLUMN target_date DATETIME NULL");
    $pdo->exec("ALTER TABLE events MODIFY COLUMN revealed_gender ENUM('boy', 'girl', 'twins_boys', 'twins_girls', 'twins_mixed') DEFAULT 'girl'");

    // Optional admin seeding only when configured in env.php
    $adminSeeded = false;
    $adminEmail = strtolower(trim((string) envVal('ADMIN_EMAIL', '')));
    $adminPassword = (string) envVal('ADMIN_PASSWORD', '');
    if ($adminEmail !== '' && $adminPassword !== '') {
        $stmtAdmin = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmtAdmin->execute([$adminEmail]);
        $hash = password_hash($adminPassword, PASSWORD_BCRYPT);
        $lifetimeDate = '2099-12-31 23:59:59';

        if ($stmtAdmin->rowCount() === 0) {
            $stmtInsert = $pdo->prepare("INSERT INTO users (email, password_hash, trial_ends_at, subscription_status) VALUES (?, ?, ?, 'active')");
            $stmtInsert->execute([$adminEmail, $hash, $lifetimeDate]);
        } else {
            $stmtUpdate = $pdo->prepare("UPDATE users SET password_hash = ?, trial_ends_at = ?, subscription_status = 'active' WHERE email = ?");
            $stmtUpdate->execute([$hash, $lifetimeDate, $adminEmail]);
        }
        $adminSeeded = true;
    }

    jsonResponse([
        'success' => true,
        'message' => 'تم إنشاء وتحديث جداول قاعدة البيانات بنجاح',
        'admin_seeded' => $adminSeeded,
        'tables' => ['users', 'events', 'settings', 'predictions', 'live_chat', 'reactions', 'presence', 'payments', 'password_resets']
    ]);
} catch (PDOException $e) {
    error_log('Migration error: ' . $e->getMessage());
    jsonResponse([
        'error' => 'فشل ترحيل قاعدة البيانات',
        'migration_error' => $e->getMessage()
    ], 500);
}

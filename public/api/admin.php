<?php
/**
 * Super Admin API
 * GET  /api/admin.php → إحصائيات المنصة وقائمة المستخدمين والاحتفاليات
 * POST /api/admin.php → تمديد / تفعيل / إيقاف اشتراك مستخدم (action: extend | expire)
 */

require_once 'config.php';

$userId = requireAuth();

$stmtMe = $pdo->prepare("SELECT id, email FROM users WHERE id = ?");
$stmtMe->execute([$userId]);
$me = $stmtMe->fetch();

$adminEmail = strtolower(trim((string) envVal('ADMIN_EMAIL', 'watin@baby.com')));
if (!$me || $adminEmail === '' || strtolower(trim((string) $me['email'])) !== $adminEmail) {
    jsonResponse(['error' => 'غير مصرح لك بالوصول إلى لوحة إدارة المنصة'], 403);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $statsRow = $pdo->query("SELECT 
        COUNT(*) AS total_users,
        SUM(CASE WHEN subscription_status = 'active' AND trial_ends_at > NOW() THEN 1 ELSE 0 END) AS active_users,
        SUM(CASE WHEN subscription_status = 'trial' AND trial_ends_at > NOW() THEN 1 ELSE 0 END) AS trial_users,
        SUM(CASE WHEN subscription_status = 'expired' OR trial_ends_at <= NOW() THEN 1 ELSE 0 END) AS expired_users
        FROM users")->fetch();

    $eventsCount = (int) $pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
    $predictionsCount = (int) $pdo->query("SELECT COUNT(*) FROM predictions")->fetchColumn();

    $revenue = 0.0;
    try {
        $revRow = $pdo->query("SELECT COALESCE(SUM(amount), 0) AS total_revenue FROM payments WHERE status IN ('CAPTURED', 'PAID', 'paid', 'captured')")->fetch();
        $revenue = (float) ($revRow['total_revenue'] ?? 0);
    } catch (PDOException $e) {
        $revenue = 0.0;
    }

    $stmtUsers = $pdo->query("SELECT 
        u.id,
        u.email,
        u.subscription_status,
        u.trial_ends_at,
        u.created_at,
        e.id AS event_id,
        e.slug,
        e.baby_name,
        e.revealed_gender,
        e.target_date,
        (SELECT COUNT(*) FROM predictions p WHERE p.event_id = e.id) AS predictions_count
        FROM users u
        LEFT JOIN events e ON e.user_id = u.id
        ORDER BY u.id DESC");
    $users = $stmtUsers->fetchAll();

    jsonResponse([
        'success' => true,
        'stats' => [
            'total_users' => intval($statsRow['total_users'] ?? 0),
            'active_users' => intval($statsRow['active_users'] ?? 0),
            'trial_users' => intval($statsRow['trial_users'] ?? 0),
            'expired_users' => intval($statsRow['expired_users'] ?? 0),
            'total_events' => $eventsCount,
            'total_predictions' => $predictionsCount,
            'total_revenue' => $revenue,
        ],
        'users' => $users,
    ]);
}

if ($method === 'POST') {
    $data = getJsonInput();
    $action = sanitize($data['action'] ?? '');
    $targetUserId = intval($data['user_id'] ?? 0);

    if ($targetUserId <= 0) {
        jsonResponse(['error' => 'معرف المستخدم غير صالح'], 400);
    }

    $stmtTarget = $pdo->prepare("SELECT id, email, trial_ends_at FROM users WHERE id = ?");
    $stmtTarget->execute([$targetUserId]);
    $targetUser = $stmtTarget->fetch();
    if (!$targetUser) {
        jsonResponse(['error' => 'المستخدم غير موجود'], 404);
    }

    if ($action === 'extend') {
        $days = intval($data['days'] ?? 30);
        if ($days <= 0) {
            $days = 30;
        }

        if ($days >= 3650) {
            $newEndsAt = '2099-12-31 23:59:59';
            $stmt = $pdo->prepare("UPDATE users SET subscription_status = 'active', trial_ends_at = ? WHERE id = ?");
            $stmt->execute([$newEndsAt, $targetUserId]);
        } else {
            $stmt = $pdo->prepare("UPDATE users 
                SET subscription_status = 'active', 
                    trial_ends_at = DATE_ADD(GREATEST(NOW(), trial_ends_at), INTERVAL ? DAY) 
                WHERE id = ?");
            $stmt->execute([$days, $targetUserId]);
        }

        $stmtReload = $pdo->prepare("SELECT subscription_status, trial_ends_at FROM users WHERE id = ?");
        $stmtReload->execute([$targetUserId]);
        $updated = $stmtReload->fetch();

        jsonResponse([
            'success' => true,
            'message' => "تم تفعيل وتمديد الاشتراك بنجاح ({$days} يوم)",
            'subscription_status' => $updated['subscription_status'] ?? 'active',
            'trial_ends_at' => $updated['trial_ends_at'] ?? null,
        ]);
    }

    if ($action === 'expire') {
        if (strtolower(trim((string) $targetUser['email'])) === $adminEmail) {
            jsonResponse(['error' => 'لا يمكن إيقاف حساب المشرف العام'], 400);
        }

        $stmt = $pdo->prepare("UPDATE users SET subscription_status = 'expired', trial_ends_at = NOW() WHERE id = ?");
        $stmt->execute([$targetUserId]);

        jsonResponse([
            'success' => true,
            'message' => 'تم إيقاف الاشتراك وتعيينه كمنتهي الصلاحية'
        ]);
    }

    jsonResponse(['error' => 'إجراء غير معروف'], 400);
}

jsonResponse(['error' => 'Method not allowed'], 405);

<?php
/**
 * Reactions API (Multi-Tenant)
 * GET  /api/reactions.php?slug=ilan&after=X  → جلب الريأكشنات الجديدة بعد معرف معين لحدث معين
 * POST /api/reactions.php?slug=ilan          → إرسال ريأكشن جديد لحدث معين
 */

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$slug = sanitize($_GET['slug'] ?? '');

if ($slug === '') {
    jsonResponse(['error' => 'الرابط المخصص مطلوب'], 400);
}

$stmt = $pdo->prepare("SELECT e.id, u.subscription_status, u.trial_ends_at 
    FROM events e 
    JOIN users u ON e.user_id = u.id 
    WHERE e.slug = ?");
$stmt->execute([$slug]);
$event = $stmt->fetch();
if (!$event) {
    jsonResponse(['error' => 'الحدث المخصص غير موجود'], 404);
}
$eventId = intval($event['id']);

// تنظيف الريأكشنات القديمة (أكثر من ساعة) قبل إرسال الرد
if (rand(1, 100) === 1) {
    $pdo->exec("DELETE FROM reactions WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)");
}

switch ($method) {
    case 'GET':
        $afterId = intval($_GET['after'] ?? 0);

        $stmt = $pdo->prepare("SELECT id, emoji, 
            UNIX_TIMESTAMP(created_at) * 1000 as ts 
            FROM reactions 
            WHERE event_id = ? AND id > ? 
            ORDER BY id ASC 
            LIMIT 20");
        $stmt->execute([$eventId, $afterId]);

        $reactions = $stmt->fetchAll();
        jsonResponse($reactions);
        break;

    case 'POST':
        if (isEventExpired($event)) {
            jsonResponse(['error' => 'انتهت صلاحية اشتراك هذه الاحتفالية'], 403);
        }

        $data = getJsonInput();
        $emoji = trim((string) ($data['emoji'] ?? ''));

        if ($emoji === '' || mb_strlen($emoji) > 10) {
            jsonResponse(['error' => 'Invalid emoji'], 400);
        }

        $stmt = $pdo->prepare("INSERT INTO reactions (event_id, emoji) VALUES (?, ?)");
        $stmt->execute([$eventId, $emoji]);

        jsonResponse([
            'success' => true,
            'id' => intval($pdo->lastInsertId())
        ], 201);
        break;

    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}

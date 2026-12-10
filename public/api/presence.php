<?php
/**
 * Presence API (تتبع المتواجدين - Multi-Tenant)
 * GET    /api/presence.php?slug=ilan                   → عدد المتواجدين حالياً في حدث معين
 * POST   /api/presence.php?slug=ilan                   → تحديث حالة التواجد (heartbeat) لحدث معين
 * POST   /api/presence.php?slug=ilan&action=leave      → إزالة جلسة عبر sendBeacon عند إغلاق الصفحة
 * DELETE /api/presence.php?slug=ilan&session=X         → إزالة جلسة لحدث معين
 */

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$slug = sanitize($_GET['slug'] ?? '');

if ($slug === '') {
    jsonResponse(['error' => 'الرابط المخصص مطلوب'], 400);
}

$stmt = $pdo->prepare("SELECT id FROM events WHERE slug = ?");
$stmt->execute([$slug]);
$event = $stmt->fetch();
if (!$event) {
    jsonResponse(['error' => 'الحدث المخصص غير موجود'], 404);
}
$eventId = intval($event['id']);

// اعتبر المستخدم متواجد إذا آخر heartbeat كان خلال 60 ثانية
$ACTIVE_WINDOW = 60;

// تنظيف الجلسات المنتهية (أكثر من 5 دقائق) قبل الإرجاع
if (rand(1, 20) === 1) {
    $pdo->exec("DELETE FROM presence WHERE last_seen < DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
}

switch ($method) {
    case 'GET':
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM presence 
            WHERE event_id = ? AND last_seen >= DATE_SUB(NOW(), INTERVAL ? SECOND)");
        $stmt->execute([$eventId, $ACTIVE_WINDOW]);
        $result = $stmt->fetch();

        jsonResponse(['count' => intval($result['count'])]);
        break;

    case 'POST':
        $data = getJsonInput();

        if (($_GET['action'] ?? '') === 'leave') {
            $sessionId = mb_substr(sanitize($_GET['session'] ?? ($data['sessionId'] ?? '')), 0, 50);
            if ($sessionId !== '') {
                $stmt = $pdo->prepare("DELETE FROM presence WHERE session_id = ? AND event_id = ?");
                $stmt->execute([$sessionId, $eventId]);
            }
            jsonResponse(['success' => true]);
        }

        $sessionId = mb_substr(sanitize($data['sessionId'] ?? ''), 0, 50);
        if ($sessionId === '') {
            jsonResponse(['error' => 'Session ID required'], 400);
        }

        $stmt = $pdo->prepare("INSERT INTO presence (session_id, event_id, last_seen) 
            VALUES (?, ?, NOW()) 
            ON DUPLICATE KEY UPDATE event_id = ?, last_seen = NOW()");
        $stmt->execute([$sessionId, $eventId, $eventId]);

        jsonResponse(['success' => true]);
        break;

    case 'DELETE':
        $sessionId = mb_substr(sanitize($_GET['session'] ?? ''), 0, 50);
        if ($sessionId !== '') {
            $stmt = $pdo->prepare("DELETE FROM presence WHERE session_id = ? AND event_id = ?");
            $stmt->execute([$sessionId, $eventId]);
        }
        jsonResponse(['success' => true]);
        break;

    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}

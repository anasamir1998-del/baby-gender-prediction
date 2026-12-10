<?php
/**
 * Live Chat API (Multi-Tenant)
 * GET  /api/chat.php?slug=ilan            → جلب آخر 50 رسالة لحدث معين
 * GET  /api/chat.php?slug=ilan&after=X    → جلب الرسائل الجديدة بعد معرف معين لحدث معين
 * POST /api/chat.php?slug=ilan            → إرسال رسالة جديدة لحدث معين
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

switch ($method) {
    case 'GET':
        if (isset($_GET['after'])) {
            $afterId = intval($_GET['after']);
            $stmt = $pdo->prepare("SELECT id, name, text, sender_id, 
                UNIX_TIMESTAMP(created_at) * 1000 as ts 
                FROM live_chat 
                WHERE event_id = ? AND id > ? 
                ORDER BY id ASC 
                LIMIT 50");
            $stmt->execute([$eventId, $afterId]);
            $messages = $stmt->fetchAll();
        } else {
            $stmt = $pdo->prepare("SELECT id, name, text, sender_id, 
                UNIX_TIMESTAMP(created_at) * 1000 as ts 
                FROM live_chat 
                WHERE event_id = ? 
                ORDER BY id DESC 
                LIMIT 50");
            $stmt->execute([$eventId]);
            $messages = array_reverse($stmt->fetchAll());
        }

        jsonResponse($messages);
        break;

    case 'POST':
        if (isEventExpired($event)) {
            jsonResponse(['error' => 'انتهت صلاحية اشتراك هذه الاحتفالية'], 403);
        }

        $data = getJsonInput();
        $name = mb_substr(sanitize($data['name'] ?? ''), 0, 60);
        $text = mb_substr(sanitize($data['text'] ?? ''), 0, 300);
        $senderId = mb_substr(sanitize($data['senderId'] ?? ''), 0, 50);

        if ($text === '') {
            jsonResponse(['error' => 'النص مطلوب'], 400);
        }
        if ($name === '') {
            $name = 'زائر';
        }
        if ($senderId === '') {
            $senderId = 'unknown';
        }

        $stmt = $pdo->prepare("INSERT INTO live_chat (event_id, name, text, sender_id) VALUES (?, ?, ?, ?)");
        $stmt->execute([$eventId, $name, $text, $senderId]);

        jsonResponse([
            'success' => true,
            'id' => intval($pdo->lastInsertId())
        ], 201);
        break;

    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}

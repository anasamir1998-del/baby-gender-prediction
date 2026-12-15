<?php
/**
 * Combined Lightweight Live Polling API (Multi-Tenant)
 * GET /api/poll.php?slug=ilan&after_chat=0&after_reaction=0
 */

require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['error' => 'Method not allowed'], 405);
}

$slug = sanitize($_GET['slug'] ?? '');
if ($slug === '') {
    jsonResponse(['error' => 'الرابط المخصص مطلوب'], 400);
}

$afterChat = max(0, intval($_GET['after_chat'] ?? 0));
$afterReaction = max(0, intval($_GET['after_reaction'] ?? 0));

$queryFull = "SELECT e.id, e.user_id, e.baby_name, e.sub_baby_name, e.revealed_gender, e.target_date, e.card_theme, e.reveal_mode, e.music_enabled, e.trivia_questions, (e.custom_card_image IS NOT NULL AND e.custom_card_image != '') AS has_custom_card, u.subscription_status, u.trial_ends_at 
    FROM events e 
    JOIN users u ON e.user_id = u.id 
    WHERE e.slug = ?";

$queryFallback = "SELECT e.id, e.user_id, e.baby_name, e.sub_baby_name, e.revealed_gender, e.target_date, (e.custom_card_image IS NOT NULL AND e.custom_card_image != '') AS has_custom_card, u.subscription_status, u.trial_ends_at 
    FROM events e 
    JOIN users u ON e.user_id = u.id 
    WHERE e.slug = ?";

try {
    $stmt = $pdo->prepare($queryFull);
    $stmt->execute([$slug]);
    $event = $stmt->fetch();
} catch (PDOException $e) {
    if ($e->getCode() === '42S22') {
        $stmt = $pdo->prepare($queryFallback);
        $stmt->execute([$slug]);
        $event = $stmt->fetch();
    } else {
        throw $e;
    }
}

if (!$event) {
    jsonResponse(['error' => 'الاحتفالية غير موجودة'], 404);
}

$eventId = intval($event['id']);
$now = time();
$targetTs = !empty($event['target_date']) ? strtotime($event['target_date']) : null;
$isRevealed = ($targetTs !== null && $targetTs !== false && $now >= $targetTs);
$keepsakeMode = false;

if (isEventExpired($event)) {
    if ($event['subscription_status'] !== 'expired') {
        $update = $pdo->prepare("UPDATE users SET subscription_status = 'expired' WHERE id = ?");
        $update->execute([$event['user_id']]);
    }
    if (!$isRevealed) {
        jsonResponse([
            'success' => false,
            'status' => 'expired',
            'message' => 'عذراً، انتهت صلاحية اشتراك هذه الاحتفالية.'
        ]);
    }
    $keepsakeMode = true;
}

// 1. Stats
$stmtStats = $pdo->prepare("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN gender = 'boy' THEN 1 ELSE 0 END) as boys,
    SUM(CASE WHEN gender = 'girl' THEN 1 ELSE 0 END) as girls
    FROM predictions WHERE event_id = ?");
$stmtStats->execute([$eventId]);
$statsRow = $stmtStats->fetch();

// 2. Active viewers (60s window)
$stmtPresence = $pdo->prepare("SELECT COUNT(*) as count FROM presence 
    WHERE event_id = ? AND last_seen >= DATE_SUB(NOW(), INTERVAL 60 SECOND)");
$stmtPresence->execute([$eventId]);
$viewersRow = $stmtPresence->fetch();

// 3. New chat messages
if ($afterChat > 0) {
    $stmtChat = $pdo->prepare("SELECT id, name, text, sender_id, UNIX_TIMESTAMP(created_at) * 1000 as ts 
        FROM live_chat 
        WHERE event_id = ? AND id > ? 
        ORDER BY id ASC LIMIT 50");
    $stmtChat->execute([$eventId, $afterChat]);
    $chatMessages = $stmtChat->fetchAll();
} else {
    $stmtChat = $pdo->prepare("SELECT id, name, text, sender_id, UNIX_TIMESTAMP(created_at) * 1000 as ts 
        FROM live_chat 
        WHERE event_id = ? 
        ORDER BY id DESC LIMIT 50");
    $stmtChat->execute([$eventId]);
    $chatMessages = array_reverse($stmtChat->fetchAll());
}

// 4. New reactions
$stmtReact = $pdo->prepare("SELECT id, emoji, UNIX_TIMESTAMP(created_at) * 1000 as ts 
    FROM reactions 
    WHERE event_id = ? AND id > ? 
    ORDER BY id ASC LIMIT 20");
$stmtReact->execute([$eventId, $afterReaction]);
$reactions = $stmtReact->fetchAll();

$revealPayload = null;
if ($isRevealed) {
    $revealPayload = [
        'baby_name' => $event['baby_name'],
        'sub_baby_name' => $event['sub_baby_name'],
        'revealed_gender' => $event['revealed_gender'],
        'card_theme' => $event['card_theme'] ?? 'auto',
        'has_custom_card' => (bool) $event['has_custom_card'],
    ];
}

jsonResponse([
    'success' => true,
    'server_time_ms' => (int) round(microtime(true) * 1000),
    'target_date' => $event['target_date'],
    'target_date_iso' => formatTargetDateIso($event['target_date']),
    'reveal_mode' => $event['reveal_mode'] ?? 'auto',
    'music_enabled' => isset($event['music_enabled']) ? (bool) intval($event['music_enabled']) : true,
    'is_revealed' => $isRevealed,
    'keepsake_mode' => $keepsakeMode,
    'reveal' => $revealPayload,
    'stats' => [
        'total' => intval($statsRow['total'] ?? 0),
        'boys' => intval($statsRow['boys'] ?? 0),
        'girls' => intval($statsRow['girls'] ?? 0),
    ],
    'viewers' => intval($viewersRow['count'] ?? 0),
    'chat' => $chatMessages,
    'reactions' => $reactions,
]);

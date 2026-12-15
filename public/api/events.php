<?php
/**
 * Events API
 * GET    /api/events.php?slug=ilan                  → جلب بيانات احتفالية عامة بالـ slug (بدون كشف المفاجأة قبل انتهاء العد)
 * GET    /api/events.php?slug=ilan&include_card=1   → جلب صورة البطاقة المخصصة عند الكشف فقط
 * GET    /api/events.php                            → جلب بيانات احتفالية المستخدم الحالي (يحتاج تسجيل دخول)
 * POST   /api/events.php                            → إنشاء أو تعديل بيانات الاحتفالية (يحتاج تسجيل دخول)
 */

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

$ALLOWED_GENDERS = ['boy', 'girl', 'twins_boys', 'twins_girls', 'twins_mixed'];
$ALLOWED_THEMES = ['auto', 'girl_garden', 'girl_boho', 'boy_balloon', 'boy_royal'];
$ALLOWED_MODES = ['auto', 'balloon'];

function ensureEventFeatureColumns(PDO $pdo) {
    $checks = [
        ['card_theme', "ALTER TABLE events ADD COLUMN card_theme VARCHAR(30) DEFAULT 'auto'"],
        ['reveal_mode', "ALTER TABLE events ADD COLUMN reveal_mode ENUM('auto', 'balloon') DEFAULT 'auto'"],
        ['music_enabled', "ALTER TABLE events ADD COLUMN music_enabled TINYINT(1) DEFAULT 1"],
        ['trivia_questions', "ALTER TABLE events ADD COLUMN trivia_questions TEXT NULL"],
    ];
    foreach ($checks as [$col, $sql]) {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM events LIKE ?");
        $stmt->execute([$col]);
        if ($stmt->rowCount() === 0) {
            $pdo->exec($sql);
        }
    }
    $pdo->exec("ALTER TABLE events MODIFY COLUMN revealed_gender ENUM('boy', 'girl', 'twins_boys', 'twins_girls', 'twins_mixed') DEFAULT 'girl'");
}

// ============ PUBLIC VISITOR FLOW ============
if ($method === 'GET' && isset($_GET['slug'])) {
    $slug = sanitize($_GET['slug']);

    if ($slug === '') {
        jsonResponse(['error' => 'الرابط المخصص مطلوب'], 400);
    }

    $queryPublic = "SELECT e.id, e.user_id, e.slug, e.baby_name, e.sub_baby_name, e.revealed_gender, e.target_date, e.suspense_messages, e.card_theme, e.reveal_mode, e.music_enabled, e.trivia_questions, (e.custom_card_image IS NOT NULL AND e.custom_card_image != '') AS has_custom_card, u.subscription_status, u.trial_ends_at 
        FROM events e 
        JOIN users u ON e.user_id = u.id 
        WHERE e.slug = ?";

    try {
        $stmt = $pdo->prepare($queryPublic);
        $stmt->execute([$slug]);
        $event = $stmt->fetch();
    } catch (PDOException $e) {
        if ($e->getCode() === '42S22') {
            ensureEventFeatureColumns($pdo);
            $stmt = $pdo->prepare($queryPublic);
            $stmt->execute([$slug]);
            $event = $stmt->fetch();
        } else {
            throw $e;
        }
    }

    if (!$event) {
        jsonResponse(['error' => 'الاحتفالية غير موجودة'], 404);
    }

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

    $response = [
        'success' => true,
        'id' => intval($event['id']),
        'target_date' => $event['target_date'],
        'target_date_iso' => formatTargetDateIso($event['target_date']),
        'server_time_ms' => (int) round(microtime(true) * 1000),
        'is_revealed' => $isRevealed,
        'keepsake_mode' => $keepsakeMode,
        'status' => $keepsakeMode ? 'keepsake' : $event['subscription_status'],
        'suspense_messages' => $event['suspense_messages'],
        'reveal_mode' => $event['reveal_mode'] ?: 'auto',
        'music_enabled' => isset($event['music_enabled']) ? (bool) intval($event['music_enabled']) : true,
        'trivia_questions' => $event['trivia_questions'] ?? null,
        'has_custom_card' => (bool) $event['has_custom_card'],
    ];

    if ($isRevealed) {
        $response['baby_name'] = $event['baby_name'];
        $response['sub_baby_name'] = $event['sub_baby_name'];
        $response['revealed_gender'] = $event['revealed_gender'];
        $response['card_theme'] = $event['card_theme'] ?: 'auto';

        if (($_GET['include_card'] ?? '') === '1' && $event['has_custom_card']) {
            $cardStmt = $pdo->prepare("SELECT custom_card_image FROM events WHERE id = ?");
            $cardStmt->execute([intval($event['id'])]);
            $cardRow = $cardStmt->fetch();
            $response['custom_card_image'] = $cardRow ? $cardRow['custom_card_image'] : '';
        }
    }

    jsonResponse($response);
}

// ============ AUTHENTICATED USER FLOW ============
$userId = requireAuth();

switch ($method) {
    case 'GET':
        $stmt = $pdo->prepare("SELECT * FROM events WHERE user_id = ?");
        $stmt->execute([$userId]);
        $event = $stmt->fetch();

        if ($event) {
            $event['target_date_iso'] = formatTargetDateIso($event['target_date']);
            if (empty($event['card_theme'])) $event['card_theme'] = 'auto';
            if (empty($event['reveal_mode'])) $event['reveal_mode'] = 'auto';
            $event['music_enabled'] = isset($event['music_enabled']) ? (bool) intval($event['music_enabled']) : true;
            jsonResponse(['success' => true, 'event' => $event]);
        } else {
            jsonResponse(['success' => true, 'event' => null, 'message' => 'لا توجد احتفالية نشطة لهذا الحساب بعد']);
        }
        break;

    case 'POST':
        $data = getJsonInput();

        $babyName = mb_substr(sanitize($data['baby_name'] ?? 'لم يُحدد'), 0, 100);
        $subBabyName = mb_substr(sanitize($data['sub_baby_name'] ?? ''), 0, 100);
        $rawGender = (string) ($data['revealed_gender'] ?? 'girl');
        $revealedGender = in_array($rawGender, $ALLOWED_GENDERS, true) ? $rawGender : 'girl';
        $rawTheme = (string) ($data['card_theme'] ?? 'auto');
        $cardTheme = in_array($rawTheme, $ALLOWED_THEMES, true) ? $rawTheme : 'auto';
        $rawMode = (string) ($data['reveal_mode'] ?? 'auto');
        $revealMode = in_array($rawMode, $ALLOWED_MODES, true) ? $rawMode : 'auto';
        $musicEnabled = array_key_exists('music_enabled', $data) ? ($data['music_enabled'] ? 1 : 0) : 1;
        $targetDateRaw = trim((string) ($data['target_date'] ?? ''));

        $triviaRaw = $data['trivia_questions'] ?? null;
        $triviaQuestions = null;
        if (is_array($triviaRaw)) {
            $cleanedTrivia = [];
            foreach (array_slice($triviaRaw, 0, 5) as $item) {
                $qText = mb_substr(sanitize($item['question'] ?? ''), 0, 180);
                $optsRaw = is_array($item['options'] ?? null) ? $item['options'] : [];
                $opts = [];
                foreach (array_slice($optsRaw, 0, 4) as $opt) {
                    $cleanOpt = mb_substr(sanitize((string) $opt), 0, 80);
                    if ($cleanOpt !== '') $opts[] = $cleanOpt;
                }
                if ($qText !== '' && count($opts) >= 2) {
                    $correctIdx = max(0, min(count($opts) - 1, intval($item['correct'] ?? 0)));
                    $cleanedTrivia[] = [
                        'question' => $qText,
                        'options' => $opts,
                        'correct' => $correctIdx,
                    ];
                }
            }
            if (!empty($cleanedTrivia)) {
                $triviaQuestions = json_encode($cleanedTrivia, JSON_UNESCAPED_UNICODE);
            }
        }
        $slug = strtolower(trim(sanitize($data['slug'] ?? '')));
        $adminPin = mb_substr(sanitize($data['admin_pin'] ?? '2030'), 0, 20);
        $customCardImage = (string) ($data['custom_card_image'] ?? '');

        if (!isValidCustomCardImage($customCardImage)) {
            jsonResponse(['error' => 'صورة البطاقة المخصصة غير صالحة أو يتجاوز حجمها الحد المسموح (PNG/JPG/WEBP حتى 5MB)'], 400);
        }

        $suspenseMessagesRaw = $data['suspense_messages'] ?? null;
        $suspenseMessages = null;
        if (is_array($suspenseMessagesRaw)) {
            $cleanedMessages = [];
            foreach (array_slice($suspenseMessagesRaw, 0, 20) as $msg) {
                if (isset($msg['text']) && isset($msg['delay'])) {
                    $text = mb_substr(htmlspecialchars(strip_tags(trim((string) $msg['text'])), ENT_QUOTES, 'UTF-8'), 0, 200);
                    $delay = floatval($msg['delay']);
                    if ($delay > 100) {
                        $delay = $delay / 1000;
                    }
                    if ($text !== '' && $delay > 0) {
                        $delay = max(0.5, min(15.0, $delay));
                        $cleanedMessages[] = [
                            'text' => $text,
                            'delay' => $delay
                        ];
                    }
                }
            }
            $suspenseMessages = json_encode($cleanedMessages, JSON_UNESCAPED_UNICODE);
        }

        if ($slug === '') {
            jsonResponse(['error' => 'الرابط المخصص (Slug) مطلوب'], 400);
        }

        if (!preg_match('/^[a-zA-Z0-9_-]{2,50}$/', $slug)) {
            jsonResponse(['error' => 'يجب أن يحتوي الرابط المخصص على أحرف إنجليزية وأرقام وعلامات - أو _ فقط (2 إلى 50 حرفاً)'], 400);
        }

        $stmt = $pdo->prepare("SELECT id FROM events WHERE slug = ? AND user_id != ?");
        $stmt->execute([$slug, $userId]);
        if ($stmt->rowCount() > 0) {
            jsonResponse(['error' => 'هذا الرابط المخصص محجوز بالفعل لاحتفالية أخرى، اختر اسماً آخر'], 400);
        }

        if ($targetDateRaw === '') {
            jsonResponse(['error' => 'تاريخ الكشف والعد التنازلي مطلوب'], 400);
        }

        $ts = strtotime($targetDateRaw);
        if ($ts === false) {
            jsonResponse(['error' => 'تاريخ الكشف غير صالح'], 400);
        }
        $targetDate = date('Y-m-d H:i:s', $ts);

        $stmt = $pdo->prepare("SELECT id FROM events WHERE user_id = ?");
        $stmt->execute([$userId]);
        $existingEvent = $stmt->fetch();

        $saveFn = function () use ($pdo, $existingEvent, $slug, $babyName, $subBabyName, $revealedGender, $targetDate, $adminPin, $suspenseMessages, $customCardImage, $cardTheme, $revealMode, $musicEnabled, $triviaQuestions, $userId) {
            if ($existingEvent) {
                $update = $pdo->prepare("UPDATE events 
                    SET slug = ?, baby_name = ?, sub_baby_name = ?, revealed_gender = ?, target_date = ?, admin_pin = ?, suspense_messages = ?, custom_card_image = ?, card_theme = ?, reveal_mode = ?, music_enabled = ?, trivia_questions = ? 
                    WHERE user_id = ?");
                $update->execute([$slug, $babyName, $subBabyName, $revealedGender, $targetDate, $adminPin, $suspenseMessages, $customCardImage, $cardTheme, $revealMode, $musicEnabled, $triviaQuestions, $userId]);

                return [
                    'success' => true,
                    'message' => 'تم تحديث بيانات الاحتفالية بنجاح!',
                    'event_id' => intval($existingEvent['id'])
                ];
            }

            $insert = $pdo->prepare("INSERT INTO events (user_id, slug, baby_name, sub_baby_name, revealed_gender, target_date, admin_pin, suspense_messages, custom_card_image, card_theme, reveal_mode, music_enabled, trivia_questions) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $insert->execute([$userId, $slug, $babyName, $subBabyName, $revealedGender, $targetDate, $adminPin, $suspenseMessages, $customCardImage, $cardTheme, $revealMode, $musicEnabled, $triviaQuestions]);

            return [
                'success' => true,
                'message' => 'تم إنشاء الاحتفالية بنجاح! 🎉',
                'event_id' => intval($pdo->lastInsertId())
            ];
        };

        try {
            jsonResponse($saveFn());
        } catch (PDOException $e) {
            if ($e->getCode() === '42S22' || $e->getCode() === '01000') {
                try {
                    ensureEventFeatureColumns($pdo);
                    jsonResponse($saveFn());
                } catch (PDOException $e2) {
                    error_log('Event save retry error: ' . $e2->getMessage());
                    jsonResponse(['error' => 'فشلت معالجة الطلب، يرجى المحاولة مرة أخرى'], 500);
                }
            }
            error_log('Event save error: ' . $e->getMessage());
            jsonResponse(['error' => 'فشلت معالجة الطلب، يرجى المحاولة مرة أخرى'], 500);
        }
        break;

    default:
        jsonResponse(['error' => 'Method not allowed'], 405);
}

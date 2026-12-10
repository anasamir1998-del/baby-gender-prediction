<?php
/**
 * Settings API
 * GET  /api/settings.php?key=targetDate&slug=... → جلب إعداد
 * POST /api/settings.php                         → حفظ إعداد (يتطلب تسجيل دخول المالك)
 */

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($method) {
        case 'GET':
            $key = sanitize($_GET['key'] ?? 'targetDate');
            $slug = sanitize($_GET['slug'] ?? '');

            if ($key === 'targetDate' && $slug !== '') {
                $stmtEvent = $pdo->prepare("SELECT target_date FROM events WHERE slug = ?");
                $stmtEvent->execute([$slug]);
                $event = $stmtEvent->fetch();
                if ($event && !empty($event['target_date'])) {
                    jsonResponse([
                        'key' => $key,
                        'value' => $event['target_date'],
                        'target_date_iso' => formatTargetDateIso($event['target_date'])
                    ]);
                }
            }

            $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
            $stmt->execute([$key]);
            $result = $stmt->fetch();

            if ($result) {
                jsonResponse([
                    'key' => $key,
                    'value' => $result['setting_value'],
                    'target_date_iso' => $key === 'targetDate' ? formatTargetDateIso($result['setting_value']) : null
                ]);
            } else {
                jsonResponse(['key' => $key, 'value' => null, 'target_date_iso' => null]);
            }
            break;

        case 'POST':
            $userId = requireAuth();
            $data = getJsonInput();
            $key = sanitize($data['key'] ?? 'targetDate');
            $value = trim((string) ($data['value'] ?? ''));
            $slug = strtolower(trim(sanitize($data['slug'] ?? '')));

            if ($slug === '') {
                jsonResponse(['error' => 'الرابط المخصص (Slug) مطلوب'], 400);
            }

            $stmtCheck = $pdo->prepare("SELECT id FROM events WHERE slug = ? AND user_id = ?");
            $stmtCheck->execute([$slug, $userId]);
            $ownedEvent = $stmtCheck->fetch();
            if (!$ownedEvent) {
                jsonResponse(['error' => 'غير مصرح لك بتعديل إعدادات هذا الحدث'], 403);
            }

            if ($key === 'targetDate') {
                if ($value === '') {
                    jsonResponse(['error' => 'التاريخ والوقت مطلوبان'], 400);
                }

                $mysqlDate = null;
                if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
                    $ts = strtotime($value);
                    if ($ts !== false) {
                        $mysqlDate = date('Y-m-d H:i:s', $ts);
                    }
                } else {
                    $ts = strtotime($value);
                    if ($ts !== false) {
                        $mysqlDate = date('Y-m-d H:i:s', $ts);
                    }
                }

                if ($mysqlDate === null) {
                    jsonResponse(['error' => 'صيغة التاريخ غير صالحة'], 400);
                }

                $stmtEvent = $pdo->prepare("UPDATE events SET target_date = ? WHERE id = ? AND user_id = ?");
                $stmtEvent->execute([$mysqlDate, intval($ownedEvent['id']), $userId]);

                jsonResponse([
                    'success' => true,
                    'message' => 'تم حفظ الموعد بنجاح',
                    'target_date' => $mysqlDate,
                    'target_date_iso' => formatTargetDateIso($mysqlDate)
                ]);
            } else {
                jsonResponse(['error' => 'الإعداد المطلوب غير مدعوم'], 400);
            }
            break;

        default:
            jsonResponse(['error' => 'Method not allowed'], 405);
    }
} catch (PDOException $e) {
    error_log('Settings DB error: ' . $e->getMessage());
    jsonResponse(['error' => 'حدث خطأ في قاعدة البيانات'], 500);
} catch (Exception $e) {
    error_log('Settings error: ' . $e->getMessage());
    jsonResponse(['error' => 'حدث خطأ في الخادم'], 500);
}

<?php
/**
 * Tap Payments Integration API
 * POST /api/payment.php?action=create   → إنشاء معاملة دفع جديدة وإرجاع رابط الدفع
 * GET  /api/payment.php?action=callback → معالجة رد اتصال الدفع بعد إتمامه
 * POST /api/payment.php?action=webhook  → استقبال إشعار Tap في الخلفية (Webhook)
 */

require_once 'config.php';

$TAP_SECRET_KEY = (string) envVal('TAP_SECRET_KEY', '');
$PRICE = 300.00;
$CURRENCY = 'SAR';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

/**
 * Verify charge status against Tap API and activate user's subscription idempotently.
 */
function verifyAndActivateTapCharge(PDO $pdo, string $tapId, string $secretKey): string {
    if (!preg_match('/^[a-zA-Z0-9_-]{5,100}$/', $tapId)) {
        return 'INVALID';
    }
    if ($secretKey === '') {
        return 'CONFIG_MISSING';
    }

    $stmt = $pdo->prepare("SELECT user_id, status FROM payments WHERE charge_id = ?");
    $stmt->execute([$tapId]);
    $payment = $stmt->fetch();

    if (!$payment) {
        return 'NOT_FOUND';
    }

    if ($payment['status'] === 'CAPTURED') {
        return 'CAPTURED';
    }

    $ch = curl_init('https://api.tap.company/v2/charges/' . urlencode($tapId));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $secretKey,
        'Accept: application/json'
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $paymentStatus = 'FAILED';
    if ($response !== false && $httpCode === 200) {
        $responseData = json_decode($response, true);
        $status = $responseData['status'] ?? '';
        if ($status === 'CAPTURED') {
            $paymentStatus = 'CAPTURED';
        }
    }

    $pdo->beginTransaction();
    try {
        $lockStmt = $pdo->prepare("SELECT user_id, status FROM payments WHERE charge_id = ? FOR UPDATE");
        $lockStmt->execute([$tapId]);
        $lockedPayment = $lockStmt->fetch();

        if (!$lockedPayment) {
            $pdo->rollBack();
            return 'NOT_FOUND';
        }

        if ($lockedPayment['status'] === 'CAPTURED') {
            $pdo->commit();
            return 'CAPTURED';
        }

        $updatePayment = $pdo->prepare("UPDATE payments SET status = ? WHERE charge_id = ?");
        $updatePayment->execute([$paymentStatus, $tapId]);

        if ($paymentStatus === 'CAPTURED') {
            $userId = intval($lockedPayment['user_id']);
            $userStmt = $pdo->prepare("SELECT trial_ends_at FROM users WHERE id = ? FOR UPDATE");
            $userStmt->execute([$userId]);
            $userRow = $userStmt->fetch();

            $baseTs = time();
            if ($userRow && !empty($userRow['trial_ends_at'])) {
                $existingTs = strtotime($userRow['trial_ends_at']);
                if ($existingTs !== false && $existingTs > $baseTs) {
                    $baseTs = $existingTs;
                }
            }

            $subscriptionEnds = date('Y-m-d H:i:s', strtotime('+5 days', $baseTs));
            $updateUser = $pdo->prepare("UPDATE users SET subscription_status = 'active', trial_ends_at = ? WHERE id = ?");
            $updateUser->execute([$subscriptionEnds, $userId]);
        }

        $pdo->commit();
        return $paymentStatus;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Payment activation error: ' . $e->getMessage());
        return 'ERROR';
    }
}

switch ($action) {
    case 'create':
        if ($method !== 'POST') {
            jsonResponse(['error' => 'Method not allowed'], 405);
        }

        if ($TAP_SECRET_KEY === '' || $TAP_SECRET_KEY === 'YOUR_TAP_SECRET_KEY_HERE') {
            jsonResponse([
                'error' => 'لم يتم إعداد مفتاح بوابة Tap بعد. يرجى إضافة TAP_SECRET_KEY في ملف env.php على الخادم.',
                'code' => 'TAP_KEY_MISSING'
            ], 400);
        }

        $userId = requireAuth();
        $userEmail = $_SESSION['email'] ?? 'host@example.com';

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        $protocol = $isHttps ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $apiDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/payment.php')), '/');
        $baseUrl = "$protocol://$host$apiDir/payment.php";

        $callbackUrl = $baseUrl . '?action=callback';
        $webhookUrl = $baseUrl . '?action=webhook';

        $payload = [
            "amount" => $PRICE,
            "currency" => $CURRENCY,
            "threeDSecure" => true,
            "save_card" => false,
            "description" => "تفعيل الباقة المميزة لمدة 5 أيام لاحتفالية كشف جنس المولود",
            "statement_descriptor" => "BABY_REVEAL",
            "customer" => [
                "first_name" => "Host",
                "email" => $userEmail
            ],
            "source" => ["id" => "src_all"],
            "redirect" => ["url" => $callbackUrl],
            "post" => ["url" => $webhookUrl]
        ];

        $ch = curl_init('https://api.tap.company/v2/charges');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $TAP_SECRET_KEY,
            'Content-Type: application/json',
            'Accept: application/json'
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            error_log('Tap cURL error: ' . $curlError);
            jsonResponse(['error' => 'فشل الاتصال بخوادم Tap'], 500);
        }

        if ($httpCode !== 200) {
            error_log('Tap HTTP error ' . $httpCode . ': ' . $response);
            jsonResponse(['error' => 'فشل إنشاء فاتورة الدفع من خوادم Tap'], 500);
        }

        $responseData = json_decode($response, true);
        $chargeId = $responseData['id'] ?? '';
        $transactionUrl = $responseData['transaction']['url'] ?? '';

        if ($chargeId === '' || $transactionUrl === '') {
            error_log('Incomplete Tap response: ' . $response);
            jsonResponse(['error' => 'البيانات المسترجعة من Tap غير كاملة'], 500);
        }

        try {
            $stmt = $pdo->prepare("INSERT INTO payments (user_id, charge_id, amount, currency, status) VALUES (?, ?, ?, ?, 'INIT')");
            $stmt->execute([$userId, $chargeId, $PRICE, $CURRENCY]);

            jsonResponse([
                'success' => true,
                'redirect_url' => $transactionUrl
            ]);
        } catch (PDOException $e) {
            error_log('Save payment error: ' . $e->getMessage());
            jsonResponse(['error' => 'فشل حفظ بيانات المعاملة في الخادم'], 500);
        }
        break;

    case 'callback':
        $tapId = trim((string) ($_GET['tap_id'] ?? ''));

        if ($tapId === '' || !preg_match('/^[a-zA-Z0-9_-]{5,100}$/', $tapId)) {
            header("Location: ../dashboard.html?payment=error&msg=missing_id");
            exit;
        }

        $result = verifyAndActivateTapCharge($pdo, $tapId, $TAP_SECRET_KEY);
        if ($result === 'CAPTURED') {
            header("Location: ../dashboard.html?payment=success");
            exit;
        }
        if ($result === 'ERROR' || $result === 'CONFIG_MISSING') {
            header("Location: ../dashboard.html?payment=error");
            exit;
        }

        header("Location: ../dashboard.html?payment=failed");
        exit;
        break;

    case 'webhook':
        if ($method !== 'POST') {
            jsonResponse(['error' => 'Method not allowed'], 405);
        }

        $data = getJsonInput();
        $tapId = trim((string) ($data['id'] ?? ($_GET['tap_id'] ?? '')));

        if ($tapId === '' || !preg_match('/^[a-zA-Z0-9_-]{5,100}$/', $tapId)) {
            jsonResponse(['error' => 'Invalid charge ID'], 400);
        }

        $result = verifyAndActivateTapCharge($pdo, $tapId, $TAP_SECRET_KEY);
        if ($result === 'NOT_FOUND') {
            jsonResponse(['error' => 'Payment record not found'], 404);
        }
        if ($result === 'ERROR' || $result === 'CONFIG_MISSING') {
            jsonResponse(['error' => 'Verification failed'], 500);
        }

        jsonResponse(['success' => true, 'status' => $result], 200);
        break;

    default:
        jsonResponse(['error' => 'Action required or not supported'], 400);
}

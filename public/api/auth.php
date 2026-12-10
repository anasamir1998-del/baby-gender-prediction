<?php
/**
 * Authentication API
 * POST   /api/auth.php?action=register  → تسجيل حساب جديد
 * POST   /api/auth.php?action=login     → تسجيل الدخول
 * GET    /api/auth.php?action=logout    → تسجيل الخروج
 * GET    /api/auth.php?action=status    → التحقق من حالة تسجيل الدخول وصلاحية الحساب
 */

require_once 'config.php';

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

switch ($action) {
    case 'register':
        if ($method !== 'POST') {
            jsonResponse(['error' => 'Method not allowed'], 405);
        }

        $data = getJsonInput();
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        if ($email === '' || $password === '') {
            jsonResponse(['error' => 'البريد الإلكتروني وكلمة المرور مطلوبان'], 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            jsonResponse(['error' => 'البريد الإلكتروني غير صالح'], 400);
        }

        if (strlen($password) < 6) {
            jsonResponse(['error' => 'يجب ألا تقل كلمة المرور عن 6 أحرف'], 400);
        }

        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->rowCount() > 0) {
            jsonResponse(['error' => 'البريد الإلكتروني مسجل بالفعل'], 400);
        }

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        $trialEnds = date('Y-m-d H:i:s', strtotime('+1 hour'));

        try {
            $stmt = $pdo->prepare("INSERT INTO users (email, password_hash, trial_ends_at, subscription_status) VALUES (?, ?, ?, 'trial')");
            $stmt->execute([$email, $passwordHash, $trialEnds]);

            $userId = intval($pdo->lastInsertId());

            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            $_SESSION['email'] = $email;

            jsonResponse([
                'success' => true,
                'message' => 'تم تسجيل الحساب بنجاح وعضوية تجريبية لمدة ساعة واحدة',
                'user' => [
                    'id' => $userId,
                    'email' => $email
                ]
            ], 201);
        } catch (PDOException $e) {
            error_log('Register error: ' . $e->getMessage());
            jsonResponse(['error' => 'حدث خطأ أثناء التسجيل، يرجى المحاولة لاحقاً'], 500);
        }
        break;

    case 'login':
        if ($method !== 'POST') {
            jsonResponse(['error' => 'Method not allowed'], 405);
        }

        $data = getJsonInput();
        $emailInput = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        if ($emailInput === '' || $password === '') {
            jsonResponse(['error' => 'البريد الإلكتروني وكلمة المرور مطلوبان'], 400);
        }

        // Backward compatibility for legacy username-only accounts
        $email = (strpos($emailInput, '@') === false) ? ($emailInput . '@baby.com') : $emailInput;

        $stmt = $pdo->prepare("SELECT id, email, password_hash FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            jsonResponse(['error' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة'], 401);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = intval($user['id']);
        $_SESSION['email'] = $user['email'];

        jsonResponse([
            'success' => true,
            'message' => 'تم تسجيل الدخول بنجاح',
            'user' => [
                'id' => intval($user['id']),
                'email' => $user['email']
            ]
        ]);
        break;

    case 'logout':
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443)
                || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?: '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();

        jsonResponse(['success' => true, 'message' => 'تم تسجيل الخروج بنجاح']);
        break;

    case 'status':
        if (!isset($_SESSION['user_id'])) {
            jsonResponse(['logged_in' => false]);
        }

        $userId = intval($_SESSION['user_id']);
        $stmt = $pdo->prepare("SELECT id, email, trial_ends_at, subscription_status FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            session_destroy();
            jsonResponse(['logged_in' => false]);
        }

        $now = time();
        $trialEndTs = strtotime($user['trial_ends_at']);
        $secondsLeft = $trialEndTs - $now;
        if ($secondsLeft < 0) {
            $secondsLeft = 0;
        }

        $daysLeft = (int) ceil($secondsLeft / 86400);

        if ($secondsLeft >= 86400) {
            $days = (int) ceil($secondsLeft / 86400);
            $timeLeftText = "$days يوم";
        } elseif ($secondsLeft >= 3600) {
            $hours = (int) ceil($secondsLeft / 3600);
            $timeLeftText = "$hours ساعة";
        } else {
            $minutes = (int) ceil($secondsLeft / 60);
            $timeLeftText = "$minutes دقيقة";
        }

        $status = $user['subscription_status'];
        if (($status === 'trial' || $status === 'active') && $secondsLeft <= 0) {
            $status = 'expired';
            $update = $pdo->prepare("UPDATE users SET subscription_status = 'expired' WHERE id = ?");
            $update->execute([$userId]);
        }

        jsonResponse([
            'logged_in' => true,
            'user' => [
                'id' => intval($user['id']),
                'email' => $user['email'],
                'subscription_status' => $status,
                'trial_ends_at' => $user['trial_ends_at'],
                'days_left' => $daysLeft,
                'time_left_text' => $timeLeftText
            ]
        ]);
        break;

    default:
        jsonResponse(['error' => 'Action required or not supported'], 400);
}

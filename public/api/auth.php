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

        $adminEmail = strtolower(trim((string) envVal('ADMIN_EMAIL', 'watin@baby.com')));
        $isSuperAdmin = ($adminEmail !== '' && strtolower(trim((string) $user['email'])) === $adminEmail);

        jsonResponse([
            'logged_in' => true,
            'user' => [
                'id' => intval($user['id']),
                'email' => $user['email'],
                'subscription_status' => $status,
                'trial_ends_at' => $user['trial_ends_at'],
                'days_left' => $daysLeft,
                'time_left_text' => $timeLeftText,
                'is_super_admin' => $isSuperAdmin
            ]
        ]);
        break;

    case 'forgot_password':
        if ($method !== 'POST') {
            jsonResponse(['error' => 'Method not allowed'], 405);
        }

        $data = getJsonInput();
        $emailInput = strtolower(trim((string) ($data['email'] ?? '')));
        if ($emailInput === '') {
            jsonResponse(['error' => 'يرجى إدخال البريد الإلكتروني'], 400);
        }

        $email = (strpos($emailInput, '@') === false) ? ($emailInput . '@baby.com') : $emailInput;
        $stmt = $pdo->prepare("SELECT id, email FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            try {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $codeHash = password_hash($code, PASSWORD_BCRYPT);
                $expiresAt = date('Y-m-d H:i:s', strtotime('+30 minutes'));

                $insertReset = function () use ($pdo, $user, $codeHash, $expiresAt) {
                    $pdo->prepare("UPDATE password_resets SET used = 1 WHERE user_id = ? AND used = 0")->execute([intval($user['id'])]);
                    $ins = $pdo->prepare("INSERT INTO password_resets (user_id, code_hash, expires_at) VALUES (?, ?, ?)");
                    $ins->execute([intval($user['id']), $codeHash, $expiresAt]);
                };

                try {
                    $insertReset();
                } catch (PDOException $e) {
                    if ($e->getCode() === '42S02') {
                        $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
                            id INT AUTO_INCREMENT PRIMARY KEY,
                            user_id INT NOT NULL,
                            code_hash VARCHAR(255) NOT NULL,
                            expires_at DATETIME NOT NULL,
                            used TINYINT(1) DEFAULT 0,
                            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                            INDEX idx_user_expires (user_id, expires_at)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                        $insertReset();
                    } else {
                        throw $e;
                    }
                }

                $subject = '=?UTF-8?B?' . base64_encode('رمز استعادة كلمة المرور - صانع الاحتفاليات') . '?=';
                $body = "مرحباً،\n\nرمز استعادة كلمة المرور الخاص بك هو: $code\nصالح لمدة 30 دقيقة.\n\nإذا لم تطلب ذلك، يمكنك تجاهل هذه الرسالة.";
                $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n";
                @mail($user['email'], $subject, $body, $headers);
            } catch (Exception $e) {
                error_log('Forgot password error: ' . $e->getMessage());
            }
        }

        jsonResponse([
            'success' => true,
            'message' => 'إذا كان البريد مسجلاً لدينا، فقد تم إرسال رمز التحقق المكون من 6 أرقام إليه.'
        ]);
        break;

    case 'reset_password':
        if ($method !== 'POST') {
            jsonResponse(['error' => 'Method not allowed'], 405);
        }

        $data = getJsonInput();
        $emailInput = strtolower(trim((string) ($data['email'] ?? '')));
        $code = trim((string) ($data['code'] ?? ''));
        $newPassword = (string) ($data['new_password'] ?? '');

        if ($emailInput === '' || $code === '' || $newPassword === '') {
            jsonResponse(['error' => 'جميع الحقول مطلوبة'], 400);
        }
        if (strlen($newPassword) < 6) {
            jsonResponse(['error' => 'يجب ألا تقل كلمة المرور الجديدة عن 6 أحرف'], 400);
        }

        $email = (strpos($emailInput, '@') === false) ? ($emailInput . '@baby.com') : $emailInput;
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            jsonResponse(['error' => 'رمز التحقق غير صحيح أو منتهي الصلاحية'], 400);
        }

        try {
            $resetStmt = $pdo->prepare("SELECT id, code_hash, expires_at FROM password_resets WHERE user_id = ? AND used = 0 ORDER BY id DESC LIMIT 1");
            $resetStmt->execute([intval($user['id'])]);
            $resetRow = $resetStmt->fetch();
        } catch (PDOException $e) {
            jsonResponse(['error' => 'رمز التحقق غير صحيح أو منتهي الصلاحية'], 400);
        }

        if (!$resetRow || strtotime($resetRow['expires_at']) < time() || !password_verify($code, $resetRow['code_hash'])) {
            jsonResponse(['error' => 'رمز التحقق غير صحيح أو منتهي الصلاحية'], 400);
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$newHash, intval($user['id'])]);
        $pdo->prepare("UPDATE password_resets SET used = 1 WHERE id = ?")->execute([intval($resetRow['id'])]);

        jsonResponse([
            'success' => true,
            'message' => 'تم تغيير كلمة المرور بنجاح! يمكنك تسجيل الدخول الآن.'
        ]);
        break;

    default:
        jsonResponse(['error' => 'Action required or not supported'], 400);
}

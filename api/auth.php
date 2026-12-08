<?php
/**
 * Solta Hotel Apartment · Operations
 * Authentication Endpoints: /api/login, /api/logout, /api/me
 */

require_once __DIR__ . '/db.php';

// Guarantee writable session path is set before starting session
if (function_exists('getWritableSessionPath')) {
    $wPath = getWritableSessionPath();
    if (!empty($wPath)) {
        @ini_set('session.save_path', $wPath);
        @session_save_path($wPath);
    }
}

initSession();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// 1. GET /api/me
if ($method === 'GET' || $action === 'me') {
    $user = getCurrentUser();
    if (!$user) {
        jsonError('Please sign in (session not found or expired)', 401);
    }

    try {
        $db = getDB();
        // Fetch properties user has access to
        $stmt = $db->query("SELECT id, name, currency, timezone FROM properties");
        $properties = $stmt ? $stmt->fetchAll() : [];

        // Also fetch user's explicit permissions
        $permissions = [];
        if (!empty($user['role_id'])) {
            $permStmt = $db->prepare("SELECT permission_code FROM role_permissions WHERE role_id = ? AND enabled = 1");
            $permStmt->execute([$user['role_id']]);
            $permissions = $permStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        }

        $roleName = getUserRoleName($db, $user);
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        jsonResponse([
            'csrfToken' => $_SESSION['csrf_token'],
            'user' => [
                'id' => $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role_id'],
                'roleName' => $roleName,
                'permissions' => $permissions
            ],
            'properties' => $properties
        ]);
    } catch (Throwable $e) {
        error_log("Failed to fetch user session: " . $e->getMessage());
        jsonError('Failed to fetch user session: ' . $e->getMessage(), 500);
    }
}

// 2. POST /api/login
if ($method === 'POST' && ($action === 'login' || empty($action))) {
    $input = getJsonInput();
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';

    if (empty($email) || empty($password)) {
        jsonError('Email and password are required', 400);
    }

    // Rate limiting: max 5 failed attempts per IP+email within 15 minutes
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $rateKey = hash('sha256', $ip . '|' . strtolower($email));
    $rateDir = function_exists('getWritableSessionPath') ? getWritableSessionPath() : sys_get_temp_dir();
    $rateFile = rtrim($rateDir, '/') . '/rl_' . $rateKey . '.json';
    $now = time();
    $attempts = [];
    if (file_exists($rateFile)) {
        $rawRl = @file_get_contents($rateFile);
        $decodedRl = $rawRl ? json_decode($rawRl, true) : [];
        if (is_array($decodedRl)) {
            $attempts = array_values(array_filter($decodedRl, fn($ts) => ($now - (int)$ts) < 900));
        }
    }
    if (count($attempts) >= 5) {
        jsonError('Too many failed login attempts. Please try again in 15 minutes.', 429);
    }

    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            $attempts[] = $now;
            @file_put_contents($rateFile, json_encode($attempts));
            jsonError('Email or password is incorrect', 401);
        }

        // Verify password using cryptographically secure BCRYPT hash
        $passwordMatches = !empty($user['password_hash']) && password_verify($password, $user['password_hash']);

        if (!$passwordMatches) {
            $attempts[] = $now;
            @file_put_contents($rateFile, json_encode($attempts));
            jsonError('Email or password is incorrect', 401);
        }

        // Clear rate limit on successful login
        if (file_exists($rateFile)) {
            @unlink($rateFile);
        }

        // Session regenerate to prevent fixation
        @session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['role_id'] = $user['role_id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        logAudit($user['property_id'] ?? 'db0a0138-3ec4-4568-ba28-3ffb5bdfad9c', 'auth.login', $user['name'], [
            'ip' => $ip,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);

        $csrf = $_SESSION['csrf_token'];
        @session_write_close();

        jsonResponse(['ok' => true, 'csrfToken' => $csrf], 201);
    } catch (Throwable $e) {
        error_log("Authentication processing error: " . $e->getMessage());
        jsonError('Authentication error: ' . $e->getMessage(), 500);
    }
}

// 3. POST /api/logout
if ($method === 'POST' && $action === 'logout') {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    jsonResponse(['ok' => true]);
}

jsonError('Invalid auth endpoint', 404);

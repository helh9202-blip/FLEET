<?php
declare(strict_types=1);

// Read-only session bridge. Password checking and optional email verification
// stay in the website's existing actions/login.php and actions/login-2fa.php.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/login-2fa.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

if (!empty($_SESSION['login_2fa'])) {
    http_response_code(401);
    echo json_encode([
        'verification_required' => true,
        'csrf' => login_2fa_csrf(),
        'masked_email' => $_SESSION['login_2fa']['masked_email'] ?? 'your registered email',
        'resend_after' => max(0, (int)($_SESSION['login_2fa']['resend_at'] ?? 0) - time()),
        'message' => $_SESSION['login_2fa_message'] ?? null,
    ]);
    unset($_SESSION['login_2fa_message']);
    exit;
}

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['authenticated' => false, 'error' => 'Please sign in.']);
    exit;
}

echo json_encode([
    'authenticated' => true,
    'user' => [
        'id' => (string)$user['id'],
        'email' => $user['email'],
        'name' => $user['name'],
        'role_code' => $user['role_code'],
        'role_name' => $user['role_name'],
        'department' => $user['department'] ?? '',
        'phone' => $user['phone'] ?? '',
        'permissions' => array_values($GLOBALS['current_permissions'] ?? []),
    ],
], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

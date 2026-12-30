<?php

// Shared CORS + session bootstrap for all session-authenticated endpoints.
// Origins here must exactly match the origins the frontend is served from,
// because responses rely on Access-Control-Allow-Credentials.

$rh_allowed_origins = [
    'https://resource-hub-pink.vercel.app',
    'https://resource-hub-dn9t.vercel.app',
    'http://localhost:3000',
    'http://127.0.0.1:3000',
];

$rh_origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($rh_origin, $rh_allowed_origins, true)) {
    header("Access-Control-Allow-Origin: $rh_origin");
    header("Access-Control-Allow-Credentials: true");
}
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Vary: Origin');
header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    // Cross-site cookie (vercel.app frontend -> ethiodeploy.app API) requires
    // SameSite=None, which browsers only honor together with Secure.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'None',
    ]);
    session_start();
}

<?php

$databaseUrl = getenv('DATABASE_URL');

if (!$databaseUrl) {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['error' => 'Server configuration error: DATABASE_URL is missing']);
    exit;
}

$url = parse_url($databaseUrl);
if (empty($url['host']) || empty($url['user']) || !isset($url['path']) || $url['path'] === '/') {
    http_response_code(500);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['error' => 'Server configuration error: DATABASE_URL is malformed']);
    exit;
}

return [
    'host' => $url['host'],
    'port' => $url['port'] ?? 3306,
    'dbname' => ltrim($url['path'], '/'),
    'username' => urldecode($url['user']),
    'password' => urldecode($url['pass'] ?? ''),
];

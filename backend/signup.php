<?php
/**
 * Endpoint adapter — POST /backend/signup.php
 *
 * Thin controller delegating to the Identity & Access component's
 * AuthService::signup. Keeps the original response shape ({result}).
 */
require_once __DIR__ . '/components/common/autoload.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('POST');

$data = RH_Http::jsonBody();

$username = isset($data['user']) ? $data['user'] : '';
$email    = isset($data['email']) ? $data['email'] : '';
$password = isset($data['password']) ? $data['password'] : '';
$confirm = isset($data['confirm_password']) ? $data['confirm_password'] : '';

if ($username === '' || $email === '' || $password === '' || $confirm === '') {
    RH_Http::json(['result' => 'All fields are required'], 400);
}

$signup = AuthService::signup($username, $email, $password, $confirm);

if (!$signup['ok']) {
    // 409 for duplicates, 400 for validation problems.
    $duplicate = in_array($signup['error'], ['Email already registered', 'Username already taken'], true);
    RH_Http::json(['result' => $signup['error']], $duplicate ? 409 : 400);
}

RH_Http::json(['result' => 'Signup successful'], 201);

<?php
/**
 * Endpoint adapter — POST /backend/login.php
 *
 * Thin controller delegating to the Identity & Access component's
 * AuthService. Fixes the original always-success response bug and
 * issues a bearer token on valid credentials. Response shape kept
 * compatible with the existing frontend ({result, user?, token?}).
 */
require_once __DIR__ . '/components/common/autoload.php';

RH_Http::cors();
RH_Http::preflight();
RH_Http::requireMethod('POST');

$data = RH_Http::jsonBody();

$username = isset($data['user']) ? $data['user'] : '';
$email    = isset($data['email']) ? $data['email'] : '';
$password = isset($data['password']) ? $data['password'] : '';

if ($username === '' || $email === '' || $password === '') {
    RH_Http::json(['result' => 'All fields are required!'], 400);
}

$auth = AuthService::login($username, $email, $password);

if (!$auth['ok']) {
    RH_Http::json(['result' => $auth['error']], 401);
}

RH_Http::json([
    'result' => 'Logged in successfully!',
    'token'  => $auth['token'],
    'user'   => $auth['user'],
], 200);

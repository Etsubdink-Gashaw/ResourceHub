<?php
/**
 * Unit tests — Identity & Access component.
 * Runs inside the disposable resourcehub_test database.
 */

describe('Identity & Access: signup');

it('registers a student with the forced student role');
$created = AuthService::signup('unit_student', 'unit_student@example.com', 'Password123', 'Password123');
assert_true($created['ok'], 'signup should succeed');

it('rejects duplicate username');
$dupUser = AuthService::signup('unit_student', 'other@example.com', 'Password123', 'Password123');
assert_false($dupUser['ok']);
assert_contains($dupUser['error'], 'Username already taken');

it('rejects duplicate email');
$dupEmail = AuthService::signup('unit_other', 'unit_student@example.com', 'Password123', 'Password123');
assert_false($dupEmail['ok']);
assert_contains($dupEmail['error'], 'Email already registered');

it('rejects weak input');
assert_false(AuthService::signup('ab', 'unit_short@example.com', 'Password123', 'Password123')['ok']);
assert_false(AuthService::signup('unit_bad', 'not-an-email', 'Password123', 'Password123')['ok']);
assert_false(AuthService::signup('unit_bad', 'unit_bad@example.com', 'Password123', 'Password12x')['ok']);

describe('Identity & Access: role fixtures');

it('creates contributor and admin fixtures with verifiable hashes');
$pdo = RH_DB::get();
$fixtures = [
    ['unit_contrib', 'unit_contrib@example.com', 'contributor'],
    ['unit_admin',   'unit_admin@example.com',   'admin'],
];
foreach ($fixtures as [$name, $email, $role]) {
    $stmt = $pdo->prepare('INSERT INTO login (username, email, password, role) VALUES (?, ?, ?, ?)');
    $stmt->execute([$name, $email, password_hash('Password123', PASSWORD_DEFAULT), $role]);
}
$roles = $pdo->query("SELECT username, role FROM login WHERE username LIKE 'unit_%' ORDER BY id")->fetchAll();
assert_equals(3, count($roles));

describe('Identity & Access: login');

it('succeeds with valid credentials and returns token and role');
$login = AuthService::login('unit_student', 'unit_student@example.com', 'Password123');
assert_true($login['ok']);
assert_not_null($login['token']);
assert_equals('student', $login['user']['role']);
assert_equals('unit_student', $login['user']['username']);

it('rejects wrong password, email, and username without leaking a user row');
assert_contains(AuthService::login('unit_student', 'unit_student@example.com', 'WrongPass123')['error'], 'Invalid password!');
assert_contains(AuthService::login('unit_student', 'wrong@example.com', 'Password123')['error'], 'Invalid email!');
$missing = AuthService::login('no_such_user', 'x@example.com', 'Password123');
assert_false($missing['ok']);
assert_false(isset($missing['user']));

it('rejects inactive accounts');
$pdo->prepare("UPDATE login SET status='inactive' WHERE username='unit_student'")->execute();
$inactive = AuthService::login('unit_student', 'unit_student@example.com', 'Password123');
assert_false($inactive['ok']);
assert_contains($inactive['error'], 'inactive');
$pdo->prepare("UPDATE login SET status='active' WHERE username='unit_student'")->execute();

it('verifies password hash round trips');
$row = $pdo->query("SELECT password FROM login WHERE username='unit_student' LIMIT 1")->fetch();
assert_true(password_verify('Password123', $row['password']));
assert_false(password_verify('WrongPass123', $row['password']));

describe('Identity & Access: tokens');

it('round-trips claims and rejects tampering');
$token = TokenService::issue(['uid' => 42, 'role' => 'admin']);
$claims = TokenService::verify($token);
assert_equals(42, $claims['uid']);
assert_equals('admin', $claims['role']);
assert_null(TokenService::verify($token . 'x'));
assert_null(TokenService::verify('not-a-token'));
assert_null(TokenService::verify('a.b.c'));

describe('Identity & Access: IAuthorization permissions');

$studentId   = (int) $pdo->query("SELECT id FROM login WHERE username='unit_student' LIMIT 1")->fetch()['id'];
$contribId   = (int) $pdo->query("SELECT id FROM login WHERE username='unit_contrib' LIMIT 1")->fetch()['id'];
$adminId     = (int) $pdo->query("SELECT id FROM login WHERE username='unit_admin' LIMIT 1")->fetch()['id'];

it('grants download to every active role');
assert_true(PermissionService::checkPermission($studentId, 'download'));
assert_true(PermissionService::checkPermission($contribId, 'download'));
assert_true(PermissionService::checkPermission($adminId, 'download'));

it('scopes submit_resource to contributor and admin');
assert_false(PermissionService::checkPermission($studentId, 'submit_resource'));
assert_true(PermissionService::checkPermission($contribId, 'submit_resource'));
assert_true(PermissionService::checkPermission($adminId, 'submit_resource'));

it('scopes review_submissions and view_reports to admin');
assert_false(PermissionService::checkPermission($contribId, 'review_submissions'));
assert_true(PermissionService::checkPermission($adminId, 'review_submissions'));
assert_false(PermissionService::checkPermission($contribId, 'view_reports'));
assert_true(PermissionService::checkPermission($adminId, 'view_reports'));

it('denies unknown users and unknown permissions');
assert_false(PermissionService::checkPermission(999999, 'download'));
assert_false(PermissionService::checkPermission($adminId, 'no_such_permission'));

describe('Identity & Access: IUserStatistics');

$stats = UserStatistics::getUserStatistics();
it('reports totals by role and status');
assert_equals(3, $stats['total_users']);
assert_equals(3, count($stats['by_role']));
assert_equals(1, count($stats['by_status']));
assert_equals('active', $stats['by_status'][0]['status']);

it('exposes account summaries without password material');
$summary = AuthService::getUserSummary($adminId);
assert_equals('unit_admin', $summary['username']);
assert_equals('admin', $summary['role']);
assert_false(array_key_exists('password', $summary));
assert_null(AuthService::getUserSummary(999999));

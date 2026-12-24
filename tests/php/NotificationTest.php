<?php
/**
 * Unit tests — Notification component.
 * Runs inside the disposable resourcehub_test database.
 */

describe('Notification: delivery');

it('stores a sent notification for the recipient');
$userId = (int) RH_DB::get()->query("SELECT id FROM login WHERE username = 'unit_student' LIMIT 1")->fetch()['id'];
$otherId = (int) RH_DB::get()->query("SELECT id FROM login WHERE username = 'unit_contrib' LIMIT 1")->fetch()['id'];

$id = NotificationService::sendNotification($userId, 'unit notice');
assert_true($id > 0);

$items = NotificationService::getNotificationsForUser($userId);
assert_true(count($items) >= 1);
assert_equals('unit notice', $items[0]['message']);
assert_false($items[0]['is_read']);

it('tracks unread counts per user');
assert_true(NotificationService::unreadCount($userId) >= 1);
assert_equals(0, NotificationService::unreadCount($otherId));

describe('Notification: read state ownership');

it('marks read only for the owning user');
assert_true(NotificationService::markRead($userId, $id));
assert_equals(0, NotificationService::unreadCount($userId));

$again = NotificationService::sendNotification($userId, 'second notice');
assert_false(NotificationService::markRead($otherId, $again), 'non-owner must not mark read');
assert_true(NotificationService::unreadCount($userId) >= 1);
assert_false(NotificationService::markRead($userId, 999999), 'missing notification must not report success');
assert_true(NotificationService::markRead($userId, $again));

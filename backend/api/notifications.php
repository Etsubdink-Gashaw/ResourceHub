<?php
/**
 * Endpoint adapter — /backend/api/notifications.php
 *
 * GET                       — list the caller's notifications
 * POST {action: mark_read, notification_id} — mark one as read
 *
 * Any authenticated user may use these (permission 'download'); users
 * only ever see or modify their own notifications.
 */
require_once dirname(__DIR__) . '/components/common/autoload.php';

RH_Http::cors();
RH_Http::preflight();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $uid = PermissionService::requirePermission('download');

    $items = NotificationService::getNotificationsForUser($uid);
    RH_Http::json([
        'count'         => count($items),
        'unread'        => NotificationService::unreadCount($uid),
        'notifications' => $items,
    ], 200);
}

RH_Http::requireMethod('POST');

$uid  = PermissionService::requirePermission('download');
$data = RH_Http::jsonBody();

if (!isset($data['action']) || $data['action'] !== 'mark_read') {
    RH_Http::error(400, "action must be 'mark_read'");
}

$notificationId = filter_var($data['notification_id'] ?? '', FILTER_VALIDATE_INT);
if ($notificationId === false || $notificationId <= 0) {
    RH_Http::error(400, 'Valid notification_id is required');
}

$ok = NotificationService::markRead($uid, $notificationId);

RH_Http::json(['success' => $ok, 'unread' => NotificationService::unreadCount($uid)], $ok ? 200 : 404);

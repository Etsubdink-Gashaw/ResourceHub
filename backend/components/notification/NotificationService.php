<?php
/**
 * Notification — Notification Service (INotification provider)
 *
 * Owns the notifications table. Any component may deliver a message by
 * calling sendNotification(userId, message); delivery and read state are
 * managed exclusively here.
 */
class NotificationService {

    /**
     * INotification: sendNotification(userId, message)
     *
     * @return int New notification id.
     */
    public static function sendNotification($userId, $message) {
        $message = trim((string) $message);
        if ($message === '') {
            $message = '(empty message)';
        }
        if (strlen($message) > 500) {
            $message = substr($message, 0, 497) . '...';
        }

        $stmt = RH_DB::get()->prepare(
            'INSERT INTO notifications (user_id, message) VALUES (?, ?)'
        );
        $stmt->execute([(int) $userId, $message]);

        return (int) RH_DB::get()->lastInsertId();
    }

    /**
     * All notifications for one user, newest first.
     *
     * @return array
     */
    public static function getNotificationsForUser($userId) {
        $stmt = RH_DB::get()->prepare(
            'SELECT id, message, is_read, created_at
             FROM notifications WHERE user_id = ?
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([(int) $userId]);

        return array_map(function ($row) {
            return [
                'id'         => (int) $row['id'],
                'message'    => $row['message'],
                'is_read'    => (bool) $row['is_read'],
                'created_at' => $row['created_at'],
            ];
        }, $stmt->fetchAll());
    }

    /** Unread notification count for one user. */
    public static function unreadCount($userId) {
        $stmt = RH_DB::get()->prepare(
            'SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0'
        );
        $stmt->execute([(int) $userId]);
        return (int) $stmt->fetch()['c'];
    }

    /**
     * Mark one notification read — only for its owning user.
     *
     * @return bool True when the user owned the notification.
     */
    public static function markRead($userId, $notificationId) {
        $stmt = RH_DB::get()->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?'
        );
        $stmt->execute([(int) $notificationId, (int) $userId]);
        return $stmt->rowCount() === 1;
    }
}

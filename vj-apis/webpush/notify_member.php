<?php
/**
 * One call per event: saves the notification to the app's `notifications` list
 * (read by get_notifications.php) and sends Web Push to every device the member
 * turned notifications on for. Replaces Firebase's saveNotification() and
 * sendFCMNotification().
 *
 * Never throws and never stops the calling API: the main action (interest,
 * payment, …) has already succeeded when this runs.
 *
 * $pushBody is what appears on the lock screen. Leave it null to reuse $text, or
 * pass a shorter, generic line when $text holds private details: phones show it
 * to anyone nearby.
 */

require_once(__DIR__ . '/webpush_functions.php');

function notifyMember($con, $receiverId, $title, $text, $url = '/notifications', $type = 'GENERAL', $senderId = null, $pushBody = null)
{
    $result = ['saved' => false, 'push' => null];
    if (empty($receiverId)) return $result;

    try {
        $stmt = $con->prepare("INSERT INTO notifications
                                   (notification_title, notification_text, notification_type,
                                    notification_profile_id, notification_matching_id,
                                    notification_timestamp, notification_seen)
                               VALUES (?, ?, ?, ?, ?, NOW(), 0)");
        if ($stmt) {
            $stmt->bind_param("sssss", $title, $text, $type, $receiverId, $senderId);
            $result['saved'] = $stmt->execute();
            if (!$result['saved']) error_log('Notification not saved for ' . $receiverId . ': ' . $stmt->error);
            $stmt->close();
        } else {
            error_log('Notification insert could not be prepared: ' . $con->error);
        }
    } catch (Throwable $e) {
        error_log('Notification not saved for ' . $receiverId . ': ' . $e->getMessage());
    }

    $result['push'] = sendPushToMember($con, $receiverId, $title, $pushBody ?? $text, $url, $type);
    return $result;
}

/** First word of a member's name, for short notification text. */
function notifyFirstName($name)
{
    $name = trim((string)$name);
    return $name === '' ? 'A member' : explode(' ', $name)[0];
}
?>

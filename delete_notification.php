<?php

require_once "config.php";
require_admin();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Invalid request.");
}

verify_csrf();

$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    http_response_code(400);
    exit("Invalid notification ID.");
}

try {

    $pdo->beginTransaction();

    // Lock and check notification.
    $stmt = $pdo->prepare("
        SELECT id, target_student_id
        FROM notifications
        WHERE id = ?
        FOR UPDATE
    ");

    $stmt->execute([$id]);

    $notification = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$notification) {
        $pdo->rollBack();
        exit("Notification not found.");
    }

    // Count intended active recipients.
    if ($notification["target_student_id"] !== null) {

        $recipientStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM students
            WHERE id = ?
            AND status = 'Active'
        ");

        $recipientStmt->execute([
            $notification["target_student_id"]
        ]);

    } else {

        $recipientStmt = $pdo->query("
            SELECT COUNT(*)
            FROM students
            WHERE status = 'Active'
        ");

    }

    $recipientCount = (int)$recipientStmt->fetchColumn();

    // Count students who have read the notification.
    $readStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM notification_reads
        WHERE notification_id = ?
    ");

    $readStmt->execute([$id]);

    $readCount = (int)$readStmt->fetchColumn();

    // Do not delete until all recipients have read it.
    if (
        $recipientCount <= 0 ||
        $readCount < $recipientCount
    ) {

        $pdo->rollBack();

        header(
            "Location: admin_notifications.php?delete_blocked=1"
        );

        exit;
    }

    // Delete associated read history.
    $deleteReads = $pdo->prepare("
        DELETE FROM notification_reads
        WHERE notification_id = ?
    ");

    $deleteReads->execute([$id]);

    // Delete notification.
    $deleteNotification = $pdo->prepare("
        DELETE FROM notifications
        WHERE id = ?
    ");

    $deleteNotification->execute([$id]);

    $pdo->commit();

    header(
        "Location: admin_notifications.php?deleted=1"
    );

    exit;

} catch (Throwable $exception) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        "Notification deletion error: " .
        $exception->getMessage()
    );

    http_response_code(500);
    exit("Unable to delete notification.");
}
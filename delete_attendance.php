<?php
require_once "config.php";

require_admin_or_staff();

// Only administrators can delete attendance records.
if (!is_admin_logged_in()) {
    http_response_code(403);
    exit("Only administrators can delete attendance records.");
}

// Accept POST requests only.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Invalid request method.");
}

// Verify CSRF protection.
if (!verify_csrf()) {
    http_response_code(403);
    exit("Security verification failed. Please try again.");
}

$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    http_response_code(400);
    exit("Invalid attendance record ID.");
}

try {

    $stmt = $pdo->prepare("
        DELETE FROM attendance
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);

    if ($stmt->rowCount() !== 1) {
        http_response_code(404);
        exit("Attendance record not found.");
    }

    header("Location: attendance_reports.php?deleted=1");
    exit;

} catch (PDOException $exception) {

    error_log("Attendance deletion error: " . $exception->getMessage());

    http_response_code(500);
    exit("Unable to delete attendance record.");
}
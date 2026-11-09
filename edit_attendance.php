<?php
require_once "config.php";

require_admin_or_staff();

$isAdmin = is_admin_logged_in();
$isStaff = !$isAdmin && is_staff_logged_in();

$staffId = null;
$departmentId = null;

if ($isStaff) {

    $staffId = (int) $_SESSION["staff_id"];

    $staffStmt = $pdo->prepare("
        SELECT id, department_id, status
        FROM staff
        WHERE id = ?
        LIMIT 1
    ");

    $staffStmt->execute([$staffId]);
    $staff = $staffStmt->fetch(PDO::FETCH_ASSOC);

    if (!$staff || $staff["status"] !== "Active") {
        http_response_code(403);
        exit("Your staff account is not active.");
    }

    $departmentId = (int) $staff["department_id"];
}

$recordId = (int) (
    $_SERVER["REQUEST_METHOD"] === "POST"
        ? ($_POST["id"] ?? 0)
        : ($_GET["id"] ?? 0)
);

if ($recordId <= 0) {
    http_response_code(400);
    exit("Invalid attendance record ID.");
}

$message = "";
$messageType = "error";

$formDate = "";
$formStatus = "";

/*
    Load attendance record.

    Admin can access all attendance records.

    Staff can access records belonging to their
    department and assigned courses only.
*/

function loadAttendanceRecord(
    PDO $pdo,
    int $recordId,
    bool $isStaff,
    ?int $departmentId,
    ?int $staffId
) {

    $sql = "
        SELECT
            a.id,
            a.student_id,
            a.course_id,
            a.staff_id,
            a.attendance_date,
            a.attendance_status,

            s.student_no,
            s.full_name AS student_name,

            c.course_code,
            c.course_title,

            st.full_name AS staff_name

        FROM attendance a

        INNER JOIN students s
            ON a.student_id = s.id

        INNER JOIN courses c
            ON a.course_id = c.id

        LEFT JOIN staff st
            ON a.staff_id = st.id

        WHERE a.id = ?
    ";

    $params = [$recordId];

    if ($isStaff) {

        $sql .= "
            AND s.department_id = ?

            AND EXISTS (
                SELECT 1
                FROM course_staff cs
                WHERE cs.course_id = a.course_id
                AND cs.staff_id = ?
            )
        ";

        $params[] = $departmentId;
        $params[] = $staffId;
    }

    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

try {

    $record = loadAttendanceRecord(
        $pdo,
        $recordId,
        $isStaff,
        $departmentId,
        $staffId
    );

    if (!$record) {
        http_response_code(404);
        exit(
            "Attendance record not found or access denied."
        );
    }

    $formDate = $record["attendance_date"];
    $formStatus = $record["attendance_status"];

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        if (!verify_csrf()) {

            $message = "Session expired. Please refresh the page.";

        } else {

            $formDate = trim($_POST["attendance_date"] ?? "");
            $formStatus = trim($_POST["attendance_status"] ?? "");

            // Validate date.
            $dateObject = DateTime::createFromFormat(
                "!Y-m-d",
                $formDate
            );

            if (
                !$dateObject ||
                $dateObject->format("Y-m-d") !== $formDate
            ) {

                $message = "Please enter a valid attendance date.";

            } elseif ($formDate > date("Y-m-d")) {

                $message = "Attendance date cannot be in the future.";

            } elseif (
                !in_array(
                    $formStatus,
                    ["Present", "Absent", "Late"],
                    true
                )
            ) {

                $message = "Please select a valid attendance status.";

            } else {

                /*
                   Prevent duplicate attendance for
                   the same student, course and date.
                */

                $duplicateStmt = $pdo->prepare("
                    SELECT id
                    FROM attendance
                    WHERE student_id = ?
                    AND course_id = ?
                    AND attendance_date = ?
                    AND id <> ?
                    LIMIT 1
                ");

                $duplicateStmt->execute([
                    $record["student_id"],
                    $record["course_id"],
                    $formDate,
                    $recordId
                ]);

                if ($duplicateStmt->fetchColumn()) {

                    $message =
                        "An attendance record already exists "
                        . "for this student, course and date.";

                } else {

                    // Update date and attendance status only.
                    $updateStmt = $pdo->prepare("
                        UPDATE attendance
                        SET
                            attendance_date = ?,
                            attendance_status = ?
                        WHERE id = ?
                    ");

                    $updateStmt->execute([
                        $formDate,
                        $formStatus,
                        $recordId
                    ]);

                    $message =
                        "Attendance record updated successfully!";

                    $messageType = "success";

                    // Reload updated record.
                    $record = loadAttendanceRecord(
                        $pdo,
                        $recordId,
                        $isStaff,
                        $departmentId,
                        $staffId
                    );

                    $formDate = $record["attendance_date"];
                    $formStatus = $record["attendance_status"];
                }
            }
        }
    }

} catch (PDOException $exception) {

    error_log(
        "Attendance edit error: " .
        $exception->getMessage()
    );

    http_response_code(500);

    exit("Unable to update attendance record.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Edit Attendance | CampusHub</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    padding: 30px 15px;
    background: #f3f6fb;
    color: #1e293b;
    font-family: Arial, sans-serif;
}

.container {
    max-width: 650px;
    margin: auto;
}

.card {
    padding: 28px;
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 18px rgba(15,23,42,0.07);
}

h1 {
    margin-bottom: 8px;
    font-size: 26px;
}

.subtitle {
    margin-bottom: 25px;
    color: #64748b;
    font-size: 13px;
    line-height: 1.6;
}

.form-group {
    margin-bottom: 19px;
}

label {
    display: block;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: bold;
}

input,
select {
    width: 100%;
    min-height: 45px;
    padding: 11px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
}

input[readonly] {
    background: #f1f5f9;
    color: #64748b;
}

.message {
    padding: 13px;
    margin-bottom: 20px;
    border-radius: 8px;
    font-size: 13px;
    line-height: 1.6;
}

.success {
    background: #dcfce7;
    color: #166534;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 25px;
}

button,
.back-button {
    min-height: 45px;
    padding: 12px 20px;
    border: none;
    border-radius: 8px;
    font-size: 13px;
    font-weight: bold;
    text-decoration: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

button {
    background: #0284c7;
    color: white;
}

.back-button {
    background: #e2e8f0;
    color: #1e293b;
}

@media(max-width: 500px) {

    .card {
        padding: 20px 15px;
    }

    .buttons {
        flex-direction: column;
    }

    button,
    .back-button {
        width: 100%;
    }

}

</style>

</head>

<body>

<main class="container">

    <section class="card">

        <h1>Edit Attendance Record</h1>

        <p class="subtitle">
            Correct the attendance date or attendance status.
        </p>

        <?php if ($message !== ""): ?>

            <div class="message <?= e($messageType) ?>">
                <?= e($message) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <input
                type="hidden"
                name="id"
                value="<?= (int)$record["id"] ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="form-group">

                <label>Student ID</label>

                <input
                    type="text"
                    value="<?= e($record["student_no"]) ?>"
                    readonly
                >

            </div>

            <div class="form-group">

                <label>Student Name</label>

                <input
                    type="text"
                    value="<?= e($record["student_name"]) ?>"
                    readonly
                >

            </div>

            <div class="form-group">

                <label>Course</label>

                <input
                    type="text"
                    value="<?= e(
                        $record["course_code"] .
                        ' - ' .
                        $record["course_title"]
                    ) ?>"
                    readonly
                >

            </div>

            <div class="form-group">

                <label>Recorded By</label>

                <input
                    type="text"
                    value="<?= e(
                        $record["staff_name"] ?? "Administrator"
                    ) ?>"
                    readonly
                >

            </div>

            <div class="form-group">

                <label>Attendance Date</label>

                <input
                    type="date"
                    name="attendance_date"
                    value="<?= e($formDate) ?>"
                    max="<?= date("Y-m-d") ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label>Attendance Status</label>

                <select name="attendance_status" required>

                    <option
                        value="Present"
                        <?= $formStatus === "Present" ? "selected" : "" ?>
                    >
                        Present
                    </option>

                    <option
                        value="Absent"
                        <?= $formStatus === "Absent" ? "selected" : "" ?>
                    >
                        Absent
                    </option>

                    <option
                        value="Late"
                        <?= $formStatus === "Late" ? "selected" : "" ?>
                    >
                        Late
                    </option>

                </select>

            </div>

            <div class="buttons">

                <button type="submit">
                    Save Changes
                </button>

                <a
                    href="attendance_reports.php"
                    class="back-button"
                >
                    Back to Reports
                </a>

            </div>

        </form>

    </section>

</main>

</body>

</html>
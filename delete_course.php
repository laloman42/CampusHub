<?php
require_once "config.php";
require_admin();

$message = "";
$messageType = "error";
$deleted = false;

$courseId = filter_var(
    $_POST["course_id"] ?? $_GET["id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$courseId || $courseId < 1) {
    http_response_code(400);
    exit("Invalid course ID.");
}

// Load course information.
try {
    $stmt = $pdo->prepare(
        "SELECT
            c.id,
            c.course_code,
            c.course_title,
            c.credit_hours,
            d.department_name
         FROM courses AS c
         LEFT JOIN departments AS d
            ON c.department_id = d.id
         WHERE c.id = ?
         LIMIT 1"
    );

    $stmt->execute([$courseId]);
    $course = $stmt->fetch();

    if (!$course) {
        http_response_code(404);
        exit("Course not found.");
    }

    // Count enrollment and attendance records.
    $enrollmentStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM enrollments WHERE course_id = ?"
    );
    $enrollmentStmt->execute([$courseId]);
    $enrollmentCount = (int)$enrollmentStmt->fetchColumn();

    $attendanceStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM attendance WHERE course_id = ?"
    );
    $attendanceStmt->execute([$courseId]);
    $attendanceCount = (int)$attendanceStmt->fetchColumn();

} catch (PDOException $exception) {
    error_log("Course delete page loading failed: " . $exception->getMessage());
    exit("Unable to load course information.");
}

// Process deletion only after confirmation.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $message = "Your session expired. Please refresh the page.";

    } elseif (($_POST["confirm_delete"] ?? "") !== "yes") {
        $message = "Please confirm that you want to delete this course.";

    } else {

        try {
            $pdo->beginTransaction();

            // Lock the selected course.
            $lockStmt = $pdo->prepare(
                "SELECT id
                 FROM courses
                 WHERE id = ?
                 FOR UPDATE"
            );

            $lockStmt->execute([$courseId]);
            $exists = $lockStmt->fetchColumn();

            if (!$exists) {
                $pdo->rollBack();
                $message = "Course not found.";

            } else {

                // Check enrollment records again before deletion.
                $checkEnrollment = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM enrollments
                     WHERE course_id = ?"
                );

                $checkEnrollment->execute([$courseId]);

                $enrollments = (int)$checkEnrollment->fetchColumn();

                // Check attendance history as well.
                $checkAttendance = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM attendance
                     WHERE course_id = ?"
                );

                $checkAttendance->execute([$courseId]);

                $attendance = (int)$checkAttendance->fetchColumn();

                if ($enrollments > 0 || $attendance > 0) {

                    $pdo->rollBack();

                    $message =
                        "This course has enrollment or attendance history. "
                        . "It cannot be deleted because student records must be preserved.";

                } else {

                    $deleteStmt = $pdo->prepare(
                        "DELETE FROM courses WHERE id = ?"
                    );

                    $deleteStmt->execute([$courseId]);

                    $pdo->commit();

                    $deleted = true;
                    $message = "Course deleted successfully.";
                    $messageType = "success";
                }
            }

        } catch (PDOException $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("Course deletion failed: " . $exception->getMessage());

            $message = "Unable to delete course. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Delete Course | CampusHub</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 25px 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: Arial, sans-serif;
            background: #081225;
            color: #f8fafc;
        }

        .container {
            width: 100%;
            max-width: 550px;
            padding: 32px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 15px;
        }

        .brand {
            margin-bottom: 22px;
            color: #38bdf8;
            font-size: 20px;
            font-weight: bold;
        }

        .brand span {
            color: white;
        }

        .warning-icon {
            margin-bottom: 18px;
            font-size: 35px;
        }

        h1 {
            margin-bottom: 10px;
            font-size: 25px;
        }

        .description {
            margin-bottom: 22px;
            color: #9aabc0;
            font-size: 13px;
            line-height: 1.7;
        }

        .course-card {
            margin-bottom: 20px;
            padding: 18px;
            background: #081225;
            border: 1px solid #263c58;
            border-radius: 9px;
        }

        .course-card p {
            margin: 9px 0;
            color: #cbd5e1;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .course-card strong {
            color: #7dd3fc;
        }

        .warning {
            margin-bottom: 20px;
            padding: 13px;
            background: rgba(251, 146, 60, 0.08);
            border: 1px solid rgba(251, 146, 60, 0.25);
            border-radius: 8px;
            color: #fed7aa;
            font-size: 12px;
            line-height: 1.7;
        }

        .message {
            margin-bottom: 20px;
            padding: 13px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.7;
        }

        .success {
            background: #064e3b;
            color: #a7f3d0;
        }

        .error {
            background: #451a1a;
            color: #fecaca;
        }

        .confirm-label {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin: 20px 0;
            color: #cbd5e1;
            font-size: 12px;
            line-height: 1.7;
        }

        .confirm-label input {
            width: 17px;
            height: 17px;
            margin-top: 2px;
            accent-color: #38bdf8;
        }

        .buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        button, .back-button {
            min-height: 44px;
            padding: 12px 17px;
            display: inline-flex;
            justify-content: center;
            align-items: center;
            border: none;
            border-radius: 7px;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        button {
            background: #dc2626;
            color: white;
        }

        button:hover {
            background: #b91c1c;
        }

        .back-button {
            background: #263c58;
            color: white;
        }

        @media (max-width: 480px) {
            .container {
                padding: 23px 18px;
            }

            .buttons {
                flex-direction: column;
            }

            button, .back-button {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<main class="container">

    <div class="brand">🎓 Campus<span>Hub</span></div>

    <div class="warning-icon">⚠️</div>

    <h1>Delete Course</h1>

    <p class="description">
        Review the course information before confirming deletion.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message <?= e($messageType) ?>" role="status">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <section class="course-card">

        <p>
            Course Code:
            <strong><?= e($course["course_code"]) ?></strong>
        </p>

        <p>
            Course Title:
            <strong><?= e($course["course_title"]) ?></strong>
        </p>

        <p>
            Department:
            <strong><?= e($course["department_name"] ?? "Not assigned") ?></strong>
        </p>

        <p>
            Credit Hours:
            <strong><?= (int)$course["credit_hours"] ?></strong>
        </p>

        <p>
            Student Enrollments:
            <strong><?= (int)$enrollmentCount ?></strong>
        </p>

        <p>
            Attendance Records:
            <strong><?= (int)$attendanceCount ?></strong>
        </p>

    </section>

    <?php if ($deleted): ?>

        <div class="buttons">
            <a href="courses.php" class="back-button">
                ← Back to Courses
            </a>
        </div>

    <?php elseif (
        $enrollmentCount > 0 || $attendanceCount > 0
    ): ?>

        <div class="warning">
            This course cannot be deleted because it has student
            enrollment or attendance history. These records must be preserved.
        </div>

        <div class="buttons">
            <a href="courses.php" class="back-button">
                ← Back to Courses
            </a>
        </div>

    <?php else: ?>

        <div class="warning">
            Deletion is permanent. Only courses without enrollment
            and attendance records can be deleted.
        </div>

        <form method="POST" action="delete_course.php?id=<?= (int)$courseId ?>">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="course_id"
                value="<?= (int)$courseId ?>"
            >

            <label class="confirm-label">
                <input
                    type="checkbox"
                    name="confirm_delete"
                    value="yes"
                    required
                >

                <span>
                    I confirm that I want to permanently delete this course.
                </span>
            </label>

            <div class="buttons">
                <button type="submit">
                    Delete Course
                </button>

                <a href="courses.php" class="back-button">
                    Cancel
                </a>
            </div>

        </form>

    <?php endif; ?>

</main>

</body>
</html>
<?php
require_once "config.php";

// Only administrators can deactivate students.
require_admin();

$message = "";
$messageType = "error";

// Get student ID from URL or submitted form.
$studentId = filter_var(
    $_POST["student_id"] ?? $_GET["id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$studentId || $studentId < 1) {
    http_response_code(400);
    exit("Invalid student ID.");
}

// Find the student.
try {
    $stmt = $pdo->prepare(
        "SELECT id, student_no, full_name, status
         FROM students
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    if (!$student) {
        http_response_code(404);
        exit("Student not found.");
    }

} catch (PDOException $exception) {
    error_log(
        "Student lookup failed: " . $exception->getMessage()
    );

    http_response_code(500);
    exit("Unable to load student information.");
}

// Process deactivation.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $message = "Your session expired. Please refresh the page.";

    } elseif (($_POST["confirm_deactivation"] ?? "") !== "yes") {

        $message = "Please confirm that you want to deactivate this student.";

    } elseif ($student["status"] === "Inactive") {

        $message = "This student is already inactive.";
        $messageType = "success";

    } else {

        try {
            $update = $pdo->prepare(
                "UPDATE students
                 SET status = 'Inactive'
                 WHERE id = ? AND status = 'Active'"
            );

            $update->execute([$studentId]);

            if ($update->rowCount() > 0) {
                $message = "Student deactivated successfully. Their academic history has been preserved.";
                $messageType = "success";

                $student["status"] = "Inactive";
            } else {
                $message = "The student status was not changed. Please refresh and try again.";
            }

        } catch (PDOException $exception) {
            error_log(
                "Student deactivation failed: "
                . $exception->getMessage()
            );

            $message = "Unable to deactivate this student. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Deactivate Student | CampusHub</title>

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
            align-items: center;
            justify-content: center;
            font-family: Arial, Helvetica, sans-serif;
            background: #081225;
            color: #f8fafc;
        }

        .container {
            width: 100%;
            max-width: 540px;
            padding: 32px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 15px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.2);
        }

        .brand {
            margin-bottom: 25px;
            color: #38bdf8;
            font-size: 20px;
            font-weight: bold;
        }

        .brand span {
            color: #f8fafc;
        }

        .warning-icon {
            width: 55px;
            height: 55px;
            margin-bottom: 20px;
            display: grid;
            place-items: center;
            background: rgba(251, 146, 60, 0.12);
            border: 1px solid rgba(251, 146, 60, 0.3);
            border-radius: 13px;
            font-size: 27px;
        }

        h1 {
            margin-bottom: 10px;
            font-size: 25px;
        }

        .description {
            margin-bottom: 22px;
            color: #9aabc0;
            font-size: 13px;
            line-height: 1.8;
        }

        .student-card {
            margin-bottom: 22px;
            padding: 18px;
            background: #081225;
            border: 1px solid #263c58;
            border-radius: 9px;
        }

        .student-card p {
            margin: 8px 0;
            color: #cbd5e1;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .student-card strong {
            color: #7dd3fc;
        }

        .warning {
            margin-bottom: 20px;
            padding: 14px;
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
            line-height: 1.6;
        }

        .success {
            background: #064e3b;
            border: 1px solid #047857;
            color: #a7f3d0;
        }

        .error {
            background: #451a1a;
            border: 1px solid #7f1d1d;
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

        .button-group {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        button,
        .back-button {
            min-height: 44px;
            padding: 12px 17px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }

        button {
            background: #ea580c;
            color: white;
        }

        button:hover {
            background: #c2410c;
        }

        .back-button {
            background: #263c58;
            color: #f8fafc;
        }

        .back-button:hover {
            background: #354f70;
        }

        @media (max-width: 480px) {
            .container {
                padding: 23px 18px;
            }

            .button-group {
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

    <div class="brand">
        🎓 Campus<span>Hub</span>
    </div>

    <div class="warning-icon">⚠️</div>

    <h1>Deactivate Student</h1>

    <p class="description">
        You are about to change this student's status.
        Please review the information below.
    </p>

    <?php if ($message !== ""): ?>

        <div class="message <?= e($messageType) ?>" role="status">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <section class="student-card">

        <p>
            Student ID:
            <strong><?= e($student["student_no"]) ?></strong>
        </p>

        <p>
            Full Name:
            <strong><?= e($student["full_name"]) ?></strong>
        </p>

        <p>
            Current Status:
            <strong><?= e($student["status"]) ?></strong>
        </p>

    </section>

    <div class="warning">
        <strong>Important:</strong>
        Deactivating this student does not permanently delete
        their record. Their enrollment and attendance history
        will remain in the database.
    </div>

    <?php if ($student["status"] === "Active"): ?>

        <form method="POST"
              action="delete_student.php?id=<?= (int)$studentId ?>">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="student_id"
                value="<?= (int)$studentId ?>"
            >

            <label class="confirm-label">

                <input
                    type="checkbox"
                    name="confirm_deactivation"
                    value="yes"
                    required
                >

                <span>
                    I confirm that I want to change this student's
                    status to Inactive.
                </span>

            </label>

            <div class="button-group">

                <button type="submit">
                    Deactivate Student
                </button>

                <a href="students.php" class="back-button">
                    Cancel
                </a>

            </div>

        </form>

    <?php else: ?>

        <div class="button-group">

            <a href="students.php" class="back-button">
                ← Back to Students
            </a>

        </div>

    <?php endif; ?>

</main>

</body>
</html>
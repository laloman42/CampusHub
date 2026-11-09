<?php
require_once "config.php";
require_admin();

$message = "";
$messageType = "error";

$courseId = filter_var(
    $_POST["course_id"] ?? $_GET["id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$courseId || $courseId < 1) {
    http_response_code(400);
    exit("Invalid course ID.");
}

// Load the selected course.
try {
    $stmt = $pdo->prepare(
        "SELECT *
         FROM courses
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([$courseId]);
    $course = $stmt->fetch();

    if (!$course) {
        http_response_code(404);
        exit("Course not found.");
    }

    $departmentStmt = $pdo->query(
        "SELECT id, department_code, department_name
         FROM departments
         ORDER BY department_name ASC"
    );

    $departments = $departmentStmt->fetchAll();

} catch (PDOException $exception) {
    error_log("Course loading failed: " . $exception->getMessage());
    exit("Unable to load course information.");
}

// Process course update.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $message = "Your session expired. Please refresh the page.";

    } else {

        $courseCode = strtoupper(trim($_POST["course_code"] ?? ""));
        $courseTitle = trim($_POST["course_title"] ?? "");
        $creditHours = trim($_POST["credit_hours"] ?? "");
        $departmentId = trim($_POST["department_id"] ?? "");

        // Preserve submitted values.
        $course["course_code"] = $courseCode;
        $course["course_title"] = $courseTitle;
        $course["credit_hours"] = $creditHours;
        $course["department_id"] = $departmentId;

        if (!preg_match('/^[A-Z0-9-]{2,30}$/', $courseCode)) {
            $message = "Course code must contain 2–30 letters, numbers or hyphens.";

        } elseif ($courseTitle === "" || strlen($courseTitle) > 150) {
            $message = "Please enter a valid course title.";

        } elseif (
            !ctype_digit($creditHours) ||
            (int)$creditHours < 1 ||
            (int)$creditHours > 30
        ) {
            $message = "Credit hours must be between 1 and 30.";

        } else {

            try {
                $selectedDepartment = null;

                if ($departmentId !== "") {

                    if (!ctype_digit($departmentId)) {
                        throw new InvalidArgumentException(
                            "Please select a valid department."
                        );
                    }

                    $checkDepartment = $pdo->prepare(
                        "SELECT id FROM departments WHERE id = ?"
                    );

                    $checkDepartment->execute([(int)$departmentId]);

                    $selectedDepartment =
                        $checkDepartment->fetchColumn();

                    if (!$selectedDepartment) {
                        throw new InvalidArgumentException(
                            "The selected department does not exist."
                        );
                    }
                }

                $update = $pdo->prepare(
                    "UPDATE courses
                     SET course_code = ?,
                         course_title = ?,
                         credit_hours = ?,
                         department_id = ?
                     WHERE id = ?"
                );

                $update->execute([
                    $courseCode,
                    $courseTitle,
                    (int)$creditHours,
                    $selectedDepartment
                        ? (int)$selectedDepartment
                        : null,
                    $courseId
                ]);

                $message = "Course updated successfully!";
                $messageType = "success";

                // Reload saved course details.
                $stmt = $pdo->prepare(
                    "SELECT *
                     FROM courses
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->execute([$courseId]);
                $course = $stmt->fetch();

            } catch (InvalidArgumentException $exception) {
                $message = $exception->getMessage();

            } catch (PDOException $exception) {
                error_log("Course update failed: " . $exception->getMessage());

                $message = $exception->getCode() === "23000"
                    ? "This course code already exists."
                    : "Unable to update course. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Course | CampusHub</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 30px 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: Arial, sans-serif;
            background: #081225;
            color: #f8fafc;
        }

        .container {
            width: 100%;
            max-width: 650px;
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

        h1 {
            margin-bottom: 8px;
            font-size: 27px;
        }

        .subtitle {
            margin-bottom: 25px;
            color: #9aabc0;
            font-size: 13px;
            line-height: 1.7;
        }

        label {
            display: block;
            margin: 17px 0 8px;
            font-size: 13px;
            font-weight: bold;
        }

        input, select {
            width: 100%;
            min-height: 46px;
            padding: 12px;
            background: #081225;
            color: white;
            border: 1px solid #354b68;
            border-radius: 8px;
            outline: none;
            font-size: 14px;
        }

        input:focus, select:focus {
            border-color: #38bdf8;
        }

        .message {
            margin-bottom: 18px;
            padding: 12px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.6;
        }

        .success {
            background: #064e3b;
            color: #a7f3d0;
        }

        .error {
            background: #451a1a;
            color: #fecaca;
        }

        .buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 25px;
        }

        button, .back-button {
            min-height: 45px;
            padding: 12px 18px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        button {
            background: #38bdf8;
            color: #061321;
        }

        .back-button {
            background: #263c58;
            color: white;
        }

        @media (max-width: 500px) {
            .container {
                padding: 22px 17px;
            }

            .buttons {
                flex-direction: column;
            }

            button, .back-button {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>

<main class="container">

    <div class="brand">🎓 Campus<span>Hub</span></div>

    <h1>Edit Course</h1>

    <p class="subtitle">
        Update the academic course information below.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message <?= e($messageType) ?>" role="status">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <form method="POST"
          action="edit_course.php?id=<?= (int)$courseId ?>">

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

        <label for="course_code">Course Code *</label>
        <input
            type="text"
            id="course_code"
            name="course_code"
            maxlength="30"
            pattern="[A-Za-z0-9-]{2,30}"
            value="<?= e($course["course_code"]) ?>"
            required
        >

        <label for="course_title">Course Title *</label>
        <input
            type="text"
            id="course_title"
            name="course_title"
            maxlength="150"
            value="<?= e($course["course_title"]) ?>"
            required
        >

        <label for="credit_hours">Credit Hours *</label>
        <input
            type="number"
            id="credit_hours"
            name="credit_hours"
            min="1"
            max="30"
            value="<?= e($course["credit_hours"]) ?>"
            required
        >

        <label for="department_id">Department</label>
        <select id="department_id" name="department_id">

            <option value="">Not Assigned</option>

            <?php foreach ($departments as $department): ?>
                <option
                    value="<?= (int)$department["id"] ?>"
                    <?= (string)$course["department_id"] ===
                        (string)$department["id"]
                        ? "selected"
                        : "" ?>
                >
                    <?= e($department["department_code"]) ?>
                    - <?= e($department["department_name"]) ?>
                </option>
            <?php endforeach; ?>

        </select>

        <div class="buttons">
            <button type="submit">Save Changes →</button>

            <a href="courses.php" class="back-button">
                ← Back to Courses
            </a>
        </div>

    </form>

</main>

</body>
</html>
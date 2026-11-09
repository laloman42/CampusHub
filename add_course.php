<?php
require_once "config.php";

// Only administrators can add courses.
require_admin();

$message = "";
$messageType = "error";

$courseCode = "";
$courseTitle = "";
$creditHours = "3";
$departmentId = "";

// Load departments for the dropdown.
try {
    $departmentStmt = $pdo->query(
        "SELECT id, department_code, department_name
         FROM departments
         ORDER BY department_name ASC"
    );

    $departments = $departmentStmt->fetchAll();

} catch (PDOException $exception) {
    error_log(
        "Course department loading failed: "
        . $exception->getMessage()
    );

    exit("Unable to load departments. Please check the database.");
}

// Process course registration.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {

        $message = "Your session expired. Please refresh the page.";

    } else {

        $courseCode = strtoupper(
            trim($_POST["course_code"] ?? "")
        );

        $courseTitle = trim(
            $_POST["course_title"] ?? ""
        );

        $creditHours = trim(
            $_POST["credit_hours"] ?? ""
        );

        $departmentId = trim(
            $_POST["department_id"] ?? ""
        );

        if ($courseCode === "" || $courseTitle === "") {

            $message = "Please enter the course code and course title.";

        } elseif (
            !preg_match('/^[A-Z0-9-]{2,30}$/', $courseCode)
        ) {

            $message = "Course code must contain 2–30 letters, numbers or hyphens.";

        } elseif (strlen($courseTitle) > 150) {

            $message = "Course title is too long.";

        } elseif (
            !ctype_digit($creditHours) ||
            (int)$creditHours < 1 ||
            (int)$creditHours > 30
        ) {

            $message = "Credit hours must be between 1 and 30.";

        } else {

            try {

                // Verify selected department.
                $selectedDepartment = null;

                if ($departmentId !== "") {

                    if (!ctype_digit($departmentId)) {
                        throw new InvalidArgumentException(
                            "Please select a valid department."
                        );
                    }

                    $departmentCheck = $pdo->prepare(
                        "SELECT id
                         FROM departments
                         WHERE id = ?
                         LIMIT 1"
                    );

                    $departmentCheck->execute([
                        (int)$departmentId
                    ]);

                    $selectedDepartment =
                        $departmentCheck->fetchColumn();

                    if (!$selectedDepartment) {
                        throw new InvalidArgumentException(
                            "The selected department does not exist."
                        );
                    }
                }

                // Insert the new course.
                $insert = $pdo->prepare(
                    "INSERT INTO courses
                    (
                        course_code,
                        course_title,
                        credit_hours,
                        department_id
                    )
                    VALUES (?, ?, ?, ?)"
                );

                $insert->execute([
                    $courseCode,
                    $courseTitle,
                    (int)$creditHours,
                    $selectedDepartment
                        ? (int)$selectedDepartment
                        : null
                ]);

                $message = "Course added successfully!";
                $messageType = "success";

                // Clear form after successful registration.
                $courseCode = "";
                $courseTitle = "";
                $creditHours = "3";
                $departmentId = "";

            } catch (InvalidArgumentException $exception) {

                $message = $exception->getMessage();

            } catch (PDOException $exception) {

                error_log(
                    "Course registration failed: "
                    . $exception->getMessage()
                );

                if ($exception->getCode() === "23000") {
                    $message = "This course code already exists.";
                } else {
                    $message = "Unable to add course. Please check the database.";
                }
            }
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

    <title>Add Course | CampusHub</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 30px 15px;
            font-family: Arial, Helvetica, sans-serif;
            background: #081225;
            color: #f8fafc;
        }

        .container {
            width: 100%;
            max-width: 750px;
            margin: auto;
        }

        .header {
            margin-bottom: 25px;
        }

        .brand {
            margin-bottom: 10px;
            color: #38bdf8;
            font-size: 20px;
            font-weight: bold;
        }

        .brand span {
            color: #f8fafc;
        }

        h1 {
            margin-bottom: 8px;
            font-size: 28px;
        }

        .subtitle {
            color: #9aabc0;
            font-size: 13px;
            line-height: 1.7;
        }

        .form-card {
            padding: 32px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 15px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.2);
        }

        .form-heading {
            margin-bottom: 23px;
            padding-bottom: 17px;
            border-bottom: 1px solid #263c58;
        }

        .form-heading h2 {
            font-size: 18px;
        }

        .form-heading p {
            margin-top: 6px;
            color: #9aabc0;
            font-size: 12px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #e2e8f0;
            font-size: 13px;
            font-weight: bold;
        }

        input,
        select {
            width: 100%;
            min-height: 46px;
            padding: 11px 12px;
            background: #081225;
            color: #f8fafc;
            border: 1px solid #354b68;
            border-radius: 8px;
            outline: none;
            font-size: 14px;
        }

        input:focus,
        select:focus {
            border-color: #38bdf8;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.1);
        }

        select option {
            background: #101d34;
            color: #f8fafc;
        }

        .hint {
            display: block;
            margin-top: 6px;
            color: #8295ad;
            font-size: 11px;
        }

        .message {
            margin-bottom: 22px;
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

        .button-group {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 28px;
            padding-top: 22px;
            border-top: 1px solid #263c58;
        }

        button,
        .back-button {
            min-height: 46px;
            padding: 12px 20px;
            display: inline-flex;
            justify-content: center;
            align-items: center;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }

        button {
            background: #38bdf8;
            color: #061321;
        }

        button:hover {
            background: #7dd3fc;
        }

        .back-button {
            background: #263c58;
            color: #f8fafc;
        }

        .back-button:hover {
            background: #354f70;
        }

        @media (max-width: 600px) {
            .form-card {
                padding: 22px 17px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .button-group {
                flex-direction: column;
            }

            button,
            .back-button {
                width: 100%;
            }

            h1 {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>

<main class="container">

    <header class="header">

        <div class="brand">🎓 Campus<span>Hub</span></div>

        <h1>Add New Course</h1>

        <p class="subtitle">
            Register a new academic course and assign a department.
        </p>

    </header>

    <section class="form-card">

        <div class="form-heading">
            <h2>Course Information</h2>

            <p>
                Enter the details of the course below.
            </p>
        </div>

        <?php if ($message !== ""): ?>

            <div
                class="message <?= e($messageType) ?>"
                role="status"
            >
                <?= e($message) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="add_course.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <div class="form-grid">

                <div>
                    <label for="course_code">
                        Course Code *
                    </label>

                    <input
                        type="text"
                        id="course_code"
                        name="course_code"
                        maxlength="30"
                        pattern="[A-Za-z0-9-]{2,30}"
                        placeholder="Example: CSE101"
                        value="<?= e($courseCode) ?>"
                        required
                    >

                    <small class="hint">
                        Each course must have a unique code.
                    </small>
                </div>

                <div>
                    <label for="course_title">
                        Course Title *
                    </label>

                    <input
                        type="text"
                        id="course_title"
                        name="course_title"
                        maxlength="150"
                        placeholder="Example: Programming I"
                        value="<?= e($courseTitle) ?>"
                        required
                    >
                </div>

                <div>
                    <label for="credit_hours">
                        Credit Hours *
                    </label>

                    <input
                        type="number"
                        id="credit_hours"
                        name="credit_hours"
                        min="1"
                        max="30"
                        value="<?= e($creditHours) ?>"
                        required
                    >
                </div>

                <div>
                    <label for="department_id">
                        Department
                    </label>

                    <select
                        id="department_id"
                        name="department_id"
                    >

                        <option value="">
                            Not Assigned
                        </option>

                        <?php foreach ($departments as $department): ?>

                            <option
                                value="<?= (int)$department["id"] ?>"
                                <?= (string)$departmentId ===
                                    (string)$department["id"]
                                    ? "selected"
                                    : "" ?>
                            >
                                <?= e($department["department_code"]) ?>
                                -
                                <?= e($department["department_name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

            </div>

            <div class="button-group">

                <button type="submit">
                    Save Course →
                </button>

                <a
                    href="admin_dashboard.php"
                    class="back-button"
                >
                    ← Back to Dashboard
                </a>

            </div>

        </form>

    </section>

</main>

</body>
</html>
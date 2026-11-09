<?php
require_once "config.php";
require_admin();

$message = "";
$messageType = "error";

$studentId = "";
$courseId = "";
$academicYear = "";
$semester = "";

// Load active students.
try {
    $studentStmt = $pdo->query(
        "SELECT id, student_no, full_name, department_id
         FROM students
         WHERE status = 'Active'
         ORDER BY full_name ASC"
    );

    $students = $studentStmt->fetchAll();

    // Load courses and their departments.
    $courseStmt = $pdo->query(
        "SELECT
            c.id,
            c.course_code,
            c.course_title,
            c.credit_hours,
            d.department_name
         FROM courses AS c
         LEFT JOIN departments AS d
            ON c.department_id = d.id
         ORDER BY c.course_code ASC"
    );

    $courses = $courseStmt->fetchAll();

} catch (PDOException $exception) {
    error_log("Enrollment form loading failed: " . $exception->getMessage());
    exit("Unable to load students and courses.");
}

// Process enrollment.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {

        $message = "Your session expired. Refresh the page and try again.";

    } else {

        $studentId = trim($_POST["student_id"] ?? "");
        $courseId = trim($_POST["course_id"] ?? "");
        $academicYear = trim($_POST["academic_year"] ?? "");
        $semester = trim($_POST["semester"] ?? "");

        $allowedSemesters = [
            "Semester 1",
            "Semester 2",
            "Summer"
        ];

        // Validate required inputs.
        if (
            $studentId === "" ||
            $courseId === "" ||
            $academicYear === "" ||
            $semester === ""
        ) {

            $message = "Please complete all required fields.";

        } elseif (
            !ctype_digit($studentId) ||
            (int)$studentId < 1
        ) {

            $message = "Please select a valid student.";

        } elseif (
            !ctype_digit($courseId) ||
            (int)$courseId < 1
        ) {

            $message = "Please select a valid course.";

        } elseif (
            !preg_match('/^[0-9]{4}\/[0-9]{4}$/', $academicYear)
        ) {

            $message = "Academic year must follow this format: 2025/2026.";

        } elseif (
            ((int)substr($academicYear, 5, 4)) !==
            ((int)substr($academicYear, 0, 4) + 1)
        ) {

            $message = "Academic year must contain two consecutive years.";

        } elseif (
            !in_array($semester, $allowedSemesters, true)
        ) {

            $message = "Please select a valid semester.";

        } else {

            try {

                // Check that the student exists and is active.
                $checkStudent = $pdo->prepare(
                    "SELECT id
                     FROM students
                     WHERE id = ?
                     AND status = 'Active'
                     LIMIT 1"
                );

                $checkStudent->execute([
                    (int)$studentId
                ]);

                $validStudent = $checkStudent->fetchColumn();

                if (!$validStudent) {
                    throw new InvalidArgumentException(
                        "The selected student does not exist or is inactive."
                    );
                }

                // Check that the course exists.
                $checkCourse = $pdo->prepare(
                    "SELECT id
                     FROM courses
                     WHERE id = ?
                     LIMIT 1"
                );

                $checkCourse->execute([
                    (int)$courseId
                ]);

                $validCourse = $checkCourse->fetchColumn();

                if (!$validCourse) {
                    throw new InvalidArgumentException(
                        "The selected course does not exist."
                    );
                }

                // Save enrollment.
                $insert = $pdo->prepare(
                    "INSERT INTO enrollments
                    (
                        student_id,
                        course_id,
                        academic_year,
                        semester
                    )
                    VALUES (?, ?, ?, ?)"
                );

                $insert->execute([
                    (int)$studentId,
                    (int)$courseId,
                    $academicYear,
                    $semester
                ]);

                $message = "Student enrolled in the course successfully!";
                $messageType = "success";

                // Clear form after success.
                $studentId = "";
                $courseId = "";
                $academicYear = "";
                $semester = "";

            } catch (InvalidArgumentException $exception) {

                $message = $exception->getMessage();

            } catch (PDOException $exception) {

                error_log(
                    "Student enrollment failed: " .
                    $exception->getMessage()
                );

                if ($exception->getCode() === "23000") {

                    $message =
                        "This student is already enrolled in this course "
                        . "for the selected academic year and semester.";

                } else {

                    $message =
                        "Unable to enroll student. Please check the database.";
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

    <title>Enroll Student | CampusHub</title>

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
            box-shadow: 0 20px 50px rgba(0,0,0,0.2);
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

        label {
            display: block;
            margin: 18px 0 8px;
            color: #e2e8f0;
            font-size: 13px;
            font-weight: bold;
        }

        input,
        select {
            width: 100%;
            min-height: 47px;
            padding: 12px;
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
            box-shadow: 0 0 0 3px rgba(56,189,248,0.1);
        }

        select option {

            background: #101d34;
            color: white;
        }

        .hint {
            display: block;
            margin-top: 7px;
            color: #8295ad;
            font-size: 11px;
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

        @media (max-width: 550px) {

            .form-card {
                padding: 22px 17px;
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

        <h1>Student Course Enrollment</h1>

        <p class="subtitle">
            Register an active student in an academic course.
        </p>

    </header>


    <section class="form-card">

        <div class="form-heading">

            <h2>Enrollment Information</h2>

            <p>
                Complete the information below to enroll a student.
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


        <?php if (empty($students) || empty($courses)): ?>

            <div class="message error">

                <?php if (empty($students)): ?>

                    No active students are available.
                    Please register an active student first.

                    <br><br>

                    <a href="add_student.php" style="color:#7dd3fc;">
                        + Register Student
                    </a>

                <?php endif; ?>


                <?php if (empty($courses)): ?>

                    No courses are available.
                    Please add a course first.

                    <br><br>

                    <a href="add_course.php" style="color:#7dd3fc;">
                        + Add Course
                    </a>

                <?php endif; ?>

            </div>

        <?php else: ?>

            <form method="POST" action="enroll_student.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >


                <label for="student_id">
                    Select Student *
                </label>

                <select
                    id="student_id"
                    name="student_id"
                    required
                >

                    <option value="">
                        Choose a student
                    </option>

                    <?php foreach ($students as $student): ?>

                        <option
                            value="<?= (int)$student["id"] ?>"
                            <?= $studentId ===
                                (string)$student["id"]
                                ? "selected"
                                : "" ?>
                        >

                            <?= e($student["student_no"]) ?>
                            -
                            <?= e($student["full_name"]) ?>

                        </option>

                    <?php endforeach; ?>

                </select>


                <label for="course_id">
                    Select Course *
                </label>

                <select
                    id="course_id"
                    name="course_id"
                    required
                >

                    <option value="">
                        Choose a course
                    </option>

                    <?php foreach ($courses as $course): ?>

                        <option
                            value="<?= (int)$course["id"] ?>"
                            <?= $courseId ===
                                (string)$course["id"]
                                ? "selected"
                                : "" ?>
                        >

                            <?= e($course["course_code"]) ?>
                            -
                            <?= e($course["course_title"]) ?>

                            (<?= (int)$course["credit_hours"] ?> Credits)

                        </option>

                    <?php endforeach; ?>

                </select>


                <label for="academic_year">
                    Academic Year *
                </label>

                <input
                    type="text"
                    id="academic_year"
                    name="academic_year"
                    placeholder="Example: 2025/2026"
                    pattern="[0-9]{4}/[0-9]{4}"
                    maxlength="9"
                    value="<?= e($academicYear) ?>"
                    required
                >

                <small class="hint">
                    Use the academic year format followed by your institution.
                    Example: 2025/2026.
                </small>


                <label for="semester">
                    Semester *
                </label>

                <select
                    id="semester"
                    name="semester"
                    required
                >

                    <option value="">
                        Select Semester
                    </option>

                    <option
                        value="Semester 1"
                        <?= $semester === "Semester 1"
                            ? "selected"
                            : "" ?>
                    >
                        Semester 1
                    </option>

                    <option
                        value="Semester 2"
                        <?= $semester === "Semester 2"
                            ? "selected"
                            : "" ?>
                    >
                        Semester 2
                    </option>

                    <option
                        value="Summer"
                        <?= $semester === "Summer"
                            ? "selected"
                            : "" ?>
                    >
                        Summer
                    </option>

                </select>


                <div class="button-group">

                    <button type="submit">
                        Enroll Student →
                    </button>

                    <a
                        href="admin_dashboard.php"
                        class="back-button"
                    >
                        ← Back to Dashboard
                    </a>

                </div>

            </form>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
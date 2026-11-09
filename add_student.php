<?php
require_once "config.php";

require_admin();

$message = "";
$messageType = "error";

// Form values are retained if validation fails.
$studentNo = "";
$fullName = "";
$email = "";
$phone = "";
$gender = "";
$departmentId = "";
$yearOfStudy = "";

// Load departments for the dropdown.
try {
    $departmentStmt = $pdo->query(
        "SELECT id, department_code, department_name
         FROM departments
         ORDER BY department_name ASC"
    );

    $departments = $departmentStmt->fetchAll();

} catch (PDOException $exception) {
    error_log("Department loading failed: " . $exception->getMessage());
    exit("Unable to load departments. Please check the database.");
}

// Process student registration.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $message = "Your session expired. Refresh the page and try again.";

    } else {

        $studentNo = strtoupper(trim($_POST["student_no"] ?? ""));
        $fullName = trim($_POST["full_name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $gender = trim($_POST["gender"] ?? "");
        $departmentId = trim($_POST["department_id"] ?? "");
        $yearOfStudy = trim($_POST["year_of_study"] ?? "");

        $allowedGenders = ["Male", "Female", "Other"];

        // Validate required fields.
        if (
            $studentNo === "" ||
            $fullName === "" ||
            $gender === "" ||
            $yearOfStudy === ""
        ) {
            $message = "Please fill in all required fields.";

        } elseif (!preg_match('/^[A-Z0-9-]{2,30}$/', $studentNo)) {
            $message = "Student ID must contain 2–30 letters, numbers or hyphens.";

        } elseif (strlen($fullName) > 150) {
            $message = "Full name is too long.";

        } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Please enter a valid email address.";

        } elseif (strlen($email) > 190) {
            $message = "Email address is too long.";

        } elseif (strlen($phone) > 30) {
            $message = "Phone number is too long.";

        } elseif (!in_array($gender, $allowedGenders, true)) {
            $message = "Please select a valid gender.";

        } elseif (
            !ctype_digit($yearOfStudy) ||
            (int)$yearOfStudy < 1 ||
            (int)$yearOfStudy > 6
        ) {
            $message = "Please select a valid year of study.";

        } else {

            try {

                // Check that the selected department exists.
                $selectedDepartment = null;

                if ($departmentId !== "") {

                    if (!ctype_digit($departmentId)) {
                        throw new InvalidArgumentException(
                            "Please select a valid department."
                        );
                    }

                    $departmentCheck = $pdo->prepare(
                        "SELECT id FROM departments WHERE id = ?"
                    );

                    $departmentCheck->execute([(int)$departmentId]);

                    $selectedDepartment = $departmentCheck->fetchColumn();

                    if (!$selectedDepartment) {
                        throw new InvalidArgumentException(
                            "The selected department does not exist."
                        );
                    }
                }

                // Insert the student record.
                $insert = $pdo->prepare(
                    "INSERT INTO students
                    (
                        student_no,
                        full_name,
                        email,
                        phone,
                        gender,
                        department_id,
                        year_of_study
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                $insert->execute([
                    $studentNo,
                    $fullName,
                    $email !== "" ? $email : null,
                    $phone !== "" ? $phone : null,
                    $gender,
                    $selectedDepartment ? (int)$selectedDepartment : null,
                    (int)$yearOfStudy
                ]);

                $message = "Student registered successfully!";
                $messageType = "success";

                // Clear the form after successful registration.
                $studentNo = "";
                $fullName = "";
                $email = "";
                $phone = "";
                $gender = "";
                $departmentId = "";
                $yearOfStudy = "";

            } catch (InvalidArgumentException $exception) {

                $message = $exception->getMessage();

            } catch (PDOException $exception) {

                error_log(
                    "Student registration failed: " .
                    $exception->getMessage()
                );

                if ($exception->getCode() === "23000") {
                    $message =
                        "This Student ID or email address may already exist.";
                } else {
                    $message =
                        "Unable to register student. Please check the database.";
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

    <title>Add Student | CampusHub</title>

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
            max-width: 850px;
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

        .form-group {
            min-width: 0;
        }

        .full-width {
            grid-column: 1 / -1;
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

            .full-width {
                grid-column: auto;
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

        <h1>Add New Student</h1>

        <p class="subtitle">
            Register a student and assign an academic department.
        </p>

    </header>


    <section class="form-card">

        <div class="form-heading">
            <h2>Student Information</h2>

            <p>
                Fields marked with * are required.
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


        <?php if (empty($departments)): ?>

            <div class="message error">
                No departments are available yet.
                Please add a department before registering students.

                <p style="margin-top: 12px;">
                    <a
                        href="add_department.php"
                        style="color: #7dd3fc;"
                    >
                        + Add Department
                    </a>
                </p>
            </div>

        <?php else: ?>

            <form method="POST" action="add_student.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <div class="form-grid">

                    <div class="form-group">

                        <label for="student_no">
                            Student ID *
                        </label>

                        <input

                            type="text"
                            id="student_no"
                            name="student_no"
                            maxlength="30"
                            placeholder="Example: CSE001"
                            pattern="[A-Za-z0-9-]{2,30}"
                            value="<?= e($studentNo) ?>"
                            required
                        >

                        <small class="hint">
                            Each student must have a unique ID.
                        </small>

                    </div>


                    <div class="form-group">

                        <label for="full_name">
                            Full Name *
                        </label>

                        <input
                            type="text"
                            id="full_name"
                            name="full_name"
                            maxlength="150"
                            placeholder="Enter student's full name"
                            value="<?= e($fullName) ?>"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label for="email">
                            Email Address
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="190"
                            placeholder="student@example.com"
                            value="<?= e($email) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="phone">
                            Phone Number
                        </label>

                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            maxlength="30"
                            placeholder="Enter phone number"
                            value="<?= e($phone) ?>"
                        >

                    </div>


                    <div class="form-group">

                        <label for="gender">
                            Gender *
                        </label>

                        <select
                            id="gender"
                            name="gender"
                            required
                        >

                            <option value="">
                                Select Gender
                            </option>

                            <option
                                value="Male"
                                <?= $gender === "Male" ? "selected" : "" ?>
                            >
                                Male
                            </option>

                            <option
                                value="Female"
                                <?= $gender === "Female" ? "selected" : "" ?>
                            >
                                Female
                            </option>

                            <option
                                value="Other"
                                <?= $gender === "Other" ? "selected" : "" ?>
                            >
                                Other
                            </option>

                        </select>

                    </div>


                    <div class="form-group">

                        <label for="department_id">
                            Department
                        </label>

                        <select
                            id="department_id"
                            name="department_id"
                        >

                            <option value="">
                                Select Department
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


                    <div class="form-group full-width">

                        <label for="year_of_study">
                            Year of Study *
                        </label>

                        <select
                            id="year_of_study"
                            name="year_of_study"
                            required
                        >

                            <option value="">
                                Select Academic Year
                            </option>

                            <?php for ($year = 1; $year <= 6; $year++): ?>

                                <option
                                    value="<?= $year ?>"
                                    <?= (string)$yearOfStudy ===
                                        (string)$year
                                        ? "selected"
                                        : "" ?>
                                >
                                    Year <?= $year ?>
                                </option>

                            <?php endfor; ?>

                        </select>

                    </div>

                </div>


                <div class="button-group">

                    <button type="submit">
                        Register Student →
                    </button>

                    <a
                        href="admin_dashboard.php"
                        class="back-button"
                    >
                        Back to Dashboard
                    </a>

                </div>

            </form>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
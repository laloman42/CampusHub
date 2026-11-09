<?php
require_once "config.php";

// Only administrators can edit student records.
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

// Load the selected student.
try {
    $stmt = $pdo->prepare(
        "SELECT *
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

    // Load departments for the dropdown.
    $departmentStmt = $pdo->query(
        "SELECT id, department_code, department_name
         FROM departments
         ORDER BY department_name ASC"
    );

    $departments = $departmentStmt->fetchAll();

} catch (PDOException $exception) {
    error_log(
        "Student edit page loading failed: "
        . $exception->getMessage()
    );

    http_response_code(500);
    exit("Unable to load student information.");
}

// Process student update.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $message = "Your session expired. Refresh the page and try again.";

    } else {

        $studentNo = strtoupper(
            trim($_POST["student_no"] ?? "")
        );

        $fullName = trim(
            $_POST["full_name"] ?? ""
        );

        $email = trim(
            $_POST["email"] ?? ""
        );

        $phone = trim(
            $_POST["phone"] ?? ""
        );

        $gender = trim(
            $_POST["gender"] ?? ""
        );

        $departmentId = trim(
            $_POST["department_id"] ?? ""
        );

        $yearOfStudy = trim(
            $_POST["year_of_study"] ?? ""
        );

        $status = trim(
            $_POST["status"] ?? ""
        );

        $allowedGenders = ["Male", "Female", "Other"];
        $allowedStatuses = ["Active", "Inactive"];

        // Validate Student ID.
        if (!preg_match('/^[A-Z0-9-]{2,30}$/', $studentNo)) {

            $message = "Student ID must contain 2–30 letters, numbers or hyphens.";

        } elseif ($fullName === "") {

            $message = "Full name is required.";

        } elseif (strlen($fullName) > 150) {

            $message = "Full name is too long.";

        } elseif (
            $email !== "" &&
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {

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

        } elseif (!in_array($status, $allowedStatuses, true)) {

            $message = "Please select a valid student status.";

        } else {

            try {

                // Check whether the selected department exists.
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

                // Update student information.
                $update = $pdo->prepare(
                    "UPDATE students
                     SET
                        student_no = ?,
                        full_name = ?,
                        email = ?,
                        phone = ?,
                        gender = ?,
                        department_id = ?,
                        year_of_study = ?,
                        status = ?
                     WHERE id = ?"
                );

                $update->execute([
                    $studentNo,
                    $fullName,
                    $email !== "" ? $email : null,
                    $phone !== "" ? $phone : null,
                    $gender,
                    $selectedDepartment
                        ? (int)$selectedDepartment
                        : null,
                    (int)$yearOfStudy,
                    $status,
                    $studentId
                ]);

                $message = "Student information updated successfully!";
                $messageType = "success";

                // Reload the latest saved information.
                $stmt = $pdo->prepare(
                    "SELECT *
                     FROM students
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->execute([$studentId]);
                $student = $stmt->fetch();

            } catch (InvalidArgumentException $exception) {

                $message = $exception->getMessage();

                // Preserve submitted values after validation errors.
                $student = array_merge($student, [
                    "student_no" => $studentNo,
                    "full_name" => $fullName,
                    "email" => $email,
                    "phone" => $phone,
                    "gender" => $gender,
                    "department_id" => $departmentId,
                    "year_of_study" => $yearOfStudy,
                    "status" => $status
                ]);

            } catch (PDOException $exception) {

                error_log(
                    "Student update failed: "
                    . $exception->getMessage()
                );

                if ($exception->getCode() === "23000") {
                    $message =
                        "This Student ID or email address may already belong to another student.";
                } else {
                    $message =
                        "Unable to update student information. Please try again.";
                }

                // Preserve submitted values after a database error.
                $student = array_merge($student, [
                    "student_no" => $studentNo,
                    "full_name" => $fullName,
                    "email" => $email,
                    "phone" => $phone,
                    "gender" => $gender,
                    "department_id" => $departmentId,
                    "year_of_study" => $yearOfStudy,
                    "status" => $status
                ]);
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

    <title>Edit Student | CampusHub</title>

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

        <h1>Edit Student Information</h1>

        <p class="subtitle">
            Update the selected student's academic and personal information.
        </p>

    </header>


    <section class="form-card">

        <div class="form-heading">
            <h2>Student Information</h2>

            <p>
                Student record ID: <?= (int)$studentId ?>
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


        <form
            method="POST"
            action="edit_student.php?id=<?= (int)$studentId ?>"
        >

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
                        pattern="[A-Za-z0-9-]{2,30}"
                        value="<?= e($student["student_no"]) ?>"
                        required
                    >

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
                        value="<?= e($student["full_name"]) ?>"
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
                        value="<?= e($student["email"]) ?>"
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
                        value="<?= e($student["phone"]) ?>"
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

                        <?php foreach (
                            ["Male", "Female", "Other"] as $genderOption
                        ): ?>

                            <option
                                value="<?= e($genderOption) ?>"
                                <?= $student["gender"] === $genderOption
                                    ? "selected"
                                    : "" ?>
                            >
                                <?= e($genderOption) ?>
                            </option>

                        <?php endforeach; ?>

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
                                <?= (string)$student["department_id"] ===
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


                <div class="form-group">

                    <label for="year_of_study">
                        Year of Study *
                    </label>

                    <select
                        id="year_of_study"
                        name="year_of_study"
                        required
                    >

                        <?php for ($year = 1; $year <= 6; $year++): ?>

                            <option
                                value="<?= $year ?>"
                                <?= (int)$student["year_of_study"] === $year
                                    ? "selected"
                                    : "" ?>
                            >
                                Year <?= $year ?>
                            </option>

                        <?php endfor; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label for="status">
                        Student Status *
                    </label>

                    <select
                        id="status"
                        name="status"
                        required
                    >

                        <option
                            value="Active"
                            <?= $student["status"] === "Active"
                                ? "selected"
                                : "" ?>
                        >
                            Active
                        </option>

                        <option
                            value="Inactive"
                            <?= $student["status"] === "Inactive"
                                ? "selected"
                                : "" ?>
                        >
                            Inactive
                        </option>

                    </select>

                </div>

            </div>


            <div class="button-group">

                <button type="submit">
                    Save Changes →
                </button>

                <a
                    href="students.php"
                    class="back-button"
                >
                    ← Back to Students
                </a>

            </div>

        </form>

    </section>

</main>

</body>
</html>
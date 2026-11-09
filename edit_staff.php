<?php
require_once "config.php";

require_admin();

$message = "";
$messageType = "error";

// Get staff ID from URL or submitted form.
$staffId = filter_var(
    $_POST["staff_id"] ?? $_GET["id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$staffId || $staffId < 1) {
    http_response_code(400);
    exit("Invalid staff ID.");
}

// Load selected staff member and departments.
try {
    $stmt = $pdo->prepare(
        "SELECT id, staff_no, full_name, email, phone,
                department_id, status
         FROM staff
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([$staffId]);
    $staff = $stmt->fetch();

    if (!$staff) {
        http_response_code(404);
        exit("Staff member not found.");
    }

    $departmentStmt = $pdo->query(
        "SELECT id, department_code, department_name
         FROM departments
         ORDER BY department_name ASC"
    );

    $departments = $departmentStmt->fetchAll();

} catch (PDOException $exception) {
    error_log("Staff edit loading failed: " . $exception->getMessage());

    http_response_code(500);
    exit("Unable to load staff information.");
}

// Process staff update.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $message = "Your session expired. Please refresh the page.";

    } else {

        $staffNo = strtoupper(trim($_POST["staff_no"] ?? ""));
        $fullName = trim($_POST["full_name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $departmentId = trim($_POST["department_id"] ?? "");
        $status = trim($_POST["status"] ?? "");

        // Password is optional when editing a staff member.
        $password = $_POST["password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        // Validate submitted information.
        if (!preg_match('/^[A-Z0-9-]{2,30}$/', $staffNo)) {
            $message = "Staff ID must contain 2–30 letters, numbers or hyphens.";

        } elseif ($fullName === "" || strlen($fullName) > 150) {
            $message = "Please enter a valid full name.";

        } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Please enter a valid email address.";

        } elseif (strlen($email) > 190) {
            $message = "Email address is too long.";

        } elseif (strlen($phone) > 30) {
            $message = "Phone number is too long.";

        } elseif (!in_array($status, ["Active", "Inactive"], true)) {
            $message = "Please select a valid staff status.";

        } elseif (
            ($password !== "" || $confirmPassword !== "")
            && strlen($password) < 10
        ) {
            $message = "A new password must contain at least 10 characters.";

        } elseif (
            ($password !== "" || $confirmPassword !== "")
            && !hash_equals($password, $confirmPassword)
        ) {
            $message = "The new passwords do not match.";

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
                        "SELECT id FROM departments WHERE id = ? LIMIT 1"
                    );

                    $departmentCheck->execute([(int)$departmentId]);

                    $selectedDepartment = $departmentCheck->fetchColumn();

                    if (!$selectedDepartment) {
                        throw new InvalidArgumentException(
                            "The selected department does not exist."
                        );
                    }
                }

                // Build update query.
                if ($password !== "") {

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $update = $pdo->prepare(
                        "UPDATE staff
                         SET staff_no = ?,
                             full_name = ?,
                             email = ?,
                             phone = ?,
                             department_id = ?,
                             status = ?,
                             password_hash = ?
                         WHERE id = ?"
                    );

                    $update->execute([
                        $staffNo,
                        $fullName,
                        $email !== "" ? $email : null,
                        $phone !== "" ? $phone : null,
                        $selectedDepartment
                            ? (int)$selectedDepartment
                            : null,
                        $status,
                        $passwordHash,
                        $staffId
                    ]);

                } else {

                    // Keep the existing password if no new password is entered.
                    $update = $pdo->prepare(
                        "UPDATE staff
                         SET staff_no = ?,
                             full_name = ?,
                             email = ?,
                             phone = ?,
                             department_id = ?,
                             status = ?
                         WHERE id = ?"
                    );

                    $update->execute([
                        $staffNo,
                        $fullName,
                        $email !== "" ? $email : null,
                        $phone !== "" ? $phone : null,
                        $selectedDepartment
                            ? (int)$selectedDepartment
                            : null,
                        $status,
                        $staffId
                    ]);
                }

                $message = "Staff information updated successfully!";
                $messageType = "success";

                // Reload saved staff information.
                $stmt = $pdo->prepare(
                    "SELECT id, staff_no, full_name, email, phone,
                            department_id, status
                     FROM staff
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->execute([$staffId]);
                $staff = $stmt->fetch();

            } catch (InvalidArgumentException $exception) {
                $message = $exception->getMessage();

                // Preserve entered values.
                $staff = array_merge($staff, [
                    "staff_no" => $staffNo,
                    "full_name" => $fullName,
                    "email" => $email,
                    "phone" => $phone,
                    "department_id" => $departmentId,
                    "status" => $status
                ]);

            } catch (PDOException $exception) {
                error_log("Staff update failed: " . $exception->getMessage());

                if ($exception->getCode() === "23000") {
                    $message = "This Staff ID or email address may already exist.";
                } else {
                    $message = "Unable to update staff information. Please try again.";
                }

                // Preserve entered values after a database error.
                $staff = array_merge($staff, [
                    "staff_no" => $staffNo,
                    "full_name" => $fullName,
                    "email" => $email,
                    "phone" => $phone,
                    "department_id" => $departmentId,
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Staff | CampusHub</title>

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
            line-height: 1.5;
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

        <h1>Edit Staff Information</h1>

        <p class="subtitle">
            Update staff personal details, department and account status.
        </p>
    </header>

    <section class="form-card">

        <div class="form-heading">
            <h2>Staff Information</h2>

            <p>
                Staff record ID: <?= (int)$staffId ?>
            </p>
        </div>

        <?php if ($message !== ""): ?>
            <div class="message <?= e($messageType) ?>" role="status">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <form
            method="POST"
            action="edit_staff.php?id=<?= (int)$staffId ?>"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="staff_id"
                value="<?= (int)$staffId ?>"
            >

            <div class="form-grid">

                <div class="form-group">
                    <label for="staff_no">Staff ID *</label>

                    <input
                        type="text"
                        id="staff_no"
                        name="staff_no"
                        maxlength="30"
                        pattern="[A-Za-z0-9-]{2,30}"
                        value="<?= e($staff["staff_no"]) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="full_name">Full Name *</label>

                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        maxlength="150"
                        value="<?= e($staff["full_name"]) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="190"
                        value="<?= e($staff["email"]) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="phone">Phone Number</label>

                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        maxlength="30"
                        value="<?= e($staff["phone"]) ?>"
                    >
                </div>

                <div class="form-group">
                    <label for="department_id">Department</label>

                    <select id="department_id" name="department_id">

                        <option value="">Not Assigned</option>

                        <?php foreach ($departments as $department): ?>

                            <option
                                value="<?= (int)$department["id"] ?>"
                                <?= (string)$staff["department_id"] ===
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
                    <label for="status">Staff Status *</label>

                    <select id="status" name="status" required>

                        <option
                            value="Active"
                            <?= $staff["status"] === "Active"
                                ? "selected"
                                : "" ?>
                        >
                            Active
                        </option>

                        <option
                            value="Inactive"
                            <?= $staff["status"] === "Inactive"
                                ? "selected"
                                : "" ?>
                        >
                            Inactive
                        </option>

                    </select>
                </div>

                <div class="form-group">
                    <label for="password">New Password</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="10"
                        autocomplete="new-password"
                        placeholder="Leave blank to keep current password"
                    >

                    <small class="hint">
                        Optional. Enter at least 10 characters to change it.
                    </small>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        minlength="10"
                        autocomplete="new-password"
                        placeholder="Repeat new password"
                    >
                </div>

            </div>

            <div class="button-group">

                <button type="submit">
                    Save Changes →
                </button>

                <a href="staff.php" class="back-button">
                    ← Back to Staff
                </a>

            </div>

        </form>

    </section>

</main>

</body>
</html>
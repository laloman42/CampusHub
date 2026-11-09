<?php
require_once "config.php";

// Student login mirkaneessuu
if (
    empty($_SESSION["student_logged_in"]) ||
    empty($_SESSION["student_id"])
) {
    header("Location: student_login.php");
    exit;
}

$studentId = (int)$_SESSION["student_id"];

$error = "";

// Flash success message
$message = "";

if (!empty($_SESSION["student_password_success"])) {
    $message = $_SESSION["student_password_success"];
    unset($_SESSION["student_password_success"]);
}

// Student account mirkaneessuu
$stmt = $pdo->prepare("
    SELECT id, full_name, student_no, password_hash, status
    FROM students
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student || $student["status"] !== "Active") {

    unset(
        $_SESSION["student_id"],
        $_SESSION["student_no"],
        $_SESSION["student_name"],
        $_SESSION["student_logged_in"]
    );

    header("Location: student_login.php");
    exit;
}

// Password change form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $currentPassword = $_POST["current_password"] ?? "";
    $newPassword = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (
        $currentPassword === "" ||
        $newPassword === "" ||
        $confirmPassword === ""
    ) {

        $error = "Please complete all password fields.";

    } elseif (
        empty($student["password_hash"]) ||
        !password_verify(
            $currentPassword,
            $student["password_hash"]
        )
    ) {

        $error = "Your current password is incorrect.";

    } elseif (strlen($newPassword) < 8) {

        $error = "New password must contain at least 8 characters.";

    } elseif ($newPassword !== $confirmPassword) {

        $error = "New password and confirmation do not match.";

    } elseif (
        password_verify(
            $newPassword,
            $student["password_hash"]
        )
    ) {

        $error = "Your new password must be different from your current password.";

    } else {

        // Password haaraa hash gochuu
        $newPasswordHash = password_hash(
            $newPassword,
            PASSWORD_DEFAULT
        );

        try {

            $updateStmt = $pdo->prepare("
                UPDATE students
                SET password_hash = ?
                WHERE id = ?
            ");

            $updateStmt->execute([
                $newPasswordHash,
                $studentId
            ]);

            // Session ID security
            session_regenerate_id(true);

            $_SESSION["student_password_success"] =
                "Your password has been changed successfully.";

            header("Location: student_change_password.php");
            exit;

        } catch (PDOException $e) {

            error_log(
                "Student password update error: " .
                $e->getMessage()
            );

            $error = "Unable to change your password. Please try again.";
        }
    }
}

$institutionName = get_system_setting(
    $pdo,
    "institution_name",
    "CampusHub"
);
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Change Password | <?php echo e($institutionName); ?>
    </title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f3f6fb;
            color: #1e293b;
        }

        .topbar {
            background: #101d35;
            color: white;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .brand {
            color: white;
            font-size: 21px;
            font-weight: bold;
            text-decoration: none;
        }

        .brand span {
            color: #38bdf8;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            font-size: 13px;
        }

        .container {
            max-width: 650px;
            margin: 45px auto;
            padding: 0 18px;
        }

        .heading {
            margin-bottom: 23px;
        }

        .heading h1 {
            font-size: 27px;
            margin-bottom: 8px;
        }

        .heading p {
            color: #64748b;
            font-size: 14px;
            line-height: 1.6;
        }

        .password-card {
            background: white;
            padding: 28px;
            border-radius: 13px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.05);
        }

        .student-info {
            padding: 15px;
            margin-bottom: 24px;
            border-radius: 9px;
            background: #eff6ff;
            color: #1e40af;
            font-size: 13px;
            line-height: 1.8;
        }

        .form-group {
            margin-bottom: 21px;
        }

        .form-group label {
            display: block;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 9px;
        }

        .password-input {
            position: relative;
        }

        .password-input input {
            width: 100%;
            padding: 14px 65px 14px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
        }

        .password-input input:focus {
            outline: none;
            border-color: #0284c7;
        }

        .show-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #0284c7;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }

        .help-text {
            color: #64748b;
            font-size: 12px;
            margin-top: 7px;
        }

        .submit-btn {
            width: 100%;
            padding: 14px;
            background: #0284c7;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .submit-btn:hover {
            background: #0369a1;
        }

        .message {
            padding: 14px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.5;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #0284c7;
            font-size: 13px;
            text-decoration: none;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .footer {
            margin-top: 30px;
            padding: 20px 10px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            color: #64748b;
            font-size: 12px;
        }

        @media(max-width: 600px) {

            .topbar {
                padding: 17px;
            }

            .container {
                margin: 25px auto;
            }

            .password-card {
                padding: 20px;
            }

            .heading h1 {
                font-size: 23px;
            }

        }

    </style>

</head>

<body>

<header class="topbar">

    <a href="student_dashboard.php" class="brand">
        Campus<span>Hub</span>
    </a>

    <a href="student_dashboard.php">
        Back to Dashboard
    </a>

</header>

<main class="container">

    <section class="heading">

        <h1>Change My Password</h1>

        <p>
            Update your account password to help protect
            your student account.
        </p>

    </section>

    <section class="password-card">

        <div class="student-info">

            <strong>
                Student: <?php echo e($student["full_name"]); ?>
            </strong>

            <br>

            Student ID:
            <?php echo e($student["student_no"]); ?>

        </div>

        <?php if ($message !== ""): ?>

            <div class="message success">
                <?php echo e($message); ?>
            </div>

        <?php endif; ?>

        <?php if ($error !== ""): ?>

            <div class="message error">
                <?php echo e($error); ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e(csrf_token()); ?>"
            >

            <div class="form-group">

                <label for="current_password">
                    Current Password
                </label>

                <div class="password-input">

                    <input
                        type="password"
                        id="current_password"
                        name="current_password"
                        placeholder="Enter current password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="show-btn"
                        onclick="togglePassword('current_password', this)"
                    >
                        Show
                    </button>

                </div>

            </div>

            <div class="form-group">

                <label for="new_password">
                    New Password
                </label>

                <div class="password-input">

                    <input
                        type="password"
                        id="new_password"
                        name="new_password"
                        placeholder="Enter new password"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >

                    <button
                        type="button"
                        class="show-btn"
                        onclick="togglePassword('new_password', this)"
                    >
                        Show
                    </button>

                </div>

                <p class="help-text">
                    Use at least 8 characters.
                </p>

            </div>

            <div class="form-group">

                <label for="confirm_password">
                    Confirm New Password
                </label>

                <div class="password-input">

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Enter new password again"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >

                    <button
                        type="button"
                        class="show-btn"
                        onclick="togglePassword('confirm_password', this)"
                    >
                        Show
                    </button>

                </div>

            </div>

            <button type="submit" class="submit-btn">
                Update Password
            </button>

        </form>

        <a href="student_dashboard.php" class="back-link">
            ← Back to Student Dashboard
        </a>

    </section>

    <footer class="footer">

        © <?php echo date("Y"); ?>
        <?php echo e($institutionName); ?>.
        Student Portal.

    </footer>

</main>

<script>

function togglePassword(inputId, button) {

    const input = document.getElementById(inputId);

    if (input.type === "password") {
        input.type = "text";
        button.textContent = "Hide";
    } else {
        input.type = "password";
        button.textContent = "Show";
    }
}

</script>

</body>
</html>
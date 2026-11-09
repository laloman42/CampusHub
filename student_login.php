<?php

require_once "config.php";

// Student already logged in?
if (!empty($_SESSION["student_logged_in"])) {
    header("Location: student_dashboard.php");
    exit;
}

$error = "";

// Login form submitted
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $studentNo = trim($_POST["student_no"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($studentNo === "" || $password === "") {

        $error = "Please enter your Student ID and password.";

    } else {

        // Find student in database
        $stmt = $pdo->prepare("
            SELECT
                id,
                student_no,
                full_name,
                password_hash,
                status
            FROM students
            WHERE student_no = ?
            LIMIT 1
        ");

        $stmt->execute([$studentNo]);

        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        // Verify Student ID and password
        if (
            $student &&
            $student["status"] === "Active" &&
            !empty($student["password_hash"]) &&
            password_verify($password, $student["password_hash"])
        ) {

            // Session security
            session_regenerate_id(true);

            // Remove previous Admin and Staff sessions
            unset(
                $_SESSION["admin_id"],
                $_SESSION["admin_logged_in"],
                $_SESSION["staff_id"],
                $_SESSION["staff_logged_in"],
                $_SESSION["staff_name"],
                $_SESSION["staff_username"]
            );

            // Create Student session
            $_SESSION["student_id"] = (int) $student["id"];
            $_SESSION["student_no"] = $student["student_no"];
            $_SESSION["student_name"] = $student["full_name"];
            $_SESSION["student_logged_in"] = true;

            // Redirect to Student Dashboard
            header("Location: student_dashboard.php");
            exit;

        } else {

            $error = "Invalid Student ID or password, or your account is inactive.";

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

    <title>Student Login | CampusHub</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #081225;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-container {
            width: 100%;
            max-width: 430px;
            background: #101d34;
            padding: 35px;
            border: 1px solid #263c58;
            border-radius: 15px;
            box-shadow: 0 15px 45px rgba(0,0,0,0.25);
        }

        .logo {
            text-align: center;
            margin-bottom: 25px;
        }

        .logo-icon {
            display: inline-grid;
            place-items: center;
            width: 55px;
            height: 55px;
            border-radius: 13px;
            background: linear-gradient(135deg, #0284c7, #6366f1);
            color: white;
            font-size: 25px;
            font-weight: bold;
            margin-bottom: 12px;
        }

        .logo h1 {
            color: #f8fafc;
            font-size: 25px;
        }

        .logo h1 span {
            color: #38bdf8;
        }

        .logo p {
            color: #9aabc0;
            font-size: 13px;
            margin-top: 8px;
        }

        .login-title {
            color: white;
            font-size: 21px;
            margin-bottom: 8px;
        }

        .description {
            color: #9aabc0;
            font-size: 13px;
            margin-bottom: 25px;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            color: #e2e8f0;
            font-weight: bold;
            font-size: 13px;
            margin-bottom: 9px;
        }

        input {
            width: 100%;
            padding: 14px;
            border: 1px solid #344963;
            border-radius: 8px;
            background: #0b172a;
            color: white;
            font-size: 14px;
            outline: none;
        }

        input:focus {
            border-color: #38bdf8;
        }

        input::placeholder {
            color: #71839a;
        }

        .password-box {
            position: relative;
        }

        .password-box input {
            padding-right: 75px;
        }

        .show-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent;
            border: none;
            color: #38bdf8;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
        }

        .login-btn {
            width: 100%;
            padding: 14px;
            background: #0284c7;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 5px;
        }

        .login-btn:hover {
            background: #0369a1;
        }

        .error-message {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 18px;
        }

        .back-home {
            display: block;
            text-align: center;
            margin-top: 23px;
            color: #38bdf8;
            text-decoration: none;
            font-size: 13px;
        }

        .back-home:hover {
            text-decoration: underline;
        }

        .footer {
            text-align: center;
            color: #71839a;
            font-size: 11px;
            margin-top: 25px;
        }

        @media(max-width: 450px) {
            .login-container {
                padding: 25px 20px;
            }
        }

    </style>

</head>

<body>

<div class="login-container">

    <div class="logo">

        <div class="logo-icon">C</div>

        <h1>Campus<span>Hub</span></h1>

        <p>Smart Campus Management System</p>

    </div>

    <h2 class="login-title">Student Login</h2>

    <p class="description">
        Login using your Student ID and password.
    </p>

    <?php if ($error !== ""): ?>

        <div class="error-message">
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

            <label for="student_no">Student ID</label>

            <input
                type="text"
                id="student_no"
                name="student_no"
                placeholder="Enter your Student ID"
                value="<?php echo e($_POST["student_no"] ?? ""); ?>"
                required
                autocomplete="username"
            >

        </div>

        <div class="form-group">

            <label for="password">Password</label>

            <div class="password-box">

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                    autocomplete="current-password"
                >

                <button
                    type="button"
                    class="show-password"
                    onclick="togglePassword()"
                >
                    Show
                </button>

            </div>

        </div>

        <button type="submit" class="login-btn">
            Login to Student Portal
        </button>

    </form>

    <a href="index.php" class="back-home">
        ← Back to Homepage
    </a>

    <div class="footer">
        © <?php echo date("Y"); ?> CampusHub.
        All Rights Reserved.
    </div>

</div>

<script>

function togglePassword() {

    const password = document.getElementById("password");
    const button = document.querySelector(".show-password");

    if (password.type === "password") {
        password.type = "text";
        button.textContent = "Hide";
    } else {
        password.type = "password";
        button.textContent = "Show";
    }
}

</script>

</body>
</html>
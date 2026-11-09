<?php
require_once "config.php";

$error = "";
$staffNo = "";

// Redirect logged-in staff to their dashboard.
if (is_staff_logged_in()) {
    header("Location: staff_dashboard.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $error = "Your session expired. Please refresh the page.";

    } else {

        $staffNo = strtoupper(trim($_POST["staff_no"] ?? ""));
        $password = $_POST["password"] ?? "";

        if ($staffNo === "" || $password === "") {

            $error = "Please enter your Staff ID and password.";

        } else {

            try {

                // Find the staff account.
                $stmt = $pdo->prepare(
                    "SELECT
                        id,
                        staff_no,
                        full_name,
                        department_id,
                        password_hash,
                        status
                     FROM staff
                     WHERE staff_no = ?
                     LIMIT 1"
                );

                $stmt->execute([$staffNo]);

                $staff = $stmt->fetch();

                // Only active staff with a valid password can log in.
                if (
                    $staff &&
                    $staff["status"] === "Active" &&
                    password_verify(
                        $password,
                        $staff["password_hash"]
                    )
                ) {

                    // Create a new session ID after successful login.
                    session_regenerate_id(true);

                    // Clear any previous administrator session.
                    unset(
                        $_SESSION["admin_id"],
                        $_SESSION["admin_username"],
                        $_SESSION["admin_name"],
                        $_SESSION["admin_logged_in"]
                    );
					// Regenerate session ID
session_regenerate_id(true);

// Remove previous Student and Admin sessions
unset(
    $_SESSION["student_id"],
    $_SESSION["student_no"],
    $_SESSION["student_name"],
    $_SESSION["student_logged_in"],
    $_SESSION["admin_id"],
    $_SESSION["admin_logged_in"]
);

                    // Store staff session information.
                    $_SESSION["staff_id"] = (int)$staff["id"];
                    $_SESSION["staff_no"] = $staff["staff_no"];
                    $_SESSION["staff_name"] = $staff["full_name"];
                    $_SESSION["staff_department_id"] =
                        $staff["department_id"] !== null
                            ? (int)$staff["department_id"]
                            : null;

                    $_SESSION["staff_logged_in"] = true;

                    // Redirect to staff dashboard.
                    header("Location: staff_dashboard.php");
                    exit;

                } else {

                    // Use a generic error message.
                    $error = "Invalid Staff ID or password, or your account is inactive.";
                }

            } catch (PDOException $exception) {

                error_log(
                    "Staff login error: " .
                    $exception->getMessage()
                );

                $error = "Unable to login right now. Please try again.";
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

    <title>Staff Login | CampusHub</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: Arial, Helvetica, sans-serif;

            background:
                radial-gradient(
                    circle at top right,
                    rgba(56, 189, 248, 0.15),
                    transparent 40%
                ),
                #081225;

            color: #f8fafc;
        }

        .login-container {
            width: 100%;
            max-width: 440px;
            padding: 35px;

            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 17px;

            box-shadow: 0 25px 65px rgba(0, 0, 0, 0.3);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 30px;
        }

        .brand-icon {
            width: 48px;
            height: 48px;

            display: grid;
            place-items: center;

            background: linear-gradient(
                135deg,
                #0284c7,
                #6366f1
            );

            border-radius: 12px;
            color: white;
            font-size: 23px;
            font-weight: bold;
        }

        .brand-name {
            font-size: 21px;
            font-weight: bold;
        }

        .brand-name span {
            color: #38bdf8;
        }

        h1 {
            margin-bottom: 9px;
            font-size: 29px;
        }

        .subtitle {
            margin-bottom: 26px;
            color: #9aabc0;
            font-size: 14px;
            line-height: 1.7;
        }

        .error-message {
            margin-bottom: 18px;
            padding: 12px;

            background: #451a1a;
            color: #fecaca;

            border: 1px solid #7f1d1d;
            border-radius: 8px;

            font-size: 13px;
            line-height: 1.6;
        }

        label {
            display: block;
            margin: 17px 0 8px;

            color: #e2e8f0;
            font-size: 13px;
            font-weight: bold;
        }

        input {
            width: 100%;
            min-height: 48px;
            padding: 12px;

            background: #081225;
            color: #f8fafc;

            border: 1px solid #354b68;
            border-radius: 8px;

            outline: none;
            font-size: 14px;
        }

        input:focus {
            border-color: #38bdf8;

            box-shadow:
                0 0 0 3px rgba(56, 189, 248, 0.1);
        }

        .input-wrapper {
            position: relative;
        }

        .password-input {
            padding-right: 75px;
        }

        .toggle-password {
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);

            padding: 5px;

            background: transparent;
            border: none;

            color: #38bdf8;
            font-weight: bold;
            cursor: pointer;
        }

        .login-button {
            width: 100%;
            min-height: 49px;
            margin-top: 25px;

            background: #38bdf8;
            color: #061321;

            border: none;
            border-radius: 8px;

            font-size: 15px;
            font-weight: bold;
            cursor: pointer;

            transition: 0.3s;
        }

        .login-button:hover {
            background: #7dd3fc;
            transform: translateY(-2px);
        }

        .back-link {
            display: block;
            margin-top: 23px;

            color: #38bdf8;
            text-align: center;
            text-decoration: none;

            font-size: 13px;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .security-note {
            margin-top: 25px;
            padding-top: 17px;

            border-top: 1px solid #263c58;

            color: #9aabc0;
            text-align: center;
            font-size: 12px;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 25px 20px;
            }

            h1 {
                font-size: 25px;
            }
        }
    </style>

</head>

<body>

    <main class="login-container">

        <div class="brand">

            <div class="brand-icon">C</div>

            <div class="brand-name">
                Campus<span>Hub</span>
            </div>

        </div>


        <h1>Staff Login</h1>

        <p class="subtitle">
            Welcome to CampusHub.
            Sign in using your Staff ID and password.
        </p>


        <?php if ($error !== ""): ?>

            <div class="error-message" role="alert">
                <?= e($error) ?>
            </div>

        <?php endif; ?>


        <form method="POST" action="staff_login.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >


            <label for="staff_no">
                Staff ID
            </label>

            <input
                type="text"
                id="staff_no"
                name="staff_no"
                maxlength="30"
                placeholder="Enter your Staff ID"
                value="<?= e($staffNo) ?>"
                autocomplete="username"
                required
                autofocus
            >


            <label for="password">
                Password
            </label>

            <div class="input-wrapper">

                <input
                    type="password"
                    id="password"
                    name="password"
                    class="password-input"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    id="togglePassword"
                >
                    Show
                </button>

            </div>


            <button
                type="submit"
                class="login-button"
            >
                Sign In →
            </button>

        </form>


        <a href="index.php" class="back-link">
            ← Back to Homepage
        </a>


        <div class="security-note">
            🔒 Secure Staff Access
        </div>

    </main>


    <script>
        const passwordInput =
            document.getElementById("password");

        const toggleButton =
            document.getElementById("togglePassword");

        toggleButton.addEventListener("click", function () {

            const hidden =
                passwordInput.type === "password";

            passwordInput.type =
                hidden ? "text" : "password";

            toggleButton.textContent =
                hidden ? "Hide" : "Show";

        });
    </script>

</body>

</html>
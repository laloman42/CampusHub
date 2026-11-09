<?php
require_once "config.php";

$message = "";
$messageType = "error";
$setupAllowed = false;

// Initial setup is permitted only on the local computer.
$server = $_SERVER["SERVER_NAME"] ?? "";
$remoteAddress = $_SERVER["REMOTE_ADDR"] ?? "";

$isLocal = in_array($server, ["localhost", "127.0.0.1"], true)
    && in_array($remoteAddress, ["127.0.0.1", "::1"], true);

if (!$isLocal) {
    http_response_code(403);
    exit("Admin setup is allowed only on the local computer.");
}

try {
    $adminCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM admins"
    )->fetchColumn();

    $setupAllowed = ($adminCount === 0);

} catch (PDOException $exception) {
    error_log("Admin setup check failed: " . $exception->getMessage());
    exit("Unable to check administrator records.");
}

// Stop setup after the first administrator has been created.
if (!$setupAllowed) {
    http_response_code(403);
    exit(
        "An administrator account already exists. "
        . "Please use the Admin Login page."
    );
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $message = "Invalid request. Please refresh the page.";
    } else {

        $fullName = trim($_POST["full_name"] ?? "");
        $username = trim($_POST["username"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if (
            $fullName === "" ||
            $username === "" ||
            $password === "" ||
            $confirmPassword === ""
        ) {
            $message = "Please fill in all required fields.";

        } elseif (strlen($fullName) > 150) {
            $message = "Full name is too long.";

        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,100}$/', $username)) {
            $message = "Username must be 3–100 characters and contain only letters, numbers, dots, underscores or hyphens.";

        } elseif ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Please enter a valid email address.";

        } elseif (strlen($email) > 190) {
            $message = "Email address is too long.";

        } elseif (strlen($password) < 10) {
            $message = "Password must contain at least 10 characters.";

        } elseif (!hash_equals($password, $confirmPassword)) {
            $message = "Passwords do not match.";

        } else {
            try {
                // Check again before inserting the first administrator.
                $pdo->beginTransaction();

                $count = (int) $pdo->query(
                    "SELECT COUNT(*) FROM admins"
                )->fetchColumn();

                if ($count > 0) {
                    $pdo->rollBack();
                    $message = "An administrator already exists.";

                } else {
                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $stmt = $pdo->prepare(
                        "INSERT INTO admins
                        (full_name, username, email, password_hash)
                        VALUES (?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $fullName,
                        $username,
                        $email !== "" ? $email : null,
                        $passwordHash
                    ]);

                    $pdo->commit();

                    $setupAllowed = false;
                    $messageType = "success";
                    $message = "Administrator created successfully! You can now log in.";
                }

            } catch (PDOException $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    "Admin creation failed: " . $exception->getMessage()
                );

                if ($exception->getCode() === "23000") {
                    $message = "Username or email already exists.";
                } else {
                    $message = "Unable to create administrator. Please check the database.";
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Admin | CampusHub</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px 15px;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: Arial, sans-serif;
            background: #081225;
            color: #f8fafc;
        }

        .container {
            width: 100%;
            max-width: 480px;
            padding: 32px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 16px;
        }

        .logo {
            margin-bottom: 22px;
            color: #38bdf8;
            font-size: 21px;
            font-weight: bold;
        }

        h1 {
            margin-bottom: 8px;
            font-size: 28px;
        }

        .description {
            margin-bottom: 25px;
            color: #9aabc0;
            font-size: 14px;
            line-height: 1.7;
        }

        label {
            display: block;
            margin: 16px 0 7px;
            font-size: 13px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            background: #081225;
            border: 1px solid #354b68;
            border-radius: 7px;
            color: white;
            font-size: 14px;
        }

        input:focus {
            outline: none;
            border-color: #38bdf8;
        }

        button,
        .login-link {
            display: block;
            width: 100%;
            margin-top: 23px;
            padding: 13px;
            border: none;
            border-radius: 8px;
            background: #38bdf8;
            color: #061321;
            text-align: center;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #7dd3fc;
        }

        .login-link {
            background: #263c58;
            color: white;
        }

        .message {
            padding: 12px;
            border-radius: 7px;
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

        @media (max-width: 480px) {
            .container {
                padding: 23px 18px;
            }
        }
    </style>
</head>

<body>

    <main class="container">

        <div class="logo">🎓 CampusHub</div>

        <h1>Create Administrator</h1>

        <p class="description">
            Create the first administrator account
            for your CampusHub Management System.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message <?= e($messageType) ?>" role="status">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($setupAllowed && $messageType !== "success"): ?>

            <form method="POST" action="setup_admin.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrf_token()) ?>"
                >

                <label for="full_name">Full Name *</label>
                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    maxlength="150"
                    required
                >

                <label for="username">Username *</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    minlength="3"
                    maxlength="100"
                    pattern="[a-zA-Z0-9_.-]+"
                    required
                >

                <label for="email">Email</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="190"
                >

                <label for="password">Password *</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="10"
                    autocomplete="new-password"
                    required
                >

                <label for="confirm_password">
                    Confirm Password *
                </label>

                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="10"
                    autocomplete="new-password"
                    required
                >

                <button type="submit">
                    Create Administrator
                </button>

            </form>

        <?php elseif ($messageType === "success"): ?>

            <a class="login-link" href="admin_login.php">
                Go to Admin Login →
            </a>

        <?php endif; ?>

    </main>

</body>
</html>
<?php
require_once "config.php";

// Admin qofatu profile isaa jijjiiruu danda'a.
require_admin();

$adminId = (int) $_SESSION['admin_id'];

$message = "";
$error = "";

// Admin information database irraa fiduu
$stmt = $pdo->prepare("
    SELECT id, full_name, username, email, password_hash, created_at
    FROM admins
    WHERE id = ?
");
$stmt->execute([$adminId]);

$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    die("Admin account not found.");
}

// Form yeroo submit ta'u
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF security validation
    verify_csrf();

    $fullName = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");

    $currentPassword = $_POST["current_password"] ?? "";
    $newPassword = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    // Input validation
    if ($fullName === "" || $email === "") {
        $error = "Full name and email are required.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } elseif (strlen($fullName) < 3) {
        $error = "Full name must contain at least 3 characters.";

    } else {

        // Email account biraatiin qabameera moo?
        $checkEmail = $pdo->prepare("
            SELECT id
            FROM admins
            WHERE email = ? AND id != ?
        ");
        $checkEmail->execute([$email, $adminId]);

        if ($checkEmail->fetch()) {
            $error = "This email address is already used by another admin.";

        } else {

            // Password jijjiiruu yoo barbaade
            if ($newPassword !== "" || $confirmPassword !== "") {

                if ($currentPassword === "") {
                    $error = "Enter your current password.";

                } elseif (!password_verify(
                    $currentPassword,
                    $admin["password_hash"]
                )) {
                    $error = "Your current password is incorrect.";

                } elseif (strlen($newPassword) < 8) {
                    $error = "New password must contain at least 8 characters.";

                } elseif ($newPassword !== $confirmPassword) {
                    $error = "New password and confirmation do not match.";

                } else {

                    // Update profile and password
                    $newHash = password_hash(
                        $newPassword,
                        PASSWORD_DEFAULT
                    );

                    $update = $pdo->prepare("
                        UPDATE admins
                        SET full_name = ?, email = ?, password_hash = ?
                        WHERE id = ?
                    ");

                    $update->execute([
                        $fullName,
                        $email,
                        $newHash,
                        $adminId
                    ]);

                    $message = "Profile and password updated successfully.";
                }

            } else {

                // Password osoo hin jijjiirin profile update gochuu
                $update = $pdo->prepare("
                    UPDATE admins
                    SET full_name = ?, email = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $fullName,
                    $email,
                    $adminId
                ]);

                $message = "Profile updated successfully.";
            }

            // Session information haaromsuu
            if ($message !== "") {
                $_SESSION["admin_name"] = $fullName;

                // Admin dashboard keessatti odeeffannoo haaraa agarsiisuuf
                $stmt = $pdo->prepare("
                    SELECT id, full_name, username, email, password_hash, created_at
                    FROM admins
                    WHERE id = ?
                ");
                $stmt->execute([$adminId]);

                $admin = $stmt->fetch(PDO::FETCH_ASSOC);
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

    <title>Admin Profile | CampusHub</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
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

        .topbar h2 {
            font-size: 22px;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            margin-left: 18px;
            font-size: 14px;
        }

        .topbar a:hover {
            color: #38bdf8;
        }

        .container {
            max-width: 850px;
            margin: 40px auto;
            padding: 0 18px;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .page-heading p {
            color: #64748b;
            font-size: 14px;
        }

        .profile-card {
            background: white;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 5px 25px rgba(15, 23, 42, 0.07);
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 28px;
            padding-bottom: 20px;
            border-bottom: 1px solid #e2e8f0;
        }

        .avatar {
            width: 65px;
            height: 65px;
            background: #0ea5e9;
            color: white;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 25px;
            font-weight: bold;
        }

        .profile-header h2 {
            font-size: 20px;
            margin-bottom: 5px;
        }

        .profile-header p {
            color: #64748b;
            font-size: 13px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            outline: none;
        }

        .form-group input:focus {
            border-color: #0ea5e9;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.12);
        }

        .form-group input[readonly] {
            background: #f1f5f9;
            color: #64748b;
        }

        .section-title {
            margin: 30px 0 18px;
            padding-top: 22px;
            border-top: 1px solid #e2e8f0;
            font-size: 18px;
        }

        .help-text {
            color: #64748b;
            font-size: 12px;
            margin-top: 7px;
        }

        .btn {
            background: #0284c7;
            border: none;
            color: white;
            padding: 13px 22px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .btn:hover {
            background: #0369a1;
        }

        .message {
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .footer-note {
            color: #64748b;
            font-size: 12px;
            margin-top: 22px;
        }

        @media (max-width: 600px) {
            .topbar {
                padding: 17px;
            }

            .topbar a {
                margin-left: 0;
                margin-right: 14px;
            }

            .container {
                margin: 25px auto;
            }

            .profile-card {
                padding: 20px;
            }

            .page-heading h1 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<header class="topbar">

    <h2>CampusHub</h2>

    <nav>
        <a href="admin_dashboard.php">Dashboard</a>
        <a href="students.php">Students</a>
        <a href="admin_logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <div class="page-heading">
        <h1>Admin Profile</h1>
        <p>Manage your account information and password.</p>
    </div>

    <section class="profile-card">

        <div class="profile-header">

            <div class="avatar">
                <?php echo strtoupper(substr($admin["full_name"], 0, 1)); ?>
            </div>

            <div>
                <h2>
                    <?php echo e($admin["full_name"]); ?>
                </h2>

                <p>
                    Administrator Account
                </p>
            </div>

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
                <label>Full Name</label>

                <input
                    type="text"
                    name="full_name"
                    value="<?php echo e($admin["full_name"]); ?>"
                    required
                    minlength="3"
                >
            </div>

            <div class="form-group">
                <label>Username</label>

                <input
                    type="text"
                    value="<?php echo e($admin["username"]); ?>"
                    readonly
                >

                <p class="help-text">
                    Username cannot be changed from this page.
                </p>
            </div>

            <div class="form-group">
                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    value="<?php echo e($admin["email"]); ?>"
                    required
                >
            </div>

            <h3 class="section-title">
                Change Password
            </h3>

            <p class="help-text">
                Leave these password fields empty if you do not want
                to change your password.
            </p>

            <div class="form-group">
                <label>Current Password</label>

                <input
                    type="password"
                    name="current_password"
                    placeholder="Enter current password"
                    autocomplete="current-password"
                >
            </div>

            <div class="form-group">
                <label>New Password</label>

                <input
                    type="password"
                    name="new_password"
                    placeholder="Enter new password"
                    minlength="8"
                    autocomplete="new-password"
                >
            </div>

            <div class="form-group">
                <label>Confirm New Password</label>

                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Confirm new password"
                    minlength="8"
                    autocomplete="new-password"
                >
            </div>

            <button type="submit" class="btn">
                Save Changes
            </button>

        </form>

        <p class="footer-note">
            Account created:
            <?php echo e($admin["created_at"]); ?>
        </p>

    </section>

</main>

</body>
</html>
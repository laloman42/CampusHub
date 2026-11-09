<?php
require_once "config.php";

// Student login check
if (
    empty($_SESSION["student_logged_in"]) ||
    empty($_SESSION["student_id"])
) {
    header("Location: student_login.php");
    exit;
}

$studentId = (int) $_SESSION["student_id"];

$error = "";
$message = "";

// Student information
$stmt = $pdo->prepare("
    SELECT id, student_no, full_name, email, phone, status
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

// Previous success message
if (!empty($_SESSION["profile_update_success"])) {
    $message = $_SESSION["profile_update_success"];
    unset($_SESSION["profile_update_success"]);
}

// Form submit
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");

    if ($email === "") {

        $error = "Email address is required.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } elseif (strlen($email) > 150) {

        $error = "Email address is too long.";

    } elseif (strlen($phone) > 30) {

        $error = "Phone number is too long.";

    } else {

        // Check whether another student uses this email
        $checkEmail = $pdo->prepare("
            SELECT id
            FROM students
            WHERE email = ?
              AND id != ?
            LIMIT 1
        ");

        $checkEmail->execute([
            $email,
            $studentId
        ]);

        if ($checkEmail->fetch()) {

            $error = "This email is already used by another student.";

        } else {

            try {

                $update = $pdo->prepare("
                    UPDATE students
                    SET email = ?, phone = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $email,
                    $phone !== "" ? $phone : null,
                    $studentId
                ]);

                $_SESSION["profile_update_success"] =
                    "Your profile information was updated successfully.";

                header("Location: student_update_profile.php");
                exit;

            } catch (PDOException $e) {

                error_log(
                    "Student profile update error: " .
                    $e->getMessage()
                );

                $error = "Unable to update your profile. Please try again.";
            }
        }
    }

    // Keep submitted values when validation fails
    $student["email"] = $email;
    $student["phone"] = $phone;
}

// Institution name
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
        Edit My Profile | <?php echo e($institutionName); ?>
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
            padding: 18px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .brand {
            color: white;
            text-decoration: none;
            font-size: 21px;
            font-weight: bold;
        }

        .brand span {
            color: #38bdf8;
        }

        .topbar a:last-child {
            color: #38bdf8;
            text-decoration: none;
            font-size: 13px;
        }

        .container {
            max-width: 700px;
            margin: 40px auto;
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

        .profile-card {
            background: white;
            padding: 28px;
            border-radius: 13px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.05);
        }

        .student-info {
            padding: 17px;
            background: #eff6ff;
            color: #1e40af;
            border-radius: 9px;
            margin-bottom: 25px;
            font-size: 13px;
            line-height: 1.8;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 9px;
        }

        .form-group input {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
        }

        .form-group input:focus {
            outline: none;
            border-color: #0284c7;
        }

        .help-text {
            color: #64748b;
            font-size: 12px;
            margin-top: 7px;
        }

        .btn {
            display: inline-block;
            padding: 13px 20px;
            background: #0284c7;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
        }

        .btn:hover {
            background: #0369a1;
        }

        .cancel-btn {
            background: #e2e8f0;
            color: #1e293b;
            margin-left: 9px;
        }

        .cancel-btn:hover {
            background: #cbd5e1;
        }

        .message {
            padding: 14px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-size: 13px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .note {
            margin-top: 22px;
            padding: 15px;
            background: #eff6ff;
            color: #1e40af;
            border-radius: 8px;
            font-size: 12px;
            line-height: 1.7;
        }

        .footer {
            margin-top: 30px;
            padding: 22px 10px;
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

            .profile-card {
                padding: 19px;
            }

            .heading h1 {
                font-size: 23px;
            }

            .cancel-btn {
                margin-left: 0;
                margin-top: 10px;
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

        <h1>Edit My Profile</h1>


        <p>
            Update your email address and phone number.
        </p>

    </section>

    <section class="profile-card">

        <div class="student-info">

            <strong>
                <?php echo e($student["full_name"]); ?>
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

                <label>Student ID</label>

                <input
                    type="text"
                    value="<?php echo e($student["student_no"]); ?>"
                    readonly
                >

                <p class="help-text">
                    Student ID can only be changed by the administrator.
                </p>

            </div>

            <div class="form-group">

                <label>Full Name</label>

                <input
                    type="text"
                    value="<?php echo e($student["full_name"]); ?>"
                    readonly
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
                    value="<?php echo e($student["email"]); ?>"
                    maxlength="150"
                    required
                >

            </div>

            <div class="form-group">

                <label for="phone">
                    Phone Number
                </label>

                <input
                    type="text"
                    id="phone"
                    name="phone"
                    value="<?php echo e($student["phone"] ?? ""); ?>"
                    maxlength="30"
                    placeholder="Enter your phone number"
                >

            </div>

            <button type="submit" class="btn">
                Save Profile Changes
            </button>

            <a
                href="student_profile.php"
                class="btn cancel-btn"
            >
                Cancel
            </a>

        </form>

        <div class="note">
            <strong>Note:</strong>
            Your Student ID, department and year of study
            can only be updated by the administrator.
        </div>

    </section>

    <footer class="footer">

        © <?php echo date("Y"); ?>
        <?php echo e($institutionName); ?>.
        Student Portal.

    </footer>

</main>

</body>
</html>
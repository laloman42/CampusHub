<?php
require_once "config.php";

require_admin();

$message = "";
$error = "";

// Active students fiduu
$stmt = $pdo->query("
    SELECT id, student_no, full_name, email
    FROM students
    WHERE status = 'Active'
    ORDER BY full_name ASC
");

$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Password save gochuu
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $studentId = (int)($_POST["student_id"] ?? 0);
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if ($studentId <= 0) {

        $error = "Please select a student.";

    } elseif (strlen($password) < 8) {

        $error = "Password must contain at least 8 characters.";

    } elseif ($password !== $confirmPassword) {

        $error = "Passwords do not match.";

    } else {

        // Student account mirkaneessuu
        $check = $pdo->prepare("
            SELECT id
            FROM students
            WHERE id = ?
              AND status = 'Active'
        ");

        $check->execute([$studentId]);

        if (!$check->fetch()) {

            $error = "Selected student was not found or is inactive.";

        } else {

            // Password hash gochuu
            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $update = $pdo->prepare("
                UPDATE students
                SET password_hash = ?
                WHERE id = ?
            ");

            $update->execute([
                $passwordHash,
                $studentId
            ]);

            $message = "Student password created successfully.";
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

    <title>Set Student Password | CampusHub</title>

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
            padding: 18px 25px;
        }

        .container {
            max-width: 650px;
            margin: 40px auto;
            padding: 0 18px;
        }

        .card {
            background: white;
            padding: 28px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.06);
        }

        h1 {
            margin-bottom: 10px;
            font-size: 25px;
        }

        .description {
            color: #64748b;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 8px;
        }

        input, select {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
        }

        input:focus, select:focus {
            outline: none;
            border-color: #0284c7;
        }

        .btn {
            background: #0284c7;
            color: white;
            border: none;
            padding: 13px 22px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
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

        .note {
            background: #eff6ff;
            color: #1e40af;
            padding: 14px;
            border-radius: 8px;
            margin-top: 20px;
            font-size: 13px;
            line-height: 1.6;
        }

    </style>

</head>

<body>

<header class="topbar">
    <h2>CampusHub</h2>
</header>

<main class="container">

    <section class="card">

        <h1>Set Student Password</h1>

        <p class="description">
            Create a secure password for a registered student
            so that the student can log in to CampusHub.
        </p>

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

                <label>Select Student</label>

                <select name="student_id" required>

                    <option value="">
                        -- Choose Student --
                    </option>

                    <?php foreach ($students as $student): ?>

                        <option value="<?php echo (int)$student["id"]; ?>">

                            <?php
                            echo e(
                                $student["student_no"] .
                                " - " .
                                $student["full_name"]
                            );
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label>New Password</label>

                <input
                    type="password"
                    name="password"
                    minlength="8"
                    autocomplete="new-password"
                    placeholder="Enter new password"
                    required
                >

            </div>

            <div class="form-group">

                <label>Confirm Password</label>

                <input
                    type="password"
                    name="confirm_password"
                    minlength="8"
                    autocomplete="new-password"
                    placeholder="Enter password again"
                    required
                >

            </div>

            <button type="submit" class="btn">
                Create Student Password
            </button>

        </form>

        <div class="note">
            Password must contain at least 8 characters.
            It will be securely hashed before being saved.
        </div>

    </section>

</main>

</body>
</html>
<?php
require_once "config.php";

require_admin();

$message = "";
$error = "";

// Settings default
$settings = [
    "institution_name" => "CampusHub Institution",
    "academic_year" => "2026/2027",
    "current_semester" => "Semester 1",
    "contact_email" => "",
    "contact_phone" => "",
    "institution_address" => ""
];

// Settings database irraa dubbisuu
$stmt = $pdo->query("
    SELECT setting_key, setting_value
    FROM system_settings
");

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as $row) {
    if (array_key_exists($row["setting_key"], $settings)) {
        $settings[$row["setting_key"]] = $row["setting_value"];
    }
}

// Form submit
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $newSettings = [
        "institution_name" => trim($_POST["institution_name"] ?? ""),
        "academic_year" => trim($_POST["academic_year"] ?? ""),
        "current_semester" => trim($_POST["current_semester"] ?? ""),
        "contact_email" => trim($_POST["contact_email"] ?? ""),
        "contact_phone" => trim($_POST["contact_phone"] ?? ""),
        "institution_address" => trim($_POST["institution_address"] ?? "")
    ];

    // Validation
    if ($newSettings["institution_name"] === "") {
        $error = "Institution name is required.";

    } elseif ($newSettings["academic_year"] === "") {
        $error = "Academic year is required.";

    } elseif ($newSettings["current_semester"] === "") {
        $error = "Current semester is required.";

    } elseif (
        $newSettings["contact_email"] !== "" &&
        !filter_var($newSettings["contact_email"], FILTER_VALIDATE_EMAIL)
    ) {
        $error = "Please enter a valid email address.";

    } elseif (
        strlen($newSettings["institution_name"]) > 150 ||
        strlen($newSettings["academic_year"]) > 30 ||
        strlen($newSettings["current_semester"]) > 50 ||
        strlen($newSettings["contact_email"]) > 150 ||
        strlen($newSettings["contact_phone"]) > 30 ||
        strlen($newSettings["institution_address"]) > 200
    ) {
        $error = "One or more fields are too long.";

    } else {

        try {

            $pdo->beginTransaction();

            $updateStmt = $pdo->prepare("
                INSERT INTO system_settings
                    (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE
                    setting_value = VALUES(setting_value)
            ");

            foreach ($newSettings as $key => $value) {
                $updateStmt->execute([$key, $value]);
            }

            $pdo->commit();

            $message = "System settings updated successfully.";

            $settings = $newSettings;

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = "Unable to update settings. Please check your database.";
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

    <title>System Settings | CampusHub</title>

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
            padding: 18px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
        }

        .topbar h2 {
            font-size: 22px;
        }

        .topbar nav {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        .topbar a:hover {
            color: #38bdf8;
        }

        .container {
            max-width: 900px;
            margin: 35px auto;
            padding: 0 18px;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .heading p {
            color: #64748b;
            font-size: 14px;
            line-height: 1.6;
        }

        .settings-card {
            background: white;
            padding: 28px;
            border-radius: 13px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
        }

        .settings-card h2 {
            font-size: 19px;
            margin-bottom: 22px;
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

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
            font-family: Arial, sans-serif;
        }

        .form-group textarea {
            min-height: 90px;
            resize: vertical;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.10);
        }

        .help-text {
            color: #64748b;
            font-size: 12px;
            margin-top: 7px;
        }

        .section-divider {
            border: none;
            border-top: 1px solid #e2e8f0;
            margin: 28px 0;
        }

        .btn {
            background: #0284c7;
            color: white;
            border: none;
            padding: 13px 23px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
        }

        .btn:hover {
            background: #0369a1;
        }

        .message {
            padding: 14px;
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
            padding: 16px;
            border-radius: 8px;
            color: #1e40af;
            font-size: 13px;
            line-height: 1.6;
            margin-top: 22px;
        }

        @media (max-width: 600px) {

            .topbar {
                padding: 17px;
            }

            .container {
                margin: 22px auto;
            }

            .settings-card {
                padding: 19px;
            }

            .heading h1 {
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
        <a href="staff.php">Staff</a>
        <a href="attendance_reports.php">Reports</a>
        <a href="profile.php">My Profile</a>
        <a href="admin_logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <section class="heading">

        <h1>System Settings</h1>

        <p>
            Manage your institution information and academic settings.
        </p>

    </section>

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

    <section class="settings-card">

        <h2>Institution Information</h2>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e(csrf_token()); ?>"
            >

            <div class="form-group">

                <label for="institution_name">
                    Institution Name
                </label>

                <input
                    type="text"
                    id="institution_name"
                    name="institution_name"
                    value="<?php echo e($settings["institution_name"]); ?>"
                    maxlength="150"
                    required
                >

            </div>

            <div class="form-group">

                <label for="institution_address">
                    Institution Address
                </label>

                <textarea
                    id="institution_address"
                    name="institution_address"
                    maxlength="200"
                    placeholder="Enter institution address..."
                ><?php echo e($settings["institution_address"]); ?></textarea>

            </div>

            <div class="form-group">

                <label for="contact_email">
                    Contact Email
                </label>

                <input
                    type="email"
                    id="contact_email"
                    name="contact_email"
                    value="<?php echo e($settings["contact_email"]); ?>"
                    maxlength="150"
                    placeholder="example@institution.edu"
                >

            </div>

            <div class="form-group">

                <label for="contact_phone">
                    Contact Phone
                </label>

                <input
                    type="text"
                    id="contact_phone"
                    name="contact_phone"
                    value="<?php echo e($settings["contact_phone"]); ?>"
                    maxlength="30"
                    placeholder="Enter phone number"
                >

            </div>

            <hr class="section-divider">

            <h2>Academic Settings</h2>

            <div class="form-group">

                <label for="academic_year">
                    Current Academic Year
                </label>

                <input
                    type="text"
                    id="academic_year"
                    name="academic_year"
                    value="<?php echo e($settings["academic_year"]); ?>"
                    maxlength="30"
                    placeholder="Example: 2026/2027"
                    required
                >

                <p class="help-text">
                    Enter the academic year used by your institution.
                </p>

            </div>

            <div class="form-group">

                <label for="current_semester">
                    Current Semester
                </label>

                <input
                    type="text"
                    id="current_semester"
                    name="current_semester"
                    value="<?php echo e($settings["current_semester"]); ?>"
                    maxlength="50"
                    placeholder="Example: Semester 1"
                    required
                >

            </div>

            <button type="submit" class="btn">
                Save System Settings
            </button>

        </form>

        <div class="note">
            <strong>Important:</strong>
            These settings update the institution information stored
            in the database. They do not delete or modify student,
            staff, course or attendance records.
        </div>

    </section>

</main>

</body>
</html>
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

$studentId = (int) $_SESSION["student_id"];

// Student odeeffannoo database irraa fiduu
$stmt = $pdo->prepare("
    SELECT
        s.id,
        s.student_no,
        s.full_name,
        s.email,
        s.phone,
        s.gender,
        s.year_of_study,
        s.status,
        s.created_at,
        d.department_name
    FROM students s
    LEFT JOIN departments d
        ON s.department_id = d.id
    WHERE s.id = ?
    LIMIT 1
");

$stmt->execute([$studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Student hin jiru ykn account inactive yoo ta'e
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
        My Profile | <?php echo e($institutionName); ?>
    </title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #f3f6fb;
            color: #1e293b;
        }

        a {
            text-decoration: none;
        }

        /* HEADER */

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
            font-size: 20px;
            font-weight: bold;
        }

        .brand span {
            color: #38bdf8;
        }

        .navigation {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 18px;
        }

        .navigation a {
            color: #e2e8f0;
            font-size: 13px;
        }

        .navigation a:hover {
            color: #38bdf8;
        }

        .logout-link {
            background: #dc2626;
            padding: 9px 13px;
            border-radius: 7px;
            color: white !important;
        }

        /* PAGE */

        .container {
            max-width: 950px;
            margin: 38px auto;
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
            line-height: 1.6;
        }

        /* PROFILE HEADER */

        .profile-card {
            background: white;
            padding: 28px;
            border-radius: 13px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
            margin-bottom: 22px;
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 18px;
            padding-bottom: 24px;
            border-bottom: 1px solid #e2e8f0;
        }

        .avatar {
            width: 75px;
            height: 75px;
            flex-shrink: 0;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0369a1;
            font-size: 30px;
            font-weight: bold;
        }

        .profile-header h2 {
            font-size: 22px;
            margin-bottom: 7px;
        }

        .profile-header p {
            color: #64748b;
            font-size: 13px;
        }

        .active-status {
            display: inline-block;
            margin-top: 10px;
            padding: 6px 11px;
            background: #dcfce7;
            color: #166534;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        /* INFORMATION */

        .section-title {
            margin: 25px 0 17px;
            font-size: 18px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }

        .info-item {
            padding: 17px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
            min-width: 0;
        }

        .info-item label {
            display: block;
            color: #64748b;
            font-size: 12px;
            margin-bottom: 8px;
            font-weight: bold;
        }

        .info-item p {
            color: #1e293b;
            font-size: 14px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        /* BUTTONS */

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 25px;
        }

        .btn {
            display: inline-block;
            padding: 12px 18px;
            border-radius: 8px;
            background: #0284c7;
            color: white;
            font-size: 13px;
            font-weight: bold;
        }

        .btn:hover {
            background: #0369a1;
        }

        .secondary-btn {
            background: #e2e8f0;
            color: #1e293b;
        }

        .secondary-btn:hover {
            background: #cbd5e1;
        }

        .note {
            margin-top: 20px;
            padding: 15px;
            background: #eff6ff;
            border-radius: 8px;
            color: #1e40af;
            font-size: 13px;
            line-height: 1.6;
        }

        /* FOOTER */

        .footer {
            margin-top: 30px;
            padding: 22px 10px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            color: #64748b;
            font-size: 12px;
        }

        /* MOBILE */

        @media(max-width: 600px) {

            .topbar {
                padding: 17px;
            }

            .navigation {
                gap: 12px;
            }

            .container {
                margin: 24px auto;
            }

            .profile-card {
                padding: 19px;
            }

            .profile-header {
                align-items: flex-start;
            }

            .avatar {
                width: 58px;
                height: 58px;
                font-size: 23px;
            }

            .profile-header h2 {
                font-size: 18px;
            }

            .page-heading h1 {
                font-size: 23px;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

        }

    </style>

</head>

<body>

<header class="topbar">

    <a href="student_dashboard.php" class="brand">
        Campus<span>Hub</span>
    </a>

    <nav class="navigation">

        <a href="student_dashboard.php">
            Dashboard
        </a>

        <a href="student_courses.php">
            My Courses
        </a>

        <a href="student_profile.php">
            My Profile
        </a>

        <a href="student_logout.php" class="logout-link">
            Logout
        </a>

    </nav>

</header>

<main class="container">

    <section class="page-heading">

        <h1>My Student Profile</h1>

        <p>
            View your personal and academic information.
        </p>

    </section>

    <section class="profile-card">

        <div class="profile-header">

            <div class="avatar">
                <?php
                echo e(
                    strtoupper(
                        substr($student["full_name"], 0, 1)
                    )
                );
                ?>
            </div>

            <div>

                <h2>
                    <?php echo e($student["full_name"]); ?>
                </h2>

                <p>
                    Student ID:
                    <?php echo e($student["student_no"]); ?>
                </p>

                <span class="active-status">
                    <?php echo e($student["status"]); ?> Student
                </span>

            </div>

        </div>

        <h3 class="section-title">
            Personal Information
        </h3>

        <div class="info-grid">

            <div class="info-item">

                <label>Student ID</label>

                <p>
                    <?php echo e($student["student_no"]); ?>
                </p>

            </div>

            <div class="info-item">

                <label>Full Name</label>

                <p>
                    <?php echo e($student["full_name"]); ?>
                </p>

            </div>

            <div class="info-item">

                <label>Email Address</label>

                <p>
                    <?php echo e($student["email"]); ?>
                </p>

            </div>

            <div class="info-item">

                <label>Phone Number</label>

                <p>
                    <?php echo e($student["phone"] ?? "Not provided"); ?>
                </p>

            </div>

            <div class="info-item">

                <label>Gender</label>

                <p>
                    <?php echo e($student["gender"] ?? "Not provided"); ?>
                </p>

            </div>

            <div class="info-item">

                <label>Department</label>

                <p>
                    <?php
                    echo e(
                        $student["department_name"] ?? "Not assigned"
                    );
                    ?>
                </p>

            </div>

            <div class="info-item">

                <label>Year of Study</label>

                <p>
                    Year <?php echo (int)$student["year_of_study"]; ?>
                </p>

            </div>

            <div class="info-item">

                <label>Registration Date</label>

                <p>
                    <?php echo e($student["created_at"]); ?>
                </p>

            </div>

        </div>

        <div class="note">
            Your profile information is displayed from the CampusHub
            database. Contact your administrator if any information
            needs to be corrected.
        </div>

        <div class="actions">
			<a
    href="student_update_profile.php"
    class="btn"
>
    Edit My Profile
</a>

            <a
                href="student_dashboard.php"
                class="btn"
            >
                Back to Dashboard
            </a>

            <a
                href="student_logout.php"
                class="btn secondary-btn"
            >
                Logout
            </a>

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
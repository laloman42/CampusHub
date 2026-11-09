<?php
require_once "config.php";

// Only logged-in active staff can access this page.
require_staff();

$staffId = (int) $_SESSION["staff_id"];

$staff = null;

try {

    // Load logged-in staff information.
    $stmt = $pdo->prepare(
        "SELECT
            s.id,
            s.staff_no,
            s.full_name,
            s.email,
            s.phone,
            s.department_id,
            s.status,
            d.department_code,
            d.department_name
         FROM staff AS s
         LEFT JOIN departments AS d
            ON s.department_id = d.id
         WHERE s.id = ?
         LIMIT 1"
    );

    $stmt->execute([$staffId]);

    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

    // Verify active staff account.
    if (!$staff || $staff["status"] !== "Active") {

        $_SESSION = [];
        session_destroy();

        header("Location: staff_login.php");
        exit;
    }

} catch (PDOException $exception) {

    error_log(
        "Staff profile error: " .
        $exception->getMessage()
    );

    http_response_code(500);

    exit("Unable to load staff profile.");
}

$staffName = $staff["full_name"];

$departmentName =
    $staff["department_name"] ?? "Not assigned";

$departmentCode =
    $staff["department_code"] ?? "N/A";

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Profile | CampusHub</title>

    <style>

        :root {
            --background: #081225;
            --sidebar: #0c192c;
            --surface: #101d34;
            --surface-light: #172943;
            --border: #263c58;
            --blue: #38bdf8;
            --text: #f8fafc;
            --muted: #9aabc0;
            --green: #34d399;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            background: var(--background);
            color: var(--text);
            font-family: Arial, Helvetica, sans-serif;
        }

        a {
            text-decoration: none;
        }

        .layout {
            min-height: 100vh;
            display: grid;
            grid-template-columns: 245px minmax(0, 1fr);
        }

        /* SIDEBAR */

        .sidebar {
            padding: 25px 17px;
            background: var(--sidebar);
            border-right: 1px solid var(--border);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 4px 7px 30px;
            color: white;
            font-size: 20px;
            font-weight: 800;
        }

        .brand-icon {
            width: 42px;
            height: 42px;
            display: grid;
            place-items: center;
            border-radius: 11px;
            background: linear-gradient(135deg, #0284c7, #6366f1);
        }

        .brand-highlight {
            color: var(--blue);
        }

        .nav-title {
            padding: 10px;
            color: #667f9d;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .nav-menu {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .nav-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border-radius: 8px;
            color: #aebdd0;
            font-size: 13px;
        }

        .nav-menu a:hover,
        .nav-menu a.active {
            background: rgba(56,189,248,0.12);
            color: var(--blue);
        }

        .nav-icon {
            width: 22px;
            text-align: center;
            font-size: 17px;
        }

        .sidebar-bottom {
            margin-top: 45px;
            padding-top: 18px;
            border-top: 1px solid var(--border);
        }

        .sidebar-bottom a {
            color: #fca5a5;
        }

        /* MAIN */

        .main {
            min-width: 0;
            padding: 27px 32px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding-bottom: 23px;
            border-bottom: 1px solid var(--border);
        }

        .page-title h1 {
            font-size: 25px;
        }

        .page-title p {
            margin-top: 7px;
            color: var(--muted);
            font-size: 12px;
        }

        .profile-user {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 14px;
            border: 1px solid var(--border);
            background: var(--surface);
            border-radius: 10px;
        }

        .avatar {
            width: 40px;
            height: 40px;
            display: grid;
            place-items: center;
            background: #164e70;
            color: var(--blue);
            border-radius: 50%;
            font-size: 17px;
            font-weight: bold;
        }

        .user-name {
            font-size: 12px;
            font-weight: bold;
        }

        .user-role {
            margin-top: 4px;
            color: var(--muted);
            font-size: 10px;
        }

        /* PROFILE HEADER */

        .profile-banner {
            margin: 28px 0;
            padding: 28px;
            display: flex;
            align-items: center;
            gap: 22px;
            background: linear-gradient(120deg, #10243d, #172943);
            border: 1px solid #314b68;
            border-radius: 14px;
        }

        .large-avatar {
            width: 85px;
            height: 85px;
            min-width: 85px;
            display: grid;
            place-items: center;
            background: linear-gradient(135deg, #0284c7, #6366f1);
            border-radius: 50%;
            color: white;
            font-size: 34px;
            font-weight: bold;
        }

        .profile-banner h2 {
            font-size: 23px;
            margin-bottom: 9px;
        }

        .profile-banner p {
            color: var(--muted);
            font-size: 13px;
        }

        .status {
            display: inline-block;
            margin-top: 12px;
            padding: 7px 12px;
            color: #6ee7b7;
            background: rgba(52,211,153,0.12);
            border: 1px solid rgba(52,211,153,0.25);
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        /* INFORMATION */

        .section-title {
            margin-bottom: 17px;
            font-size: 17px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
        }

        .info-card {
            padding: 21px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 11px;
            transition: 0.2s;
        }

        .info-card:hover {
            border-color: var(--blue);
            transform: translateY(-2px);
        }

        .info-label {
            margin-bottom: 11px;
            color: var(--muted);
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 0.5px;
        }

        .info-value {
            color: var(--text);
            font-size: 15px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .info-icon {
            margin-bottom: 13px;
            font-size: 23px;
        }

        /* BUTTON */

        .button-area {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 19px;
            background: var(--blue);
            color: #061321;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
        }

        .back-button:hover {
            background: #7dd3fc;
        }

        /* FOOTER */

        .footer {
            margin-top: 35px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
            color: var(--muted);
            font-size: 11px;
        }

        /* RESPONSIVE */

        @media(max-width: 900px) {

            .layout {
                grid-template-columns: 205px minmax(0, 1fr);
            }

            .main {
                padding: 22px 17px;
            }

        }

        @media(max-width: 700px) {

            .layout {
                display: block;
            }

            .sidebar {
                padding: 13px;
                border-right: none;
                border-bottom: 1px solid var(--border);
            }

            .brand {
                padding: 5px 6px 15px;
            }

            .nav-title {
                display: none;
            }

            .nav-menu {
                flex-direction: row;
                overflow-x: auto;
                padding-bottom: 5px;
            }

            .nav-menu a {
                flex-shrink: 0;
                font-size: 11px;
                padding: 10px;
            }

            .sidebar-bottom {
                margin-top: 10px;
                padding-top: 10px;
            }

            .main {
                padding: 20px 14px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .profile-user {
                width: 100%;
            }

            .profile-banner {
                padding: 20px;
                gap: 15px;
            }

            .large-avatar {
                width: 65px;
                height: 65px;
                min-width: 65px;
                font-size: 27px;
            }

            .profile-banner h2 {
                font-size: 19px;
            }

        }

        @media(max-width: 420px) {

            .info-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .info-card {
                padding: 17px;
            }

        }

    </style>

</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <a href="staff_dashboard.php" class="brand">

            <span class="brand-icon">C</span>

            <span>
                Campus<span class="brand-highlight">Hub</span>
            </span>

        </a>

        <div class="nav-title">STAFF MENU</div>

        <nav class="nav-menu">

            <a href="staff_dashboard.php">
                <span class="nav-icon">📊</span>
                Dashboard
            </a>

            <a href="staff_students.php">
                <span class="nav-icon">🎓</span>
                Department Students
            </a>

            <a href="staff_courses.php">
                <span class="nav-icon">📚</span>
                My Courses
            </a>

            <a href="attendance.php">
                <span class="nav-icon">📅</span>
                Attendance
            </a>

            <a href="student_attendance_history.php">
                <span class="nav-icon">📊</span>
                Student Attendance History
            </a>

            <a href="attendance_reports.php">
                <span class="nav-icon">📈</span>
                Attendance Reports
            </a>

            <a href="staff_profile.php" class="active">
                <span class="nav-icon">👤</span>
                My Profile
            </a>

        </nav>

        <div class="sidebar-bottom">

            <nav class="nav-menu">

                <a href="staff_logout.php">
                    <span class="nav-icon">🚪</span>
                    Logout
                </a>

            </nav>

        </div>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main">

        <header class="topbar">

            <div class="page-title">

                <h1>My Profile</h1>

                <p>
                    View your personal and professional information.
                </p>

            </div>

            <div class="profile-user">

                <div class="avatar">
                    <?= e(strtoupper(substr($staffName, 0, 1))) ?>
                </div>

                <div>

                    <div class="user-name">
                        <?= e($staffName) ?>
                    </div>

                    <div class="user-role">
                        Staff Member
                    </div>

                </div>

            </div>

        </header>


        <!-- PROFILE HEADER -->

        <section class="profile-banner">

            <div class="large-avatar">
                <?= e(strtoupper(substr($staffName, 0, 1))) ?>
            </div>

            <div>

                <h2><?= e($staffName) ?></h2>

                <p>
                    Staff ID: <?= e($staff["staff_no"]) ?>
                </p>

                <span class="status">
                    ● <?= e($staff["status"]) ?>
                </span>

            </div>

        </section>


        <!-- PROFILE DETAILS -->

        <h2 class="section-title">
            Personal Information
        </h2>

        <section class="info-grid">

            <div class="info-card">

                <div class="info-icon">🆔</div>

                <div class="info-label">
                    STAFF ID
                </div>

                <div class="info-value">
                    <?= e($staff["staff_no"]) ?>
                </div>

            </div>


            <div class="info-card">

                <div class="info-icon">👤</div>

                <div class="info-label">
                    FULL NAME
                </div>

                <div class="info-value">
                    <?= e($staff["full_name"]) ?>
                </div>

            </div>


            <div class="info-card">

                <div class="info-icon">📧</div>

                <div class="info-label">
                    EMAIL ADDRESS
                </div>

                <div class="info-value">
                    <?= e($staff["email"] ?? "Not provided") ?>
                </div>

            </div>


            <div class="info-card">

                <div class="info-icon">📱</div>

                <div class="info-label">
                    PHONE NUMBER
                </div>

                <div class="info-value">
                    <?= e($staff["phone"] ?? "Not provided") ?>
                </div>

            </div>


            <div class="info-card">

                <div class="info-icon">🏢</div>

                <div class="info-label">
                    DEPARTMENT
                </div>

                <div class="info-value">
                    <?= e($departmentName) ?>
                </div>

            </div>


            <div class="info-card">

                <div class="info-icon">🔖</div>

                <div class="info-label">
                    DEPARTMENT CODE
                </div>

                <div class="info-value">
                    <?= e($departmentCode) ?>
                </div>

            </div>


            <div class="info-card">

                <div class="info-icon">✅</div>

                <div class="info-label">
                    ACCOUNT STATUS
                </div>

                <div class="info-value">
                    <?= e($staff["status"]) ?>
                </div>

            </div>

        </section>


        <div class="button-area">

    <a href="edit_staff_profile.php"
       class="back-button">

        ✏️ Edit Profile

    </a>

    <a href="staff_dashboard.php"
       class="back-button">

        ← Back to Dashboard

    </a>

</div>


        <footer class="footer">

            © <?= date("Y") ?> CampusHub.
            Staff Management Portal.

        </footer>

    </main>

</div>

</body>

</html>
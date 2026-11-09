<?php
require_once "config.php";

// Only logged-in staff members can access this dashboard.
require_staff();

$staffId = (int) $_SESSION["staff_id"];

// Dashboard data defaults.
$staff = null;
$totalStudents = 0;
$totalCourses = 0;
$todayAttendance = 0;
$totalAttendance = 0;
$recentAttendance = [];

try {
    // Load the current staff member and department.
    $staffStmt = $pdo->prepare(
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

    $staffStmt->execute([$staffId]);
    $staff = $staffStmt->fetch();

    // Do not allow deleted or inactive staff accounts to continue.
    if (!$staff || $staff["status"] !== "Active") {
        $_SESSION = [];
        session_destroy();

        header("Location: staff_login.php");
        exit;
    }

    $departmentId = $staff["department_id"];

    // Load department statistics when a department is assigned.
    if ($departmentId !== null) {

        $studentStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM students
             WHERE department_id = ?"
        );

        $studentStmt->execute([(int)$departmentId]);
        $totalStudents = (int)$studentStmt->fetchColumn();

        $courseStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM courses
             WHERE department_id = ?"
        );

        $courseStmt->execute([(int)$departmentId]);
        $totalCourses = (int)$courseStmt->fetchColumn();
    }

    // Count attendance records entered by this staff member today.
    $todayStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM attendance
         WHERE staff_id = ?
         AND attendance_date = CURDATE()"
    );

    $todayStmt->execute([$staffId]);
    $todayAttendance = (int)$todayStmt->fetchColumn();

    // Count all attendance records entered by this staff member.
    $totalStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM attendance
         WHERE staff_id = ?"
    );

    $totalStmt->execute([$staffId]);
    $totalAttendance = (int)$totalStmt->fetchColumn();

    // Load the most recent attendance records.
    $recentStmt = $pdo->prepare(
        "SELECT
            a.attendance_date,
            a.attendance_status,
            s.student_no,
            s.full_name AS student_name,
            c.course_code,
            c.course_title
         FROM attendance AS a
         INNER JOIN students AS s
            ON a.student_id = s.id
         INNER JOIN courses AS c
            ON a.course_id = c.id
         WHERE a.staff_id = ?
         ORDER BY a.attendance_date DESC, a.id DESC
         LIMIT 8"
    );

    $recentStmt->execute([$staffId]);
    $recentAttendance = $recentStmt->fetchAll();

} catch (PDOException $exception) {

    error_log(
        "Staff dashboard error: " .
        $exception->getMessage()
    );

    http_response_code(500);

    exit(
        "Unable to load staff dashboard. "
        . "Please check the database tables."
    );
}

$staffName = $staff["full_name"];
$departmentName = $staff["department_name"] ?? "Not assigned";
$departmentCode = $staff["department_code"] ?? "N/A";
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Staff Dashboard | CampusHub</title>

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
            --purple: #a78bfa;
            --orange: #fb923c;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            font-family: Arial, Helvetica, sans-serif;
            background: var(--background);
            color: var(--text);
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
            color: var(--text);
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

        .brand span:last-child span {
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
            transition: 0.2s;
        }

        .nav-menu a:hover,
        .nav-menu a.active {
            background: rgba(56, 189, 248, 0.12);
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

        /* MAIN CONTENT */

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
            font-size: 24px;
        }

        .page-title p {
            margin-top: 5px;
            color: var(--muted);
            font-size: 12px;
        }

        .profile {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 9px 13px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
        }

        .profile-icon {
            width: 38px;
            height: 38px;
            display: grid;
            place-items: center;
            background: #164e70;
            color: var(--blue);
            border-radius: 50%;
            font-size: 15px;
            font-weight: bold;
        }

        .profile-name {
            font-size: 12px;
            font-weight: bold;
        }

        .profile-role {
            margin-top: 3px;
            color: var(--muted);
            font-size: 10px;
        }

        /* WELCOME */

        .welcome {
            margin: 27px 0;
            padding: 28px;
            background:
                radial-gradient(
                    circle at 90% 10%,
                    rgba(56, 189, 248, 0.16),
                    transparent 42%
                ),
                linear-gradient(120deg, #10243d, #111c32);
            border: 1px solid #314b68;
            border-radius: 14px;
        }

        .welcome-label {
            margin-bottom: 9px;
            color: var(--blue);
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .welcome h2 {
            margin-bottom: 9px;
            font-size: 25px;
        }

        .welcome p {
            max-width: 650px;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.8;
        }

        .department-badge {
            display: inline-block;
            margin-top: 16px;
            padding: 7px 11px;
            border: 1px solid rgba(56, 189, 248, 0.25);
            background: rgba(56, 189, 248, 0.09);
            color: #7dd3fc;
            border-radius: 7px;
            font-size: 11px;
            font-weight: bold;
        }

        /* STATISTICS */

        .section-title {
            margin: 28px 0 16px;
            font-size: 16px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }

        .stat-card {
            min-width: 0;
            padding: 20px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            transition: 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: var(--blue);
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            display: grid;
            place-items: center;
            margin-bottom: 16px;
            border-radius: 10px;
            font-size: 19px;
        }

        .icon-blue {
            background: rgba(56, 189, 248, 0.12);
        }

        .icon-purple {
            background: rgba(167, 139, 250, 0.12);
        }

        .icon-green {
            background: rgba(52, 211, 153, 0.12);
        }

        .icon-orange {
            background: rgba(251, 146, 60, 0.12);
        }

        .stat-number {
            font-size: 27px;
            font-weight: 800;
        }

        .stat-label {
            margin-top: 5px;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.5;
        }

        /* DEPARTMENT NOTICE */

        .notice {
            margin-top: 20px;
            padding: 15px;
            background: rgba(251, 146, 60, 0.08);
            border: 1px solid rgba(251, 146, 60, 0.25);
            border-radius: 9px;
            color: #fed7aa;
            font-size: 12px;
            line-height: 1.7;
        }

        /* ATTENDANCE TABLE */

        .table-container {
            overflow-x: auto;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        table {
            width: 100%;
            min-width: 680px;
            border-collapse: collapse;
            text-align: left;
        }

        th {
            padding: 15px;
            background: var(--surface-light);
            color: var(--muted);
            font-size: 11px;
        }

        td {
            padding: 15px;
            border-top: 1px solid var(--border);
            color: #d8e2ef;
            font-size: 12px;
        }

        tr:hover td {
            background: rgba(56, 189, 248, 0.04);
        }

        .attendance-status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 5px;
            font-size: 10px;
            font-weight: bold;
        }

        .present {
            background: rgba(52, 211, 153, 0.1);
            color: #6ee7b7;
        }

        .absent {
            background: rgba(248, 113, 113, 0.1);
            color: #fca5a5;
        }

        .late {
            background: rgba(251, 146, 60, 0.1);
            color: #fdba74;
        }

        .empty-state {
            padding: 35px 20px;
            color: var(--muted);
            text-align: center;
            font-size: 13px;
            line-height: 1.8;
        }

        /* FOOTER */

        .footer {
            margin-top: 30px;
            padding-top: 18px;
            border-top: 1px solid var(--border);
            color: var(--muted);
            font-size: 11px;
        }

        /* RESPONSIVE */

        @media (max-width: 1100px) {
            .layout {
                grid-template-columns: 205px minmax(0, 1fr);
            }

            .main {
                padding: 24px 20px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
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
                padding: 10px;
                font-size: 11px;
            }

            .sidebar-bottom {
                margin-top: 10px;
                padding-top: 10px;
            }

            .main {
                padding: 20px 15px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .profile {
                width: 100%;
            }

            .welcome {
                padding: 21px;
            }

            .welcome h2 {
                font-size: 21px;
            }
        }

        @media (max-width: 420px) {
            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-number {
                font-size: 23px;
            }

            .stat-label {
                font-size: 10px;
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
            <span>Campus<span>Hub</span></span>
        </a>

        <div class="nav-title">STAFF MENU</div>

        <nav class="nav-menu">

            <a href="staff_dashboard.php" class="active">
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
    <span class="nav-icon">📊</span>
    Attendance Reports
</a>
			<a href="staff_profile.php">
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

        <!-- TOPBAR -->

        <header class="topbar">

            <div class="page-title">

                <h1>Staff Dashboard</h1>

                <p>
                    Your campus academic overview
                </p>

            </div>

            <div class="profile">

                <div class="profile-icon">
                    <?= e(strtoupper(substr($staffName, 0, 1))) ?>
                </div>

                <div>

                    <div class="profile-name">
                        <?= e($staffName) ?>
                    </div>

                    <div class="profile-role">
                        Staff Member
                    </div>

                </div>

            </div>

        </header>


        <!-- WELCOME -->

        <section class="welcome">

            <div class="welcome-label">
                CAMPUSHUB STAFF PORTAL
            </div>

            <h2>
                Welcome back, <?= e($staffName) ?>! 👋
            </h2>

            <p>
                Welcome to your personal staff dashboard.
                Here you can view your department information
                and review attendance records that you have entered.
            </p>

            <div class="department-badge">
                <?= e($departmentCode) ?>
                ·
                <?= e($departmentName) ?>
            </div>

        </section>


        <!-- STATISTICS -->

        <h2 class="section-title">
            My Department Overview
        </h2>

        <section class="stats-grid">

            <div class="stat-card">

                <div class="stat-icon icon-blue">
                    🎓
                </div>

                <div class="stat-number">
                    <?= (int)$totalStudents ?>
                </div>

                <div class="stat-label">
                    Students in My Department
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon icon-purple">
                    📚
                </div>

                <div class="stat-number">
                    <?= (int)$totalCourses ?>
                </div>

                <div class="stat-label">
                    Courses in My Department
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon icon-green">
                    📅
                </div>

                <div class="stat-number">
                    <?= (int)$todayAttendance ?>
                </div>

                <div class="stat-label">
                    Attendance Records Entered Today
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon icon-orange">
                    ✅
                </div>

                <div class="stat-number">
                    <?= (int)$totalAttendance ?>
                </div>

                <div class="stat-label">
                    My Total Attendance Records
                </div>

            </div>

        </section>


        <?php if ($staff["department_id"] === null): ?>

            <div class="notice">
                Your staff account is not assigned to a department.
                Please contact the administrator to assign your department.
            </div>

        <?php endif; ?>


        <!-- RECENT ATTENDANCE -->

        <h2 class="section-title">
            My Recent Attendance Records
        </h2>

        <section class="table-container">

            <?php if (empty($recentAttendance)): ?>

                <div class="empty-state">

                    <h3>No Attendance Records Yet</h3>

                    <p>
                        Attendance records entered by you
                        will appear here.
                    </p>

                </div>

            <?php else: ?>

                <table>

                    <thead>

                        <tr>
                            <th>Student ID</th>
                            <th>Student Name</th>
                            <th>Course</th>
                            <th>Date</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($recentAttendance as $record): ?>

                            <tr>

                                <td>
                                    <?= e($record["student_no"]) ?>
                                </td>

                                <td>
                                    <?= e($record["student_name"]) ?>
                                </td>

                                <td>
                                    <?= e($record["course_code"]) ?>
                                    -
                                    <?= e($record["course_title"]) ?>
                                </td>

                                <td>
                                    <?= e($record["attendance_date"]) ?>
                                </td>

                                <td>

                                    <?php
                                    $statusClass = strtolower(
                                        $record["attendance_status"]
                                    );
                                    ?>

                                    <span class="attendance-status <?= e($statusClass) ?>">
                                        <?= e($record["attendance_status"]) ?>
                                    </span>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php endif; ?>

        </section>


        <!-- FOOTER -->

        <footer class="footer">

            © <?= date("Y") ?> CampusHub.
            Staff Management Portal.

        </footer>

    </main>

</div>

</body>

</html>
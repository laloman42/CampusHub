<?php
require_once "config.php";

require_admin();

// Count unread notifications
$totalUnreadNotifications = 0;

try {

    $unreadStmt = $pdo->query("
        SELECT COUNT(*)
        FROM notifications n
        WHERE (
            SELECT COUNT(*)
            FROM students s
            WHERE s.status = 'Active'
            AND (
                n.target_student_id IS NULL
                OR s.id = n.target_student_id
            )
        ) > (
            SELECT COUNT(*)
            FROM notification_reads nr
            WHERE nr.notification_id = n.id
        )
    ");

    $totalUnreadNotifications =
        (int)$unreadStmt->fetchColumn();

} catch (PDOException $exception) {

    error_log(
        'Unread notification count error: ' .
        $exception->getMessage()
    );

}
// Notification statistics
$notificationCountStmt = $pdo->query(
    "SELECT COUNT(*) FROM notifications"
);

$totalNotifications = (int) $notificationCountStmt->fetchColumn();
// Count notifications that still have unread recipients
// Count notifications with unread active recipients

$unreadNotificationStmt = $pdo->query("
    SELECT COUNT(*)
    FROM notifications n

    WHERE EXISTS (

        SELECT 1
        FROM students s

        WHERE s.status = 'Active'

        AND (
            n.target_student_id IS NULL
            OR s.id = n.target_student_id
        )

        AND NOT EXISTS (

            SELECT 1
            FROM notification_reads nr

            WHERE nr.notification_id = n.id
            AND nr.student_id = s.id

        )

    )
");

$totalUnreadNotifications =
    (int) $unreadNotificationStmt->fetchColumn();
require_admin();

// Institution settings
$institutionName = get_system_setting(
    $pdo,
    "institution_name",
    "CampusHub"
);

$academicYear = get_system_setting(
    $pdo,
    "academic_year",
    "2026/2027"
);

$currentSemester = get_system_setting(
    $pdo,
    "current_semester",
    "Semester 1"
);
$institutionName = get_system_setting(
    $pdo,
    "institution_name",
    "CampusHub"
);

$academicYear = get_system_setting(
    $pdo,
    "academic_year",
    "2026/2027"
);

$currentSemester = get_system_setting(
    $pdo,
    "current_semester",
    "Semester 1"
);
// Only logged-in administrators can access this page.
require_admin();

$adminName = $_SESSION["admin_name"]
    ?? $_SESSION["admin_username"]
    ?? "Administrator";

// Dashboard statistics
$totalStudents = 0;
$activeStudents = 0;
$inactiveStudents = 0;

$totalStaff = 0;
$totalDepartments = 0;
$totalCourses = 0;
$totalEnrollments = 0;
$todayAttendance = 0;
$recentStudents = [];
try {
   // Student Statistics
$studentCountsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total_students,

        SUM(CASE
            WHEN status = 'Active' THEN 1
            ELSE 0
        END) AS active_students,

        SUM(CASE
            WHEN status = 'Inactive' THEN 1
            ELSE 0
        END) AS inactive_students

    FROM students
");

$studentCounts = $studentCountsStmt->fetch(PDO::FETCH_ASSOC);

$totalStudents = (int) $studentCounts["total_students"];
$activeStudents = (int) $studentCounts["active_students"];
$inactiveStudents = (int) $studentCounts["inactive_students"];

    $totalStaff = (int) $pdo->query(
        "SELECT COUNT(*) FROM staff"
    )->fetchColumn();

    $totalDepartments = (int) $pdo->query(
        "SELECT COUNT(*) FROM departments"
    )->fetchColumn();

    $totalCourses = (int) $pdo->query(
        "SELECT COUNT(*) FROM courses"
    )->fetchColumn();

    $totalEnrollments = (int) $pdo->query(
        "SELECT COUNT(*) FROM enrollments"
    )->fetchColumn();

    $todayAttendance = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM attendance
         WHERE attendance_date = CURDATE()
         AND attendance_status = 'Present'"
    )->fetchColumn();

    // Get the six most recently registered students.
    $stmt = $pdo->query(
        "SELECT
            s.student_no,
            s.full_name,
            s.year_of_study,
            s.status,
            d.department_name,
            s.created_at
         FROM students AS s
         LEFT JOIN departments AS d
            ON s.department_id = d.id
         ORDER BY s.id DESC
         LIMIT 6"
    );

    $recentStudents = $stmt->fetchAll();

} catch (PDOException $exception) {
    error_log(
        "Dashboard data error: " . $exception->getMessage()
    );

    http_response_code(500);
    exit(
        "Unable to load dashboard information. "
        . "Please check that all database tables have been created."
    );
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

 <title>
    Admin Dashboard | <?php echo e($institutionName); ?>
</title>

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
            --orange: #fb923c;
            --purple: #a78bfa;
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
            padding: 10px 10px;
            color: #667f9d;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .nav-menu {
            display: flex;
            flex-direction: column;
            gap: 6px;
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

        /* MAIN AREA */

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

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 9px 13px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
        }

        .profile-icon {
            width: 35px;
            height: 35px;
            display: grid;
            place-items: center;
            background: #164e70;
            color: var(--blue);
            border-radius: 50%;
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

        /* WELCOME SECTION */

        .welcome {
            margin: 27px 0;
            padding: 27px;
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
            margin-bottom: 8px;
            font-size: 25px;
        }

        .welcome p {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        /* STATISTICS */

        .section-title {
            margin: 28px 0 16px;
            font-size: 16px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 17px;
        }

        .stat-card {
            min-width: 0;
            padding: 21px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            transition: transform 0.2s, border-color 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: var(--blue);
        }

        .stat-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 17px;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            display: grid;
            place-items: center;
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
            color: var(--text);
            font-size: 28px;
            font-weight: 800;
        }

        .stat-label {
            margin-top: 4px;
            color: var(--muted);
            font-size: 12px;
        }

        /* RECENT STUDENTS */

        .table-container {
            overflow-x: auto;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        table {
            width: 100%;
            min-width: 620px;
            border-collapse: collapse;
            text-align: left;
        }

        th {
            padding: 15px 17px;
            background: var(--surface-light);
            color: #9aabc0;
            font-size: 11px;
        }

        td {
            padding: 15px 17px;
            border-top: 1px solid var(--border);
            color: #d8e2ef;
            font-size: 12px;
        }

        tr:hover td {
            background: rgba(56, 189, 248, 0.035);
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            background: rgba(52, 211, 153, 0.1);
            color: #6ee7b7;
            border-radius: 5px;
            font-size: 10px;
            font-weight: bold;
        }

        .status-inactive {
            background: rgba(251, 146, 60, 0.1);
            color: #fdba74;
        }

        .empty-message {
            padding: 25px;
            color: var(--muted);
            text-align: center;
            font-size: 13px;
        }

        /* QUICK ACTIONS */

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 15px;
            margin-top: 18px;
        }

        .action-card {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 17px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            color: var(--text);
            transition: 0.2s;
        }

        .action-card:hover {
            border-color: var(--blue);
            background: var(--surface-light);
        }

        .action-icon {
            font-size: 23px;
        }

        .action-card strong {
            display: block;
            font-size: 12px;
        }

        .action-card small {
            display: block;
            margin-top: 4px;
            color: var(--muted);
            font-size: 10px;
        }

        .footer {
            margin-top: 35px;
            padding-top: 18px;
            border-top: 1px solid var(--border);
            color: var(--muted);
            font-size: 11px;
        }

        /* RESPONSIVE */

        @media (max-width: 1050px) {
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

            .welcome {
                padding: 21px;
            }

            .welcome h2 {
                font-size: 21px;
            }

            .quick-actions {
                grid-template-columns: 1fr;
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

            .admin-profile {
                width: 100%;
            }
        }
		.brand-name {
    font-size: 15px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.academic-info {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    margin-top: 20px;
}

.academic-info div {
    padding: 12px 16px;
    background: rgba(255, 255, 255, 0.07);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 8px;
}

.academic-info span {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 6px;
}

.academic-info strong {
    color: var(--blue);
    font-size: 14px;
}
    </style>
</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <a href="admin_dashboard.php" class="brand">
            <span class="brand-icon">C</span>
            <span>Campus<span>Hub</span></span>
        </a>

        <div class="nav-title">MAIN MENU</div>

        <nav class="nav-menu">

            <a href="admin_dashboard.php" class="brand">
    <span class="brand-icon">C</span>
    <span class="brand-name">
        <?php echo e($institutionName); ?>
    </span>
</a>
            <a href="students.php">
                <span class="nav-icon">🎓</span>
                Students
            </a>
			<a href="set_student_password.php">
    <span class="nav-icon">🔐</span>
    Set Student Password
</a>

            <a href="staff.php">
                <span class="nav-icon">👨‍🏫</span>
                Staff
            </a>

            <a href="departments.php">
                <span class="nav-icon">🏢</span>
                Departments
            </a>

            <a href="courses.php">
                <span class="nav-icon">📚</span>
                Courses
            </a>
			<a href="assign_course.php">
    <span class="nav-icon">📚</span>
    Assign Courses
</a>
			
			<a href="enroll_student.php">
    <span class="nav-icon">📝</span>
    Enroll Student
</a>

<a href="enrollments.php">
    <span class="nav-icon">📋</span>
    Enrollment Records
</a>

            <a href="attendance.php">
                <span class="nav-icon">📅</span>
                Attendance
            </a>
			<a href="student_attendance_history.php">
    <span class="nav-icon">📊</span>
    Student Attendance History
</a>
		      <a href="reports.php">
                <span class="nav-icon">📈</span>
                Reports
            </a>
			<a href="attendance_reports.php">
    <span class="nav-icon">📊</span>
    Attendance Reports
</a>
             <a href="profile.php">
                <span class="nav-icon">📈</span>
                   profile
            </a>
			
			<a href="settings.php">
    <span class="nav-icon">⚙️</span>
    System Settings
</a>
		<a href="admin_notifications.php" class="nav-link">
    <span>🔔</span>
    <span>Notifications</span>
</a>	
			
        </nav>

        <div class="sidebar-bottom">
            <nav class="nav-menu">
                <a href="admin_logout.php">
                    <span class="nav-icon">🚪</span>
                    Logout
                </a>
            </nav>
        </div>

    </aside>


    <!-- MAIN DASHBOARD -->
    <main class="main">

        <!-- TOPBAR -->
        <header class="topbar">

            <div class="page-title">
                <h1>Dashboard</h1>

                <p>
                    Overview of your campus management system
                </p>
            </div>

            <div class="admin-profile">
                <div class="profile-icon">A</div>

                <div>
                    <div class="profile-name">
                        <?= e($adminName) ?>
                    </div>

                    <div class="profile-role">
                        Administrator
                    </div>
                </div>
            </div>

        </header>


        <!-- WELCOME -->
        <section class="welcome">

            <div class="welcome-label">
                
				ADMINISTRATION
            </div>

            <h2>
                Welcome back, <?= e($adminName) ?>! 👋
            </h2>

            <p>
				<div class="academic-info">

    <div>
        <span>Academic Year</span>
        <strong><?php echo e($academicYear); ?></strong>
    </div>

    <div>
        <span>Current Semester</span>
        <strong><?php echo e($currentSemester); ?></strong>
    </div>

</div>
                Manage your students, staff, academic departments,
                courses and attendance from one central dashboard.
            </p>

        </section>


        <!-- STATISTICS -->
        <h2 class="section-title">
            Campus Overview
        </h2>

        <section class="stats-grid">

           <!-- TOTAL REGISTERED STUDENTS -->
<div class="stat-card">

    <div class="stat-top">
        <div class="stat-icon icon-blue">🎓</div>
    </div>

    <div class="stat-number">
        <?= $totalStudents ?>
    </div>

    <div class="stat-label">
        Total Registered Students
    </div>

</div>


<!-- ACTIVE STUDENTS -->
<div class="stat-card">

    <div class="stat-top">
        <div class="stat-icon icon-blue">✅</div>
    </div>

    <div class="stat-number">
        <?= $activeStudents ?>
    </div>

    <div class="stat-label">
        Active Students
    </div>

</div>


<!-- INACTIVE STUDENTS -->
<div class="stat-card">

    <div class="stat-top">
        <div class="stat-icon icon-blue">⏸️</div>
    </div>

    <div class="stat-number">
        <?= $inactiveStudents ?>
    </div>

    <div class="stat-label">
        Inactive Students
    </div>

</div>
            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-purple">👨‍🏫</div>
                </div>

                <div class="stat-number">
                    <?= $totalStaff ?>
                </div>

                <div class="stat-label">
                    Total Staff
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-green">🏢</div>
                </div>

                <div class="stat-number">
                    <?= $totalDepartments ?>
                </div>

                <div class="stat-label">
                    Departments
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-orange">📚</div>
                </div>

                <div class="stat-number">
                    <?= $totalCourses ?>
                </div>

                <div class="stat-label">
                    Total Courses
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-purple">📝</div>
                </div>

                <div class="stat-number">
                    <?= $totalEnrollments ?>
                </div>

                <div class="stat-label">
                    Course Enrollments
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-green">✅</div>
                </div>

                <div class="stat-number">
                    <?= $todayAttendance ?>
                </div>

                <div class="stat-label">
                    Present Today
                </div>

            </div>
			            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-orange">📩</div>
                </div>

                <div class="stat-number">
                    <?= $totalUnreadNotifications ?>
                </div>

                <div class="stat-label">
                    Unread Notifications
                </div>

                <a href="admin_notifications.php">
                    View Notifications →
                </a>

            </div>

        </section>


        <!-- RECENT STUDENTS -->
        <h2 class="section-title">
            Recently Registered Students
        </h2>

        <section class="table-container">

            <?php if (empty($recentStudents)): ?>

                <div class="empty-message">
                    No students registered yet.
                    New student records will appear here.
                </div>

            <?php else: ?>

                <table>

                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Department</th>
                            <th>Year</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($recentStudents as $student): ?>

                            <tr>

                                <td>
                                    <?= e($student["student_no"]) ?>
                                </td>

                                <td>
                                    <?= e($student["full_name"]) ?>
                                </td>

                                <td>
                                    <?= e(
                                        $student["department_name"]
                                        ?? "Not assigned"
                                    ) ?>
                                </td>

                                <td>
                                    Year <?= (int)$student["year_of_study"] ?>
                                </td>

                                <td>
                                    <?php if ($student["status"] === "Active"): ?>

                                        <span class="status">
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span class="status status-inactive">
                                            <?= e($student["status"]) ?>
                                        </span>

                                    <?php endif; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php endif; ?>

        </section>


        <!-- QUICK ACTIONS -->
        <h2 class="section-title">
            Quick Access
        </h2>

        <section class="quick-actions">

            <a href="add_student.php" class="action-card">
                <span class="action-icon">➕</span>

                <span>
                    <strong>Add Student</strong>
                    <small>Register a new student</small>
                </span>
            </a>


            <a href="add_staff.php" class="action-card">
                <span class="action-icon">👤</span>

                <span>
                    <strong>Add Staff</strong>
                    <small>Register a staff member</small>
                </span>
            </a>


            <a href="add_course.php" class="action-card">
                <span class="action-icon">📖</span>

                <span>
                    <strong>Add Course</strong>
                    <small>Create a new course</small>
                </span>
            </a>
			


        </section>


        <footer class="footer">
            © <?= date("Y") ?> CampusHub.
            Smart Campus Management System.
        </footer>

    </main>

</div>

</body>
</html>
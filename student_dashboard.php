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

// Student information database irraa fiduu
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

// Student hin jirre ykn inactive yoo ta'e login irraa baasuu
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
// Count unread notifications for this student
$notificationStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM notifications n
    WHERE (
        n.target_student_id IS NULL
        OR n.target_student_id = ?
    )
    AND NOT EXISTS (
        SELECT 1
        FROM notification_reads nr
        WHERE nr.notification_id = n.id
          AND nr.student_id = ?
    )
");

$notificationStmt->execute([
    $studentId,
    $studentId
]);

$unreadNotifications = (int)$notificationStmt->fetchColumn();

// Academic settings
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

// Student courses
$courseStmt = $pdo->prepare("
    SELECT
        c.course_code,
        c.course_title,
        c.credit_hours,
        e.academic_year,
        e.semester,
        e.enrolled_at
    FROM enrollments e
    INNER JOIN courses c
        ON e.course_id = c.id
    WHERE e.student_id = ?
    ORDER BY e.enrolled_at DESC
");

$courseStmt->execute([$studentId]);
$courses = $courseStmt->fetchAll(PDO::FETCH_ASSOC);

// Attendance statistics
$attendanceStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(
            SUM(attendance_status = 'Present'), 0
        ) AS present,
        COALESCE(
            SUM(attendance_status = 'Absent'), 0
        ) AS absent,
        COALESCE(
            SUM(attendance_status = 'Late'), 0
        ) AS late
    FROM attendance
    WHERE student_id = ?
");

$attendanceStmt->execute([$studentId]);
$attendance = $attendanceStmt->fetch(PDO::FETCH_ASSOC);

$totalAttendance = (int)$attendance["total"];
$totalPresent = (int)$attendance["present"];
$totalAbsent = (int)$attendance["absent"];
$totalLate = (int)$attendance["late"];

$presentPercentage = $totalAttendance > 0
    ? round(($totalPresent / $totalAttendance) * 100, 1)
    : 0;

// Recent attendance records
$recentStmt = $pdo->prepare("
    SELECT
        a.attendance_date,
        a.attendance_status,
        c.course_code,
        c.course_title,
        st.full_name AS staff_name
    FROM attendance a
    INNER JOIN courses c
        ON a.course_id = c.id
    LEFT JOIN staff st
        ON a.staff_id = st.id
    WHERE a.student_id = ?
    ORDER BY a.attendance_date DESC, a.id DESC
    LIMIT 10
");

$recentStmt->execute([$studentId]);
$recentAttendance = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Student Dashboard | <?php echo e($institutionName); ?>
    </title>

    <style>

        :root {
            --background: #f3f6fb;
            --primary: #0284c7;
            --dark: #101d35;
            --text: #1e293b;
            --muted: #64748b;
            --border: #e2e8f0;
            --green: #15803d;
            --red: #dc2626;
            --orange: #d97706;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: var(--background);
            color: var(--text);
        }

        a {
            text-decoration: none;
        }

        /* HEADER */

        .topbar {
            background: var(--dark);
            color: white;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .brand {
            font-size: 21px;
            font-weight: bold;
            color: white;
        }

        .brand span {
            color: #38bdf8;
        }

        .navigation {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .navigation a {
            color: #e2e8f0;
            font-size: 13px;
        }

        .navigation a:hover {
            color: #38bdf8;
        }

        .logout-link {
            padding: 9px 14px;
            background: #dc2626;
            border-radius: 7px;
            color: white !important;
        }

        /* MAIN */

        .container {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .welcome {
            padding: 30px;
            border-radius: 14px;
            background: linear-gradient(
                120deg,
                #10243d,
                #075985
            );
            color: white;
            margin-bottom: 28px;
        }

        .welcome-label {
            color: #7dd3fc;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 1.5px;
            margin-bottom: 12px;
        }

        .welcome h1 {
            font-size: 27px;
            margin-bottom: 10px;
        }

        .welcome p {
            color: #dbeafe;
            font-size: 14px;
            line-height: 1.7;
        }

        /* ACADEMIC INFORMATION */

        .academic-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 23px;
        }

        .academic-item {
            padding: 14px;
            background: rgba(255,255,255,0.10);
            border: 1px solid rgba(255,255,255,0.15);
            border-radius: 8px;
        }

        .academic-item span {
            display: block;
            font-size: 11px;
            color: #bae6fd;
            margin-bottom: 7px;
        }

        .academic-item strong {
            font-size: 15px;
            color: white;
        }

        /* PROFILE */

        .profile-card {
            display: flex;
            align-items: center;
            gap: 18px;
            background: white;
            padding: 22px;
            margin-bottom: 25px;
            border-radius: 12px;
            border: 1px solid var(--border);
        }

        .avatar {
            width: 60px;
            height: 60px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0369a1;
            font-size: 24px;
            font-weight: bold;
        }

        .profile-info h2 {
            font-size: 19px;
            margin-bottom: 6px;
        }

        .profile-info p {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .section-title {
            font-size: 19px;
            margin: 28px 0 16px;
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
        }

        .stat-card {
            background: white;
            padding: 21px;
            border-radius: 11px;
            border: 1px solid var(--border);
        }

        .stat-card p {
            color: var(--muted);
            font-size: 13px;
        }

        .stat-card strong {
            display: block;
            font-size: 28px;
            margin-top: 10px;
        }

        .blue {
            color: var(--primary);
        }

        .green {
            color: var(--green);
        }

        .red {
            color: var(--red);
        }

        .orange {
            color: var(--orange);
        }

        /* TABLES */

        .table-card {
            background: white;
            border-radius: 12px;
            border: 1px solid var(--border);
            overflow: hidden;
            margin-bottom: 25px;
        }

        .table-heading {
            padding: 19px;
            font-size: 16px;
            font-weight: bold;
            border-bottom: 1px solid var(--border);
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 650px;
            border-collapse: collapse;
        }

        th {
            background: #f8fafc;
            color: #475569;
            padding: 14px;
            text-align: left;
            font-size: 12px;
        }

        td {
            padding: 14px;
            border-top: 1px solid var(--border);
            font-size: 13px;
        }

        tr:hover td {
            background: #f8fafc;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .present {
            background: #dcfce7;
            color: #166534;
        }

        .absent {
            background: #fee2e2;
            color: #991b1b;
        }

        .late {
            background: #fef3c7;
            color: #92400e;
        }

        .empty {
            padding: 30px;
            text-align: center;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        /* ATTENDANCE PERCENTAGE */

        .percentage-card {
            background: white;
            padding: 22px;
            margin-top: 22px;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        .percentage-heading {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 13px;
            font-size: 13px;
            font-weight: bold;
        }

        .progress {
            height: 13px;
            overflow: hidden;
            border-radius: 20px;
            background: #e2e8f0;
        }

        .progress-bar {
            height: 100%;
            border-radius: 20px;
            background: #16a34a;
        }

        /* FOOTER */

        .footer {
            padding: 25px 10px;
            margin-top: 35px;
            border-top: 1px solid var(--border);
            text-align: center;
            color: var(--muted);
            font-size: 12px;
        }

        /* RESPONSIVE */

        @media(max-width: 850px) {

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media(max-width: 600px) {

            .topbar {
                padding: 17px;
            }

            .navigation {
                gap: 13px;
            }

            .container {
                margin: 22px auto;
                padding: 0 14px;
            }

            .welcome {
                padding: 22px;
            }

            .welcome h1 {
                font-size: 22px;
            }

            .academic-grid {
                grid-template-columns: 1fr;
            }

            .profile-card {
                align-items: flex-start;
            }

        }

        @media(max-width: 400px) {

            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 9px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-card strong {
                font-size: 23px;
            }

        }
		/* Notification badge */

.notification-count {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    margin-left: 5px;
    background: #dc2626;
    color: white;
    border-radius: 50px;
    font-size: 11px;
    font-weight: bold;
}

    </style>

</head>

<body>

<!-- HEADER -->

<header class="topbar">

    <a href="student_dashboard.php" class="brand">
        Campus<span>Hub</span>
    </a>
<nav class="navigation">

    <a href="#overview">Overview</a>

    <a href="student_profile.php">My Profile</a>
	<a href="student_change_password.php">
    Change Password
</a>

   <a href="student_courses.php">My Courses</a>

   <a href="student_attendance.php">My Attendance</a>
	<a href="student_notifications.php">
    🔔 Notifications

    <?php if ($unreadNotifications > 0): ?>

        <span class="notification-count">
            <?php echo $unreadNotifications; ?>
        </span>

    <?php endif; ?>

</a>

    <a href="student_logout.php" class="logout-link">
        Logout
    </a>

</nav>

</header>


<main class="container">

    <!-- WELCOME -->

    <section class="welcome">

        <div class="welcome-label">
            STUDENT PORTAL
        </div>

        <h1>
            Welcome, <?php echo e($student["full_name"]); ?>!
        </h1>

        <p>
            Welcome to your personal student dashboard.
            You can view your academic information, enrolled courses
            and attendance records here.
        </p>

        <div class="academic-grid">

            <div class="academic-item">

                <span>Academic Year</span>

                <strong>
                    <?php echo e($academicYear); ?>
                </strong>

            </div>

            <div class="academic-item">

                <span>Current Semester</span>

                <strong>
                    <?php echo e($currentSemester); ?>
                </strong>

            </div>

        </div>

    </section>


    <!-- STUDENT PROFILE -->

    <section class="profile-card" id="overview">

        <div class="avatar">

            <?php
            echo strtoupper(
                substr($student["full_name"], 0, 1)
            );
            ?>

        </div>

        <div class="profile-info">

            <h2>
                <?php echo e($student["full_name"]); ?>
            </h2>

            <p>
                Student ID:
                <?php echo e($student["student_no"]); ?>
            </p>

            <p>
                Department:
                <?php echo e(
                    $student["department_name"] ?? "Not assigned"
                ); ?>
            </p>

            <p>
                Year of Study:
                <?php echo (int)$student["year_of_study"]; ?>
            </p>

        </div>

    </section>


    <!-- STATISTICS -->

    <h2 class="section-title">
        My Academic Overview
    </h2>

    <section class="stats-grid">

        <div class="stat-card">

            <p>My Courses</p>

            <strong class="blue">
                <?php echo count($courses); ?>
            </strong>

        </div>

        <div class="stat-card">

            <p>Present</p>

            <strong class="green">
                <?php echo $totalPresent; ?>
            </strong>

        </div>

        <div class="stat-card">

            <p>Absent</p>

            <strong class="red">
                <?php echo $totalAbsent; ?>
            </strong>

        </div>

        <div class="stat-card">

            <p>Late</p>

            <strong class="orange">
                <?php echo $totalLate; ?>
            </strong>

        </div>

    </section>


    <!-- ATTENDANCE PERCENTAGE -->

    <section class="percentage-card">

        <div class="percentage-heading">

            <span>My Attendance Percentage</span>

            <span>
                <?php echo $presentPercentage; ?>%
            </span>

        </div>

        <div class="progress">

            <div
                class="progress-bar"
                style="width: <?php echo $presentPercentage; ?>%;"
            ></div>

        </div>

    </section>


    <!-- MY COURSES -->

    <h2 class="section-title" id="courses">
        My Enrolled Courses
    </h2>

    <section class="table-card">

        <div class="table-heading">
            My Courses List
        </div>

        <div class="table-wrapper">

            <?php if (count($courses) > 0): ?>

                <table>

                    <thead>

                        <tr>
                            <th>No.</th>
                            <th>Course Code</th>
                            <th>Course Title</th>
                            <th>Credit Hours</th>
                            <th>Academic Year</th>
                            <th>Semester</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php $number = 1; ?>

                        <?php foreach ($courses as $course): ?>

                            <tr>

                                <td>
                                    <?php echo $number++; ?>
                                </td>

                                <td>
                                    <?php echo e($course["course_code"]); ?>
                                </td>

                                <td>
                                    <?php echo e($course["course_title"]); ?>
                                </td>

                                <td>
                                    <?php echo (int)$course["credit_hours"]; ?>
                                </td>

                                <td>
                                    <?php echo e($course["academic_year"]); ?>
                                </td>

                                <td>
                                    <?php echo e($course["semester"]); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    You have not enrolled in any courses yet.
                    Please contact your department administrator.
                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- MY ATTENDANCE -->

    <h2 class="section-title" id="attendance">
        My Attendance History
    </h2>

    <section class="table-card">

        <div class="table-heading">
            My Recent Attendance Records
        </div>

        <div class="table-wrapper">

            <?php if (count($recentAttendance) > 0): ?>

                <table>

                    <thead>

                        <tr>
                            <th>No.</th>
                            <th>Course Code</th>
                            <th>Course Title</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Recorded By</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php $number = 1; ?>

                        <?php foreach ($recentAttendance as $record): ?>

                            <tr>

                                <td>
                                    <?php echo $number++; ?>
                                </td>

                                <td>
                                    <?php echo e($record["course_code"]); ?>
                                </td>

                                <td>
                                    <?php echo e($record["course_title"]); ?>
                                </td>

                                <td>
                                    <?php echo e($record["attendance_date"]); ?>
                                </td>

                                <td>

                                    <?php
                                    $statusClass = "";

                                    if ($record["attendance_status"] === "Present") {
                                        $statusClass = "present";
                                    } elseif ($record["attendance_status"] === "Absent") {
                                        $statusClass = "absent";
                                    } else {
                                        $statusClass = "late";
                                    }
                                    ?>

                                    <span class="status <?php echo $statusClass; ?>">

                                        <?php
                                        echo e($record["attendance_status"]);
                                        ?>

                                    </span>

                                </td>

                                <td>
                                    <?php
                                    echo e(
                                        $record["staff_name"] ??
                                        "Administrator"
                                    );
                                    ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    No attendance records are available yet.
                </div>

            <?php endif; ?>

        </div>

    </section>


    <!-- FOOTER -->

    <footer class="footer">

        © <?php echo date("Y"); ?>

        <?php echo e($institutionName); ?>.

        Student Portal.

        All Rights Reserved.

    </footer>

</main>

</body>
</html>
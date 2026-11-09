<?php
require_once "config.php";
require_admin();

$message = "";

// Default report period: first day of this month through today.
$today = date("Y-m-d");
$defaultStart = date("Y-m-01");

$startDate = $_GET["start_date"] ?? $defaultStart;
$endDate = $_GET["end_date"] ?? $today;

// Validate dates.
function valid_report_date($date): bool
{
    if (!is_string($date)) {
        return false;
    }

    $parsed = DateTimeImmutable::createFromFormat("!Y-m-d", $date);

    return $parsed !== false
        && $parsed->format("Y-m-d") === $date;
}

if (
    !valid_report_date($startDate) ||
    !valid_report_date($endDate)
) {
    $startDate = $defaultStart;
    $endDate = $today;
    $message = "Invalid date range. The current month has been selected.";

} elseif ($startDate > $endDate) {

    $startDate = $defaultStart;
    $endDate = $today;
    $message = "Start date cannot be later than end date. Default dates have been selected.";

}

try {

    // Overall system statistics.
    $studentStats = $pdo->query(
        "SELECT
            COUNT(*) AS total_students,
            SUM(status = 'Active') AS active_students,
            SUM(status = 'Inactive') AS inactive_students
         FROM students"
    )->fetch();

    $staffStats = $pdo->query(
        "SELECT
            COUNT(*) AS total_staff,
            SUM(status = 'Active') AS active_staff,
            SUM(status = 'Inactive') AS inactive_staff
         FROM staff"
    )->fetch();

    $totalDepartments = (int)$pdo->query(
        "SELECT COUNT(*) FROM departments"
    )->fetchColumn();

    $totalCourses = (int)$pdo->query(
        "SELECT COUNT(*) FROM courses"
    )->fetchColumn();

    $totalEnrollments = (int)$pdo->query(
        "SELECT COUNT(*) FROM enrollments"
    )->fetchColumn();

    // Attendance statistics for selected date range.
    $attendanceStmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_records,
            SUM(attendance_status = 'Present') AS present_count,
            SUM(attendance_status = 'Absent') AS absent_count,
            SUM(attendance_status = 'Late') AS late_count
         FROM attendance
         WHERE attendance_date BETWEEN ? AND ?"
    );

    $attendanceStmt->execute([$startDate, $endDate]);
    $attendanceStats = $attendanceStmt->fetch();

    $totalAttendance = (int)($attendanceStats["total_records"] ?? 0);
    $presentCount = (int)($attendanceStats["present_count"] ?? 0);
    $absentCount = (int)($attendanceStats["absent_count"] ?? 0);
    $lateCount = (int)($attendanceStats["late_count"] ?? 0);

    // Calculate percentages safely.
    $presentPercentage = $totalAttendance > 0
        ? round(($presentCount / $totalAttendance) * 100, 1)
        : 0;

    $absentPercentage = $totalAttendance > 0
        ? round(($absentCount / $totalAttendance) * 100, 1)
        : 0;

    $latePercentage = $totalAttendance > 0
        ? round(($lateCount / $totalAttendance) * 100, 1)
        : 0;

    // Daily attendance summary.
    $dailyStmt = $pdo->prepare(
        "SELECT
            attendance_date,
            COUNT(*) AS total_records,
            SUM(attendance_status = 'Present') AS present_count,
            SUM(attendance_status = 'Absent') AS absent_count,
            SUM(attendance_status = 'Late') AS late_count
         FROM attendance
         WHERE attendance_date BETWEEN ? AND ?
         GROUP BY attendance_date
         ORDER BY attendance_date DESC"
    );

    $dailyStmt->execute([$startDate, $endDate]);
    $dailyReports = $dailyStmt->fetchAll();

    // Student count by department.
    $departmentStmt = $pdo->query(
        "SELECT
            d.department_code,
            d.department_name,
            COUNT(s.id) AS student_count
         FROM departments AS d
         LEFT JOIN students AS s
            ON d.id = s.department_id
         GROUP BY
            d.id,
            d.department_code,
            d.department_name
         ORDER BY student_count DESC, d.department_name ASC"
    );

    $departmentReports = $departmentStmt->fetchAll();

    // Course enrollment summary.
    $courseStmt = $pdo->query(
        "SELECT
            c.course_code,
            c.course_title,
            c.credit_hours,
            d.department_name,
            COUNT(e.id) AS enrollment_count
         FROM courses AS c
         LEFT JOIN departments AS d
            ON c.department_id = d.id
         LEFT JOIN enrollments AS e
            ON c.id = e.course_id
         GROUP BY
            c.id,
            c.course_code,
            c.course_title,
            c.credit_hours,
            d.department_name
         ORDER BY enrollment_count DESC, c.course_code ASC
         LIMIT 10"
    );

    $courseReports = $courseStmt->fetchAll();

    // Find recent attendance records within the selected date range.
    $recentStmt = $pdo->prepare(
        "SELECT
            a.attendance_date,
            a.attendance_status,
            s.student_no,
            s.full_name AS student_name,
            c.course_code,
            c.course_title,
            COALESCE(st.full_name, 'Administrator') AS recorded_by
         FROM attendance AS a
         INNER JOIN students AS s
            ON a.student_id = s.id
         INNER JOIN courses AS c
            ON a.course_id = c.id
         LEFT JOIN staff AS st
            ON a.staff_id = st.id
         WHERE a.attendance_date BETWEEN ? AND ?
         ORDER BY a.attendance_date DESC, a.id DESC
         LIMIT 10"
    );

    $recentStmt->execute([$startDate, $endDate]);
    $recentAttendance = $recentStmt->fetchAll();

    // Highest department count is used for the visual bars.
    $maxDepartmentStudents = 0;

    foreach ($departmentReports as $department) {
        $maxDepartmentStudents = max(
            $maxDepartmentStudents,
            (int)$department["student_count"]
        );
    }

    // Highest course enrollment count.
    $maxCourseEnrollments = 0;

    foreach ($courseReports as $course) {
        $maxCourseEnrollments = max(
            $maxCourseEnrollments,
            (int)$course["enrollment_count"]
        );
    }

} catch (PDOException $exception) {

    error_log(
        "CampusHub reports error: " . $exception->getMessage()
    );

    http_response_code(500);

    exit(
        "Unable to generate reports. Please check the database tables."
    );
}

$totalStudents = (int)($studentStats["total_students"] ?? 0);
$activeStudents = (int)($studentStats["active_students"] ?? 0);
$inactiveStudents = (int)($studentStats["inactive_students"] ?? 0);

$totalStaff = (int)($staffStats["total_staff"] ?? 0);
$activeStaff = (int)($staffStats["active_staff"] ?? 0);
$inactiveStaff = (int)($staffStats["inactive_staff"] ?? 0);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Reports & Analytics | CampusHub</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 30px 15px;
            font-family: Arial, Helvetica, sans-serif;
            background: #081225;
            color: #f8fafc;
        }

        .container {
            width: 100%;
            max-width: 1250px;
            margin: auto;
        }

        /* HEADER */

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 18px;
            margin-bottom: 25px;
        }

        .brand {
            margin-bottom: 8px;
            color: #38bdf8;
            font-size: 20px;
            font-weight: bold;
        }

        .brand span {
            color: #f8fafc;
        }

        h1 {
            font-size: 28px;
        }

        .subtitle {
            margin-top: 7px;
            color: #9aabc0;
            font-size: 13px;
            line-height: 1.7;
        }

        .back-button {
            min-height: 43px;
            padding: 11px 17px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #263c58;
            color: #f8fafc;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }

        .back-button:hover {
            background: #354f70;
        }

        /* DATE FILTER */

        .filter-card {
            margin-bottom: 23px;
            padding: 23px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        .filter-card h2 {
            margin-bottom: 17px;
            font-size: 16px;
        }

        .filter-form {
            display: grid;
            grid-template-columns: 1fr 1fr auto;
            align-items: end;
            gap: 14px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #cbd5e1;
            font-size: 12px;
            font-weight: bold;
        }

        input {
            width: 100%;
            min-height: 44px;
            padding: 10px 12px;
            background: #081225;
            color: #f8fafc;
            border: 1px solid #354b68;
            border-radius: 7px;
            outline: none;
            font-size: 13px;
        }

        input:focus {
            border-color: #38bdf8;
        }

        .filter-button {
            min-height: 44px;
            padding: 10px 17px;
            background: #38bdf8;
            color: #061321;
            border: none;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }

        .filter-button:hover {
            background: #7dd3fc;
        }

        .date-note {
            margin-top: 13px;
            color: #8295ad;
            font-size: 11px;
            line-height: 1.6;
        }

        .message {
            margin-bottom: 20px;
            padding: 13px;
            background: #451a1a;
            color: #fecaca;
            border: 1px solid #7f1d1d;
            border-radius: 8px;
            font-size: 13px;
        }

        /* GENERAL STATISTICS */

        .section-title {
            margin: 30px 0 16px;
            font-size: 18px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
        }

        .stat-card {
            min-width: 0;
            padding: 21px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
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

        .blue {
            background: rgba(56, 189, 248, 0.12);
        }

        .purple {
            background: rgba(167, 139, 250, 0.12);
        }

        .green {
            background: rgba(52, 211, 153, 0.12);
        }

        .orange {
            background: rgba(251, 146, 60, 0.12);
        }

        .stat-number {
            font-size: 27px;
            font-weight: 800;
        }

        .stat-label {
            margin-top: 5px;
            color: #9aabc0;
            font-size: 11px;
        }

        .stat-detail {
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px solid #263c58;
            color: #9aabc0;
            font-size: 10px;
            line-height: 1.8;
        }

        /* ATTENDANCE SUMMARY */

        .attendance-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
        }

        .attendance-card {
            padding: 20px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        .attendance-card small {
            display: block;
            margin-bottom: 9px;
            color: #9aabc0;
            font-size: 11px;
        }

        .attendance-card strong {
            display: block;
            font-size: 25px;
        }

        .attendance-card .percentage {
            margin-top: 6px;
            color: #9aabc0;
            font-size: 11px;
        }

        /* REPORT PANELS */

        .reports-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
        }

        .report-card {
            min-width: 0;
            padding: 23px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        .report-card h3 {
            margin-bottom: 20px;
            font-size: 15px;
        }

        .bar-item {
            margin-bottom: 19px;
        }

        .bar-heading {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 8px;
            color: #d8e2ef;
            font-size: 11px;
        }

        .bar-heading span:first-child {
            overflow-wrap: anywhere;
        }

        .bar-heading strong {
            color: #7dd3fc;
        }

        .bar-track {
            width: 100%;
            height: 9px;
            overflow: hidden;
            background: #263c58;
            border-radius: 20px;
        }

        .bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #0284c7, #818cf8);
            border-radius: 20px;
        }

        .empty-message {
            padding: 18px;
            color: #9aabc0;
            background: #081225;
            border-radius: 8px;
            font-size: 12px;
            text-align: center;
        }

        /* TABLES */

        .table-card {
            margin-top: 17px;
            overflow-x: auto;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        table {
            width: 100%;
            min-width: 750px;
            border-collapse: collapse;
            text-align: left;
        }

        th {
            padding: 14px;
            background: #172943;
            color: #9aabc0;
            font-size: 11px;
            white-space: nowrap;
        }

        td {
            padding: 14px;
            border-top: 1px solid #263c58;
            color: #d8e2ef;
            font-size: 12px;
        }

        tr:hover td {
            background: rgba(56, 189, 248, 0.04);
        }

        .status {
            display: inline-block;
            padding: 5px 8px;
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

        .empty-table {
            padding: 30px;
            color: #9aabc0;
            text-align: center;
            font-size: 12px;
        }

        .report-footer {
            margin-top: 28px;
            padding-top: 17px;
            border-top: 1px solid #263c58;
            color: #8295ad;
            font-size: 11px;
            line-height: 1.7;
        }

        /* RESPONSIVE */

        @media (max-width: 950px) {
            .stats-grid,
            .attendance-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            body {
                padding: 20px 12px;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }

            .reports-grid {
                grid-template-columns: 1fr;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .filter-button {
                width: 100%;
            }
        }

        @media (max-width: 420px) {
            .stats-grid,
            .attendance-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card,
            .attendance-card {
                padding: 15px;
            }

            .stat-number {
                font-size: 23px;
            }
        }

    </style>

</head>

<body>

<main class="container">

    <!-- HEADER -->

    <header class="topbar">

        <div>

            <div class="brand">
                🎓 Campus<span>Hub</span>
            </div>

            <h1>Reports & Analytics</h1>

            <p class="subtitle">
                View campus statistics and academic performance records.
            </p>

        </div>

        <a href="admin_dashboard.php" class="back-button">
            ← Back to Dashboard
        </a>

    </header>


    <?php if ($message !== ""): ?>

        <div class="message" role="alert">
            <?= e($message) ?>
        </div>

    <?php endif; ?>


    <!-- DATE FILTER -->

    <section class="filter-card">

        <h2>📅 Select Report Period</h2>

        <form method="GET" action="reports.php">

            <div class="filter-form">

                <div>
                    <label for="start_date">
                        Start Date
                    </label>

                    <input
                        type="date"
                        id="start_date"
                        name="start_date"
                        value="<?= e($startDate) ?>"
                        required
                    >
                </div>

                <div>
                    <label for="end_date">
                        End Date
                    </label>

                    <input
                        type="date"
                        id="end_date"
                        name="end_date"
                        value="<?= e($endDate) ?>"
                        required
                    >
                </div>

                <button type="submit" class="filter-button">
                    Generate Report
                </button>

            </div>

        </form>

        <p class="date-note">
            Attendance statistics use the selected date range.
            Student, staff, department and course totals show current records.
        </p>

    </section>


    <!-- GENERAL STATISTICS -->

    <h2 class="section-title">
        Campus Overview
    </h2>

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon blue">🎓</div>

            <div class="stat-number">
                <?= $totalStudents ?>
            </div>

            <div class="stat-label">
                Total Students
            </div>

            <div class="stat-detail">
                Active: <?= $activeStudents ?><br>
                Inactive: <?= $inactiveStudents ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon purple">👨‍🏫</div>

            <div class="stat-number">
                <?= $totalStaff ?>
            </div>

            <div class="stat-label">
                Total Staff
            </div>

            <div class="stat-detail">
                Active: <?= $activeStaff ?><br>
                Inactive: <?= $inactiveStaff ?>
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon green">🏢</div>

            <div class="stat-number">
                <?= $totalDepartments ?>
            </div>

            <div class="stat-label">
                Departments
            </div>

            <div class="stat-detail">
                Registered academic departments
            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon orange">📚</div>

            <div class="stat-number">
                <?= $totalCourses ?>
            </div>

            <div class="stat-label">
                Total Courses
            </div>

            <div class="stat-detail">
                Total enrollments: <?= $totalEnrollments ?>
            </div>

        </div>

    </section>


    <!-- ATTENDANCE SUMMARY -->

    <h2 class="section-title">
        Attendance Summary
    </h2>

    <section class="attendance-grid">

        <div class="attendance-card">

            <small>Total Records</small>

            <strong>
                <?= $totalAttendance ?>
            </strong>

            <div class="percentage">
                Selected date range
            </div>

        </div>


        <div class="attendance-card">

            <small>Present</small>

            <strong style="color:#6ee7b7;">
                <?= $presentCount ?>
            </strong>

            <div class="percentage">
                <?= $presentPercentage ?>% of recorded attendance
            </div>

        </div>


        <div class="attendance-card">

            <small>Absent</small>

            <strong style="color:#fca5a5;">
                <?= $absentCount ?>
            </strong>

            <div class="percentage">
                <?= $absentPercentage ?>% of recorded attendance
            </div>

        </div>


        <div class="attendance-card">

            <small>Late</small>

            <strong style="color:#fdba74;">
                <?= $lateCount ?>
            </strong>

            <div class="percentage">
                <?= $latePercentage ?>% of recorded attendance
            </div>

        </div>

    </section>


    <!-- DEPARTMENT AND COURSE REPORTS -->

    <h2 class="section-title">
        Academic Reports
    </h2>

    <section class="reports-grid">


        <!-- STUDENTS BY DEPARTMENT -->

        <div class="report-card">

            <h3>🎓 Students by Department</h3>

            <?php if (empty($departmentReports)): ?>

                <div class="empty-message">
                    No departments have been registered.
                </div>

            <?php else: ?>

                <?php foreach ($departmentReports as $department): ?>

                    <?php
                    $studentCount = (int)$department["student_count"];

                    $departmentPercentage =
                        $maxDepartmentStudents > 0
                        ? ($studentCount / $maxDepartmentStudents) * 100
                        : 0;
                    ?>

                    <div class="bar-item">

                        <div class="bar-heading">

                            <span>
                                <?= e($department["department_code"]) ?>
                                -
                                <?= e($department["department_name"]) ?>
                            </span>

                            <strong>
                                <?= $studentCount ?>
                            </strong>

                        </div>

                        <div class="bar-track">

                            <div
                                class="bar-fill"
                                style="width: <?= e(number_format($departmentPercentage, 2, '.', '')) ?>%;"
                            ></div>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>


        <!-- COURSE ENROLLMENT REPORT -->

        <div class="report-card">

            <h3>📚 Course Enrollments</h3>

            <?php if (empty($courseReports)): ?>

                <div class="empty-message">
                    No courses have been registered.
                </div>

            <?php else: ?>

                <?php foreach ($courseReports as $course): ?>

                    <?php
                    $enrollmentCount =
                        (int)$course["enrollment_count"];

                    $coursePercentage =
                        $maxCourseEnrollments > 0
                        ? ($enrollmentCount / $maxCourseEnrollments) * 100
                        : 0;
                    ?>

                    <div class="bar-item">

                        <div class="bar-heading">

                            <span>
                                <?= e($course["course_code"]) ?>
                                -
                                <?= e($course["course_title"]) ?>
                            </span>

                            <strong>
                                <?= $enrollmentCount ?>
                            </strong>

                        </div>

                        <div class="bar-track">

                            <div
                                class="bar-fill"
                                style="width: <?= e(number_format($coursePercentage, 2, '.', '')) ?>%;"
                            ></div>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </section>


    <!-- DAILY ATTENDANCE TABLE -->

    <h2 class="section-title">
        Daily Attendance Report
    </h2>

    <section class="table-card">

        <?php if (empty($dailyReports)): ?>

            <div class="empty-table">
                No attendance records were found for
                <?= e($startDate) ?> to <?= e($endDate) ?>.
            </div>

        <?php else: ?>

            <table>

                <thead>

                    <tr>
                        <th>Attendance Date</th>
                        <th>Total Records</th>
                        <th>Present</th>
                        <th>Absent</th>
                        <th>Late</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($dailyReports as $day): ?>

                        <tr>

                            <td>
                                <?= e($day["attendance_date"]) ?>
                            </td>

                            <td>
                                <?= (int)$day["total_records"] ?>
                            </td>

                            <td>
                                <span class="status present">
                                    <?= (int)$day["present_count"] ?>
                                </span>
                            </td>

                            <td>
                                <span class="status absent">
                                    <?= (int)$day["absent_count"] ?>
                                </span>
                            </td>

                            <td>
                                <span class="status late">
                                    <?= (int)$day["late_count"] ?>
                                </span>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </section>


    <!-- RECENT ATTENDANCE -->

    <h2 class="section-title">
        Recent Attendance Records
    </h2>

    <section class="table-card">

        <?php if (empty($recentAttendance)): ?>

            <div class="empty-table">
                No attendance records found for the selected period.
            </div>

        <?php else: ?>

            <table>

                <thead>

                    <tr>
                        <th>Date</th>
                        <th>Student ID</th>
                        <th>Student Name</th>
                        <th>Course</th>
                        <th>Status</th>
                        <th>Recorded By</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($recentAttendance as $record): ?>

                        <?php
                        $statusClass = strtolower(
                            $record["attendance_status"]
                        );
                        ?>

                        <tr>

                            <td>
                                <?= e($record["attendance_date"]) ?>
                            </td>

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
                                <span class="status <?= e($statusClass) ?>">
                                    <?= e($record["attendance_status"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($record["recorded_by"]) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </section>


    <footer class="report-footer">

        CampusHub Reports & Analytics.<br>

        Report period:
        <?= e($startDate) ?> to <?= e($endDate) ?>.<br>

        Attendance reports include records that have actually been entered
        into the system. Students with no attendance record are not
        automatically counted as absent.

    </footer>


    <div style="margin-top:22px;">

        <a href="admin_dashboard.php" class="back-button">
            ← Back to Dashboard
        </a>

    </div>

</main>

</body>
</html>
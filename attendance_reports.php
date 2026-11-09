<?php
require_once "config.php";

require_admin_or_staff();

$isAdmin = is_admin_logged_in();
$isStaff = !$isAdmin && is_staff_logged_in();

$staffId = null;
$departmentId = null;
$staff = null;

$error = "";

// Staff account mirkaneessuu
if ($isStaff) {
    $staffId = (int) $_SESSION["staff_id"];

    $staffStmt = $pdo->prepare("
        SELECT id, full_name, department_id, status
        FROM staff
        WHERE id = ?
    ");
    $staffStmt->execute([$staffId]);

    $staff = $staffStmt->fetch(PDO::FETCH_ASSOC);

    if (!$staff || $staff["status"] !== "Active") {
        die("Your staff account is not active.");
    }

    $departmentId = (int) $staff["department_id"];
}

// Date validation
function report_valid_date($date) {
    if ($date === "") {
        return true;
    }

    $dateObject = DateTime::createFromFormat("!Y-m-d", $date);

    return $dateObject &&
        $dateObject->format("Y-m-d") === $date;
}

// Filters
$dateFrom = trim($_GET["date_from"] ?? "");
$dateTo = trim($_GET["date_to"] ?? "");

$academicYear = trim($_GET["academic_year"] ?? "");
$semester = trim($_GET["semester"] ?? "");

if (
    !report_valid_date($dateFrom) ||
    !report_valid_date($dateTo)
) {
    $error = "Please enter valid dates.";
    $dateFrom = "";
    $dateTo = "";
}

if (
    $error === "" &&
    $dateFrom !== "" &&
    $dateTo !== "" &&
    $dateFrom > $dateTo
) {
    $error = "Start date cannot be later than end date.";
}

if (strlen($academicYear) > 30) {
    $error = "Academic year is too long.";
    $academicYear = "";
}

if (strlen($semester) > 30) {
    $error = "Semester value is too long.";
    $semester = "";
}

// Query conditions
$where = [];
$params = [];

// Staff can see only records for courses assigned to them
if ($isStaff) {
    $where[] = "
        s.department_id = ?
        AND EXISTS (
            SELECT 1
            FROM course_staff cs
            WHERE cs.course_id = a.course_id
              AND cs.staff_id = ?
        )
    ";

    $params[] = $departmentId;
    $params[] = $staffId;
}

// Date filters
if ($dateFrom !== "") {
    $where[] = "a.attendance_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== "") {
    $where[] = "a.attendance_date <= ?";
    $params[] = $dateTo;
}

// Academic year and semester filters
if ($academicYear !== "" || $semester !== "") {

    $enrollmentCondition = "
        EXISTS (
            SELECT 1
            FROM enrollments e
            WHERE e.student_id = a.student_id
              AND e.course_id = a.course_id
    ";

    if ($academicYear !== "") {
        $enrollmentCondition .= " AND e.academic_year = ?";
        $params[] = $academicYear;
    }

    if ($semester !== "") {
        $enrollmentCondition .= " AND e.semester = ?";
        $params[] = $semester;
    }

    $enrollmentCondition .= ")";

    $where[] = $enrollmentCondition;
}

$whereSql = count($where) > 0
    ? implode(" AND ", $where)
    : "1 = 1";

// Base tables
$baseSql = "
    FROM attendance a

    INNER JOIN students s
        ON a.student_id = s.id

    INNER JOIN courses c
        ON a.course_id = c.id

    LEFT JOIN staff st
        ON a.staff_id = st.id

    WHERE $whereSql
";

$reportData = [
    "total" => 0,
    "present" => 0,
    "absent" => 0,
    "late" => 0
];

$monthlyRecords = [];
$dailyRecords = [];
$courseRecords = [];
$recentRecords = [];

if ($error === "") {

    // Overall statistics
    $statsSql = "
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(a.attendance_status = 'Present'), 0) AS present,
            COALESCE(SUM(a.attendance_status = 'Absent'), 0) AS absent,
            COALESCE(SUM(a.attendance_status = 'Late'), 0) AS late
        $baseSql
    ";

    $statsStmt = $pdo->prepare($statsSql);
    $statsStmt->execute($params);

    $reportData = $statsStmt->fetch(PDO::FETCH_ASSOC);

    // Monthly report
    $monthlySql = "
        SELECT
            DATE_FORMAT(a.attendance_date, '%Y-%m') AS month_name,
            COUNT(*) AS total,
            SUM(a.attendance_status = 'Present') AS present,
            SUM(a.attendance_status = 'Absent') AS absent,
            SUM(a.attendance_status = 'Late') AS late
        $baseSql
        GROUP BY DATE_FORMAT(a.attendance_date, '%Y-%m')
        ORDER BY month_name DESC
        LIMIT 12
    ";

    $monthlyStmt = $pdo->prepare($monthlySql);
    $monthlyStmt->execute($params);

    $monthlyRecords = $monthlyStmt->fetchAll(PDO::FETCH_ASSOC);

    // Daily report
    $dailySql = "
        SELECT
            a.attendance_date,
            COUNT(*) AS total,
            SUM(a.attendance_status = 'Present') AS present,
            SUM(a.attendance_status = 'Absent') AS absent,
            SUM(a.attendance_status = 'Late') AS late
        $baseSql
        GROUP BY a.attendance_date
        ORDER BY a.attendance_date DESC
        LIMIT 31
    ";

    $dailyStmt = $pdo->prepare($dailySql);
    $dailyStmt->execute($params);

    $dailyRecords = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);

    // Course report
    $courseSql = "
        SELECT
            c.course_code,
            c.course_title,
            COUNT(*) AS total,
            SUM(a.attendance_status = 'Present') AS present,
            SUM(a.attendance_status = 'Absent') AS absent,
            SUM(a.attendance_status = 'Late') AS late
        $baseSql
        GROUP BY
            c.id,
            c.course_code,
            c.course_title
        ORDER BY c.course_code ASC
    ";

    $courseStmt = $pdo->prepare($courseSql);
    $courseStmt->execute($params);

    $courseRecords = $courseStmt->fetchAll(PDO::FETCH_ASSOC);

   // Recent attendance
$recentSql = "
    SELECT
        a.id,
        a.attendance_date,
            a.attendance_status,
            s.student_no,
            s.full_name AS student_name,
            c.course_code,
            c.course_title,
            st.full_name AS staff_name
        $baseSql
        ORDER BY a.attendance_date DESC, a.id DESC
        LIMIT 100
    ";

    $recentStmt = $pdo->prepare($recentSql);
    $recentStmt->execute($params);

    $recentRecords = $recentStmt->fetchAll(PDO::FETCH_ASSOC);
}

// Attendance percentage
$total = (int)$reportData["total"];
$present = (int)$reportData["present"];
$absent = (int)$reportData["absent"];
$late = (int)$reportData["late"];

$presentPercentage = $total > 0
    ? round(($present / $total) * 100, 1)
    : 0;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Attendance Reports | CampusHub</title>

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
            max-width: 1250px;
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

        .card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 24px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
        }

        .card h2 {
            font-size: 19px;
            margin-bottom: 20px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 14px;
        }

        .form-group input:focus {
            outline: none;
            border-color: #0284c7;
        }

        .btn {
            display: inline-block;
            background: #0284c7;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            text-decoration: none;
            font-size: 14px;
        }

        .btn:hover {
            background: #0369a1;
        }

        .reset-link {
            margin-left: 14px;
            color: #0284c7;
            text-decoration: none;
            font-size: 14px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
        }

        .stat-card p {
            color: #64748b;
            font-size: 13px;
        }

        .stat-card strong {
            display: block;
            font-size: 27px;
            margin-top: 8px;
        }

        .blue {
            color: #0284c7;
        }

        .green {
            color: #15803d;
        }

        .red {
            color: #dc2626;
        }

        .orange {
            color: #d97706;
        }

        .percentage {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
        }

        .percentage-title {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 13px;
            font-size: 14px;
            font-weight: bold;
        }

        .progress {
            height: 13px;
            background: #e2e8f0;
            border-radius: 20px;
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            background: #16a34a;
            border-radius: 20px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 13px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            font-size: 13px;
        }

        th {
            background: #f8fafc;
            color: #475569;
        }

        tr:hover td {
            background: #f8fafc;
        }

        .status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .present-status {
            background: #dcfce7;
            color: #166534;
        }

        .absent-status {
            background: #fee2e2;
            color: #991b1b;
        }

        .late-status {
            background: #fef3c7;
            color: #92400e;
        }

        .empty {
            padding: 30px;
            text-align: center;
            color: #64748b;
        }

        .message {
            padding: 14px;
            background: #fee2e2;
            color: #991b1b;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .note {
            margin-top: 12px;
            color: #64748b;
            font-size: 12px;
            line-height: 1.6;
        }

        @media (max-width: 850px) {

            .filter-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media (max-width: 550px) {

            .filter-grid,
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .topbar {
                padding: 17px;
            }

            .container {
                margin: 22px auto;
            }

            .card {
                padding: 18px;
            }

            .heading h1 {
                font-size: 23px;
            }

        }

        @media print {

            .topbar,
            .filter-card,
            .no-print {
                display: none !important;
            }

            body {
                background: white;
            }

            .container {
                max-width: 100%;
                margin: 0;
            }

            .card,
            .stat-card,
            .percentage {
                box-shadow: none;
                border: 1px solid #ddd;
                break-inside: avoid;
            }

        }

    </style>

</head>

<body>

<header class="topbar">

    <h2>CampusHub</h2>

    <nav>

        <?php if ($isAdmin): ?>

            <a href="admin_dashboard.php">Dashboard</a>
            <a href="students.php">Students</a>
            <a href="attendance.php">Attendance</a>
            <a href="assign_course.php">Assign Courses</a>
            <a href="admin_logout.php">Logout</a>

        <?php else: ?>

            <a href="staff_dashboard.php">Dashboard</a>
            <a href="staff_students.php">Students</a>
            <a href="staff_courses.php">My Courses</a>
            <a href="attendance.php">Attendance</a>
            <a href="staff_logout.php">Logout</a>

        <?php endif; ?>

    </nav>

</header>

<main class="container">

    <section class="heading">

        <h1>Attendance Reports</h1>

        <p>
            View daily, monthly, course and academic semester attendance reports.
        </p>

    </section>

    <?php if ($error !== ""): ?>

        <div class="message">
            <?php echo e($error); ?>
        </div>

    <?php endif; ?>

    <section class="card filter-card">

        <h2>Filter Attendance Reports</h2>

        <form method="GET" action="">

            <div class="filter-grid">

                <div class="form-group">

                    <label>Start Date</label>

                    <input
                        type="date"
                        name="date_from"
                        value="<?php echo e($dateFrom); ?>"
                    >

                </div>

                <div class="form-group">

                    <label>End Date</label>

                    <input
                        type="date"
                        name="date_to"
                        value="<?php echo e($dateTo); ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Academic Year</label>

                    <input
                        type="text"
                        name="academic_year"
                        placeholder="Example: 2025/2026"
                        value="<?php echo e($academicYear); ?>"
                    >

                </div>

                <div class="form-group">

                    <label>Semester</label>

                    <input
                        type="text"
                        name="semester"
                        placeholder="Example: Semester 1"
                        value="<?php echo e($semester); ?>"
                    >

                </div>

            </div>

            <button type="submit" class="btn">
                Generate Report
            </button>

            <a
                href="attendance_reports.php"
                class="reset-link"
            >
                Clear Filters
            </a>

        </form>
		<a
    class="btn"
    href="export_attendance.php?<?php
        echo e(http_build_query([
            "date_from" => $dateFrom,
            "date_to" => $dateTo,
            "academic_year" => $academicYear,
            "semester" => $semester
        ]));
    ?>"
>
			
			
    Download Excel CSV
</a>

        <p class="note">
            For semester reports, enter the same academic year and semester
            values that were saved in the Enrollments table.
        </p>

    </section>

    <section class="stats-grid">

        <div class="stat-card">

            <p>Total Attendance Records</p>

            <strong class="blue">
                <?php echo $total; ?>
            </strong>

        </div>

        <div class="stat-card">

            <p>Present</p>

            <strong class="green">
                <?php echo $present; ?>
            </strong>

        </div>

        <div class="stat-card">

            <p>Absent</p>

            <strong class="red">
                <?php echo $absent; ?>
            </strong>

        </div>

        <div class="stat-card">

            <p>Late</p>

            <strong class="orange">
                <?php echo $late; ?>
            </strong>

        </div>

    </section>

    <section class="percentage">

        <div class="percentage-title">

            <span>Present Attendance Percentage</span>

            <span><?php echo $presentPercentage; ?>%</span>

        </div>

        <div class="progress">

            <div
                class="progress-bar"
                style="width: <?php echo $presentPercentage; ?>%;"
            ></div>

        </div>

    </section>

    <section class="card">

        <h2>Monthly Attendance Report</h2>

        <div class="table-wrapper">

            <?php if (count($monthlyRecords) > 0): ?>

                <table>

                    <thead>

                        <tr>
                            <th>Month</th>
                            <th>Total Records</th>
                            <th>Present</th>
                            <th>Absent</th>
                            <th>Late</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($monthlyRecords as $row): ?>

                            <tr>

                                <td>
                                    <?php echo e($row["month_name"]); ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["total"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["present"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["absent"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["late"]; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    No monthly attendance data found.
                </div>

            <?php endif; ?>

        </div>

    </section>

    <section class="card">

        <h2>Daily Attendance Report</h2>

        <div class="table-wrapper">

            <?php if (count($dailyRecords) > 0): ?>

                <table>

                    <thead>

                        <tr>
                            <th>Date</th>
                            <th>Total Records</th>
                            <th>Present</th>
                            <th>Absent</th>
                            <th>Late</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($dailyRecords as $row): ?>

                            <tr>

                                <td>
                                    <?php echo e($row["attendance_date"]); ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["total"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["present"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["absent"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["late"]; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    No daily attendance data found.
                </div>

            <?php endif; ?>

        </div>

    </section>

    <section class="card">

        <h2>Course Attendance Report</h2>

        <div class="table-wrapper">

            <?php if (count($courseRecords) > 0): ?>

                <table>

                    <thead>

                        <tr>
                            <th>Course Code</th>
                            <th>Course Title</th>
                            <th>Total</th>
                            <th>Present</th>
                            <th>Absent</th>
                            <th>Late</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($courseRecords as $row): ?>

                            <tr>

                                <td>
                                    <?php echo e($row["course_code"]); ?>
                                </td>

                                <td>
                                    <?php echo e($row["course_title"]); ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["total"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["present"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["absent"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$row["late"]; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    No course attendance data found.
                </div>

            <?php endif; ?>

        </div>

    </section>

    <section class="card">

        <h2>Recent Attendance Details</h2>

        <div class="table-wrapper">

            <?php if (count($recentRecords) > 0): ?>

                <table>

                    <thead>

                        <tr>
                            <th>No.</th>
                            <th>Student ID</th>
                            <th>Student Name</th>
                            <th>Course</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Recorded By</th>
							<th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php $number = 1; ?>

                        <?php foreach ($recentRecords as $row): ?>

                            <tr>

                                <td><?php echo $number++; ?></td>

                                <td>
                                    <?php echo e($row["student_no"]); ?>
                                </td>

                                <td>
                                    <?php echo e($row["student_name"]); ?>
                                </td>

                                <td>
                                    <?php
                                    echo e(
                                        $row["course_code"] .
                                        " - " .
                                        $row["course_title"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php echo e($row["attendance_date"]); ?>
                                </td>

                                <td>

                                    <?php
                                    $statusClass = "";

                                    if ($row["attendance_status"] === "Present") {
                                        $statusClass = "present-status";
                                    } elseif ($row["attendance_status"] === "Absent") {
                                        $statusClass = "absent-status";
                                    } else {
                                        $statusClass = "late-status";
                                    }
                                    ?>

                                    <span class="status <?php echo $statusClass; ?>">
                                        <?php echo e($row["attendance_status"]); ?>
                                    </span>

                                </td>

                                <td>
                                    <?php
                                    echo e(
                                        $row["staff_name"] ?? "Administrator"
                                    );
                                    ?>
                                </td>
								<td>

    <a
        href="edit_attendance.php?id=<?= (int)$row['id'] ?>"
        class="btn"
        style="padding:7px 12px;font-size:12px;"
    >
        Edit
    </a>

    <?php if ($isAdmin): ?>

        <form method="POST"
              action="delete_attendance.php"
              style="display:inline;"
              onsubmit="return confirm('Are you sure you want to permanently delete this attendance record?');">

            <input type="hidden"
                   name="id"
                   value="<?= (int)$row['id'] ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e(csrf_token()) ?>">

            <button type="submit"
                    style="background:#dc2626;color:white;padding:7px 12px;border:0;border-radius:6px;cursor:pointer;">
                Delete
            </button>

        </form>

    <?php endif; ?>

</td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

                <p class="note">
                    Showing the latest 100 matching records.
                </p>

            <?php else: ?>

                <div class="empty">
                    No attendance records found for the selected filters.
                </div>

            <?php endif; ?>

        </div>

    </section>

    <div class="no-print" style="margin-bottom: 35px;">

        <button
            type="button"
            class="btn"
            onclick="window.print()"
        >
            Print Attendance Report
        </button>

    </div>

</main>

</body>
</html>
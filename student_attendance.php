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

$studentId = (int)$_SESSION["student_id"];

// Student information
$studentStmt = $pdo->prepare("
    SELECT id, student_no, full_name, status
    FROM students
    WHERE id = ?
    LIMIT 1
");

$studentStmt->execute([$studentId]);
$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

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

// Institution settings
$institutionName = get_system_setting(
    $pdo,
    "institution_name",
    "CampusHub"
);

// Filters
$selectedCourse = (int)($_GET["course_id"] ?? 0);
$dateFrom = trim($_GET["date_from"] ?? "");
$dateTo = trim($_GET["date_to"] ?? "");

$error = "";

// Date validation
function student_attendance_valid_date($date) {

    if ($date === "") {
        return true;
    }

    $dateObject = DateTime::createFromFormat("!Y-m-d", $date);

    return $dateObject &&
        $dateObject->format("Y-m-d") === $date;
}

if (
    !student_attendance_valid_date($dateFrom) ||
    !student_attendance_valid_date($dateTo)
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

// Courses enrolled by this student only
$courseStmt = $pdo->prepare("
    SELECT DISTINCT
        c.id,
        c.course_code,
        c.course_title
    FROM enrollments e
    INNER JOIN courses c
        ON e.course_id = c.id
    WHERE e.student_id = ?
    ORDER BY c.course_code ASC
");

$courseStmt->execute([$studentId]);
$courses = $courseStmt->fetchAll(PDO::FETCH_ASSOC);

// Verify selected course belongs to this student
if ($selectedCourse > 0 && $error === "") {

    $courseCheck = $pdo->prepare("
        SELECT id
        FROM enrollments
        WHERE student_id = ?
          AND course_id = ?
        LIMIT 1
    ");

    $courseCheck->execute([
        $studentId,
        $selectedCourse
    ]);

    if (!$courseCheck->fetch()) {
        $error = "You are not enrolled in the selected course.";
        $selectedCourse = 0;
    }
}

// Query conditions
$where = ["a.student_id = ?"];
$params = [$studentId];

if ($selectedCourse > 0) {
    $where[] = "a.course_id = ?";
    $params[] = $selectedCourse;
}

if ($dateFrom !== "") {
    $where[] = "a.attendance_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== "") {
    $where[] = "a.attendance_date <= ?";
    $params[] = $dateTo;
}

$whereSql = implode(" AND ", $where);

// Default statistics
$stats = [
    "total" => 0,
    "present" => 0,
    "absent" => 0,
    "late" => 0
];

$attendanceRecords = [];

// Load report when filters are valid
if ($error === "") {

    // Attendance statistics
    $statsSql = "
        SELECT
            COUNT(*) AS total,
            COALESCE(
                SUM(a.attendance_status = 'Present'), 0
            ) AS present,
            COALESCE(
                SUM(a.attendance_status = 'Absent'), 0
            ) AS absent,
            COALESCE(
                SUM(a.attendance_status = 'Late'), 0
            ) AS late
        FROM attendance a
        WHERE $whereSql
    ";

    $statsStmt = $pdo->prepare($statsSql);
    $statsStmt->execute($params);

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    // Attendance records
    $historySql = "
        SELECT
            a.id,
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
        WHERE $whereSql
        ORDER BY a.attendance_date DESC, a.id DESC
        LIMIT 100
    ";

    $historyStmt = $pdo->prepare($historySql);
    $historyStmt->execute($params);

    $attendanceRecords = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
}

// Attendance percentage
$total = (int)$stats["total"];
$present = (int)$stats["present"];
$absent = (int)$stats["absent"];
$late = (int)$stats["late"];

$percentage = $total > 0
    ? round(($present / $total) * 100, 1)
    : 0;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        My Attendance | <?php echo e($institutionName); ?>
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
            font-size: 21px;
            font-weight: bold;
        }

        .brand span {
            color: #38bdf8;
        }

        .navigation {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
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

        /* MAIN */

        .container {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 18px;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            font-size: 28px;
            margin-bottom: 9px;
        }

        .heading p {
            color: #64748b;
            font-size: 14px;
            line-height: 1.6;
        }

        /* STUDENT INFORMATION */

        .student-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            margin-bottom: 23px;
        }

        .student-card strong {
            font-size: 17px;
        }

        .student-card p {
            color: #64748b;
            margin-top: 7px;
            font-size: 13px;
        }

        /* FILTER */

        .filter-card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            margin-bottom: 24px;
        }

        .filter-card h2 {
            font-size: 18px;
            margin-bottom: 20px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .form-group select,
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: white;
            font-size: 13px;
        }

        .form-group select:focus,
        .form-group input:focus {
            outline: none;
            border-color: #0284c7;
        }

        .btn {
            display: inline-block;
            padding: 12px 20px;
            background: #0284c7;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 18px;
        }

        .btn:hover {
            background: #0369a1;
        }

        .clear-link {
            display: inline-block;
            margin-left: 14px;
            margin-top: 18px;
            color: #0284c7;
            font-size: 13px;
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 23px;
        }

        .stat-card {
            background: white;
            padding: 21px;
            border-radius: 11px;
            border: 1px solid #e2e8f0;
        }

        .stat-card p {
            color: #64748b;
            font-size: 13px;
        }

        .stat-card strong {
            display: block;
            font-size: 28px;
            margin-top: 9px;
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

        /* PERCENTAGE */

        .percentage-card {
            background: white;
            padding: 22px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            margin-bottom: 24px;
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
            background: #e2e8f0;
            border-radius: 20px;
            overflow: hidden;
        }

        .progress-bar {
            height: 100%;
            background: #16a34a;
            border-radius: 20px;
        }

        /* TABLE */

        .table-card {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 25px;
        }

        .table-heading {
            padding: 20px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 18px;
            font-weight: bold;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 750px;
            border-collapse: collapse;
        }

        th {
            padding: 14px;
            background: #f8fafc;
            color: #475569;
            text-align: left;
            font-size: 12px;
        }

        td {
            padding: 14px;
            border-top: 1px solid #e2e8f0;
            font-size: 13px;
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
            text-align: center;
            padding: 35px 20px;
            color: #64748b;
            font-size: 13px;
            line-height: 1.7;
        }

        .message {
            padding: 14px;
            margin-bottom: 20px;
            border-radius: 8px;
            background: #fee2e2;
            color: #991b1b;
            font-size: 13px;
        }

        .note {
            padding: 15px;
            margin-top: 18px;
            background: #eff6ff;
            color: #1e40af;
            border-radius: 8px;
            font-size: 12px;
            line-height: 1.6;
        }

        /* FOOTER */

        .footer {
            margin-top: 30px;
            padding: 23px 10px;
            border-top: 1px solid #e2e8f0;
            color: #64748b;
            text-align: center;
            font-size: 12px;
        }

        /* MOBILE */

        @media(max-width: 850px) {

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .filter-grid {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media(max-width: 600px) {

            .topbar {
                padding: 17px;
            }

            .navigation {
                gap: 12px;
            }

            .container {
                margin: 22px auto;
                padding: 0 14px;
            }

            .heading h1 {
                font-size: 23px;
            }

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .filter-card {
                padding: 18px;
            }

        }

        @media(max-width: 400px) {

            .stats-grid {
                gap: 9px;
            }

            .stat-card {
                padding: 14px;
            }

            .stat-card strong {
                font-size: 23px;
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

        <a href="student_attendance.php">
            My Attendance
        </a>

        <a href="student_logout.php" class="logout-link">
            Logout
        </a>

    </nav>

</header>

<main class="container">

    <section class="heading">

        <h1>My Attendance History</h1>

        <p>
            View your personal attendance records, course details
            and attendance statistics.
        </p>

    </section>

    <section class="student-card">

        <strong>
            <?php echo e($student["full_name"]); ?>
        </strong>

        <p>
            Student ID:
            <?php echo e($student["student_no"]); ?>
        </p>

    </section>

    <?php if ($error !== ""): ?>

        <div class="message">
            <?php echo e($error); ?>
        </div>

    <?php endif; ?>

    <!-- FILTER -->

    <section class="filter-card">

        <h2>Filter My Attendance</h2>

        <form method="GET" action="">

            <div class="filter-grid">

                <div class="form-group">

                    <label>Select Course</label>

                    <select name="course_id">

                        <option value="">
                            All My Courses
                        </option>

                        <?php foreach ($courses as $course): ?>

                            <option
                                value="<?php echo (int)$course["id"]; ?>"
                                <?php
                                echo $selectedCourse === (int)$course["id"]
                                    ? "selected"
                                    : "";
                                ?>
                            >

                                <?php
                                echo e(
                                    $course["course_code"] .
                                    " - " .
                                    $course["course_title"]
                                );
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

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

            </div>

            <button type="submit" class="btn">
                Search Attendance
            </button>

            <a
                href="student_attendance.php"
                class="clear-link"
            >
                Clear Filters
            </a>

        </form>

    </section>

    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <p>Total Records</p>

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

    <!-- ATTENDANCE PERCENTAGE -->

    <section class="percentage-card">

        <div class="percentage-heading">

            <span>Present Attendance Percentage</span>

            <span>
                <?php echo $percentage; ?>%
            </span>

        </div>

        <div class="progress">

            <div
                class="progress-bar"
                style="width: <?php echo $percentage; ?>%;"
            ></div>

        </div>

    </section>

    <!-- ATTENDANCE HISTORY -->

    <section class="table-card">

        <div class="table-heading">
            My Attendance Records
        </div>

        <div class="table-wrapper">

            <?php if (count($attendanceRecords) > 0): ?>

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

                        <?php foreach ($attendanceRecords as $record): ?>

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

                    <strong>No attendance records found.</strong>

                    <p>
                        Your attendance records will appear here
                        when your instructor or administrator records them.
                    </p>

                </div>

            <?php endif; ?>

        </div>

        <p class="note">
            This page shows only attendance records belonging to your
            student account. A maximum of 100 recent records are displayed.
        </p>

    </section>

    <footer class="footer">

        © <?php echo date("Y"); ?>

        <?php echo e($institutionName); ?>.

        Student Portal.

    </footer>

</main>

</body>
</html>
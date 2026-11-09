<?php
require_once "config.php";

require_admin_or_staff();

$isAdmin = is_admin_logged_in();
$isStaff = !$isAdmin && is_staff_logged_in();

$staffId = null;
$departmentId = null;
$staff = null;

$error = "";

// Validate date format
$validDate = function ($date) {
    if ($date === "") {
        return true;
    }

    $dateObject = DateTime::createFromFormat("!Y-m-d", $date);

    return $dateObject &&
        $dateObject->format("Y-m-d") === $date;
};

// Staff account information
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

// Filters
$selectedStudentId = (int)($_GET["student_id"] ?? 0);

$dateFrom = trim($_GET["date_from"] ?? "");
$dateTo = trim($_GET["date_to"] ?? "");

if (!$validDate($dateFrom) || !$validDate($dateTo)) {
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

// Students that this user is allowed to view
if ($isAdmin) {

    $studentListStmt = $pdo->query("
        SELECT DISTINCT
            s.id,
            s.student_no,
            s.full_name,
            d.department_name,
            s.status
        FROM students s
        LEFT JOIN departments d
            ON s.department_id = d.id
        ORDER BY s.full_name ASC
    ");

} else {

    $studentListStmt = $pdo->prepare("
        SELECT DISTINCT
            s.id,
            s.student_no,
            s.full_name,
            d.department_name,
            s.status
        FROM students s

        INNER JOIN enrollments e
            ON e.student_id = s.id

        INNER JOIN course_staff cs
            ON cs.course_id = e.course_id

        LEFT JOIN departments d
            ON s.department_id = d.id

        WHERE s.department_id = ?
          AND cs.staff_id = ?

        ORDER BY s.full_name ASC
    ");

    $studentListStmt->execute([
        $departmentId,
        $staffId
    ]);
}

$studentList = $studentListStmt->fetchAll(PDO::FETCH_ASSOC);

// Selected student
$selectedStudent = null;

if ($selectedStudentId > 0 && $error === "") {

    if ($isAdmin) {

        $selectedStmt = $pdo->prepare("
            SELECT
                s.id,
                s.student_no,
                s.full_name,
                s.email,
                d.department_name
            FROM students s
            LEFT JOIN departments d
                ON s.department_id = d.id
            WHERE s.id = ?
        ");

        $selectedStmt->execute([$selectedStudentId]);

    } else {

        // Staff can only view students connected to their assigned courses
        $selectedStmt = $pdo->prepare("
            SELECT DISTINCT
                s.id,
                s.student_no,
                s.full_name,
                s.email,
                d.department_name
            FROM students s

            INNER JOIN enrollments e
                ON e.student_id = s.id

            INNER JOIN course_staff cs
                ON cs.course_id = e.course_id

            LEFT JOIN departments d
                ON s.department_id = d.id

            WHERE s.id = ?
              AND s.department_id = ?
              AND cs.staff_id = ?

            LIMIT 1
        ");

        $selectedStmt->execute([
            $selectedStudentId,
            $departmentId,
            $staffId
        ]);
    }

    $selectedStudent = $selectedStmt->fetch(PDO::FETCH_ASSOC);

    if (!$selectedStudent) {
        $error = "Student not found or you do not have permission to view this student's history.";
        $selectedStudentId = 0;
    }
}

// Attendance history
$attendanceRecords = [];
$stats = [
    "Present" => 0,
    "Absent" => 0,
    "Late" => 0
];

$totalRecords = 0;

if ($selectedStudent && $error === "") {

    $where = [
        "a.student_id = ?"
    ];

    $params = [$selectedStudentId];

    // Staff sees records only for courses assigned to that staff member.
    if ($isStaff) {

        $where[] = "
            EXISTS (
                SELECT 1
                FROM course_staff cs
                WHERE cs.course_id = a.course_id
                  AND cs.staff_id = ?
            )
        ";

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

    $whereSql = implode(" AND ", $where);

    // Attendance statistics
    $statsSql = "
        SELECT
            a.attendance_status,
            COUNT(*) AS total
        FROM attendance a
        WHERE $whereSql
        GROUP BY a.attendance_status
    ";

    $statsStmt = $pdo->prepare($statsSql);
    $statsStmt->execute($params);

    $statsRows = $statsStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($statsRows as $row) {

        $status = $row["attendance_status"];

        if (isset($stats[$status])) {
            $stats[$status] = (int)$row["total"];
        }
    }

    $totalRecords =
        $stats["Present"] +
        $stats["Absent"] +
        $stats["Late"];

    // Attendance history records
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

        ORDER BY
            a.attendance_date DESC,
            a.id DESC

        LIMIT 100
    ";

    $historyStmt = $pdo->prepare($historySql);
    $historyStmt->execute($params);

    $attendanceRecords = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Student Attendance History | CampusHub</title>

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
            max-width: 1200px;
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
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
        }

        .card h2 {
            font-size: 19px;
            margin-bottom: 20px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            align-items: end;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .form-group select,
        .form-group input {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: white;
            font-size: 14px;
        }

        .form-group select:focus,
        .form-group input:focus {
            outline: none;
            border-color: #0284c7;
        }

        .btn {
            background: #0284c7;
            color: white;
            border: none;
            padding: 13px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
        }

        .btn:hover {
            background: #0369a1;
        }

        .reset-link {
            display: inline-block;
            margin-left: 12px;
            color: #0284c7;
            font-size: 14px;
            text-decoration: none;
        }

        .student-info {
            background: #eff6ff;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 22px;
        }

        .student-info h3 {
            margin-bottom: 8px;
            color: #1e3a8a;
        }

        .student-info p {
            color: #475569;
            font-size: 14px;
            line-height: 1.8;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 25px;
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

        .total-number {
            color: #0284c7;
        }

        .present-number {
            color: #15803d;
        }

        .absent-number {
            color: #dc2626;
        }

        .late-number {
            color: #d97706;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }

        th,
        td {
            padding: 14px;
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

        .status-present {
            background: #dcfce7;
            color: #166534;
        }

        .status-absent {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-late {
            background: #fef3c7;
            color: #92400e;
        }

        .message {
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .empty {
            text-align: center;
            padding: 35px;
            color: #64748b;
            line-height: 1.7;
        }

        .info {
            color: #64748b;
            font-size: 12px;
            margin-top: 15px;
        }

        @media (max-width: 800px) {

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media (max-width: 500px) {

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
            <a href="reports.php">Reports</a>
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

        <h1>Student Attendance History</h1>

        <p>
            Search and review attendance records for an individual student.
        </p>

    </section>

    <?php if ($error !== ""): ?>

        <div class="message error">
            <?php echo e($error); ?>
        </div>

    <?php endif; ?>

    <section class="card">

        <h2>Search Attendance History</h2>

        <form method="GET" action="">

            <div class="filter-grid">

                <div class="form-group">

                    <label>Select Student</label>

                    <select name="student_id" required>

                        <option value="">
                            -- Choose Student --
                        </option>

                        <?php foreach ($studentList as $student): ?>

                            <option
                                value="<?php echo (int)$student["id"]; ?>"
                                <?php
                                echo (
                                    $selectedStudentId === (int)$student["id"]
                                ) ? "selected" : "";
                                ?>
                            >

                                <?php
                                echo e(
                                    $student["student_no"] .
                                    " - " .
                                    $student["full_name"] .
                                    " (" .
                                    $student["department_name"] .
                                    ")"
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
                Search History
            </button>

            <a
                href="student_attendance_history.php"
                class="reset-link"
            >
                Clear Filters
            </a>

        </form>

        <p class="info">
            Select a student and optionally specify a date range.
        </p>

    </section>

    <?php if ($selectedStudent && $error === ""): ?>

        <section class="student-info">

            <h3>
                <?php echo e($selectedStudent["full_name"]); ?>
            </h3>

            <p>
                Student ID:
                <?php echo e($selectedStudent["student_no"]); ?>
            </p>

            <p>
                Email:
                <?php echo e($selectedStudent["email"]); ?>
            </p>

            <p>
                Department:
                <?php echo e($selectedStudent["department_name"] ?? "Not assigned"); ?>
            </p>

        </section>

        <section class="stats-grid">

            <div class="stat-card">

                <p>Total Records</p>

                <strong class="total-number">
                    <?php echo $totalRecords; ?>
                </strong>

            </div>

            <div class="stat-card">

                <p>Present</p>

                <strong class="present-number">
                    <?php echo $stats["Present"]; ?>
                </strong>

            </div>

            <div class="stat-card">

                <p>Absent</p>

                <strong class="absent-number">
                    <?php echo $stats["Absent"]; ?>
                </strong>

            </div>

            <div class="stat-card">

                <p>Late</p>

                <strong class="late-number">
                    <?php echo $stats["Late"]; ?>
                </strong>

            </div>

        </section>

        <section class="card">

            <h2>Attendance Records</h2>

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

                                        if (
                                            $record["attendance_status"] === "Present"
                                        ) {
                                            $statusClass = "status-present";

                                        } elseif (
                                            $record["attendance_status"] === "Absent"
                                        ) {
                                            $statusClass = "status-absent";

                                        } else {
                                            $statusClass = "status-late";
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

                    <p class="info">
                        Showing the latest 100 matching attendance records.
                    </p>

                <?php else: ?>

                    <div class="empty">

                        <strong>No attendance records found.</strong>

                        <p>
                            No attendance records match the selected student
                            and date range.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </section>

    <?php else: ?>

        <section class="card">

            <div class="empty">

                <strong>Select a student to view attendance history.</strong>

                <p>
                    Choose a student from the search form above.
                </p>

            </div>

        </section>

    <?php endif; ?>

</main>

</body>
</html>
<?php
require_once "config.php";

require_admin_or_staff();

$isAdmin = is_admin_logged_in();
$isStaff = is_staff_logged_in();

$staffId = null;
$staff = null;
$departmentId = null;

$error = "";
$success = "";

// Staff account yoo ta'e odeeffannoo isaa mirkaneessuu
if ($isStaff && !$isAdmin) {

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

// Flash messages
if (isset($_GET["success"])) {
    if ($_GET["success"] === "1") {
        $success = "Attendance recorded successfully.";
    }
}

// POST: Attendance galmeessuu
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $studentId = (int)($_POST["student_id"] ?? 0);
    $courseId = (int)($_POST["course_id"] ?? 0);

    $attendanceDate = trim($_POST["attendance_date"] ?? "");
    $attendanceStatus = trim($_POST["attendance_status"] ?? "");

    // Input validation
    if (
        $studentId <= 0 ||
        $courseId <= 0 ||
        $attendanceDate === "" ||
        !in_array(
            $attendanceStatus,
            ["Present", "Absent", "Late"],
            true
        )
    ) {
        $error = "Please complete all attendance fields.";

    } else {

        // Date validation
        $dateObject = DateTime::createFromFormat(
            "!Y-m-d",
            $attendanceDate
        );

        if (
            !$dateObject ||
            $dateObject->format("Y-m-d") !== $attendanceDate
        ) {
            $error = "Please enter a valid attendance date.";

        } else {

            // Student information
            $studentStmt = $pdo->prepare("
                SELECT id, full_name, department_id, status
                FROM students
                WHERE id = ?
            ");

            $studentStmt->execute([$studentId]);

            $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

            // Course information
            $courseStmt = $pdo->prepare("
                SELECT id, course_code, course_title, department_id
                FROM courses
                WHERE id = ?
            ");

            $courseStmt->execute([$courseId]);

            $course = $courseStmt->fetch(PDO::FETCH_ASSOC);

            if (!$student || $student["status"] !== "Active") {

                $error = "Selected student was not found or is inactive.";

            } elseif (!$course) {

                $error = "Selected course was not found.";

            } else {

                // Staff authorization:
                // Course staff kanaaf ramadameera moo?
                $authorized = true;

                if ($isStaff && !$isAdmin) {

                    $assignmentStmt = $pdo->prepare("
                        SELECT id
                        FROM course_staff
                        WHERE course_id = ?
                          AND staff_id = ?
                        LIMIT 1
                    ");

                    $assignmentStmt->execute([
                        $courseId,
                        $staffId
                    ]);

                    $assignment = $assignmentStmt->fetch();

                    if (!$assignment) {
                        $authorized = false;
                        $error = "This course is not assigned to your staff account.";
                    }

                    // Staff fi student department tokko keessa ta'uu qabu
                    if (
                        $authorized &&
                        (int)$student["department_id"] !== $departmentId
                    ) {
                        $authorized = false;
                        $error = "You can only record attendance for students in your department.";
                    }

                    // Staff fi course department tokko keessa ta'uu qabu
                    if (
                        $authorized &&
                        (int)$course["department_id"] !== $departmentId
                    ) {
                        $authorized = false;
                        $error = "This course does not belong to your department.";
                    }
                }

                if ($authorized && $error === "") {

                    // Student course kana keessatti enroll ta'eera moo?
                    $enrollmentStmt = $pdo->prepare("
                        SELECT id
                        FROM enrollments
                        WHERE student_id = ?
                          AND course_id = ?
                        LIMIT 1
                    ");

                    $enrollmentStmt->execute([
                        $studentId,
                        $courseId
                    ]);

                    $enrollment = $enrollmentStmt->fetch();

                    if (!$enrollment) {

                        $error = "This student is not enrolled in the selected course.";

                    } else {

                        try {

                            // Admin yoo ta'e staff_id = NULL
                            // Staff yoo ta'e staff_id = staff account isaa
                            $recordingStaffId = null;

                            if ($isStaff && !$isAdmin) {
                                $recordingStaffId = $staffId;
                            }

                            $insertStmt = $pdo->prepare("
                                INSERT INTO attendance
                                (
                                    student_id,
                                    course_id,
                                    staff_id,
                                    attendance_date,
                                    attendance_status
                                )
                                VALUES (?, ?, ?, ?, ?)
                            ");

                            $insertStmt->execute([
                                $studentId,
                                $courseId,
                                $recordingStaffId,
                                $attendanceDate,
                                $attendanceStatus
                            ]);

                            header(
                                "Location: attendance.php?success=1"
                            );

                            exit;

                        } catch (PDOException $e) {

                            if ($e->getCode() === "23000") {

                                $error = "Attendance for this student and course on this date has already been recorded.";

                            } else {

                                $error = "Unable to save attendance. Please check your database configuration.";
                            }
                        }
                    }
                }
            }
        }
    }
}

// Courses dropdown
if ($isStaff && !$isAdmin) {

    // Staff courses isaaf ramadaman qofa
    $courseListStmt = $pdo->prepare("
        SELECT
            c.id,
            c.course_code,
            c.course_title
        FROM course_staff cs
        INNER JOIN courses c
            ON cs.course_id = c.id
        WHERE cs.staff_id = ?
          AND c.department_id = ?
        ORDER BY c.course_code ASC
    ");

    $courseListStmt->execute([
        $staffId,
        $departmentId
    ]);

} else {

    // Admin courses hunda arga
    $courseListStmt = $pdo->query("
        SELECT
            id,
            course_code,
            course_title
        FROM courses
        ORDER BY course_code ASC
    ");
}

$courseList = $courseListStmt->fetchAll(PDO::FETCH_ASSOC);

// Students dropdown
if ($isStaff && !$isAdmin) {

    // Staff students department isaa keessaa qofa
    $studentListStmt = $pdo->prepare("
        SELECT
            id,
            student_no,
            full_name
        FROM students
        WHERE department_id = ?
          AND status = 'Active'
        ORDER BY full_name ASC
    ");

    $studentListStmt->execute([$departmentId]);

} else {

    // Admin students Active hunda arga
    $studentListStmt = $pdo->query("
        SELECT
            id,
            student_no,
            full_name
        FROM students
        WHERE status = 'Active'
        ORDER BY full_name ASC
    ");
}

$studentList = $studentListStmt->fetchAll(PDO::FETCH_ASSOC);

// Attendance statistics
$statsSql = "
    SELECT
        attendance_status,
        COUNT(*) AS total
    FROM attendance
";

$statsParams = [];

if ($isStaff && !$isAdmin) {
    $statsSql .= " WHERE staff_id = ?";
    $statsParams[] = $staffId;
}

$statsSql .= " GROUP BY attendance_status";

$statsStmt = $pdo->prepare($statsSql);
$statsStmt->execute($statsParams);

$statsRows = $statsStmt->fetchAll(PDO::FETCH_ASSOC);

$stats = [
    "Present" => 0,
    "Absent" => 0,
    "Late" => 0
];

foreach ($statsRows as $row) {
    $stats[$row["attendance_status"]] = (int)$row["total"];
}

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
    FROM attendance a

    INNER JOIN students s
        ON a.student_id = s.id

    INNER JOIN courses c
        ON a.course_id = c.id

    LEFT JOIN staff st
        ON a.staff_id = st.id
";

$recentParams = [];

if ($isStaff && !$isAdmin) {
    $recentSql .= " WHERE a.staff_id = ?";
    $recentParams[] = $staffId;
}

$recentSql .= "
    ORDER BY a.attendance_date DESC, a.id DESC
    LIMIT 50
";

$recentStmt = $pdo->prepare($recentSql);
$recentStmt->execute($recentParams);

$recentAttendance = $recentStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Attendance | CampusHub</title>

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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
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

        .present-number {
            color: #15803d;
        }

        .absent-number {
            color: #dc2626;
        }

        .late-number {
            color: #d97706;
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
            padding: 13px 22px;
            border-radius: 8px;
            cursor: pointer;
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

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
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

        .empty {
            padding: 30px;
            text-align: center;
            color: #64748b;
            line-height: 1.7;
        }

        .info {
            color: #64748b;
            font-size: 13px;
            line-height: 1.6;
            margin-top: 15px;
        }

        @media (max-width: 700px) {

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
            <a href="courses.php">Courses</a>
            <a href="assign_course.php">Assign Courses</a>
            <a href="reports.php">Reports</a>
            <a href="admin_logout.php">Logout</a>

        <?php else: ?>

            <a href="staff_dashboard.php">Dashboard</a>
            <a href="staff_students.php">Students</a>
            <a href="staff_courses.php">My Courses</a>
            <a href="staff_logout.php">Logout</a>

        <?php endif; ?>

    </nav>

</header>

<main class="container">

    <section class="heading">

        <h1>Attendance Management</h1>

        <p>
            <?php if ($isAdmin): ?>

                Record and manage student attendance.

            <?php else: ?>

                Record attendance only for courses assigned to your staff account.

                Welcome,
                <?php echo e($staff["full_name"]); ?>.

            <?php endif; ?>
        </p>

    </section>

    <?php if ($success !== ""): ?>

        <div class="message success">
            <?php echo e($success); ?>
        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="message error">
            <?php echo e($error); ?>
        </div>

    <?php endif; ?>

    <section class="stats-grid">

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

        <h2>Record Student Attendance</h2>

        <?php if (count($courseList) > 0 && count($studentList) > 0): ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo e(csrf_token()); ?>"
                >

                <div class="form-group">

                    <label>Select Course</label>

                    <select name="course_id" required>

                        <option value="">
                            -- Choose Course --
                        </option>

                        <?php foreach ($courseList as $course): ?>

                            <option value="<?php echo (int)$course["id"]; ?>">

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

                    <label>Select Student</label>

                    <select name="student_id" required>

                        <option value="">
                            -- Choose Student --
                        </option>

                        <?php foreach ($studentList as $student): ?>

                            <option value="<?php echo (int)$student["id"]; ?>">

                                <?php
                                echo e(
                                    $student["student_no"] .
                                    " - " .
                                    $student["full_name"]
                                );
                                ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label>Attendance Date</label>

                    <input
                        type="date"
                        name="attendance_date"
                        value="<?php echo date("Y-m-d"); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Attendance Status</label>

                    <select name="attendance_status" required>

                        <option value="">
                            -- Select Status --
                        </option>

                        <option value="Present">
                            Present
                        </option>

                        <option value="Absent">
                            Absent
                        </option>

                        <option value="Late">
                            Late
                        </option>

                    </select>

                </div>

                <button type="submit" class="btn">
                    Save Attendance
                </button>

            </form>

            <p class="info">
                A student must be enrolled in the selected course before attendance can be recorded.
                Duplicate attendance for the same student, course and date is not allowed.
            </p>

        <?php else: ?>

            <div class="empty">

                <?php if (count($courseList) === 0): ?>

                    <strong>No courses available.</strong>

                    <p>
                        <?php if ($isAdmin): ?>
                            Add courses before recording attendance.
                        <?php else: ?>
                            Contact your administrator to assign a course to your staff account.
                        <?php endif; ?>
                    </p>

                <?php else: ?>

                    <strong>No active students available.</strong>

                    <p>
                        Add active students before recording attendance.
                    </p>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

    <section class="card">

        <h2>Recent Attendance Records</h2>

        <div class="table-wrapper">

            <?php if (count($recentAttendance) > 0): ?>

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
                                    <?php echo e($record["student_no"]); ?>
                                </td>

                                <td>
                                    <?php echo e($record["student_name"]); ?>
                                </td>

                                <td>
                                    <?php
                                    echo e(
                                        $record["course_code"] .
                                        " - " .
                                        $record["course_title"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php echo e($record["attendance_date"]); ?>
                                </td>

                                <td>

                                    <?php
                                    $statusClass = "";

                                    if ($record["attendance_status"] === "Present") {
                                        $statusClass = "status-present";
                                    } elseif ($record["attendance_status"] === "Absent") {
                                        $statusClass = "status-absent";
                                    } else {
                                        $statusClass = "status-late";
                                    }
                                    ?>

                                    <span class="status <?php echo $statusClass; ?>">
                                        <?php echo e($record["attendance_status"]); ?>
                                    </span>

                                </td>

                                <td>
                                    <?php
                                    echo e(
                                        $record["staff_name"] ?? "Administrator"
                                    );
                                    ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    No attendance records found.
                </div>

            <?php endif; ?>

        </div>

    </section>

</main>

</body>
</html>
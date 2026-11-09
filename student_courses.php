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

$studentId = (int) $_SESSION["student_id"];

// Student account mirkaneessuu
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

$academicYear = get_system_setting(
    $pdo,
    "academic_year",
    "2026/2027"
);

// Search and filters
$search = trim($_GET["q"] ?? "");
$selectedYear = trim($_GET["academic_year"] ?? "");
$selectedSemester = trim($_GET["semester"] ?? "");

$error = "";

if (
    strlen($search) > 100 ||
    strlen($selectedYear) > 30 ||
    strlen($selectedSemester) > 50
) {
    $error = "Search information is too long.";

    $search = "";
    $selectedYear = "";
    $selectedSemester = "";
}

// Pagination
$perPage = 10;
$page = max(1, (int)($_GET["page"] ?? 1));

// Query conditions
$where = ["e.student_id = ?"];
$params = [$studentId];

if ($search !== "") {

    $where[] = "
        (
            c.course_code LIKE ?
            OR c.course_title LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
}

if ($selectedYear !== "") {
    $where[] = "e.academic_year = ?";
    $params[] = $selectedYear;
}

if ($selectedSemester !== "") {
    $where[] = "e.semester = ?";
    $params[] = $selectedSemester;
}

$whereSql = implode(" AND ", $where);

// Total enrolled courses
$countSql = "
    SELECT COUNT(*)
    FROM enrollments e
    INNER JOIN courses c
        ON e.course_id = c.id
    WHERE $whereSql
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$totalCourses = (int)$countStmt->fetchColumn();

$totalPages = max(
    1,
    (int)ceil($totalCourses / $perPage)
);

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

// Total credit hours
$creditSql = "
    SELECT COALESCE(SUM(c.credit_hours), 0)
    FROM enrollments e
    INNER JOIN courses c
        ON e.course_id = c.id
    WHERE $whereSql
";

$creditStmt = $pdo->prepare($creditSql);
$creditStmt->execute($params);

$totalCredits = (int)$creditStmt->fetchColumn();

// All enrolled course records
$sql = "
    SELECT
        e.id AS enrollment_id,
        e.academic_year,
        e.semester,
        e.enrolled_at,

        c.course_code,
        c.course_title,
        c.credit_hours,

        d.department_name,

        (
            SELECT GROUP_CONCAT(
                DISTINCT st.full_name
                ORDER BY st.full_name
                SEPARATOR ', '
            )
            FROM course_staff cs
            INNER JOIN staff st
                ON cs.staff_id = st.id
            WHERE cs.course_id = c.id
              AND st.status = 'Active'
        ) AS instructors

    FROM enrollments e

    INNER JOIN courses c
        ON e.course_id = c.id

    LEFT JOIN departments d
        ON c.department_id = d.id

    WHERE $whereSql

    ORDER BY e.enrolled_at DESC, c.course_code ASC

    LIMIT ? OFFSET ?
";

$stmt = $pdo->prepare($sql);

// Query parameters bind gochuu
$position = 1;

foreach ($params as $param) {

    if ($position === 1) {
        $stmt->bindValue(
            $position,
            $param,
            PDO::PARAM_INT
        );
    } else {
        $stmt->bindValue(
            $position,
            $param,
            PDO::PARAM_STR
        );
    }

    $position++;
}

$stmt->bindValue($position, $perPage, PDO::PARAM_INT);
$position++;

$stmt->bindValue($position, $offset, PDO::PARAM_INT);

$stmt->execute();

$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Academic years and semesters student has enrolled in
$filterStmt = $pdo->prepare("
    SELECT DISTINCT academic_year, semester
    FROM enrollments
    WHERE student_id = ?
    ORDER BY academic_year DESC, semester ASC
");

$filterStmt->execute([$studentId]);

$enrollmentPeriods = $filterStmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        My Courses | <?php echo e($institutionName); ?>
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
            padding: 9px 13px;
            background: #dc2626;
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

        /* SUMMARY */

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 23px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.04);
        }

        .summary-card p {
            color: #64748b;
            font-size: 13px;
        }

        .summary-card strong {
            display: block;
            margin-top: 10px;
            color: #0284c7;
            font-size: 28px;
        }

        /* FILTER */

        .filter-card {
            background: white;
            padding: 23px;
            margin-bottom: 24px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
        }

        .filter-card h2 {
            font-size: 18px;
            margin-bottom: 18px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
            align-items: end;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: white;
            font-size: 13px;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #0284c7;
        }

        .btn {
            display: inline-block;
            padding: 12px 19px;
            background: #0284c7;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 17px;
        }

        .btn:hover {
            background: #0369a1;
        }

        .clear-link {
            display: inline-block;
            margin-left: 13px;
            margin-top: 17px;
            color: #0284c7;
            font-size: 13px;
        }

        /* COURSES TABLE */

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
            min-width: 850px;
            border-collapse: collapse;
        }

        th {
            padding: 15px;
            background: #f8fafc;
            color: #475569;
            text-align: left;
            font-size: 12px;
        }

        td {
            padding: 15px;
            border-top: 1px solid #e2e8f0;
            font-size: 13px;
            line-height: 1.6;
        }

        tr:hover td {
            background: #f8fafc;
        }

        .course-code {
            color: #0284c7;
            font-weight: bold;
        }

        .credit {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            background: #e0f2fe;
            color: #075985;
            font-size: 11px;
            font-weight: bold;
        }

        .semester-label {
            display: inline-block;
            padding: 5px 9px;
            background: #f1f5f9;
            color: #475569;
            border-radius: 6px;
            font-size: 11px;
        }

        /* PAGINATION */

        .pagination {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            padding: 20px;
        }

        .pagination a {
            padding: 9px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            color: #334155;
            font-size: 13px;
        }

        .pagination a.current {
            background: #0284c7;
            border-color: #0284c7;
            color: white;
        }

        .empty {
            padding: 35px 20px;
            text-align: center;
            color: #64748b;
            font-size: 13px;
            line-height: 1.7;
        }

        .message {
            padding: 14px;
            margin-bottom: 20px;
            background: #fee2e2;
            color: #991b1b;
            border-radius: 8px;
            font-size: 13px;
        }

        /* FOOTER */

        .footer {
            text-align: center;
            padding: 24px 10px;
            border-top: 1px solid #e2e8f0;
            color: #64748b;
            font-size: 12px;
        }

        /* MOBILE */

        @media(max-width: 800px) {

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

            .summary-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .summary-card {
                padding: 16px;
            }

            .summary-card strong {
                font-size: 23px;
            }

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .filter-card {
                padding: 18px;
            }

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

    <!-- PAGE HEADING -->

    <section class="heading">

        <h1>My Enrolled Courses</h1>

        <p>
            Welcome, <?php echo e($student["full_name"]); ?>.
            Here you can view the courses registered under your Student ID.
        </p>

    </section>


    <?php if ($error !== ""): ?>

        <div class="message">
            <?php echo e($error); ?>
        </div>

    <?php endif; ?>


    <!-- SUMMARY -->

    <section class="summary-grid">

        <div class="summary-card">

            <p>Total Enrolled Courses</p>

            <strong>
                <?php echo $totalCourses; ?>
            </strong>

        </div>

        <div class="summary-card">

            <p>Total Credit Hours</p>

            <strong>
                <?php echo $totalCredits; ?>
            </strong>

        </div>

    </section>


    <!-- FILTER -->

    <section class="filter-card">

        <h2>Search and Filter Courses</h2>

        <form method="GET" action="">

            <div class="filter-grid">

                <div class="form-group">

                    <label>Search Course</label>

                    <input
                        type="text"
                        name="q"
                        value="<?php echo e($search); ?>"
                        placeholder="Course code or title..."
                    >

                </div>

                <div class="form-group">

                    <label>Academic Year</label>

                    <select name="academic_year">

                        <option value="">
                            All Academic Years
                        </option>

                        <?php foreach ($enrollmentPeriods as $period): ?>

                            <?php
                            if (
                                !in_array(
                                    $period["academic_year"],
                                    array_column(
                                        $enrollmentPeriods,
                                        "academic_year"
                                    ),
                                    true
                                )
                            ) {
                                continue;
                            }
                            ?>

                        <?php endforeach; ?>

                        <?php
                        $years = array_unique(
                            array_column(
                                $enrollmentPeriods,
                                "academic_year"
                            )
                        );
                        ?>

                        <?php foreach ($years as $year): ?>

                            <option
                                value="<?php echo e($year); ?>"
                                <?php
                                echo $selectedYear === $year
                                    ? "selected"
                                    : "";
                                ?>
                            >
                                <?php echo e($year); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">

                    <label>Semester</label>

                    <select name="semester">

                        <option value="">
                            All Semesters
                        </option>

                        <?php
                        $semesters = array_unique(
                            array_column(
                                $enrollmentPeriods,
                                "semester"
                            )
                        );
                        ?>

                        <?php foreach ($semesters as $periodSemester): ?>

                            <option
                                value="<?php echo e($periodSemester); ?>"
                                <?php
                                echo $selectedSemester === $periodSemester
                                    ? "selected"
                                    : "";
                                ?>
                            >
                                <?php echo e($periodSemester); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>

            <button type="submit" class="btn">
                Search Courses
            </button>

            <a href="student_courses.php" class="clear-link">
                Clear Filters
            </a>

        </form>

    </section>


    <!-- COURSE LIST -->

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
                            <th>Department</th>
                            <th>Academic Year</th>
                            <th>Semester</th>
                            <th>Assigned Staff</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php $number = $offset + 1; ?>

                        <?php foreach ($courses as $course): ?>

                            <tr>

                                <td>
                                    <?php echo $number++; ?>
                                </td>

                                <td class="course-code">
                                    <?php echo e($course["course_code"]); ?>
                                </td>

                                <td>
                                    <?php echo e($course["course_title"]); ?>
                                </td>

                                <td>

                                    <span class="credit">
                                        <?php
                                        echo (int)$course["credit_hours"];
                                        ?> Hours
                                    </span>

                                </td>

                                <td>
                                    <?php
                                    echo e(
                                        $course["department_name"]
                                        ?? "Not assigned"
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php echo e($course["academic_year"]); ?>
                                </td>

                                <td>

                                    <span class="semester-label">
                                        <?php echo e($course["semester"]); ?>
                                    </span>

                                </td>

                                <td>
                                    <?php
                                    echo e(
                                        $course["instructors"]
                                        ?? "Not assigned"
                                    );
                                    ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">

                    <strong>No enrolled courses found.</strong>

                    <p>
                        You do not have any courses matching
                        the selected search and filters.
                    </p>

                    <p>
                        Please contact your department administrator
                        if you believe this is incorrect.
                    </p>

                </div>

            <?php endif; ?>

        </div>


        <!-- PAGINATION -->

        <?php if ($totalPages > 1): ?>

            <div class="pagination">

                <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                    <a
                        href="?q=<?php echo urlencode($search); ?>&academic_year=<?php echo urlencode($selectedYear); ?>&semester=<?php echo urlencode($selectedSemester); ?>&page=<?php echo $i; ?>"
                        class="<?php echo $page === $i ? 'current' : ''; ?>"
                    >
                        <?php echo $i; ?>
                    </a>

                <?php endfor; ?>

            </div>

        <?php endif; ?>

    </section>


    <!-- FOOTER -->

    <footer class="footer">

        © <?php echo date("Y"); ?>

        <?php echo e($institutionName); ?>.

        Student Portal.

    </footer>

</main>

</body>
</html>
<?php
require_once "config.php";

require_staff();

$staffId = (int) $_SESSION["staff_id"];

// Staff account mirkaneessuu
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

// Search
$search = trim($_GET["q"] ?? "");

// Pagination
$perPage = 10;
$page = max(1, (int)($_GET["page"] ?? 1));

// Course ramadame staff kanaaf meeqa akka ta'e lakkaa'uu
$countSql = "
    SELECT COUNT(*)
    FROM course_staff cs
    INNER JOIN courses c ON cs.course_id = c.id
    WHERE cs.staff_id = ?
";

$countParams = [$staffId];

if ($search !== "") {
    $countSql .= "
        AND (
            c.course_code LIKE ?
            OR c.course_title LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";
    $countParams[] = $keyword;
    $countParams[] = $keyword;
}

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($countParams);

$totalCourses = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int)ceil($totalCourses / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

// Courses staff kanaaf ramadaman qofa fiduu
$sql = "
    SELECT
        c.id,
        c.course_code,
        c.course_title,
        c.credit_hours,
        d.department_name,
        cs.assigned_at,
        (
            SELECT COUNT(*)
            FROM enrollments e
            WHERE e.course_id = c.id
        ) AS total_enrollments
    FROM course_staff cs
    INNER JOIN courses c
        ON cs.course_id = c.id
    LEFT JOIN departments d
        ON c.department_id = d.id
    WHERE cs.staff_id = ?
";

$params = [$staffId];

if ($search !== "") {
    $sql .= "
        AND (
            c.course_code LIKE ?
            OR c.course_title LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
}

$sql .= "
    ORDER BY c.course_code ASC
    LIMIT ? OFFSET ?
";

$stmt = $pdo->prepare($sql);

$position = 1;

foreach ($params as $param) {
    $stmt->bindValue($position, $param, PDO::PARAM_STR);
    $position++;
}

$stmt->bindValue($position, $perPage, PDO::PARAM_INT);
$position++;

$stmt->bindValue($position, $offset, PDO::PARAM_INT);

$stmt->execute();

$courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Assigned Courses | CampusHub</title>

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

        .summary-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 22px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
        }

        .summary-card p {
            color: #64748b;
            font-size: 14px;
        }

        .summary-card strong {
            display: block;
            color: #0284c7;
            font-size: 28px;
            margin-top: 8px;
        }

        .search-box {
            background: white;
            padding: 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .search-box input {
            flex: 1;
            min-width: 200px;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 14px;
        }

        .search-box button {
            background: #0284c7;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
        }

        .search-box button:hover {
            background: #0369a1;
        }

        .table-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
        }

        .table-title {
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
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 15px 16px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 13px;
        }

        th {
            background: #f8fafc;
            color: #475569;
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
            background: #e0f2fe;
            color: #075985;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .pagination {
            padding: 20px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .pagination a {
            text-decoration: none;
            padding: 9px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            color: #334155;
            font-size: 13px;
        }

        .pagination a.current {
            background: #0284c7;
            color: white;
            border-color: #0284c7;
        }

        .empty {
            text-align: center;
            padding: 35px;
            color: #64748b;
            line-height: 1.7;
        }

        @media (max-width: 600px) {

            .topbar {
                padding: 17px;
            }

            .container {
                margin: 22px auto;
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
        <a href="staff_dashboard.php">Dashboard</a>
        <a href="staff_students.php">Students</a>
        <a href="attendance.php">Attendance</a>
        <a href="staff_logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <section class="heading">

        <h1>My Assigned Courses</h1>

        <p>
            Welcome, <?php echo e($staff["full_name"]); ?>.
            These are the courses assigned to your staff account by the administrator.
        </p>

    </section>

    <section class="summary-card">

        <p>Total Courses Assigned to You</p>

        <strong>
            <?php echo $totalCourses; ?>
        </strong>

    </section>

    <form method="GET" class="search-box">

        <input
            type="text"
            name="q"
            placeholder="Search by course code or course title..."
            value="<?php echo e($search); ?>"
        >

        <button type="submit">
            Search
        </button>

    </form>

    <section class="table-card">

        <div class="table-title">
            My Course List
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
                            <th>Enrolled Students</th>
                            <th>Assigned Date</th>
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
                                        <?php echo (int)$course["credit_hours"]; ?>
                                        Hours
                                    </span>
                                </td>

                                <td>
                                    <?php
                                    echo e(
                                        $course["department_name"] ?? "Not assigned"
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php echo (int)$course["total_enrollments"]; ?>
                                </td>

                                <td>
                                    <?php echo e($course["assigned_at"]); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">

                    <strong>No courses assigned yet.</strong>

                    <p>
                        Please contact your administrator to assign
                        courses to your staff account.
                    </p>

                </div>

            <?php endif; ?>

        </div>

        <?php if ($totalPages > 1): ?>

            <div class="pagination">

                <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                    <a
                        href="?q=<?php echo urlencode($search); ?>&page=<?php echo $i; ?>"
                        class="<?php echo ($page === $i) ? 'current' : ''; ?>"
                    >
                        <?php echo $i; ?>
                    </a>

                <?php endfor; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
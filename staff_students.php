<?php
require_once "config.php";

// Staff qofatu fuula kana seenuu danda'a.
require_staff();

$staffId = (int) $_SESSION["staff_id"];

// Department staff kanaa database irraa fiduu.
$stmt = $pdo->prepare("
    SELECT id, full_name, department_id, status
    FROM staff
    WHERE id = ?
");
$stmt->execute([$staffId]);
$staff = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$staff || $staff["status"] !== "Active") {
    die("Your staff account is not active.");
}

$departmentId = (int) $staff["department_id"];

// Search
$search = trim($_GET["q"] ?? "");

// Pagination
$perPage = 10;
$page = max(1, (int)($_GET["page"] ?? 1));
$offset = ($page - 1) * $perPage;

// Lakkoofsa barattootaa
$countSql = "
    SELECT COUNT(*)
    FROM students s
    WHERE s.department_id = ?
";

$countParams = [$departmentId];

if ($search !== "") {
    $countSql .= "
        AND (
            s.student_no LIKE ?
            OR s.full_name LIKE ?
            OR s.email LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";
    $countParams[] = $keyword;
    $countParams[] = $keyword;
    $countParams[] = $keyword;
}

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($countParams);

$totalStudents = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalStudents / $perPage));

// Barattoota department staff kanaa fiduu
$sql = "
    SELECT
        s.student_no,
        s.full_name,
        s.email,
        s.phone,
        s.gender,
        s.year_of_study,
        s.status,
        d.department_name
    FROM students s
    LEFT JOIN departments d
        ON s.department_id = d.id
    WHERE s.department_id = ?
";

$params = [$departmentId];

if ($search !== "") {
    $sql .= "
        AND (
            s.student_no LIKE ?
            OR s.full_name LIKE ?
            OR s.email LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

$sql .= "
    ORDER BY s.id DESC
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
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Department Students | CampusHub</title>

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
            margin-bottom: 22px;
        }

        .heading h1 {
            font-size: 27px;
            margin-bottom: 8px;
        }

        .heading p {
            color: #64748b;
            font-size: 14px;
        }

        .summary {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 22px;
            box-shadow: 0 4px 18px rgba(15, 23, 42, 0.05);
        }

        .summary strong {
            color: #0284c7;
            font-size: 23px;
            display: block;
            margin-top: 7px;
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
            min-width: 850px;
        }

        th, td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 13px;
        }

        th {
            background: #f8fafc;
            color: #475569;
        }

        .status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .active {
            background: #dcfce7;
            color: #166534;
        }

        .inactive {
            background: #fee2e2;
            color: #991b1b;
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
        }

        @media (max-width: 600px) {
            .container {
                margin: 22px auto;
            }

            .heading h1 {
                font-size: 23px;
            }

            .topbar {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<header class="topbar">

    <h2>CampusHub</h2>

    <nav>
        <a href="staff_dashboard.php">Dashboard</a>
        <a href="staff_courses.php">My Courses</a>
        <a href="attendance.php">Attendance</a>
        <a href="staff_logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <section class="heading">
        <h1>Department Students</h1>

        <p>
            Welcome,
            <?php echo e($staff["full_name"]); ?>.
            You can view students in your department.
        </p>
    </section>

    <section class="summary">
        Students in your department
        <strong><?php echo $totalStudents; ?></strong>
    </section>

    <form method="GET" class="search-box">

        <input
            type="text"
            name="q"
            placeholder="Search by student number, name or email..."
            value="<?php echo e($search); ?>"
        >

        <button type="submit">Search</button>

    </form>

    <section class="table-card">

        <div class="table-title">
            Students List
        </div>

        <div class="table-wrapper">

            <?php if (count($students) > 0): ?>

                <table>

                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Gender</th>
                            <th>Year</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php $number = $offset + 1; ?>

                    <?php foreach ($students as $student): ?>

                        <tr>

                            <td><?php echo $number++; ?></td>

                            <td>
                                <?php echo e($student["student_no"]); ?>
                            </td>

                            <td>
                                <?php echo e($student["full_name"]); ?>
                            </td>

                            <td>
                                <?php echo e($student["email"]); ?>
                            </td>

                            <td>
                                <?php echo e($student["phone"]); ?>
                            </td>

                            <td>
                                <?php echo e($student["gender"]); ?>
                            </td>

                            <td>
                                <?php echo e($student["year_of_study"]); ?>
                            </td>

                            <td>
                                <?php if ($student["status"] === "Active"): ?>

                                    <span class="status active">
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span class="status inactive">
                                        Inactive
                                    </span>

                                <?php endif; ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    No students found in your department.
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
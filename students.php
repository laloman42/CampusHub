<?php
require_once "config.php";

// Only administrators can view student records.
require_admin();

$search = trim($_GET["search"] ?? "");
$departmentFilter = trim($_GET["department"] ?? "");
$yearFilter = trim($_GET["year"] ?? "");
$statusFilter = trim($_GET["status"] ?? "");

$page = filter_var(
    $_GET["page"] ?? 1,
    FILTER_VALIDATE_INT
);

$page = ($page && $page > 0) ? $page : 1;

$perPage = 10;
$offset = ($page - 1) * $perPage;

$conditions = [];
$params = [];

// Search by student ID, name, email or phone.
if ($search !== "") {
    $conditions[] = "(
        s.student_no LIKE :search1
        OR s.full_name LIKE :search2
        OR s.email LIKE :search3
        OR s.phone LIKE :search4
    )";

    $searchValue = "%" . $search . "%";

    $params["search1"] = $searchValue;
    $params["search2"] = $searchValue;
    $params["search3"] = $searchValue;
    $params["search4"] = $searchValue;
}

// Filter by department.
if (
    $departmentFilter !== ""
    && ctype_digit($departmentFilter)
) {
    $conditions[] = "s.department_id = :department";
    $params["department"] = (int)$departmentFilter;
}

// Filter by academic year.
if (
    $yearFilter !== ""
    && ctype_digit($yearFilter)
    && (int)$yearFilter >= 1
    && (int)$yearFilter <= 6
) {
    $conditions[] = "s.year_of_study = :year";
    $params["year"] = (int)$yearFilter;
} else {
    $yearFilter = "";
}

// Filter by student status.
if (in_array($statusFilter, ["Active", "Inactive"], true)) {
    $conditions[] = "s.status = :status";
    $params["status"] = $statusFilter;
} else {
    $statusFilter = "";
}

$whereSQL = "";

if (!empty($conditions)) {
    $whereSQL = "WHERE " . implode(" AND ", $conditions);
}

try {
    // Load departments for the filter dropdown.
    $departmentStmt = $pdo->query(
        "SELECT id, department_name
         FROM departments
         ORDER BY department_name ASC"
    );

    $departments = $departmentStmt->fetchAll();

    // Count matching student records.
    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM students AS s
         LEFT JOIN departments AS d
            ON s.department_id = d.id
         $whereSQL"
    );

    $countStmt->execute($params);

    $totalStudents = (int)$countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int)ceil($totalStudents / $perPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    // Retrieve the current page of student records.
    $sql = "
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
            d.department_code,
            d.department_name
        FROM students AS s
        LEFT JOIN departments AS d
            ON s.department_id = d.id
        $whereSQL
        ORDER BY s.id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(
            ":" . $key,
            $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }

    $stmt->bindValue(":limit", $perPage, PDO::PARAM_INT);
    $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);

    $stmt->execute();

    $students = $stmt->fetchAll();

} catch (PDOException $exception) {
    error_log(
        "Student listing failed: " . $exception->getMessage()
    );

    http_response_code(500);
    exit("Unable to load student records. Please check the database.");
}

// Preserve filters when moving between pages.
$paginationParams = [
    "search" => $search,
    "department" => $departmentFilter,
    "year" => $yearFilter,
    "status" => $statusFilter
];

$paginationParams = array_filter(
    $paginationParams,
    fn($value) => $value !== ""
);
?>


<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Students | CampusHub</title>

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
            max-width: 1200px;
            margin: auto;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 18px;
            margin-bottom: 27px;
        }

        .brand {
            margin-bottom: 8px;
            color: #38bdf8;
            font-size: 19px;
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
            line-height: 1.6;
        }

        .button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 43px;
            padding: 11px 17px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
        }

        .primary-button {
            background: #38bdf8;
            color: #061321;
        }

        .primary-button:hover {
            background: #7dd3fc;
        }

        .back-button {
            background: #263c58;
            color: #f8fafc;
        }

        .summary-card {
            margin-bottom: 22px;
            padding: 22px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        .summary-card span {
            display: block;
            margin-bottom: 6px;
            color: #9aabc0;
            font-size: 12px;
        }

        .summary-card strong {
            color: #38bdf8;
            font-size: 30px;
        }

        /* FILTER FORM */

        .filter-card {
            margin-bottom: 22px;
            padding: 23px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        .filter-card h2 {
            margin-bottom: 17px;
            font-size: 16px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 13px;
        }

        input,
        select {
            width: 100%;
            min-height: 43px;
            padding: 10px 12px;
            background: #081225;
            color: #f8fafc;
            border: 1px solid #354b68;
            border-radius: 7px;
            outline: none;
            font-size: 12px;
        }

        input:focus,
        select:focus {
            border-color: #38bdf8;
        }

        select option {
            background: #101d34;
            color: #f8fafc;
        }

        .filter-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
        }

        .filter-actions button,
        .filter-actions a {
            min-height: 40px;
            padding: 10px 17px;
            border: none;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
        }

        .search-button {
            background: #38bdf8;
            color: #061321;
        }

        .reset-button {
            background: #263c58;
            color: #f8fafc;
        }

        /* STUDENT TABLE */

        .table-card {
            overflow-x: auto;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        table {
            width: 100%;
            min-width: 1000px;
            border-collapse: collapse;
            text-align: left;
        }

        th {
            padding: 15px;
            background: #172943;
            color: #9aabc0;
            font-size: 11px;
            white-space: nowrap;
        }

        td {
            padding: 15px;
            border-top: 1px solid #263c58;
            color: #d8e2ef;
            font-size: 12px;
        }

        tr:hover td {
            background: rgba(56, 189, 248, 0.04);
        }

        .student-id {
            color: #7dd3fc;
            font-weight: bold;
        }

        .student-name {
            font-weight: bold;
        }

        .department {
            color: #a5b4fc;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 5px;
            background: rgba(52, 211, 153, 0.1);
            color: #6ee7b7;
            font-size: 10px;
            font-weight: bold;
        }

        .status-inactive {
            background: rgba(251, 146, 60, 0.1);
            color: #fdba74;
        }

        .edit-link {
            display: inline-block;
            padding: 7px 11px;
            background: #164e70;
            color: #7dd3fc;
            border-radius: 6px;
            text-decoration: none;
            font-size: 11px;
            font-weight: bold;
        }
		.deactivate-link {
    display: inline-block;
    padding: 7px 11px;
    margin-left: 5px;
    background: #451a1a;
    color: #fecaca;
    border-radius: 6px;
    text-decoration: none;
    font-size: 11px;
    font-weight: bold;
}

.deactivate-link:hover {
    background: #7f1d1d;
}

        .empty-state {
            padding: 45px 20px;
            color: #9aabc0;
            text-align: center;
            line-height: 1.8;
        }

        /* PAGINATION */

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 23px;
        }

        .pagination a,
        .pagination span {
            min-width: 37px;
            padding: 9px 12px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 6px;
            color: #d8e2ef;
            text-align: center;
            text-decoration: none;
            font-size: 12px;
        }

        .pagination .current {
            background: #38bdf8;
            color: #061321;
            border-color: #38bdf8;
            font-weight: bold;
        }

        .pagination .disabled {
            opacity: 0.4;
        }

        .result-info {
            margin-top: 15px;
            color: #9aabc0;
            text-align: center;
            font-size: 11px;
        }

        .bottom-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 22px;
        }

        @media (max-width: 850px) {
            .filter-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 550px) {
            body {
                padding: 20px 12px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            h1 {
                font-size: 23px;
            }

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .filter-card {
                padding: 17px;
            }

            .summary-card {
                padding: 17px;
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

            <h1>Student Management</h1>

            <p class="subtitle">
                View, search and manage registered students.
            </p>

        </div>

        <a href="add_student.php"
           class="button primary-button">
            + Add New Student
        </a>

    </header>


    <!-- TOTAL STUDENTS -->

    <section class="summary-card">

        <span>Matching Student Records</span>

        <strong>
            <?= (int)$totalStudents ?>
        </strong>

    </section>


    <!-- SEARCH AND FILTER -->

    <section class="filter-card">

        <h2>🔎 Search and Filter Students</h2>

        <form method="GET" action="students.php">

            <div class="filter-grid">

                <input
                    type="search"
                    name="search"
                    placeholder="Search ID, name, email or phone..."
                    maxlength="100"
                    value="<?= e($search) ?>"
                >

                <select name="department">

                    <option value="">
                        All Departments
                    </option>

                    <?php foreach ($departments as $department): ?>

                        <option
                            value="<?= (int)$department["id"] ?>"
                            <?= $departmentFilter ===
                                (string)$department["id"]
                                ? "selected"
                                : "" ?>
                        >
                            <?= e($department["department_name"]) ?>
                        </option>

                    <?php endforeach; ?>

                </select>


                <select name="year">

                    <option value="">
                        All Years
                    </option>

                    <?php for ($year = 1; $year <= 6; $year++): ?>

                        <option
                            value="<?= $year ?>"
                            <?= $yearFilter === (string)$year
                                ? "selected"
                                : "" ?>
                        >
                            Year <?= $year ?>
                        </option>

                    <?php endfor; ?>

                </select>


                <select name="status">

                    <option value="">
                        All Statuses
                    </option>

                    <option
                        value="Active"
                        <?= $statusFilter === "Active"
                            ? "selected"
                            : "" ?>
                    >
                        Active
                    </option>

                    <option
                        value="Inactive"
                        <?= $statusFilter === "Inactive"
                            ? "selected"
                            : "" ?>
                    >
                        Inactive
                    </option>

                </select>

            </div>


            <div class="filter-actions">

                <button type="submit" class="search-button">
                    Search Students
                </button>

                <a href="students.php" class="reset-button">
                    Reset Filters
                </a>

            </div>

        </form>

    </section>


    <!-- STUDENT RECORDS -->

    <section class="table-card">

        <?php if (empty($students)): ?>

            <div class="empty-state">

                <h3>No Students Found</h3>

                <p>
                    No student records match your search.
                    Try another search or register a new student.
                </p>

                <br>

                <a href="add_student.php"
                   class="button primary-button">
                    + Register Student
                </a>

            </div>

        <?php else: ?>

            <table>

                <thead>

                    <tr>
                        <th>#</th>
                        <th>Student ID</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Gender</th>
                        <th>Department</th>
                        <th>Year</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($students as $index => $student): ?>

                        <tr>

                            <td>
                                <?= $offset + $index + 1 ?>
                            </td>

                            <td>
                                <span class="student-id">
                                    <?= e($student["student_no"]) ?>
                                </span>
                            </td>

                            <td>
                                <span class="student-name">
                                    <?= e($student["full_name"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($student["email"] ?: "—") ?>
                            </td>

                            <td>
                                <?= e($student["phone"] ?: "—") ?>
                            </td>

                            <td>
                                <?= e($student["gender"]) ?>
                            </td>

                            <td>
                                <span class="department">
                                    <?= e(
                                        $student["department_name"]
                                        ?? "Not assigned"
                                    ) ?>
                                </span>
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

                            <td>
    <div style="display:flex; gap:6px; align-items:center;">

        <a
            href="edit_student.php?id=<?= (int)$student["id"] ?>"
            class="edit-link"
        >
            Edit
        </a>

        <?php if ($student["status"] === "Active"): ?>

            <a
                href="delete_student.php?id=<?= (int)$student["id"] ?>"
                class="deactivate-link"
                onclick="return confirm('Do you want to deactivate this student?');"
            >
                Deactivate
            </a>

        <?php else: ?>

            <span class="status status-inactive">
                Inactive
            </span>

        <?php endif; ?>

    </div>
</td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </section>


    <!-- PAGINATION -->

    <?php if ($totalPages > 1): ?>

        <nav class="pagination" aria-label="Student pages">

            <?php if ($page > 1): ?>

                <a href="?<?= e(http_build_query(
                    array_merge($paginationParams, ["page" => $page - 1])
                )) ?>">
                    ← Previous
                </a>

            <?php else: ?>

                <span class="disabled">← Previous</span>

            <?php endif; ?>


            <?php for (
                $pageNumber = max(1, $page - 2);
                $pageNumber <= min($totalPages, $page + 2);
                $pageNumber++
            ): ?>

                <?php if ($pageNumber === $page): ?>

                    <span class="current">
                        <?= $pageNumber ?>
                    </span>

                <?php else: ?>

                    <a href="?<?= e(http_build_query(
                        array_merge(
                            $paginationParams,
                            ["page" => $pageNumber]
                        )
                    )) ?>">
                        <?= $pageNumber ?>
                    </a>

                <?php endif; ?>

            <?php endfor; ?>


            <?php if ($page < $totalPages): ?>

                <a href="?<?= e(http_build_query(
                    array_merge($paginationParams, ["page" => $page + 1])
                )) ?>">
                    Next →
                </a>

            <?php else: ?>

                <span class="disabled">Next →</span>

            <?php endif; ?>

        </nav>

    <?php endif; ?>


    <p class="result-info">
        Showing <?= count($students) ?> of
        <?= (int)$totalStudents ?> matching students.
        Page <?= (int)$page ?> of <?= (int)$totalPages ?>.
    </p>


    <!-- BOTTOM BUTTONS -->

    <div class="bottom-actions">

        <a href="admin_dashboard.php"
           class="button back-button">
            ← Back to Dashboard
        </a>

        <a href="add_student.php"
           class="button primary-button">
            + Add Student
        </a>

    </div>

</main>

</body>
</html>
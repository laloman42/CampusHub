<?php
require_once "config.php";
require_admin();

// Search and filter values.
$search = trim($_GET["search"] ?? "");
$departmentFilter = trim($_GET["department"] ?? "");
$academicYearFilter = trim($_GET["academic_year"] ?? "");
$semesterFilter = trim($_GET["semester"] ?? "");

$allowedSemesters = [
    "Semester 1",
    "Semester 2",
    "Summer"
];

// Pagination.
$page = filter_var(
    $_GET["page"] ?? 1,
    FILTER_VALIDATE_INT
);

$page = ($page && $page > 0) ? $page : 1;

$perPage = 10;
$offset = ($page - 1) * $perPage;

// Build search conditions.
$conditions = [];
$params = [];

if ($search !== "") {
    $conditions[] = "(
        s.student_no LIKE :search1
        OR s.full_name LIKE :search2
        OR c.course_code LIKE :search3
        OR c.course_title LIKE :search4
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
    && (int)$departmentFilter > 0
) {
    $conditions[] = "s.department_id = :department";
    $params["department"] = (int)$departmentFilter;

} else {
    $departmentFilter = "";
}

// Filter by academic year.
if (
    $academicYearFilter !== ""
    && preg_match(
        '/^[0-9]{4}\/[0-9]{4}$/',
        $academicYearFilter
    )
) {
    $conditions[] = "e.academic_year = :academic_year";
    $params["academic_year"] = $academicYearFilter;

} else {
    $academicYearFilter = "";
}

// Filter by semester.
if (
    in_array($semesterFilter, $allowedSemesters, true)
) {
    $conditions[] = "e.semester = :semester";
    $params["semester"] = $semesterFilter;

} else {
    $semesterFilter = "";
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

    // Count matching enrollments.
    $countSQL = "
        SELECT COUNT(*)
        FROM enrollments AS e
        INNER JOIN students AS s
            ON e.student_id = s.id
        INNER JOIN courses AS c
            ON e.course_id = c.id
        LEFT JOIN departments AS d
            ON s.department_id = d.id
        $whereSQL
    ";

    $countStmt = $pdo->prepare($countSQL);
    $countStmt->execute($params);

    $totalEnrollments = (int)$countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int)ceil($totalEnrollments / $perPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    // Retrieve enrollment records.
    $sql = "
        SELECT
            e.id,
            e.academic_year,
            e.semester,
            e.enrolled_at,

            s.student_no,
            s.full_name AS student_name,
            s.status AS student_status,

            c.course_code,
            c.course_title,
            c.credit_hours,

            d.department_name

        FROM enrollments AS e

        INNER JOIN students AS s
            ON e.student_id = s.id

        INNER JOIN courses AS c
            ON e.course_id = c.id

        LEFT JOIN departments AS d
            ON s.department_id = d.id

        $whereSQL

        ORDER BY e.id DESC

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

    $enrollments = $stmt->fetchAll();

} catch (PDOException $exception) {

    error_log(
        "Enrollment listing failed: "
        . $exception->getMessage()
    );

    http_response_code(500);

    exit(
        "Unable to load enrollment records. "
        . "Please check the database tables."
    );
}

// Preserve filters during pagination.
$paginationParams = [
    "search" => $search,
    "department" => $departmentFilter,
    "academic_year" => $academicYearFilter,
    "semester" => $semesterFilter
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

    <title>Enrollments | CampusHub</title>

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

        /* SUMMARY */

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

        /* SEARCH */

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

        /* TABLE */

        .table-card {
            overflow-x: auto;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        table {
            width: 100%;
            min-width: 1050px;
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

        .course-code {
            display: inline-block;
            padding: 5px 8px;
            background: rgba(56, 189, 248, 0.12);
            color: #7dd3fc;
            border-radius: 5px;
            font-weight: bold;
        }

        .semester-badge {
            display: inline-block;
            padding: 5px 8px;
            background: rgba(167, 139, 250, 0.12);
            color: #c4b5fd;
            border-radius: 5px;
            font-size: 10px;
            font-weight: bold;
        }

        .status {
            display: inline-block;
            padding: 5px 8px;
            background: rgba(52, 211, 153, 0.1);
            color: #6ee7b7;
            border-radius: 5px;
            font-size: 10px;
            font-weight: bold;
        }

        .status-inactive {
            background: rgba(251, 146, 60, 0.1);
            color: #fdba74;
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

        /* RESPONSIVE */

        @media (max-width: 900px) {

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

    <!-- PAGE HEADER -->

    <header class="topbar">

        <div>

            <div class="brand">
                🎓 Campus<span>Hub</span>
            </div>

            <h1>Student Enrollments</h1>

            <p class="subtitle">
                View and monitor student course registrations.
            </p>

        </div>

        <a href="enroll_student.php"
           class="button primary-button">
            + Enroll Student
        </a>

    </header>


    <!-- SUMMARY -->

    <section class="summary-card">

        <span>Matching Enrollment Records</span>

        <strong>
            <?= (int)$totalEnrollments ?>
        </strong>

    </section>


    <!-- SEARCH AND FILTER -->

    <section class="filter-card">

        <h2>🔎 Search and Filter Enrollments</h2>

        <form method="GET" action="enrollments.php">

            <div class="filter-grid">

                <input
                    type="search"
                    name="search"
                    maxlength="100"
                    placeholder="Search student ID, name or course..."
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


                <input
                    type="text"
                    name="academic_year"
                    maxlength="9"
                    placeholder="Academic year e.g. 2025/2026"
                    pattern="[0-9]{4}/[0-9]{4}"
                    value="<?= e($academicYearFilter) ?>"
                >


                <select name="semester">

                    <option value="">
                        All Semesters
                    </option>

                    <?php foreach ($allowedSemesters as $semester): ?>

                        <option
                            value="<?= e($semester) ?>"
                            <?= $semesterFilter === $semester
                                ? "selected"
                                : "" ?>
                        >
                            <?= e($semester) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="filter-actions">

                <button
                    type="submit"
                    class="search-button"
                >
                    Search Enrollments
                </button>

                <a
                    href="enrollments.php"
                    class="reset-button"
                >
                    Reset Filters
                </a>

            </div>

        </form>

    </section>


    <!-- ENROLLMENT TABLE -->

    <section class="table-card">

        <?php if (empty($enrollments)): ?>

            <div class="empty-state">

                <h3>No Enrollment Records Found</h3>

                <p>
                    No enrollment records match your search.
                    Register a student in a course to get started.
                </p>

                <br>

                <a
                    href="enroll_student.php"
                    class="button primary-button"
                >
                    + Enroll Student
                </a>

            </div>

        <?php else: ?>

            <table>

                <thead>

                    <tr>
                        <th>#</th>
                        <th>Student ID</th>
                        <th>Student Name</th>
                        <th>Department</th>
                        <th>Course Code</th>
                        <th>Course Title</th>
                        <th>Credits</th>
                        <th>Academic Year</th>
                        <th>Semester</th>
                        <th>Student Status</th>
                        <th>Enrollment Date</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($enrollments as $index => $enrollment): ?>

                        <tr>

                            <td>
                                <?= $offset + $index + 1 ?>
                            </td>

                            <td>
                                <span class="student-id">
                                    <?= e($enrollment["student_no"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($enrollment["student_name"]) ?>
                            </td>

                            <td>
                                <?= e(
                                    $enrollment["department_name"]
                                    ?? "Not assigned"
                                ) ?>
                            </td>

                            <td>
                                <span class="course-code">
                                    <?= e($enrollment["course_code"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($enrollment["course_title"]) ?>
                            </td>

                            <td>
                                <?= (int)$enrollment["credit_hours"] ?>
                            </td>

                            <td>
                                <?= e($enrollment["academic_year"]) ?>
                            </td>

                            <td>
                                <span class="semester-badge">
                                    <?= e($enrollment["semester"]) ?>
                                </span>
                            </td>

                            <td>

                                <?php if (
                                    $enrollment["student_status"] === "Active"
                                ): ?>

                                    <span class="status">
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span class="status status-inactive">
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>
                                <?= e($enrollment["enrolled_at"]) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </section>


    <!-- PAGINATION -->

    <?php if ($totalPages > 1): ?>

        <nav class="pagination" aria-label="Enrollment pages">

            <?php if ($page > 1): ?>

                <a href="?<?= e(http_build_query(
                    array_merge(
                        $paginationParams,
                        ["page" => $page - 1]
                    )
                )) ?>">
                    ← Previous
                </a>

            <?php else: ?>

                <span class="disabled">
                    ← Previous
                </span>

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
                    array_merge(
                        $paginationParams,
                        ["page" => $page + 1]
                    )
                )) ?>">
                    Next →
                </a>

            <?php else: ?>

                <span class="disabled">
                    Next →
                </span>

            <?php endif; ?>

        </nav>

    <?php endif; ?>


    <p class="result-info">

        Showing <?= count($enrollments) ?> of
        <?= (int)$totalEnrollments ?> matching enrollment records.

        Page <?= (int)$page ?> of <?= (int)$totalPages ?>.

    </p>


    <!-- BOTTOM BUTTONS -->

    <div class="bottom-actions">

        <a
            href="admin_dashboard.php"
            class="button back-button"
        >
            ← Back to Dashboard
        </a>

        <a
            href="enroll_student.php"
            class="button primary-button"
        >
            + Enroll Student
        </a>

    </div>

</main>

</body>
</html>
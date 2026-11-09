<?php
require_once "config.php";

require_admin();

$message = "";
$messageType = "success";

// Delete a course only when it has no enrollment records.
if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["delete_course_id"])
) {
    if (!verify_csrf()) {
        $message = "Your session expired. Please refresh the page.";
        $messageType = "error";

    } else {
        $courseId = filter_var(
            $_POST["delete_course_id"],
            FILTER_VALIDATE_INT
        );

        if (!$courseId || $courseId < 1) {
            $message = "Invalid course ID.";
            $messageType = "error";

        } else {
            try {
                $pdo->beginTransaction();

                // Lock the course record while checking its enrollments.
                $lockStmt = $pdo->prepare(
                    "SELECT id
                     FROM courses
                     WHERE id = ?
                     FOR UPDATE"
                );

                $lockStmt->execute([$courseId]);
                $courseExists = $lockStmt->fetchColumn();

                if (!$courseExists) {
                    $pdo->rollBack();

                    $message = "Course not found.";
                    $messageType = "error";

                } else {
                    $enrollmentStmt = $pdo->prepare(
                        "SELECT COUNT(*)
                         FROM enrollments
                         WHERE course_id = ?"
                    );

                    $enrollmentStmt->execute([$courseId]);

                    $enrollmentCount =
                        (int)$enrollmentStmt->fetchColumn();

                    if ($enrollmentCount > 0) {
                        $pdo->rollBack();

                        $message =
                            "This course has student enrollment records. "
                            . "It cannot be deleted.";

                        $messageType = "error";

                    } else {
                        $deleteStmt = $pdo->prepare(
                            "DELETE FROM courses WHERE id = ?"
                        );

                        $deleteStmt->execute([$courseId]);

                        $pdo->commit();

                        $message = "Course deleted successfully.";
                        $messageType = "success";
                    }
                }

            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    "Course deletion failed: "
                    . $exception->getMessage()
                );

                $message =
                    "Unable to delete this course. Please try again.";

                $messageType = "error";
            }
        }
    }
}

// Search and filter values.
$search = trim($_GET["search"] ?? "");
$departmentFilter = trim($_GET["department"] ?? "");

$page = filter_var(
    $_GET["page"] ?? 1,
    FILTER_VALIDATE_INT
);

$page = ($page && $page > 0) ? $page : 1;

$perPage = 10;
$offset = ($page - 1) * $perPage;

$conditions = [];
$params = [];

// Search by course code or course title.
if ($search !== "") {
    $conditions[] = "(
        c.course_code LIKE :search1
        OR c.course_title LIKE :search2
    )";

    $searchValue = "%" . $search . "%";

    $params["search1"] = $searchValue;
    $params["search2"] = $searchValue;
}

// Filter by department.
if (
    $departmentFilter !== ""
    && ctype_digit($departmentFilter)
) {
    $conditions[] = "c.department_id = :department";
    $params["department"] = (int)$departmentFilter;
} else {
    $departmentFilter = "";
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

    // Count courses matching the filters.
    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM courses AS c
         LEFT JOIN departments AS d
            ON c.department_id = d.id
         $whereSQL"
    );

    $countStmt->execute($params);

    $totalCourses = (int)$countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int)ceil($totalCourses / $perPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    // Load course records and enrollment counts.
    $sql = "
        SELECT
            c.id,
            c.course_code,
            c.course_title,
            c.credit_hours,
            c.created_at,
            d.department_code,
            d.department_name,
            (
                SELECT COUNT(*)
                FROM enrollments AS e
                WHERE e.course_id = c.id
            ) AS enrollment_count
        FROM courses AS c
        LEFT JOIN departments AS d
            ON c.department_id = d.id
        $whereSQL
        ORDER BY c.id DESC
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

    $courses = $stmt->fetchAll();

} catch (PDOException $exception) {
    error_log(
        "Course listing failed: " . $exception->getMessage()
    );

    http_response_code(500);

    exit(
        "Unable to load courses. Please check the database tables."
    );
}

// Preserve filters when navigating between pages.
$paginationParams = [
    "search" => $search,
    "department" => $departmentFilter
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

    <title>Courses | CampusHub</title>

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

        /* SEARCH AND FILTER */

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
            grid-template-columns: 2fr 1fr;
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

        /* MESSAGES */

        .message {
            margin-bottom: 20px;
            padding: 13px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.6;
        }

        .success {
            background: #064e3b;
            border: 1px solid #047857;
            color: #a7f3d0;
        }

        .error {
            background: #451a1a;
            border: 1px solid #7f1d1d;
            color: #fecaca;
        }

        /* COURSE TABLE */

        .table-card {
            overflow-x: auto;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        table {
            width: 100%;
            min-width: 900px;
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

        .course-code {
            display: inline-block;
            padding: 6px 9px;
            background: rgba(56, 189, 248, 0.12);
            color: #7dd3fc;
            border-radius: 6px;
            font-weight: bold;
        }

        .course-title {
            font-weight: bold;
        }

        .count-badge {
            display: inline-block;
            min-width: 28px;
            padding: 5px 8px;
            background: #263c58;
            color: #f8fafc;
            border-radius: 5px;
            text-align: center;
        }

        .action-group {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .edit-link {
            display: inline-block;
            padding: 7px 10px;
            background: #164e70;
            color: #7dd3fc;
            border-radius: 6px;
            text-decoration: none;
            font-size: 11px;
        }

        .delete-button {
            padding: 7px 10px;
            background: #451a1a;
            color: #fecaca;
            border: none;
            border-radius: 6px;
            font-size: 11px;
            cursor: pointer;
        }

        .delete-button:hover {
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

        @media (max-width: 650px) {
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
            <div class="brand">🎓 Campus<span>Hub</span></div>

            <h1>Course Management</h1>

            <p class="subtitle">
                View, search and manage academic courses.
            </p>
        </div>

        <a href="add_course.php"
           class="button primary-button">
            + Add New Course
        </a>

    </header>


    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div class="message <?= e($messageType) ?>" role="status">
            <?= e($message) ?>
        </div>

    <?php endif; ?>


    <!-- TOTAL COURSES -->

    <section class="summary-card">

        <span>Matching Course Records</span>

        <strong><?= (int)$totalCourses ?></strong>

    </section>


    <!-- SEARCH AND FILTER -->

    <section class="filter-card">

        <h2>🔎 Search and Filter Courses</h2>

        <form method="GET" action="courses.php">

            <div class="filter-grid">

                <input
                    type="search"
                    name="search"
                    maxlength="100"
                    placeholder="Search course code or course title..."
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

            </div>

            <div class="filter-actions">

                <button type="submit" class="search-button">
                    Search Courses
                </button>

                <a href="courses.php" class="reset-button">
                    Reset Filters
                </a>

            </div>

        </form>

    </section>


    <!-- COURSES TABLE -->

    <section class="table-card">

        <?php if (empty($courses)): ?>

            <div class="empty-state">

                <h3>No Courses Found</h3>

                <p>
                    No courses match your search.
                    Add a new course to get started.
                </p>

                <br>

                <a href="add_course.php"
                   class="button primary-button">
                    + Add Course
                </a>

            </div>

        <?php else: ?>

            <table>

                <thead>
                    <tr>
                        <th>#</th>
                        <th>Course Code</th>
                        <th>Course Title</th>
                        <th>Department</th>
                        <th>Credit Hours</th>
                        <th>Enrollments</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($courses as $index => $course): ?>

                        <tr>

                            <td>
                                <?= $offset + $index + 1 ?>
                            </td>

                            <td>
                                <span class="course-code">
                                    <?= e($course["course_code"]) ?>
                                </span>
                            </td>

                            <td>
                                <span class="course-title">
                                    <?= e($course["course_title"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e(
                                    $course["department_name"]
                                    ?? "Not assigned"
                                ) ?>
                            </td>

                            <td>
                                <?= (int)$course["credit_hours"] ?>
                            </td>

                            <td>
                                <span class="count-badge">
                                    <?= (int)$course["enrollment_count"] ?>
                                </span>
                            </td>

                            <td>

                                <div class="action-group">

                                    <a
                                        href="edit_course.php?id=<?= (int)$course["id"] ?>"
                                        class="edit-link"
                                    >
                                        Edit
                                    </a>

                                    <?php if ((int)$course["enrollment_count"] === 0): ?>

                                      <a
    href="delete_course.php?id=<?= (int)$course["id"] ?>"
    class="delete-button"
    style="text-decoration:none;"
>
    Delete
</a>

                                    <?php else: ?>

                                        <span class="count-badge"
                                              title="This course has enrollment records">
                                            In use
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

        <nav class="pagination" aria-label="Course pages">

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
                    array_merge(
                        $paginationParams,
                        ["page" => $page + 1]
                    )
                )) ?>">
                    Next →
                </a>

            <?php else: ?>

                <span class="disabled">Next →</span>

            <?php endif; ?>

        </nav>

    <?php endif; ?>


    <p class="result-info">
        Showing <?= count($courses) ?> of
        <?= (int)$totalCourses ?> matching courses.
        Page <?= (int)$page ?> of <?= (int)$totalPages ?>.
    </p>


    <!-- BOTTOM ACTIONS -->

    <div class="bottom-actions">

        <a href="admin_dashboard.php"
           class="button back-button">
            ← Back to Dashboard
        </a>

        <a href="add_course.php"
           class="button primary-button">
            + Add Course
        </a>

    </div>

</main>

</body>
</html>
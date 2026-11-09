<?php
require_once "config.php";
require_admin();

$message = $_SESSION["flash_message"] ?? "";
$messageType = $_SESSION["flash_type"] ?? "success";

unset($_SESSION["flash_message"], $_SESSION["flash_type"]);

// Deactivate staff without deleting their records.
if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["deactivate_staff_id"])
) {
    if (!verify_csrf()) {
        $message = "Your session expired. Refresh the page and try again.";
        $messageType = "error";
    } else {
        $staffId = filter_var(
            $_POST["deactivate_staff_id"],
            FILTER_VALIDATE_INT
        );

        if (!$staffId || $staffId < 1) {
            $message = "Invalid staff ID.";
            $messageType = "error";
        } else {
            try {
                $stmt = $pdo->prepare(
                    "UPDATE staff
                     SET status = 'Inactive'
                     WHERE id = ? AND status = 'Active'"
                );

                $stmt->execute([$staffId]);

                $_SESSION["flash_message"] =
                    $stmt->rowCount() > 0
                    ? "Staff member deactivated successfully."
                    : "Staff member was not found or is already inactive.";

                $_SESSION["flash_type"] =
                    $stmt->rowCount() > 0 ? "success" : "error";

                header("Location: staff.php");
                exit;

            } catch (PDOException $exception) {
                error_log(
                    "Staff deactivation failed: "
                    . $exception->getMessage()
                );

                $message = "Unable to deactivate this staff member.";
                $messageType = "error";
            }
        }
    }
}

// Search and filters.
$search = trim($_GET["search"] ?? "");
$departmentFilter = trim($_GET["department"] ?? "");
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

if ($search !== "") {
    $conditions[] = "(
        s.staff_no LIKE :search1
        OR s.full_name LIKE :search2
        OR s.email LIKE :search3
        OR s.phone LIKE :search4
    )";

    $value = "%" . $search . "%";

    $params["search1"] = $value;
    $params["search2"] = $value;
    $params["search3"] = $value;
    $params["search4"] = $value;
}

if (
    $departmentFilter !== ""
    && ctype_digit($departmentFilter)
) {
    $conditions[] = "s.department_id = :department";
    $params["department"] = (int)$departmentFilter;
} else {
    $departmentFilter = "";
}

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
    // Department dropdown.
    $departmentStmt = $pdo->query(
        "SELECT id, department_name
         FROM departments
         ORDER BY department_name ASC"
    );

    $departments = $departmentStmt->fetchAll();

    // Count matching staff.
    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM staff AS s
         $whereSQL"
    );

    $countStmt->execute($params);

    $totalStaff = (int)$countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int)ceil($totalStaff / $perPage)
    );

    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    // Retrieve staff for the current page.
    $sql = "
        SELECT
            s.id,
            s.staff_no,
            s.full_name,
            s.email,
            s.phone,
            s.status,
            s.created_at,
            d.department_name
        FROM staff AS s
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
    $staffMembers = $stmt->fetchAll();

} catch (PDOException $exception) {
    error_log("Staff listing failed: " . $exception->getMessage());

    http_response_code(500);
    exit("Unable to load staff records. Please check the database.");
}

$paginationParams = [
    "search" => $search,
    "department" => $departmentFilter,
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Staff Management | CampusHub</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 30px 15px;
            font-family: Arial, sans-serif;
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
            align-items: center;
            justify-content: space-between;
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

        .back-button {
            background: #263c58;
            color: #f8fafc;
        }

        .summary-card,
        .filter-card,
        .table-card {
            margin-bottom: 22px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        .summary-card {
            padding: 22px;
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

        .filter-card {
            padding: 23px;
        }

        .filter-card h2 {
            margin-bottom: 17px;
            font-size: 16px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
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

        .message {
            margin-bottom: 20px;
            padding: 13px;
            border-radius: 8px;
            font-size: 13px;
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

        .table-card {
            overflow-x: auto;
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

        .staff-id {
            color: #7dd3fc;
            font-weight: bold;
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

        .deactivate-button {
            padding: 7px 10px;
            background: #451a1a;
            color: #fecaca;
            border: none;
            border-radius: 6px;
            font-size: 11px;
            cursor: pointer;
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

        .action-group {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .empty-state {
            padding: 45px 20px;
            color: #9aabc0;
            text-align: center;
            line-height: 1.8;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 22px;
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

        @media (max-width: 800px) {
            .filter-grid {
                grid-template-columns: 1fr 1fr;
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

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .filter-card {
                padding: 17px;
            }

            h1 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<main class="container">

    <header class="topbar">
        <div>
            <div class="brand">🎓 Campus<span>Hub</span></div>
            <h1>Staff Management</h1>
            <p class="subtitle">
                Search, view and manage registered campus staff.
            </p>
        </div>

        <a href="add_staff.php" class="button primary-button">
            + Add New Staff
        </a>
    </header>

    <?php if ($message !== ""): ?>
        <div class="message <?= e($messageType) ?>" role="status">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <section class="summary-card">
        <span>Matching Staff Records</span>
        <strong><?= (int)$totalStaff ?></strong>
    </section>

    <section class="filter-card">
        <h2>🔎 Search and Filter Staff</h2>

        <form method="GET" action="staff.php">
            <div class="filter-grid">

                <input
                    type="search"
                    name="search"
                    maxlength="100"
                    placeholder="Search staff ID, name, email or phone..."
                    value="<?= e($search) ?>"
                >

                <select name="department">
                    <option value="">All Departments</option>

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

                <select name="status">
                    <option value="">All Statuses</option>

                    <option
                        value="Active"
                        <?= $statusFilter === "Active" ? "selected" : "" ?>
                    >
                        Active
                    </option>

                    <option
                        value="Inactive"
                        <?= $statusFilter === "Inactive" ? "selected" : "" ?>
                    >
                        Inactive
                    </option>
                </select>

            </div>

            <div class="filter-actions">
                <button type="submit" class="search-button">
                    Search Staff
                </button>

                <a href="staff.php" class="reset-button">
                    Reset Filters
                </a>
            </div>
        </form>
    </section>

    <section class="table-card">

        <?php if (empty($staffMembers)): ?>

            <div class="empty-state">
                <h3>No Staff Found</h3>
                <p>
                    No staff records match your search.
                    Register a new staff member to get started.
                </p>
            </div>

        <?php else: ?>

            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Staff ID</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Department</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($staffMembers as $index => $staff): ?>
                        <tr>
                            <td>
                                <?= $offset + $index + 1 ?>
                            </td>

                            <td>
                                <span class="staff-id">
                                    <?= e($staff["staff_no"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($staff["full_name"]) ?>
                            </td>

                            <td>
                                <?= e($staff["email"] ?: "—") ?>
                            </td>

                            <td>
                                <?= e($staff["phone"] ?: "—") ?>
                            </td>

                            <td>
                                <?= e(
                                    $staff["department_name"]
                                    ?? "Not assigned"
                                ) ?>
                            </td>

                            <td>
                                <?php if ($staff["status"] === "Active"): ?>
                                    <span class="status">Active</span>
                                <?php else: ?>
                                    <span class="status status-inactive">
                                        Inactive
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="action-group">

                                    <a
                                        href="edit_staff.php?id=<?= (int)$staff["id"] ?>"
                                        class="edit-link"
                                    >
                                        Edit
                                    </a>

                                    <?php if ($staff["status"] === "Active"): ?>

                                        <form
                                            method="POST"
                                            action="staff.php"
                                            onsubmit="return confirm('Deactivate this staff member?');"
                                        >
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e(csrf_token()) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="deactivate_staff_id"
                                                value="<?= (int)$staff["id"] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="deactivate-button"
                                            >
                                                Deactivate
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php endif; ?>

    </section>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Staff pages">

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
                    <span class="current"><?= $pageNumber ?></span>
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
        Showing <?= count($staffMembers) ?> of
        <?= (int)$totalStaff ?> matching staff records.
        Page <?= (int)$page ?> of <?= (int)$totalPages ?>.
    </p>

    <div class="bottom-actions">
        <a href="admin_dashboard.php" class="button back-button">
            ← Back to Dashboard
        </a>

        <a href="add_staff.php" class="button primary-button">
            + Add Staff
        </a>
    </div>

</main>

</body>
</html>
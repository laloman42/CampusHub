<?php
require_once "config.php";

// Only administrators can manage departments.
require_admin();

$message = "";
$messageType = "error";

// Delete department securely using POST.
if ($_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["delete_department_id"])) {

    if (!verify_csrf()) {
        $message = "Your session expired. Please refresh the page.";
    } else {
        $departmentId = filter_var(
            $_POST["delete_department_id"],
            FILTER_VALIDATE_INT
        );

        if (!$departmentId || $departmentId < 1) {
            $message = "Invalid department ID.";
        } else {
            try {
                // Do not delete a department that is in use.
                $check = $pdo->prepare(
                    "SELECT
                        (SELECT COUNT(*) FROM students
                         WHERE department_id = ?) AS students_count,
                        (SELECT COUNT(*) FROM staff
                         WHERE department_id = ?) AS staff_count,
                        (SELECT COUNT(*) FROM courses
                         WHERE department_id = ?) AS courses_count"
                );

                $check->execute([
                    $departmentId,
                    $departmentId,
                    $departmentId
                ]);

                $usage = $check->fetch();

                if (!$usage) {
                    $message = "Unable to check department usage.";
                } elseif (
                    (int)$usage["students_count"] > 0 ||
                    (int)$usage["staff_count"] > 0 ||
                    (int)$usage["courses_count"] > 0
                ) {
                    $message =
                        "This department is being used by students, staff, "
                        . "or courses. Move those records to another "
                        . "department before deleting it.";
                } else {
                    $delete = $pdo->prepare(
                        "DELETE FROM departments WHERE id = ?"
                    );

                    $delete->execute([$departmentId]);

                    if ($delete->rowCount() > 0) {
                        $message = "Department deleted successfully.";
                        $messageType = "success";
                    } else {
                        $message = "Department not found.";
                    }
                }

            } catch (PDOException $exception) {
                error_log(
                    "Department deletion failed: "
                    . $exception->getMessage()
                );

                $message = "Unable to delete this department.";
            }
        }
    }
}

// Get all departments with their record counts.
try {
    $stmt = $pdo->query(
        "SELECT
            d.id,
            d.department_code,
            d.department_name,
            d.created_at,
            COUNT(DISTINCT s.id) AS students_count,
            COUNT(DISTINCT st.id) AS staff_count,
            COUNT(DISTINCT c.id) AS courses_count
         FROM departments AS d
         LEFT JOIN students AS s
            ON d.id = s.department_id
         LEFT JOIN staff AS st
            ON d.id = st.department_id
         LEFT JOIN courses AS c
            ON d.id = c.department_id
         GROUP BY
            d.id,
            d.department_code,
            d.department_name,
            d.created_at
         ORDER BY d.department_name ASC"
    );

    $departments = $stmt->fetchAll();

} catch (PDOException $exception) {
    error_log(
        "Department listing failed: "
        . $exception->getMessage()
    );

    http_response_code(500);
    exit("Unable to load departments. Please check the database tables.");
}

$totalDepartments = count($departments);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Departments | CampusHub</title>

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
            max-width: 1150px;
            margin: auto;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 28px;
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
            gap: 7px;
            min-height: 43px;
            padding: 11px 17px;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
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
            padding: 23px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        .summary-card span {
            display: block;
            margin-bottom: 7px;
            color: #9aabc0;
            font-size: 12px;
        }

        .summary-card strong {
            color: #38bdf8;
            font-size: 30px;
        }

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

        .table-box {
            overflow-x: auto;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 12px;
        }

        table {
            width: 100%;
            min-width: 850px;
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

        .code-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 6px;
            background: rgba(56, 189, 248, 0.12);
            color: #7dd3fc;
            font-weight: bold;
        }

        .count-badge {
            display: inline-block;
            min-width: 27px;
            padding: 5px 8px;
            border-radius: 5px;
            background: #263c58;
            color: #f8fafc;
            text-align: center;
        }

        .action-group {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .edit-button {
            padding: 7px 10px;
            background: #164e70;
            color: #7dd3fc;
            border-radius: 6px;
            font-size: 11px;
            text-decoration: none;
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

        .empty-state {
            padding: 45px 20px;
            color: #9aabc0;
            text-align: center;
            line-height: 1.8;
        }

        .bottom-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 22px;
        }

        @media (max-width: 600px) {
            body {
                padding: 20px 12px;
            }

            h1 {
                font-size: 23px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .summary-card {
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<main class="container">

    <header class="topbar">

        <div>
            <div class="brand">🎓 Campus<span>Hub</span></div>

            <h1>Department Management</h1>

            <p class="subtitle">
                View and manage academic departments.
            </p>
        </div>

        <a href="add_department.php"
           class="button primary-button">
            + Add Department
        </a>

    </header>


    <?php if ($message !== ""): ?>

        <div class="message <?= e($messageType) ?>" role="status">
            <?= e($message) ?>
        </div>

    <?php endif; ?>


    <section class="summary-card">

        <span>Total Registered Departments</span>

        <strong>
            <?= (int)$totalDepartments ?>
        </strong>

    </section>


    <section class="table-box">

        <?php if (empty($departments)): ?>

            <div class="empty-state">
                <h3>No Departments Found</h3>

                <p>
                    Add your first academic department
                    using the button above.
                </p>
            </div>

        <?php else: ?>

            <table>

                <thead>
                    <tr>
                        <th>#</th>
                        <th>Department Code</th>
                        <th>Department Name</th>
                        <th>Students</th>
                        <th>Staff</th>
                        <th>Courses</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($departments as $index => $department): ?>

                        <tr>

                            <td>
                                <?= $index + 1 ?>
                            </td>

                            <td>
                                <span class="code-badge">
                                    <?= e($department["department_code"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($department["department_name"]) ?>
                            </td>

                            <td>
                                <span class="count-badge">
                                    <?= (int)$department["students_count"] ?>
                                </span>
                            </td>

                            <td>
                                <span class="count-badge">
                                    <?= (int)$department["staff_count"] ?>
                                </span>
                            </td>

                            <td>
                                <span class="count-badge">
                                    <?= (int)$department["courses_count"] ?>
                                </span>
                            </td>

                            <td>

                                <div class="action-group">

                                    <a
                                        href="edit_department.php?id=<?= (int)$department["id"] ?>"
                                        class="edit-button"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        action="departments.php"
                                        onsubmit="return confirm('Are you sure you want to delete this department?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e(csrf_token()) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="delete_department_id"
                                            value="<?= (int)$department["id"] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="delete-button"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </section>


    <div class="bottom-actions">

        <a href="admin_dashboard.php"
           class="button back-button">
            ← Back to Dashboard
        </a>

        <a href="add_department.php"
           class="button primary-button">
            + Add Another Department
        </a>

    </div>

</main>

</body>
</html>
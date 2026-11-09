<?php
require_once "config.php";

require_admin();

$success = "";
$error = "";

// Ergaa milkaa'inaa
if (isset($_GET["success"])) {
    if ($_GET["success"] === "assigned") {
        $success = "Course successfully assigned to staff.";
    } elseif ($_GET["success"] === "removed") {
        $success = "Course assignment successfully removed.";
    }
}

// Form submit
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $action = $_POST["action"] ?? "";

    // COURSE RAMADUU
    if ($action === "assign") {

        $courseId = (int)($_POST["course_id"] ?? 0);
        $staffId = (int)($_POST["staff_id"] ?? 0);

        if ($courseId <= 0 || $staffId <= 0) {
            $error = "Please select a course and staff member.";

        } else {

            // Course department fiduu
            $courseStmt = $pdo->prepare("
                SELECT id, department_id
                FROM courses
                WHERE id = ?
            ");
            $courseStmt->execute([$courseId]);
            $course = $courseStmt->fetch(PDO::FETCH_ASSOC);

            // Staff department fiduu
            $staffStmt = $pdo->prepare("
                SELECT id, department_id, status
                FROM staff
                WHERE id = ?
            ");
            $staffStmt->execute([$staffId]);
            $staff = $staffStmt->fetch(PDO::FETCH_ASSOC);

            if (!$course) {
                $error = "Selected course was not found.";

            } elseif (!$staff) {
                $error = "Selected staff member was not found.";

            } elseif ($staff["status"] !== "Active") {
                $error = "You can only assign courses to active staff.";

            } elseif (
                (int)$course["department_id"] !==
                (int)$staff["department_id"]
            ) {
                $error = "Course and staff must belong to the same department.";

            } else {

                try {
                    $insert = $pdo->prepare("
                        INSERT INTO course_staff
                            (course_id, staff_id)
                        VALUES (?, ?)
                    ");

                    $insert->execute([$courseId, $staffId]);

                    header("Location: assign_course.php?success=assigned");
                    exit;

                } catch (PDOException $e) {

                    if ($e->getCode() === "23000") {
                        $error = "This course is already assigned to this staff member.";
                    } else {
                        $error = "Unable to assign course. Please check your database.";
                    }
                }
            }
        }
    }

    // RAMADDII HAQUU
    elseif ($action === "remove") {

        $assignmentId = (int)($_POST["assignment_id"] ?? 0);

        if ($assignmentId > 0) {

            $delete = $pdo->prepare("
                DELETE FROM course_staff
                WHERE id = ?
            ");

            $delete->execute([$assignmentId]);

            header("Location: assign_course.php?success=removed");
            exit;

        } else {
            $error = "Invalid assignment.";
        }
    }
}

// Active staff list
$staffStmt = $pdo->query("
    SELECT
        s.id,
        s.staff_no,
        s.full_name,
        d.department_name
    FROM staff s
    LEFT JOIN departments d
        ON s.department_id = d.id
    WHERE s.status = 'Active'
    ORDER BY s.full_name ASC
");

$staffList = $staffStmt->fetchAll(PDO::FETCH_ASSOC);

// Course list
$courseStmt = $pdo->query("
    SELECT
        c.id,
        c.course_code,
        c.course_title,
        d.department_name
    FROM courses c
    LEFT JOIN departments d
        ON c.department_id = d.id
    ORDER BY c.course_code ASC
");

$courses = $courseStmt->fetchAll(PDO::FETCH_ASSOC);

// Ramaddiiwwan duraan jiran
$assignmentStmt = $pdo->query("
    SELECT
        cs.id AS assignment_id,
        cs.assigned_at,
        c.course_code,
        c.course_title,
        s.staff_no,
        s.full_name,
        d.department_name
    FROM course_staff cs
    INNER JOIN courses c
        ON cs.course_id = c.id
    INNER JOIN staff s
        ON cs.staff_id = s.id
    LEFT JOIN departments d
        ON c.department_id = d.id
    ORDER BY cs.assigned_at DESC
");

$assignments = $assignmentStmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Assign Courses | CampusHub</title>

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
            gap: 15px;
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
            max-width: 1150px;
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
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .form-group select {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: white;
            font-size: 14px;
        }

        .form-group select:focus {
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

        .remove-btn {
            background: #dc2626;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
        }

        .remove-btn:hover {
            background: #b91c1c;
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
            min-width: 750px;
        }

        th, td {
            padding: 14px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            font-size: 13px;
        }

        th {
            background: #f8fafc;
            color: #475569;
        }

        .empty {
            padding: 25px;
            text-align: center;
            color: #64748b;
        }

        .info {
            color: #64748b;
            font-size: 13px;
            margin-top: 15px;
            line-height: 1.6;
        }

        @media (max-width: 600px) {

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
        <a href="admin_dashboard.php">Dashboard</a>
        <a href="students.php">Students</a>
        <a href="staff.php">Staff</a>
        <a href="courses.php">Courses</a>
        <a href="reports.php">Reports</a>
        <a href="admin_logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <section class="heading">

        <h1>Course Assignment</h1>

        <p>
            Assign courses to staff members in their departments.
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

    <section class="card">

        <h2>Assign Course to Staff</h2>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e(csrf_token()); ?>"
            >

            <input
                type="hidden"
                name="action"
                value="assign"
            >

            <div class="form-group">

                <label>Select Course</label>

                <select name="course_id" required>

                    <option value="">-- Choose Course --</option>

                    <?php foreach ($courses as $course): ?>

                        <option value="<?php echo (int)$course["id"]; ?>">

                            <?php
                            echo e(
                                $course["course_code"] .
                                " - " .
                                $course["course_title"] .
                                " (" .
                                ($course["department_name"] ?? "No department") .
                                ")"
                            );
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label>Select Staff Member</label>

                <select name="staff_id" required>

                    <option value="">-- Choose Staff --</option>

                    <?php foreach ($staffList as $member): ?>

                        <option value="<?php echo (int)$member["id"]; ?>">

                            <?php
                            echo e(
                                $member["staff_no"] .
                                " - " .
                                $member["full_name"] .
                                " (" .
                                ($member["department_name"] ?? "No department") .
                                ")"
                            );
                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <button type="submit" class="btn">
                Assign Course
            </button>

        </form>

        <p class="info">
            Note: Course and staff must belong to the same department.
            Only active staff members can receive course assignments.
        </p>

    </section>

    <section class="card">

        <h2>Current Course Assignments</h2>

        <div class="table-wrapper">

            <?php if (count($assignments) > 0): ?>

                <table>

                    <thead>

                        <tr>
                            <th>No.</th>
                            <th>Course Code</th>
                            <th>Course Title</th>
                            <th>Staff ID</th>
                            <th>Staff Name</th>
                            <th>Department</th>
                            <th>Assigned Date</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php $number = 1; ?>

                        <?php foreach ($assignments as $assignment): ?>

                            <tr>

                                <td><?php echo $number++; ?></td>

                                <td>
                                    <?php echo e($assignment["course_code"]); ?>
                                </td>

                                <td>
                                    <?php echo e($assignment["course_title"]); ?>
                                </td>

                                <td>
                                    <?php echo e($assignment["staff_no"]); ?>
                                </td>

                                <td>
                                    <?php echo e($assignment["full_name"]); ?>
                                </td>

                                <td>
                                    <?php echo e($assignment["department_name"] ?? "Not assigned"); ?>
                                </td>

                                <td>
                                    <?php echo e($assignment["assigned_at"]); ?>
                                </td>

                                <td>

                                    <form
                                        method="POST"
                                        action=""
                                        onsubmit="return confirm('Are you sure you want to remove this assignment?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo e(csrf_token()); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="remove"
                                        >

                                        <input
                                            type="hidden"
                                            name="assignment_id"
                                            value="<?php echo (int)$assignment["assignment_id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="remove-btn"
                                        >
                                            Remove
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    No course assignments have been created yet.
                </div>

            <?php endif; ?>

        </div>

    </section>

</main>

</body>
</html>
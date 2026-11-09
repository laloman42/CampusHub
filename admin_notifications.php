<?php
require_once "config.php";

require_admin();

$adminId = (int) $_SESSION["admin_id"];

$error = "";
$success = "";

// Success message
if (isset($_GET["sent"]) && $_GET["sent"] === "1") {
    $success = "Notification sent successfully.";
}
if (
    isset($_GET["deleted"]) &&
    $_GET["deleted"] === "1"
) {
    $success = "Notification deleted successfully.";
}

if (
    isset($_GET["delete_blocked"]) &&
    $_GET["delete_blocked"] === "1"
) {
    $error = "Cannot delete. All recipients must read the notification first.";
}

// Notification deletion success
if (isset($_GET["deleted"]) && $_GET["deleted"] === "1") {
    $success = "Notification deleted successfully.";
}
// Keep submitted values
$title = "";
$message = "";
$targetStudentId = "";

// Process notification form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $title = trim($_POST["title"] ?? "");
    $message = trim($_POST["message"] ?? "");
    $targetStudentId = trim($_POST["target_student_id"] ?? "");

    if ($title === "") {

        $error = "Notification title is required.";

    } elseif (strlen($title) > 150) {

        $error = "Notification title must not exceed 150 characters.";

    } elseif ($message === "") {

        $error = "Notification message is required.";

    } elseif (strlen($message) > 5000) {

        $error = "Notification message is too long.";

    } else {

        // Blank means send to all students
        $targetId = null;

        if ($targetStudentId !== "") {

            if (!ctype_digit($targetStudentId) || (int)$targetStudentId <= 0) {

                $error = "Please select a valid student.";

            } else {

                $targetId = (int)$targetStudentId;

                // Check active student
                $studentCheck = $pdo->prepare("
                    SELECT id
                    FROM students
                    WHERE id = ?
                      AND status = 'Active'
                    LIMIT 1
                ");

                $studentCheck->execute([$targetId]);

                if (!$studentCheck->fetch()) {
                    $error = "Selected student was not found or is inactive.";
                }
            }
        }

        if ($error === "") {

            try {

                $insert = $pdo->prepare("
                    INSERT INTO notifications
                    (
                        title,
                        message,
                        target_student_id,
                        created_by_admin_id
                    )
                    VALUES (?, ?, ?, ?)
                ");

                $insert->execute([
                    $title,
                    $message,
                    $targetId,
                    $adminId
                ]);

                header("Location: admin_notifications.php?sent=1");
                exit;

            } catch (PDOException $e) {

                error_log(
                    "Notification creation error: " .
                    $e->getMessage()
                );

                $error = "Unable to send notification. Please check your database.";
            }
        }
    }
}

// Active students
$studentStmt = $pdo->query("
    SELECT id, student_no, full_name
    FROM students
    WHERE status = 'Active'
    ORDER BY full_name ASC
");

$students = $studentStmt->fetchAll(PDO::FETCH_ASSOC);

// Existing notifications with read statistics
$notificationStmt = $pdo->query("
    SELECT
        n.id,
        n.title,
        n.message,
        n.target_student_id,
        n.created_at,

        s.student_no,
        s.full_name AS target_student,

        (
            SELECT COUNT(*)
            FROM students active_students
            WHERE active_students.status = 'Active'
              AND (
                  n.target_student_id IS NULL
                  OR active_students.id = n.target_student_id
              )
        ) AS recipient_count,

        (
            SELECT COUNT(*)
            FROM notification_reads nr
            WHERE nr.notification_id = n.id
        ) AS read_count

    FROM notifications n

    LEFT JOIN students s
        ON n.target_student_id = s.id

    ORDER BY n.id DESC
    LIMIT 50
");

$notifications = $notificationStmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Admin Notifications | CampusHub</title>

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
            font-size: 21px;
        }

        .topbar nav {
            display: flex;
            flex-wrap: wrap;
            gap: 17px;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            font-size: 13px;
        }

        .topbar a:hover {
            color: #38bdf8;
        }

        .container {
            max-width: 1100px;
            margin: 35px auto;
            padding: 0 18px;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            font-size: 27px;
            margin-bottom: 8px;
        }

        .heading p {
            color: #64748b;
            font-size: 14px;
            line-height: 1.6;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
        }

        .card h2 {
            font-size: 19px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 9px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-family: Arial, sans-serif;
            font-size: 14px;
        }

        .form-group textarea {
            min-height: 140px;
            resize: vertical;
            line-height: 1.6;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #0284c7;
        }

        .help-text {
            color: #64748b;
            font-size: 12px;
            margin-top: 7px;
            line-height: 1.5;
        }

        .btn {
            background: #0284c7;
            color: white;
            border: none;
            padding: 13px 22px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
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
            min-width: 750px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 13px;
            vertical-align: top;
        }

        th {
            background: #f8fafc;
            color: #475569;
        }

        .notification-title {
            font-weight: bold;
            color: #0369a1;
        }

        .recipient {
            display: inline-block;
            background: #e0f2fe;
            color: #075985;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .empty {
            padding: 30px;
            text-align: center;
            color: #64748b;
            font-size: 13px;
        }

        .note {
            background: #eff6ff;
            color: #1e40af;
            padding: 15px;
            border-radius: 8px;
            font-size: 13px;
            line-height: 1.6;
            margin-top: 20px;
        }

        @media(max-width: 600px) {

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
		/* NOTIFICATION TABLE COLUMN SPACING */

.table-wrapper table {
    width: 100%;
    min-width: 1050px;
    table-layout: fixed;
}

.table-wrapper th,
.table-wrapper td {
    padding: 16px 12px;
    vertical-align: middle;
}

/* Column widths */

.table-wrapper th:nth-child(1),
.table-wrapper td:nth-child(1) {
    width: 5%;
}

.table-wrapper th:nth-child(2),
.table-wrapper td:nth-child(2) {
    width: 37%;
}

.table-wrapper th:nth-child(3),
.table-wrapper td:nth-child(3) {
    width: 15%;
    text-align: center;
}

.table-wrapper th:nth-child(4),
.table-wrapper td:nth-child(4) {
    width: 8%;
    text-align: center;
    white-space: nowrap;
}

.table-wrapper th:nth-child(5),
.table-wrapper td:nth-child(5) {
    width: 8%;
    text-align: center;
    white-space: nowrap;
}

.table-wrapper th:nth-child(6),
.table-wrapper td:nth-child(6) {
    width: 14%;
    text-align: center;
}

.table-wrapper th:nth-child(7),
.table-wrapper td:nth-child(7) {
    width: 13%;
    text-align: center;
}

/* Read and Unread numbers */

.table-wrapper td:nth-child(4),
.table-wrapper td:nth-child(5) {
    font-size: 15px;
    font-weight: bold;
}

/* Better mobile display */

@media (max-width: 700px) {
    .table-wrapper {
        overflow-x: auto;
    }

    .table-wrapper table {
        min-width: 1050px;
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

        <a href="attendance.php">Attendance</a>

        <a href="reports.php">Reports</a>

        <a href="admin_logout.php">Logout</a>

    </nav>

</header>

<main class="container">

    <section class="heading">

        <h1>Notifications Management</h1>

        <p>
            Send announcements and important messages
            to students through CampusHub.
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

    <!-- SEND NOTIFICATION -->

    <section class="card">

        <h2>Send New Notification</h2>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e(csrf_token()); ?>"
            >

            <div class="form-group">

                <label for="title">
                    Notification Title
                </label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    maxlength="150"
                    value="<?php echo e($title); ?>"
                    placeholder="Example: Semester Examination Announcement"
                    required
                >

            </div>

            <div class="form-group">

                <label for="target_student_id">
                    Send Notification To
                </label>

                <select
                    id="target_student_id"
                    name="target_student_id"
                >

                    <option value="">
                        All Active Students
                    </option>

                    <?php foreach ($students as $student): ?>

                        <option
                            value="<?php echo (int)$student["id"]; ?>"
                            <?php
                            echo (
                                $targetStudentId !== "" &&
                                (int)$targetStudentId === (int)$student["id"]
                            ) ? "selected" : "";
                            ?>
                        >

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

                <p class="help-text">
                    Select one student or leave the selection empty
                    to send the notification to all active students.
                </p>

            </div>

            <div class="form-group">

                <label for="message">
                    Notification Message
                </label>

                <textarea
                    id="message"
                    name="message"
                    maxlength="5000"
                    placeholder="Write your announcement here..."
                    required
                ><?php echo e($message); ?></textarea>

            </div>

            <button type="submit" class="btn">
                Send Notification
            </button>

        </form>

        <div class="note">
            <strong>Important:</strong>
            All-student notifications are shown to active students.
            Individual notifications are shown only to the selected student.
        </div>

    </section>

    <!-- NOTIFICATION HISTORY -->

    <section class="card">

        <h2>Sent Notifications</h2>
		<div class="notification-filters">
    <input
        type="text"
        id="notificationSearch"
        placeholder="Search by title or message..."
    >

    <select id="audienceFilter">
        <option value="all">All Notifications</option>
        <option value="everyone">Sent to All Students</option>
        <option value="individual">Sent to Individual Students</option>
    </select>
</div>

        <div class="table-wrapper">

            <?php if (count($notifications) > 0): ?>

                <table>

                    <thead>

                        <tr>
                            <th>No.</th>
                            <th>Title and Message</th>
                            <th>Recipients</th>
                            <th>Read</th>
                            <th>Unread</th>
                            <th>Date Sent</th>
							<th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php $number = 1; ?>

                      <?php foreach ($notifications as $notification): ?>

    <tr
        class="notification-row"
        data-search="<?php echo e($notification['title'] . ' ' . $notification['message']); ?>"
        data-audience="<?php echo ($notification['target_student_id'] === null) ? 'everyone' : 'individual'; ?>"
    >

                                <td>
                                    <?php echo $number++; ?>
                                </td>

                                <td>

                                    <div class="notification-title">
                                        <?php echo e($notification["title"]); ?>
                                    </div>

                                    <p style="
                                        margin-top: 7px;
                                        line-height: 1.6;
                                        white-space: pre-wrap;
                                    ">
                                        <?php echo e($notification["message"]); ?>
                                    </p>

                                </td>

                                <td>

                                    <?php if ($notification["target_student_id"] === null): ?>

                                        <span class="recipient">
                                            All Students
                                        </span>

                                    <?php else: ?>

                                        <span class="recipient">
                                            <?php echo e($notification["student_no"]); ?>
                                        </span>

                                        <p style="margin-top: 5px;">
                                            <?php
                                            echo e(
                                                $notification["target_student"]
                                            );
                                            ?>
                                        </p>

                                    <?php endif; ?>

                                </td>

<td>
    <?php echo (int)$notification["read_count"]; ?>
</td>

<td>
    <?php
    echo max(
        0,
        (int)$notification["recipient_count"]
        - (int)$notification["read_count"]
    );
    ?>
</td>

                                <td>
                                    <?php echo e($notification["created_at"]); ?>
                                </td>
		<td>

    <form method="POST"
          action="delete_notification.php"
          onsubmit="return confirm('Are you sure you want to permanently delete this notification?');">

        <input
            type="hidden"
            name="id"
            value="<?= (int)$notification['id'] ?>"
        >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <button
            type="submit"
            style="
                background:#dc2626;
                color:white;
                border:none;
                padding:8px 13px;
                border-radius:6px;
                cursor:pointer;
                font-weight:bold;
            "
        >
            Delete
        </button>

    </form>

</td>
		<td>

<?php
$recipientCount = (int)$notification["recipient_count"];
$readCount = (int)$notification["read_count"];
?>

<?php if (
    $recipientCount > 0 &&
    $readCount >= $recipientCount
): ?>

   

<?php else: ?>

    <span style="color:#d97706;font-size:12px;font-weight:bold;">
        Waiting for all recipients to read
    </span>

<?php endif; ?>

</td>
		<td>

<?php
$recipientCount = (int)$notification["recipient_count"];
$readCount = (int)$notification["read_count"];
?>

<?php if (
    $recipientCount > 0 &&
    $readCount >= $recipientCount
): ?>

    <form method="POST"
          action="delete_notification.php"
          onsubmit="return confirm('Delete this notification permanently?');">

        <input type="hidden"
               name="id"
               value="<?= (int)$notification['id'] ?>">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <button type="submit"
                style="background:#dc2626;color:white;padding:8px 13px;border:0;border-radius:6px;cursor:pointer;font-weight:bold;">
            Delete
        </button>

    </form>

<?php else: ?>

    <span style="color:#d97706;font-size:12px;font-weight:bold;">
        Waiting for all recipients to read
    </span>

<?php endif; ?>

</td>

		
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <div class="empty">
                    No notifications have been sent yet.
                </div>

            <?php endif; ?>

        </div>

    </section>

</main>
<script>
const searchInput = document.getElementById("notificationSearch");
const audienceFilter = document.getElementById("audienceFilter");
const notificationRows = document.querySelectorAll(".notification-row");

function filterNotifications() {
    const searchText = searchInput.value.toLowerCase().trim();
    const audience = audienceFilter.value;

    notificationRows.forEach(row => {
        const text = row.dataset.search.toLowerCase();
        const rowAudience = row.dataset.audience;

        const matchesSearch = text.includes(searchText);
        const matchesAudience =
            audience === "all" || rowAudience === audience;

        row.style.display =
            matchesSearch && matchesAudience ? "" : "none";
    });
}

searchInput.addEventListener("input", filterNotifications);
audienceFilter.addEventListener("change", filterNotifications);
</script>
</body>
</html>
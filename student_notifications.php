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

$studentId = (int)$_SESSION["student_id"];

$error = "";
$success = "";

// Student information
$studentStmt = $pdo->prepare("
    SELECT id, student_no, full_name, status
    FROM students
    WHERE id = ?
    LIMIT 1
");

$studentStmt->execute([$studentId]);
$student = $studentStmt->fetch(PDO::FETCH_ASSOC);

// Verify student account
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

// Success message
if (isset($_GET["success"]) && $_GET["success"] === "read") {
    $success = "Notification marked as read successfully.";
}

// Mark notification as read
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $notificationId = (int)($_POST["notification_id"] ?? 0);

    if ($notificationId <= 0) {

        $error = "Invalid notification.";

    } else {

        // Student can only mark their own or general notification as read
        $check = $pdo->prepare("
            SELECT id
            FROM notifications
            WHERE id = ?
              AND (
                    target_student_id IS NULL
                    OR target_student_id = ?
              )
            LIMIT 1
        ");

        $check->execute([
            $notificationId,
            $studentId
        ]);

        if (!$check->fetch()) {

            $error = "Notification not found or access denied.";

        } else {

            try {

                $insert = $pdo->prepare("
                    INSERT IGNORE INTO notification_reads
                    (
                        notification_id,
                        student_id
                    )
                    VALUES (?, ?)
                ");

                $insert->execute([
                    $notificationId,
                    $studentId
                ]);

                header(
                    "Location: student_notifications.php?success=read"
                );
                exit;

            } catch (PDOException $e) {

                error_log(
                    "Notification read error: " . $e->getMessage()
                );

                $error = "Unable to update notification status.";
            }
        }
    }
}

// Institution name
$institutionName = get_system_setting(
    $pdo,
    "institution_name",
    "CampusHub"
);

// Fetch notifications for this student
$stmt = $pdo->prepare("
    SELECT
        n.id,
        n.title,
        n.message,
        n.created_at,
        nr.read_at,

        CASE
            WHEN nr.id IS NULL THEN 0
            ELSE 1
        END AS is_read

    FROM notifications n

    LEFT JOIN notification_reads nr
        ON nr.notification_id = n.id
       AND nr.student_id = ?

    WHERE
        n.target_student_id IS NULL
        OR n.target_student_id = ?

    ORDER BY n.created_at DESC, n.id DESC

    LIMIT 100
");

$stmt->execute([
    $studentId,
    $studentId
]);

$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count read and unread
$totalNotifications = count($notifications);
$unreadCount = 0;
$readCount = 0;

foreach ($notifications as $notification) {

    if ((int)$notification["is_read"] === 1) {
        $readCount++;
    } else {
        $unreadCount++;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        My Notifications | <?php echo e($institutionName); ?>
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
            gap: 17px;
        }

        .navigation a {
            color: #e2e8f0;
            font-size: 13px;
        }

        .navigation a:hover {
            color: #38bdf8;
        }

        .logout-link {
            background: #dc2626;
            padding: 9px 13px;
            border-radius: 7px;
            color: white !important;
        }

        /* MAIN */

        .container {
            max-width: 950px;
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
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 20px;
            border: 1px solid #e2e8f0;
            border-radius: 11px;
        }

        .summary-card p {
            color: #64748b;
            font-size: 12px;
        }

        .summary-card strong {
            display: block;
            margin-top: 9px;
            font-size: 26px;
        }

        .blue {
            color: #0284c7;
        }

        .green {
            color: #15803d;
        }

        .orange {
            color: #d97706;
        }

        /* MESSAGES */

        .message {
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        /* NOTIFICATIONS */

        .section-title {
            font-size: 19px;
            margin-bottom: 17px;
        }

        .notification-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .notification-card {
            background: white;
            border: 1px solid #e2e8f0;
            border-left: 5px solid #0284c7;
            border-radius: 11px;
            padding: 22px;
            box-shadow: 0 3px 13px rgba(15, 23, 42, 0.04);
        }

        .notification-card.read {
            border-left-color: #94a3b8;
            background: #fafcff;
        }

        .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 12px;
        }

        .notification-header h3 {
            font-size: 17px;
            line-height: 1.5;
        }

        .notification-message {
            color: #475569;
            font-size: 14px;
            line-height: 1.8;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            margin-bottom: 17px;
        }

        .notification-date {
            color: #64748b;
            font-size: 12px;
        }

        .badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .unread-badge {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .read-badge {
            background: #dcfce7;
            color: #166534;
        }

        .read-btn {
            background: #0284c7;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }

        .read-btn:hover {
            background: #0369a1;
        }

        .notification-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            border-top: 1px solid #e2e8f0;
            padding-top: 15px;
        }

        .empty {
            background: white;
            text-align: center;
            padding: 45px 20px;
            border: 1px solid #e2e8f0;
            border-radius: 11px;
            color: #64748b;
            line-height: 1.8;
        }

        .empty-icon {
            font-size: 35px;
            margin-bottom: 13px;
        }

        /* FOOTER */

        .footer {
            margin-top: 35px;
            padding: 23px 10px;
            border-top: 1px solid #e2e8f0;
            text-align: center;
            color: #64748b;
            font-size: 12px;
        }

        /* RESPONSIVE */

        @media(max-width: 650px) {

            .topbar {
                padding: 17px;
            }

            .navigation {
                gap: 12px;
            }

            .container {
                margin: 23px auto;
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
                padding: 15px;
            }

            .summary-card:last-child {
                grid-column: 1 / -1;
            }

            .notification-card {
                padding: 17px;
            }

            .notification-header h3 {
                font-size: 15px;
            }
        }

    </style>

</head>

<body>

<header class="topbar">

    <a href="student_dashboard.php" class="brand">
        Campus<span>Hub</span>
    </a>

    <nav class="navigation">

        <a href="student_dashboard.php">
            Dashboard
        </a>

        <a href="student_profile.php">
            My Profile
        </a>

        <a href="student_courses.php">
            My Courses
        </a>

        <a href="student_attendance.php">
            My Attendance
        </a>

        <a href="student_logout.php" class="logout-link">
            Logout
        </a>

    </nav>

</header>

<main class="container">

    <section class="heading">

        <h1>My Notifications 🔔</h1>

        <p>
            Hello, <?php echo e($student["full_name"]); ?>.
            Here you can view announcements and messages from
            your campus administrator.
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

    <!-- SUMMARY -->

    <section class="summary-grid">

        <div class="summary-card">

            <p>Total Notifications</p>

            <strong class="blue">
                <?php echo $totalNotifications; ?>
            </strong>

        </div>

        <div class="summary-card">

            <p>Unread Notifications</p>

            <strong class="orange">
                <?php echo $unreadCount; ?>
            </strong>

        </div>

        <div class="summary-card">

            <p>Read Notifications</p>

            <strong class="green">
                <?php echo $readCount; ?>
            </strong>

        </div>

    </section>

    <!-- NOTIFICATION LIST -->

    <h2 class="section-title">
        Recent Notifications
    </h2>

    <section class="notification-list">

        <?php if (count($notifications) > 0): ?>

            <?php foreach ($notifications as $notification): ?>

                <article class="notification-card
                    <?php
                    echo (int)$notification["is_read"] === 1
                        ? "read"
                        : "";
                    ?>"
                >

                    <div class="notification-header">

                        <h3>
                            <?php echo e($notification["title"]); ?>
                        </h3>

                        <?php if ((int)$notification["is_read"] === 1): ?>

                            <span class="badge read-badge">
                                Read
                            </span>

                        <?php else: ?>

                            <span class="badge unread-badge">
                                New
                            </span>

                        <?php endif; ?>

                    </div>

                    <div class="notification-message">
                        <?php echo e($notification["message"]); ?>
                    </div>

                    <div class="notification-footer">

                        <div class="notification-date">

                            Sent:
                            <?php echo e($notification["created_at"]); ?>

                            <?php if ($notification["read_at"] !== null): ?>

                                <br>

                                Read:
                                <?php echo e($notification["read_at"]); ?>

                            <?php endif; ?>

                        </div>

                        <?php if ((int)$notification["is_read"] === 0): ?>

                            <form method="POST" action="">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?php echo e(csrf_token()); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="notification_id"
                                    value="<?php echo (int)$notification["id"]; ?>"
                                >

                                <button
                                    type="submit"
                                    class="read-btn"
                                >
                                    Mark as Read
                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">🔔</div>

                <strong>No notifications yet.</strong>

                <p>
                    Announcements from your administrator
                    will appear here.
                </p>

            </div>

        <?php endif; ?>

    </section>

    <footer class="footer">

        © <?php echo date("Y"); ?>

        <?php echo e($institutionName); ?>.

        Student Portal.

    </footer>

</main>

</body>
</html>
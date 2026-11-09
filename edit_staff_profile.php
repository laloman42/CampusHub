<?php
require_once "config.php";
require_staff();

$staffId = (int) $_SESSION["staff_id"];

$message = "";
$messageType = "error";

try {

    // Load current staff information.
    $stmt = $pdo->prepare("
        SELECT id, staff_no, full_name, email, phone, status
        FROM staff
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$staffId]);
    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$staff || $staff["status"] !== "Active") {
        $_SESSION = [];
        session_destroy();
        header("Location: staff_login.php");
        exit;
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        if (!verify_csrf()) {

            $message = "Session expired. Please refresh and try again.";

        } else {

            $email = trim($_POST["email"] ?? "");
            $phone = trim($_POST["phone"] ?? "");

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

                $message = "Please enter a valid email address.";

            } elseif (strlen($email) > 190) {

                $message = "Email address is too long.";

            } elseif (
                $phone !== "" &&
                (
                    strlen($phone) > 25 ||
                    !preg_match('/^[0-9+\-\s()]+$/', $phone)
                )
            ) {

                $message = "Please enter a valid phone number.";

            } else {

                // Check whether another staff member uses this email.
                $check = $pdo->prepare("
                    SELECT id
                    FROM staff
                    WHERE email = ?
                    AND id <> ?
                    LIMIT 1
                ");

                $check->execute([$email, $staffId]);

                if ($check->fetchColumn()) {

                    $message = "This email address is already in use.";

                } else {

                    // Update only email and phone.
                    $update = $pdo->prepare("
                        UPDATE staff
                        SET email = ?, phone = ?
                        WHERE id = ?
                    ");

                    $update->execute([
                        $email,
                        $phone,
                        $staffId
                    ]);

                    $message = "Your profile has been updated successfully!";
                    $messageType = "success";

                    // Reload updated data.
                    $stmt->execute([$staffId]);
                    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

                }
            }
        }
    }

} catch (PDOException $exception) {

    error_log("Staff profile update error: " . $exception->getMessage());

    $message = "Unable to update profile. Please try again.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Edit Staff Profile | CampusHub</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    padding: 30px 15px;
    background: #081225;
    color: #f8fafc;
    font-family: Arial, sans-serif;
}

.container {
    max-width: 650px;
    margin: auto;
}

.header {
    margin-bottom: 25px;
}

.brand {
    margin-bottom: 15px;
    color: #38bdf8;
    font-size: 21px;
    font-weight: bold;
}

h1 {
    margin-bottom: 9px;
    font-size: 27px;
}

.subtitle {
    color: #9aabc0;
    font-size: 13px;
    line-height: 1.7;
}

.card {
    padding: 28px;
    background: #101d34;
    border: 1px solid #263c58;
    border-radius: 13px;
}

.card h2 {
    margin-bottom: 20px;
    font-size: 18px;
}

label {
    display: block;
    margin: 18px 0 8px;
    font-size: 13px;
    font-weight: bold;
}

input {
    width: 100%;
    min-height: 46px;
    padding: 12px;
    background: #081225;
    border: 1px solid #354b68;
    border-radius: 8px;
    color: white;
    font-size: 14px;
}

input:focus {
    outline: none;
    border-color: #38bdf8;
}

input[readonly] {
    background: #172943;
    color: #9aabc0;
    cursor: not-allowed;
}

.hint {
    display: block;
    margin-top: 7px;
    color: #8295ad;
    font-size: 11px;
}

.message {
    margin-bottom: 18px;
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

.buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 27px;
    padding-top: 20px;
    border-top: 1px solid #263c58;
}

button,
.back-button {
    min-height: 45px;
    padding: 12px 20px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: none;
    border-radius: 8px;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
    cursor: pointer;
}

button {
    background: #38bdf8;
    color: #061321;
}

button:hover {
    background: #7dd3fc;
}

.back-button {
    background: #263c58;
    color: white;
}

@media(max-width: 550px) {

    .card {
        padding: 20px 16px;
    }

    .buttons {
        flex-direction: column;
    }

    button,
    .back-button {
        width: 100%;
    }

}

</style>

</head>

<body>

<main class="container">

<header class="header">

    <div class="brand">🎓 CampusHub</div>

    <h1>Edit My Profile</h1>

    <p class="subtitle">
        Update your personal contact information.
    </p>

</header>

<section class="card">

    <h2>Staff Information</h2>

    <?php if ($message !== ""): ?>

        <div class="message <?= e($messageType) ?>">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <label>Staff ID</label>

        <input
            type="text"
            value="<?= e($staff["staff_no"]) ?>"
            readonly
        >

        <label>Full Name</label>

        <input
            type="text"
            value="<?= e($staff["full_name"]) ?>"
            readonly
        >

        <label>Email Address *</label>

        <input
            type="email"
            name="email"
            value="<?= e($staff["email"]) ?>"
            maxlength="190"
            required
        >

        <label>Phone Number</label>

        <input
            type="text"
            name="phone"
            value="<?= e($staff["phone"] ?? "") ?>"
            maxlength="25"
            placeholder="Enter your phone number"
        >

        <small class="hint">
            You can update your email and phone number.
        </small>

        <div class="buttons">

            <button type="submit">
                Save Changes
            </button>

            <a href="staff_profile.php"
               class="back-button">
                Cancel
            </a>

        </div>

    </form>

</section>

</main>

</body>

</html>
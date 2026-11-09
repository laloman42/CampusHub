<?php
require_once "config.php";

// Only administrators can edit departments.
require_admin();

$message = "";
$messageType = "error";

// Get department ID from URL or submitted form.
$departmentId = filter_var(
    $_POST["department_id"] ?? $_GET["id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$departmentId || $departmentId < 1) {
    http_response_code(400);
    exit("Invalid department ID.");
}

// Load the selected department.
try {
    $stmt = $pdo->prepare(
        "SELECT id, department_code, department_name
         FROM departments
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([$departmentId]);
    $department = $stmt->fetch();

    if (!$department) {
        http_response_code(404);
        exit("Department not found.");
    }

} catch (PDOException $exception) {
    error_log(
        "Department lookup failed: " . $exception->getMessage()
    );

    http_response_code(500);
    exit("Unable to load department information.");
}

// Process department update.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!verify_csrf()) {
        $message = "Your session expired. Refresh the page and try again.";

    } else {

        $departmentCode = strtoupper(
            trim($_POST["department_code"] ?? "")
        );

        $departmentName = trim(
            $_POST["department_name"] ?? ""
        );

        // Keep the entered values in the form if validation fails.
        $department["department_code"] = $departmentCode;
        $department["department_name"] = $departmentName;

        if ($departmentCode === "" || $departmentName === "") {

            $message = "Please fill in all required fields.";

        } elseif (
            !preg_match('/^[A-Z0-9-]{2,30}$/', $departmentCode)
        ) {

            $message = "Department code must contain 2–30 letters, numbers or hyphens.";

        } elseif (
            function_exists("mb_strlen")
                ? mb_strlen($departmentName, "UTF-8") > 150
                : strlen($departmentName) > 150
        ) {

            $message = "Department name is too long.";

        } else {

            try {

                $update = $pdo->prepare(
                    "UPDATE departments
                     SET department_code = ?,
                         department_name = ?
                     WHERE id = ?"
                );

                $update->execute([
                    $departmentCode,
                    $departmentName,
                    $departmentId
                ]);

                $message = "Department updated successfully!";
                $messageType = "success";

                // Reload the latest saved values.
                $stmt = $pdo->prepare(
                    "SELECT id, department_code, department_name
                     FROM departments
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->execute([$departmentId]);
                $department = $stmt->fetch();

            } catch (PDOException $exception) {

                error_log(
                    "Department update failed: "
                    . $exception->getMessage()
                );

                if ($exception->getCode() === "23000") {
                    $message = "This department code or name already exists.";
                } else {
                    $message = "Unable to update department. Please try again.";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Edit Department | CampusHub</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 25px 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Arial, Helvetica, sans-serif;
            background: #081225;
            color: #f8fafc;
        }

        .form-container {
            width: 100%;
            max-width: 600px;
            padding: 35px;
            background: #101d34;
            border: 1px solid #263c58;
            border-radius: 16px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.25);
        }

        .brand {
            margin-bottom: 25px;
            color: #38bdf8;
            font-size: 20px;
            font-weight: bold;
        }

        .brand span {
            color: #f8fafc;
        }

        h1 {
            margin-bottom: 10px;
            font-size: 27px;
        }

        .description {
            margin-bottom: 25px;
            color: #9aabc0;
            font-size: 14px;
            line-height: 1.7;
        }

        label {
            display: block;
            margin: 18px 0 8px;
            font-size: 13px;
            font-weight: bold;
        }

        input {
            width: 100%;
            min-height: 47px;
            padding: 12px;
            background: #081225;
            color: #f8fafc;
            border: 1px solid #354b68;
            border-radius: 8px;
            outline: none;
            font-size: 14px;
        }

        input:focus {
            border-color: #38bdf8;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.1);
        }

        .hint {
            display: block;
            margin-top: 7px;
            color: #8295ad;
            font-size: 11px;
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

        .button-group {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 25px;
        }

        button,
        .back-button {
            min-height: 46px;
            padding: 12px 19px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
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
            color: #f8fafc;
        }

        .back-button:hover {
            background: #354f70;
        }

        @media (max-width: 480px) {
            .form-container {
                padding: 23px 18px;
            }

            .button-group {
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

    <main class="form-container">

        <div class="brand">
            🎓 Campus<span>Hub</span>
        </div>

        <h1>✏️ Edit Department</h1>

        <p class="description">
            Update the department code and department name.
        </p>

        <?php if ($message !== ""): ?>

            <div
                class="message <?= e($messageType) ?>"
                role="status"
            >
                <?= e($message) ?>
            </div>

        <?php endif; ?>

        <form
            method="POST"
            action="edit_department.php?id=<?= (int)$departmentId ?>"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrf_token()) ?>"
            >

            <input
                type="hidden"
                name="department_id"
                value="<?= (int)$departmentId ?>"
            >

            <label for="department_code">
                Department Code *
            </label>

            <input
                type="text"
                id="department_code"
                name="department_code"
                maxlength="30"
                pattern="[A-Za-z0-9-]{2,30}"
                value="<?= e($department["department_code"]) ?>"
                required
            >

            <small class="hint">
                Example: CSE, IT, SE.
            </small>

            <label for="department_name">
                Department Name *
            </label>

            <input
                type="text"
                id="department_name"
                name="department_name"
                maxlength="150"
                value="<?= e($department["department_name"]) ?>"
                required
            >

            <div class="button-group">

                <button type="submit">
                    Save Changes
                </button>

                <a
                    href="departments.php"
                    class="back-button"
                >
                    ← Back to Departments
                </a>

            </div>

        </form>

    </main>

</body>

</html>
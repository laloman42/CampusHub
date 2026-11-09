<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Untitled Document</title>
</head>

<body>
</body>
</html><?php
require_once "config.php";

require_admin_or_staff();

$isAdmin = is_admin_logged_in();
$isStaff = !$isAdmin && is_staff_logged_in();

$staffId = null;
$departmentId = null;

// Staff account mirkaneessuu
if ($isStaff) {

    $staffId = (int) $_SESSION["staff_id"];

    $staffStmt = $pdo->prepare("
        SELECT id, department_id, status
        FROM staff
        WHERE id = ?
    ");

    $staffStmt->execute([$staffId]);

    $staff = $staffStmt->fetch(PDO::FETCH_ASSOC);

    if (!$staff || $staff["status"] !== "Active") {
        http_response_code(403);
        exit("Your staff account is not active.");
    }

    $departmentId = (int) $staff["department_id"];
}

// Date validation
function export_valid_date($date) {

    if ($date === "") {
        return true;
    }

    $dateObject = DateTime::createFromFormat("!Y-m-d", $date);

    return $dateObject &&
        $dateObject->format("Y-m-d") === $date;
}

// Filters
$dateFrom = trim($_GET["date_from"] ?? "");
$dateTo = trim($_GET["date_to"] ?? "");

$academicYear = trim($_GET["academic_year"] ?? "");
$semester = trim($_GET["semester"] ?? "");

if (
    !export_valid_date($dateFrom) ||
    !export_valid_date($dateTo)
) {
    http_response_code(400);
    exit("Invalid date format.");
}

if (
    $dateFrom !== "" &&
    $dateTo !== "" &&
    $dateFrom > $dateTo
) {
    http_response_code(400);
    exit("Start date cannot be later than end date.");
}

if (strlen($academicYear) > 30 || strlen($semester) > 30) {
    http_response_code(400);
    exit("Academic year or semester value is too long.");
}

// Query conditions
$where = [];
$params = [];

// Staff records only for assigned courses
if ($isStaff) {

    $where[] = "
        s.department_id = ?
        AND EXISTS (
            SELECT 1
            FROM course_staff cs
            WHERE cs.course_id = a.course_id
              AND cs.staff_id = ?
        )
    ";

    $params[] = $departmentId;
    $params[] = $staffId;
}

// Date filters
if ($dateFrom !== "") {
    $where[] = "a.attendance_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== "") {
    $where[] = "a.attendance_date <= ?";
    $params[] = $dateTo;
}

// Academic year and semester filters
if ($academicYear !== "" || $semester !== "") {

    $enrollmentCondition = "
        EXISTS (
            SELECT 1
            FROM enrollments e
            WHERE e.student_id = a.student_id
              AND e.course_id = a.course_id
    ";

    if ($academicYear !== "") {
        $enrollmentCondition .= " AND e.academic_year = ?";
        $params[] = $academicYear;
    }

    if ($semester !== "") {
        $enrollmentCondition .= " AND e.semester = ?";
        $params[] = $semester;
    }

    $enrollmentCondition .= ")";

    $where[] = $enrollmentCondition;
}

$whereSql = count($where) > 0
    ? implode(" AND ", $where)
    : "1 = 1";

// Attendance records
$sql = "
    SELECT
        a.attendance_date,
        s.student_no,
        s.full_name AS student_name,
        c.course_code,
        c.course_title,
        a.attendance_status,
        st.full_name AS staff_name

    FROM attendance a

    INNER JOIN students s
        ON a.student_id = s.id

    INNER JOIN courses c
        ON a.course_id = c.id

    LEFT JOIN staff st
        ON a.staff_id = st.id

    WHERE $whereSql

    ORDER BY a.attendance_date DESC, a.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// CSV formula injection ittisuu
function safe_csv_value($value) {

    $value = (string)($value ?? "");

    if (preg_match('/^[=+\-@\t\r]/', $value)) {
        return "'" . $value;
    }

    return $value;
}

// File download headers
$filename = "CampusHub_Attendance_" . date("Ymd_His") . ".csv";

header("Content-Type: text/csv; charset=UTF-8");

header(
    'Content-Disposition: attachment; filename="' .
    $filename .
    '"'
);


header("X-Content-Type-Options: nosniff");
header("Cache-Control: no-store, no-cache, must-revalidate");

// CSV output
$output = fopen("php://output", "w");

// Excel UTF-8 support
fwrite($output, "\xEF\xBB\xBF");

// Table headings
fputcsv($output, [
    "Attendance Date",
    "Student ID",
    "Student Name",
    "Course Code",
    "Course Title",
    "Attendance Status",
    "Recorded By"
]);

// Data rows
foreach ($records as $record) {

    fputcsv($output, [
        safe_csv_value($record["attendance_date"]),
        safe_csv_value($record["student_no"]),
        safe_csv_value($record["student_name"]),
        safe_csv_value($record["course_code"]),
        safe_csv_value($record["course_title"]),
        safe_csv_value($record["attendance_status"]),
        safe_csv_value($record["staff_name"] ?? "Administrator")
    ]);
}

fclose($output);
exit;
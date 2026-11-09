<?php
require_once "config.php";

// Student session information haquu
unset(
    $_SESSION["student_id"],
    $_SESSION["student_no"],
    $_SESSION["student_name"],
    $_SESSION["student_logged_in"]
);

// Session ID haaraa uumuu
if (session_status() === PHP_SESSION_ACTIVE) {
    session_regenerate_id(true);
}

// Student login page irratti deebisuu
header("Location: student_login.php?logged_out=1");
exit;
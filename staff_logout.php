<?php

require_once "config.php";

// Clear Staff session information
unset(
    $_SESSION["staff_id"],
    $_SESSION["staff_logged_in"],
    $_SESSION["staff_name"],
    $_SESSION["staff_username"]
);

// Generate a new session ID
session_regenerate_id(true);

// Redirect to Staff Login
header("Location: staff_login.php");
exit;
<?php
require_once "config.php";

/*
|--------------------------------------------------------------------------
| CampusHub - Administrator Logout
|--------------------------------------------------------------------------
| Clears the administrator session and returns to the homepage.
*/

// Remove all session variables.
$_SESSION = [];

// Delete the session cookie from the browser.
if (ini_get("session.use_cookies")) {

    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        [
            "expires" => time() - 42000,
            "path" => $params["path"],
            "domain" => $params["domain"],
            "secure" => $params["secure"],
            "httponly" => $params["httponly"],
            "samesite" => $params["samesite"] ?? "Lax"
        ]
    );
}

// Destroy the current session.
session_destroy();

// Return to the homepage.
header("Location: index.php");
exit;
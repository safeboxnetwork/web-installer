<?php
ini_set('session.save_path', '/tmp');

session_start();

// If authentication is not configured, there is no session to log out from.
// Go back to the management page instead of a useless sign-in screen.
if (!file_exists("/tmp/.htpasswd")) {
    header('Location: manage.html');
    exit();
}

unset($_SESSION["username"]);
session_destroy();

header('Location: signin.html');
exit();
?>
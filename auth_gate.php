<?php
// nginx asks this before it serves anything but the login page (auth_request):
// 204 lets the request through, 401 refuses it.
include "functions.php";
include "auth.php";

ini_set('session.save_path', '/tmp');

$state = auth_state();

if ($state === "unknown") {
	header("X-Auth-State: unknown");
	http_response_code(401);
}
elseif ($state === "open" || signed_in()) http_response_code(204);
else http_response_code(401);

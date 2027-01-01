<?php
// Is the platform in authorized mode? It is as soon as there is a password file.
// A new container has none until the scheduler has been asked, so "no file" is
// never taken to mean "no password".

const AUTH_FILE = "/tmp/.htpasswd";
const OPEN_MARK = "/tmp/.auth-open"; // the scheduler said there is no password
const AUTH_WAIT = 15;                // seconds to wait for the scheduler
const AUTH_STALE = 30;               // an unanswered request is written again

// "protected", "open", or "unknown" while the scheduler does not answer
function auth_state() {
	if ($state = known_auth_state()) return $state;

	// one request asks, the others wait for its answer
	$lock = fopen("/tmp/.auth.lock", "c");
	flock($lock, LOCK_EX);
	$state = known_auth_state() ?: ask_auth_state();
	flock($lock, LOCK_UN);
	fclose($lock);

	return $state;
}

function known_auth_state() {
	clearstatcache();
	if (file_exists(AUTH_FILE)) return "protected";
	if (file_exists(OPEN_MARK)) return "open";
	return "";
}

// Sends the same "system" task as the scan page and returns the answer of the
// scheduler, or null when there is none.
function ask_system() {
	global $SHARED_DIR;

	$input = $SHARED_DIR."/input/system.json";
	$output = $SHARED_DIR."/output/system.json";

	// The answer to a request of the scan page is left for the scan page. A
	// request written before the scheduler watched the folder is never read.
	$own = !file_exists($input) || time() - filemtime($input) > AUTH_STALE;
	if ($own) {
		if (file_exists($output)) unlink($output); // an old answer
		file_put_contents($input, json_encode(array("STATUS" => 0)));
	}

	// the scheduler removes the request after it has written the answer
	for ($i = 0; $i < AUTH_WAIT * 5; $i++) {
		clearstatcache();
		if (!file_exists($input) && file_exists($output)) break;
		usleep(200000);
	}

	clearstatcache();
	if (file_exists($input) || !file_exists($output)) return null;
	$data = json_decode(file_get_contents($output), true);
	if (!is_array($data) || !isset($data["INSTALL_STATUS"])) return null;
	if ($own) unlink($output);

	return $data;
}

function ask_auth_state() {
	$data = ask_system();
	if ($data === null) return "unknown";

	if (!empty($data["HTPASSWD"])) {
		file_put_contents(AUTH_FILE, base64_decode($data["HTPASSWD"]));
		return "protected";
	}
	// while an install runs, the password may still be on its way
	if ($data["INSTALL_STATUS"] != 1 && $data["INSTALL_STATUS"] != 2) return "unknown";

	touch(OPEN_MARK);
	return "open";
}

// has the scheduler nothing installed yet?
function platform_is_new() {
	$data = ask_system();
	return $data !== null && $data["INSTALL_STATUS"] == 2;
}

function signed_in() {
	if (!isset($_COOKIE[session_name()])) return false;
	session_start(array("read_and_close" => true));
	return !empty($_SESSION["username"]);
}

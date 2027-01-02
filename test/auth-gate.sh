#!/bin/sh
# In authorized mode nothing but the scanning view and the login page may be
# served, and nothing but a sign-in accepted.
# Runs the web installer image against a stand-in for the scheduler.
#
#   docker build -t web-installer:test . && sh test/auth-gate.sh
#
# Needs a Linux host with Docker and curl, and the alpine image.
set -u

IMAGE=${IMAGE:-web-installer:test}
NAME=${NAME:-webauth-test}
passed=0
failed=0
work=$(mktemp -d)

cleanup() {
	docker rm -f "$NAME" "$NAME-scheduler" >/dev/null 2>&1
	docker volume rm "$NAME-shared" >/dev/null 2>&1
	rm -rf "$work"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

check() {
	desc=$1
	shift
	if "$@" >>"$work/log" 2>&1; then
		passed=$((passed + 1))
		echo "  ok    $desc"
	else
		failed=$((failed + 1))
		echo "  FAIL  $desc"
	fi
}
shared() { docker run --rm -i -v "$NAME-shared:/s" alpine sh -c "$1"; }

# web - a new web installer container, as after an upgrade or a host restart
web() {
	docker rm -f "$NAME" >/dev/null 2>&1
	docker run -d --name "$NAME" -v "$NAME-shared:/var/tmp/shared" "$IMAGE" >/dev/null
	url=http://$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "$NAME"):8080
	rm -f "$work/cookies"
	sleep 2
}
# scheduler ANSWER - answers "system" requests which are written while it runs,
# the way inotifywait does, and counts them
scheduler() {
	docker rm -f "$NAME-scheduler" >/dev/null 2>&1
	shared 'rm -f /s/input/* /s/output/* /s/asked; cat >/s/answer' <<ANSWER
$1
ANSWER
	docker run -d --name "$NAME-scheduler" -v "$NAME-shared:/s" alpine sh -c '
		touch /tmp/start; sleep 1
		while true; do
			if [ /s/input/system.json -nt /tmp/start ]; then
				cp /s/answer /s/output/system.json; chmod 666 /s/output/system.json
				echo x >>/s/asked; rm /s/input/system.json
			fi
			sleep 0.2
		done' >/dev/null
	sleep 2
}
no_scheduler() { docker rm -f "$NAME-scheduler" >/dev/null 2>&1; shared 'rm -f /s/input/* /s/output/*'; }

req() { curl -s -m 40 -b "$work/cookies" -c "$work/cookies" "$@"; }
status() { [ "$(req -o /dev/null -w '%{http_code}' "$url$1")" = "$2" ]; }
post_status() { [ "$(req -o /dev/null -w '%{http_code}' -d "$3" "$url$1")" = "$2" ]; }
to() { [ "$(req -o /dev/null -D - "$url$1" | tr -d '\r' | sed -n 's/^Location: //p')" = "$2" ]; }
body() { [ "$(req "$url$1")" = "$2" ]; }
inputs() { [ "$(shared 'ls /s/input' | tr '\n' ' ' | sed 's/ $//')" = "$1" ]; }

SCAN_PAGE="/index.html /scan.html /install.js"
LOGIN_PAGE="/signin.html /style.css /img/safebox_orange_white.svg /img/grey-box.svg /img/yellow-box.png"

docker volume create "$NAME-shared" >/dev/null
shared 'mkdir -p /s/input /s/output && chmod 777 /s /s/input /s/output'
hash=$(docker run --rm --entrypoint php "$IMAGE" -r 'echo password_hash("secret", PASSWORD_BCRYPT);' 2>/dev/null ||
	docker run --rm --entrypoint sh "$IMAGE" -c 'php85 -r '\''echo password_hash("secret", PASSWORD_BCRYPT);'\''')
protected='{"INSTALL_STATUS":"1","HTPASSWD":"'$(printf 'zoli:%s\n' "$hash" | base64 | tr -d '\n')'"}'

echo "== the scheduler does not answer: closed"
no_scheduler
web
check "the login page is served" status /signin.html 200
check "the scanning view is served" status / 200
check "the management page is not" status /manage.html 503
check "no API call is accepted" status "/scan.php?op=get_interface" 503
check "no install is accepted" post_status /install.php 503 "AUTH_USERNAME=x&AUTH_PASSWORD=y"
check "nothing but the status request was written" inputs system.json
echo "== and then it starts, after the request was written"
docker run -d --name "$NAME-scheduler" -v "$NAME-shared:/s" alpine sh -c '
	touch /tmp/start; sleep 1
	while true; do
		if [ /s/input/system.json -nt /tmp/start ]; then
			echo "{\"INSTALL_STATUS\":\"2\",\"HTPASSWD\":\"\"}" >/s/output/system.json
			chmod 666 /s/output/system.json; rm /s/input/system.json
		fi
		sleep 0.2
	done' >/dev/null
sleep 31
check "the request is written again and the page is served" status /manage.html 200

echo "== authorized mode, new container, scan page never opened"
scheduler "$protected"
web
check "the entry page is the scanning view" status / 200
for path in $SCAN_PAGE; do
	check "part of the scanning view: $path" status "$path" 200
done
check "the first request of that view is refused" status "/scan.php?op=get_interface" 401
check "and so is the scan itself" status "/scan.php?op=system" 401
check "the scanning view posted nothing" inputs ""
check "the login page is served" status /signin.html 200
for path in $LOGIN_PAGE; do
	check "part of the login page: $path" status "$path" 200
done
# every other file of the image
for file in $(docker exec "$NAME" sh -c 'cd /usr/share/nginx/html && find . -type f | sed "s#^\.##"' | sort); do
	case " $SCAN_PAGE $LOGIN_PAGE /signin.php /logout.php " in
	*" $file "*) continue ;;
	esac
	case "$file" in
	*.php) check "refused: $file" status "$file" 401 ;;
	*) check "refused: $file" to "$file" /signin.html ;;
	esac
done
check "a script gets no page, only the refusal" body "/check_session.php" ""
for op in "directory" "system" "deploy&additional=app" "uninstall&additional=app" "add_repository&repo=x" "save_vpn" "containers" "get_settings"; do
	check "refused: scan.php?op=$op" status "/scan.php?op=$op" 401
done
check "no install is accepted" post_status /install.php 401 "AUTH_USERNAME=x&AUTH_PASSWORD=y"
check "no new password is accepted" post_status /change_password.php 401 "AUTH_PASSWORD_NEW=a&AUTH_PASSWORD_NEW2=a"
check "no task file was written" inputs ""
check "a path through the login page does not help" to "/signin.html/../manage.html" /signin.html
check "nor does one through signin.php" status "/signin.php/../scan.php?op=directory" 401
check "nor an encoded name" to "/%6danage.html" /signin.html
check "a folder" to /img/ /signin.html
check "a file which does not exist" to /nothing /signin.html
check "the gate itself cannot be called" status /_auth 404
check "a made up session is refused" sh -c "[ \$(curl -s -m 20 -o /dev/null -w '%{http_code}' -H 'Cookie: PHPSESSID=madeup' $url/manage.html) = 302 ]"

echo "== signing in and out"
check "a wrong password" sh -c "curl -s -o /dev/null -D - -d 'AUTH_USERNAME=zoli&AUTH_PASSWORD=wrong' $url/signin.php | grep -q 'signin.html?error=wrong'"
check "still nothing is served" to /manage.html /signin.html
check "the right password is accepted" post_status /signin.php 302 "AUTH_USERNAME=zoli&AUTH_PASSWORD=secret"
check "the management page is served" status /manage.html 200
check "its scripts" status /common.js 200
check "the API answers" body "/scan.php?op=get_interface" directory
check "the session is known" body /check_session.php zoli
check "signing out" to /logout.php signin.html
check "closes everything again" to /manage.html /signin.html
check "also the API" status "/scan.php?op=get_interface" 401

echo "== a new container signs in at once"
web
check "the password works without any earlier request" post_status /signin.php 302 "AUTH_USERNAME=zoli&AUTH_PASSWORD=secret"
check "and the page is served" status /manage.html 200

echo "== while an install runs, without a password yet"
scheduler '{"INSTALL_STATUS":"0"}'
web
check "closed until the scheduler knows" status /manage.html 503

echo "== no password: open, as before"
scheduler '{"INSTALL_STATUS":"2","HTPASSWD":""}'
web
check "the entry page is served" status / 200
check "the scan page" status /scan.html 200
check "the API answers" body "/scan.php?op=get_interface" directory
check "the scan of the page still gets its answer" sh -c "[ \$(curl -s -m 20 '$url/scan.php?op=system') = OK ] && sleep 2 && [ \$(curl -s -m 20 '$url/scan.php?op=check_system') = NEW ]"
check "the scheduler was asked once by the gate and once by the page" sh -c "[ \$(docker run --rm -v $NAME-shared:/s alpine sh -c 'wc -l </s/asked') = 2 ]"

echo "== installed without a password: nobody may install again and set one"
scheduler '{"INSTALL_STATUS":"1","HTPASSWD":""}'
web
check "the management page is open" status /manage.html 200
check "an install is refused" post_status /install.php 403 "AUTH_USERNAME=mallory&AUTH_PASSWORD=evil"
check "also without a password" post_status /install.php 403 "REMOTE_ACCESS=no"
check "no password was set" sh -c "! docker exec $NAME test -e /tmp/.htpasswd"
check "no install task was written" sh -c "[ -z \"\$(docker run --rm -v $NAME-shared:/s alpine sh -c 'ls /s/input')\" ]"
check "and the platform stays open as before" status /manage.html 200

echo "== installing with a password closes the platform"
scheduler '{"INSTALL_STATUS":"2","HTPASSWD":""}'
web
check "the install is accepted" post_status /install.php 200 "AUTH_USERNAME=zoli&AUTH_PASSWORD=secret&REMOTE_ACCESS=no&USER_AUTH=no"
check "the scheduler is told to keep the password" sh -c "docker run --rm -v $NAME-shared:/s alpine cat /s/input/install.json | grep -q '\"USER_AUTH\": \"yes\"'"
check "who chose the password can follow the install" status "/scan.php?op=check_install" 200
check "and gets the assets of that page" status /install.js 200
rm -f "$work/cookies"
check "everyone else is sent to the login page" to /manage.html /signin.html
check "and refused by the API" status "/scan.php?op=check_install" 401

echo
echo "passed $passed, failed $failed"
[ "$failed" -eq 0 ]

#!/usr/bin/env bash
# Walks the admin pages of the plugin on a test WordPress and fails on a PHP notice, warning or error, in the page or in the debug
# log. Optionally installs a release zip first. Never on a live site: it makes an administrator of its own (w4os-check).
#
#   WP="wp --path=/var/www/site" URL=https://site.test dev/check-admin.sh [--zip dist/w4os-wp-<version>.zip] [--out DIR] [PAGE...]
#
# WP is the WP-CLI command of the site (a container: WP="podman exec -u www-data NAME wp --path=w"), URL the address of WordPress
# (where wp-admin is). The site must log its errors (WP_DEBUG and WP_DEBUG_LOG on). With --out, the HTML of each page is kept.

set -euo pipefail

: "${WP:?WP is the WP-CLI command of the test site}"
: "${URL:?URL is the address of the WordPress of the test site}"
zip='' out='' pages=()
while (($#)); do
	case $1 in
	--zip) zip=$2 && shift ;;
	--out) out=$2 && shift ;;
	*) pages+=("$1") ;;
	esac
	shift
done

# Its answer alone: not what other plugins write beside it (deprecations)
wp() { $WP "$@" 2>/dev/null | grep -vE '^(Deprecated|Notice|Warning): |^\[[0-9]{2}-[A-Za-z]{3}-[0-9]{4} ' || true; }

if [[ -n $zip ]]; then
	# Through the standard input when the site is in a container that does not see the file
	name=$(basename "$zip")
	uploads=$(wp eval 'echo wp_upload_dir()["basedir"];')
	wp eval 'file_put_contents(wp_upload_dir()["basedir"]."/'"$name"'", file_get_contents("php://stdin"));' <"$zip"
	wp plugin install "$uploads/$name" --force --activate
	# Without plugins, so that a plugin that breaks the site never leaves the zip behind
	wp eval --skip-plugins --skip-themes 'unlink(wp_upload_dir()["basedir"]."/'"$name"'");'
fi

[[ $(wp config get WP_DEBUG 2>/dev/null) == 1 && $(wp config get WP_DEBUG_LOG 2>/dev/null) == 1 ]] ||
	echo "warning: WP_DEBUG and WP_DEBUG_LOG are not both on, only what the pages show is checked" >&2

[[ -n $(wp user get w4os-check --field=ID) ]] ||
	wp user create w4os-check w4os-check@example.invalid --role=administrator --porcelain >/dev/null
[[ -n $(wp user get w4os-check --field=ID) ]] || { echo "the administrator of the check (w4os-check) could not be made" >&2; exit 2; }
cookies=$(wp eval '
	$user = get_user_by("login", "w4os-check");
	$until = time() + 900;
	$token = WP_Session_Tokens::get_instance($user->ID)->create($until);
	$secure = "https" === parse_url(admin_url(), PHP_URL_SCHEME);
	echo ($secure ? SECURE_AUTH_COOKIE : AUTH_COOKIE), "=", wp_generate_auth_cookie($user->ID, $until, $secure ? "secure_auth" : "auth", $token), "; ",
		LOGGED_IN_COOKIE, "=", wp_generate_auth_cookie($user->ID, $until, "logged_in", $token);')

((${#pages[@]})) || mapfile -t pages < <(wp eval 'foreach (W4OS\WP\Admin\Layout::addresses() as $address) echo $address, PHP_EOL;')

log=$(wp eval 'echo WP_CONTENT_DIR."/debug.log";')
before=$(wp eval 'echo is_file("'"$log"'") ? filesize("'"$log"'") : 0;')
[[ -z $out ]] || mkdir -p "$out"
failed=0
for page in "${pages[@]}"; do
	html=$(curl -sk --max-time 120 -H "Cookie: $cookies" -w '\n%{http_code} %{time_total}' "$URL/wp-admin/admin.php?page=$page")
	read -r status seconds <<<"${html##*$'\n'}"
	html=${html%$'\n'*}
	[[ -z $out ]] || printf '%s' "$html" >"$out/${page//[^a-z0-9-]/-}.html"
	problem=''
	[[ $status == 200 ]] || problem="HTTP $status"
	grep -q 'id="wpbody-content"' <<<"$html" || problem=${problem:-not an admin page (signed out?)}
	found=$(grep -oE '<b>(Notice|Warning|Deprecated|Fatal error|Parse error)</b>:[^<]*|There has been a critical error|class="notice notice-error[^>]*>.{0,200}' <<<"$html" | grep -v 'w4os-health-notice\|w4os-engine-notice' | head -3 || true)
	[[ -z $found ]] || problem=${problem:+$problem; }$found
	if [[ -n $problem ]]; then
		failed=1
		printf 'FAIL %-32s %ss  %s\n' "$page" "$seconds" "$problem"
	else
		printf 'ok   %-32s %ss\n' "$page" "$seconds"
	fi
done
logged=$(wp eval 'if (is_file("'"$log"'")) { $f = fopen("'"$log"'", "r"); fseek($f, '"$before"'); echo stream_get_contents($f); }' | grep -E 'PHP (Notice|Warning|Deprecated|Fatal|Parse)' | grep -E 'w4os|W4OS' || true)
if [[ -n $logged ]]; then
	failed=1
	echo "In the debug log:"
	echo "$logged" | cut -c1-400 | sort | uniq -c | head -20
fi
exit $failed

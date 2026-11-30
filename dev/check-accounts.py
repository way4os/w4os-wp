#!/usr/bin/env python3
"""Plays the registration of an avatar on a test site, with and without an account of WordPress, in each mode.

Usage, on the machine of the test site (never a live one: it makes avatars and accounts):

    WP="wp --path=/var/www/site" URL=https://site.test dev/check-accounts.py [CASE...]

WP is the WP-CLI command of the site, URL its address (its profile page under /profile/, its login under WP_LOGIN, default
<URL>/wp-login.php). Each case says what it expects and what it got; the script ends with 1 when one differs. The accounts of
WordPress it makes are removed and the settings it changes are put back; the avatars it makes are disabled at the end, since
nothing removes an avatar (named "Charm Check<time>...", emails charm-tests+...@speculoos.world; "Test" is a name the
grids keep for themselves).
"""
import html
import http.cookiejar
import json
import os
import re
import shlex
import ssl
import subprocess
import sys
import time
import urllib.parse
import urllib.request

WP = shlex.split(os.environ.get('WP', 'wp'))
URL = os.environ.get('URL', '').rstrip('/')
LOGIN = os.environ.get('WP_LOGIN', URL + '/wp-login.php')
PROFILE = URL + '/profile/'
CTX = ssl._create_unverified_context()
STAMP = time.strftime('%H%M%S')
failed = []


def wp(php):
    """Runs PHP in the site, the last line it prints."""
    out = subprocess.run(WP + ['eval', php], capture_output=True, text=True).stdout
    lines = [line for line in out.splitlines() if not line.startswith('Deprecated')]
    return lines[-1] if lines else ''


class Visitor:
    """A browser of its own: its cookies, the forms it fills."""

    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.open = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), urllib.request.HTTPSHandler(context=CTX)).open

    def get(self, url, data=None):
        return self.open(urllib.request.Request(url, data=urllib.parse.urlencode(data).encode() if data else None)).read().decode()

    def form(self, page, name):
        found = re.search(r'<form[^>]*w4os-account-%s.*?</form>' % name, page, re.S)
        if not found:
            return None
        fields = [(n, html.unescape(v)) for n, v in re.findall(r'<input[^>]*name="([^"]+)"[^>]*value="([^"]*)"', found.group(0))]
        names = [n for n, _ in fields]
        return fields + [(n, '') for n in re.findall(r'<input[^>]*name="(w4os\[[^"]+\])"', found.group(0)) if n not in names]

    def register(self, first, last, email, password, confirm=None, form='register'):
        """Sends the registration form; what the page says after, and the confirmation link it shows."""
        page = self.get(PROFILE + '?w4os_%s=1' % form)
        fields = self.form(page, form)
        if fields is None:
            return None, None
        given = {'w4os[firstName]': first, 'w4os[lastName]': last, 'w4os[email]': email, 'w4os[password]': password, 'w4os[passwordConfirm]': confirm or password}
        answer = self.get(PROFILE, [(n, given.get(n, v)) for n, v in fields])
        link = re.search(r'href="([^"]*w4os_confirm=[^"]+)"', answer)
        return said(answer), html.unescape(link.group(1)) if link else None

    def confirm(self, link):
        page = self.get(link)
        fields = self.form(page, 'confirm')
        return said(self.get(PROFILE, fields)) if fields else said(page)

    def sign_in(self, name, password):
        answer = self.open(urllib.request.Request(LOGIN, data=urllib.parse.urlencode({'log': name, 'pwd': password, 'redirect_to': PROFILE, 'wp-submit': 'Log In'}).encode()))
        page = answer.read().decode()
        names = {cookie.name for cookie in self.jar if cookie.value}
        error = re.search(r'<div[^>]*id="login_error"[^>]*>(.*?)</div>', page, re.S)
        return {'wordpress': any(n.startswith('wordpress_logged_in') for n in names), 'alone': 'w4os_avatar' in names, 'profile': name in page and 'w4os_edit=1' in page,
                'error': re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', error.group(1)))).strip() if error else ''}

    def as_user(self, login):
        """Signs in as an account of WordPress, without its password."""
        cookie = wp('$u = get_user_by("login", %s); $t = time() + 900; $k = WP_Session_Tokens::get_instance($u->ID)->create($t); echo SECURE_AUTH_COOKIE, "=", wp_generate_auth_cookie($u->ID, $t, "secure_auth", $k), "; ", LOGGED_IN_COOKIE, "=", wp_generate_auth_cookie($u->ID, $t, "logged_in", $k);' % json.dumps(login))
        self.open = lambda request: urllib.request.urlopen(urllib.request.Request(request.full_url, data=request.data, headers={'Cookie': cookie}), context=CTX)


def said(page):
    return ' | '.join(html.unescape(re.sub(r'<[^>]+>', ' ', n)).strip() for n in re.findall(r'<div class="notice[^"]*w4os-notice[^"]*"[^>]*>(.*?)</div>', page, re.S))[:160]


def avatar(name):
    """The avatar of a name on the grid: its uuid, its email, its state; None without one."""
    found = json.loads(wp('[$a] = W4OS\\WP\\Connection::get()->engine()->items("avatars", ["search" => %s]); echo json_encode(array_values(array_filter($a, fn ($x) => 0 === strcasecmp($x["name"], %s))));' % (json.dumps(name.split()[-1]), json.dumps(name))) or '[]')
    return found[0] if found else None


def owner(uuid):
    return json.loads(wp('$l = W4OS\\WP\\Users\\Links::all()[%s] ?? null; echo json_encode($l ? [$l["user"], $l["origin"]] : null);' % json.dumps(uuid)) or 'null')


def accounts(marker):
    """The accounts of WordPress the script may have made: their id, login, email."""
    return json.loads(wp('global $wpdb; echo json_encode($wpdb->get_col($wpdb->prepare("SELECT CONCAT(ID, \':\', user_login, \':\', user_email) FROM $wpdb->users WHERE user_email LIKE %%s", %s)));' % json.dumps('%' + marker + '%')) or '[]')


def account(login, email):
    return int(wp('echo wp_insert_user(["user_login" => %s, "user_pass" => wp_generate_password(24), "user_email" => %s, "display_name" => %s, "role" => "subscriber"]);' % (json.dumps(login), json.dumps(email), json.dumps(login))))


def expect(case, what, got, wanted):
    ok = got == wanted
    ok or failed.append(case)
    print('  %s %s: %s%s' % ('ok  ' if ok else 'FAIL', what, json.dumps(got), '' if ok else ' (expected %s)' % json.dumps(wanted)))


def setting(option, value=None):
    if value is None:
        return wp('echo get_option(%s);' % json.dumps(option))
    wp('update_option(%s, %s); echo 1;' % (json.dumps(option), json.dumps(value)))


def grid(value=None):
    """Whether the grid takes new avatars (`registration` of its avatars settings): read, or set."""
    if value is None:
        return wp('echo W4OS\\WP\\Connection::get()->engine()->settings("avatars")["registration"] ?? "open";')
    return wp('try { W4OS\\WP\\Connection::get()->engine()->updateSettings("avatars", ["registration" => %s]); echo "set"; } catch (Throwable $e) { echo "ERR " . $e->getMessage(); }' % json.dumps(value))


def disable(part):
    """Disables the avatars whose name has a part (nothing removes an avatar): their names."""
    return wp('$e = W4OS\\WP\\Connection::get()->engine(); [$a] = $e->items("avatars", ["search" => %s, "page[size]" => 200]); $n = []; foreach ($a as $x) { if ("disabled" !== ($x["status"] ?? "")) { try { $e->call("PATCH", "/avatars/" . $x["uuid"], ["type" => "avatars", "id" => $x["uuid"], "attributes" => ["status" => "disabled"]]); } catch (Throwable $t) { $n[] = "NOT " . $x["name"]; continue; } } $n[] = $x["name"]; } echo implode(", ", $n);' % json.dumps(part))


def mail(case, tag=''):
    return 'charm-tests+chk%s%s%s@speculoos.world' % (STAMP, case, tag)


def play(mode):
    # The synchronization of the site: none keeps avatars and accounts apart, manual gives each avatar an account
    setting('w4os_sync', 'manual' if mode == 'linked' else 'none')
    linked = mode == 'linked'
    password = "Expected-ok'%s" % STAMP
    tag = mode[:3]

    case = '%s: nobody of that name or email' % mode
    print(case)
    name = 'Charm Check%sa%s' % (STAMP, tag)
    visitor = Visitor()
    text, link = visitor.register('Charm', name.split()[1], mail('a', tag), password)
    expect(case, 'the form answers with a confirmation link', bool(link), True)
    expect(case, 'the avatar is not usable before its confirmation', (avatar(name) or {}).get('status', 'none') in ('none', 'pending'), True)
    print('       said after confirming:', visitor.confirm(link) if link else text)
    made = avatar(name) or {}
    expect(case, 'the avatar is active on the grid', made.get('status'), 'active')
    expect(case, 'accounts of WordPress before any sign-in', len(accounts('chk%sa%s' % (STAMP, tag))), 0)
    signed = visitor.sign_in(name, password)
    expect(case, 'signs in, its profile shown', signed['profile'], True)
    expect(case, 'comes in as an account of WordPress', signed['wordpress'], linked)
    expect(case, 'comes in alone, with no account', signed['alone'], not linked)
    expect(case, 'accounts of WordPress after signing in', len(accounts('chk%sa%s' % (STAMP, tag))), 1 if linked else 0)
    expect(case, 'the avatar belongs to that account, made by the site', (owner(made.get('uuid', '')) or [None, None])[1], 'site' if linked else None)

    case = '%s: an account of that name with that email' % mode
    print(case)
    name = 'Charm Check%sb%s' % (STAMP, tag)
    holder = account(name, mail('b', tag))
    visitor = Visitor()
    text, link = visitor.register('Charm', name.split()[1], mail('b', tag), password)
    expect(case, 'the form answers with a confirmation link', bool(link), True)
    link and visitor.confirm(link)
    made = avatar(name) or {}
    expect(case, 'the avatar is active on the grid', made.get('status'), 'active')
    expect(case, 'the avatar belongs to that account, by its confirmed email', owner(made.get('uuid', '')), [holder, 'email'] if linked else None)
    signed = visitor.sign_in(name, password)
    expect(case, 'signs in, its profile shown', signed['profile'], True)
    expect(case, 'no second account of WordPress', len(accounts('chk%sb%s' % (STAMP, tag))), 1)
    refused = Visitor().sign_in(name, 'Expected-refused')
    print('       a wrong password said:', refused['error'])
    expect(case, 'a wrong password is told as the grid tells it, not as the password of the account of that name', ['username' in refused['error'], bool(refused['error'])], [False, True])

    case = '%s: that email again, another name' % mode
    print(case)
    several = wp('echo json_encode((bool) (W4OS\\WP\\Connection::get()->engine()->settings("avatars")["allowMultipleAvatars"] ?? false));') == 'true'
    second = 'Charm Check%sc%s' % (STAMP, tag)
    visitor = Visitor()
    text, link = visitor.register('Charm', second.split()[1], mail('b', tag), password)
    expect(case, 'the form accepts it as the grid allows several avatars for an email', bool(link), several)
    if link:
        visitor.confirm(link)
        made = avatar(second) or {}
        expect(case, 'the second avatar belongs to the same account', owner(made.get('uuid', '')), [holder, 'email'] if linked else None)
    else:
        print('       refused, said:', text)
        expect(case, 'nothing made on the grid', avatar(second), None)
    expect(case, 'no second account of WordPress', len(accounts('chk%sb%s' % (STAMP, tag))), 1)

    case = '%s: an account of that name with ANOTHER email' % mode
    print(case)
    name = 'Charm Check%sd%s' % (STAMP, tag)
    account(name, mail('d', tag))
    visitor = Visitor()
    text, link = visitor.register('Charm', name.split()[1], mail('d', tag + 'other'), password)
    print('       said:', text)
    if linked:
        expect(case, 'refused with its reason (the name belongs to an account of the site)', bool(link), False)
        expect(case, 'nothing made on the grid', avatar(name), None)
    else:
        expect(case, 'accepted: accounts and avatars are apart', bool(link), True)

    case = '%s: a signed-in account without an avatar makes its own' % mode
    print(case)
    name = 'Charm Check%se%s' % (STAMP, tag)
    holder = account(name, mail('e', tag))
    visitor = Visitor()
    visitor.as_user(name)
    page = visitor.get(PROFILE)
    fields = visitor.form(page, 'register')
    expect(case, 'its profile page shows the form that makes an avatar', fields is not None, True)
    expect(case, 'the form does not ask its email', 'w4os[email]' in [n for n, _ in fields or []], False)
    given = {'w4os[firstName]': 'Charm', 'w4os[lastName]': name.split()[1], 'w4os[password]': password, 'w4os[passwordConfirm]': password}
    print('       said:', said(visitor.get(PROFILE, [(n, given.get(n, v)) for n, v in fields or []])))
    made = avatar(name) or {}
    expect(case, 'the avatar is active at once, with the email of the account', [made.get('status'), made.get('email')], ['active', mail('e', tag)])
    expect(case, 'the avatar belongs to the account, made by the site', owner(made.get('uuid', '')), [holder, 'site'])

    case = '%s: a refusal says why and makes nothing' % mode
    print(case)
    name = 'Charm Check%sf%s' % (STAMP, tag)
    text, link = Visitor().register('Charm', name.split()[1], mail('f', tag), password, 'another-password')
    expect(case, 'two different passwords: a message, no link', [bool(text), bool(link)], [True, False])
    expect(case, 'nothing made on the grid', avatar(name), None)
    taken = 'Charm Check%sa%s' % (STAMP, tag)
    text, link = Visitor().register('Charm', taken.split()[1], mail('f', tag + 'x'), password)
    expect(case, 'a name already on the grid: a message, no link', [bool(text), bool(link)], [True, False])
    print('       said:', text)


def closed():
    case = 'registration closed'
    print(case)
    password = 'Expected-ok-%s' % STAMP
    name = 'Charm Check%sg' % STAMP
    pending = Visitor()
    _, link = pending.register('Charm', name.split()[1], mail('g'), password)
    was = grid()
    page_was = wp('echo json_encode(W4OS\\WP\\Connection::get()->engine()->settings("avatars")["registerPage"] ?? null);')
    try:
        print('       closing:', grid('closed'))
        page = Visitor().get(PROFILE + '?w4os_register=1')
        expect(case, 'a visitor is not shown the form that makes an avatar', 'w4os-account-register' in page, False)
        expect(case, 'the login is shown instead', 'name="log"' in page, True)
        print('       said after confirming a registration made before:', pending.confirm(link) if link else '(no link)')
        expect(case, 'a registration waiting for its confirmation is still confirmed', (avatar(name) or {}).get('status'), 'active')
    finally:
        print('       back to %s:' % was, grid(was))
        # The registration page as it was: reopening must not have changed it
        now = wp('echo json_encode(W4OS\\WP\\Connection::get()->engine()->settings("avatars")["registerPage"] ?? null);')
        if now != page_was:
            wp('W4OS\\WP\\Connection::get()->engine()->updateSettings("avatars", ["registerPage" => array_intersect_key((array) json_decode(%s, true), ["way" => 1, "url" => 1, "path" => 1])]); echo 1;' % json.dumps(page_was))
        expect(case, 'reopening leaves the registration page as it was', now, page_was)


def main():
    if URL == '':
        sys.exit(__doc__)
    asked = sys.argv[1:] or ['separate', 'linked', 'closed']
    mode = setting('w4os_sync')
    try:
        for one in asked:
            closed() if one == 'closed' else play(one)
    finally:
        setting('w4os_sync', mode)
        removed = wp('require_once ABSPATH . "wp-admin/includes/user.php"; global $wpdb; $n = 0; foreach ($wpdb->get_col($wpdb->prepare("SELECT ID FROM $wpdb->users WHERE user_email LIKE %%s", %s)) as $id) { wp_delete_user((int) $id); $n++; } echo $n;' % json.dumps('%chk' + STAMP + '%'))
        print('accounts of WordPress removed: %s; synchronization back to %s' % (removed, setting('w4os_sync')))
        print('avatars made, disabled on the grid:', disable('Check' + STAMP))
    print('FAILED: %d (%s)' % (len(failed), '; '.join(sorted(set(failed)))) if failed else 'all as expected')
    sys.exit(1 if failed else 0)


main()

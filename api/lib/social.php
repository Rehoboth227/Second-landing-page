<?php
/*
 * Sign in with Google or Facebook (OAuth 2.0 "authorization code" flow, done on this server).
 *
 * - The buttons only appear when the keys are in the private settings file ('social' => ...).
 * - A sign-in can only be started from this website (POST with the CSRF token), and the provider must
 *   send back the one-time "state" value stored in this browser's session, so nobody can slip their
 *   own Google/Facebook account into someone else's browser. Google also uses PKCE.
 * - The secret keys stay on the server; the browser never sees them or the provider's tokens.
 * - Linking to an existing Rehohub account by email happens automatically only for Google, which
 *   tells us the address is confirmed. A Facebook account is linked to an existing Rehohub account
 *   only from My account, after the person has signed in with their password.
 * - New people choose what they are joining on the sign-up page; their email counts as confirmed.
 */
declare(strict_types=1);

const SOCIAL_STATE_SECONDS = 600;
const SOCIAL_NEW_SECONDS = 1800;
const SOCIAL_NAMES = ['google' => 'Google', 'facebook' => 'Facebook'];

function social_cfg(string $p): ?array
{
    $c = (config()['social'] ?? [])[$p] ?? [];
    $id = (string) ($c['client_id'] ?? $c['app_id'] ?? '');
    $secret = (string) ($c['client_secret'] ?? $c['app_secret'] ?? '');
    return $id !== '' && $secret !== '' ? ['id' => $id, 'secret' => $secret] : null;
}

/** Which providers are switched on. */
function social_enabled(): array
{
    return ['google' => (bool) social_cfg('google'), 'facebook' => (bool) social_cfg('facebook')];
}

function social_url(string $key): string
{
    $real = [
        'google_auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'google_token' => 'https://oauth2.googleapis.com/token',
        'facebook_auth' => 'https://www.facebook.com/v19.0/dialog/oauth',
        'facebook_token' => 'https://graph.facebook.com/v19.0/oauth/access_token',
        'facebook_me' => 'https://graph.facebook.com/v19.0/me',
    ];
    // A test computer can point these at a pretend provider. Ignored unless 'env' is 'development'.
    $test = is_dev() ? ((config()['social'] ?? [])['test_endpoints'][$key] ?? '') : '';
    return $test !== '' ? $test : $real[$key];
}

function social_redirect_uri(): string
{
    return site_url('api/auth/social/callback');
}

function b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

/** A path on this site to return to (never another website). */
function social_safe_next(string $next): string
{
    $p = parse_url($next);
    $path = (string) ($p['path'] ?? '');
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
        return '/account/index.html';
    }
    return $path . (isset($p['query']) ? '?' . $p['query'] : '') . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
}

/** POST auth/social/start {provider, intent: login|register|link, next, pick}: returns the provider's sign-in address. */
function r_social_start(): never
{
    rate_limit('social-start:' . client_ip(), 30, 900);
    $p = str_in('provider', 20);
    $cfg = social_cfg($p);
    if (!$cfg) fail(404, 'not_available', 'That sign-in option is not available.');
    $intent = str_in('intent', 10);
    if (!in_array($intent, ['login', 'register', 'link'], true)) $intent = 'login';
    if ($intent === 'link' && !current_user()) fail(401, 'not_signed_in', 'Please sign in.');
    $state = b64url(random_bytes(24));
    $verifier = b64url(random_bytes(32));
    $pick = preg_replace('/[^a-z:]/', '', str_in('pick', 40));
    $_SESSION['social_state'] = ['state' => $state, 'provider' => $p, 'intent' => $intent, 'verifier' => $verifier,
        'next' => social_safe_next(str_in('next', 500)), 'pick' => $pick, 'at' => time()];
    if ($p === 'google') {
        $url = social_url('google_auth') . '?' . http_build_query([
            'client_id' => $cfg['id'], 'redirect_uri' => social_redirect_uri(), 'response_type' => 'code',
            'scope' => 'openid email profile', 'state' => $state, 'prompt' => 'select_account',
            'code_challenge' => b64url(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256',
        ]);
    } else {
        $url = social_url('facebook_auth') . '?' . http_build_query([
            'client_id' => $cfg['id'], 'redirect_uri' => social_redirect_uri(), 'response_type' => 'code',
            'scope' => 'email,public_profile', 'state' => $state,
        ]);
    }
    ok(['url' => $url]);
}

function social_http(string $method, string $url, array $params): ?array
{
    $body = http_build_query($params);
    if ($method === 'GET') {
        $url .= (str_contains($url, '?') ? '&' : '?') . $body;
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Accept: application/json']]
            + ($method === 'POST' ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body] : []));
        $out = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['method' => $method, 'timeout' => 10, 'ignore_errors' => true,
            'header' => "Accept: application/json\r\n" . ($method === 'POST' ? "Content-Type: application/x-www-form-urlencoded\r\n" : ''),
            'content' => $method === 'POST' ? $body : '']]);
        $out = @file_get_contents($url, false, $ctx);
    }
    $j = is_string($out) ? json_decode($out, true) : null;
    return is_array($j) ? $j : null;
}

/** Swaps the code for the person's identity: ['subject', 'email' (confirmed address or ''), 'name']. */
function social_identity(string $p, string $code, array $st): ?array
{
    $cfg = social_cfg($p);
    if (!$cfg) return null;
    if ($p === 'google') {
        $t = social_http('POST', social_url('google_token'), ['code' => $code, 'client_id' => $cfg['id'], 'client_secret' => $cfg['secret'],
            'redirect_uri' => social_redirect_uri(), 'grant_type' => 'authorization_code', 'code_verifier' => $st['verifier']]);
        $parts = explode('.', (string) ($t['id_token'] ?? ''));
        // The ID token came straight from Google over https in exchange for our secret, so its contents can be
        // trusted without checking the signature (OpenID Connect Core, 3.1.3.7). We still check who it is for.
        $c = count($parts) === 3 ? json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true) : null;
        if (!is_array($c) || ($c['aud'] ?? '') !== $cfg['id'] || !in_array($c['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
            || (int) ($c['exp'] ?? 0) < time() || empty($c['sub'])) {
            return null;
        }
        $verified = ($c['email_verified'] ?? false) === true || ($c['email_verified'] ?? '') === 'true';
        return ['subject' => (string) $c['sub'], 'email' => $verified ? norm_email((string) ($c['email'] ?? '')) : '', 'name' => (string) ($c['name'] ?? '')];
    }
    $t = social_http('GET', social_url('facebook_token'), ['client_id' => $cfg['id'], 'client_secret' => $cfg['secret'],
        'redirect_uri' => social_redirect_uri(), 'code' => $code]);
    $token = (string) ($t['access_token'] ?? '');
    if ($token === '') return null;
    $me = social_http('GET', social_url('facebook_me'), ['fields' => 'id,name,email', 'access_token' => $token,
        'appsecret_proof' => hash_hmac('sha256', $token, $cfg['secret'])]);
    if (empty($me['id'])) return null;
    return ['subject' => (string) $me['id'], 'email' => norm_email((string) ($me['email'] ?? '')), 'name' => (string) ($me['name'] ?? '')];
}

function social_go(string $path): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Location: ' . $path, true, 302);
    exit;
}

function social_fail(string $reason, array $extra = []): never
{
    social_go('/account/login.html?' . http_build_query(['social' => $reason] + $extra));
}

/** GET auth/social/callback: the provider sends the person back here. */
function r_social_callback(): never
{
    rate_limit('social-cb:' . client_ip(), 30, 900);
    $st = $_SESSION['social_state'] ?? null;
    unset($_SESSION['social_state']);
    if (!$st || !hash_equals((string) $st['state'], (string) ($_GET['state'] ?? '')) || time() - (int) $st['at'] > SOCIAL_STATE_SECONDS) {
        social_fail('expired');
    }
    $p = $st['provider'];
    if (isset($_GET['error']) || empty($_GET['code'])) social_fail('cancelled', ['provider' => $p]);
    $id = social_identity($p, (string) $_GET['code'], $st);
    if (!$id) {
        error_log("Social sign-in: could not confirm the $p account");
        social_fail('failed', ['provider' => $p]);
    }
    $me = current_user();
    $link = row('SELECT * FROM social_logins WHERE provider = ? AND subject = ?', [$p, $id['subject']]);

    // Connecting from My account.
    if ($st['intent'] === 'link') {
        if (!$me) social_fail('expired');
        if ($link && (int) $link['user_id'] !== (int) $me['id']) social_go('/account/index.html?social=taken&provider=' . $p . '#signin');
        if (!$link) {
            q('DELETE FROM social_logins WHERE user_id = ? AND provider = ?', [(int) $me['id'], $p]);
            q('INSERT INTO social_logins (provider, subject, user_id, email) VALUES (?, ?, ?, ?)', [$p, $id['subject'], (int) $me['id'], $id['email'] ?: null]);
            audit((int) $me['id'], 'social_linked', (int) $me['id'], ['provider' => $p]);
        }
        social_go('/account/index.html?social=linked&provider=' . $p . '#signin');
    }

    $user = $link ? row('SELECT * FROM users WHERE id = ?', [(int) $link['user_id']]) : null;
    if (!$user && $id['email'] !== '') {
        $byEmail = row('SELECT * FROM users WHERE email = ?', [$id['email']]);
        if ($byEmail) {
            if ($p !== 'google') {
                // Facebook does not tell us the address is confirmed: sign in with the password, then connect.
                social_fail('link_needed', ['provider' => $p, 'email' => $id['email']]);
            }
            q('INSERT INTO social_logins (provider, subject, user_id, email) VALUES (?, ?, ?, ?)', [$p, $id['subject'], (int) $byEmail['id'], $id['email']]);
            audit((int) $byEmail['id'], 'social_linked', (int) $byEmail['id'], ['provider' => $p, 'by' => 'confirmed_email']);
            if ($byEmail['status'] === 'pending_verification') {
                q("UPDATE users SET email_verified_at = COALESCE(email_verified_at, ?), status = 'active' WHERE id = ?", [now_utc(), (int) $byEmail['id']]);
            }
            $user = row('SELECT * FROM users WHERE id = ?', [(int) $byEmail['id']]);
        }
    }
    if ($user) {
        if (!in_array($user['status'], CAN_LOG_IN, true)) {
            audit(null, 'login_blocked', (int) $user['id'], ['status' => $user['status'], 'provider' => $p]);
            social_fail('blocked');
        }
        q('UPDATE users SET last_login_at = ?, failed_logins = 0, locked_until = NULL WHERE id = ?', [now_utc(), (int) $user['id']]);
        q('UPDATE social_logins SET last_used_at = ? WHERE provider = ? AND subject = ?', [now_utc(), $p, $id['subject']]);
        sign_in($user);
        audit((int) $user['id'], 'login', (int) $user['id'], ['provider' => $p]);
        social_go($st['next']);
    }
    if ($id['email'] === '') social_fail('no_email', ['provider' => $p]);
    // Someone new: they choose what to join on the sign-up page.
    $_SESSION['social_new'] = ['provider' => $p, 'subject' => $id['subject'], 'email' => $id['email'], 'name' => mb_substr(trim($id['name']), 0, 120), 'at' => time()];
    social_go('/account/register.html?' . http_build_query(['social' => $p, 'next' => $st['next']]
        + (preg_match('/^[a-z]+:[a-z]+$/', (string) $st['pick']) ? ['product' => explode(':', $st['pick'])[0], 'role' => explode(':', $st['pick'])[1]] : [])));
}

function social_new(): ?array
{
    $n = $_SESSION['social_new'] ?? null;
    return $n && time() - (int) $n['at'] < SOCIAL_NEW_SECONDS ? $n : null;
}

/** GET auth/social/pending: the Google/Facebook details waiting on the sign-up page. */
function r_social_pending(): never
{
    $n = social_new();
    ok(['pending' => $n ? ['provider' => $n['provider'], 'provider_name' => SOCIAL_NAMES[$n['provider']], 'email' => $n['email'], 'name' => $n['name']] : null]);
}

/** POST auth/social/complete: create the account for someone who came from Google/Facebook. */
function r_social_complete(): never
{
    rate_limit('register:' . client_ip(), 8, 3600);
    $n = social_new();
    if (!$n) fail(409, 'expired', 'This took too long. Please choose Google or Facebook again.');
    $name = str_in('full_name', 120);
    $phone = str_in('phone', 30);
    $product = str_in('product', 20);
    $role = str_in('role', 20);
    $errors = [];
    if (mb_strlen($name) < 2) $errors['full_name'] = 'Enter your full name.';
    if ($phone !== '' && !preg_match('/^\+?[0-9 ()-]{7,20}$/', $phone)) $errors['phone'] = 'Enter a valid phone number, or leave it empty.';
    if (!isset(PRODUCTS[$product]) || !in_array($role, PRODUCTS[$product]['roles'], true)) $errors['role'] = 'Choose what you are signing up for.';
    if (empty(input()['accept_terms'])) $errors['accept_terms'] = 'Please accept the terms and privacy policy.';
    if ($errors) fail(422, 'invalid', 'Please check the highlighted fields.', $errors);
    $details = clean_details($role, input()['details'] ?? []);
    if (row('SELECT 1 FROM users WHERE email = ?', [$n['email']]) || row('SELECT 1 FROM social_logins WHERE provider = ? AND subject = ?', [$n['provider'], $n['subject']])) {
        unset($_SESSION['social_new']);
        fail(409, 'exists', 'You already have an account. Sign in instead.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    q("INSERT INTO users (email, full_name, phone, password_hash, password_set, email_verified_at, status) VALUES (?, ?, ?, ?, 0, ?, 'active')",
        [$n['email'], $name, $phone ?: null, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), now_utc()]);
    $uid = (int) $pdo->lastInsertId();
    q('INSERT INTO memberships (user_id, product, role, status, details) VALUES (?, ?, ?, ?, ?)', [
        $uid, $product, $role, in_array($role, NEEDS_APPROVAL, true) ? 'pending' : 'approved', $details ? json_encode($details) : null,
    ]);
    q('INSERT INTO social_logins (provider, subject, user_id, email, last_used_at) VALUES (?, ?, ?, ?, ?)', [$n['provider'], $n['subject'], $uid, $n['email'], now_utc()]);
    audit($uid, 'register', $uid, ['product' => $product, 'role' => $role, 'provider' => $n['provider']]);
    $pdo->commit();
    unset($_SESSION['social_new']);
    notify_admins_of_pending($uid);
    $u = row('SELECT * FROM users WHERE id = ?', [$uid]);
    q('UPDATE users SET last_login_at = ? WHERE id = ?', [now_utc(), $uid]);
    sign_in($u);
    ok(session_payload());
}

/** POST me/social/unlink {provider} */
function r_social_unlink(): never
{
    $u = require_user();
    $p = str_in('provider', 20);
    $uid = (int) $u['id'];
    if (!(int) $u['password_set'] && (int) row('SELECT COUNT(*) n FROM social_logins WHERE user_id = ?', [$uid])['n'] <= 1) {
        fail(409, 'last_method', 'Choose a password first (use "Email me a link to set a password"), so you can still sign in.');
    }
    q('DELETE FROM social_logins WHERE user_id = ? AND provider = ?', [$uid, $p]);
    audit($uid, 'social_unlinked', $uid, ['provider' => $p]);
    ok(session_payload() + ['message' => (SOCIAL_NAMES[$p] ?? 'It') . ' disconnected.']);
}

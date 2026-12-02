<?php
/*
 * Rehohub's own phone apps (Rehohub Suite, AiPay, AiMove, GreenFed, AiRise; repo rehohub-apps).
 * Apps can't rely on browser cookies, so they sign in the same way as the website but carry the sign-in
 * as a token instead:
 * - Every request from an app sends "X-Rehohub-App: com.rehohub.<name>" and, once it has one,
 *   "Authorization: Bearer <token>" (and the same token as "X-Rehohub-Token", which shared hosts don't strip).
 *   Each reply carries the current token in "X-Rehohub-Session"; the app
 *   keeps the latest one (it changes when someone signs in or out, like the website's cookie).
 * - Only the apps' own addresses may call the API from outside the website (CORS allowlist below, extra
 *   ones in the settings file as 'app_origins'). Other websites still can't.
 * - App sign-ins last 60 days without use (the website's last 8 hours) and are kept in their own folder
 *   (api/storage/app-sessions), so the website's shorter clean-up never signs app users out. Signing out,
 *   changing the password or an administrator blocking the account ends them, as on the website.
 * - Pictures, videos and documents are opened by the phone's own player, which can't send headers, so for
 *   GET requests the token may also come as ?rh_app=<token>.
 */
declare(strict_types=1);

const APP_SESSION_SECONDS = 60 * 86400;
const APP_IDS = ['com.rehohub.suite', 'com.rehohub.aipay', 'com.rehohub.aimove', 'com.rehohub.greenfed', 'com.rehohub.airise'];

function app_origins(): array
{
    $extra = (array) (config()['app_origins'] ?? []);
    return array_values(array_unique(array_merge(['capacitor://localhost', 'https://localhost', 'http://localhost', 'ionic://localhost'], $extra)));
}

/** The app making this request ('com.rehohub.aipay'...), or null for the website. */
function app_client(): ?string
{
    static $id = false;
    if ($id !== false) return $id;
    $want = (string) ($_SERVER['HTTP_X_REHOHUB_APP'] ?? ($_GET['rh_app_id'] ?? ''));
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    // Media opened by the phone (no Origin header) may name the app in the address instead.
    $fromApp = $origin === '' ? isset($_GET['rh_app']) : in_array($origin, app_origins(), true);
    return $id = (in_array($want, APP_IDS, true) && $fromApp) ? $want : null;
}

/** CORS for the apps: answers the browser's pre-flight check and allows only the apps' own addresses. */
function app_cors(): void
{
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '' || !in_array($origin, app_origins(), true)) return;
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, Authorization, X-Rehohub-App, X-Rehohub-Token');
    header('Access-Control-Expose-Headers: X-Rehohub-Session');
    header('Access-Control-Max-Age: 86400');
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function app_session_dir(): string
{
    $dir = (string) (config()['app_session_dir'] ?? '') ?: dirname(__DIR__) . '/storage/app-sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    return $dir;
}

/** Called before session_start() for app requests: token instead of cookie, own folder, 60-day life. */
function app_session_prepare(): void
{
    ini_set('session.use_cookies', '0');
    ini_set('session.use_only_cookies', '0');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) APP_SESSION_SECONDS);
    session_save_path(app_session_dir());
    // Many shared hosts drop the Authorization header before PHP sees it, so the apps also send X-Rehohub-Token.
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    $tok = (string) ($_SERVER['HTTP_X_REHOHUB_TOKEN'] ?? '');
    if ($tok === '' && preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) $tok = $m[1];
    if ($tok === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') $tok = (string) ($_GET['rh_app'] ?? '');
    // Strict mode (set in start_session) refuses a token the server never issued and starts a fresh session.
    if (preg_match('/^[A-Za-z0-9,-]{22,128}$/', $tok)) session_id($tok);
}

/** Adds the current token to a reply for an app. */
function app_session_header(): void
{
    if (app_client() && session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        header('X-Rehohub-Session: ' . session_id());
    }
}

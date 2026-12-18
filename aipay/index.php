<?php
/*
 * AiPay short store links: www.rehohub.com/aipay/<handle>, e.g. www.rehohub.com/aipay/funmis-closet.
 * aipay/.htaccess sends every /aipay/<handle> here. This page only reads: it looks up which store the
 * handle belongs to, gives link previews (WhatsApp, Facebook, X ...) the store's name, description and logo,
 * then sends the visitor to the store in the AiPay app (products/aipay.html#/shop/<handle>).
 * An old handle (the seller renamed their link) is sent on to the store's current link.
 */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

require dirname(__DIR__) . '/api/lib/core.php';
require dirname(__DIR__) . '/api/lib/aipay.php';

$raw = isset($_GET['h']) && is_string($_GET['h']) ? strtolower(trim($_GET['h'])) : '';
$handle = preg_match('/^[a-z0-9-]{1,60}$/', $raw) ? $raw : '';
$base = rtrim((string) (config()['site_url'] ?? ''), '/');
$base = $base !== '' ? $base : 'https://www.rehohub.com';
// The site's own folder ("/" on www.rehohub.com), so links work with or without a slash after the handle.
$root = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/aipay/index.php'), 2)), '/') . '/';
$app = $root . 'products/aipay.html';

if ($handle === '') {
    header('Location: ' . $app . '#/store', true, 302);
    exit;
}

$store = null;
try {
    $found = aipay_find_handle($handle);
    if ($found && $found['handle'] !== $handle) {
        header('Location: ' . $root . 'aipay/' . $found['handle'], true, 301); // an earlier handle: go to the store's link now
        exit;
    }
    if ($found && aipay_is_live($found['user_id'])) {
        $store = aipay_store($found['user_id']);
    }
} catch (Throwable $e) {
    error_log('aipay link: ' . $e->getMessage()); // still open the app, which explains what went wrong
}

$e = fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$target = $app . '#/shop/' . $handle;
if ($store) {
    $title = $store['business_name'] . ' on AiPay';
    $where = trim(implode(', ', array_filter([(string) $store['city'], (string) $store['state']])));
    $desc = trim((string) $store['about']) !== ''
        ? (string) $store['about']
        : ($store['category'] ? $store['category'] . ' store' : 'A store') . ($where !== '' ? " in $where" : '') . '. Shop and pay safely on AiPay.';
    if (mb_strlen($desc) > 200) $desc = rtrim(mb_substr($desc, 0, 197)) . '...';
    $image = $store['logo_id'] ? $base . '/api/aipay/image?id=' . (int) $store['logo_id'] : $base . '/assets/img/aipay/mark-1024.png';
} else {
    http_response_code(404);
    $title = 'AiPay store';
    $desc = 'This store is not open on AiPay right now. Browse other stores on AiPay by Rehohub.';
    $image = $base . '/assets/img/aipay/mark-1024.png';
    $target = $app . '#/store';
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'none'; img-src 'self' https: data:; style-src 'unsafe-inline'; script-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title) ?></title>
<meta name="description" content="<?= $e($desc) ?>">
<link rel="canonical" href="<?= $e($base . '/aipay/' . $handle) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="AiPay by Rehohub">
<meta property="og:title" content="<?= $e($title) ?>">
<meta property="og:description" content="<?= $e($desc) ?>">
<meta property="og:url" content="<?= $e($base . '/aipay/' . $handle) ?>">
<meta property="og:image" content="<?= $e($image) ?>">
<meta name="twitter:card" content="summary">
<meta http-equiv="refresh" content="0; url=<?= $e($target) ?>">
<style>body{font:16px/1.5 system-ui,sans-serif;margin:0;display:grid;place-items:center;min-height:100vh;color:#0e2240}a{color:#1760BA;font-weight:600}</style>
</head>
<body>
<p>Opening <a href="<?= $e($target) ?>"><?= $e($store ? $store['business_name'] : 'AiPay') ?></a>...</p>
<script>location.replace(<?= json_encode($target, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>);</script>
</body>
</html>

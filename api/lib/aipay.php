<?php
/*
 * AiPay store: stores, products, orders, payments by bank transfer, notifications and images.
 * Included by api/index.php. Uses the shared Rehohub accounts: a merchant is a user with an AiPay
 * "merchant" membership, a buyer is a user with an AiPay "customer" membership.
 *
 * Money: AiPay does not hold money yet. Buyers pay the store by bank transfer to the account
 * the merchant gave, say they've sent it, and the merchant confirms it arrived. Merchants pay the
 * one-off account review fee to Rehohub the same way, and an AiPay administrator confirms it.
 * Card payments need a payment provider and are not offered yet.
 */
declare(strict_types=1);

const AIPAY_FEE = 10000; // naira, one-off account review fee for merchants
const AIPAY_FEE_ACCOUNT = ['account_name' => 'Rehohub Ltd', 'bank_name' => 'Moniepoint', 'account_number' => '8105412715'];
const AIPAY_CATEGORIES = [
    'Foods & Drinks', 'Fashion', 'Electronics', 'Phones & Gadgets', 'Make-up & Beauty',
    'Home & Kitchen', 'Groceries', 'Books & Stationery', 'Health', 'Others',
];
const AIPAY_STATES = [
    'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Delta',
    'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'FCT Abuja', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina',
    'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers',
    'Sokoto', 'Taraba', 'Yobe', 'Zamfara',
];
// Delivery by AiPay: same city, same state, another state (naira). Pick-up is free.
const AIPAY_DELIVERY_FEES = ['city' => 1500, 'state' => 2500, 'country' => 5000];
const AIPAY_SETTINGS = [
    'orderNew' => true, 'orderPaid' => true, 'orderStatus' => true, 'productLow' => true,
    'productSold' => true, 'salesEmail' => false, 'dashWeekly' => false, 'screen' => true, 'email' => true,
];
const AIPAY_ORDER_STATUSES = ['awaiting_payment', 'payment_sent', 'processing', 'ready', 'shipped', 'delivered', 'cancelled'];
// Digital products (e-books, audiobooks): the file is kept privately on the server (api/lib/uploads.php)
// and the buyer downloads it from their order once the seller confirms the payment.
const AIPAY_DIGITAL_EXTS = ['pdf', 'epub', 'mobi', 'azw3', 'mp3', 'm4a', 'm4b'];
const AIPAY_DIGITAL_STOCK = 1000000; // digital products never run out
const AIPAY_PAID = ['processing', 'ready', 'shipped', 'delivered'];
// Influencers: 1 point for every NGN 100 of goods bought through their link (once the seller confirms payment).
const AIPAY_REF_PER = 100;
const AIPAY_REF_DAYS = 30; // how long a link is remembered in the buyer's browser

// ------------------------------------------------------------------ helpers
function aipay_membership(int $uid, string $role): ?array
{
    return row("SELECT id, status, details FROM memberships WHERE user_id = ? AND product = 'aipay' AND role = ?", [$uid, $role]);
}

function aipay_is_admin(int $uid): bool
{
    return in_array('aipay', admin_products($uid), true);
}

function aipay_store(int $uid): ?array
{
    return row('SELECT * FROM aipay_stores WHERE user_id = ?', [$uid]);
}

function aipay_is_live(int $uid): bool
{
    $m = aipay_membership($uid, 'merchant');
    $s = aipay_store($uid);
    return $m && $m['status'] === 'approved' && $s && $s['fee_status'] === 'confirmed';
}

/** A signed-in merchant (approved or still under review). Suspended or rejected merchants can't manage a store. */
function aipay_require_merchant(): array
{
    $u = require_user();
    $m = aipay_membership((int) $u['id'], 'merchant');
    if (!$m || !in_array($m['status'], ['pending', 'approved'], true)) {
        fail(403, 'forbidden', 'This is for AiPay merchants. Apply to sell on AiPay from My account.');
    }
    return $u;
}

/** A signed-in buyer. Shopper access is approved automatically, so it is added on first use. */
function aipay_require_buyer(): array
{
    $u = require_user();
    $uid = (int) $u['id'];
    $m = aipay_membership($uid, 'customer');
    if (!$m) {
        q("INSERT INTO memberships (user_id, product, role, status) VALUES (?, 'aipay', 'customer', 'approved')", [$uid]);
        audit($uid, 'apply', $uid, ['product' => 'aipay', 'role' => 'customer', 'auto' => true]);
    } elseif ($m['status'] !== 'approved') {
        fail(403, 'forbidden', 'Your AiPay shopper access is suspended. Contact info@rehohub.com.');
    }
    return $u;
}

function aipay_note(int $uid, string $text, string $kind = 'info'): void
{
    $prefs = aipay_prefs($uid);
    if (empty($prefs['settings']['screen'])) {
        return;
    }
    q('INSERT INTO aipay_notes (user_id, text, kind) VALUES (?, ?, ?)', [$uid, mb_substr($text, 0, 300), $kind]);
}

function aipay_prefs(int $uid): array
{
    $r = row('SELECT settings, address FROM aipay_prefs WHERE user_id = ?', [$uid]);
    $settings = AIPAY_SETTINGS;
    foreach (($r && $r['settings'] ? (json_decode($r['settings'], true) ?: []) : []) as $k => $v) {
        if (array_key_exists($k, AIPAY_SETTINGS)) {
            $settings[$k] = (bool) $v;
        }
    }
    return ['settings' => $settings, 'address' => $r && $r['address'] ? (json_decode($r['address'], true) ?: null) : null];
}

function aipay_mail(int $uid, string $subject, string $body): void
{
    $prefs = aipay_prefs($uid);
    if (empty($prefs['settings']['email'])) {
        return;
    }
    $u = row('SELECT email, full_name FROM users WHERE id = ?', [$uid]);
    if ($u) {
        send_mail($u['email'], $subject, "Hello {$u['full_name']},\n\n$body\n\nOpen AiPay: " . site_url('products/aipay.html'));
    }
}

function naira(int $n): string
{
    return 'NGN ' . number_format($n);
}

/** Reads a field from an object inside the JSON body (e.g. address.city), cleaned like str_in. */
function sub_in(array $src, string $key, int $max): string
{
    $v = $src[$key] ?? '';
    if (!is_string($v) && !is_int($v)) {
        return '';
    }
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', trim((string) $v)) ?? '';
    return mb_substr($v, 0, $max);
}

function int_in(string $key): int
{
    $v = input()[$key] ?? 0;
    return is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : 0;
}

function aipay_store_public(array $s): array
{
    return [
        'business_name' => $s['business_name'], 'category' => $s['category'], 'city' => $s['city'], 'state' => $s['state'],
        'about' => $s['about'], 'logo_id' => $s['logo_id'] ? (int) $s['logo_id'] : null,
    ];
}

// ------------------------------------------------------------------ short store links: www.rehohub.com/aipay/<handle>
// Words a store can't use as its handle (they are, or may become, pages of the site).
const AIPAY_RESERVED_HANDLES = ['about', 'account', 'admin', 'aipay', 'aimove', 'airise', 'api', 'app', 'assets', 'cart', 'checkout',
    'contact', 'dashboard', 'edit', 'greenfed', 'help', 'home', 'index', 'influencer', 'login', 'logout', 'new', 'orders', 'privacy',
    'products', 'profile', 'r', 'register', 'rehohub', 'rheti', 's', 'sales', 'settings', 'shop', 'signin', 'signup', 'store', 'stores',
    'support', 'terms', 'www'];

/** True once migration 019 has added the handle column (until then, stores simply have no short link). */
function aipay_links_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = (bool) row("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'aipay_stores' AND column_name = 'handle'")
            && (bool) row("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'aipay_store_links'");
    }
    return $ready;
}

/** "Funmi's Closet" -> "funmis-closet": lower case letters, digits and single hyphens, at most 40 characters. */
function aipay_slug(string $text): string
{
    $t = mb_strtolower(trim($text));
    $a = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) : false;
    $t = is_string($a) && $a !== '' ? strtolower($a) : $t;
    $t = preg_replace("/['\x{2019}`]+/u", '', $t) ?? '';        // apostrophes join the word: funmi's -> funmis
    $t = preg_replace('/[^a-z0-9]+/', '-', $t) ?? '';
    $t = trim($t, '-');
    if (strlen($t) > 40) {
        $t = rtrim(substr($t, 0, 40), '-');
    }
    return $t;
}

/** Why a handle can't be used, or '' if it has the right shape. Says nothing about whether it is taken. */
function aipay_handle_problem(string $h): string
{
    if (strlen($h) < 3 || strlen($h) > 40) return 'Use 3 to 40 characters.';
    if (!preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $h) || str_contains($h, '--')) {
        return 'Use small letters, numbers and single hyphens only, e.g. funmis-closet.';
    }
    if (in_array($h, AIPAY_RESERVED_HANDLES, true)) return 'That word is kept for Rehohub. Choose another.';
    return '';
}

/** True if another store has this handle now or had it before (old links stay with their store). */
function aipay_handle_taken(string $h, int $uid): bool
{
    $r = row('SELECT user_id FROM aipay_store_links WHERE handle = ?', [$h]);
    if ($r) return (int) $r['user_id'] !== $uid;
    $s = row('SELECT user_id FROM aipay_stores WHERE handle = ?', [$h]);
    return $s && (int) $s['user_id'] !== $uid;
}

/** A free handle for a store: its name, then name-city, then name-2, name-3 ... */
function aipay_suggest_handle(int $uid, string $name, string $city = ''): string
{
    $base = aipay_slug($name);
    if (strlen($base) < 3 || in_array($base, AIPAY_RESERVED_HANDLES, true)) {
        $base = aipay_slug($base . ' store');
    }
    $tries = [$base];
    $c = aipay_slug($city);
    if ($c !== '' && !str_ends_with($base, '-' . $c)) $tries[] = aipay_slug($base . ' ' . $c);
    for ($i = 2; $i <= 30; $i++) $tries[] = rtrim(substr($base, 0, 36), '-') . '-' . $i;
    foreach ($tries as $h) {
        if (aipay_handle_problem($h) === '' && !aipay_handle_taken($h, $uid)) return $h;
    }
    return 'store-' . $uid;
}

/** Gives the store this handle and remembers it, so the link keeps working even after a later rename. */
function aipay_set_handle(int $uid, string $h): bool
{
    q('INSERT IGNORE INTO aipay_store_links (handle, user_id, created_at) VALUES (?, ?, ?)', [$h, $uid, now_utc()]);
    $r = row('SELECT user_id FROM aipay_store_links WHERE handle = ?', [$h]);
    if (!$r || (int) $r['user_id'] !== $uid) return false; // someone else got it a moment ago
    q('UPDATE aipay_stores SET handle = ? WHERE user_id = ?', [$h, $uid]);
    return true;
}

/** The store's handle, giving it one first if it has none yet (stores opened before short links existed). */
function aipay_ensure_handle(array $s): ?string
{
    if (!aipay_links_ready()) return null;
    if (!empty($s['handle'])) return (string) $s['handle'];
    $uid = (int) $s['user_id'];
    for ($i = 0; $i < 3; $i++) {
        $h = aipay_suggest_handle($uid, (string) $s['business_name'], (string) ($s['city'] ?? ''));
        if (aipay_set_handle($uid, $h)) return $h;
    }
    return null;
}

/** Which store a handle (current or earlier) belongs to: ['user_id' => .., 'handle' => its current handle]. */
function aipay_find_handle(string $h): ?array
{
    $h = strtolower(trim($h));
    if ($h === '' || strlen($h) > 40 || !preg_match('/^[a-z0-9-]+$/', $h) || !aipay_links_ready()) return null;
    $s = row('SELECT user_id, handle FROM aipay_stores WHERE handle = ?', [$h]);
    if (!$s) {
        $l = row('SELECT user_id FROM aipay_store_links WHERE handle = ?', [$h]);
        $s = $l ? row('SELECT user_id, handle FROM aipay_stores WHERE user_id = ?', [(int) $l['user_id']]) : null;
    }
    return $s ? ['user_id' => (int) $s['user_id'], 'handle' => (string) ($s['handle'] ?: $h)] : null;
}

function aipay_order_out(array $o, bool $withBank = false): array
{
    $items = q('SELECT product_id, name, price, qty, image_id FROM aipay_order_items WHERE order_id = ?', [(int) $o['id']])->fetchAll();
    $files = [];
    foreach (q('SELECT of.product_id, f.name, f.size FROM aipay_order_files of JOIN aipay_files f ON f.id = of.file_id WHERE of.order_id = ?', [(int) $o['id']])->fetchAll() as $f) {
        $files[(int) $f['product_id']] = $f;
    }
    $out = [
        'id' => (int) $o['id'], 'code' => $o['code'], 'merchant_id' => (int) $o['merchant_id'], 'status' => $o['status'], 'delivery' => $o['delivery'],
        'address' => $o['address'] ? (json_decode($o['address'], true) ?: null) : null,
        'subtotal' => (int) $o['subtotal'], 'delivery_fee' => (int) $o['delivery_fee'], 'total' => (int) $o['total'],
        'pay_sender' => $o['pay_sender'], 'pay_bank' => $o['pay_bank'], 'paid_at' => $o['paid_at'],
        'cancel_note' => $o['cancel_note'], 'created_at' => $o['created_at'], 'updated_at' => $o['updated_at'],
        'items' => array_map(function ($i) use ($files, $o) {
            $f = $i['product_id'] ? ($files[(int) $i['product_id']] ?? null) : null;
            return [
                'product_id' => $i['product_id'] ? (int) $i['product_id'] : null, 'name' => $i['name'],
                'price' => (int) $i['price'], 'qty' => (int) $i['qty'], 'image_id' => $i['image_id'] ? (int) $i['image_id'] : null,
                'digital' => (bool) $f, 'format' => $f ? strtoupper(pathinfo($f['name'], PATHINFO_EXTENSION)) : null, 'file_size' => $f ? (int) $f['size'] : null,
                'download' => $f && in_array($o['status'], AIPAY_PAID, true),
            ];
        }, $items),
    ];
    if ($o['delivery'] === 'delivery') {
        $me = current_user();
        $out['aimove'] = amp_out(amp_job('aipay', (int) $o['id']), $me && (int) $me['id'] === (int) $o['buyer_id']);
    }
    if (isset($o['buyer_name'])) {
        $out['buyer_name'] = $o['buyer_name'];
        $out['buyer_phone'] = $o['buyer_phone'] ?? null;
    }
    if (isset($o['store_name'])) {
        $out['store_name'] = $o['store_name'];
    }
    if ($withBank) {
        $s = aipay_store((int) $o['merchant_id']);
        $out['pay_to'] = $s ? ['account_name' => $s['account_name'], 'bank_name' => $s['bank_name'], 'account_number' => $s['account_number']] : null;
    }
    return $out;
}

function aipay_points(int $total, int $per): int
{
    return intdiv($total, $per);
}

/** Monthly totals of paid orders for one merchant or buyer, for the dashboard chart and points. */
function aipay_monthly(string $col, int $uid, int $year): array
{
    $rows = q("SELECT MONTH(paid_at) m, SUM(total) t FROM aipay_orders
               WHERE $col = ? AND paid_at IS NOT NULL AND status <> 'cancelled' AND YEAR(paid_at) = ? GROUP BY MONTH(paid_at)", [$uid, $year])->fetchAll();
    $out = array_fill(0, 12, 0);
    foreach ($rows as $r) {
        $out[(int) $r['m'] - 1] = (int) $r['t'];
    }
    return $out;
}

function aipay_points_summary(string $col, int $uid, int $per): array
{
    $total = (int) (row("SELECT COALESCE(SUM(total), 0) t FROM aipay_orders WHERE $col = ? AND paid_at IS NOT NULL AND status <> 'cancelled'", [$uid])['t']);
    $month = fn (string $from, string $to) => (int) (row(
        "SELECT COALESCE(SUM(total), 0) t FROM aipay_orders WHERE $col = ? AND paid_at IS NOT NULL AND status <> 'cancelled' AND paid_at >= ? AND paid_at < ?",
        [$uid, $from, $to]
    )['t']);
    $thisStart = gmdate('Y-m-01 00:00:00');
    $lastStart = gmdate('Y-m-01 00:00:00', strtotime('first day of last month'));
    $nextStart = gmdate('Y-m-01 00:00:00', strtotime('first day of next month'));
    $now = aipay_points($month($thisStart, $nextStart), $per);
    $last = aipay_points($month($lastStart, $thisStart), $per);
    return ['points' => aipay_points($total, $per), 'delta' => $last ? (int) round(($now - $last) / $last * 100) : ($now ? 100 : 0), 'spent' => $total];
}

// ------------------------------------------------------------------ images
/** Upload one image (JPEG, PNG or WebP, max 1.5 MB). The page shrinks photos before sending. */
function r_aipay_image_upload(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    $m = aipay_membership($uid, 'merchant');
    if (!$m || !in_array($m['status'], ['pending', 'approved'], true)) {
        fail(403, 'forbidden', 'Only AiPay merchants can upload pictures.');
    }
    rate_limit('aipay-image:' . $uid, 60, 3600);
    $raw = file_get_contents('php://input', false, null, 0, 2200000) ?: '';
    $body = json_decode($raw, true);
    $data = is_array($body) ? (string) ($body['data'] ?? '') : '';
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $data, $mm)) {
        fail(422, 'invalid', 'Choose a JPG, PNG or WebP picture.');
    }
    $bin = base64_decode($mm[2], true);
    if ($bin === false || strlen($bin) > 1500000) {
        fail(422, 'invalid', 'That picture is too large. Use one under 1.5 MB.');
    }
    $info = @getimagesizefromstring($bin);
    $allowed = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
    if (!$info || !isset($allowed[$info[2]]) || $info[0] < 1 || $info[1] < 1 || $info[0] > 5000 || $info[1] > 5000) {
        fail(422, 'invalid', 'That file is not a picture we can use. Choose a JPG, PNG or WebP picture.');
    }
    if ((int) row('SELECT COUNT(*) n FROM aipay_images WHERE owner_id = ?', [$uid])['n'] >= 500) {
        fail(422, 'invalid', 'You have uploaded the maximum number of pictures. Remove some products first.');
    }
    q('INSERT INTO aipay_images (owner_id, mime, data) VALUES (?, ?, ?)', [$uid, $allowed[$info[2]], $bin]);
    ok(['id' => (int) db()->lastInsertId()]);
}

/** Pictures of products and store logos are public, like the store itself. */
function r_aipay_image(): never
{
    $id = (int) ($_GET['id'] ?? 0);
    $r = $id > 0 ? row('SELECT mime, data FROM aipay_images WHERE id = ?', [$id]) : null;
    if (!$r || !in_array($r['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        fail(404, 'not_found', 'Not found.');
    }
    header('Content-Type: ' . $r['mime']);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Content-Disposition: inline');
    header('Content-Length: ' . strlen($r['data']));
    echo $r['data'];
    exit;
}

// ------------------------------------------------------------------ influencers
function aipay_is_influencer(int $uid): bool
{
    $m = aipay_membership($uid, 'influencer');
    return $m && $m['status'] === 'approved'
        && (bool) row("SELECT 1 FROM users WHERE id = ? AND status IN ('active', 'warning')", [$uid]);
}

/** Points, visits and purchases made through an influencer's link. Buyers stay anonymous. */
function aipay_influencer_summary(int $uid): array
{
    $paid = "FROM aipay_referrals r JOIN aipay_orders o ON o.id = r.order_id WHERE r.influencer_id = ? AND o.paid_at IS NOT NULL AND o.status <> 'cancelled'";
    $sum = fn (string $extra = '', array $args = []) => (int) row("SELECT COALESCE(SUM(o.subtotal), 0) t $paid $extra", array_merge([$uid], $args))['t'];
    $thisStart = gmdate('Y-m-01 00:00:00');
    $lastStart = gmdate('Y-m-01 00:00:00', strtotime('first day of last month'));
    $now = intdiv($sum('AND o.paid_at >= ?', [$thisStart]), AIPAY_REF_PER);
    $last = intdiv($sum('AND o.paid_at >= ? AND o.paid_at < ?', [$lastStart, $thisStart]), AIPAY_REF_PER);
    $total = $sum();
    $u = row('SELECT full_name FROM users WHERE id = ?', [$uid]);
    return [
        'code' => $uid, 'slug' => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($u['full_name'] ?? 'me')), '-'),
        'points' => ['points' => intdiv($total, AIPAY_REF_PER), 'delta' => $last ? (int) round(($now - $last) / $last * 100) : ($now ? 100 : 0), 'spent' => $total],
        'per' => AIPAY_REF_PER, 'days' => AIPAY_REF_DAYS,
        'visits' => (int) row('SELECT COALESCE(SUM(visits), 0) n FROM aipay_ref_visits WHERE influencer_id = ?', [$uid])['n'],
        'visits30' => (int) row('SELECT COALESCE(SUM(visits), 0) n FROM aipay_ref_visits WHERE influencer_id = ? AND day >= ?', [$uid, gmdate('Y-m-d', time() - 30 * 86400)])['n'],
        'purchases' => (int) row("SELECT COUNT(*) n $paid", [$uid])['n'],
        'recent' => array_map(fn ($o) => ['store' => $o['business_name'] ?: 'AiPay store', 'amount' => (int) $o['subtotal'], 'status' => $o['status'],
            'points' => $o['paid_at'] && $o['status'] !== 'cancelled' ? intdiv((int) $o['subtotal'], AIPAY_REF_PER) : 0, 'at' => $o['created_at']],
            q('SELECT o.subtotal, o.status, o.paid_at, o.created_at, s.business_name FROM aipay_referrals r JOIN aipay_orders o ON o.id = r.order_id
               LEFT JOIN aipay_stores s ON s.user_id = o.merchant_id WHERE r.influencer_id = ? ORDER BY o.id DESC LIMIT 30', [$uid])->fetchAll()),
    ];
}

/** Someone opened an influencer's link: count the visit and tell the page whose link it is. Public. */
function r_aipay_ref(): never
{
    rate_limit('aipay-ref:' . client_ip(), 120, 3600);
    $id = int_in('code');
    if (!$id || !aipay_is_influencer($id)) {
        ok(['valid' => false]);
    }
    $seen = $_SESSION['aipay_ref_seen'] ?? [];
    if (!in_array($id, $seen, true) && count($seen) < 200) {
        $seen[] = $id;
        $_SESSION['aipay_ref_seen'] = $seen;
        q('INSERT INTO aipay_ref_visits (influencer_id, day, visits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE visits = visits + 1', [$id, gmdate('Y-m-d')]);
    }
    $name = row('SELECT full_name FROM users WHERE id = ?', [$id])['full_name'] ?? '';
    ok(['valid' => true, 'code' => $id, 'name' => explode(' ', $name)[0], 'days' => AIPAY_REF_DAYS]);
}

// ------------------------------------------------------------------ digital products: files
function aipay_files_cfg(): array
{
    $c = config()['aipay'] ?? [];
    return ['dir' => up_dir('aipay'), 'max' => max(1, (int) ($c['max_upload_mb'] ?? 100)) * 1048576,
        'quota' => max(1, (int) ($c['merchant_quota_mb'] ?? 2000)) * 1048576];
}

function r_aipay_file_start(): never
{
    $u = aipay_require_merchant();
    rate_limit('aipay-file:' . $u['id'], 100, 3600);
    $c = aipay_files_cfg();
    ok(up_start('aipay_files', $c['dir'], (int) $u['id'], AIPAY_DIGITAL_EXTS, $c['max'], $c['quota'],
        'Use a PDF, EPUB, MOBI or AZW3 e-book, or an MP3, M4A or M4B audiobook.'));
}

function r_aipay_file_chunk(): never
{
    $u = aipay_require_merchant();
    ok(up_chunk('aipay_files', aipay_files_cfg()['dir'], (int) $u['id']));
}

/** The buyer downloads a digital product from a paid order; the seller can download their own file. */
function r_aipay_download(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    rate_limit('aipay-dl:' . $uid, 100, 3600);
    $pid = (int) ($_GET['product'] ?? 0);
    $f = null;
    if (isset($_GET['code'])) {
        $o = aipay_find_order('buyer_id', $uid);
        if (!in_array($o['status'], AIPAY_PAID, true)) fail(403, 'forbidden', 'Your download is ready once the store confirms your payment.');
        $f = row('SELECT f.* FROM aipay_order_files of JOIN aipay_files f ON f.id = of.file_id WHERE of.order_id = ? AND of.product_id = ?', [(int) $o['id'], $pid]);
    } else {
        $f = row('SELECT f.* FROM aipay_downloads d JOIN aipay_files f ON f.id = d.file_id JOIN aipay_products p ON p.id = d.product_id
                  WHERE d.product_id = ? AND p.merchant_id = ?', [$pid, $uid]);
    }
    if (!$f || (int) $f['received'] !== (int) $f['size']) fail(404, 'not_found', 'File not found.');
    up_send(aipay_files_cfg()['dir'], $f, true);
}

// ------------------------------------------------------------------ me
function r_aipay_me(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    $prefs = aipay_prefs($uid);
    $out = [
        'settings' => $prefs['settings'], 'address' => $prefs['address'],
        'unread' => (int) row('SELECT COUNT(*) n FROM aipay_notes WHERE user_id = ? AND read_at IS NULL', [$uid])['n'],
        'categories' => AIPAY_CATEGORIES, 'states' => AIPAY_STATES, 'delivery_fees' => AIPAY_DELIVERY_FEES,
        'fee' => ['amount' => AIPAY_FEE] + AIPAY_FEE_ACCOUNT,
        'buyer' => aipay_points_summary('buyer_id', $uid, 100),
        'store' => null,
    ];
    if (aipay_is_influencer($uid)) {
        $out['influencer'] = aipay_influencer_summary($uid);
    }
    $m = aipay_membership($uid, 'merchant');
    if ($m) {
        $s = aipay_store($uid);
        $out['merchant'] = ['status' => $m['status'], 'details' => $m['details'] ? (json_decode($m['details'], true) ?: []) : []];
        if ($s) {
            unset($s['fee_reviewed_by']);
            $s['live'] = $m['status'] === 'approved' && $s['fee_status'] === 'confirmed';
            $s['views'] = (int) $s['views'];
            $s['logo_id'] = $s['logo_id'] ? (int) $s['logo_id'] : null;
            $s['handle'] = aipay_ensure_handle($s);
            $out['store'] = $s;
            $out['seller'] = aipay_points_summary('merchant_id', $uid, 1000);
        }
    }
    ok($out);
}

function r_aipay_prefs(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    $in = input();
    $cur = aipay_prefs($uid);
    $settings = $cur['settings'];
    if (isset($in['settings']) && is_array($in['settings'])) {
        foreach ($in['settings'] as $k => $v) {
            if (array_key_exists($k, AIPAY_SETTINGS)) {
                $settings[$k] = (bool) $v;
            }
        }
    }
    $address = $cur['address'];
    if (isset($in['address']) && is_array($in['address'])) {
        $address = aipay_clean_address($in['address']);
    }
    q('INSERT INTO aipay_prefs (user_id, settings, address) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE settings = VALUES(settings), address = VALUES(address)', [
        $uid, json_encode($settings), $address ? json_encode($address) : null,
    ]);
    ok(['settings' => $settings, 'address' => $address]);
}

function aipay_clean_address(array $a): array
{
    $out = [
        'street' => sub_in($a, 'street', 200), 'city' => sub_in($a, 'city', 80),
        'state' => sub_in($a, 'state', 40), 'phone' => sub_in($a, 'phone', 30),
    ];
    $errors = [];
    if (mb_strlen($out['street']) < 5) {
        $errors['street'] = 'Enter the street address.';
    }
    if (mb_strlen($out['city']) < 2) {
        $errors['city'] = 'Enter the city or town.';
    }
    if (!in_array($out['state'], AIPAY_STATES, true)) {
        $errors['state'] = 'Choose the state.';
    }
    if (!preg_match('/^\+?[0-9 ()-]{7,20}$/', $out['phone'])) {
        $errors['phone'] = 'Enter a phone number the rider can call.';
    }
    if ($errors) {
        fail(422, 'invalid', 'Please check the delivery address.', $errors);
    }
    return $out;
}

// ------------------------------------------------------------------ notifications
function r_aipay_notes(): never
{
    $u = require_user();
    $rows = q('SELECT id, text, kind, read_at, created_at FROM aipay_notes WHERE user_id = ? ORDER BY id DESC LIMIT 100', [(int) $u['id']])->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
    }
    ok(['items' => $rows]);
}

function r_aipay_notes_update(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    $action = str_in('action', 10);
    $id = int_in('id');
    if ($action === 'read') {
        $id ? q('UPDATE aipay_notes SET read_at = COALESCE(read_at, ?) WHERE id = ? AND user_id = ?', [now_utc(), $id, $uid])
            : q('UPDATE aipay_notes SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now_utc(), $uid]);
    } elseif ($action === 'delete') {
        $id ? q('DELETE FROM aipay_notes WHERE id = ? AND user_id = ?', [$id, $uid]) : q('DELETE FROM aipay_notes WHERE user_id = ?', [$uid]);
    } else {
        fail(422, 'invalid', 'Unknown action.');
    }
    ok();
}

// ------------------------------------------------------------------ store (public)
function aipay_live_sql(): string
{
    return "JOIN aipay_stores s ON s.user_id = p.merchant_id AND s.fee_status = 'confirmed'
            JOIN memberships mm ON mm.user_id = p.merchant_id AND mm.product = 'aipay' AND mm.role = 'merchant' AND mm.status = 'approved'
            JOIN users su ON su.id = p.merchant_id AND su.status IN ('active', 'warning')";
}

function aipay_download_of(int $productId): ?array
{
    return row('SELECT f.* FROM aipay_downloads d JOIN aipay_files f ON f.id = d.file_id WHERE d.product_id = ?', [$productId]);
}

const AIPAY_MAX_PHOTOS = 5; // photos per product (at least 1)

/** True once migration 020 has added aipay_products.images (until then, products have one photo). */
function aipay_photos_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = (bool) row("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'aipay_products' AND column_name = 'images'");
    }
    return $ready;
}

/** A product's photo ids in order, the main photo first. Products from before multiple photos have just image_id. */
function aipay_product_photos(array $p): array
{
    $ids = [];
    foreach (explode(',', (string) ($p['images'] ?? '')) as $x) {
        if (ctype_digit(trim($x)) && (int) $x > 0) $ids[] = (int) $x;
    }
    if (!$ids && !empty($p['image_id'])) $ids = [(int) $p['image_id']];
    return array_slice(array_values(array_unique($ids)), 0, AIPAY_MAX_PHOTOS);
}

function aipay_product_out(array $p, bool $owner = false): array
{
    $f = aipay_download_of((int) $p['id']);
    $out = [
        'id' => (int) $p['id'], 'name' => $p['name'], 'category' => $p['category'], 'price' => (int) $p['price'],
        'stock' => $f ? 1 : (int) $p['stock'], 'description' => $p['description'], 'image_id' => $p['image_id'] ? (int) $p['image_id'] : null,
        'images' => aipay_product_photos($p),
        'merchant_id' => (int) $p['merchant_id'], 'store' => $p['business_name'] ?? null,
        'city' => $p['city'] ?? null, 'state' => $p['state'] ?? null,
        'digital' => (bool) $f, 'format' => $f ? strtoupper(pathinfo($f['name'], PATHINFO_EXTENSION)) : null, 'file_size' => $f ? (int) $f['size'] : null,
    ];
    if ($owner && $f) $out['file'] = up_file_out($f);
    return $out;
}

function r_aipay_products(): never
{
    $where = 'p.active = 1';
    $params = [];
    $cat = (string) ($_GET['category'] ?? '');
    if (in_array($cat, AIPAY_CATEGORIES, true)) {
        $where .= ' AND p.category = ?';
        $params[] = $cat;
    }
    $search = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 60));
    if ($search !== '') {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $where .= ' AND (p.name LIKE ? OR s.business_name LIKE ? OR p.category LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    $store = (int) ($_GET['store'] ?? 0);
    if ($store > 0) {
        $where .= ' AND p.merchant_id = ?';
        $params[] = $store;
    }
    $city = trim(mb_substr((string) ($_GET['city'] ?? ''), 0, 80));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $rows = q("SELECT p.*, s.business_name, s.city, s.state FROM aipay_products p " . aipay_live_sql() . "
               WHERE $where ORDER BY (s.city = ?) DESC, (p.stock > 0) DESC, p.created_at DESC LIMIT 61 OFFSET " . (($page - 1) * 60),
        array_merge($params, [$city]))->fetchAll();
    $more = count($rows) > 60;
    ok(['items' => array_map('aipay_product_out', array_slice($rows, 0, 60)), 'more' => $more, 'categories' => AIPAY_CATEGORIES]);
}

/** A seller's own shop page (their link): the store profile, only while the store is live. */
function r_aipay_storefront(): never
{
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0 && isset($_GET['handle']) && is_string($_GET['handle'])) {
        $found = aipay_find_handle($_GET['handle']);
        $id = $found ? $found['user_id'] : 0;
    }
    $s = $id > 0 && aipay_is_live($id) ? aipay_store($id) : null;
    if (!$s) {
        fail(404, 'not_found', 'This store is not open on AiPay.');
    }
    ok(['store' => aipay_store_public($s) + ['id' => $id, 'handle' => aipay_ensure_handle($s), 'email' => $s['email'], 'phone' => $s['phone'], 'street' => $s['street'],
        'products' => (int) row('SELECT COUNT(*) n FROM aipay_products WHERE merchant_id = ? AND active = 1', [$id])['n']]]);
}

function r_aipay_product(): never
{
    $id = (int) ($_GET['id'] ?? 0);
    $p = $id > 0 ? row("SELECT p.*, s.business_name, s.city, s.state FROM aipay_products p " . aipay_live_sql() . " WHERE p.id = ? AND p.active = 1", [$id]) : null;
    if (!$p) {
        fail(404, 'not_found', 'This product is no longer available.');
    }
    $seen = $_SESSION['aipay_seen'] ?? [];
    if (!in_array((int) $p['merchant_id'], $seen, true) && count($seen) < 500) {
        $seen[] = (int) $p['merchant_id'];
        $_SESSION['aipay_seen'] = $seen;
        q('UPDATE aipay_stores SET views = views + 1 WHERE user_id = ?', [(int) $p['merchant_id']]);
    }
    ok(['product' => aipay_product_out($p)]);
}

// ------------------------------------------------------------------ merchant: store profile and review fee
function r_aipay_store_save(): never
{
    $u = aipay_require_merchant();
    $uid = (int) $u['id'];
    $in = input();
    $f = [
        'business_name' => str_in('business_name', 120), 'category' => str_in('category', 60), 'email' => norm_email(str_in('email', 190)),
        'phone' => str_in('phone', 30), 'street' => str_in('street', 200), 'city' => str_in('city', 80), 'state' => str_in('state', 40),
        'about' => str_in('about', 600), 'bank_name' => str_in('bank_name', 80), 'account_name' => str_in('account_name', 120),
        'account_number' => preg_replace('/\D/', '', str_in('account_number', 20)) ?? '',
        'reg_number' => str_in('reg_number', 30), 'social' => str_in('social', 120),
    ];
    $e = [];
    if (mb_strlen($f['business_name']) < 2) $e['business_name'] = 'Enter your business name.';
    if (!in_array($f['category'], AIPAY_CATEGORIES, true)) $e['category'] = 'Choose what you sell.';
    if (!valid_email($f['email'])) $e['email'] = 'Enter a valid business email.';
    if (!preg_match('/^\+?[0-9 ()-]{7,20}$/', $f['phone'])) $e['phone'] = 'Enter a valid phone number.';
    if (mb_strlen($f['street']) < 5) $e['street'] = 'Enter the street address.';
    if (mb_strlen($f['city']) < 2) $e['city'] = 'Enter the city or town.';
    if (!in_array($f['state'], AIPAY_STATES, true)) $e['state'] = 'Choose the state.';
    if (mb_strlen($f['bank_name']) < 2) $e['bank_name'] = 'Choose your bank.';
    if (mb_strlen($f['account_name']) < 2) $e['account_name'] = 'Enter the account name.';
    if (!preg_match('/^\d{10}$/', $f['account_number'])) $e['account_number'] = 'Account numbers have 10 digits.';
    $logo = isset($in['logo_id']) ? (int) $in['logo_id'] : 0;
    if ($logo && !row('SELECT 1 FROM aipay_images WHERE id = ? AND owner_id = ?', [$logo, $uid])) $e['logo_id'] = 'Upload the logo again.';
    // The store's short link, www.rehohub.com/aipay/<handle>. Optional: left out, the store keeps its handle (or gets one).
    // Typed as "Funmi's Closet" or pasted as a whole link, it still becomes funmis-closet.
    $handle = aipay_links_ready() ? aipay_slug(preg_replace('#^.*/aipay/#i', '', str_in('handle', 120)) ?? '') : '';
    $current = aipay_links_ready() ? (string) (aipay_store($uid)['handle'] ?? '') : '';
    if ($handle !== '' && $handle !== $current) {
        $why = aipay_handle_problem($handle);
        if ($why === '' && aipay_handle_taken($handle, $uid)) {
            $why = 'Another store has that link. Try ' . aipay_suggest_handle($uid, $handle, $f['city']) . '.';
        }
        if ($why !== '') $e['handle'] = $why;
        elseif (!$e) rate_limit('aipay-handle:' . $uid, 10, 86400); // a few link changes a day is plenty
    }
    if ($e) {
        fail(422, 'invalid', 'Please check the highlighted fields.', $e);
    }
    $cols = array_keys($f);
    $vals = array_values($f);
    $cols[] = 'logo_id';
    $vals[] = $logo ?: null;
    $set = implode(', ', array_map(fn ($c) => "$c = VALUES($c)", $cols));
    q('INSERT INTO aipay_stores (user_id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ") ON DUPLICATE KEY UPDATE $set",
        array_merge([$uid], $vals));
    if ($handle !== '' && $handle !== $current) {
        if (!aipay_set_handle($uid, $handle)) {
            fail(422, 'invalid', 'Please check the highlighted fields.', ['handle' => 'Another store has just taken that link. Try another.']);
        }
        audit($uid, 'aipay_store_link_changed', $uid, ['from' => $current, 'to' => $handle]);
    }
    $saved = aipay_store($uid);
    if ($saved) aipay_ensure_handle($saved);
    audit($uid, 'aipay_store_saved', $uid);
    ok(['message' => 'Saved.' . flw_link_seller($uid)]);
}

function r_aipay_store_fee(): never
{
    $u = aipay_require_merchant();
    $uid = (int) $u['id'];
    rate_limit('aipay-fee:' . $uid, 10, 3600);
    $s = aipay_store($uid);
    if (!$s) {
        fail(409, 'no_store', 'Set up your store profile first.');
    }
    if (!in_array($s['fee_status'], ['unpaid', 'rejected'], true)) {
        fail(409, 'already', $s['fee_status'] === 'confirmed' ? 'Your review fee is already confirmed.' : 'We are already checking your payment.');
    }
    $sender = str_in('sender', 120);
    $bank = str_in('bank', 80);
    $e = [];
    if (mb_strlen($sender) < 2) $e['sender'] = 'Enter the name on the account you paid from.';
    if (mb_strlen($bank) < 2) $e['bank'] = 'Enter the bank you paid from.';
    if ($e) {
        fail(422, 'invalid', 'Please check the highlighted fields.', $e);
    }
    q("UPDATE aipay_stores SET fee_status = 'submitted', fee_sender = ?, fee_bank = ?, fee_submitted_at = ?, fee_note = NULL WHERE user_id = ?",
        [$sender, $bank, now_utc(), $uid]);
    audit($uid, 'aipay_fee_submitted', $uid, ['sender' => $sender, 'bank' => $bank]);
    aipay_note($uid, 'We received your review fee details. We will confirm the payment and review your store.');
    $to = (string) (config()['admin_notify_email'] ?? '');
    if ($to !== '' && valid_email($to)) {
        send_mail($to, 'AiPay review fee to confirm',
            "{$s['business_name']} ({$u['email']}) says they paid the " . naira(AIPAY_FEE) . " AiPay review fee.\n\nFrom: $sender ($bank)\n\n" .
            "Check the " . AIPAY_FEE_ACCOUNT['bank_name'] . ' account ' . AIPAY_FEE_ACCOUNT['account_number'] . ", then confirm it in the admin console: " . site_url('account/admin.html'));
    }
    ok(['message' => 'Thanks. We are confirming your payment.']);
}

function r_aipay_store_seen(): never
{
    $u = aipay_require_merchant();
    q('UPDATE aipay_stores SET live_seen = 1 WHERE user_id = ?', [(int) $u['id']]);
    ok();
}

// ------------------------------------------------------------------ merchant: products
function r_aipay_my_products(): never
{
    $u = aipay_require_merchant();
    $rows = q('SELECT * FROM aipay_products WHERE merchant_id = ? AND active = 1 ORDER BY created_at DESC LIMIT 500', [(int) $u['id']])->fetchAll();
    ok(['items' => array_map(fn ($p) => aipay_product_out($p, true) + ['sold' => (int) $p['sold']], $rows), 'categories' => AIPAY_CATEGORIES]);
}

function r_aipay_product_save(): never
{
    $u = aipay_require_merchant();
    $uid = (int) $u['id'];
    rate_limit('aipay-product:' . $uid, 120, 3600);
    $id = int_in('id');
    $name = str_in('name', 80);
    $cat = str_in('category', 40);
    $price = int_in('price');
    $stock = int_in('stock');
    $desc = str_in('description', 600);
    // Photos: image_ids is the list in order (main photo first). Older app versions send only image_id: that
    // becomes the main photo, and the product's other photos are kept.
    $in = input();
    $current = $id ? row('SELECT * FROM aipay_products WHERE id = ? AND merchant_id = ? AND active = 1', [$id, $uid]) : null;
    if (isset($in['image_ids']) && is_array($in['image_ids'])) {
        $photos = [];
        foreach ($in['image_ids'] as $x) {
            if ((is_int($x) || (is_string($x) && ctype_digit($x))) && (int) $x > 0) $photos[] = (int) $x;
        }
        $photos = array_values(array_unique($photos));
    } else {
        $main = int_in('image_id');
        $photos = $current ? aipay_product_photos($current) : [];
        if ($main) $photos = array_values(array_unique(array_merge([$main], $photos)));
        $photos = array_slice($photos, 0, AIPAY_MAX_PHOTOS);
    }
    $fileId = int_in('file_id');
    $file = $fileId ? row('SELECT * FROM aipay_files WHERE id = ? AND owner_id = ? AND received = size', [$fileId, $uid]) : null;
    $e = [];
    if ($fileId && (!$file || !in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), AIPAY_DIGITAL_EXTS, true))) {
        $e['file_id'] = 'Upload the e-book file again.';
    }
    if ($file) {
        $stock = AIPAY_DIGITAL_STOCK;
    }
    if (mb_strlen($name) < 2) $e['name'] = 'Enter the product name.';
    if (!in_array($cat, AIPAY_CATEGORIES, true)) $e['category'] = 'Choose a category.';
    if ($price < 50 || $price > 50000000) $e['price'] = 'Enter a price between NGN 50 and NGN 50,000,000.';
    if (!$file && $stock > 100000) $e['stock'] = 'Enter a quantity up to 100,000.';
    if (!$photos) {
        $e['image_ids'] = 'Add at least one photo of the product.';
    } elseif (count($photos) > AIPAY_MAX_PHOTOS) {
        $e['image_ids'] = 'You can add up to ' . AIPAY_MAX_PHOTOS . ' photos.';
    } else {
        $mine = q('SELECT id FROM aipay_images WHERE owner_id = ? AND id IN (' . implode(',', array_fill(0, count($photos), '?')) . ')',
            array_merge([$uid], $photos))->fetchAll(PDO::FETCH_COLUMN);
        if (count($mine) !== count($photos)) $e['image_ids'] = 'A photo did not upload properly. Remove it and add it again.';
    }
    if (isset($e['image_ids'])) $e['image_id'] = $e['image_ids']; // older app versions show it under image_id
    if ($e) {
        fail(422, 'invalid', count($e) === 2 && isset($e['image_ids']) ? $e['image_ids'] : 'Please check the highlighted fields.', $e);
    }
    $img = $photos[0];
    $list = implode(',', $photos);
    if ($id) {
        if (!$current) {
            fail(404, 'not_found', 'Product not found.');
        }
        q('UPDATE aipay_products SET name = ?, category = ?, price = ?, stock = ?, description = ?, image_id = ? WHERE id = ? AND merchant_id = ?',
            [$name, $cat, $price, $stock, $desc ?: null, $img, $id, $uid]);
    } else {
        if ((int) row('SELECT COUNT(*) n FROM aipay_products WHERE merchant_id = ? AND active = 1', [$uid])['n'] >= 500) {
            fail(422, 'invalid', 'You can list up to 500 products.');
        }
        q('INSERT INTO aipay_products (merchant_id, name, category, price, stock, description, image_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$uid, $name, $cat, $price, $stock, $desc ?: null, $img]);
        $id = (int) db()->lastInsertId();
    }
    if (aipay_photos_ready()) {
        q('UPDATE aipay_products SET images = ? WHERE id = ? AND merchant_id = ?', [$list, $id, $uid]);
    }
    // A product with a file is a digital download; removing the file makes it a physical product again.
    if ($file) {
        q('REPLACE INTO aipay_downloads (product_id, file_id) VALUES (?, ?)', [$id, (int) $file['id']]);
    } elseif (array_key_exists('file_id', input())) {
        q('DELETE FROM aipay_downloads WHERE product_id = ?', [$id]);
    }
    ok(['id' => $id]);
}

function r_aipay_product_delete(): never
{
    $u = aipay_require_merchant();
    q('UPDATE aipay_products SET active = 0 WHERE id = ? AND merchant_id = ?', [int_in('id'), (int) $u['id']]);
    ok();
}

// ------------------------------------------------------------------ buyer: orders
function r_aipay_order_create(): never
{
    $u = aipay_require_buyer();
    $uid = (int) $u['id'];
    rate_limit('aipay-order:' . $uid, 30, 3600);
    $in = input();
    $items = is_array($in['items'] ?? null) ? array_slice($in['items'], 0, 30) : [];
    $want = [];
    foreach ($items as $it) {
        $pid = is_array($it) ? (int) ($it['product_id'] ?? 0) : 0;
        $qty = is_array($it) ? (int) ($it['qty'] ?? 0) : 0;
        if ($pid > 0 && $qty > 0) {
            $want[$pid] = min(99, ($want[$pid] ?? 0) + $qty);
        }
    }
    if (!$want) {
        fail(422, 'invalid', 'Your cart is empty.');
    }
    // Digital products: one copy each, nothing to deliver. An order of only digital products skips delivery.
    $files = [];
    foreach (array_keys($want) as $pid) {
        if ($f = aipay_download_of($pid)) {
            $files[$pid] = $f;
            $want[$pid] = 1;
        }
    }
    $allDigital = count($files) === count($want);
    $delivery = $allDigital ? 'digital' : (str_in('delivery', 10) === 'delivery' ? 'delivery' : 'pickup');
    $address = null;
    if ($allDigital) {
        $address = null;
    } elseif ($delivery === 'delivery') {
        $address = aipay_clean_address(is_array($in['address'] ?? null) ? $in['address'] : []);
    } else {
        $phone = str_in('phone', 30);
        if (!preg_match('/^\+?[0-9 ()-]{7,20}$/', $phone)) {
            fail(422, 'invalid', 'Enter a phone number the store can call.', ['phone' => 'Enter a phone number the store can call.']);
        }
        $address = ['phone' => $phone];
    }
    $pdo = db();
    $pdo->beginTransaction();
    $ids = array_keys($want);
    $rows = q('SELECT p.*, s.business_name, s.city, s.state FROM aipay_products p ' . aipay_live_sql() . ' WHERE p.active = 1 AND p.id IN (' .
        implode(',', array_fill(0, count($ids), '?')) . ') FOR UPDATE', $ids)->fetchAll();
    if (count($rows) !== count($ids)) {
        $pdo->rollBack();
        fail(409, 'unavailable', 'Some items are no longer available. Please check your cart.');
    }
    $merchant = (int) $rows[0]['merchant_id'];
    $subtotal = 0;
    foreach ($rows as $p) {
        if ((int) $p['merchant_id'] !== $merchant) {
            $pdo->rollBack();
            fail(422, 'invalid', 'Order from one store at a time.');
        }
        if (!isset($files[(int) $p['id']]) && (int) $p['stock'] < $want[(int) $p['id']]) {
            $pdo->rollBack();
            fail(409, 'stock', "Only {$p['stock']} of {$p['name']} left. Please change the quantity.");
        }
        $subtotal += (int) $p['price'] * $want[(int) $p['id']];
    }
    if ($merchant === $uid) {
        $pdo->rollBack();
        fail(422, 'invalid', "You can't buy from your own store.");
    }
    // Delivery is by AiMove: the buyer pays the AiMove fare to AiMove (not to the store), so it is not in this order's total.
    $fee = 0;
    $amFare = null;
    if ($delivery === 'delivery') {
        $amFrom = amp_origin('aipay', $merchant);
        $amTo = ['addr' => trim($address['street'] . ', ' . $address['city'], ', '), 'state' => $address['state'], 'phone' => $address['phone'], 'name' => $u['full_name'], 'note' => ''];
        $amFare = amp_quote($amFrom, $amTo);
    }
    do {
        $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
    } while (row('SELECT 1 FROM aipay_orders WHERE code = ?', [$code]));
    q('INSERT INTO aipay_orders (code, buyer_id, merchant_id, delivery, address, subtotal, delivery_fee, total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$code, $uid, $merchant, $delivery, $address === null ? null : json_encode($address), $subtotal, $fee, $subtotal + $fee]);
    $oid = (int) $pdo->lastInsertId();
    foreach ($rows as $p) {
        $qty = $want[(int) $p['id']];
        q('INSERT INTO aipay_order_items (order_id, product_id, name, price, qty, image_id) VALUES (?, ?, ?, ?, ?, ?)',
            [$oid, (int) $p['id'], $p['name'], (int) $p['price'], $qty, $p['image_id']]);
        if (isset($files[(int) $p['id']])) {
            q('INSERT INTO aipay_order_files (order_id, product_id, file_id) VALUES (?, ?, ?)', [$oid, (int) $p['id'], (int) $files[(int) $p['id']]['id']]);
        } else {
            q('UPDATE aipay_products SET stock = stock - ? WHERE id = ?', [$qty, (int) $p['id']]);
        }
    }
    $ref = int_in('ref');
    if ($ref && $ref !== $uid && $ref !== $merchant && aipay_is_influencer($ref)) {
        q('INSERT INTO aipay_referrals (order_id, influencer_id) VALUES (?, ?)', [$oid, $ref]);
    }
    if ($amFare) {
        amp_create('aipay', $oid, $uid, $amFrom, $amTo, mb_substr(implode(', ', array_map(fn ($p) => $want[(int) $p['id']] . ' × ' . $p['name'], $rows)), 0, 150), $amFare);
    }
    $pdo->commit();
    if (aipay_prefs($merchant)['settings']['orderNew']) {
        aipay_note($merchant, "New order #$code from {$u['full_name']}: " . naira($subtotal + $fee) . '. Waiting for payment.', 'order');
    }
    $o = row('SELECT o.*, s.business_name store_name FROM aipay_orders o LEFT JOIN aipay_stores s ON s.user_id = o.merchant_id WHERE o.id = ?', [$oid]);
    ok(['order' => aipay_order_out($o, true)]);
}

function aipay_find_order(string $col, int $uid): array
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', str_in('code', 20)) ?? '');
    if ($code === '' && isset($_GET['code'])) {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', mb_substr((string) $_GET['code'], 0, 20)) ?? '');
    }
    $o = $code ? row("SELECT o.*, u.full_name buyer_name, u.phone buyer_phone, s.business_name store_name FROM aipay_orders o
                      JOIN users u ON u.id = o.buyer_id LEFT JOIN aipay_stores s ON s.user_id = o.merchant_id
                      WHERE o.code = ? AND o.$col = ?", [$code, $uid]) : null;
    if (!$o) {
        fail(404, 'not_found', 'Order not found.');
    }
    return $o;
}

function r_aipay_my_orders(): never
{
    $u = require_user();
    $rows = q('SELECT o.*, s.business_name store_name FROM aipay_orders o LEFT JOIN aipay_stores s ON s.user_id = o.merchant_id
               WHERE o.buyer_id = ? ORDER BY o.created_at DESC LIMIT 200', [(int) $u['id']])->fetchAll();
    ok(['items' => array_map(fn ($o) => aipay_order_out($o, in_array($o['status'], ['awaiting_payment', 'payment_sent'], true)), $rows)]);
}

function r_aipay_order(): never
{
    $u = require_user();
    $o = aipay_find_order('buyer_id', (int) $u['id']);
    ok(['order' => aipay_order_out($o, true)]);
}

function aipay_restock(int $orderId): void
{
    foreach (q('SELECT i.product_id, i.qty FROM aipay_order_items i WHERE i.order_id = ? AND i.product_id IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM aipay_order_files f WHERE f.order_id = i.order_id AND f.product_id = i.product_id)', [$orderId])->fetchAll() as $i) {
        q('UPDATE aipay_products SET stock = stock + ? WHERE id = ?', [(int) $i['qty'], (int) $i['product_id']]);
    }
}

/** What the buyer can do: say they've paid, cancel before the store confirms payment, or confirm delivery. */
function r_aipay_order_buyer(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    rate_limit('aipay-order-act:' . $uid, 60, 3600);
    $o = aipay_find_order('buyer_id', $uid);
    $action = str_in('action', 20);
    $merchant = (int) $o['merchant_id'];
    $ref = '#' . $o['code'];
    if ($action === 'paid') {
        if ($o['status'] !== 'awaiting_payment') fail(409, 'state', 'This order is not waiting for payment.');
        $sender = str_in('sender', 120);
        $bank = str_in('bank', 80);
        $e = [];
        if (mb_strlen($sender) < 2) $e['sender'] = 'Enter the name on the account you paid from.';
        if (mb_strlen($bank) < 2) $e['bank'] = 'Enter the bank you paid from.';
        if ($e) fail(422, 'invalid', 'Please check the highlighted fields.', $e);
        q("UPDATE aipay_orders SET status = 'payment_sent', pay_sender = ?, pay_bank = ? WHERE id = ?", [$sender, $bank, (int) $o['id']]);
        if (aipay_prefs($merchant)['settings']['orderPaid']) {
            aipay_note($merchant, "{$u['full_name']} says they paid " . naira((int) $o['total']) . " for order $ref from $sender ($bank). Check your account and confirm.", 'pay');
        }
        aipay_mail($merchant, "Payment sent for AiPay order $ref",
            "{$u['full_name']} says they transferred " . naira((int) $o['total']) . " for order $ref.\nFrom: $sender ($bank)\n\nCheck your bank account, then confirm the payment in AiPay so the order can go ahead.");
    } elseif ($action === 'cancel') {
        if (!in_array($o['status'], ['awaiting_payment', 'payment_sent'], true)) fail(409, 'state', 'The store has already confirmed payment. Contact the store to cancel.');
        db()->beginTransaction();
        q("UPDATE aipay_orders SET status = 'cancelled', cancel_note = 'Cancelled by the buyer' WHERE id = ?", [(int) $o['id']]);
        aipay_restock((int) $o['id']);
        amp_cancel('aipay', (int) $o['id']);
        db()->commit();
        aipay_note($merchant, "Order $ref was cancelled by the buyer.", 'order');
    } elseif ($action === 'received') {
        if (!in_array($o['status'], ['ready', 'shipped'], true)) fail(409, 'state', 'This order has not been sent yet.');
        if ($o['delivery'] === 'delivery') fail(409, 'state', 'Your AiMove rider completes the delivery when you give them your delivery PIN.');
        q("UPDATE aipay_orders SET status = 'delivered' WHERE id = ?", [(int) $o['id']]);
        if (aipay_prefs($merchant)['settings']['orderStatus']) {
            aipay_note($merchant, "{$u['full_name']} received order $ref.", 'order');
        }
    } else {
        fail(422, 'invalid', 'Unknown action.');
    }
    $o = aipay_find_order('buyer_id', $uid);
    ok(['order' => aipay_order_out($o, true)]);
}

// ------------------------------------------------------------------ merchant: orders and dashboard
function r_aipay_sales(): never
{
    $u = aipay_require_merchant();
    $rows = q('SELECT o.*, u.full_name buyer_name, u.phone buyer_phone FROM aipay_orders o JOIN users u ON u.id = o.buyer_id
               WHERE o.merchant_id = ? ORDER BY o.created_at DESC LIMIT 500', [(int) $u['id']])->fetchAll();
    ok(['items' => array_map(fn ($o) => aipay_order_out($o), $rows)]);
}

function r_aipay_sale_update(): never
{
    $u = aipay_require_merchant();
    $uid = (int) $u['id'];
    rate_limit('aipay-sale-act:' . $uid, 300, 3600);
    $o = aipay_find_order('merchant_id', $uid);
    $action = str_in('action', 20);
    $buyer = (int) $o['buyer_id'];
    $ref = '#' . $o['code'];
    $moves = [
        'confirm_payment' => [['awaiting_payment', 'payment_sent'], 'processing'],
        'not_received' => [['payment_sent'], 'awaiting_payment'],
        'ready' => [['processing'], 'ready'],
        'shipped' => [['processing', 'ready'], 'shipped'],
        'delivered' => [['ready', 'shipped'], 'delivered'],
        'cancel' => [['awaiting_payment', 'payment_sent'], 'cancelled'],
    ];
    if (!isset($moves[$action])) {
        fail(422, 'invalid', 'Unknown action.');
    }
    [$from, $to] = $moves[$action];
    if ($o['delivery'] === 'delivery' && in_array($action, ['shipped', 'delivered'], true)) {
        fail(409, 'state', 'An AiMove rider collects this order. Mark it ready and the rider updates it from there.');
    }
    if (!in_array($o['status'], $from, true)) {
        fail(409, 'state', 'This order has moved on. Reload to see its latest status.');
    }
    $note = str_in('note', 300);
    db()->beginTransaction();
    if ($action === 'confirm_payment') {
        q('UPDATE aipay_orders SET status = ?, paid_at = ? WHERE id = ?', [$o['delivery'] === 'digital' ? 'delivered' : 'processing', now_utc(), (int) $o['id']]);
        q('UPDATE aipay_products p JOIN aipay_order_items i ON i.product_id = p.id SET p.sold = p.sold + i.qty WHERE i.order_id = ?', [(int) $o['id']]);
    } elseif ($action === 'cancel') {
        q("UPDATE aipay_orders SET status = 'cancelled', cancel_note = ? WHERE id = ?", [$note ?: 'Cancelled by the store', (int) $o['id']]);
        aipay_restock((int) $o['id']);
        amp_cancel('aipay', (int) $o['id']);
    } elseif ($action === 'not_received') {
        q("UPDATE aipay_orders SET status = 'awaiting_payment', pay_sender = NULL, pay_bank = NULL WHERE id = ?", [(int) $o['id']]);
    } else {
        q('UPDATE aipay_orders SET status = ? WHERE id = ?', [$to, (int) $o['id']]);
    }
    db()->commit();
    if ($action === 'ready' && $o['delivery'] === 'delivery' && ($j = amp_job('aipay', (int) $o['id']))) {
        amp_try_dispatch((int) $j['id']);
    }
    $store = $o['store_name'] ?: 'The store';
    $msg = [
        'confirm_payment' => "Your payment of " . naira((int) $o['total']) . " for order $ref is confirmed. " . ($o['delivery'] === 'digital' ? 'Your download is ready in My orders.' : "$store is preparing it."),
        'not_received' => "$store has not received your payment for order $ref yet. Check the transfer and tell them again when it's sent.",
        'ready' => $o['delivery'] === 'pickup' ? "Order $ref is ready for pick-up at $store." : "Order $ref is packed. An AiMove rider is on the way to collect it" . (($j = amp_job('aipay', (int) $o['id'])) && $j['status'] !== 'paid' && $j['status'] !== 'dispatched' ? ' as soon as you pay the delivery fare.' : '.'),
        'shipped' => "Order $ref is on its way.",
        'delivered' => "Order $ref has been delivered. Enjoy!",
        'cancel' => "Order $ref was cancelled by $store." . ($note ? " Reason: $note" : ''),
    ][$action];
    aipay_note($buyer, $msg, $action === 'confirm_payment' ? 'pay' : 'order');
    if (in_array($action, ['confirm_payment', 'not_received', 'cancel'], true)) {
        aipay_mail($buyer, "AiPay order $ref", $msg);
    }
    $o = aipay_find_order('merchant_id', $uid);
    ok(['order' => aipay_order_out($o)]);
}

function r_aipay_dashboard(): never
{
    $u = aipay_require_merchant();
    $uid = (int) $u['id'];
    $year = (int) ($_GET['year'] ?? gmdate('Y'));
    if ($year < 2020 || $year > 2100) {
        $year = (int) gmdate('Y');
    }
    $counts = [];
    foreach (q('SELECT status, COUNT(*) n FROM aipay_orders WHERE merchant_id = ? GROUP BY status', [$uid])->fetchAll() as $r) {
        $counts[$r['status']] = (int) $r['n'];
    }
    $lists = [];
    foreach (['processing', 'ready', 'shipped'] as $st) {
        $rows = q('SELECT o.*, u.full_name buyer_name FROM aipay_orders o JOIN users u ON u.id = o.buyer_id WHERE o.merchant_id = ? AND o.status = ? ORDER BY o.updated_at DESC LIMIT 3', [$uid, $st])->fetchAll();
        $lists[$st] = array_map(fn ($o) => aipay_order_out($o), $rows);
    }
    $recent = q('SELECT o.*, u.full_name buyer_name FROM aipay_orders o JOIN users u ON u.id = o.buyer_id WHERE o.merchant_id = ? ORDER BY o.created_at DESC LIMIT 6', [$uid])->fetchAll();
    $years = array_map('intval', array_column(q('SELECT DISTINCT YEAR(paid_at) y FROM aipay_orders WHERE merchant_id = ? AND paid_at IS NOT NULL', [$uid])->fetchAll(), 'y'));
    $s = aipay_store($uid);
    ok([
        'counts' => $counts, 'lists' => $lists, 'recent' => array_map(fn ($o) => aipay_order_out($o), $recent),
        'monthly' => aipay_monthly('merchant_id', $uid, $year), 'year' => $year, 'years' => $years,
        'seller' => aipay_points_summary('merchant_id', $uid, 1000), 'views' => $s ? (int) $s['views'] : 0,
        'products' => (int) row('SELECT COUNT(*) n FROM aipay_products WHERE merchant_id = ? AND active = 1', [$uid])['n'],
        'low_stock' => (int) row('SELECT COUNT(*) n FROM aipay_products WHERE merchant_id = ? AND active = 1 AND stock < 5', [$uid])['n'],
    ]);
}

// ------------------------------------------------------------------ admin: review fee
function aipay_tables_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = (bool) row("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'aipay_stores'");
    }
    return $ready;
}

/** Store and fee details for the admin console's application cards. */
function aipay_admin_store_info(int $uid): ?array
{
    if (!aipay_tables_ready()) {
        return null;
    }
    $s = aipay_store($uid);
    if (!$s) {
        return ['fee_status' => 'no_store'];
    }
    return [
        'fee_status' => $s['fee_status'], 'fee_sender' => $s['fee_sender'], 'fee_bank' => $s['fee_bank'],
        'fee_submitted_at' => $s['fee_submitted_at'], 'fee_reviewed_at' => $s['fee_reviewed_at'], 'fee_note' => $s['fee_note'],
        'business_name' => $s['business_name'], 'category' => $s['category'], 'city' => $s['city'], 'state' => $s['state'],
        'phone' => $s['phone'], 'email' => $s['email'], 'reg_number' => $s['reg_number'], 'social' => $s['social'], 'bank' => trim("{$s['bank_name']} · {$s['account_name']} · {$s['account_number']}", ' ·'),
    ];
}

function r_aipay_admin_fee(): never
{
    $admin = require_admin();
    $aid = (int) $admin['id'];
    if (!aipay_is_admin($aid)) {
        fail(403, 'forbidden', 'You do not have permission to do that.');
    }
    $uid = int_in('user_id');
    if ($uid === $aid) {
        fail(403, 'forbidden', 'Another administrator must confirm your own payment.');
    }
    $decision = str_in('decision', 10);
    $note = str_in('note', 300);
    $s = $uid ? aipay_store($uid) : null;
    if (!$s || $s['fee_status'] !== 'submitted' && !($decision === 'confirm' && $s['fee_status'] === 'rejected')) {
        fail(409, 'state', 'There is no payment waiting to be confirmed for this store.');
    }
    if (!in_array($decision, ['confirm', 'reject'], true)) {
        fail(422, 'invalid', 'Choose confirm or reject.');
    }
    if ($decision === 'reject' && $note === '') {
        fail(422, 'invalid', 'Say why, so the merchant can fix it.', ['note' => 'Say why, so the merchant can fix it.']);
    }
    q('UPDATE aipay_stores SET fee_status = ?, fee_reviewed_by = ?, fee_reviewed_at = ?, fee_note = ? WHERE user_id = ?',
        [$decision === 'confirm' ? 'confirmed' : 'rejected', $aid, now_utc(), $note ?: null, $uid]);
    audit($aid, 'aipay_fee_' . $decision, $uid, $note ? ['note' => $note] : []);
    $msg = $decision === 'confirm'
        ? 'Your ' . naira(AIPAY_FEE) . ' review fee has been confirmed.'
        : "We could not confirm your review fee payment. Reason: $note. Please check and send the payment details again.";
    aipay_note($uid, $msg, 'pay');
    $m = row('SELECT email, full_name FROM users WHERE id = ?', [$uid]);
    if ($m) {
        send_mail($m['email'], 'Your AiPay review fee', "Hello {$m['full_name']},\n\n$msg\n\nOpen AiPay: " . site_url('products/aipay.html'));
    }
    ok(['message' => $decision === 'confirm' ? 'Payment confirmed. The merchant has been emailed.' : 'The merchant has been emailed.']);
}

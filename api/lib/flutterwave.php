<?php
/*
 * Online payments with Flutterwave: cards, bank transfer and USSD on Flutterwave's own secure page.
 *
 * - Switched on by 'flutterwave' => ['secret_key' => ...] in the private settings file. Without it, the
 *   apps keep the bank-transfer flow (the buyer says they paid; the seller or an administrator confirms).
 * - The server works out every amount from the database; the browser only says what is being paid for.
 * - A payment is confirmed only after this server asks Flutterwave about it (when the buyer comes back,
 *   when Flutterwave's webhook arrives with the secret hash, or from the hourly check), never because the
 *   browser says so. Confirming is idempotent: the same payment can't be counted twice.
 * - Fees: on payments up to 'fee_split_above' (default NGN 20,000) the buyer pays Flutterwave's fee; above
 *   it the fee is shared half and half between the buyer and the seller (or GreenFed / Rehohub).
 *   'buyer_pays_fee' => false switches this off (see the note in flw_cfg).
 * - AiPay sales: settled to the seller's Flutterwave subaccount (their bank account), less Rehohub's
 *   commission ('commission_percent', default 5% of the goods). GreenFed payments settle to GreenFed's
 *   bank account. Everything else (review fees, AiMove top-ups and fares) goes to Rehohub.
 * - AiMove rider earnings are paid out with Flutterwave transfers: automatically once a day (cron.php),
 *   or after an AiMove administrator approves them ('payouts' => 'approve').
 */
declare(strict_types=1);

const FLW_PURPOSES = ['aipay_order', 'aipay_fee', 'aimove_topup', 'aimove_fare', 'greenfed_order', 'airise_recruit', 'airise_course'];
// Flutterwave bank codes for the bank names the apps offer (and common spellings).
const FLW_BANK_CODES = [
    'access' => '044', 'access bank' => '044', 'fidelity' => '070', 'fidelity bank' => '070', 'first bank' => '011', 'first bank of nigeria' => '011',
    'fcmb' => '214', 'first city monument bank' => '214', 'gtbank' => '058', 'gtb' => '058', 'guaranty trust bank' => '058', 'kuda' => '090267',
    'kuda bank' => '090267', 'moniepoint' => '090405', 'moniepoint microfinance bank' => '090405', 'opay' => '100004', 'palmpay' => '100033',
    'polaris' => '076', 'polaris bank' => '076', 'providus' => '101', 'providus bank' => '101', 'providusbank' => '101', 'stanbic ibtc' => '221',
    'stanbic ibtc bank' => '221', 'sterling' => '232', 'sterling bank' => '232', 'uba' => '033', 'united bank for africa' => '033',
    'union bank' => '032', 'wema' => '035', 'wema bank' => '035', 'zenith' => '057', 'zenith bank' => '057', 'ecobank' => '050',
    'keystone' => '082', 'keystone bank' => '082', 'unity bank' => '215', 'jaiz bank' => '301', 'globus bank' => '103',
    'heritage bank' => '030', 'vfd' => '090110', 'vfd microfinance bank' => '090110',
];

// Banks people can choose in forms (each maps to a code above).
const FLW_BANK_NAMES = ['access bank' => 1, 'fidelity bank' => 1, 'first bank' => 1, 'fcmb' => 1, 'gtbank' => 1, 'kuda' => 1, 'moniepoint' => 1,
    'opay' => 1, 'palmpay' => 1, 'polaris bank' => 1, 'providus bank' => 1, 'stanbic ibtc' => 1, 'sterling bank' => 1, 'uba' => 1, 'union bank' => 1,
    'wema bank' => 1, 'zenith bank' => 1, 'ecobank' => 1, 'keystone bank' => 1, 'unity bank' => 1, 'jaiz bank' => 1, 'globus bank' => 1];

function flw_cfg(): ?array
{
    $c = config()['flutterwave'] ?? [];
    $key = is_array($c) ? trim((string) ($c['secret_key'] ?? '')) : '';
    if ($key === '') return null;
    return [
        'key' => $key,
        // Test keys (FLWSECK_TEST-...): Flutterwave's test mode only accepts its own test bank accounts.
        'test' => str_starts_with(strtoupper($key), 'FLWSECK_TEST'),
        'hash' => (string) ($c['webhook_hash'] ?? ''),
        'commission' => max(0.0, min(50.0, (float) ($c['commission_percent'] ?? 5))),
        'threshold' => max(0, (int) ($c['fee_split_above'] ?? 20000)),
        // false: the seller / Rehohub bears Flutterwave's fee and the buyer pays exactly the price. Flutterwave's
        // merchant agreement (6.1.32) forbids surcharging card payments unless the law and card schemes allow it,
        // so confirm with Flutterwave before leaving this on.
        'buyer_pays' => (bool) ($c['buyer_pays_fee'] ?? true),
        'rate' => max(0.0, (float) ($c['fee_percent'] ?? 1.4)),
        'payouts' => ($c['payouts'] ?? 'auto') === 'approve' ? 'approve' : 'auto',
        'min_payout' => max(100, (int) ($c['min_payout'] ?? 1000)),
        // Which share Flutterwave takes its fee from on a split payment (check one live payment in the dashboard).
        'fee_from' => ($c['split_fee_from'] ?? 'main') === 'subaccount' ? 'subaccount' : 'main',
        // A test computer can point at a pretend Flutterwave. Ignored unless 'env' is 'development'.
        'base' => is_dev() && !empty($c['test_base_url']) ? rtrim((string) $c['test_base_url'], '/') : 'https://api.flutterwave.com/v3',
    ];
}

function flw_on(): bool
{
    return flw_cfg() !== null;
}

/** Calls the Flutterwave API. Returns the decoded reply (with 'status' => 'success' when it worked) or null. */
function flw_http(string $method, string $path, ?array $body = null, array $query = []): ?array
{
    $c = flw_cfg();
    if (!$c) return null;
    $url = $c['base'] . '/' . ltrim($path, '/') . ($query ? '?' . http_build_query($query) : '');
    $headers = ['Authorization: Bearer ' . $c['key'], 'Accept: application/json', 'Content-Type: application/json'];
    $json = $body !== null ? json_encode($body) : null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_HTTPHEADER => $headers] + ($json !== null ? [CURLOPT_POSTFIELDS => $json] : []));
        $out = curl_exec($ch);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $json ?? '',
            'timeout' => 20, 'ignore_errors' => true]]);
        $out = @file_get_contents($url, false, $ctx);
    }
    $j = is_string($out) ? json_decode($out, true) : null;
    if (!is_array($j)) {
        error_log("Flutterwave: no reply from $method $path");
        return null;
    }
    if (($j['status'] ?? '') !== 'success') error_log("Flutterwave: $method $path: " . mb_substr((string) ($j['message'] ?? ''), 0, 200));
    return $j;
}

function flw_bank_code(string $name): ?string
{
    $n = strtolower(trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/i', ' ', $name) ?? '') ?? ''));
    $n = trim(preg_replace('/\b(plc|limited|ltd|nigeria)\b/', '', $n) ?? '');
    $n = trim(preg_replace('/\s+/', ' ', $n) ?? '');
    return FLW_BANK_CODES[$n] ?? null;
}

/** Flutterwave's fee on an amount (asked from Flutterwave; the configured rate if it doesn't answer). */
function flw_fee(int $amount): int
{
    static $seen = [];
    if ($amount <= 0) return 0;
    if (isset($seen[$amount])) return $seen[$amount];
    $r = flw_http('GET', 'transactions/fee', null, ['amount' => $amount, 'currency' => 'NGN']);
    $fee = ($r['status'] ?? '') === 'success' && isset($r['data']['fee']) ? (float) $r['data']['fee'] : $amount * flw_cfg()['rate'] / 100;
    return $seen[$amount] = (int) ceil($fee);
}

/** What the buyer pays: the base plus their share of the fee. Up to the threshold the buyer pays it all; above, half. */
function flw_price(int $base): array
{
    $c = flw_cfg();
    if (!$c['buyer_pays']) {
        $buyer = 0;
    } elseif ($base <= $c['threshold']) {
        $buyer = flw_fee($base + flw_fee($base)); // the fee on the final amount, so the base arrives whole
    } else {
        $buyer = (int) ceil(flw_fee($base) / 2);
    }
    $total = $base + $buyer;
    $fee = flw_fee($total);
    return ['base' => $base, 'buyer_fee' => $buyer, 'total' => $total, 'fee' => $fee, 'seller_fee' => max(0, $fee - $buyer)];
}

/** A Flutterwave subaccount for a bank account (created the first time it is needed). Null if the bank isn't supported. */
function flw_subaccount(string $owner, string $bankName, string $acct, string $business, string $email, string $phone): ?string
{
    $GLOBALS['flw_sub_why'] = '';
    $c = flw_cfg();
    $code = flw_bank_code($bankName);
    $acct = preg_replace('/\D/', '', $acct) ?? '';
    if (!$code) {
        $GLOBALS['flw_sub_why'] = $bankName === '' ? 'No bank is saved in the store profile.' : "\"$bankName\" can't be paid online yet. Choose your bank from the list in your store profile.";
        return null;
    }
    if (strlen($acct) !== 10) {
        $GLOBALS['flw_sub_why'] = 'The account number in the store profile must have 10 digits.';
        return null;
    }
    $key = ($c['test'] ? 'test:' : '') . $owner; // test-mode subaccounts are kept apart from live ones
    $have = row('SELECT * FROM flw_subaccounts WHERE owner = ?', [$key]);
    if ($have && $have['bank_code'] === $code && $have['account_number'] === $acct) return $have['subaccount_id'];
    $make = function (string $bank, string $number) use ($business, $email, $phone): array {
        $r = flw_http('POST', 'subaccounts', ['account_bank' => $bank, 'account_number' => $number, 'business_name' => mb_substr($business ?: 'Rehohub seller', 0, 100),
            'business_email' => $email, 'business_mobile' => preg_replace('/[^0-9+]/', '', $phone) ?: '08000000000', 'country' => 'NG',
            'split_type' => 'flat', 'split_value' => 0]);
        if (!empty($r['data']['subaccount_id'])) return [(string) $r['data']['subaccount_id'], (string) ($r['data']['full_name'] ?? ''), ''];
        // Already registered with Flutterwave (e.g. the details were saved again): find it.
        $list = flw_http('GET', 'subaccounts', null, ['account_bank' => $bank, 'account_number' => $number]);
        foreach ((array) ($list['data'] ?? []) as $x) {
            if (($x['account_number'] ?? '') === $number && ($x['account_bank'] ?? '') === $bank) return [(string) $x['subaccount_id'], (string) ($x['full_name'] ?? ''), ''];
        }
        return ['', '', (string) ($r['message'] ?? 'No reply from Flutterwave')];
    };
    [$id, $name, $why] = $make($code, $acct);
    if ($id === '' && $c['test']) {
        // Test mode can't verify real bank accounts: use Flutterwave's test account so checkout can be tried.
        [$id, $name] = $make('044', '0690000031');
        $name = $id !== '' ? 'Flutterwave test account (test mode)' : '';
    }
    if ($id === '') {
        $GLOBALS['flw_sub_why'] = "Flutterwave couldn't verify the bank account ($why). Check the bank and account number in the store profile.";
        return null;
    }
    q('REPLACE INTO flw_subaccounts (owner, subaccount_id, bank_code, account_number, account_name) VALUES (?, ?, ?, ?, ?)',
        [$key, $id, $code, $acct, mb_substr($name, 0, 120) ?: null]);
    q('DELETE FROM flw_subaccounts WHERE owner = ?', ['fail:' . $key]);
    return $id;
}

/**
 * Links a seller's bank account to Flutterwave as soon as they are approved or save their bank details, so any
 * problem shows up straight away instead of when a buyer is waiting. Returns a line for the seller, or ''.
 * Never stops the save: a Flutterwave problem is only reported.
 */
function flw_link_seller(int $uid): string
{
    if (!flw_on()) return '';
    try {
        $s = row("SELECT s.*, u.email, u.phone FROM aipay_stores s JOIN users u ON u.id = s.user_id
                  JOIN memberships m ON m.user_id = s.user_id AND m.product = 'aipay' AND m.role = 'merchant' AND m.status = 'approved' WHERE s.user_id = ?", [$uid]);
        if (!$s) return '';
        if (flw_subaccount('aipay:' . $uid, (string) $s['bank_name'], (string) $s['account_number'], (string) $s['business_name'], (string) $s['email'], (string) ($s['phone'] ?? ''))) {
            return ' Online payments go straight to your bank account.';
        }
        $why = (string) ($GLOBALS['flw_sub_why'] ?? '');
        flw_sub_failed('aipay:' . $uid, $uid);
        return " Online payments can't reach your bank account yet: $why";
    } catch (Throwable $e) {
        error_log('Flutterwave: linking seller ' . $uid . ': ' . $e->getMessage());
        return '';
    }
}

/** GreenFed's bank account, linked when an administrator saves it. Returns a line for the administrator, or ''. */
function flw_link_greenfed(): string
{
    if (!flw_on()) return '';
    try {
        $b = gf_settings()['bank'];
        if (flw_subaccount('greenfed', $b['bank_name'], $b['account_number'], 'GreenFed', (string) (config()['admin_notify_email'] ?? 'info@rehohub.com'), '')) {
            return ' Online GreenFed payments go to this account.';
        }
        return " Flutterwave couldn't link this account: " . ($GLOBALS['flw_sub_why'] ?? '') . ' Online GreenFed payments go to Rehohub until it is fixed.';
    } catch (Throwable $e) {
        error_log('Flutterwave: linking GreenFed: ' . $e->getMessage());
        return '';
    }
}

/** Tells the seller (or GreenFed's administrators) once a day why online payments can't reach their bank account. */
function flw_sub_failed(string $owner, int $sellerId = 0, int $trainerId = 0): void
{
    $why = (string) ($GLOBALS['flw_sub_why'] ?? '');
    $key = 'fail:' . (flw_cfg()['test'] ? 'test:' : '') . $owner;
    $last = row('SELECT created_at FROM flw_subaccounts WHERE owner = ?', [$key]);
    if ($last && strtotime($last['created_at'] . ' UTC') > time() - 86400) return;
    q("REPLACE INTO flw_subaccounts (owner, subaccount_id, bank_code, account_number, account_name, created_at) VALUES (?, '', '', '', ?, ?)",
        [$key, mb_substr($why, 0, 120), now_utc()]);
    error_log("Flutterwave: no subaccount for $owner: $why");
    $msg = "AiPay can't send online payments to your bank account yet: $why Until it's fixed, buyers pay you by bank transfer.";
    if ($trainerId) {
        $t = "AiRise can't pay your course sales into your bank account yet: $why Learners can't buy your paid courses until it's fixed.";
        air_note($trainerId, 'Fix your payout account', $t . ' Update it in the trainer studio → Payouts.', 'trainer.html', true);
    } elseif ($sellerId) {
        aipay_note($sellerId, $msg, 'pay');
        aipay_mail($sellerId, 'Set up online payments for your AiPay store', $msg . "\n\nOpen AiPay → Settings → Store profile: " . site_url('products/aipay.html'));
    } else {
        $to = (string) (config()['admin_notify_email'] ?? '');
        if ($to !== '' && valid_email($to)) send_mail($to, 'GreenFed online payments go to Rehohub for now', "GreenFed's bank account couldn't be linked to Flutterwave: $why\n\nOnline GreenFed payments are being settled to Rehohub's account until the GreenFed bank details (GreenFed → Prices and bank) are fixed.");
    }
}

/**
 * What is being paid for, checked against the database for the signed-in person.
 * Returns base, title, subaccount, commission and where to send the person back to.
 */
function flw_target(string $purpose, int $id, array $u): array
{
    $uid = (int) $u['id'];
    switch ($purpose) {
        case 'aipay_order':
            $o = row('SELECT * FROM aipay_orders WHERE id = ? AND buyer_id = ?', [$id, $uid]);
            if (!$o || !in_array($o['status'], ['awaiting_payment', 'payment_sent'], true)) fail(409, 'state', 'This order is not waiting for payment.');
            $s = row('SELECT s.*, u.email, u.phone FROM aipay_stores s JOIN users u ON u.id = s.user_id WHERE s.user_id = ?', [(int) $o['merchant_id']]);
            $sub = $s ? flw_subaccount('aipay:' . (int) $o['merchant_id'], (string) $s['bank_name'], (string) $s['account_number'], (string) $s['business_name'],
                (string) $s['email'], (string) ($s['phone'] ?? '')) : null;
            if (!$sub) {
                flw_sub_failed('aipay:' . (int) $o['merchant_id'], (int) $o['merchant_id']);
                fail(409, 'not_online', "This store can't take online payments yet, so please pay by bank transfer. We've let the seller know.");
            }
            return ['base' => (int) $o['total'], 'title' => 'AiPay order #' . $o['code'], 'sub' => $sub,
                'commission' => (int) round((int) $o['subtotal'] * flw_cfg()['commission'] / 100), 'back' => 'products/aipay.html#/orders'];
        case 'aipay_fee':
            $s = row('SELECT * FROM aipay_stores WHERE user_id = ?', [$uid]);
            if (!$s) fail(409, 'no_store', 'Set up your store profile first.');
            if (!in_array($s['fee_status'], ['unpaid', 'rejected', 'submitted'], true)) fail(409, 'already', 'Your review fee is already confirmed.');
            return ['base' => AIPAY_FEE, 'title' => 'AiPay store review fee', 'sub' => null, 'commission' => 0, 'back' => 'products/aipay.html#/welcome'];
        case 'aimove_topup':
            $amt = int_in('amount');
            if ($amt < 100 || $amt > 5000000) fail(422, 'invalid', 'Enter between NGN 100 and NGN 5,000,000.', ['amount' => 'Enter between NGN 100 and NGN 5,000,000.']);
            if (!row("SELECT 1 FROM memberships WHERE user_id = ? AND product = 'aimove' AND role = 'customer' AND status = 'approved'", [$uid])) {
                fail(403, 'forbidden', 'Your account does not have AiMove customer access.');
            }
            return ['base' => $amt, 'title' => 'AiMove wallet top-up', 'sub' => null, 'commission' => 0, 'back' => 'products/aimove.html#/wallet'];
        case 'aimove_fare':
            $j = row('SELECT * FROM aimove_partner_jobs WHERE id = ? AND customer_id = ?', [$id, $uid]);
            if (!$j || !in_array($j['status'], ['awaiting_payment', 'payment_sent'], true)) fail(409, 'state', 'This delivery is already paid.');
            return ['base' => (int) $j['total'], 'title' => 'AiMove delivery fare', 'sub' => null, 'commission' => 0,
                'back' => $j['source'] === 'aipay' ? 'products/aipay.html#/orders' : 'products/greenfed.html#/orders/' . (int) $j['source_id']];
        case 'airise_course':
            $c = air_course_row($id);
            if (!$c || $c['status'] !== 'published' || air_course_price($c) < 1) fail(404, 'not_found', 'This course is not for sale.');
            if ((int) $c['trainer_id'] === $uid) fail(409, 'state', 'This is your own course.');
            if (air_owns($uid, $id)) fail(409, 'already', 'You already have this course.');
            $price = air_course_price($c);
            $a = air_payout_account((int) $c['trainer_id']);
            $tr = row('SELECT email, phone, full_name FROM users WHERE id = ?', [(int) $c['trainer_id']]);
            $sub = $a ? flw_subaccount('airise:' . (int) $c['trainer_id'], $a['bank_name'], $a['account_number'], $tr['full_name'] . ' (AiRise trainer)', (string) $tr['email'], (string) ($tr['phone'] ?? '')) : null;
            if (!$sub) {
                if ($a) flw_sub_failed('airise:' . (int) $c['trainer_id'], 0, (int) $c['trainer_id']);
                fail(409, 'not_online', "This course can't be bought online right now. We've let the trainer know.");
            }
            $share = (int) floor($price * air_share_pct() / 100);
            return ['base' => $price, 'title' => 'AiRise course: ' . $c['title'], 'sub' => $sub, 'commission' => $price - $share, 'exact_sub' => $share,
                'back' => 'products/airise/learn.html?course=t' . $id];
        case 'airise_recruit':
            if (!row("SELECT 1 FROM memberships WHERE user_id = ? AND product = 'airise' AND role = 'employer' AND status = 'approved'", [$uid])) {
                fail(403, 'forbidden', 'Only approved AiRise employers can buy a recruiting pack.');
            }
            $c = air_pack_cfg();
            return ['base' => $c['price'], 'title' => "AiRise recruiting pack ({$c['size']} candidates)", 'sub' => null, 'commission' => 0, 'back' => 'products/airise/talent.html'];
        case 'greenfed_order':
            $o = row('SELECT * FROM gf_orders WHERE id = ? AND user_id = ?', [$id, $uid]);
            if (!$o || !in_array($o['status'], ['AWAITING_PAYMENT', 'PAYMENT_SENT'], true)) fail(409, 'state', 'This order is not waiting for payment.');
            $b = gf_settings()['bank'];
            $sub = flw_subaccount('greenfed', $b['bank_name'], $b['account_number'], 'GreenFed', (string) (config()['admin_notify_email'] ?? 'info@rehohub.com'), '');
            if (!$sub) flw_sub_failed('greenfed');
            return ['base' => (int) $o['total'], 'title' => 'GreenFed ' . ($o['kind'] === 'plan' ? 'meal plan' : 'grocery order') . ' #' . $o['id'],
                'sub' => $sub, 'commission' => 0, 'back' => 'products/greenfed.html#/orders/' . (int) $o['id']];
    }
    fail(422, 'invalid', 'Unknown payment.');
}

/** POST pay/quote {purpose, id, amount}: what the person will pay online, including their share of the fee. */
function r_pay_quote(): never
{
    $u = require_user();
    if (!flw_on()) fail(404, 'not_online', 'Online payment is not switched on yet. Please pay by bank transfer.');
    $purpose = str_in('purpose', 20);
    $t = flw_target($purpose, int_in('id'), $u);
    $p = flw_price($t['base']);
    ok(['base' => $p['base'], 'fee' => $p['buyer_fee'], 'total' => $p['total'], 'title' => $t['title']]);
}

/** POST pay/start: records the payment and returns Flutterwave's secure payment page. */
function r_pay_start(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    rate_limit('pay-start:' . $uid, 30, 3600);
    $c = flw_cfg();
    if (!$c) fail(404, 'not_online', 'Online payment is not switched on yet. Please pay by bank transfer.');
    $purpose = str_in('purpose', 20);
    if (!in_array($purpose, FLW_PURPOSES, true)) fail(422, 'invalid', 'Unknown payment.');
    $id = int_in('id');
    $t = flw_target($purpose, $id, $u);
    $p = flw_price($t['base']);
    $main = 0;
    if ($t['sub']) {
        // What Rehohub keeps from the split: the commission, plus Flutterwave's fee if it is taken from our share.
        $main = $t['commission'] + ($c['fee_from'] === 'main' ? $p['fee'] : 0);
        if (isset($t['exact_sub'])) {
            // The trainer gets exactly their share of the price; Rehohub's part covers the rest of the fee.
            $main = $p['total'] - $t['exact_sub'] - ($c['fee_from'] === 'subaccount' ? $p['fee'] : 0);
        }
        if ($main >= $p['total']) fail(409, 'state', 'This amount is too small to pay online. Please pay by bank transfer.');
    }
    $ref = 'RH-' . strtoupper(bin2hex(random_bytes(8)));
    q('INSERT INTO payments (tx_ref, purpose, ref_id, user_id, base, buyer_fee, total, fee, commission, subaccount, main_share) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$ref, $purpose, $purpose === 'aimove_topup' ? 0 : $id, $uid, $p['base'], $p['buyer_fee'], $p['total'], $p['fee'], $t['commission'], $t['sub'], $main]);
    $body = [
        'tx_ref' => $ref, 'amount' => $p['total'], 'currency' => 'NGN', 'redirect_url' => site_url('api/pay/return'),
        'payment_options' => 'card,banktransfer,ussd',
        'customer' => ['email' => $u['email'], 'name' => $u['full_name'], 'phonenumber' => (string) ($u['phone'] ?? '')],
        'customizations' => ['title' => 'Rehohub', 'description' => $t['title'], 'logo' => site_url('assets/img/favicon.svg')],
        'meta' => ['purpose' => $purpose, 'ref_id' => $id],
    ];
    if ($t['sub']) {
        $body['subaccounts'] = [['id' => $t['sub'], 'transaction_charge_type' => 'flat', 'transaction_charge' => $main]];
    }
    $r = flw_http('POST', 'payments', $body);
    $link = (string) ($r['data']['link'] ?? '');
    if ($link === '' || !preg_match(is_dev() ? '#^https?://#' : '#^https://#', $link)) {
        q("UPDATE payments SET status = 'failed', note = 'Could not start' WHERE tx_ref = ?", [$ref]);
        fail(502, 'gateway', 'We could not reach the payment service. Please try again, or pay by bank transfer.');
    }
    audit($uid, 'payment_started', $uid, ['purpose' => $purpose, 'ref' => $ref, 'total' => $p['total']]);
    ok(['link' => $link, 'ref' => $ref]);
}

/** Asks Flutterwave about a payment and, if it really succeeded, completes what it paid for. Returns the status. */
function flw_check(array $p, ?int $flwId = null): string
{
    if ($p['status'] === 'successful') return 'successful';
    $r = $flwId ? flw_http('GET', "transactions/$flwId/verify") : flw_http('GET', 'transactions/verify_by_reference', null, ['tx_ref' => $p['tx_ref']]);
    if (($r['status'] ?? '') !== 'success' || !is_array($r['data'] ?? null)) return 'pending';
    $d = $r['data'];
    $st = strtolower((string) ($d['status'] ?? ''));
    if ($st === 'failed' || $st === 'cancelled') {
        q("UPDATE payments SET status = 'failed', flw_id = ? WHERE id = ? AND status = 'pending'", [(int) ($d['id'] ?? 0) ?: null, (int) $p['id']]);
        return 'failed';
    }
    if ($st !== 'successful') return 'pending';
    if (($d['tx_ref'] ?? '') !== $p['tx_ref'] || strtoupper((string) ($d['currency'] ?? '')) !== 'NGN' || (float) ($d['amount'] ?? 0) < (int) $p['total']) {
        error_log('Flutterwave: payment ' . $p['tx_ref'] . ' does not match (amount, currency or reference)');
        q("UPDATE payments SET note = 'Amount or reference did not match: check in Flutterwave' WHERE id = ?", [(int) $p['id']]);
        return 'pending';
    }
    return flw_complete((int) $p['id'], (int) ($d['id'] ?? 0), (string) ($d['payment_type'] ?? '')) ? 'successful' : 'pending';
}

/** Marks a payment successful (once) and does what it paid for. */
function flw_complete(int $paymentId, int $flwId, string $method): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    $p = row('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
    if (!$p || $p['status'] === 'successful') {
        $pdo->commit();
        return (bool) $p;
    }
    q("UPDATE payments SET status = 'successful', flw_id = ?, method = ?, paid_at = ? WHERE id = ?", [$flwId ?: null, mb_substr($method, 0, 30) ?: null, now_utc(), $paymentId]);
    $after = flw_fulfil($p, $method ?: 'online');
    $pdo->commit();
    if ($after) $after();
    audit((int) $p['user_id'], 'payment_received', (int) $p['user_id'], ['purpose' => $p['purpose'], 'ref' => $p['tx_ref'], 'total' => (int) $p['total']]);
    return true;
}

/** Inside the payment's database transaction. Returns work to do after it is saved (e.g. send a rider), or null. */
function flw_fulfil(array $p, string $method): ?callable
{
    $id = (int) $p['ref_id'];
    $uid = (int) $p['user_id'];
    $how = 'Paid online (' . str_replace('_', ' ', $method) . ')';
    $refund = function (string $what) use ($p) {
        q('UPDATE payments SET note = ? WHERE id = ?', ["Paid after the $what was cancelled: refund the customer in Flutterwave", (int) $p['id']]);
        $to = (string) (config()['admin_notify_email'] ?? '');
        if ($to !== '' && valid_email($to)) {
            send_mail($to, 'Online payment to refund', "Payment {$p['tx_ref']} of NGN " . number_format((int) $p['total']) . " arrived after the $what was cancelled.\n\nRefund it from the Flutterwave dashboard (Transactions → find the reference → Refund).");
        }
    };
    switch ($p['purpose']) {
        case 'aipay_order':
            $o = row('SELECT o.*, s.business_name store_name FROM aipay_orders o LEFT JOIN aipay_stores s ON s.user_id = o.merchant_id WHERE o.id = ? FOR UPDATE', [$id]);
            if (!$o || !in_array($o['status'], ['awaiting_payment', 'payment_sent'], true)) {
                $refund('order');
                return null;
            }
            q('UPDATE aipay_orders SET status = ?, paid_at = ?, pay_sender = ?, pay_bank = ? WHERE id = ?',
                [$o['delivery'] === 'digital' ? 'delivered' : 'processing', now_utc(), 'Online payment', 'Flutterwave', $id]);
            q('UPDATE aipay_products p JOIN aipay_order_items i ON i.product_id = p.id SET p.sold = p.sold + i.qty WHERE i.order_id = ?', [$id]);
            $ref = '#' . $o['code'];
            $msg = 'Your payment of ' . naira((int) $o['total']) . " for order $ref is confirmed. " . ($o['delivery'] === 'digital' ? 'Your download is ready in My orders.' : ($o['store_name'] ?: 'The store') . ' is preparing it.');
            aipay_note($uid, $msg, 'pay');
            aipay_note((int) $o['merchant_id'], "Order $ref was paid online (" . naira((int) $o['total']) . '). Prepare it for the buyer.', 'pay');
            return function () use ($uid, $o, $ref, $msg) {
                aipay_mail($uid, "AiPay order $ref", $msg);
                aipay_mail((int) $o['merchant_id'], "Order $ref paid", "Order $ref was paid online. The money is settled to your bank account by Flutterwave, less AiPay's commission and fees.");
            };
        case 'aipay_fee':
            q("UPDATE aipay_stores SET fee_status = 'confirmed', fee_sender = ?, fee_bank = 'Flutterwave', fee_submitted_at = COALESCE(fee_submitted_at, ?), fee_reviewed_at = ?, fee_note = NULL WHERE user_id = ?",
                [$how, now_utc(), now_utc(), $uid]);
            aipay_note($uid, 'Your ' . naira(AIPAY_FEE) . ' review fee is paid. We are reviewing your store.', 'pay');
            return function () use ($uid) {
                $to = (string) (config()['admin_notify_email'] ?? '');
                $s = row('SELECT business_name FROM aipay_stores WHERE user_id = ?', [$uid]);
                if ($to !== '' && valid_email($to)) {
                    send_mail($to, 'AiPay store ready to review', ($s['business_name'] ?? 'A store') . ' paid the review fee online. Review the store in the admin console: ' . site_url('account/admin.html'));
                }
            };
        case 'aimove_topup':
            q("INSERT INTO aimove_ledger (user_id, account, kind, amount, status, title, ref) VALUES (?, 'wallet', 'topup', ?, 'done', 'Top up (online)', ?)", [$uid, (int) $p['base'], $p['tx_ref']]);
            am_note($uid, 'Top-up successful', 'NGN ' . number_format((int) $p['base']) . ' was added to your wallet.', '#/wallet');
            return null;
        case 'aimove_fare':
            $j = row('SELECT * FROM aimove_partner_jobs WHERE id = ? FOR UPDATE', [$id]);
            $src = $j && $j['source'] === 'aipay' ? 'AiPay' : 'GreenFed';
            q("INSERT INTO aimove_ledger (user_id, account, kind, amount, status, title, ref) VALUES (?, 'wallet', 'topup', ?, 'done', ?, ?)",
                [$uid, (int) $p['base'], "Delivery fare ($src order, online)", $p['tx_ref']]);
            if (!$j || !in_array($j['status'], ['awaiting_payment', 'payment_sent'], true)) {
                am_note($uid, 'Payment added to your wallet', 'NGN ' . number_format((int) $p['base']) . ' is in your AiMove wallet.', '#/wallet');
                return null;
            }
            if ($j['status'] === 'payment_sent' && $j['topup_id']) {
                q("UPDATE aimove_ledger SET status = 'rejected', title = CONCAT(title, ' (paid online instead)') WHERE id = ? AND status = 'pending'", [(int) $j['topup_id']]);
            }
            $paid = amp_pay_from_wallet($j);
            return $paid ? fn () => amp_try_dispatch((int) $j['id']) : null;
        case 'airise_course':
            $c = air_course_row($id);
            if (!$c) return null;
            $share = (int) floor((int) $p['base'] * air_share_pct() / 100);
            q('INSERT IGNORE INTO airise_purchases (course_id, learner_id, price, trainer_share, payment_ref) VALUES (?, ?, ?, ?, ?)', [$id, $uid, (int) $p['base'], $share, $p['tx_ref']]);
            air_note($uid, 'Course unlocked', "\"{$c['title']}\" is yours. Start learning whenever you like.", 'learn.html?course=t' . $id);
            air_note((int) $c['trainer_id'], 'New sale', "A learner bought \"{$c['title']}\". NGN " . number_format($share) . ' is paid into your bank account by Flutterwave.', 'trainer.html', true);
            return null;
        case 'airise_recruit':
            $c = air_pack_cfg();
            q("INSERT INTO airise_packs (employer_id, contacts, amount, status, method, payment_ref, paid_at) VALUES (?, ?, ?, 'paid', 'online', ?, ?)",
                [$uid, $c['size'], (int) $p['base'], $p['tx_ref'], now_utc()]);
            air_note($uid, 'Recruiting pack ready', "You can now open full profiles and contact {$c['size']} candidates.", 'talent.html');
            return null;
        case 'greenfed_order':
            $o = row('SELECT * FROM gf_orders WHERE id = ? FOR UPDATE', [$id]);
            if (!$o || !in_array($o['status'], ['AWAITING_PAYMENT', 'PAYMENT_SENT'], true)) {
                $refund('order');
                return null;
            }
            q("UPDATE gf_orders SET status = 'PAID', paid_at = ?, note = NULL, pay_sender = ?, pay_bank = 'Flutterwave' WHERE id = ?", [now_utc(), $how, $id]);
            gf_event($id, 'PAID');
            $kind = $o['kind'] === 'plan' ? 'meal plan' : 'grocery order';
            gf_note($uid, $o['kind'] === 'plan' ? 'Meal Plan' : 'Grocery', "Your payment for $kind confirmed", 'Your payment of NGN ' . number_format((int) $o['total']) . ' has been confirmed. Our team is on it.', '#/orders/' . $id);
            return null;
    }
    return null;
}

/** GET pay/return: Flutterwave sends the buyer back here. Check the payment, then go back to the app. */
function r_pay_return(): never
{
    $ref = preg_replace('/[^A-Z0-9-]/', '', strtoupper((string) ($_GET['tx_ref'] ?? ''))) ?? '';
    $p = $ref !== '' ? row('SELECT * FROM payments WHERE tx_ref = ?', [$ref]) : null;
    $go = function (string $path, string $st) {
        [$page, $hash] = array_pad(explode('#', $path, 2), 2, '');
        header('Content-Type: text/html; charset=utf-8');
        header('Location: ' . site_url($page) . (str_contains($page, '?') ? '&' : '?') . 'pay=' . $st . ($hash !== '' ? '#' . $hash : ''), true, 302);
        exit;
    };
    if (!$p) $go('index.html', 'unknown');
    $back = [
        'aipay_order' => 'products/aipay.html#/orders', 'aipay_fee' => 'products/aipay.html#/welcome', 'aimove_topup' => 'products/aimove.html#/wallet',
        'airise_recruit' => 'products/airise/talent.html', 'airise_course' => 'products/airise/learn.html?course=t' . (int) $p['ref_id'],
        'greenfed_order' => 'products/greenfed.html#/orders/' . (int) $p['ref_id'],
    ][$p['purpose']] ?? null;
    if ($p['purpose'] === 'aimove_fare') {
        $j = row('SELECT source, source_id FROM aimove_partner_jobs WHERE id = ?', [(int) $p['ref_id']]);
        $back = $j && $j['source'] === 'greenfed' ? 'products/greenfed.html#/orders/' . (int) $j['source_id'] : 'products/aipay.html#/orders';
    }
    $status = strtolower((string) ($_GET['status'] ?? ''));
    if ($status === 'cancelled') $go($back, 'cancelled');
    rate_limit('pay-return:' . client_ip(), 60, 600);
    $tid = (int) ($_GET['transaction_id'] ?? 0);
    $st = flw_check($p, $tid ?: null);
    $go($back, $st === 'successful' ? 'ok' : ($st === 'failed' ? 'failed' : 'pending'));
}

/** POST pay/webhook: Flutterwave tells us about payments and transfers. Checked with the secret hash, then re-asked. */
function r_pay_webhook(): never
{
    $c = flw_cfg();
    $sent = (string) ($_SERVER['HTTP_VERIF_HASH'] ?? '');
    if (!$c || $c['hash'] === '' || !hash_equals($c['hash'], $sent)) {
        fail(401, 'unauthorised', 'Not accepted.');
    }
    $in = input();
    $event = (string) ($in['event'] ?? '');
    $d = is_array($in['data'] ?? null) ? $in['data'] : [];
    if ($event === 'charge.completed' && !empty($d['tx_ref'])) {
        $p = row('SELECT * FROM payments WHERE tx_ref = ?', [mb_substr((string) $d['tx_ref'], 0, 40)]);
        if ($p) flw_check($p, (int) ($d['id'] ?? 0) ?: null);
    } elseif ($event === 'transfer.completed' && !empty($d['reference'])) {
        $t = row('SELECT * FROM flw_transfers WHERE reference = ?', [mb_substr((string) $d['reference'], 0, 60)]);
        if ($t) flw_transfer_check($t, (int) ($d['id'] ?? 0) ?: null);
    }
    ok(['received' => true]);
}

// ------------------------------------------------------------------ AiMove rider payouts
/** Sends a pending AiMove payout (aimove_ledger row) with a Flutterwave transfer. Returns [sent, message]. */
function flw_send_payout(array $l): array
{
    if (!flw_on()) return [false, 'Online payouts are not switched on.'];
    $m = $l['meta'] ? (json_decode($l['meta'], true) ?: []) : [];
    $code = flw_bank_code((string) ($m['bank'] ?? ''));
    $acct = preg_replace('/\D/', '', (string) ($m['acct'] ?? '')) ?? '';
    if (!$code || strlen($acct) !== 10) return [false, 'This bank can\'t be paid automatically. Pay it by hand, then mark it paid.'];
    $was = row('SELECT * FROM flw_transfers WHERE ledger_id = ?', [(int) $l['id']]);
    if ($was && in_array($was['status'], ['sent', 'successful'], true)) return [true, 'Already sent.'];
    if ($was) q('DELETE FROM flw_transfers WHERE ledger_id = ?', [(int) $l['id']]);
    $ref = 'RH-PO-' . (int) $l['id'] . '-' . strtoupper(bin2hex(random_bytes(3)));
    $amt = abs((int) $l['amount']);
    q("INSERT INTO flw_transfers (ledger_id, reference, amount, status) VALUES (?, ?, ?, 'sent')", [(int) $l['id'], $ref, $amt]);
    $r = flw_http('POST', 'transfers', ['account_bank' => $code, 'account_number' => $acct, 'amount' => $amt, 'currency' => 'NGN', 'debit_currency' => 'NGN',
        'narration' => 'AiMove earnings', 'reference' => $ref, 'beneficiary_name' => (string) ($m['name'] ?? '')]);
    if (($r['status'] ?? '') !== 'success') {
        $why = mb_substr((string) ($r['message'] ?? 'No reply from Flutterwave'), 0, 250);
        q("UPDATE flw_transfers SET status = 'error', note = ? WHERE ledger_id = ?", [$why, (int) $l['id']]);
        $to = (string) (config()['admin_notify_email'] ?? '');
        if ($to !== '' && valid_email($to)) {
            send_mail($to, 'AiMove payout not sent', 'A rider payout of NGN ' . number_format($amt) . " could not be sent through Flutterwave: $why\n\nIt is waiting in AiMove → Operations → Money (and Admin console → Payments to confirm). Check your Flutterwave balance and whitelisted IP, then try again or pay it by hand.");
        }
        return [false, "Flutterwave could not send it: $why"];
    }
    q('UPDATE flw_transfers SET flw_id = ? WHERE ledger_id = ?', [(int) ($r['data']['id'] ?? 0) ?: null, (int) $l['id']]);
    return [true, 'Sent to the rider\'s bank through Flutterwave.'];
}

/** Asks Flutterwave how a payout went and settles the rider's earnings. */
function flw_transfer_check(array $t, ?int $flwId = null): void
{
    if (!in_array($t['status'], ['sent'], true)) return;
    $id = $flwId ?: (int) $t['flw_id'];
    $r = $id ? flw_http('GET', "transfers/$id") : flw_http('GET', 'transfers', null, ['reference' => $t['reference']]);
    $d = $r['data'] ?? null;
    if (is_array($d) && array_is_list($d)) $d = $d[0] ?? null;
    if (!is_array($d) || ($d['reference'] ?? $t['reference']) !== $t['reference']) return;
    $st = strtoupper((string) ($d['status'] ?? ''));
    if (!in_array($st, ['SUCCESSFUL', 'FAILED'], true)) return;
    $pdo = db();
    $pdo->beginTransaction();
    $l = row("SELECT * FROM aimove_ledger WHERE id = ? AND status = 'pending' FOR UPDATE", [(int) $t['ledger_id']]);
    $amt = 'NGN ' . number_format((int) $t['amount']);
    if ($st === 'SUCCESSFUL') {
        q("UPDATE flw_transfers SET status = 'successful', flw_id = COALESCE(flw_id, ?) WHERE ledger_id = ?", [(int) ($d['id'] ?? 0) ?: null, (int) $t['ledger_id']]);
        if ($l) {
            q("UPDATE aimove_ledger SET status = 'done', reviewed_at = ? WHERE id = ?", [now_utc(), (int) $l['id']]);
            am_note((int) $l['user_id'], 'Payout sent', "$amt was paid to your bank.", '#/rider/earnings');
        }
    } else {
        $why = mb_substr((string) ($d['complete_message'] ?? 'The bank did not accept it'), 0, 250);
        q("UPDATE flw_transfers SET status = 'failed', note = ? WHERE ledger_id = ?", [$why, (int) $t['ledger_id']]);
        if ($l) {
            q("UPDATE aimove_ledger SET status = 'rejected', reviewed_at = ? WHERE id = ?", [now_utc(), (int) $l['id']]);
            am_note((int) $l['user_id'], 'Payout not sent', "Your $amt payout could not be paid ($why), so it is back in your earnings. Check your bank details in Profile.", '#/rider/earnings');
        }
    }
    $pdo->commit();
}

/** Puts a rider's earnings into one payout and (in 'auto' mode) sends it. */
function flw_rider_payout(int $uid): ?string
{
    $c = flw_cfg();
    if (!$c) return null;
    $pdo = db();
    $pdo->beginTransaction();
    $p = am_profile($uid, true);
    $bal = am_balance($uid, 'earnings');
    $waiting = row("SELECT 1 FROM aimove_ledger WHERE user_id = ? AND account = 'earnings' AND kind = 'payout' AND status = 'pending'", [$uid]);
    if ($waiting || $bal < $c['min_payout'] || !$p['bank_acct'] || !flw_bank_code((string) $p['bank_name'])) {
        $pdo->rollBack();
        return null;
    }
    q("INSERT INTO aimove_ledger (user_id, account, kind, amount, status, title, ref, meta) VALUES (?, 'earnings', 'payout', ?, 'pending', 'Daily payout', ?, ?)",
        [$uid, -$bal, "{$p['bank_name']} •••• " . substr((string) $p['bank_acct'], -4), json_encode(['bank' => $p['bank_name'], 'acct' => $p['bank_acct'], 'name' => $p['bank_holder'], 'auto' => true])]);
    $lid = (int) $pdo->lastInsertId();
    $pdo->commit();
    if ($c['payouts'] === 'auto') {
        flw_send_payout(row('SELECT * FROM aimove_ledger WHERE id = ?', [$lid]));
    }
    return "rider $uid: NGN $bal";
}

/** What operations see for a payout: sending through Flutterwave, failed to send, or waiting. */
function flw_payout_state(int $ledgerId): ?array
{
    $t = row('SELECT status, note FROM flw_transfers WHERE ledger_id = ?', [$ledgerId]);
    return $t ? ['status' => $t['status'], 'note' => (string) $t['note']] : null;
}

/** Run by cron.php: catch payments and payouts whose webhook was missed; once a day, pay riders. */
function flw_cron(bool $payouts): array
{
    $log = [];
    if (!flw_on()) return ['Flutterwave is not switched on.'];
    foreach (q("SELECT * FROM payments WHERE status = 'pending' AND created_at < ? AND created_at > ? ORDER BY id LIMIT 200", [utc_plus(-300), utc_plus(-3 * 86400)])->fetchAll() as $p) {
        $st = flw_check($p);
        if ($st === 'pending' && strtotime($p['created_at'] . ' UTC') < time() - 86400) {
            q("UPDATE payments SET status = 'failed', note = COALESCE(note, 'Not completed within a day') WHERE id = ? AND status = 'pending'", [(int) $p['id']]);
            $st = 'failed';
        }
        $log[] = "payment {$p['tx_ref']}: $st";
    }
    foreach (q("SELECT * FROM flw_transfers WHERE status = 'sent' AND created_at < ? LIMIT 200", [utc_plus(-120)])->fetchAll() as $t) {
        flw_transfer_check($t);
        $log[] = "payout {$t['reference']} checked";
    }
    if ($payouts) {
        foreach (q("SELECT DISTINCT user_id FROM memberships WHERE product = 'aimove' AND role = 'rider' AND status = 'approved'")->fetchAll() as $r) {
            if ($done = flw_rider_payout((int) $r['user_id'])) $log[] = 'payout ' . $done;
        }
    }
    return $log;
}

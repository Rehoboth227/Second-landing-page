<?php
/*
 * Paid AiRise trainer courses.
 * - A trainer course is free (price 0) or paid (the trainer sets the price, NGN 500 to NGN 2,000,000).
 * - Before sending a paid course for review, the trainer adds the bank account they are paid into. It is
 *   linked to Flutterwave as a subaccount, so each sale settles straight to the trainer: 85% of the price
 *   ('airise' => ['trainer_share_percent' => 85]); Rehohub keeps the rest.
 * - Learners buy online (Flutterwave, purpose 'airise_course'). Until they have, a paid course shows its
 *   outline only: lessons, files, progress and the quiz stay closed. The trainer and administrators always
 *   have access. AiRise's own series courses stay free.
 */
declare(strict_types=1);

const AIR_PRICE_MIN = 500;
const AIR_PRICE_MAX = 2000000;

function air_share_pct(): int
{
    return max(0, min(100, (int) ((config()['airise'] ?? [])['trainer_share_percent'] ?? 85)));
}

function air_course_price(array $c): int
{
    $d = is_array($c['data'] ?? null) ? $c['data'] : (json_decode((string) ($c['data'] ?? ''), true) ?: []);
    return max(0, (int) ($d['price'] ?? 0));
}

function air_owns(int $uid, int $courseId): bool
{
    return (bool) row('SELECT 1 FROM airise_purchases WHERE course_id = ? AND learner_id = ?', [$courseId, $uid]);
}

/** May this person study this trainer course? Free courses: everyone; paid: buyers, its trainer and administrators. */
function air_course_open(array $c, int $uid, array $roles): bool
{
    return air_course_price($c) === 0 || (int) $c['trainer_id'] === $uid || in_array('admin', $roles, true) || air_owns($uid, (int) $c['id']);
}

function air_payout_account(int $uid): ?array
{
    return row("SELECT * FROM payout_accounts WHERE user_id = ? AND product = 'airise'", [$uid]) ?: null;
}

/** Links the trainer's payout account to Flutterwave. Returns [linked, message]. */
function air_link_trainer(int $uid): array
{
    $a = air_payout_account($uid);
    if (!$a) return [false, 'Add the bank account you want to be paid into (Payouts tab).'];
    if (!flw_on()) return [true, ''];
    $u = row('SELECT email, phone, full_name FROM users WHERE id = ?', [$uid]);
    try {
        if (flw_subaccount('airise:' . $uid, $a['bank_name'], $a['account_number'], $u['full_name'] . ' (AiRise trainer)', (string) $u['email'], (string) ($u['phone'] ?? ''))) {
            return [true, ''];
        }
    } catch (Throwable $e) {
        error_log('Flutterwave: linking trainer ' . $uid . ': ' . $e->getMessage());
        $GLOBALS['flw_sub_why'] = 'No reply from Flutterwave.';
    }
    return [false, (string) ($GLOBALS['flw_sub_why'] ?? 'Flutterwave could not link the account.')];
}

/** GET airise/payout: the trainer's payout account, sales and earnings. POST: save the payout account. */
function r_air_payout(): never
{
    [$u] = air_require('trainer');
    $uid = (int) $u['id'];
    $a = air_payout_account($uid);
    $sales = q('SELECT p.*, c.title, u.full_name FROM airise_purchases p JOIN airise_courses c ON c.id = p.course_id JOIN users u ON u.id = p.learner_id
                WHERE c.trainer_id = ? ORDER BY p.created_at DESC LIMIT 300', [$uid])->fetchAll();
    $sub = row('SELECT account_name FROM flw_subaccounts WHERE owner = ?', [(flw_on() && flw_cfg()['test'] ? 'test:' : '') . 'airise:' . $uid]);
    ok([
        'account' => $a ? ['bank_name' => $a['bank_name'], 'account_number' => $a['account_number'], 'account_name' => $a['account_name']] : null,
        'linked' => (bool) $sub, 'verified_name' => $sub['account_name'] ?? null, 'online' => flw_on(), 'share' => air_share_pct(),
        'min' => AIR_PRICE_MIN, 'max' => AIR_PRICE_MAX, 'banks' => array_map(fn ($b) => in_array($b, ['fcmb', 'uba', 'gtbank'], true) ? ($b === 'gtbank' ? 'GTBank' : strtoupper($b)) : ucwords($b), array_keys(FLW_BANK_NAMES)),
        'sales' => array_map(fn ($s) => ['course' => $s['title'], 'learner' => explode(' ', $s['full_name'])[0], 'price' => (int) $s['price'],
            'share' => (int) $s['trainer_share'], 'at' => $s['created_at']], $sales),
        'earned' => array_sum(array_map(fn ($s) => (int) $s['trainer_share'], $sales)),
    ]);
}

function r_air_payout_save(): never
{
    [$u] = air_require('trainer');
    $uid = (int) $u['id'];
    rate_limit('air-payout:' . $uid, 20, 3600);
    $bank = str_in('bank_name', 80);
    $acct = preg_replace('/\D/', '', str_in('account_number', 20)) ?? '';
    $name = str_in('account_name', 120);
    $e = [];
    if (!flw_bank_code($bank)) $e['bank_name'] = 'Choose your bank from the list.';
    if (strlen($acct) !== 10) $e['account_number'] = 'Account numbers have 10 digits.';
    if (mb_strlen($name) < 2) $e['account_name'] = 'Enter the name on the account.';
    if ($e) fail(422, 'invalid', 'Please check the highlighted fields.', $e);
    q("REPLACE INTO payout_accounts (user_id, product, bank_name, account_number, account_name) VALUES (?, 'airise', ?, ?, ?)", [$uid, $bank, $acct, $name]);
    audit($uid, 'payout_account_saved', $uid, ['product' => 'airise']);
    [$linked, $why] = air_link_trainer($uid);
    ok(['linked' => $linked, 'message' => $linked ? 'Saved. ' . air_share_pct() . '% of each sale of your paid courses is paid into this account.' : "Saved, but Flutterwave couldn't link it: $why"]);
}

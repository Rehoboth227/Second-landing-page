<?php
/*
 * AiPay and GreenFed deliveries carried by AiMove riders ("partner deliveries").
 *
 * One Rehohub account uses every service, so the buyer is also the AiMove customer of their delivery: they
 * see it, its tracking and its PIN in AiMove too. The buyer pays the AiMove fare to AiMove (never to the AiPay
 * seller or GreenFed): from their AiMove wallet, or by bank transfer to Rehohub that an administrator confirms
 * in the admin console's "Payments to confirm". The fare is held in escrow like any AiMove delivery and
 * released to the rider when the recipient's PIN is entered.
 *
 * The delivery is sent to riders once it is paid AND the order is packed (AiPay: the seller marks it "ready";
 * GreenFed: packaging marks it "packaged"). Online riders get a pop-up. When the rider picks it up the order
 * shows "on the way"; when the PIN is entered the order is delivered.
 */
declare(strict_types=1);

const AMP_KG = 3.0; // packages from stores and groceries: a motorcycle-sized parcel unless told otherwise

function amp_quote(array $o, array $d, float $kg = AMP_KG): array
{
    $route = am_route($o, $d);
    $km = $route ? $route['km'] : am_est_km($o, $d);
    $f = am_quote($km, $kg, 'SAME_DAY', 'auto', (int) am_lagos_now()->format('G'), 0);
    $f['kmSource'] = $route ? 'road' : 'estimate';
    return $f;
}

/** The pickup point of an AiPay store or GreenFed's hub. */
function amp_origin(string $source, int $merchant = 0): array
{
    if ($source === 'aipay') {
        $s = aipay_store($merchant) ?: [];
        return ['addr' => trim(($s['street'] ?? '') . ', ' . ($s['city'] ?? ''), ', '), 'state' => (string) ($s['state'] ?? ''),
            'phone' => (string) ($s['phone'] ?? ''), 'note' => 'Collect from ' . ($s['business_name'] ?? 'the store') . ' (AiPay order)'];
    }
    $h = gf_settings()['hub'];
    return ['addr' => $h['address'], 'state' => $h['state'], 'phone' => $h['phone'], 'note' => 'Collect from GreenFed (grocery order)'];
}

/** Every account can use AiMove: make sure the buyer has the (automatic) AiMove customer side. */
function amp_ensure_customer(int $uid): void
{
    q("INSERT IGNORE INTO memberships (user_id, product, role, status, reviewed_at, review_note) VALUES (?, 'aimove', 'customer', 'approved', ?, 'Added with an AiMove delivery')",
        [$uid, now_utc()]);
}

function amp_create(string $source, int $sid, int $uid, array $o, array $d, string $items, array $fare): void
{
    amp_ensure_customer($uid);
    q('INSERT INTO aimove_partner_jobs (source, source_id, customer_id, origin, dest, items, kg, fare, total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$source, $sid, $uid, json_encode($o), json_encode($d), mb_substr($items, 0, 160), AMP_KG, json_encode($fare), (int) $fare['total']]);
}

function amp_job(string $source, int $sid): ?array
{
    return row('SELECT * FROM aimove_partner_jobs WHERE source = ? AND source_id = ?', [$source, $sid]);
}

/** What the order pages show about the AiMove delivery. $buyer: the viewer is the buyer (sees the PIN and wallet). */
function amp_out(?array $j, bool $buyer): ?array
{
    if (!$j) return null;
    $f = json_decode($j['fare'], true) ?: [];
    $out = ['id' => (int) $j['id'], 'status' => $j['status'], 'total' => (int) $j['total'], 'km' => $f['km'] ?? null,
        'vehicle' => $f['vehicleName'] ?? ($f['vehicle'] ?? ''), 'eta' => $f['minutes'] ?? null, 'kmSource' => $f['kmSource'] ?? 'estimate',
        'origin' => json_decode($j['origin'], true), 'dest' => json_decode($j['dest'], true), 'delivery' => null];
    if ($j['delivery_id'] && ($d = row('SELECT d.*, u.full_name rider, u.phone rider_phone FROM aimove_deliveries d LEFT JOIN users u ON u.id = d.rider_id WHERE d.id = ?', [(int) $j['delivery_id']]))) {
        $out['delivery'] = ['id' => (int) $d['id'], 'tracking' => $d['tracking'], 'status' => $d['status'], 'rider' => $d['rider'] ?: null,
            'riderPhone' => $d['rider'] ? $d['rider_phone'] : null, 'rated' => $d['rating'] !== null, 'pin' => $buyer && !in_array($d['status'], ['DELIVERED', 'CANCELLED'], true) ? $d['pin'] : null];
    }
    if ($buyer) {
        $out['wallet'] = am_balance((int) $j['customer_id'], 'wallet');
        $out['pay_to'] = AM_COLLECT;
    }
    return $out;
}

/** Takes the fare from the buyer's AiMove wallet into escrow. Returns false if the balance is too low. */
function amp_pay_from_wallet(array $j): bool
{
    $uid = (int) $j['customer_id'];
    am_profile($uid, true);
    if (am_balance($uid, 'wallet') < (int) $j['total']) return false;
    q("INSERT INTO aimove_ledger (user_id, account, kind, amount, title, ref) VALUES (?, 'wallet', 'payment', ?, ?, ?)",
        [$uid, -(int) $j['total'], 'Paid into escrow (' . ($j['source'] === 'aipay' ? 'AiPay' : 'GreenFed') . ' delivery)', 'J-' . $j['id']]);
    q("UPDATE aimove_partner_jobs SET status = 'paid' WHERE id = ?", [(int) $j['id']]);
    return true;
}

/** Is the order packed and ready for a rider? */
function amp_order_ready(array $j): bool
{
    if ($j['source'] === 'aipay') {
        return (bool) row("SELECT 1 FROM aipay_orders WHERE id = ? AND status = 'ready'", [(int) $j['source_id']]);
    }
    return (bool) row("SELECT 1 FROM gf_orders WHERE id = ? AND status = 'PACKAGED'", [(int) $j['source_id']]);
}

/** Sends a paid, packed delivery to AiMove riders (with a pop-up for online riders). */
function amp_try_dispatch(int $jobId): void
{
    $j = row('SELECT * FROM aimove_partner_jobs WHERE id = ?', [$jobId]);
    if (!$j || $j['status'] !== 'paid' || !amp_order_ready($j)) return;
    $f = json_decode($j['fare'], true) ?: [];
    do {
        $tracking = 'R-' . implode('-', array_map(fn () => (string) random_int(1000, 9999), range(1, 4)));
    } while (row('SELECT 1 FROM aimove_deliveries WHERE tracking = ?', [$tracking]));
    q('INSERT INTO aimove_deliveries (tracking, customer_id, status, service, vehicle, items, kg, worth, km, origin, dest, fare, total, rider_share, pin)
       VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?)', [
        $tracking, (int) $j['customer_id'], 'REQUESTED', 'SAME_DAY', $f['vehicle'] ?? 'bike', $j['items'], (float) $j['kg'], (float) ($f['km'] ?? 0),
        $j['origin'], $j['dest'], $j['fare'], (int) $j['total'], (int) ($f['riderShare'] ?? round((int) $j['total'] * 0.85)),
        str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
    ]);
    $did = (int) db()->lastInsertId();
    am_event($did, 'REQUESTED');
    q("UPDATE aimove_partner_jobs SET status = 'dispatched', delivery_id = ? WHERE id = ?", [$did, $jobId]);
    $from = $j['source'] === 'aipay' ? 'AiPay' : 'GreenFed';
    am_note((int) $j['customer_id'], 'Finding a rider', "Your $from order is packed. An AiMove rider will collect it · $tracking", '#/track/' . $did);
    foreach (q("SELECT p.user_id FROM aimove_profiles p JOIN memberships m ON m.user_id = p.user_id AND m.product = 'aimove' AND m.role = 'rider' AND m.status = 'approved'
                WHERE p.online = 1 AND p.user_id <> ?", [(int) $j['customer_id']])->fetchAll() as $r) {
        am_note((int) $r['user_id'], "New $from delivery", $j['items'] . ' · earn NGN ' . number_format((int) ($f['riderShare'] ?? 0)), '#/rider');
    }
}

/** Called by AiMove when a partner delivery moves on: the order follows it. */
function amp_after_delivery(int $deliveryId, string $status): void
{
    $j = row('SELECT * FROM aimove_partner_jobs WHERE delivery_id = ?', [$deliveryId]);
    if (!$j) return;
    $sid = (int) $j['source_id'];
    if ($j['source'] === 'aipay') {
        $o = row('SELECT * FROM aipay_orders WHERE id = ?', [$sid]);
        if (!$o) return;
        if ($status === 'PICKED_UP' && $o['status'] === 'ready') {
            q("UPDATE aipay_orders SET status = 'shipped' WHERE id = ?", [$sid]);
            aipay_note((int) $o['buyer_id'], "Order #{$o['code']} is on its way with an AiMove rider.", 'order');
            aipay_note((int) $o['merchant_id'], "An AiMove rider collected order #{$o['code']}.", 'order');
        } elseif ($status === 'DELIVERED' && in_array($o['status'], ['ready', 'shipped'], true)) {
            q("UPDATE aipay_orders SET status = 'delivered' WHERE id = ?", [$sid]);
            aipay_note((int) $o['buyer_id'], "Order #{$o['code']} was delivered by AiMove. Enjoy!", 'order');
            aipay_note((int) $o['merchant_id'], "Order #{$o['code']} was delivered to the buyer.", 'order');
        } elseif ($status === 'CANCELLED') {
            q("UPDATE aimove_partner_jobs SET status = 'cancelled' WHERE id = ?", [(int) $j['id']]);
            aipay_note((int) $o['merchant_id'], "The AiMove delivery for order #{$o['code']} was cancelled by AiMove operations. Contact the buyer.", 'order');
        }
        return;
    }
    $o = row('SELECT * FROM gf_orders WHERE id = ?', [$sid]);
    if (!$o) return;
    $to = ['PICKED_UP' => 'EN_ROUTE', 'DELIVERED' => 'DELIVERED'][$status] ?? null;
    if ($to && $o['status'] !== $to && $o['status'] !== 'DELIVERED') {
        q('UPDATE gf_orders SET status = ? WHERE id = ?', [$to, $sid]);
        gf_event($sid, $to);
        gf_note((int) $o['user_id'], 'Grocery', $to === 'EN_ROUTE' ? 'Your groceries are on the way' : 'Your groceries were delivered',
            $to === 'EN_ROUTE' ? 'An AiMove rider collected your grocery order #' . $sid . '. Track it in AiMove.' : 'Grocery order #' . $sid . ' was delivered. Rate each stage from your order page.', '#/orders/' . $sid);
    } elseif ($status === 'CANCELLED') {
        q("UPDATE aimove_partner_jobs SET status = 'cancelled' WHERE id = ?", [(int) $j['id']]);
    }
}

/** The order was cancelled: refund a paid fare to the buyer's AiMove wallet. */
function amp_cancel(string $source, int $sid): void
{
    $j = amp_job($source, $sid);
    if (!$j || in_array($j['status'], ['cancelled', 'dispatched'], true)) return;
    if ($j['status'] === 'paid') {
        q("INSERT INTO aimove_ledger (user_id, account, kind, amount, title, ref) VALUES (?, 'wallet', 'refund', ?, 'Delivery fare refunded (order cancelled)', ?)",
            [(int) $j['customer_id'], (int) $j['total'], 'J-' . $j['id']]);
        am_note((int) $j['customer_id'], 'Delivery fare refunded', 'NGN ' . number_format((int) $j['total']) . ' was returned to your AiMove wallet.', '#/wallet');
    }
    q("UPDATE aimove_partner_jobs SET status = 'cancelled' WHERE id = ?", [(int) $j['id']]);
}

/** After an administrator confirms a transfer for a delivery fare: pay it and send the delivery if packed. */
function amp_after_topup(array $ledger): void
{
    $m = $ledger['meta'] ? (json_decode($ledger['meta'], true) ?: []) : [];
    if (empty($m['partner_job'])) return;
    $j = row('SELECT * FROM aimove_partner_jobs WHERE id = ?', [(int) $m['partner_job']]);
    if (!$j || $j['status'] !== 'payment_sent') return;
    if (amp_pay_from_wallet($j)) {
        am_note((int) $j['customer_id'], 'Delivery fare paid', 'Your transfer was confirmed and your delivery fare is paid. A rider is sent as soon as your order is packed.', '#/wallet');
        amp_try_dispatch((int) $j['id']);
    }
}

// ------------------------------------------------------------------ routes
/** The AiMove fare for an AiPay order to this address (shown in a pop-up at checkout). */
function r_amp_quote(): never
{
    $u = require_user();
    rate_limit('amp-quote:' . $u['id'], 120, 3600);
    $in = input();
    $source = str_in('source', 10) === 'greenfed' ? 'greenfed' : 'aipay';
    $a = is_array($in['address'] ?? null) ? $in['address'] : [];
    $d = ['addr' => trim(sub_in($a, 'street', 200) . ', ' . sub_in($a, 'city', 80), ', '), 'state' => sub_in($a, 'state', 30), 'phone' => sub_in($a, 'phone', 30),
        'name' => $u['full_name'], 'note' => ''];
    if (mb_strlen($d['addr']) < 5) fail(422, 'invalid', 'Enter the delivery address.');
    $o = amp_origin($source, int_in('store'));
    if ($source === 'aipay' && $o['addr'] === '') fail(404, 'not_found', 'Store not found.');
    $f = amp_quote($o, $d);
    ok(['fare' => $f, 'from' => $o['addr'], 'to' => $d['addr'], 'collect' => AM_COLLECT, 'wallet' => am_balance((int) $u['id'], 'wallet')]);
}

/** The buyer pays the fare: from the AiMove wallet, or says they transferred it to Rehohub. */
function r_amp_pay(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    rate_limit('amp-pay:' . $uid, 30, 3600);
    $pdo = db();
    $pdo->beginTransaction();
    $j = row('SELECT * FROM aimove_partner_jobs WHERE id = ? AND customer_id = ? FOR UPDATE', [int_in('job'), $uid]);
    if (!$j) {
        $pdo->rollBack();
        fail(404, 'not_found', 'Delivery not found.');
    }
    if ($j['status'] !== 'awaiting_payment') {
        $pdo->rollBack();
        fail(409, 'state', $j['status'] === 'payment_sent' ? 'We are confirming your transfer.' : 'This delivery is already paid.');
    }
    if (str_in('method', 10) === 'wallet') {
        if (!amp_pay_from_wallet($j)) {
            $pdo->rollBack();
            fail(402, 'low_balance', 'Your AiMove wallet balance is too low. Pay by transfer instead, or top up your wallet.');
        }
        $pdo->commit();
        amp_try_dispatch((int) $j['id']);
        ok(['message' => 'Delivery paid from your AiMove wallet. A rider is sent as soon as the order is packed.']);
    }
    $sender = str_in('sender', 120);
    $bank = str_in('bank', 80);
    if (mb_strlen($sender) < 2 || mb_strlen($bank) < 2) {
        $pdo->rollBack();
        fail(422, 'invalid', 'Enter the name and bank you paid from.', ['sender' => 'Enter the name on your account.']);
    }
    $src = $j['source'] === 'aipay' ? 'AiPay' : 'GreenFed';
    q("INSERT INTO aimove_ledger (user_id, account, kind, amount, status, title, ref, meta) VALUES (?, 'wallet', 'topup', ?, 'pending', ?, ?, ?)",
        [$uid, (int) $j['total'], "Delivery fare ($src order)", "$sender · $bank", json_encode(['sender' => $sender, 'bank' => $bank, 'partner_job' => (int) $j['id']])]);
    q("UPDATE aimove_partner_jobs SET status = 'payment_sent', topup_id = ? WHERE id = ?", [(int) $pdo->lastInsertId(), (int) $j['id']]);
    $pdo->commit();
    $to = (string) (config()['admin_notify_email'] ?? '');
    if ($to !== '' && valid_email($to)) {
        send_mail($to, 'AiMove delivery fare to confirm', "{$u['full_name']} ({$u['email']}) says they transferred NGN " . number_format((int) $j['total']) .
            " for the AiMove delivery of a $src order.\nFrom: $sender ($bank)\n\nConfirm it in the admin console → Payments to confirm: " . site_url('account/admin.html#payments'));
    }
    ok(['message' => 'Thanks. Your delivery is paid as soon as we confirm the transfer.']);
}

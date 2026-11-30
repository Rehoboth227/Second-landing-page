<?php
/*
 * AiRise recruiting for employers.
 *   Free: search learners (summary cards), check certificate numbers, post opportunities, see who applied.
 *   Paid: a recruiting pack (default NGN 50,000 for 10 candidates) unlocks full profiles (documents,
 *   about, certificates) while it has candidates left, and each candidate the employer contacts (an email
 *   through AiRise, or shortlisting an applicant) uses one. Contacting the same learner again is free, and
 *   their email address is shown only once they have been contacted, so the charge can't be sidestepped.
 * Packs are paid online (Flutterwave, purpose 'airise_recruit') or by bank transfer to Rehohub that an
 * administrator confirms (Admin console → Payments to confirm).
 * Settings (optional): 'airise' => ['recruit_pack_price' => 50000, 'recruit_pack_size' => 10].
 */
declare(strict_types=1);

function air_pack_cfg(): array
{
    $c = config()['airise'] ?? [];
    return ['price' => max(0, (int) ($c['recruit_pack_price'] ?? 50000)), 'size' => max(1, (int) ($c['recruit_pack_size'] ?? 10))];
}

/** What an employer has bought and used. */
function air_recruit_state(int $emp): array
{
    $bought = (int) row("SELECT COALESCE(SUM(contacts), 0) n FROM airise_packs WHERE employer_id = ? AND status = 'paid'", [$emp])['n'];
    $used = (int) row('SELECT COUNT(*) n FROM airise_contacts WHERE employer_id = ?', [$emp])['n'];
    return ['bought' => $bought, 'used' => $used, 'left' => max(0, $bought - $used),
        'pending' => (bool) row("SELECT 1 FROM airise_packs WHERE employer_id = ? AND status = 'pending'", [$emp])] + air_pack_cfg();
}

function air_contacted(int $emp, int $learner): bool
{
    return (bool) row('SELECT 1 FROM airise_contacts WHERE employer_id = ? AND learner_id = ?', [$emp, $learner]);
}

/** Full profiles: administrators always; employers while their pack has candidates left, or for people they contacted. */
function air_can_view(int $emp, array $roles, int $learner): bool
{
    return in_array('admin', $roles, true) || air_contacted($emp, $learner) || air_recruit_state($emp)['left'] > 0;
}

function air_pay_needed(): never
{
    $c = air_pack_cfg();
    fail(402, 'payment_required', 'Unlock full profiles and recruiting: NGN ' . number_format($c['price']) . " for {$c['size']} candidates.");
}

/** Uses one candidate from the employer's pack (free if this learner was already contacted). */
function air_use_contact(int $emp, int $learner, string $how): void
{
    if (air_contacted($emp, $learner)) return;
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    row('SELECT id FROM users WHERE id = ? FOR UPDATE', [$emp]); // one at a time per employer
    if (air_recruit_state($emp)['left'] < 1) {
        if ($own) $pdo->rollBack();
        air_pay_needed();
    }
    q('INSERT IGNORE INTO airise_contacts (employer_id, learner_id, how) VALUES (?, ?, ?)', [$emp, $learner, $how]);
    if ($own) $pdo->commit();
    audit($emp, 'airise_candidate_contacted', $learner, ['how' => $how]);
}

/** GET airise/recruit: the employer's pack, who they've contacted, and how to pay. */
function r_air_recruit(): never
{
    [$u] = air_require('employer');
    $uid = (int) $u['id'];
    ok(air_recruit_state($uid) + [
        'contacted' => array_map('intval', array_column(q('SELECT learner_id FROM airise_contacts WHERE employer_id = ?', [$uid])->fetchAll(), 'learner_id')),
        'packs' => array_map(fn ($p) => ['contacts' => (int) $p['contacts'], 'amount' => (int) $p['amount'], 'status' => $p['status'], 'method' => $p['method'],
            'at' => $p['created_at'], 'note' => (string) $p['note']], q('SELECT * FROM airise_packs WHERE employer_id = ? ORDER BY id DESC LIMIT 50', [$uid])->fetchAll()),
        'collect' => AM_COLLECT, 'online' => flw_on(),
    ]);
}

/** POST airise/recruit: {action: transfer, sender, bank} or {action: contact, learner, message}. */
function r_air_recruit_act(): never
{
    [$u] = air_require('employer');
    $uid = (int) $u['id'];
    rate_limit('air-recruit:' . $uid, 120, 3600);
    $action = str_in('action', 12);
    if ($action === 'transfer') {
        $sender = str_in('sender', 120);
        $bank = str_in('bank', 80);
        $e = [];
        if (mb_strlen($sender) < 2) $e['sender'] = 'Enter the name on the account you paid from.';
        if (mb_strlen($bank) < 2) $e['bank'] = 'Enter the bank you paid from.';
        if ($e) fail(422, 'invalid', 'Please check the highlighted fields.', $e);
        if (air_recruit_state($uid)['pending']) fail(409, 'pending', 'We are already confirming a payment from you.');
        $c = air_pack_cfg();
        q("INSERT INTO airise_packs (employer_id, contacts, amount, status, method, pay_sender, pay_bank) VALUES (?, ?, ?, 'pending', 'transfer', ?, ?)",
            [$uid, $c['size'], $c['price'], $sender, $bank]);
        $to = (string) (config()['admin_notify_email'] ?? '');
        if ($to !== '' && valid_email($to)) {
            send_mail($to, 'AiRise recruiting pack to confirm', "{$u['full_name']} ({$u['email']}) says they transferred NGN " . number_format($c['price']) .
                ' for an AiRise recruiting pack (' . $c['size'] . " candidates).\nFrom: $sender ($bank)\n\nConfirm it in the admin console → Payments to confirm: " . site_url('account/admin.html#payments'));
        }
        ok(['message' => 'Thanks. Your pack starts as soon as we confirm the transfer, usually within a few hours.']);
    }
    if ($action === 'contact') {
        $lid = int_in('learner');
        $msg = trim(str_in('message', 2000));
        $l = row("SELECT u.id, u.full_name, u.email FROM airise_profiles p JOIN users u ON u.id = p.user_id AND u.status IN ('active', 'warning')
                  WHERE p.user_id = ? AND p.visible = 1", [$lid]);
        if (!$l) fail(404, 'not_found', 'This portfolio is not available.');
        if (mb_strlen($msg) < 20) fail(422, 'invalid', 'Write a short message (at least 20 characters): the role and how to reply.', ['message' => 'Write at least 20 characters.']);
        air_use_contact($uid, $lid, 'email');
        $m = row("SELECT details FROM memberships WHERE user_id = ? AND product = 'airise' AND role = 'employer'", [$uid]);
        $d = $m && $m['details'] ? (json_decode($m['details'], true) ?: []) : [];
        $company = (string) ($d['company_name'] ?? '') ?: $u['full_name'];
        send_mail($l['email'], "$company would like to talk to you",
            "Hello {$l['full_name']},\n\n{$u['full_name']} of $company found your AiRise portfolio and sent you this message:\n\n$msg\n\n" .
            "Reply to them at {$u['email']}. AiRise never asks you to pay to apply for a job.");
        air_note($lid, "$company contacted you", "{$u['full_name']} of $company sent you a message by email. Reply to {$u['email']}.", 'opportunities.html');
        ok(['message' => "Sent. {$l['full_name']} can reply to you at {$u['email']}.", 'email' => $l['email']] + air_recruit_state($uid));
    }
    fail(422, 'invalid', 'Unknown action.');
}

/** POST admin/airise/pack {id, decision: confirm|reject, note}: an administrator checks a transfer. */
function r_air_admin_pack(): never
{
    [$a] = air_require('admin');
    $aid = (int) $a['id'];
    $p = row("SELECT p.*, u.email, u.full_name FROM airise_packs p JOIN users u ON u.id = p.employer_id WHERE p.id = ? AND p.status = 'pending'", [int_in('id')]);
    if (!$p) fail(404, 'not_found', 'No payment waiting with that reference.');
    if ((int) $p['employer_id'] === $aid) fail(403, 'forbidden', 'Another administrator must confirm your own payment.');
    $decision = str_in('decision', 10);
    $note = str_in('note', 300);
    if (!in_array($decision, ['confirm', 'reject'], true)) fail(422, 'invalid', 'Choose confirm or reject.');
    q('UPDATE airise_packs SET status = ?, reviewed_by = ?, paid_at = ?, note = ? WHERE id = ?',
        [$decision === 'confirm' ? 'paid' : 'rejected', $aid, $decision === 'confirm' ? now_utc() : null, $note ?: null, (int) $p['id']]);
    audit($aid, 'airise_pack_' . $decision, (int) $p['employer_id'], ['amount' => (int) $p['amount']]);
    air_note((int) $p['employer_id'], $decision === 'confirm' ? 'Recruiting pack ready' : 'Payment not received',
        $decision === 'confirm' ? "You can now open full profiles and contact {$p['contacts']} candidates." : "We couldn't find your transfer. " . ($note ?: 'Please check and tell us again.'), 'talent.html', true);
    ok(['message' => 'Saved.']);
}

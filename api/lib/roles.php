<?php
/*
 * Leaving a service, and removing a role from someone.
 * - Anyone can leave one service or role from My account (e.g. stop being an AiMove rider) without closing the
 *   whole account. Their history (orders, deliveries, certificates, wallet) is kept, so if they join again later
 *   it comes back. Roles that need approval are reviewed again when they re-apply.
 * - A super administrator can remove any single role from any account (e.g. keep someone as an administrator only)
 *   without touching the account's status. Product administrators can remove non-administrator roles in their own
 *   products. Handing a product to a new administrator: invite them (Invitations), then remove the old one's role.
 * - A role can't be left or removed while it has unfinished work (open orders, a delivery in progress, a published
 *   course), and the last super administrator can't be removed.
 */
declare(strict_types=1);

/** Why this role can't be dropped yet, or null. */
function role_blocker(int $uid, string $product, string $role): ?string
{
    $n = fn (string $sql, array $a) => (int) (row($sql, $a)['n'] ?? 0);
    $open = "status NOT IN ('delivered', 'cancelled')";
    if ($product === 'rehohub' && $role === 'admin') {
        $others = $n("SELECT COUNT(*) n FROM memberships m JOIN users u ON u.id = m.user_id
                      WHERE m.product = 'rehohub' AND m.role = 'admin' AND m.status = 'approved' AND u.status IN ('active', 'warning') AND u.id <> ?", [$uid]);
        if ($others < 1) return 'This is the last super administrator. Make someone else a super administrator first.';
    }
    if ($product === 'aipay' && $role === 'merchant' && ($k = $n("SELECT COUNT(*) n FROM aipay_orders WHERE merchant_id = ? AND $open", [$uid]))) {
        return "The store still has $k open order" . ($k === 1 ? '' : 's') . '. Finish or cancel them first.';
    }
    if ($product === 'aipay' && $role === 'customer' && ($k = $n("SELECT COUNT(*) n FROM aipay_orders WHERE buyer_id = ? AND $open", [$uid]))) {
        return "There are still $k open AiPay order" . ($k === 1 ? '' : 's') . '. Wait until they are delivered or cancel them first.';
    }
    if ($product === 'aimove' && $role === 'rider' && ($k = $n("SELECT COUNT(*) n FROM aimove_deliveries WHERE rider_id = ? AND status IN ('ASSIGNED', 'PICKED_UP', 'IN_TRANSIT')", [$uid]))) {
        return "There is still $k delivery in progress. Complete it first.";
    }
    if ($product === 'aimove' && $role === 'customer' && ($k = $n("SELECT COUNT(*) n FROM aimove_deliveries WHERE customer_id = ? AND status IN ('SCHEDULED', 'REQUESTED', 'ASSIGNED', 'PICKED_UP', 'IN_TRANSIT')", [$uid]))) {
        return "There " . ($k === 1 ? 'is' : 'are') . " still $k delivery" . ($k === 1 ? '' : 'ies') . ' on the way or booked. Wait for them or cancel them first.';
    }
    if ($product === 'greenfed' && $role === 'customer' && ($k = $n("SELECT COUNT(*) n FROM gf_orders WHERE user_id = ? AND status NOT IN ('DELIVERED', 'CANCELLED')", [$uid]))) {
        return "There " . ($k === 1 ? 'is' : 'are') . " still $k open GreenFed order" . ($k === 1 ? '' : 's') . '. Wait until they are delivered or cancel them first.';
    }
    if ($product === 'airise' && $role === 'trainer' && ($k = $n('SELECT COUNT(*) n FROM airise_courses WHERE trainer_id = ? AND (live IS NOT NULL OR status = \'review\')', [$uid]))) {
        return "There " . ($k === 1 ? 'is' : 'are') . " still $k published course" . ($k === 1 ? '' : 's') . ' (or one in review). AiRise must take them down first.';
    }
    return null;
}

/** Deletes the membership and the documents uploaded for that application (their rows go with it). */
function role_drop(array $m): void
{
    foreach (q('SELECT stored_as FROM application_docs WHERE membership_id = ?', [(int) $m['id']])->fetchAll() as $d) {
        @unlink(app_docs_dir() . '/' . basename((string) $d['stored_as']));
    }
    q('DELETE FROM memberships WHERE id = ?', [(int) $m['id']]);
}

function role_label(string $product, string $role): string
{
    if ($product === 'rehohub') return 'Rehohub super administrator';
    return (PRODUCTS[$product]['name'] ?? $product) . ' ' . strtolower(ROLE_NAMES[$role] ?? $role);
}

/** POST me/memberships/leave: stop using one service or role. */
function r_me_leave(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    rate_limit('leave:' . $uid, 20, 3600);
    $product = str_in('product', 20);
    $role = str_in('role', 20);
    $m = row('SELECT * FROM memberships WHERE user_id = ? AND product = ? AND role = ?', [$uid, $product, $role]);
    if (!$m) fail(404, 'not_found', 'That is not on your account.');
    if ($m['status'] === 'suspended') fail(409, 'suspended', 'This role is suspended. Contact info@rehohub.com.');
    if ($m['status'] === 'approved' && ($why = role_blocker($uid, $product, $role))) fail(409, 'busy', $why);
    role_drop($m);
    audit($uid, 'membership_left', $uid, ['product' => $product, 'role' => $role, 'was' => $m['status']]);
    $label = role_label($product, $role);
    ok(session_payload() + ['message' => $m['status'] === 'pending' ? "Application for $label withdrawn." : "You've left $label. Your history is kept; you can join again from My account."]);
}

/** POST admin/memberships/remove: take one role away from someone, leaving the rest of their account as it is. */
function r_admin_member_remove(): never
{
    $admin = require_admin();
    $aid = (int) $admin['id'];
    $m = row('SELECT m.*, u.email, u.full_name FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.id = ?', [(int) (input()['id'] ?? 0)]);
    if (!$m) fail(404, 'not_found', 'Role not found.');
    $super = is_super_admin($aid);
    $allowed = $m['role'] === 'admin' || $m['product'] === 'rehohub' ? $super : in_array($m['product'], admin_products($aid), true);
    if (!$allowed) fail(403, 'forbidden', 'Only a super administrator can remove administrator roles.');
    if ((int) $m['user_id'] === $aid) fail(403, 'forbidden', 'To drop one of your own roles, use My account → Leave.');
    if ($m['status'] === 'approved' && ($why = role_blocker((int) $m['user_id'], $m['product'], $m['role']))) fail(409, 'busy', $why);
    $note = str_in('note', 300);
    role_drop($m);
    audit($aid, 'membership_removed', (int) $m['user_id'], ['product' => $m['product'], 'role' => $m['role'], 'was' => $m['status'], 'note' => $note]);
    $label = role_label($m['product'], $m['role']);
    send_mail($m['email'], 'Update on your Rehohub account', "Hello {$m['full_name']},\n\n$label has been removed from your Rehohub account. The rest of your account is unchanged."
        . ($note !== '' ? "\n\nReason: $note" : '') . "\n\nQuestions? Contact info@rehohub.com.");
    ok(['message' => "$label removed from {$m['full_name']}'s account."]);
}

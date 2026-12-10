<?php
/*
 * Ratings and reviews shared by the products (one table, `reviews`).
 *
 *   aipay_store     an AiPay store (id: the merchant's user id). Who may rate: a buyer with a delivered order from it.
 *   airise_course   an AiRise course (id: series slug or "t<id>"). Who may rate: a learner who has started it.
 *   airise_class    an AiRise class, i.e. a trainer's cohort (id: cohort id). Who may rate: a member of the class.
 *   airise_trainer  an AiRise trainer (id: their user id). Who may rate: a learner in one of their classes or courses.
 *
 * AiMove riders are rated per delivery (aimove_deliveries.rating) and GreenFed plans per order (gf_orders.review);
 * those stay where they are because each rating belongs to one delivery or one order.
 *
 * One review per person per subject: rating again updates it. Names are shown as first name and initial.
 * The owner of the subject (the store, the trainer) can reply once. Administrators of the product and super
 * administrators can hide a review that breaks the rules; hidden reviews do not count towards the average.
 */
declare(strict_types=1);

const RV_TYPES = ['aipay_store' => 'aipay', 'airise_course' => 'airise', 'airise_class' => 'airise', 'airise_trainer' => 'airise'];

function rv_type(string $t): string
{
    if (!isset(RV_TYPES[$t])) fail(422, 'invalid', 'Unknown review type.');
    return $t;
}

/** The thing being rated: ['title', 'owner' (user id or null), 'link' (for notifications)], or null if it does not exist. */
function rv_subject(string $type, string $id): ?array
{
    if ($type === 'aipay_store') {
        $sid = ctype_digit($id) ? (int) $id : 0;
        if ($sid <= 0 || !aipay_is_live($sid)) return null;
        $s = aipay_store($sid);
        return ['title' => $s['business_name'], 'owner' => $sid];
    }
    if ($type === 'airise_course') {
        $info = air_course_info($id);
        if (!$info) return null;
        if (isset($info['row'])) return ['title' => $info['title'], 'owner' => (int) $info['row']['trainer_id']];
        $o = row('SELECT id FROM users WHERE email = ?', [air_series_owner_email()]);
        return ['title' => $info['title'], 'owner' => $o ? (int) $o['id'] : null];
    }
    if ($type === 'airise_class') {
        $c = ctype_digit($id) ? row('SELECT * FROM airise_cohorts WHERE id = ?', [(int) $id]) : null;
        return $c ? ['title' => $c['name'], 'owner' => (int) $c['trainer_id']] : null;
    }
    if ($type === 'airise_trainer') {
        $t = ctype_digit($id) ? row("SELECT u.id, u.full_name FROM users u JOIN memberships m ON m.user_id = u.id AND m.product = 'airise' AND m.role = 'trainer' AND m.status = 'approved' WHERE u.id = ?", [(int) $id]) : null;
        return $t ? ['title' => $t['full_name'], 'owner' => (int) $t['id']] : null;
    }
    return null;
}

/** Why this account may not rate the subject, or null when it may. */
function rv_blocker(string $type, string $id, array $subj, int $uid): ?string
{
    if ($subj['owner'] === $uid) return 'You cannot rate your own ' . ['aipay_store' => 'store', 'airise_course' => 'course', 'airise_class' => 'class', 'airise_trainer' => 'profile'][$type] . '.';
    if ($type === 'aipay_store') {
        return row("SELECT 1 FROM aipay_orders WHERE buyer_id = ? AND merchant_id = ? AND status = 'delivered' LIMIT 1", [$uid, (int) $id])
            ? null : 'You can review this store once an order from it has been delivered to you.';
    }
    if ($type === 'airise_course') {
        $started = row('SELECT 1 FROM airise_progress WHERE user_id = ? AND course = ? LIMIT 1', [$uid, $id])
            || row('SELECT 1 FROM airise_certs WHERE user_id = ? AND course = ? LIMIT 1', [$uid, $id]);
        return $started ? null : 'You can rate this course once you have finished at least one lesson.';
    }
    if ($type === 'airise_class') {
        return row('SELECT 1 FROM airise_cohort_members WHERE cohort_id = ? AND user_id = ?', [(int) $id, $uid])
            ? null : 'Only members of this class can rate it.';
    }
    if ($type === 'airise_trainer') {
        $tid = (int) $id;
        $ok = row('SELECT 1 FROM airise_cohort_members m JOIN airise_cohorts c ON c.id = m.cohort_id WHERE c.trainer_id = ? AND m.user_id = ? LIMIT 1', [$tid, $uid])
            || row("SELECT 1 FROM airise_progress p JOIN airise_courses c ON p.course = CONCAT('t', c.id) WHERE c.trainer_id = ? AND p.user_id = ? LIMIT 1", [$tid, $uid]);
        return $ok ? null : 'You can rate a trainer once you are in one of their classes or have started one of their courses.';
    }
    return 'You cannot rate this.';
}

function rv_can_moderate(?int $uid, string $type): bool
{
    return $uid !== null && (is_super_admin($uid) || in_array(RV_TYPES[$type], admin_products($uid), true));
}

/** "Adunni B." */
function rv_short_name(string $full): string
{
    $p = preg_split('/\s+/', trim($full)) ?: [''];
    $first = $p[0] !== '' ? $p[0] : 'Customer';
    return count($p) > 1 ? $first . ' ' . mb_strtoupper(mb_substr(end($p), 0, 1)) . '.' : $first;
}

function rv_out(array $r, ?int $viewer, bool $mod): array
{
    $o = ['id' => (int) $r['id'], 'name' => rv_short_name((string) $r['full_name']), 'stars' => (int) $r['stars'], 'note' => (string) $r['note'],
        'at' => $r['created_at'], 'edited' => $r['updated_at'] !== $r['created_at'], 'reply' => $r['reply'] !== null ? (string) $r['reply'] : null,
        'replyAt' => $r['reply_at'], 'mine' => $viewer !== null && (int) $r['user_id'] === $viewer];
    if ($mod) $o['hidden'] = (bool) $r['hidden'];
    return $o;
}

/** Average and count of the visible reviews of several subjects of one type: [id => ['avg', 'count']]. */
function rv_summaries(string $type, array $ids): array
{
    $ids = array_values(array_unique(array_map('strval', $ids)));
    if (!$ids) return [];
    $out = [];
    foreach (array_chunk($ids, 200) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        foreach (q("SELECT subject_id, AVG(stars) a, COUNT(*) n FROM reviews WHERE subject_type = ? AND hidden = 0 AND subject_id IN ($in) GROUP BY subject_id", array_merge([$type], $chunk))->fetchAll() as $r) {
            $out[$r['subject_id']] = ['avg' => round((float) $r['a'], 1), 'count' => (int) $r['n']];
        }
    }
    return $out;
}

function rv_summary(string $type, string $id): array
{
    $s = row('SELECT AVG(stars) a, COUNT(*) n FROM reviews WHERE subject_type = ? AND subject_id = ? AND hidden = 0', [$type, $id]);
    $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    foreach (q('SELECT stars, COUNT(*) n FROM reviews WHERE subject_type = ? AND subject_id = ? AND hidden = 0 GROUP BY stars', [$type, $id])->fetchAll() as $r) {
        $dist[(int) $r['stars']] = (int) $r['n'];
    }
    return ['avg' => $s && $s['n'] ? round((float) $s['a'], 1) : null, 'count' => (int) ($s['n'] ?? 0), 'dist' => $dist];
}

// ------------------------------------------------------------------ GET reviews?type=&id=
function r_reviews(): never
{
    $type = rv_type((string) ($_GET['type'] ?? ''));
    $id = mb_substr(trim((string) ($_GET['id'] ?? '')), 0, 40);
    $subj = rv_subject($type, $id);
    if (!$subj) fail(404, 'not_found', 'Nothing to review here.');
    $u = current_user();
    $uid = $u ? (int) $u['id'] : null;
    $mod = rv_can_moderate($uid, $type);
    $owner = $uid !== null && $subj['owner'] === $uid;
    $limit = max(1, min(100, (int) ($_GET['limit'] ?? 30)));
    $rows = q('SELECT r.*, u.full_name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.subject_type = ? AND r.subject_id = ?' . ($mod ? '' : ' AND (r.hidden = 0 OR r.user_id = ?)') .
        " ORDER BY (r.note IS NOT NULL AND r.note <> '') DESC, r.updated_at DESC LIMIT $limit", $mod ? [$type, $id] : [$type, $id, $uid ?? 0])->fetchAll();
    $mine = $uid !== null ? row('SELECT r.*, u.full_name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.subject_type = ? AND r.subject_id = ? AND r.user_id = ?', [$type, $id, $uid]) : null;
    ok(['title' => $subj['title'], 'summary' => rv_summary($type, $id), 'reviews' => array_map(fn ($r) => rv_out($r, $uid, $mod), $rows),
        'mine' => $mine ? rv_out($mine, $uid, true) : null,
        'canReview' => $uid !== null && rv_blocker($type, $id, $subj, $uid) === null,
        'why' => $uid === null ? 'Sign in to leave a review.' : rv_blocker($type, $id, $subj, $uid),
        'isOwner' => $owner, 'canModerate' => $mod]);
}

// ------------------------------------------------------------------ GET reviews/summary?type=&ids=a,b,c
function r_reviews_summary(): never
{
    $type = rv_type((string) ($_GET['type'] ?? ''));
    $ids = array_slice(array_filter(array_map('trim', explode(',', (string) ($_GET['ids'] ?? ''))), fn ($v) => $v !== '' && strlen($v) <= 40), 0, 300);
    ok(['summaries' => (object) rv_summaries($type, $ids)]);
}

// ------------------------------------------------------------------ POST reviews/save {type, id, stars, note}
function r_reviews_save(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    rate_limit('review:' . $uid, 30, 3600);
    $type = rv_type(str_in('type', 20));
    $id = str_in('id', 40);
    $subj = rv_subject($type, $id);
    if (!$subj) fail(404, 'not_found', 'Nothing to review here.');
    if ($why = rv_blocker($type, $id, $subj, $uid)) fail(403, 'forbidden', $why);
    $stars = int_in('stars');
    if ($stars < 1 || $stars > 5) fail(422, 'invalid', 'Choose from 1 to 5 stars.', ['stars' => 'Choose from 1 to 5 stars.']);
    $note = str_in('note', 1000);
    $had = row('SELECT id FROM reviews WHERE subject_type = ? AND subject_id = ? AND user_id = ?', [$type, $id, $uid]);
    if ($had) {
        q('UPDATE reviews SET stars = ?, note = ?, updated_at = ? WHERE id = ?', [$stars, $note !== '' ? $note : null, now_utc(), (int) $had['id']]);
    } else {
        $t = now_utc();
        q('INSERT INTO reviews (product, subject_type, subject_id, owner_id, user_id, stars, note, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [RV_TYPES[$type], $type, $id, $subj['owner'], $uid, $stars, $note !== '' ? $note : null, $t, $t]);
        if ($subj['owner']) rv_notify_owner($type, $id, $subj, $stars, rv_short_name((string) $u['full_name']));
    }
    audit($uid, 'review.' . ($had ? 'update' : 'create'), $subj['owner'], ['type' => $type, 'id' => $id, 'stars' => $stars]);
    ok(['message' => $had ? 'Your review is updated.' : 'Thanks for your review.', 'summary' => rv_summary($type, $id)]);
}

function rv_notify_owner(string $type, string $id, array $subj, int $stars, string $who): void
{
    $o = (int) $subj['owner'];
    if ($type === 'aipay_store') {
        aipay_note($o, "$who rated your store $stars/5. See it under Reviews on your dashboard.", 'info');
        return;
    }
    $what = ['airise_course' => 'your course ' . $subj['title'], 'airise_class' => 'your class ' . $subj['title'], 'airise_trainer' => 'you as a trainer'][$type];
    air_note($o, 'New rating', "$who rated $what $stars/5.", 'trainer.html#reviews');
}

// ------------------------------------------------------------------ POST reviews/delete {type, id}: removes your own review
function r_reviews_delete(): never
{
    $u = require_user();
    $type = rv_type(str_in('type', 20));
    $id = str_in('id', 40);
    q('DELETE FROM reviews WHERE subject_type = ? AND subject_id = ? AND user_id = ?', [$type, $id, (int) $u['id']]);
    ok(['message' => 'Your review is removed.', 'summary' => rv_summary($type, $id)]);
}

// ------------------------------------------------------------------ POST reviews/reply {rid, reply}: the store or trainer answers
function r_reviews_reply(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    rate_limit('review-reply:' . $uid, 60, 3600);
    $r = row('SELECT * FROM reviews WHERE id = ?', [int_in('rid')]);
    if (!$r || (int) $r['owner_id'] !== $uid) fail(404, 'not_found', 'Review not found.');
    $reply = str_in('reply', 1000);
    q('UPDATE reviews SET reply = ?, reply_at = ? WHERE id = ?', [$reply !== '' ? $reply : null, $reply !== '' ? now_utc() : null, (int) $r['id']]);
    ok(['message' => $reply !== '' ? 'Reply posted.' : 'Reply removed.']);
}

// ------------------------------------------------------------------ POST reviews/hide {rid, hidden}: administrators only
function r_reviews_hide(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    $r = row('SELECT * FROM reviews WHERE id = ?', [int_in('rid')]);
    if (!$r || !rv_can_moderate($uid, (string) $r['subject_type'])) fail(404, 'not_found', 'Review not found.');
    $hide = !empty(input()['hidden']);
    q('UPDATE reviews SET hidden = ? WHERE id = ?', [$hide ? 1 : 0, (int) $r['id']]);
    audit($uid, $hide ? 'review.hide' : 'review.show', (int) $r['user_id'], ['review' => (int) $r['id'], 'type' => $r['subject_type'], 'id' => $r['subject_id']]);
    ok(['message' => $hide ? 'Review hidden. It no longer counts towards the rating.' : 'Review shown again.']);
}

// ------------------------------------------------------------------ GET reviews/received?product=: reviews of what you own
function r_reviews_received(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    $product = (string) ($_GET['product'] ?? '');
    if (!in_array($product, ['aipay', 'airise'], true)) fail(422, 'invalid', 'Unknown product.');
    $rows = q('SELECT r.*, u.full_name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.owner_id = ? AND r.product = ? AND r.hidden = 0 ORDER BY r.updated_at DESC LIMIT 200', [$uid, $product])->fetchAll();
    $titles = [];
    $groups = [];
    foreach ($rows as $r) {
        $k = $r['subject_type'] . ':' . $r['subject_id'];
        if (!isset($titles[$k])) {
            $s = rv_subject((string) $r['subject_type'], (string) $r['subject_id']);
            $titles[$k] = $s ? $s['title'] : '(no longer available)';
            $groups[$k] = ['type' => $r['subject_type'], 'id' => $r['subject_id'], 'title' => $titles[$k]] + rv_summary((string) $r['subject_type'], (string) $r['subject_id']);
        }
    }
    ok(['subjects' => array_values($groups), 'reviews' => array_map(fn ($r) => rv_out($r, $uid, false) + ['type' => $r['subject_type'], 'subject' => $r['subject_id'], 'title' => $titles[$r['subject_type'] . ':' . $r['subject_id']]], $rows)]);
}

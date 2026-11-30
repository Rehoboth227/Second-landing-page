<?php
/*
 * Rehohub's own AiRise courses: the nine Employability Skills Series courses and The Hack.
 * - They belong to the AiRise course owner account ('airise' => ['course_owner_email' => ...], default
 *   rehohub@outlook.com). That account edits them in the trainer studio with the same course builder trainers
 *   use: modules, lessons with files, quiz, pass mark. They are always free.
 * - Edits are saved as a draft and sent for approval. Only a super administrator (not the owner) can publish
 *   them; until then learners keep seeing the last published version (or the built-in outline).
 * - The course keeps its address (e.g. ?course=adaptability), its certificate prefix (AIR-C1...), and its place
 *   in career paths, suggestions and the portfolio score. Learners' finished lessons are kept by number, so a
 *   republished course with fewer lessons simply ignores the extra ones.
 */
declare(strict_types=1);

// slug => [model, steps, question it answers, what learners leave able to do] (as assets/js/airise-app.js)
const AIR_SERIES_INFO = [
    'adaptability' => ['SHIFT', ['Sense the change', 'Hold your reaction', 'Investigate', 'Fix a plan', 'Track and tweak'],
        'How do I cope when things change?', 'Respond to change with a clear method, recover from setbacks and keep learning.'],
    'initiative-and-proactivity' => ['SPARK', ['Spot the need', 'Probe the facts and your authority', 'Act on a safe first step', 'Report early', 'Keep going'],
        'What do I do when nobody tells me what to do?', 'Notice needs and act on them safely, within boundaries, and report early.'],
    'communication-skills' => ['CLEAR', ['Context', 'Lead with the main point', 'Essential details', 'Ask', 'Read-back'],
        'How do I make sure I am understood?', 'Speak, write, listen and give feedback clearly, and handle difficult conversations.'],
    'problem-solving' => ['SOLVE', ['Spot and define', 'Originate the causes', 'List options', 'Verify and choose', 'Execute and evaluate'],
        'How do I find and fix the real problem?', 'Define problems, find root causes, choose and implement solutions, and measure results.'],
    'work-ethics-and-reliability' => ['KEEP', ['Know what was promised', 'Estimate honestly', 'Execute and track', 'Proactively update and close'],
        'Can people count on me?', 'Keep commitments, act with integrity, own mistakes and earn trust.'],
    'teamwork-and-collaboration' => ['BUILD', ['Bond', 'Unite around goals and roles', 'Interact', 'Lead and decide together', 'Develop'],
        'How do we achieve more together?', 'Build trust, share leadership, decide together and resolve conflict.'],
    'continuous-learning' => ['LEARN', ['Locate the gap', 'Establish goals and a plan', 'Actively practise', 'Reflect and get feedback', 'Nurture the habit'],
        'How do I keep growing?', 'Find skill gaps, plan and practise effectively, and learn from feedback.'],
    'networking-and-interpersonal-skills' => ['BRIDGE', ['Brand', 'Reach out', 'Interact well', 'Deepen', 'Go beyond barriers', 'Evaluate and sustain'],
        'Who will I grow with, and who will help me?', 'Build honest, lasting professional relationships, online and in person.'],
    'self-awareness' => ['SELF', ['See yourself clearly', 'Engage your emotions', "Learn from others' views", 'Follow through'],
        'Who am I, and how do I come across?', 'Know your values, strengths, emotions and blind spots, and act on them.'],
    'the-hack' => ['HACK', ['Idea', 'Plan', 'Build', 'Grow'],
        'Do I actually have a business, or just an idea?', 'Test an idea, plan the customer and money, build it in the right order and grow it to last.'],
];

function air_series_owner_email(): string
{
    return strtolower(trim((string) ((config()['airise'] ?? [])['course_owner_email'] ?? 'rehohub@outlook.com')));
}

function air_is_series_owner(array $u): bool
{
    return strtolower((string) $u['email']) === air_series_owner_email();
}

/** The built-in course as course-builder data: the outline learners see until a version is published. */
function air_series_default(string $slug): array
{
    [$n, $title, $hours] = AIR_SERIES[$slug];
    [$model, $steps, $ask, $able] = AIR_SERIES_INFO[$slug];
    $hack = $n === 10;
    $per = air_series_lessons($slug)[1]['min'];
    $les = fn (string $t, string $type, int $min) => ['title' => $t, 'type' => $type, 'min' => $min, 'file' => null];
    return [
        'title' => $title, 'track' => $hack ? 'Entrepreneurship' : 'Employability skill', 'level' => 'Beginner', 'hours' => $hours,
        'summary' => $ask . ' ' . $able, 'outcomes' => $able, 'skills' => $hack ? [] : [$title], 'cover' => null,
        'modules' => [
            ['title' => 'Start here', 'lessons' => [$les($hack ? 'Before you build: register, spend, build, print?' : 'Self-assessment: 12 statements', 'Practice activity', 20)]],
            ['title' => $hack ? 'Idea, Plan, Build, Grow' : "The $model model", 'lessons' => array_map(
                fn ($s, $i) => $les(($hack ? 'Stage ' . ($i + 1) : ($model[$i] ?? 'Step')) . ': ' . $s, 'Video', $per), $steps, array_keys($steps))],
            ['title' => 'Put it into practice', 'lessons' => [
                $les($hack ? 'Join the Business Builder List' : 'Practice: apply the model to a real situation', 'Practice activity', 45),
                $les($hack ? 'Your 10-day build plan' : 'Your 90-day action plan', 'Practice activity', 30),
            ]],
        ],
        'questions' => [], 'scenario' => '', 'pass' => 70, 'price' => 0,
    ];
}

function air_series_row(string $slug): ?array
{
    return row('SELECT * FROM airise_series WHERE slug = ?', [$slug]) ?: null;
}

/** The published version of a series course, or null while it still uses the built-in outline. */
function air_series_live(string $slug): ?array
{
    static $cache = [];
    if (!array_key_exists($slug, $cache)) {
        $r = air_series_row($slug);
        $cache[$slug] = $r && $r['live'] ? (json_decode($r['live'], true) ?: null) : null;
    }
    return $cache[$slug];
}

/** A series course in the shape the course player uses for course-builder courses (no quiz answers). */
function air_series_public(string $slug, array $d): array
{
    $c = air_public_course(['id' => 0, 'title' => $d['title'], 'trainer' => 'AiRise', 'trainer_id' => 0, 'data' => json_encode($d)]);
    return array_merge($c, ['id' => $slug, 'series' => true, 'locked' => false]);
}

/** For airise/state: what learners need of each published series course to list it. */
function air_series_state(): array
{
    $out = [];
    foreach (q('SELECT slug, live FROM airise_series WHERE live IS NOT NULL')->fetchAll() as $r) {
        $d = json_decode($r['live'], true);
        if (!$d || !isset(AIR_SERIES[$r['slug']])) continue;
        $out[$r['slug']] = ['title' => $d['title'], 'hours' => (int) $d['hours'], 'ask' => $d['summary'], 'able' => $d['outcomes'] ?: $d['summary'],
            'cover' => $d['cover'] ?? null, 'lessons' => array_map(fn ($l) => ['t' => $l['t'], 'kind' => $l['kind'], 'min' => $l['min']], air_trainer_lessons($d))];
    }
    return $out;
}

/** Is this file used in a published series course (so every AiRise user may open it)? */
function air_series_file_public(int $fileId): bool
{
    $needle = '"id":' . $fileId . ',';
    foreach (q('SELECT live FROM airise_series WHERE live IS NOT NULL')->fetchAll() as $r) {
        if (str_contains($r['live'], $needle)) return true;
    }
    return false;
}

function air_series_item(string $slug, ?array $r, bool $withData = true): array
{
    [$n, $title] = AIR_SERIES[$slug];
    $draft = $r ? json_decode($r['data'], true) : null;
    $live = $r && $r['live'] ? json_decode($r['live'], true) : null;
    $status = $r ? $r['status'] : 'builtin';
    $out = ['id' => $slug, 'n' => $n, 'title' => $draft['title'] ?? $title, 'status' => $status, 'note' => (string) ($r['review_note'] ?? ''),
        'live' => (bool) $live, 'updated' => $r['updated_at'] ?? null, 'submitted' => $r['submitted_at'] ?? null, 'published' => $r['published_at'] ?? null,
        'learners' => (int) row('SELECT COUNT(DISTINCT user_id) n FROM airise_progress WHERE course = ?', [$slug])['n']];
    if ($withData) $out['data'] = $draft ?: $live ?: air_series_default($slug);
    return $out;
}

/** GET airise/series: the ten Rehohub courses with their drafts (course owner and AiRise administrators). */
function r_air_series(): never
{
    [$u, $roles] = air_require('learner', 'trainer', 'admin', 'employer');
    $owner = air_is_series_owner($u);
    if (!$owner && !in_array('admin', $roles, true)) fail(403, 'forbidden', 'Only the AiRise course owner can edit Rehohub courses.');
    $rows = [];
    foreach (q('SELECT * FROM airise_series')->fetchAll() as $r) $rows[$r['slug']] = $r;
    ok(['editable' => $owner, 'owner' => air_series_owner_email(), 'items' => array_map(fn ($s) => air_series_item($s, $rows[$s] ?? null), array_keys(AIR_SERIES))]);
}

/** POST airise/series: the course owner saves a draft, sends it for approval, or discards a draft. */
function r_air_series_save(): never
{
    $u = require_user();
    if (!air_is_series_owner($u)) fail(403, 'forbidden', 'Only the AiRise course owner (' . air_series_owner_email() . ') can edit Rehohub courses.');
    $uid = (int) $u['id'];
    rate_limit('air-series:' . $uid, 120, 3600);
    $in = input();
    $slug = str_in('slug', 60);
    if (!isset(AIR_SERIES[$slug])) fail(404, 'not_found', 'Course not found.');
    $cur = air_series_row($slug);
    $action = (string) ($in['action'] ?? 'save');
    if ($cur && $cur['status'] === 'review' && $action !== 'withdraw') fail(409, 'state', 'This course is waiting for a super administrator. Withdraw it to edit again.');
    if ($action === 'withdraw') {
        if (!$cur || $cur['status'] !== 'review') fail(409, 'state', 'Nothing is waiting for approval.');
        q("UPDATE airise_series SET status = 'draft' WHERE slug = ?", [$slug]);
        ok(['message' => 'Withdrawn. You can edit it again.']);
    }
    if ($action === 'discard') {
        if (!$cur) ok(['message' => 'Nothing to discard.']);
        if ($cur['live']) q("UPDATE airise_series SET data = live, status = 'published', review_note = NULL WHERE slug = ?", [$slug]);
        else q('DELETE FROM airise_series WHERE slug = ?', [$slug]);
        ok(['message' => 'Draft discarded. Learners keep the published version.']);
    }
    $d = air_clean_course(is_array($in['data'] ?? null) ? $in['data'] : [], $uid);
    $d['price'] = 0; // Rehohub's own courses are free
    if ($d['title'] === '') fail(422, 'invalid', 'Give the course a title before saving.');
    $submit = $action === 'submit';
    if ($submit && ($p = air_course_problem(array_merge($d, ['skills' => $d['skills'] ?: ['-']])))) fail(422, 'invalid', $p);
    $status = $submit ? 'review' : 'draft';
    q('INSERT INTO airise_series (slug, owner_id, data, status, submitted_at) VALUES (?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE owner_id = VALUES(owner_id), data = VALUES(data), status = VALUES(status), submitted_at = COALESCE(VALUES(submitted_at), submitted_at)',
        [$slug, $uid, json_encode($d), $status, $submit ? now_utc() : null]);
    audit($uid, $submit ? 'airise_series_submit' : 'airise_series_save', $uid, ['course' => $slug]);
    if ($submit) {
        $to = (string) (config()['admin_notify_email'] ?? '');
        if ($to !== '' && valid_email($to)) {
            send_mail($to, 'Rehohub course to approve: ' . $d['title'], "{$u['full_name']} ({$u['email']}) sent changes to the AiRise course \"{$d['title']}\" for approval.\n\nA super administrator approves it in the Rehohub admin console → AiRise courses → Rehohub courses: " . site_url('account/admin.html'));
        }
    }
    ok(['slug' => $slug, 'message' => $submit ? 'Sent to a super administrator for approval. Learners keep the current version until then.' : 'Draft saved']);
}

/** Admin console list: the ten Rehohub courses in the same shape as trainer courses. */
function air_series_admin_items(): array
{
    $rows = [];
    foreach (q('SELECT s.*, u.full_name, u.email FROM airise_series s LEFT JOIN users u ON u.id = s.owner_id')->fetchAll() as $r) $rows[$r['slug']] = $r;
    return array_map(function ($s) use ($rows) {
        $r = $rows[$s] ?? null;
        $it = air_series_item($s, $r);
        return $it + ['series' => true, 'trainer' => $r['full_name'] ?? 'AiRise', 'email' => $r['email'] ?? air_series_owner_email()];
    }, array_keys(AIR_SERIES));
}

/** POST admin/airise/review with a series course: super administrators publish or send back the owner's draft. */
function air_series_review(array $u, string $slug): never
{
    if (!is_super_admin((int) $u['id'])) fail(403, 'forbidden', 'Only a super administrator can approve Rehohub courses.');
    $r = air_series_row($slug);
    if (!$r) fail(404, 'not_found', 'There are no changes to this course.');
    if ((int) $r['owner_id'] === (int) $u['id']) fail(403, 'forbidden', 'Another super administrator must approve your own changes.');
    $decision = str_in('decision', 12);
    $note = str_in('note', 500);
    $title = (json_decode($r['data'], true) ?: [])['title'] ?? $slug;
    if ($decision === 'publish') {
        if ($r['status'] !== 'review') fail(409, 'state', 'Only courses waiting for approval can be published.');
        q("UPDATE airise_series SET live = data, status = 'published', published_at = ?, review_note = NULLIF(?, ''), reviewed_by = ? WHERE slug = ?", [now_utc(), $note, (int) $u['id'], $slug]);
        $subject = 'Your AiRise course changes are live';
        $body = "\"$title\" is now live for AiRise learners." . ($note !== '' ? "\n\nNote: $note" : '');
    } elseif ($decision === 'changes') {
        if ($r['status'] !== 'review') fail(409, 'state', 'Only courses waiting for approval can be sent back.');
        if ($note === '') fail(422, 'invalid', 'Say what to change.');
        q("UPDATE airise_series SET status = 'changes', review_note = ?, reviewed_by = ? WHERE slug = ?", [$note, (int) $u['id'], $slug]);
        $subject = 'Changes requested on an AiRise course';
        $body = "\"$title\": $note\n\nEdit it in the trainer studio → Rehohub courses: " . site_url('products/airise/trainer.html');
    } else {
        fail(422, 'invalid', 'Unknown decision.');
    }
    $o = row('SELECT email FROM users WHERE id = ?', [(int) $r['owner_id']]);
    if ($o) send_mail($o['email'], $subject, $body);
    audit((int) $u['id'], 'airise_series_' . $decision, (int) $r['owner_id'], ['course' => $slug]);
    ok(['message' => $decision === 'publish' ? 'Published. Learners now see this version.' : 'Sent back to the course owner.']);
}

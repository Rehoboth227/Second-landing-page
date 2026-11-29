<?php
/*
 * Documents people upload with an application, so administrators can check them before approving:
 *   riders: a valid ID, driver's licence and vehicle papers (bicycle riders: ID only)
 *   merchants: a valid ID and a CAC certificate, or a SMEDAN certificate for small sellers
 *   GreenFed staff: a valid ID
 *   employers: a CAC certificate
 *   AiRise trainers: a CV (optional)
 * Files go to the private storage folder (config 'accounts' => ['storage_dir' => ...], else
 * api/storage/accounts) and are only handed out to their owner and to administrators of that product.
 */
declare(strict_types=1);

const APP_DOC_EXTS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
const APP_DOC_MAX = 10 * 1048576;       // one file
const APP_DOC_QUOTA = 60 * 1048576;     // everything one person uploads
const APP_DOC_PER_KIND = 6;             // e.g. front and back of an ID
// kind => [label, what to upload]
const APP_DOC_KINDS = [
    'id' => ['Valid ID', "NIN slip, national ID card, voter's card or international passport"],
    'licence' => ["Driver's licence", 'A clear photo or scan of the front and back'],
    'vehicle' => ['Vehicle papers', 'Vehicle licence, proof of ownership or registration papers'],
    'business' => ['CAC or SMEDAN certificate', 'CAC certificate for a registered business, or a SMEDAN certificate for a small seller'],
    'cac' => ['CAC certificate', 'Certificate of incorporation or business name registration'],
    'cv' => ['CV', 'Optional. It helps us review your application faster'],
];

/** kind => required, for a membership. */
function app_doc_rules(string $role, array $details = []): array
{
    return match ($role) {
        'rider' => ($details['vehicle_type'] ?? '') === 'bicycle' ? ['id' => true] : ['id' => true, 'licence' => true, 'vehicle' => true],
        'merchant' => ['id' => true, 'business' => true],
        'employee' => ['id' => true],
        'employer' => ['cac' => true],
        'trainer' => ['cv' => false],
        default => [],
    };
}

function app_docs_dir(): string
{
    return up_dir('accounts');
}

/** Rules, uploaded files and what is still missing for one membership row (needs id, role, details). */
function app_doc_summary(array $m): array
{
    $details = is_array($m['details'] ?? null) ? $m['details'] : (json_decode((string) ($m['details'] ?? ''), true) ?: []);
    $rules = app_doc_rules($m['role'], $details);
    if (!$rules) return ['rules' => [], 'files' => [], 'missing' => []];
    $files = q('SELECT id, kind, name, mime, size, created_at FROM application_docs WHERE membership_id = ? AND received = size AND size > 0 ORDER BY id',
        [(int) $m['id']])->fetchAll();
    $have = array_count_values(array_column($files, 'kind'));
    $out = ['rules' => [], 'files' => [], 'missing' => []];
    foreach ($rules as $kind => $required) {
        $out['rules'][] = ['kind' => $kind, 'label' => APP_DOC_KINDS[$kind][0], 'hint' => APP_DOC_KINDS[$kind][1], 'required' => $required];
        if ($required && empty($have[$kind])) $out['missing'][] = APP_DOC_KINDS[$kind][0];
    }
    foreach ($files as $f) {
        $out['files'][] = ['id' => (int) $f['id'], 'kind' => $f['kind'], 'label' => APP_DOC_KINDS[$f['kind']][0] ?? $f['kind'], 'name' => $f['name'],
            'mime' => $f['mime'], 'size' => (int) $f['size'], 'at' => $f['created_at']];
    }
    return $out;
}

/** The signed-in person's applications that take documents. */
function r_me_docs(): never
{
    $u = require_user();
    $items = [];
    foreach (memberships_of((int) $u['id']) as $m) {
        $s = app_doc_summary($m);
        if (!$s['rules'] || $m['status'] === 'suspended') continue;
        $items[] = ['membership_id' => $m['id'], 'product' => $m['product'], 'role' => $m['role'], 'status' => $m['status'],
            'locked' => $m['status'] === 'approved'] + $s;
    }
    ok(['items' => $items, 'types' => APP_DOC_EXTS, 'max_mb' => APP_DOC_MAX / 1048576]);
}

function app_doc_membership(int $uid, int $mid): array
{
    $m = row('SELECT * FROM memberships WHERE id = ? AND user_id = ?', [$mid, $uid]);
    if (!$m || $m['status'] === 'suspended') fail(404, 'not_found', 'Application not found.');
    return $m;
}

function r_me_docs_start(): never
{
    $u = require_user();
    $uid = (int) $u['id'];
    rate_limit('appdoc:' . $uid, 60, 3600);
    $m = app_doc_membership($uid, int_in('membership_id'));
    $kind = str_in('kind', 20);
    $rules = app_doc_rules($m['role'], json_decode((string) $m['details'], true) ?: []);
    if (!array_key_exists($kind, $rules)) fail(422, 'invalid', 'This application does not take that document.');
    if ($m['status'] === 'approved') fail(409, 'locked', 'This application is already approved. Contact us to change its documents.');
    $n = (int) row('SELECT COUNT(*) n FROM application_docs WHERE membership_id = ? AND kind = ? AND received = size', [(int) $m['id'], $kind])['n'];
    if ($n >= APP_DOC_PER_KIND) fail(422, 'invalid', 'You can add up to ' . APP_DOC_PER_KIND . ' files here. Remove one first.');
    // Throw away unfinished uploads older than a day.
    foreach (q("SELECT id, stored_as FROM application_docs WHERE owner_id = ? AND received < size AND created_at < ?", [$uid, utc_plus(-86400)])->fetchAll() as $old) {
        @unlink(app_docs_dir() . '/' . basename($old['stored_as']));
        q('DELETE FROM application_docs WHERE id = ?', [(int) $old['id']]);
    }
    $r = up_start('application_docs', app_docs_dir(), $uid, APP_DOC_EXTS, APP_DOC_MAX, APP_DOC_QUOTA, 'Use a PDF or a photo (JPG, PNG or WebP).');
    q('UPDATE application_docs SET membership_id = ?, kind = ? WHERE id = ?', [(int) $m['id'], $kind, $r['id']]);
    ok($r);
}

function r_me_docs_chunk(): never
{
    $u = require_user();
    $r = up_chunk('application_docs', app_docs_dir(), (int) $u['id']);
    if (!empty($r['done'])) {
        $d = row('SELECT d.kind, m.* FROM application_docs d JOIN memberships m ON m.id = d.membership_id WHERE d.id = ?', [(int) $r['file']['id']]);
        audit((int) $u['id'], 'application_doc_added', (int) $u['id'], ['membership' => (int) $d['id'], 'kind' => $d['kind']]);
        // Everything needed is now in: tell the team the application is ready to review.
        if ($d['status'] === 'pending' && !app_doc_summary($d)['missing'] && app_doc_rules($d['role'], json_decode((string) $d['details'], true) ?: [])[$d['kind']]) {
            $to = (string) (config()['admin_notify_email'] ?? '');
            $was = (int) row('SELECT COUNT(*) n FROM application_docs WHERE membership_id = ? AND kind = ? AND received = size', [(int) $d['id'], $d['kind']])['n'];
            if ($to !== '' && valid_email($to) && $was === 1) {
                send_mail($to, 'Application documents received',
                    "{$u['full_name']} ({$u['email']}) has uploaded all the documents for their " . (PRODUCTS[$d['product']]['name'] ?? $d['product']) . ' ' .
                    strtolower(ROLE_NAMES[$d['role']]) . " application.\n\nReview it in the admin console: " . site_url('account/admin.html'));
            }
        }
    }
    ok($r);
}

function r_me_docs_delete(): never
{
    $u = require_user();
    $d = row('SELECT d.*, m.status FROM application_docs d JOIN memberships m ON m.id = d.membership_id WHERE d.id = ? AND d.owner_id = ?', [int_in('id'), (int) $u['id']]);
    if (!$d) fail(404, 'not_found', 'Document not found.');
    if ($d['status'] === 'approved') fail(409, 'locked', 'This application is already approved. Contact us to change its documents.');
    @unlink(app_docs_dir() . '/' . basename($d['stored_as']));
    q('DELETE FROM application_docs WHERE id = ?', [(int) $d['id']]);
    audit((int) $u['id'], 'application_doc_removed', (int) $u['id'], ['membership' => (int) $d['membership_id'], 'kind' => $d['kind']]);
    ok(['message' => 'Removed.']);
}

/** The owner opens their own document. */
function r_me_docs_file(): never
{
    $u = require_user();
    $f = row('SELECT * FROM application_docs WHERE id = ? AND owner_id = ? AND received = size', [(int) ($_GET['id'] ?? 0), (int) $u['id']]);
    if (!$f) fail(404, 'not_found', 'File not found.');
    up_send(app_docs_dir(), $f);
}

/** An administrator of the application's product opens a document. Every view is logged. */
function r_admin_docs_file(): never
{
    $a = require_admin();
    $f = row('SELECT d.*, m.product, m.role FROM application_docs d JOIN memberships m ON m.id = d.membership_id WHERE d.id = ? AND d.received = d.size',
        [(int) ($_GET['id'] ?? 0)]);
    $aid = (int) $a['id'];
    if (!$f || !(is_super_admin($aid) || in_array($f['product'], admin_products($aid), true))) fail(404, 'not_found', 'File not found.');
    audit($aid, 'application_doc_viewed', (int) $f['owner_id'], ['doc' => (int) $f['id'], 'kind' => $f['kind']]);
    up_send(app_docs_dir(), $f);
}

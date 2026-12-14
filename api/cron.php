<?php
/*
 * Scheduled jobs (cPanel > Cron Jobs). Runs only from the command line, never from a browser.
 *   Every hour:        php /home/YOUR_CPANEL_USERNAME/public_html/api/cron.php
 *   Once a day (5pm):  php /home/YOUR_CPANEL_USERNAME/public_html/api/cron.php payouts
 * The hourly run catches online payments and payouts whose Flutterwave webhook was missed, and sends the
 * email flows that are due (welcome, help, reminders; see lib/email_flows.php).
 * The daily run also pays AiMove riders their earnings through Flutterwave (or, with
 * 'payouts' => 'approve', lines them up for AiMove operations to approve).
 */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/uploads.php';
require __DIR__ . '/lib/aipay.php';
require __DIR__ . '/lib/aimove.php';
require __DIR__ . '/lib/greenfed.php';
require __DIR__ . '/lib/aimove_partner.php';
require __DIR__ . '/lib/airise.php';
require __DIR__ . '/lib/airise_hub.php';
require __DIR__ . '/lib/flutterwave.php';
require __DIR__ . '/lib/airise_recruit.php';
require __DIR__ . '/lib/airise_paid.php';
require __DIR__ . '/lib/email_flows.php';

$log = flw_cron(in_array('payouts', $argv, true));
try {
    $log = array_merge($log, ef_run());
} catch (Throwable $e) {
    $log[] = 'Email flows failed: ' . $e->getMessage();
}
echo gmdate('Y-m-d H:i') . " UTC\n" . ($log ? implode("\n", $log) : 'Nothing to do.') . "\n";

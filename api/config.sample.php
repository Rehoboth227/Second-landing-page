<?php
/*
 * Rehohub account system: settings.
 *
 * 1. Copy this file to  /home/YOUR_CPANEL_USERNAME/rehohub-config.php
 *    (one level ABOVE public_html, so it can never be opened in a browser).
 * 2. Fill in the values below.
 * 3. Keep the copy private. Do not commit it to GitHub.
 *
 * If you cannot place it above public_html, save it as public_html/api/config.php instead;
 * api/.htaccess blocks it from being downloaded, but outside public_html is safer.
 */
return [
    // 'production' on the live site. 'development' only on a test computer.
    'env' => 'production',

    // Full address of the site, without a trailing slash. Used in email links.
    'site_url' => 'https://www.rehohub.com',

    // cPanel > MySQL Databases: the database, user and password you created.
    'db' => [
        'host' => 'localhost',
        'name' => 'cpaneluser_rehohub',
        'user' => 'cpaneluser_rehoapi',
        'pass' => 'PUT-THE-DATABASE-PASSWORD-HERE',
    ],

    // Refuse to work over plain http (keep true once SSL is on).
    'require_https' => true,

    // Safety limit: changes (form submissions, uploads, actions) per person in 10 minutes, on top of each
    // action's own limit. Raise it only if busy staff accounts hit it.
    'post_limit_per_10min' => 600,

    // How emails are sent.
    // 'mail'  = cPanel's built-in mailer (simplest; uses the From address below).
    // 'smtp'  = log in to your cPanel mailbox and send through it (better delivery).
    'mail' => [
        'transport'  => 'smtp',
        'from_email' => 'no-reply@rehohub.com',
        'from_name'  => 'Rehohub',
        // Only for 'smtp' (cPanel > Email Accounts > Connect Devices shows these):
        'smtp_host'  => 'mail.rehohub.com',
        'smtp_port'  => 465,            // 465 = SSL
        'smtp_user'  => 'no-reply@rehohub.com',
        'smtp_pass'  => 'PUT-THE-MAILBOX-PASSWORD-HERE',
        'reply_to'   => '',             // optional: where replies go. '' = the From address (no-reply)
    ],

    // Email flows: welcome, help and reminder emails for each role, review requests, the launch email
    // (api/lib/email_flows.php; sent by the hourly cron job). Off until 'enabled' => true.
    // Only people who join or are approved after switching on get them; the launch email goes to
    // everyone who joined before 'launch_date', once, from 9am Lagos time on that day.
    'email_flows' => [
        'enabled'       => false,
        'since'         => '',          // '' = from the moment they are first switched on; or e.g. '2027-01-05'
        'launch_date'   => '',          // e.g. '2027-01-15'; '' = no launch email
        'youtube_url'   => 'https://www.youtube.com/channel/UC-sp0NujdzNiHIyOzLm7DtA', // '' = leave the YouTube line out
        'support_email' => 'info@rehohub.com',
        'support_phone' => '+234 805 651 6548',
        'max_per_run'   => 100,         // emails per hourly run (stay under your host's hourly limit)
    ],

    // Google Maps for AiMove (optional). Leave both '' to use estimated distances and the
    // illustrated map. See DEPLOY.md, "Google Maps for AiMove", for how to create the two keys.
    // server_key: used only by this server to measure road distances (Routes API).
    // browser_key: used by visitors' browsers for the maps and address suggestions;
    //              restrict it to your website address in Google Cloud.
    'google_maps' => [
        'server_key'  => '',
        'browser_key' => '',
    ],

    // GreenFed: the account that owns the grocery catalogue (a GreenFed administrator); a super administrator
    // approves each change it makes.
    'greenfed' => [
        'catalogue_owner_email' => 'rehohub@outlook.com',
    ],

    // AiRise course files (lesson videos, PDFs, slides, cover pictures) uploaded by trainers.
    // storage_dir: a folder the website can write to. Best OUTSIDE public_html, e.g.
    //              '/home/YOUR_CPANEL_USERNAME/airise-files'. Leave '' to use public_html/api/storage/airise
    //              (blocked from direct download by api/storage/.htaccess).
    // max_upload_mb: largest single file. trainer_quota_mb: total space for each trainer.
    'airise' => [
        'storage_dir'      => '',
        'max_upload_mb'    => 500,
        'trainer_quota_mb' => 5000,
        'learner_quota_mb' => 200,      // space for each learner's portfolio documents
        // The account that edits Rehohub's own courses (the series and The Hack); a super administrator approves.
        'course_owner_email' => 'rehohub@outlook.com',
    ],

    // AiPay digital products (e-books, audiobooks) uploaded by sellers. Same idea as AiRise:
    // best outside public_html, e.g. '/home/YOUR_CPANEL_USERNAME/aipay-files'.
    // Leave '' to use public_html/api/storage/aipay.
    'aipay' => [
        'storage_dir'       => '',
        'max_upload_mb'     => 100,
        'merchant_quota_mb' => 2000,
    ],

    // Documents people upload with applications (IDs, driver's licences, vehicle papers, CAC / SMEDAN
    // certificates, CVs). Best OUTSIDE public_html, e.g. '/home/YOUR_CPANEL_USERNAME/account-files'.
    // Leave '' to use public_html/api/storage/accounts (blocked from direct download).
    'accounts' => [
        'storage_dir' => '',
    ],

    // Online payments with Flutterwave (optional). Leave 'secret_key' '' to keep bank-transfer payments only.
    // See DEPLOY.md, "Online payments with Flutterwave". Never put these keys in a web page or in GitHub.
    'flutterwave' => [
        'secret_key'         => '',      // Flutterwave dashboard > Settings > API keys (FLWSECK-... for live)
        'webhook_hash'       => '',      // the "Secret hash" you typed in Flutterwave > Settings > Webhooks
        'commission_percent' => 5,       // Rehohub's commission on AiPay sales (of the goods)
        'fee_split_above'    => 20000,   // up to this, the buyer pays Flutterwave's fee; above it, buyer and seller share it
        'buyer_pays_fee'     => true,    // false: sellers / Rehohub bear the whole fee (check with Flutterwave: no card surcharges)
        'payouts'            => 'auto',  // AiMove riders: 'auto' = paid daily by cron.php; 'approve' = operations approve first
        'min_payout'         => 1000,    // smallest daily rider payout in naira
    ],

    // "Continue with Google" and "Continue with Facebook" (optional). Leave the values '' to hide a
    // button. See DEPLOY.md, "Sign in with Google and Facebook", for how to get these.
    // Keep the secrets here only: never put them in a web page or in GitHub.
    'social' => [
        'google'   => ['client_id' => '', 'client_secret' => ''],
        'facebook' => ['app_id' => '', 'app_secret' => ''],
    ],

    // Where to send "new application waiting for approval" alerts. Leave '' to skip.
    'admin_notify_email' => 'info@rehohub.com',

    // FIRST ADMIN ONLY. Make up a long random phrase (at least 24 characters), open
    // https://www.rehohub.com/account/setup.html, enter it there and create your own
    // administrator account. That page stops working as soon as one administrator
    // exists. Afterwards, set this back to '' (empty).
    'setup_token' => '',
];

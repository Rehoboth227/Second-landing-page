<?php
/*
 * Email flows: the welcome, help, nudge and come-back emails each role gets, plus the launch announcement,
 * the "one account, every product" email and review requests. The wording follows the "Rehohub email flows"
 * document.
 *
 * How it runs
 * - Switched off until the private settings file has 'email_flows' => ['enabled' => true, ...] (see
 *   config.sample.php). Nothing is sent before that.
 * - cron.php runs ef_run() every hour. Each email is sent once per person (table email_flow_log), when it is due
 *   and only if its condition still holds (e.g. "no order yet"). An email whose condition no longer holds is
 *   logged as skipped and never sent.
 * - Only people who joined (or were approved) after the flows were switched on get them, so switching on never
 *   mails the whole existing list. The launch announcement is the exception: it goes to everyone, once, on the
 *   launch date set in the settings.
 * - Welcome and decision emails for one person are also sent straight away when they confirm their email, apply,
 *   or are approved or turned down (ef_run_user), instead of waiting for the hourly run.
 * - Marketing emails (nudges, come-back, cross-sell, launch) carry an unsubscribe link and are not sent to people
 *   who unsubscribed. Account emails (welcome, help, applications, review requests) are always sent.
 * - At most 'max_per_run' emails go out per run (shared hosting limits how many emails an hour can be sent).
 */
declare(strict_types=1);

const EF_SKIP_LATE_HOURS = 24 * 7; // an email more than a week overdue is skipped instead of sent late

function ef_cfg(): array
{
    return (array) (config()['email_flows'] ?? []);
}

function ef_enabled(): bool
{
    return !empty(ef_cfg()['enabled']);
}

/** When the flows start counting: the 'since' setting, else the first time they ran switched on. */
function ef_since(): string
{
    $since = trim((string) (ef_cfg()['since'] ?? ''));
    if ($since !== '' && strtotime($since) !== false) return gmdate('Y-m-d H:i:s', (int) strtotime($since));
    $r = row("SELECT v FROM email_flow_meta WHERE k = 'enabled_at'");
    if ($r) return (string) $r['v'];
    q("INSERT IGNORE INTO email_flow_meta (k, v) VALUES ('enabled_at', ?)", [now_utc()]);
    return (string) row("SELECT v FROM email_flow_meta WHERE k = 'enabled_at'")['v'];
}

function ef_first_name(string $full): string
{
    $p = preg_split('/\s+/', trim($full)) ?: [];
    return $p[0] ?? 'there';
}

function ef_support_email(): string
{
    return (string) (ef_cfg()['support_email'] ?? 'info@rehohub.com');
}

function ef_support_phone(): string
{
    return (string) (ef_cfg()['support_phone'] ?? '+234 805 651 6548');
}

/** The YouTube line, or '' while no channel address is set (so no placeholder ever reaches anyone). */
const EF_YOUTUBE_CHANNEL = 'https://www.youtube.com/channel/UC-sp0NujdzNiHIyOzLm7DtA';

/** The YouTube line. Uses Rehohub's channel unless the settings give another address ('' leaves the line out). */
function ef_youtube_line(string $what): string
{
    $yt = trim((string) (ef_cfg()['youtube_url'] ?? EF_YOUTUBE_CHANNEL));
    return $yt === '' ? '' : "Prefer to watch? Our YouTube channel has short walkthroughs, including $what: $yt";
}

function ef_support_block(): string
{
    return 'Still not clear? This address does not receive replies, so please write to ' . ef_support_email() .
        ' or call ' . ef_support_phone() . '. A real person on our team will help you, usually within one business day.';
}

/** Turns a list of paragraphs (strings) and bullet lists (arrays) into the plain-text body. */
function ef_text(array $parts): string
{
    $out = [];
    foreach ($parts as $p) {
        if (is_array($p)) {
            $out[] = implode("\n", array_map(fn ($b) => '- ' . $b, $p));
        } elseif ($p !== '') {
            $out[] = $p;
        }
    }
    return implode("\n\n", $out);
}

function ef_link(string $label, string $path): string
{
    return "$label: " . (preg_match('#^https?://#', $path) ? $path : site_url($path));
}

// ------------------------------------------------------------------ unsubscribe

function ef_token(int $uid): string
{
    $r = row('SELECT token FROM email_prefs WHERE user_id = ?', [$uid]);
    if ($r) return (string) $r['token'];
    $t = bin2hex(random_bytes(16));
    q('INSERT IGNORE INTO email_prefs (user_id, token) VALUES (?, ?)', [$uid, $t]);
    return (string) row('SELECT token FROM email_prefs WHERE user_id = ?', [$uid])['token'];
}

function ef_unsub_url(int $uid): string
{
    return site_url('account/unsubscribe.html') . '#' . $uid . '.' . ef_token($uid);
}

function ef_marketing_off(int $uid): bool
{
    return (bool) (row('SELECT marketing_off FROM email_prefs WHERE user_id = ?', [$uid])['marketing_off'] ?? false);
}

/** POST email/unsubscribe {token: "<user id>.<token>", subscribe?: bool}. Works without signing in. */
function r_email_unsubscribe(): never
{
    rate_limit('unsub:' . client_ip(), 30, 3600);
    $raw = str_in('token', 80);
    if (!preg_match('/^(\d{1,10})\.([a-f0-9]{32})$/', $raw, $m)) fail(400, 'bad_token', 'This link is not complete. Open it again from the email.');
    $r = row('SELECT user_id, token FROM email_prefs WHERE user_id = ?', [(int) $m[1]]);
    if (!$r || !hash_equals((string) $r['token'], $m[2])) fail(400, 'bad_token', 'This link is not valid. Open it again from the email.');
    $on = !empty(input()['subscribe']);
    q('UPDATE email_prefs SET marketing_off = ?, updated_at = ? WHERE user_id = ?', [$on ? 0 : 1, now_utc(), (int) $r['user_id']]);
    audit((int) $r['user_id'], $on ? 'email_marketing_on' : 'email_marketing_off', (int) $r['user_id']);
    ok(['message' => $on
        ? "You're subscribed again. We'll send you tips and updates now and then."
        : "Done. You won't get tips, reminders or announcements any more. You'll still get emails about your account and orders."]);
}

// ------------------------------------------------------------------ sending

/** Sends one flow email and logs it. Returns true if it was sent. */
function ef_send(array $u, string $key, string $ref, string $subject, array $parts, bool $marketing): bool
{
    $uid = (int) $u['id'];
    if ($marketing && ef_marketing_off($uid)) {
        ef_log($uid, $key, $ref, 'unsubscribed');
        return false;
    }
    $first = ef_first_name((string) $u['full_name']);
    $body = ef_text(array_merge(["Hi $first,"], $parts));
    $subject = str_replace('{first_name}', $first, $subject);
    $headers = [];
    if ($marketing) {
        $url = ef_unsub_url($uid);
        $body .= "\n\nDon't want tips and reminders like this? Unsubscribe: $url";
        $headers[] = "List-Unsubscribe: <$url>";
    }
    // Log first, so an email can never go out twice even if two runs overlap.
    if (!ef_log($uid, $key, $ref, 'sent')) return false;
    $okSent = send_mail((string) $u['email'], $subject, $body, $headers);
    if (!$okSent) q('UPDATE email_flow_log SET outcome = ? WHERE user_id = ? AND flow = ? AND ref = ?', ['failed', $uid, $key, $ref]);
    return $okSent;
}

/** Records an email as handled. False if it was already handled. */
function ef_log(int $uid, string $key, string $ref, string $outcome): bool
{
    return q('INSERT IGNORE INTO email_flow_log (user_id, flow, ref, outcome, at) VALUES (?, ?, ?, ?, ?)', [$uid, $key, $ref, $outcome, now_utc()])->rowCount() === 1;
}

function ef_done(int $uid, string $key, string $ref = ''): bool
{
    return (bool) row('SELECT 1 x FROM email_flow_log WHERE user_id = ? AND flow = ? AND ref = ?', [$uid, $key, $ref]);
}

// ------------------------------------------------------------------ the role flows

function ef_count(string $sql, array $a): int
{
    return (int) (row($sql, $a)['n'] ?? 0);
}

/** The help email shared by every role: [subject, parts]. */
function ef_help(string $product, array $steps, string $video): array
{
    return [
        "Stuck on anything in $product? Here's where to look",
        [
            "Here are quick answers to the things people ask most in their first days on $product:",
            $steps,
            ef_youtube_line($video),
            ef_support_block(),
        ],
    ];
}

function ef_received(string $product, string $role, array $extra): array
{
    return [
        "We've received your $product $role application",
        [
            "Thank you for applying to join $product as a $role. Your application is now with our team for review.",
            'What happens next:',
            array_merge($extra, [
                'Our team checks your details and documents.',
                'You will get an email from us as soon as a decision is made. You can also see your status any time under My account.',
            ]),
            'For your safety: Rehohub staff will never ask for your password, and will never ask you to pay into a personal bank account.',
            ef_link('See my application', 'account/index.html'),
        ],
    ];
}

function ef_not_approved(string $product, string $role, ?string $note): array
{
    return [
        "About your $product $role application",
        [
            'Thank you for your interest in becoming ' . (preg_match('/^[AEIOU]/', $product) ? 'an' : 'a') . " $product $role. We were not able to approve your application yet.",
            $note ? "Reason: $note" : '',
            'You can update your details and apply again from My account at any time. Everything else on your Rehohub account keeps working as normal.',
            ef_link('Update my application', 'account/index.html'),
        ],
    ];
}

function ef_comeback(string $product, string $line, string $label, string $path): array
{
    return [
        "We've saved your place on $product",
        [$line, 'Your account and history are exactly where you left them. Sign in with the same Rehohub email and password.', ef_link($label, $path)],
    ];
}

/*
 * Every role's flow. Each step:
 *   key      unique name (also the log key)
 *   status   the membership status it applies to: approved, pending or rejected
 *   hours    how long after the start (joining, approval, application or decision) it is due
 *   if       optional: fn(int $uid): bool, checked when due; false = skip it for good
 *   mkt      true for marketing emails (unsubscribe link, respects opt-out)
 *   mail     fn(array $u, array $m): [subject, parts]
 * The 'comeback' step of a role is sent after 30 days without signing in, once per quiet spell.
 */
function ef_flows(): array
{
    $aipay = 'products/aipay.html';
    $aimove = 'products/aimove.html';
    $gf = 'products/greenfed.html';
    $air = 'products/airise/index.html';
    $noOrders = fn (int $uid) => ef_count('SELECT COUNT(*) n FROM aipay_orders WHERE buyer_id = ?', [$uid]) === 0;

    return [
        'aipay:customer' => [
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                'Welcome to AiPay, {first_name}: shop from stores near you',
                [
                    "Welcome to AiPay! You can now shop from merchants around you, all from one Rehohub account. Here's what you get:",
                    [
                        'Shop local stores: clothes, food, gadgets, services and digital products such as e-books and audiobooks.',
                        'Pay the store directly by bank transfer. The seller confirms your payment and your order moves straight on.',
                        'Loyalty points on every order: 1 point for every NGN 100 you spend. Reach VVIP at 10,000 points and VVIP Black at 50,000 points.',
                        'Delivery by AiMove riders, tracked to your door and handed over only when you give your delivery PIN. Or pick up for free.',
                        'Rate and review stores after your order, so good sellers stand out.',
                    ],
                    ef_link('Start shopping', $aipay),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('AiPay', [
                'Placing an order: open a store, add items to your cart and choose delivery or pick-up.',
                "Paying: send the amount to the store account shown at checkout, then tap \"I've paid\".",
                'Tracking: follow your order in AiPay. Deliveries show in AiMove too, with your PIN.',
                'Points: see your balance and tier on your AiPay dashboard.',
            ], 'how checkout works')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 7, 'mkt' => true, 'if' => $noOrders, 'mail' => fn () => [
                'Your first AiPay order is a few taps away',
                [
                    "You joined AiPay a week ago but haven't placed an order yet. Stores near you are adding new products every week.",
                    'Every NGN 100 you spend earns you 1 point, starting from your very first order.',
                    ef_link('Browse stores', $aipay),
                ],
            ]],
            ['key' => 'comeback', 'mail' => function (array $u) use ($aipay) {
                $spent = ef_count("SELECT COALESCE(SUM(subtotal), 0) n FROM aipay_orders WHERE buyer_id = ? AND paid_at IS NOT NULL AND status <> 'cancelled'", [(int) $u['id']]);
                $pts = intdiv($spent, 100);
                return ef_comeback('AiPay', 'New stores and products have joined AiPay since your last visit' . ($pts ? ', and your ' . number_format($pts) . ' points are still waiting.' : '.'), 'Shop on AiPay', $aipay);
            }],
        ],
        'aipay:merchant' => [
            ['key' => 'received', 'status' => 'pending', 'hours' => 0, 'mail' => fn () => ef_received('AiPay', 'merchant', [
                'Pay the one-off NGN 10,000 account review fee to the Rehohub account shown in your AiPay dashboard, then mark it as sent.',
                'An AiPay administrator confirms the payment.',
            ])],
            ['key' => 'fee', 'status' => 'pending', 'hours' => 48, 'mkt' => false,
                'if' => fn (int $uid) => in_array((string) (row('SELECT fee_status FROM aipay_stores WHERE user_id = ?', [$uid])['fee_status'] ?? 'unpaid'), ['unpaid', 'rejected'], true),
                'mail' => fn () => [
                    'One step left to open your AiPay store',
                    [
                        'Your AiPay store application is waiting for the one-off NGN 10,000 account review fee. We start reviewing your store as soon as it arrives.',
                        [
                            'Open your AiPay dashboard to see the official Rehohub Ltd account details.',
                            'Send the transfer, then mark it as sent.',
                            'We confirm it and review your store.',
                        ],
                        'Pay only into the Rehohub Ltd account shown in your dashboard, never into an account someone sends you by message or call.',
                        ef_link('Finish my application', $aipay),
                    ],
                ]],
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                'Your AiPay store is live, {first_name}',
                [
                    'Congratulations! Your AiPay merchant account has been approved. Here is what your store gives you:',
                    [
                        'Your own online store with a link you can share on WhatsApp, Instagram and anywhere else.',
                        'Sell physical products and digital ones (e-books, audiobooks). Digital files are kept private and released only after you confirm payment.',
                        'Buyers pay straight into your own bank account. You confirm the payment and the order moves on.',
                        'Delivery by AiMove riders, or free pick-up from your store.',
                        'A dashboard with your sales chart, order alerts and low-stock alerts.',
                        'Loyalty points on your sales, and customer reviews that build trust.',
                        'AiPay influencers can share your products and bring you new buyers.',
                    ],
                    ef_link('Add my first product', $aipay),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('AiPay', [
                'Adding a product: open your store dashboard and add a product with clear photos, a price and your stock.',
                'Confirming a payment: when a buyer says they have paid, check your bank, then confirm it in the order.',
                'Getting it delivered: mark the order "ready" and an AiMove rider is sent to pick it up.',
                'Alerts: choose which order and stock alerts you get by email in your settings.',
            ], 'how to add a product or service')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 5, 'mkt' => true,
                'if' => fn (int $uid) => ef_count('SELECT COUNT(*) n FROM aipay_products WHERE merchant_id = ?', [$uid]) === 0,
                'mail' => fn () => [
                    'Buyers are looking. Add your first product',
                    [
                        'Your AiPay store is approved but it has no products yet, so buyers cannot find you.',
                        ['Use bright, clear photos.', 'Write a short, honest description.', 'Keep your stock count up to date.'],
                        ef_link('Add a product', $aipay),
                    ],
                ]],
            ['key' => 'declined', 'status' => 'rejected', 'hours' => 0, 'mail' => fn (array $u, array $m) => ef_not_approved('AiPay', 'merchant', $m['review_note'])],
            ['key' => 'comeback', 'mail' => fn () => ef_comeback('AiPay', "It's been a while since you opened your store. Share your store link on your WhatsApp status today, or add a new product to get noticed.", 'Open my dashboard', $aipay)],
        ],
        'aipay:influencer' => [
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                "Welcome to AiPay's influencer programme",
                [
                    "You're now an AiPay influencer. Here's how it works:",
                    [
                        'You get your own referral link to share AiPay products.',
                        'You earn 1 point for every NGN 100 of goods bought through your link, once the seller confirms the payment.',
                        'Track your points and how they change month to month on your dashboard.',
                        'Move up the tiers: VVIP from 10,000 points and VVIP Black from 50,000 points.',
                    ],
                    ef_link('Get my link', $aipay),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('AiPay', [
                'Finding your link: open AiPay, then your influencer dashboard.',
                'Sharing: post it on your WhatsApp status, Instagram stories and group chats.',
                'Points: they appear once the seller confirms the buyer has paid.',
            ], 'how to share your link')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 5, 'mkt' => true,
                'if' => fn (int $uid) => ef_count('SELECT COUNT(*) n FROM aipay_referrals WHERE influencer_id = ?', [$uid]) === 0,
                'mail' => fn () => [
                    'Share your AiPay link once and see what happens',
                    ['Your link has not brought a sale yet. Pick one product you like, post it with your link today, and watch your points dashboard.', ef_link('Share my link', $aipay)],
                ]],
            ['key' => 'comeback', 'mail' => fn () => ef_comeback('AiPay', 'New stores and products are on AiPay, which means fresh things for you to share and new points to earn.', 'Open AiPay', $aipay)],
        ],
        'aimove:customer' => [
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                'Welcome to AiMove: send packages safely',
                [
                    'Welcome to AiMove! Here is why sending with us is safe and simple:',
                    [
                        'See the price before you book. It is worked out for you, no haggling.',
                        "Your payment is held safely and only released to the rider when your recipient gives their delivery PIN.",
                        'Cancel before pickup and your money goes back to your AiMove wallet.',
                        'Track your delivery from pickup to drop-off.',
                        'AiPay and GreenFed orders are delivered by AiMove riders too, all in the same account.',
                    ],
                    ef_link('Book a delivery', $aimove),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('AiMove', [
                'Topping up your wallet: send a bank transfer to Rehohub as shown in the app. We confirm it and add it to your wallet.',
                'Booking: enter pickup and drop-off, check the price, then pay from your wallet.',
                'The PIN: share it only with the person receiving the package, only when they have it in hand.',
            ], 'how to book your first delivery')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 7, 'mkt' => true,
                'if' => fn (int $uid) => ef_count('SELECT COUNT(*) n FROM aimove_deliveries WHERE customer_id = ?', [$uid]) === 0,
                'mail' => fn () => ['Got something to send? AiMove is ready', ["You haven't sent anything with AiMove yet. Your first delivery takes about a minute to book.", ef_link('Book a delivery', $aimove)]]],
            ['key' => 'comeback', 'mail' => fn () => ef_comeback('AiMove', 'Need something moved? Your AiMove wallet and saved addresses are ready when you are.', 'Open AiMove', $aimove)],
        ],
        'aimove:rider' => [
            ['key' => 'received', 'status' => 'pending', 'hours' => 0, 'mail' => fn () => ef_received('AiMove', 'rider', ['Make sure your vehicle details and documents are complete in your application.'])],
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                "You're approved to ride with AiMove",
                [
                    'Welcome to the AiMove rider team! Here is what you can look forward to:',
                    [
                        'Delivery requests pop up on your phone while you are online.',
                        'Jobs from AiMove customers, AiPay stores and GreenFed.',
                        "Your share of each fare is released to your earnings as soon as you enter the recipient's PIN.",
                        'Your earnings are paid out to your bank account.',
                    ],
                    ef_link('Go online', $aimove),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('AiMove', [
                'Going online: open AiMove and switch to online to start receiving requests.',
                'Pickup: confirm the package at pickup, then mark it picked up.',
                'Drop-off: ask the recipient for their PIN and enter it to complete the delivery.',
                'Earnings: see each completed delivery and your payouts in the app.',
            ], 'a full delivery from pickup to PIN')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 3, 'mkt' => true,
                'if' => fn (int $uid) => !row('SELECT 1 x FROM aimove_profiles WHERE user_id = ? AND (online = 1 OR last_seen IS NOT NULL)', [$uid]),
                'mail' => fn () => ['Requests are coming in. Go online to receive them', ["You're approved but haven't gone online yet. Switch on during busy hours (mornings and evenings) to get your first request.", ef_link('Go online', $aimove)]]],
            ['key' => 'declined', 'status' => 'rejected', 'hours' => 0, 'mail' => fn (array $u, array $m) => ef_not_approved('AiMove', 'rider', $m['review_note'])],
        ],
        'greenfed:customer' => [
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                'Welcome to GreenFed: fresh food, smarter you',
                [
                    'Welcome to GreenFed! Here is what you can enjoy:',
                    [
                        'A personal meal plan made by a nutritionist, for 1 to 4 people and 1 to 4 weeks.',
                        'Farm-fresh groceries and food boxes delivered weekly by AiMove riders.',
                        'A health community to share tips and keep each other on track.',
                        'Prices worked out for you up front. Staff start as soon as your payment is confirmed.',
                    ],
                    ef_link('Set up my household', $gf),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('GreenFed', [
                'Your household: add who you are feeding and any health notes, so your plan fits.',
                'Meal plans: choose the size, pay by transfer to GreenFed and your nutritionist gets started.',
                'Groceries: order weekly and track the delivery in AiMove.',
            ], 'a tour of the GreenFed app')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 7, 'mkt' => true,
                'if' => fn (int $uid) => ef_count('SELECT COUNT(*) n FROM gf_orders WHERE user_id = ?', [$uid]) === 0,
                'mail' => fn () => ['Your first GreenFed meal plan is waiting', ["You haven't ordered a meal plan or groceries yet. Add your household details and a nutritionist will plan your meals for you.", ef_link('Start my plan', $gf)]]],
            ['key' => 'comeback', 'mail' => fn () => ef_comeback('GreenFed', 'Fresh groceries and new meal plans are ready whenever you want to get back on track.', 'Open GreenFed', $gf)],
        ],
        'greenfed:employee' => [
            ['key' => 'received', 'status' => 'pending', 'hours' => 0, 'mail' => fn () => ef_received('GreenFed', 'team member', ['Make sure you chose the right role (nutritionist, packaging & delivery, health specialist or supplier) and uploaded your documents.'])],
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                'Welcome to the GreenFed team',
                [
                    "You're now part of the GreenFed team. Your work appears in your GreenFed dashboard:",
                    [
                        'Nutritionists: build meal plans for paid orders. You are paid for each meal plan that is delivered.',
                        'Packaging & delivery: pack paid grocery orders; AiMove riders collect them.',
                        'Health specialists: look after the GreenFed communities.',
                        'Suppliers: mark items as supplied.',
                        'You can also shop on GreenFed as a customer with the same account.',
                    ],
                    ef_link('Open my dashboard', $gf),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('GreenFed', [
                'Your tasks: open GreenFed and go to your work queue.',
                'Completing a task: mark it done so the next team member can continue.',
                'Questions about pay or schedules: email ' . ef_support_email() . '.',
            ], 'how the team dashboard works')],
            ['key' => 'declined', 'status' => 'rejected', 'hours' => 0, 'mail' => fn (array $u, array $m) => ef_not_approved('GreenFed', 'team member', $m['review_note'])],
        ],
        'airise:customer' => [
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                'Welcome to AiRise: learn, grow, lead',
                [
                    'Welcome to AiRise! Your employability journey starts now. Here is what you get:',
                    [
                        'The free nine-course Employability Skills Series, plus The Hack.',
                        'Practice quizzes and assessments, with your result straight away.',
                        'Certificates with numbers that employers can check.',
                        'A portfolio and a score out of 100 that ranks you within your chosen career path.',
                        'Opportunities to apply for: SIWES placements, internships and jobs.',
                        'Classes and cohorts led by trainers, with live sessions.',
                    ],
                    ef_link('Start course 1', $air),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('AiRise', [
                'Courses: finish every lesson of a course to get your certificate.',
                'Portfolio: add your course of study, grades, career path and documents to raise your score.',
                'Opportunities: open Opportunities, pick one and apply with your portfolio.',
                'Classes: join a cohort with the code your trainer gives you.',
            ], 'the AiRise learner tour')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 5, 'mkt' => true,
                'if' => fn (int $uid) => ef_count('SELECT COUNT(*) n FROM airise_progress WHERE user_id = ?', [$uid]) === 0,
                'mail' => fn () => ['Your first AiRise lesson takes about 10 minutes', ["You haven't started a course yet. Begin with course 1 of the Employability Skills Series. Every lesson you finish moves you closer to a certificate.", ef_link('Start learning', $air)]]],
            ['key' => 'comeback', 'mail' => fn () => ef_comeback('AiRise', 'Pick up right where you stopped. Your progress, certificates and portfolio are saved.', 'Continue learning', $air)],
        ],
        'airise:trainer' => [
            ['key' => 'received', 'status' => 'pending', 'hours' => 0, 'mail' => fn () => ef_received('AiRise', 'trainer', ['Make sure your profile shows your experience and the topics you teach.'])],
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => fn () => [
                "You're an AiRise trainer. Let's build your first course",
                [
                    'Welcome to AiRise as a trainer. Here is what you can do:',
                    [
                        'Create courses with lessons, files and a quiz. AiRise reviews each course before learners see it.',
                        'Make a course free, or set a price from NGN 500 to NGN 2,000,000.',
                        'On paid courses, 85% of each sale settles straight to your bank account.',
                        'Run cohorts: learners join with a code or by email, and everyone is notified when you schedule a live class.',
                    ],
                    ef_link('Create a course', $air),
                ],
            ]],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('AiRise', [
                'Building a course: open Trainer studio and start a new course. Add lessons, files and a quiz.',
                'Paid courses: add the bank account you want to be paid into before sending the course for review.',
                'Review: send the course for review; we let you know when it is live.',
                'Cohorts: create one, share the join code and schedule your classes with a meeting link.',
            ], 'how to build and publish a course')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 7, 'mkt' => true,
                'if' => fn (int $uid) => ef_count('SELECT COUNT(*) n FROM airise_courses WHERE trainer_id = ?', [$uid]) === 0,
                'mail' => fn () => ['Learners are waiting for your first course', ["You haven't created a course yet. Start with one short topic you teach well; you can add more lessons later.", ef_link('Open Trainer studio', $air)]]],
            ['key' => 'declined', 'status' => 'rejected', 'hours' => 0, 'mail' => fn (array $u, array $m) => ef_not_approved('AiRise', 'trainer', $m['review_note'])],
        ],
        'airise:employer' => [
            ['key' => 'received', 'status' => 'pending', 'hours' => 0, 'mail' => fn () => ef_received('AiRise', 'employer', ['Make sure your organisation details are complete.'])],
            ['key' => 'welcome', 'status' => 'approved', 'hours' => 0, 'mail' => function () use ($air) {
                $price = (int) (config()['airise']['recruit_pack_price'] ?? 50000);
                $size = (int) (config()['airise']['recruit_pack_size'] ?? 10);
                return [
                    'Welcome to AiRise: find job-ready talent',
                    [
                        'Your organisation is now approved on AiRise. Free for you:',
                        [
                            'Search learners by career path and score.',
                            'Check any AiRise certificate number.',
                            'Post opportunities (SIWES, internships, jobs) and see who applied, with their portfolios.',
                        ],
                        'When you are ready to reach out, a recruiting pack (NGN ' . number_format($price) . " for $size candidates) unlocks full profiles and lets you contact candidates through AiRise.",
                        ef_link('Post an opportunity', $air),
                    ],
                ];
            }],
            ['key' => 'help', 'status' => 'approved', 'hours' => 48, 'mail' => fn () => ef_help('AiRise', [
                'Posting: open Opportunities and post the role, location and deadline.',
                'Applicants: open your opportunity to see who applied and their portfolios.',
                "Certificates: use the certificate check to confirm a candidate's certificate.",
                'Recruiting packs: pay online or by bank transfer to Rehohub.',
            ], 'how to post an opportunity')],
            ['key' => 'nudge', 'status' => 'approved', 'hours' => 24 * 5, 'mkt' => true,
                'if' => fn (int $uid) => ef_count('SELECT COUNT(*) n FROM airise_opportunities WHERE employer_id = ?', [$uid]) === 0,
                'mail' => fn () => ['Post your first opportunity on AiRise', ["You haven't posted an opportunity yet. It is free, and learners can apply with their portfolio straight away.", ef_link('Post an opportunity', $air)]]],
            ['key' => 'declined', 'status' => 'rejected', 'hours' => 0, 'mail' => fn (array $u, array $m) => ef_not_approved('AiRise', 'employer', $m['review_note'])],
        ],
    ];
}

/**
 * The moment a step counts from. Welcome emails wait for the email address to be confirmed; approval roles count
 * from the decision; applications from when they were sent.
 */
function ef_anchor(array $m, string $status): ?string
{
    $verified = (string) ($m['email_verified_at'] ?? '');
    if ($verified === '') return null;
    $base = $status === 'pending' ? $m['created_at'] : ($m['reviewed_at'] ?: $m['created_at']);
    return max((string) $base, $verified);
}

/** Runs the role flows for the memberships given (rows of memberships joined with users). Returns emails sent. */
function ef_run_members(array $rows, int $budget, string $since, bool $onlyNow = false): int
{
    $flows = ef_flows();
    $sent = 0;
    $now = time();
    foreach ($rows as $m) {
        if ($sent >= $budget) break;
        $steps = $flows[$m['product'] . ':' . $m['role']] ?? [];
        $u = ['id' => (int) $m['user_id'], 'email' => $m['email'], 'full_name' => $m['full_name']];
        foreach ($steps as $s) {
            if ($sent >= $budget) break;
            $flowKey = $m['product'] . '.' . $m['role'] . '.' . $s['key'];
            if ($s['key'] === 'comeback') {
                if ($onlyNow || $m['status'] !== 'approved') continue;
                $start = ef_anchor($m, 'approved');
                $last = (string) ($m['last_login_at'] ?: $start);
                if (!$start || $start < $since || strtotime($last) > $now - 30 * 86400 || strtotime($start) > $now - 30 * 86400) continue;
                $ref = substr($last, 0, 10); // once per quiet spell: a new sign-in starts a new one
                if (ef_done($u['id'], $flowKey, $ref)) continue;
                [$subj, $parts] = ($s['mail'])($u, $m);
                if (ef_send($u, $flowKey, $ref, $subj, $parts, true)) $sent++;
                continue;
            }
            if ($s['status'] !== $m['status']) continue;
            if ($onlyNow && $s['hours'] > 0) continue;
            $start = ef_anchor($m, $s['status']);
            if (!$start || $start < $since) continue;
            $due = strtotime($start) + $s['hours'] * 3600;
            if ($due > $now) continue;
            // A decision can be made more than once (turned down, then re-applied and turned down again).
            $ref = $s['status'] === 'rejected' ? (string) $m['reviewed_at'] : ($s['status'] === 'pending' ? (string) $m['created_at'] : '');
            if (ef_done($u['id'], $flowKey, $ref)) continue;
            if ($now - $due > EF_SKIP_LATE_HOURS * 3600) {
                ef_log($u['id'], $flowKey, $ref, 'too_late');
                continue;
            }
            if (isset($s['if']) && !($s['if'])($u['id'])) {
                ef_log($u['id'], $flowKey, $ref, 'not_needed');
                continue;
            }
            [$subj, $parts] = ($s['mail'])($u, $m);
            if (ef_send($u, $flowKey, $ref, $subj, $parts, !empty($s['mkt']))) $sent++;
        }
    }
    return $sent;
}

const EF_MEMBER_SQL = "SELECT m.user_id, m.product, m.role, m.status, m.created_at, m.reviewed_at, m.review_note,
        u.email, u.full_name, u.email_verified_at, u.last_login_at
    FROM memberships m JOIN users u ON u.id = m.user_id
    WHERE u.status IN ('active', 'warning') AND u.email_verified_at IS NOT NULL AND m.product <> 'rehohub'
      AND m.status IN ('approved', 'pending', 'rejected')";

/**
 * Sends whatever is due right now for one person (welcome, application received, decision), optionally only for
 * one product and role. Returns how many emails went out. Never throws.
 */
function ef_run_user(int $uid, ?string $product = null, ?string $role = null): int
{
    if (!ef_enabled()) return 0;
    try {
        $sql = EF_MEMBER_SQL . ' AND m.user_id = ?';
        $a = [$uid];
        if ($product !== null) {
            $sql .= ' AND m.product = ? AND m.role = ?';
            array_push($a, $product, (string) $role);
        }
        return ef_run_members(q($sql, $a)->fetchAll(), 10, ef_since(), true);
    } catch (Throwable $e) {
        error_log('Rehohub API: email flow failed: ' . $e->getMessage());
        return 0;
    }
}

// ------------------------------------------------------------------ the other flows

function ef_launch(int $budget): int
{
    $date = trim((string) (ef_cfg()['launch_date'] ?? ''));
    if ($date === '' || strtotime($date . ' 09:00 Africa/Lagos') > time() || $budget <= 0) return 0;
    $rows = q("SELECT u.id, u.email, u.full_name FROM users u
        WHERE u.status IN ('active', 'warning') AND u.email_verified_at IS NOT NULL AND u.created_at < ?
          AND NOT EXISTS (SELECT 1 FROM email_flow_log l WHERE l.user_id = u.id AND l.flow = 'launch')
        ORDER BY u.id LIMIT " . (int) $budget, [gmdate('Y-m-d H:i:s', (int) strtotime($date . ' 00:00 Africa/Lagos'))])->fetchAll();
    $sent = 0;
    foreach ($rows as $u) {
        if (ef_send($u, 'launch', '', 'Rehohub is live. Thank you for being early', [
            'Today Rehohub officially launches, and you were one of the first to join. Thank you.',
            [
                'AiPay: shop or sell, and earn points from your first order.',
                'AiMove: send packages with your payment held safely until delivery.',
                'GreenFed: meal plans and fresh groceries to your door.',
                'AiRise: free employability courses, certificates and opportunities.',
            ],
            'One account, every product. Sign in with the email you used to join.',
            ef_link('Open Rehohub', site_url()),
        ], true)) $sent++;
    }
    return $sent;
}

function ef_cross_sell(int $budget, string $since): int
{
    if ($budget <= 0) return 0;
    $rows = q("SELECT u.id, u.email, u.full_name, MIN(m.product) product FROM users u JOIN memberships m ON m.user_id = u.id
        WHERE u.status IN ('active', 'warning') AND u.email_verified_at >= ? AND u.email_verified_at <= ?
          AND m.product <> 'rehohub' AND m.status = 'approved'
          AND NOT EXISTS (SELECT 1 FROM email_flow_log l WHERE l.user_id = u.id AND l.flow = 'cross_sell')
          AND NOT EXISTS (SELECT 1 FROM email_flow_log l WHERE l.user_id = u.id AND l.outcome = 'sent' AND l.at > ?)
        GROUP BY u.id, u.email, u.full_name HAVING COUNT(DISTINCT m.product) = 1 LIMIT " . (int) $budget,
        [$since, gmdate('Y-m-d H:i:s', time() - 14 * 86400), gmdate('Y-m-d H:i:s', time() - 20 * 3600)])->fetchAll(); // not on a day they already had one
    $sent = 0;
    foreach ($rows as $u) {
        $name = PRODUCTS[$u['product']]['name'] ?? 'Rehohub';
        if (ef_send($u, 'cross_sell', '', "Your Rehohub account opens more than $name", [
            "The same email and password you use for $name also opens our other products. No new sign-up needed:",
            ['AiPay: shop or sell online.', 'AiMove: send packages.', 'GreenFed: meal plans and groceries.', 'AiRise: free courses and opportunities.'],
            ef_link('See all products', site_url()),
        ], true)) $sent++;
    }
    return $sent;
}

/** One day after an AiPay order or an AiMove delivery is delivered, if it has not been rated. */
function ef_reviews(int $budget, string $since): int
{
    if ($budget <= 0) return 0;
    $from = max($since, gmdate('Y-m-d H:i:s', time() - 7 * 86400));
    $to = gmdate('Y-m-d H:i:s', time() - 86400);
    $sent = 0;
    $aipay = q("SELECT o.id, o.merchant_id, s.business_name, u.id uid, u.email, u.full_name FROM aipay_orders o
        JOIN users u ON u.id = o.buyer_id LEFT JOIN aipay_stores s ON s.user_id = o.merchant_id
        WHERE o.status = 'delivered' AND o.updated_at BETWEEN ? AND ? AND u.status IN ('active', 'warning')
          AND NOT EXISTS (SELECT 1 FROM reviews r WHERE r.subject_type = 'aipay_store' AND r.subject_id = o.merchant_id AND r.user_id = o.buyer_id)
          AND NOT EXISTS (SELECT 1 FROM email_flow_log l WHERE l.user_id = o.buyer_id AND l.flow = 'review.aipay' AND l.ref = o.id)
        LIMIT " . (int) $budget, [$from, $to])->fetchAll();
    foreach ($aipay as $o) {
        $store = (string) ($o['business_name'] ?: 'the store');
        if (ef_send(['id' => $o['uid'], 'email' => $o['email'], 'full_name' => $o['full_name']], 'review.aipay', (string) $o['id'], "How was your order from $store?", [
            'Your order was delivered yesterday. Could you take 20 seconds to rate the store? Your review helps other buyers and rewards sellers who do a good job.',
            ef_link('Leave a review', 'products/aipay.html'),
        ], false)) $sent++;
    }
    $left = $budget - $sent;
    if ($left <= 0) return $sent;
    $aimove = q("SELECT d.id, u.id uid, u.email, u.full_name FROM aimove_deliveries d JOIN users u ON u.id = d.customer_id
        WHERE d.status = 'DELIVERED' AND d.rating IS NULL AND d.updated_at BETWEEN ? AND ? AND u.status IN ('active', 'warning')
          AND NOT EXISTS (SELECT 1 FROM aimove_partner_jobs j WHERE j.delivery_id = d.id)
          AND NOT EXISTS (SELECT 1 FROM email_flow_log l WHERE l.user_id = d.customer_id AND l.flow = 'review.aimove' AND l.ref = d.id)
        LIMIT " . (int) $left, [$from, $to])->fetchAll();
    foreach ($aimove as $d) {
        if (ef_send(['id' => $d['uid'], 'email' => $d['email'], 'full_name' => $d['full_name']], 'review.aimove', (string) $d['id'], 'How was your AiMove delivery?', [
            'Your package was delivered yesterday. Could you take 20 seconds to rate your rider? It helps good riders get more jobs.',
            ef_link('Rate my rider', 'products/aimove.html'),
        ], false)) $sent++;
    }
    return $sent;
}

/** The hourly run (cron.php). Returns lines for the cron log. */
function ef_run(): array
{
    if (!ef_enabled()) return [];
    $budget = max(1, (int) (ef_cfg()['max_per_run'] ?? 100));
    $since = ef_since();
    $sent = 0;
    $rows = q(EF_MEMBER_SQL . ' AND (m.created_at >= ? OR m.reviewed_at >= ? OR u.email_verified_at >= ?) ORDER BY m.id', [
        gmdate('Y-m-d H:i:s', strtotime($since) - 60 * 86400), $since, $since,
    ])->fetchAll();
    $sent += ef_run_members($rows, $budget - $sent, $since);
    $sent += ef_launch($budget - $sent);
    $sent += ef_cross_sell($budget - $sent, $since);
    $sent += ef_reviews($budget - $sent, $since);
    return $sent ? ["Email flows: $sent sent" . ($sent >= $budget ? ' (limit reached, the rest go next hour)' : '') . '.'] : [];
}

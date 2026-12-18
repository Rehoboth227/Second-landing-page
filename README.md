# Rehohub — Website

A responsive website for **Rehohub**, written in plain **HTML, CSS and JavaScript**, with a small
**PHP + MySQL** account system (`api/`) shared by all products. There is no build step or framework:
every page is a finished `.html` file you can edit directly. To put the account system live, follow
**[DEPLOY.md](DEPLOY.md)**.

## Structure

```
index.html                     Home page: hero, about, mission/vision, services, products, contact
services/<name>.html           One page per subsidiary (11): Rheti, RehoCon, RehoFarm, RehoTrans,
                               RehoArts, RehoEvent, RehoFac, RehoDez, RehoTex, RehoGive, Havibank
services/havibank.html         Havibank, the digital financial institution: the AiPay design plus the
                               roadmap (AiPay live; payments and banking in progress)
aipay/index.php                Short store links, www.rehohub.com/aipay/<handle>: link preview, then opens the store
products/aipay.html            AiPay web app (Ai Pay Project Figma + prototype videos). Shared Rehohub
                               sign-in. Buyers: AiPay Store, product details, cart, delivery option and
                               address, summary, payment method, bank transfer, confirmation, dashboard
                               with points card, profile. Merchants: Profile Set Up, NGN 10,000 review
                               fee, under review / live, dashboard, sales report (CSV), market place,
                               profile, settings, notifications. Data: api/lib/aipay.php (aipay_* tables)
assets/js/rh-reviews.js        Ratings and reviews panel shared by AiPay (stores) and AiRise (courses, classes,
                               trainers). Data: api/lib/reviews.php (reviews table); who may rate is checked there
products/airise/portfolio.html Learner portfolio (profile, document folders, score, suggestions)
products/airise/talent.html    Employer talent search (approved AiRise employers)
products/airise/courses.html, assessments.html, certificates.html, opportunities.html, classes.html
                               Learner pages (assets/js/airise-hub.js): catalogue, assessments, certificates,
                               SIWES / internships / jobs, classes and notifications
products/airise/cohorts.html   Trainer cohorts: join codes, scheduled live classes, announcements
products/airise/jobs.html, verify.html
                               Employer pages: post opportunities and see applicants; check certificate numbers
products/greenfed.html         GreenFed web app (customers, staff, admin); routes like greenfed.html#/plans
                               Data on the server: api/lib/greenfed.php (gf_* tables): households, records,
                               plans, groceries, staff work, communities. Prices and bank set by admins
products/aimove.html           AiMove web app (customers, riders, operations); routes like aimove.html#/send.
                               Data on the server: api/lib/aimove.php (aimove_* tables): deliveries,
                               escrow wallet, rider earnings and payouts, messages, notifications.
                               Optional Google Maps (keys in the private config): address suggestions,
                               road distances, live rider location
services/rheti/                Rheti service site (the employability website, moved here from AiRise):
  index.html                     overview (services/rheti.html forwards here)
  talent.html, employers.html    the two sides of the platform
  programme.html                 the nine-course Employability Skills Series
  course-<name>.html             one page per course (9)
  assessment.html                quizzes, final assessment and result calculator
  certificates.html              certificate types and number checker
  facilitators.html              delivery options and checklist
  platform.html, about.html      system design, roadmap and company story
products/airise/               AiRise product: straight to sign-in and the platform
  index.html                     access gateway: sign in / register, or straight in when signed in
  dashboard.html                 learner dashboard
  learn.html                     course player, e.g. learn.html?course=adaptability
  trainer.html                   trainer studio: course list and four-step course upload
account/                       Rehohub accounts: login, register, verify, forgot, reset, invite,
                               setup (first admin, one time), index (My account), admin (console),
                               unsubscribe (the link in tips and reminder emails)
api/                           Account API (PHP 8.1+): index.php (all routes), lib/core.php,
                               config.sample.php (copy outside public_html; see DEPLOY.md)
api/lib/email_flows.php        Automatic emails for every role (welcome, help, reminders, review requests,
                               launch). Sent by api/cron.php every hour; off until switched on in the settings
api/cron.php                   Hourly and daily jobs (cPanel > Cron Jobs): payments catch-up, payouts, email flows
database/schema.sql            MySQL tables, imported once in phpMyAdmin
assets/js/rh-auth.js           Browser helper: talks to /api, role checks, page guard for apps
assets/js/account.js           Logic for the account pages and admin console
assets/css/account.css         Styles for the account pages
DEPLOY.md                      Step-by-step cPanel setup for the account system
assets/css/styles.css          All styles (one file, design tokens at the top)
assets/js/main.js              Shared interactions: menu, scroll reveal, counters
assets/css/aimove-app.css      AiMove web app styles (light and dark)
assets/js/aimove-app.js        AiMove web app: data, escrow wallet, routing and every screen
assets/js/aimove-pricing.js    AiMove fare calculator (naira): rates, markups, commission, used everywhere
assets/js/aimove-calculator.js Public fare calculator widget on the RehoTrans page
assets/css/greenfed-app.css    GreenFed web app styles (light and dark)
assets/js/greenfed-app.js      GreenFed web app: meal library, routing and every screen (data from the API)
assets/js/airise.js            AiRise only: course filter, result calculator, certificate checker, checklist
assets/css/airise-app.css      AiRise app pages (dashboard, course player, trainer studio)
assets/js/airise-app.js        AiRise course data, dashboard and course player (data from the API)
assets/js/airise-trainer.js    Trainer studio: course list, upload wizard, quiz builder
assets/img/                    Logos, favicon and photography
assets/img/aipay/logo.png      AiPay logo (cart mark and word): logo.png on light, logo-white.png on blue or
                               dark; mark.png / mark-1024.png square app-style icons
assets/media/aipay/            AiPay walkthrough videos and their poster frames
```

## Viewing it

Open `index.html` in a browser, or serve the folder so the videos and relative links behave exactly as online:

```bash
python3 -m http.server 8000   # or: npx serve .
```

Then visit http://localhost:8000. To publish it, turn on **GitHub Pages** (Settings → Pages → deploy from `main`, root folder).

## Editing

Edit the HTML files directly. Shared parts (the header, footer and contact section) appear in every page,
so when you change one of them, change it in all pages; a project-wide search and replace in your editor
is the quickest way.

- **Colours, spacing and fonts** are CSS custom properties at the top of `assets/css/styles.css`
  (`--blue-700`, `--blue-500`, …). Product themes are grouped further down: `.theme-gf` (GreenFed),
  `.theme-am` (AiMove), `.theme-ar` (AiRise) and `.theme-rh` (Rheti).
- **Breakpoints:** the layout adapts at 1100, 1024, 960, 860, 760, 600, 560, 520 and 480px.
  Every page has been checked at 320, 360, 390, 768, 1024 and 1440px with no horizontal scrolling.
- **AiMove prices** live in one file, `assets/js/aimove-pricing.js` (the `CONFIG` block at the top). The AiMove
  app and the fare calculator on the RehoTrans page both read it, so changing a number there changes it everywhere.
- **Formatting:** files are formatted with Prettier (`npx prettier --print-width 120 --write .`).

## AiRise app pages

The dashboard, course player and trainer studio follow the "Online Learning" dashboard layout and the
"E Learning Site" course view from the Figma files, in AiRise navy and gold with Poppins (as on Rheti).
Everything is stored on the server (`api/lib/airise.php`, `airise_*` tables from
`database/migrations-004-airise.sql`):

- **Learners**: lesson progress follows their account to any device. Finishing every lesson of a course issues
  a certificate with a unique number (AIR-C3-2026-001; AIR-H for The Hack, AIR-T12 for trainer course 12), and
  anyone can check a number on `services/rheti/certificates.html`. The dashboard shows real progress, next
  lessons, study time for the last 7 days, certificates and the trainers whose courses are published.
- **Trainers** write a course in four steps. Lesson files (video, audio, PDF, slides, Word) and the cover upload
  straight away in 4 MB pieces to a private folder, and are only handed out to the trainer, AiRise
  administrators and, once the course is published, signed-in AiRise learners (videos stream with seeking).
- **Portfolios**: learners record their course of study, grade, career path and a summary, and file documents
  in four folders (results, certificates, projects, references) on `products/airise/portfolio.html`.
  Administrators verify documents; a score out of 100 (certificates 35, grades 25, documents 30, profile 10)
  ranks learners within their career path and drives course suggestions. Approved **employers** search
  portfolios that learners chose to show on `products/airise/talent.html`.
- **Administrators** review submitted courses in the admin console (**AiRise courses**), see the quiz answers,
  preview the course, and publish it or send it back with a note (the trainer is emailed). Quizzes on trainer
  courses are marked by the server; learners never receive the answers.

## AiPay seller shop links

Every live seller has their own page listing only their products, with a short link to share:
**`www.rehohub.com/aipay/<handle>`**, e.g. `www.rehohub.com/aipay/funmis-closet`.

- The handle is made from the business name the first time the store is saved or opened ("Funmi's Closet"
  becomes `funmis-closet`; if that is taken, `funmis-closet-ibadan` or `funmis-closet-2`). Sellers can change it
  under **Profile → Edit Profile → Store Link** (small letters, numbers and hyphens, 3 to 40 characters; words
  such as `admin` or `login` are kept back; up to 10 changes a day).
- Every handle a store has had is kept (`aipay_store_links`), so a link that was already shared keeps working
  after a change (it forwards to the new one) and no other store can take it.
- `aipay/index.php` (with `aipay/.htaccess`) answers the short link: it gives WhatsApp and other apps the
  store's name, description and logo for the link preview, then opens the store at
  `products/aipay.html#/shop/<handle>`. Stores that are not open fall back to the AiPay Store.
- The short link is shown (with a copy button) under the logo in the seller's menu and copied by **Share this
  store**. Inside the app, product cards still link to `aipay.html#/s/<id>-<store-name>`, which keeps working.

## AiPay product photos

Each product has 1 to 5 photos (`AIPAY_MAX_PHOTOS` in `api/lib/aipay.php`). Their ids are kept in order in
`aipay_products.images` (e.g. `12,15,18`); the first is the main photo and is also kept in `image_id`, which the
store list, cart, orders and receipts use. The seller's product form has photo slots (add several at once, drag
and drop, **Make main**, remove); the buyer's product page shows the main photo with small photos under it.
Older app versions that send only `image_id` change the main photo and keep the others.

## AiPay influencer links

Influencers (an AiPay role anyone can add, no approval) share `aipay.html#/r/<id>-<name>`. It opens the
general AiPay store and is remembered in the visitor's browser for 30 days; orders placed in that time earn
the influencer 1 point per ₦100 of goods once the seller confirms payment (`aipay_referrals`,
`aipay_ref_visits`; settings at the top of `api/lib/aipay.php`). Their page is `aipay.html#/influencer`.

## Application documents and social sign-in

Roles that need approval collect documents (`api/lib/app_docs.php`: ID, licence, vehicle papers, CAC or
SMEDAN certificate, CV) in My account; administrators see them in Applications, and each view is logged.
Google and Facebook sign-in (`api/lib/social.php`) use the OAuth code flow on the server and appear only
when keys are in the settings file. `terms.html` and `privacy.html` are the legal pages.

## Online payments (Flutterwave)

`api/lib/flutterwave.php`: Pay online for AiPay orders (settled to each seller's Flutterwave subaccount less
5% commission), the AiPay review fee, AiMove top-ups and fares, and GreenFed orders (settled to GreenFed's
account). Payments count only after the server verifies them with Flutterwave (return page, webhook with the
secret hash, or the hourly `api/cron.php`); the daily `cron.php payouts` pays AiMove riders. Switched on by
the `flutterwave` settings; otherwise bank transfer as before. The shared pay box is `RH.payOnline()`.

## AiPay digital products

Sellers can sell e-books and audiobooks: the file is uploaded to private server storage
(`api/lib/uploads.php`, `aipay_files`), never kept on the seller's device, and the buyer downloads it from
their order once the seller confirms payment. Orders of only downloads skip delivery.

## AiMove web app

`products/aimove.html` is the AiMove web app, not a marketing page. It follows the "upgrade Aimove" Figma
screens and the AiMove Android app: sign-up and login (with OTP reset), home, send a package with an upfront
fare, review and payment, live tracking with a PIN, book a rider, wallet and cards, chat, notifications and
profile; a rider view (accept jobs, pickup, transit, PIN proof of delivery, earnings and payout); and an
operations view (shipments, rider assignment, fleet GPS, API sandbox and logs). Which views a person sees
comes from their Rehohub account (customer, approved rider, AiMove or super administrator); someone with
several roles can switch between their own roles only.

Sign-in and roles are real (see "Accounts and roles"). Deliveries, the escrow wallet, top-ups and payouts are
stored on the server (`api/lib/aimove.php`); maps and distances use Google Maps when keys are set (see DEPLOY.md).

## AiMove pricing and escrow

AiMove fares follow how Nigerian ride-hailing and logistics services price trips (Bolt and Gokada:
base + per km + per minute with a minimum fare; GIG Logistics: weight brackets):

|                                 | Motorcycle (≤10 kg) | Car (≤50 kg) | Van (≤1,000 kg) |
| ------------------------------- | ------------------- | ------------ | --------------- |
| Base fare                       | ₦500                | ₦1,000       | ₦3,000          |
| Per km (first 30 km, then half) | ₦120                | ₦200         | ₦400            |
| Per minute                      | ₦15                 | ₦25          | ₦40             |
| Minimum fare                    | ₦1,200              | ₦2,500       | ₦6,000          |

Plus a weight charge above 5 kg (₦300 / ₦700 / ₦1,500, then ₦30 per kg above 50 kg), fixed markups for
**Express (+₦800, within 3 hours)** and **Instant (+₦1,500, pickup now)**, ×1.25 on distance and time at peak
hours (7–10am, 5–8pm), a ₦200 booking fee, 0.5% goods protection for items worth over ₦50,000 (capped at
₦5,000), rounded up to ₦50. Riders keep 85% of the delivery fare; AiMove's commission is 15%.

Every payment, from the wallet or by card, is held in **escrow**. When the rider enters the recipient's
4-digit PIN, the escrow is released automatically to the rider's earnings (their 85% share): no
administrator approval. Five wrong PINs lock the delivery until support helps. Cancelling before pickup
refunds the escrow to the customer's wallet. Operations staff can move a delivery along but cannot mark it
delivered; only the PIN does that. The server holds the escrow and recalculates every price itself.

## GreenFed web app

`products/greenfed.html` is the GreenFed web app, not a marketing page. It follows the "GreenFed USERS DESIGN"
Figma screens (onboarding, sign-in and sign-up, health records, meal plans, grocery, community and
notifications) and the GreenFed requirements:

- **Customers** add family members and allergies, request a meal plan (members, duration, meals, allergies),
  review the price and pay by bank transfer to GreenFed, then follow it from payment to delivery. Delivered
  plans show day by day, and can be downloaded, shared and reviewed. The grocery store has categories,
  offers, favourites and "from my plan" shopping, an allergy check in the cart, weekly delivery slots and
  stage-by-stage tracking with ratings and late or poor-quality reports. Customers and health specialists
  can create communities, public or private (the creator approves who joins), with posts and nested replies.
- **Employees** (nutritionist, supply manager, quality assurance, packaging and delivery, health specialist,
  supplier) see only their own queue and hold one order at a time. Nutritionists edit a 7-day plan drafted
  from the meal library around the plan's allergies before delivering it. The work meter shows what a
  nutritionist is owed per plan; the others are salaried or contracted outside the app, so it only counts.
- **Administrators** confirm customers' transfers (staff only see an order after that), set the meal-plan
  price, the nutritionist rate, every grocery price and discount and the bank account, mark nutritionists
  paid, reset meters, resolve conflicts (late delivery: waive the next delivery; poor quality: recall and
  resupply) and handle staff complaints. User status and staff approvals live in the Rehohub admin console.

Everything is stored on the server (`api/lib/greenfed.php`, `gf_*` tables from
`database/migrations-003-greenfed.sql`); the browser only keeps the cart and the side last used. Prices are
in naira and the server works out every total. Starting prices are placeholders for administrators to change.

## Accounts and roles

One Rehohub account works for every product. Customers are approved automatically once their
email is confirmed; riders, merchants, GreenFed employees and AiRise trainers wait for an
administrator; administrators are invite-only (the very first one is created once with
`account/setup.html`). The server (`api/`) decides who may use each side of each app; the pages
only show the right screens. Every product (AiPay, AiMove, GreenFed and AiRise) uses it for
sign-in and roles and keeps its data in the database. See DEPLOY.md for the full permission table.

Local testing needs PHP and MySQL: point the `REHOHUB_CONFIG` environment variable at a config
file with `'env' => 'development'` (which also allows `'mail' => ['transport' => 'log']` to write
emails to a file instead of sending them).

## Email flows

`api/lib/email_flows.php` sends each role a short series of plain-text emails from the no-reply
address: a welcome, a "where to find help" email two days later, and a reminder if they haven't taken
their first step. Applicants also get "application received" and the decision. On top of that come
review requests, a day-14 "your account opens our other products" email, a 30-day come-back email and a
one-off launch email. Each person gets each email once (`email_flow_log` table); reminders are skipped
when no longer needed. Tips and reminders carry an unsubscribe link (`account/unsubscribe.html`).
Settings: the `email_flows` block in the private config (see DEPLOY.md, "email flows"). The help emails
link to the Rehohub YouTube channel: https://www.youtube.com/channel/UC-sp0NujdzNiHIyOzLm7DtA

## Brand application

| Guideline                                        | Implementation                                                                 |
| ------------------------------------------------ | ------------------------------------------------------------------------------ |
| Colour palette `#1760BA` · `#2185FF` · `#FFFFFF` | CSS tokens `--blue-700`, `--blue-500`, `--white`; derived navy tints for depth |
| Typography: Hurme Geometric Sans 4               | First in the font stack; **Outfit** (Google Fonts) is the web fallback         |
| Logo, word mark and logo icon                    | The "R" mark is an inline SVG; favicon in `assets/img/favicon.svg`             |
| Heading underline bar device                     | `.bar` utility under section titles                                            |
| Icon pattern (merchandise)                       | Animated R-pattern strip between Services and Products                         |

Sub-brands keep their own guides: AiPay's yellow accent, GreenFed's greens, AiMove's app blue,
and the navy and gold of AiRise and Rheti (Rheti uses Poppins, per its brand guide).

## Before launch

- The App Store / Google Play links are placeholders. Card payments run through Flutterwave once it is switched on (see "Online payments"); until then payments are by bank transfer, confirmed by an administrator.
- The email flows are off until `'enabled' => true` is set in the private config, and the launch email needs `launch_date`.
- AiMove, AiRise and Rheti have no product email yet and use info@rehohub.com.
- The AiRise assessment page publishes only the structure and rules of the assessments.
  Keep answer keys, model answers and marking guides out of this public site.

## AiPay points card

`assets/img/aipay/world.svg` is drawn from Natural Earth land data (public domain) via the
`world-atlas` package. Shoppers earn 1 point per ₦100 paid and businesses 1 point per ₦1,000
received. Tiers: VIP (gold) from 0, VVIP (navy) from 10,000, VVIP Black from 50,000 points.

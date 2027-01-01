# Rehohub accounts: going live on cPanel

The site now has one shared **Rehohub account system** for AiPay, AiMove, GreenFed and AiRise.
It is plain **PHP 8.1+ and MySQL**, the same as your Namecheap cPanel hosting, with no extra
services, frameworks or monthly fees. This guide lists everything **you** need to do in cPanel.
It takes about 30 minutes.

> Where things live:
> `account/` sign-in, sign-up, My account and the admin console (web pages)
> `api/` the server code that checks passwords, roles and approvals
> `database/schema.sql` the empty tables, imported once in phpMyAdmin
> `assets/js/rh-auth.js` the small browser helper every page uses to talk to `api/`

---

## Step 1: upload the new files

Upload the latest ZIP from GitHub exactly as before (File Manager → `public_html` → Upload →
Extract → move the files up out of the `Second-landing-page-main` folder, overwriting old ones).
You should now also see the folders `account`, `api` and `database` inside `public_html`.

## Step 2: check the PHP version

cPanel → **Select PHP Version** (or **MultiPHP Manager**): choose **PHP 8.1, 8.2 or 8.3** for
rehohub.com. Under **Extensions**, make sure these are ticked: `pdo_mysql`, `mbstring`, `openssl`.
They usually are already.

## Step 3: create the database

1. cPanel → **MySQL Databases**.
2. **Create New Database**: name it `rehohub` (cPanel shows it as `yourcpaneluser_rehohub`).
3. **Add New User**: name it `rehoapi`. Click **Password Generator**, copy the password somewhere
   safe, then create the user (shown as `yourcpaneluser_rehoapi`).
4. **Add User To Database**: pick that user and database, tick **ALL PRIVILEGES**, save.

## Step 4: import the tables

1. cPanel → **phpMyAdmin** → click your new database on the left.
2. **Import** tab → choose `database/schema.sql` from the ZIP on your computer → **Import**.
3. You should see 5 tables: `users`, `memberships`, `tokens`, `rate_limits`, `audit_log`.
   They are empty: there are no built-in users or passwords.

## Step 5: create the sending address (email)

1. cPanel → **Email Accounts** → **Create**: `no-reply@rehohub.com`, with a strong generated
   password (copy it).
2. Open that mailbox's **Connect Devices** page and note the **Outgoing server**
   (usually `mail.rehohub.com`, SMTP port **465**, SSL).
3. cPanel → **Email Deliverability**: if rehohub.com shows a problem with **DKIM** or **SPF**,
   click **Repair**. This keeps verification emails out of spam.

## Step 6: write the private settings file

1. File Manager → go **up one level** from `public_html` to your home folder
   (`/home/yourcpaneluser`).
2. Copy `public_html/api/config.sample.php` into this home folder and rename the copy to
   **`rehohub-config.php`**. Keeping it outside `public_html` means nobody can ever download it.
3. Right-click → **Edit**, and fill in:
   - `db` → `name`, `user`, `pass` from step 3 (with the `yourcpaneluser_` prefixes).
   - `mail` → `smtp_pass` = the mailbox password from step 5 (and `smtp_host` if different).
   - `admin_notify_email` → where "new application waiting" alerts go (e.g. `info@rehohub.com`).
   - `setup_token` → make up a long random phrase, **at least 24 characters**, e.g. four or five
     unrelated words. You'll type it once in step 8.
4. Save. Set its permissions to **600** (right-click → Change Permissions → only Owner Read + Write).

## Step 7: make sure https works

cPanel → **SSL/TLS Status** → **Run AutoSSL** if rehohub.com isn't green. The account system
refuses to run over plain `http://`, to protect passwords.

## Step 8: create your own administrator account

1. Visit **https://www.rehohub.com/account/setup.html**.
2. Enter the setup phrase from step 6, then your own name, email and a strong password.
3. You are now the **super administrator** and land on the admin console.
4. This page now refuses to work for anyone, because an administrator exists.
5. **Go back to `rehohub-config.php` and set `setup_token` to `''` (empty).**

## Step 9: test it

1. In a private browser window, open **https://www.rehohub.com/account/register.html**, sign up
   as a GreenFed customer with a second email address, and confirm the email arrives (check spam).
2. Sign up again as an **AiMove rider** with a third address. After confirming the email, the
   application appears in **Admin console → Applications**. Approve it, and the rider gets an email.
3. Try **Invitations** to add a colleague as a GreenFed employee or a product administrator.

If anything fails, cPanel → **Errors** (or `public_html/error_log`) shows what went wrong. Error
messages never include passwords.

## Updating a site that is already live: the AiPay store (November 2026)

The AiPay store keeps stores, products, orders and notifications in your database. If your
database was set up before this update, add the new tables once:

1. cPanel → **phpMyAdmin** → click your Rehohub database on the left → **SQL** tab.
2. Open `database/migrations-001-aipay-store.sql` from the new files, copy everything, paste it
   into the box and press **Go**. It only adds tables whose names start with `aipay_`; nothing
   else changes. (New installs don't need this: `schema.sql` already has them.)
3. Upload the new files as usual (Step 1), including `api/lib/aipay.php`.

**How an AiPay store goes live:**

1. The merchant signs up as **Sell on AiPay**, confirms their email, opens AiPay and fills in
   **Profile Set Up** (business details, payout bank account, logo).
2. They pay the one-off **NGN 10,000 review fee** by transfer to **Rehohub Ltd, Moniepoint,
   8105412715**, then enter the name and bank they paid from. You get an email.
3. In **Admin console → Applications**, the merchant's card shows the fee and the store details.
   Check the Moniepoint account, then press **Confirm fee received** (or **Fee not received**
   with a reason), and **Approve** the application.
4. The store is live once both are done: its products appear in the AiPay Store.

**How buyers pay:** by bank transfer straight to the store's account shown at checkout. The buyer
taps "I've sent the money", the store checks its account and taps **Payment received**, and the
order moves on (processing → ready → shipped → delivered). AiPay does not hold money and card
payment is shown as "coming soon" until a payment provider (e.g. Paystack) is connected.

## Updating a site that is already live: AiMove on the server (November 2026)

AiMove now keeps deliveries, the escrow wallet, rider earnings, messages and notifications in
your database instead of on each person's device. Add the new tables once:

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab.
2. Paste everything from `database/migrations-002-aimove.sql` and press **Go**. It only adds
   tables whose names start with `aimove_`.
3. Upload the new files as usual (Step 1), including `api/lib/aimove.php`.

Anything people did in AiMove before this update was only saved in their own browser, so it
does not carry over: everyone starts with an empty wallet and no deliveries.

**How money moves in AiMove** (you run this from AiMove → **Top-ups & payouts**, signed in as
an administrator):

1. A customer tops up their wallet by transferring to **Rehohub Ltd, Moniepoint, 8105412715**
   and telling AiMove the amount and the account they paid from. You get an email.
2. Check the Moniepoint account, then press **Confirm received** (or **Not received**). Only
   then does the money appear in their wallet.
3. Booking a delivery moves the price from their wallet into **escrow**. The server works out
   every price; nobody can change it from their browser.
4. When the rider enters the recipient's 4-digit PIN, 85% of the delivery fare goes to the
   rider's earnings automatically. The rest (15% plus the booking fee) is AiMove's.
   Cancelling before pickup refunds the customer's wallet.
5. A rider asks to withdraw their earnings to their bank. You get an email. Transfer the money
   to them, then press **Mark paid** (or **Return** to put it back in their earnings).

Riders must be approved in **Admin console → Applications** before they can take jobs.

## Updating a site that is already live: GreenFed on the server (November 2026)

GreenFed now keeps households, health records, meal plans, grocery orders, staff work and
communities in your database instead of on each person's device. Add the new tables once:

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab.
2. Paste everything from `database/migrations-003-greenfed.sql` and press **Go**. It only adds
   tables whose names start with `gf_`, plus the starting prices, the grocery list and six
   starter communities. Running it again does not change prices you have already set.
3. Upload the new files as usual (Step 1), including `api/lib/greenfed.php`.

Anything people did in GreenFed before this update was only saved in their own browser, so it
does not carry over: everyone starts with an empty household and no orders.

**Set your prices first.** Sign in as an administrator, open GreenFed → **Prices and bank**:

- **Meal plan price** per person per week (starts at ₦25,000) and the **nutritionist's pay per
  delivered plan** (starts at ₦3,000). These are placeholders: change them before launch.
- The **grocery items**: price, unit, discount, what each contains (allergies), and whether it is
  on sale. Every item price is a placeholder too.
- The **bank account customers pay into**. It is set to **Access Bank, 0790145581, "GreenFed"**.
  Correct the account name to match the bank's records exactly.

New prices only apply to new orders. The server works out every price; nobody can change one
from their browser.

**How a GreenFed order works:**

1. A customer orders a meal plan or groceries and sees GreenFed's bank account and a reference
   (for example GF-12). They transfer the money and press **I've sent the money**, giving the
   name and bank they paid from. You get an email.
2. Check the Access Bank account, then open GreenFed → **Overview → Payments to confirm** and
   press **Money received** (or **Not received**, with a message; the customer is asked to check).
   Nobody can confirm a payment for their own order.
3. Only after you confirm does the order reach staff. Meal plans go to nutritionists: one picks
   it, writes the 7-day plan (drafted from the meal library around the allergies, then edited)
   and delivers it. Groceries go supplier → supply manager → quality assurance → packaging and
   delivery. The customer sees each step and the name of whoever is working on it.
4. Customers can cancel only before you confirm payment. After that, a cancellation and refund
   is handled by you, outside the app.

**Paying staff:**

- **Nutritionists** are paid per delivered meal plan. Overview → **Staff work meters** shows what
  each is owed and the bank account they saved. Pay them by transfer, then press **Mark ₦… paid**;
  their counter starts again.
- **Everyone else** (supply manager, quality assurance, packaging and delivery, health
  specialist) is on salary, and **suppliers** are partners paid per delivery contract, both
  outside the app. Their meter only counts work; press **Reset counter** at the start of each cycle.

**Communities:** six starter communities are added (Allergies, Balanced diet, Weight, Diet and
diabetes, Food & craft, Recovery kitchen). Customers and health specialists can create more,
public or private; the creator approves who joins a private one. Administrators can remove any post.

Approve GreenFed staff in **Admin console → Applications**; their type (nutritionist, supplier
and so on) comes from their application.

## Updating a site that is already live: AiRise on the server (November 2026)

AiRise now keeps learner progress, certificates, quiz results and trainers' courses (with their
files) in your database and on your server, instead of in each person's browser.

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab. Paste everything from
   `database/migrations-004-airise.sql` and press **Go**. It only adds tables whose names start
   with `airise_`.
2. Upload the new files as usual (Step 1), including `api/lib/airise.php` and the folder
   `api/storage/` with its `.htaccess` file. (In File Manager, turn on **Settings → Show Hidden
   Files** to see it.) That `.htaccess` stops anyone downloading uploaded files directly.
3. **Choose where uploaded files are kept** (recommended, about 5 minutes). Skip this and everything still
   works: files then go to `public_html/api/storage/`, which `api/storage/.htaccess` blocks from direct
   download. Keeping them outside `public_html` is safer still. See **"Where uploaded files are kept"**
   below for the step-by-step (it covers AiRise and AiPay files in one go).

4. Nothing else to change in PHP: files arrive in 4 MB pieces, which fits cPanel's usual upload
   limits.

Progress people made before this update was only saved in their own browser, so it does not
carry over: everyone starts at 0, and the sample progress and sample courses are gone.

**How it works:**

- **Learners**: every lesson they finish is saved to their account. When a course is complete,
  the server issues a certificate with a unique number (for example AIR-C3-2026-001). Employers
  can check any number on the Rheti **Certificates** page, which shows the learner's name, the
  course and the date.
- **Trainers** (approved in **Admin console → Applications**) write a course in the trainer
  studio. Files upload as soon as they choose them and stay private.
- **Reviewing courses**: you get an email when a trainer submits one. Open **Admin console →
  AiRise courses**. Check the lessons and files, and the quiz answers (shown with ✓), and press
  **Preview** to see it as a learner. Then press **Publish**, or **Ask for changes** with a note,
  which is emailed to the trainer. A published course can be taken down later with **Take down**.
  Nobody can review their own course.
- Quizzes on trainer courses are marked by the server and learners never see the answers. The
  nine-course series quizzes are sat with the instructor and then marked complete, as before.

## Updating a site that is already live: e-books on AiPay, portfolios and employers on AiRise (November 2026)

Run this **after** the AiRise migration above (004).

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab. Paste everything from
   `database/migrations-005-portfolios-and-ebooks.sql` and press **Go**. It adds new tables and two new
   values to existing lists (the "employer" role and "digital" AiPay orders). Running it again changes
   nothing.
2. Upload the new files as usual, including `api/lib/uploads.php`, `assets/js/airise-portfolio.js`,
   `products/airise/portfolio.html` and `products/airise/talent.html`.
3. E-book files are kept privately on the server, never on the seller's device. Where they go is set in the
   same place as AiRise files: see **"Where uploaded files are kept"** below.

**AiPay e-books and audiobooks**

- A seller ticks **This is a digital download** when adding a product and uploads the file (PDF, EPUB, MOBI,
  AZW3, MP3, M4A or M4B). It never runs out of stock.
- An order of only downloads has no delivery step. The buyer pays the seller by transfer as usual; when the
  seller confirms the payment, the order is complete and a **Download** button appears in the buyer's order.
  Only that buyer (and the seller) can download it, and the buyer keeps the exact file they paid for even if
  the seller later replaces it.

**AiRise portfolios and employers**

- Learners open **My portfolio** to add their course of study, school, grade (CGPA), preferred career path
  and a short summary, and to upload documents into four folders: academic results, certificates and awards,
  projects and work samples, references. Portfolios are **hidden until the learner chooses** "Show my
  portfolio to employers".
- **Checking documents**: Admin console → **AiRise courses** → choose **Portfolio documents to check**. Open
  each file and press **Verified** or **Can't verify** (with a reason, emailed to the learner).
- **Score and ranking** (out of 100, shown to the learner with how to raise it): AiRise certificates up to
  35, grades up to 25 (CGPA counts fully once a results document is verified, plus AiRise quiz marks),
  portfolio documents up to 30 (verified documents count fully, waiting ones partly), a complete profile 10.
  Learners are ranked against others on the same career path who show their portfolio.
- **Course suggestions** on the dashboard and portfolio come from the career path, the course of study and
  what the learner has not finished.
- **Employers** sign up with **Hire from AiRise** (company name and job title). Approve them in **Admin
  console → Applications** only once you know the company is real: they will see learners' names, email
  addresses and documents. Approved employers use the **Talent search** page; they only see portfolios
  learners chose to show, and never documents you could not verify.

## Where uploaded files are kept (the settings file)

AiRise course videos, learner portfolio documents and AiPay e-books are files people upload. By default they
are saved in `public_html/api/storage/`, protected by `api/storage/.htaccess`. It is safer to keep them in a
folder **outside** `public_html`, where a browser can never reach them. To do that:

1. **Find your cPanel username.** It is shown on the right of the cPanel home page ("Current user"), and in
   File Manager the top folder is `/home/` followed by it, e.g. `/home/rehohub1`.
2. **Make the folders.** In File Manager, go to that top folder (the one that _contains_ `public_html`, not
   inside it) and click **+ Folder** three times: `airise-files`, `aipay-files` and `account-files`.
3. **Open the settings file.** This is the private file you made in Step 6, `rehohub-config.php`, in that
   same top folder (next to `public_html`). If you put it in `public_html/api/config.php` instead, open that.
   Right-click it → **Edit**.
4. **Paste the settings.** First search the file (Ctrl+F) for `'airise' =>`. If it is already there (copies of
   the sample made from late November 2026 include it), don't paste anything: just type the folder paths
   between the quotes after `'storage_dir' =>` in the `'airise'` and `'aipay'` sections, e.g.
   `'storage_dir' => '/home/rehohub1/airise-files',`, then go to step 5. Otherwise, near the bottom of the
   file you will see these two lines:

   ```php
       'setup_token' => '',
   ];
   ```

   Click at the start of the line `];` and paste the block below **just above it**. Replace `rehohub1` with
   your own cPanel username in both places:

   ```php
       // Where uploaded files are kept (outside public_html).
       'airise' => [
           'storage_dir'      => '/home/rehohub1/airise-files',
           'max_upload_mb'    => 500,   // largest single course file
           'trainer_quota_mb' => 5000,  // total space for each trainer
           'learner_quota_mb' => 200,   // space for each learner's portfolio
       ],
       'aipay' => [
           'storage_dir'       => '/home/rehohub1/aipay-files',
           'max_upload_mb'     => 100,  // largest e-book or audiobook
           'merchant_quota_mb' => 2000, // total space for each seller
       ],
   ```

   The end of the file should then read `'setup_token' => '',` then your pasted block, then `];`. Every
   line inside the brackets ends with a comma; the very last line of the file is `];`.

5. **Save Changes.** Then check: sign in as a trainer and upload a small file to a course. If it uploads,
   you're done. If you see "Uploads are not set up on the server yet", the folder path is wrong (check the
   username and spelling) or the folder is missing.

Course videos take space: check **cPanel → Disk Usage** now and then.

## Updating a site that is already live: seller links, payments tab, AiRise classes and opportunities (November 2026)

Run this **after** migrations 004 and 005.

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab. Paste everything from
   `database/migrations-006-airise-cohorts-opportunities.sql` and press **Go**. It only adds new tables.
2. Upload the new files as usual, including `api/lib/admin_payments.php`, `api/lib/airise_hub.php`,
   `assets/js/airise-hub.js` and the new pages in `products/airise/`: `courses.html`, `assessments.html`,
   `certificates.html`, `opportunities.html`, `classes.html`, `cohorts.html`, `jobs.html`, `verify.html`.

**What's new:**

- **Admin console → Payments to confirm.** AiMove wallet top-ups, AiMove rider payouts and GreenFed meal plan
  and grocery payments now all wait here for you, with a count on the tab. The email you get when someone
  says they have paid links straight to it. A GreenFed meal plan only reaches nutritionists after you press
  **Money received**. (AiPay order payments go to each seller's own bank and are confirmed by the seller.)
- **Each AiPay seller has their own shop link** (shown under the logo in their store menu, with a copy
  button), e.g. `www.rehohub.com/products/aipay.html#/s/12-tolu-books`. It opens a page with only that
  seller's profile and products, which they can share on WhatsApp or Instagram. Their products still show in
  the main AiPay Store too.
- **AiRise learner menu stays inside AiRise:** Courses (every course with progress), Assessments (picks up
  the assessment they were last working on, plus every assessment and result), Certificates (all certificates
  earned, with numbers to share), Opportunities (SIWES, internships and jobs posted by employers; learners
  apply with their portfolio), and **My classes** (cohorts, class schedule, trainer messages, notifications).
- **Trainers → Run a cohort:** create a cohort for a course, share its join code or add learners by email,
  schedule live classes (a free Jitsi Meet room is created for them, or they paste a Zoom or Google Meet
  link), cancel a class, and message everyone. Learners are told in AiRise and by email.
- **Employers:** **Opportunities** to post SIWES placements, internships and jobs, see applicants with their
  portfolio and score, and shortlist or decline them (the learner is told). **Check a certificate** now works
  inside the employer area.
- **Admin console → AiRise courses → "Opportunities posted by employers"** lets you remove any post.

## Updating a site that is already live: AiPay and GreenFed deliveries by AiMove (November 2026)

Run this **after** migrations 002 to 006.

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab. Paste everything from
   `database/migrations-007-aimove-partner-deliveries.sql` and press **Go**. It adds one table and GreenFed's
   pickup address.
2. Upload the new files as usual, including `api/lib/aimove_partner.php`.
3. Sign in as an administrator, open **GreenFed → Prices and bank** and enter the real **GreenFed hub
   address**, state and phone (where AiMove riders collect groceries). It starts as a placeholder.

**How it works.** One Rehohub account uses every service, so the buyer is also the AiMove customer of their
delivery and sees it in AiMove too.

- **AiPay:** at checkout, "Delivery by AiMove" shows a pop-up with the real AiMove fare from the store to the
  buyer's address. The goods are paid to the seller as before; the **AiMove fare is paid to AiMove**, from the
  buyer's AiMove wallet or by transfer to Rehohub (Moniepoint 8105412715). Transfers appear in **Admin
  console → Payments to confirm**. When the seller marks the order **ready** (packed) and the fare is paid, the
  job is sent to AiMove riders: online riders get a pop-up. The order shows "on the way" when the rider picks
  it up and "delivered" when the buyer gives the rider their delivery PIN; the rider's 85% is released then.
  Sellers no longer mark delivery orders shipped or delivered themselves. Pick-up and downloads are unchanged.
- **GreenFed:** groceries are delivered by AiMove the same way. The customer sees the AiMove fare at checkout
  and pays it to AiMove. Supply, quality and packing staff work as before; when packaging marks an order
  packed, an AiMove rider is sent from the GreenFed hub, and the order moves to "on the way" and "delivered"
  by itself.
- If an order is cancelled before dispatch, a paid fare goes back to the buyer's AiMove wallet.

## Updating a site that is already live: AiPay influencers, AiMove logo, AiRise pages (29 November 2026, 20:52 WAT)

Run this **after** migrations 001 to 007.

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab. Paste everything from
   `database/migrations-008-aipay-influencers.sql` and press **Go**. It adds the "influencer" role and two
   small tables. It is safe to run twice.
2. Upload the new files as usual. Delete `assets/img/aimove/mark-white.png` from the server if it is there
   (no longer used).

**AiPay influencers.**

- Anyone can become an influencer: pick **Influence on AiPay** when signing up, add it in **My account**, or
  open **Earn as an influencer** in the AiPay menu. **No approval is needed**, like shoppers. Influencers keep
  shopping on AiPay like everyone else.
- Each influencer gets their own link, for example `https://yoursite/products/aipay.html#/r/12-ada-styles`.
  It opens the general AiPay store with a short "You're shopping through Ada's link" welcome. The link is
  remembered on the follower's phone for **30 days**.
- Every order placed in that time earns the influencer **1 point for every NGN 100 of goods** (the delivery
  fare doesn't count) on their influencer card, **once the seller confirms the payment**. Cancelled orders earn
  nothing, and an influencer's own purchases don't count. The buyer still earns their own shopper points.
- The influencer page shows the link (with Copy and WhatsApp buttons), how many people opened it, paid
  purchases, sales and the points card (VIP, VVIP from 10,000, VVIP Black from 50,000 points). Buyers' names
  are never shown to influencers.
- To change the rate or the 30 days, edit `AIPAY_REF_PER` and `AIPAY_REF_DAYS` at the top of
  `api/lib/aipay.php`.

**AiMove logo.** The logo is a map pin: the "o" in AiMove is a pin, and the icon is a white pin with an orange centre on the AiMove blue square. The files are in `assets/img/aimove/`: `logo.svg` (for light backgrounds),
`logo-white.svg` (for dark backgrounds), `mark.svg` (the square icon) and PNG copies (`logo.png`,
`logo-white.png`, `mark.png`, and `mark-1024.png` for app stores). The AiMove app, its browser tab, the AiMove card on the home page and the "Powered by AiMove" badge on the RehoTrans page use them.

**AiRise information pages.** The pages in `services/rheti/` no longer link to the AiRise dashboard or the
trainer studio, so they are information only. Trainers apply with **Apply to teach on AiRise** (it opens
sign-up with the trainer role). The AiRise app itself is unchanged at `products/airise.html`.

## Updating a site that is already live: application documents, Google and Facebook sign-in, terms and privacy (29 November 2026, 23:24 WAT; migration fix 30 November, 01:01)

Run this **after** migrations 001 to 008.

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab. Paste everything from
   `database/migrations-009-documents-and-social.sql` and press **Go**. It is **safe to run again**: it only
   adds what is missing. The last result is a check row; every value should be **1**. If you see
   "Something went wrong" when signing in after this update, the migration did not finish: run the whole file
   again.
2. Upload the new files as usual, including `api/lib/app_docs.php`, `api/lib/social.php`, `terms.html` and
   `privacy.html` (both in the top folder, next to `index.html`).
3. **Where documents are kept.** In File Manager, make a folder named `account-files` next to `public_html`
   (the same place as `airise-files`). Open your private settings file and add, before the last `];`:

   ```php
   'accounts' => ['storage_dir' => '/home/YOUR_CPANEL_USERNAME/account-files'],
   ```

   If you skip this, documents are saved in `public_html/api/storage/accounts`, which is blocked from
   direct download, but outside `public_html` is safer.

4. Optional: switch on Google and Facebook sign-in (next section).

**Application documents.** After someone applies for a role that needs checking, **My account** shows a
**Documents for your applications** box (sign-up, the email confirmation page and each app's "waiting for
approval" screen all point there):

| Role            | Documents                                                                   |
| --------------- | --------------------------------------------------------------------------- |
| AiMove rider    | Valid ID, driver's licence, vehicle papers (bicycle riders: valid ID only)  |
| AiPay merchant  | Valid ID, and a CAC certificate or a SMEDAN certificate (for small sellers) |
| GreenFed staff  | Valid ID                                                                    |
| AiRise employer | CAC certificate                                                             |
| AiRise trainer  | CV (optional)                                                               |

- PDF or photo (JPG, PNG, WebP), up to 10 MB each and 60 MB per person. Files are checked to be real PDFs
  or pictures.
- In **Admin console → Applications** each application shows its documents and what is missing. Click a file
  to open it. **Every time an administrator opens a document it is written to the Activity log.** Only
  administrators of that product (and super administrators) can open them.
- Approving with documents missing shows a warning first; the approval and what was missing are logged.
- When someone has uploaded everything, the team address (`admin_notify_email`) gets an email.
- Once approved, documents are locked (the person contacts you to change them).

**AiRise grades.** Learners can now add a grade to each portfolio document (e.g. "First Class", "B+",
"4.52 / 5"), shown to employers and to administrators checking documents.

**Terms and privacy.** `terms.html` and `privacy.html` are written for Rehohub Ltd (Ofatedo, Osun State),
with Joshua D. Obebe as data protection officer and rehohub@outlook.com for requests. The sign-up forms,
AiPay, AiMove (Profile → About us) and every page footer link to them. **Please have a lawyer read both
before relying on them**, and add your RC number to both pages when you have it.

## Sign in with Google and Facebook (optional)

The buttons appear on the sign-in and sign-up pages only after you add the keys to your private settings
file. Each needs a free developer account. Use your real site address (with `https://www.`) everywhere.

**Google**

1. Go to [console.cloud.google.com](https://console.cloud.google.com), create a project named "Rehohub".
2. **APIs & Services → OAuth consent screen**: choose **External**, app name "Rehohub", your support email,
   app logo, home page `https://www.rehohub.com`, privacy policy `https://www.rehohub.com/privacy.html`,
   terms `https://www.rehohub.com/terms.html`, authorised domain `rehohub.com`. Scopes: `openid`, `email`,
   `profile` (no others). Then **Publish app**.
3. **APIs & Services → Credentials → Create credentials → OAuth client ID** → **Web application**. Under
   **Authorised redirect URIs** add exactly: `https://www.rehohub.com/api/auth/social/callback`
4. Copy the **Client ID** and **Client secret** into your settings file:
   `'social' => ['google' => ['client_id' => '...', 'client_secret' => '...'], ...]`

**Facebook**

1. Go to [developers.facebook.com](https://developers.facebook.com) → **My Apps → Create app** → choose
   "Authenticate and request data from users with Facebook Login".
2. **App settings → Basic**: add the privacy policy URL, terms URL, user data deletion URL
   (`https://www.rehohub.com/privacy.html#rights`), app icon and category.
3. **Facebook Login → Settings → Valid OAuth Redirect URIs**: `https://www.rehohub.com/api/auth/social/callback`
4. Permissions needed: `email` and `public_profile` only. Switch the app to **Live**.
5. Copy the **App ID** and **App secret** into the settings file:
   `'facebook' => ['app_id' => '...', 'app_secret' => '...']`

If you only want one of them, leave the other's values empty.

**How it behaves**

- Someone new who continues with Google or Facebook picks what to join on the sign-up page; their email
  counts as confirmed and they don't need a password. Roles that need approval still wait for an
  administrator and still ask for documents.
- Someone who already has an account: **Google** links automatically when Google confirms it is the same
  email. **Facebook** doesn't confirm emails, so for safety the person signs in with their password once and
  clicks **Connect** under **My account → Ways to sign in**.
- People who signed up with Google or Facebook can set a password at any time ("Email me a link to set a
  password" in My account), and can disconnect a provider once they have another way to sign in.
- Suspended, banned or deactivated accounts can't get in this way either. Sign-ins are in the Activity log
  with the provider's name.

## Updating a site that is already live: GreenFed staff and AiMove operations (30 November 2026, 02:00 WAT)

No database change: upload the new files (`api/lib/core.php`, `api/lib/greenfed.php`, `assets/js/greenfed-app.js`,
`assets/js/aimove-app.js`, `assets/js/account.js`).

**GreenFed staff.** Supply and quality checks now happen offline, so _supply manager_ and _quality assurance_ are
no longer staff roles in the app:

- **Meal plans** go to **nutritionists** (as before).
- **Grocery orders** go straight from "payment confirmed" to **packaging & delivery**, who press **Mark as
  packed**; an AiMove rider then collects and delivers the order. Packers can pack the next order straight away
  and see their packed orders under "With AiMove".
- The **community** is looked after by **health specialists** (as before). Suppliers still mark items supplied.
- **Every GreenFed employee can also shop as a customer**: the "Your roles" menu at the bottom of the GreenFed
  menu switches between Employee and Customer. Employees **never** see the admin side; only GreenFed
  administrators and super administrators do, and the server checks this on every request.
- Staff already approved as supply manager or quality assurance keep customer access only. Their old orders
  part-way through gathering or quality checks can simply be packed. You can suspend those roles in **Admin
  console → Applications** (filter: Approved) if you prefer.

**AiMove: no role switch, and how operations signs in.** The "Your roles" switch is gone. Each person opens
one side of AiMove:

1. **AiMove administrators open Operations** (shipments, fleet, top-ups and payouts).
2. Otherwise, **riders open the rider app**.
3. Everyone else opens the customer app.

To give someone operations access, a super administrator goes to **Admin console → Invitations**, chooses
**AiMove** and **Administrator**, and sends the invitation. The person opens the email, creates their account
(or signs in), and from then on signs in at the normal Rehohub sign-in page (or **Sign in** in the AiMove app);
AiMove opens straight on Operations. Super administrators also land in Operations.

## Updating a site that is already live: online payments with Flutterwave (30 November 2026, 16:55 WAT)

Run this **after** migrations 001 to 009.

1. cPanel → **phpMyAdmin** → your Rehohub database → **SQL** tab. Paste everything from
   `database/migrations-010-flutterwave.sql` and press **Go**. It adds three new tables and is safe to run again.
2. Upload the new files as usual, including `api/lib/flutterwave.php`, `api/cron.php`, `api/.htaccess`,
   `assets/js/rh-auth.js`, `terms.html` and `privacy.html`.
3. Add the Flutterwave settings to your private settings file (below). Until `secret_key` is filled in,
   everything keeps working by bank transfer exactly as before.

**What it does**

- **AiPay orders**: buyers can choose **Pay online** (card, bank transfer or USSD on Flutterwave's secure
  page). The order is confirmed automatically; the seller no longer has to confirm the transfer. Flutterwave
  settles the money **straight to the seller's bank account** (a Flutterwave "subaccount" is created for each
  seller automatically, from the bank details in their store profile), less **AiPay's 3% commission** on the
  goods, which stays with Rehohub. Sellers whose bank isn't in AiPay's bank list can still be paid by transfer.
- **AiPay review fee, AiMove wallet top-ups and AiMove delivery fares**: paid online to Rehohub and confirmed
  automatically.
- **GreenFed meal plans and groceries**: paid online and settled to **GreenFed's bank account** (the one in
  GreenFed → Prices and bank).
- **Fees**: on payments up to **NGN 20,000** the buyer pays Flutterwave's fee (1.4%), shown separately before
  they pay; above NGN 20,000 the fee is shared half and half between the buyer and the seller (or GreenFed /
  Rehohub). Change it with `fee_split_above`, or set `buyer_pays_fee` to `false` (see the warning below).
- **AiMove riders are paid automatically once a day**: everything in their earnings goes to their bank in one
  transfer (fewer transfer fees than paying per delivery). If a transfer fails, the money goes back to their
  earnings and AiMove operations see why. Set `'payouts' => 'approve'` if you'd rather approve each one.
- A payment only counts once this server has **asked Flutterwave and Flutterwave has confirmed it** (the right
  reference, amount and currency), so nobody can fake a payment from their browser. The same payment can never
  be counted twice. Card details never touch Rehohub.

**The settings file** (add before the last `];`; use your **test** keys first, then the live ones):

```php
'flutterwave' => [
    'secret_key'         => 'FLWSECK_TEST-...',   // Flutterwave > Settings > API keys
    'webhook_hash'       => 'a-long-random-phrase-you-make-up',
    'commission_percent' => 3,
    'fee_split_above'    => 20000,
    'buyer_pays_fee'     => true,
    'payouts'            => 'auto',
    'min_payout'         => 1000,
],
```

**On Flutterwave's side** (dashboard at dashboard.flutterwave.com):

1. **Settings → Webhooks**: URL `https://www.rehohub.com/api/pay/webhook`. In **Secret hash**, type the same
   phrase you put in `webhook_hash`. Tick the options to receive webhooks for **successful charges**, **failed
   charges** and **transfers**. Save.
2. **Settings → Whitelisted IP addresses**: add your server's IP address (cPanel home page, right-hand side:
   **Shared IP Address**). **Flutterwave refuses payouts from any other address**, even in test mode.
3. **Fees**: leave the setting that makes customers pay the transaction fees **off**; the site adds the buyer's
   share itself, so turning it on would charge buyers twice.
4. **Balance for payouts**: rider payouts are sent from your Flutterwave balance. Check your settlement
   preference keeps enough in the balance (or top it up), or payouts fail with "insufficient balance" (you are
   emailed and they wait in AiMove → Operations → Money).
5. **Tell Flutterwave what you sell.** Their agreement (Annexure 5) lists **marketplaces** (AiPay) and **digital
   wallets / stored value** (the AiMove wallet) as services that need their **pre-approval**. Email your account
   manager or compliance@flutterwave.com describing AiPay (sellers paid through subaccounts, 3% commission),
   the AiMove prepaid delivery wallet and GreenFed, and ask for approval in writing.
6. **Ask about the buyer fee.** Clause 6.1.32 says you must not surcharge customers for using Visa, Mastercard or
   Amex "except where allowable by law and permitted by the Payment Scheme". Ask Flutterwave to confirm in
   writing that adding the processing fee for the buyer is fine. If they say no, set `'buyer_pays_fee' => false`
   and the seller / Rehohub bears the fee instead.
7. **One check on the first live split payment**: open it in the dashboard and see whose share Flutterwave took its
   fee from. The site assumes Rehohub's share (the default). If it was the seller's, add
   `'split_fee_from' => 'subaccount'` to the settings so sellers aren't charged twice.

**Cron jobs** (cPanel → **Cron Jobs**). Replace `YOUR_CPANEL_USERNAME`:

| When             | Command                                                           |
| ---------------- | ----------------------------------------------------------------- |
| Once an hour     | `php /home/YOUR_CPANEL_USERNAME/public_html/api/cron.php`         |
| Daily at 5:00 pm | `php /home/YOUR_CPANEL_USERNAME/public_html/api/cron.php payouts` |

The hourly job catches any payment or payout whose webhook didn't arrive. The daily job pays the riders. Neither
can be run from a browser.

**Testing, then going live**

- **Test keys and sellers' bank accounts.** Flutterwave's test mode only accepts its own test bank accounts, so
  with `FLWSECK_TEST-...` keys the site links every store to Flutterwave's test account (Access Bank 0690000031)
  so you can try checkout with any store. With live keys, each seller's real account is used. If Flutterwave
  refuses a seller's account, buyers are asked to pay that store by transfer and the seller is told why (in
  AiPay and by email, at most once a day) so they can fix their bank details.

1. With the **test** keys, pay for an AiPay order, a review fee, an AiMove top-up and a GreenFed plan using
   Flutterwave's test cards (shown on Flutterwave's test checkout page). Each should come back with "Payment
   received" and update straight away.
2. Flutterwave's agreement (clauses 6.1.21–6.1.22) requires a **1–2 week live test with your own staff only**,
   then signing their **Go-Live** document before the public uses it. Put the **live** secret key in the settings
   file and do that staff-only test.
3. **Refunds and disputes** are done in the Flutterwave dashboard (Transactions → the payment → Refund). If a
   payment arrives after its order was cancelled, you are emailed to refund it. Flutterwave charges $3.50 per
   refund and $38 per chargeback; it may also hold a **10% rolling reserve for 180 days**, and settles payments
   the next business day.

**Website checklist from the agreement (clause 6.1.17)**: privacy policy, refund / return / cancellation policy,
delivery policy, service descriptions, contact phone and email, a one-business-day response promise and a card
security statement. These are now in `terms.html` (sections 7–10) and `privacy.html`; have a lawyer read them.

> ### ▶ START HERE: 30 November 2026, 21:30 (WAT)
>
> Your live site has everything above this line, up to online payments with Flutterwave in **test** mode.
> Apply the two sections below, then follow **"Going live with Flutterwave"**.

## Updating a site that is already live: Flutterwave test mode and seller subaccounts (30 November 2026, 21:30 WAT)

No database change. Upload `api/lib/flutterwave.php`, `api/lib/aipay.php`, `api/lib/greenfed.php` and `api/index.php`.

- **Test mode** (`FLWSECK_TEST-...` keys): Flutterwave's test mode only accepts its own test bank accounts, so every
  store is linked to Flutterwave's test account (Access Bank 0690000031). This fixes "This store can only be paid by
  bank transfer for now" while testing. With live keys each seller's real bank account is used.
- **When subaccounts are created** (each is a seller's or GreenFed's own bank account at Flutterwave, so their share
  is settled straight to them):
  - **AiPay sellers:** as soon as an administrator approves the store, and again whenever the seller saves different
    bank details in their store profile. If Flutterwave refuses the account, the seller sees why straight away (and by
    email, at most once a day). If the first try failed for any reason, it is tried again at the next online
    payment.
  - **GreenFed:** when an administrator saves GreenFed's bank details (GreenFed → Prices and bank); the message says
    whether it worked. Until then, online GreenFed payments go to Rehohub's account.
  - **Everything else** (AiPay review fee, AiMove top-ups and fares, AiRise recruiting packs) has no subaccount: it is
    paid to Rehohub's main Flutterwave account and settled to the bank account set in your Flutterwave dashboard.
  - You can see them all in the Flutterwave dashboard under **Subaccounts**.

## Updating a site that is already live: AiRise recruiting packs for employers (30 November 2026, 21:30 WAT)

1. phpMyAdmin → **SQL**: run `database/migrations-011-airise-recruiting.sql` (safe to run again).
2. Upload `api/lib/airise_recruit.php`, `api/lib/airise.php`, `api/lib/airise_hub.php`, `api/lib/admin_payments.php`,
   `api/lib/flutterwave.php`, `api/index.php`, `api/cron.php`, `assets/js/airise-portfolio.js`,
   `assets/js/airise-hub.js`, `assets/js/account.js` and `products/airise/talent.html`.

**How it works for employers**

- **Free:** search learners (summary cards with score, course and folder counts), check certificate numbers, post
  opportunities, and see who applied.
- **Paid: a recruiting pack, NGN 50,000 for 10 candidates.** With a pack, employers can open any full profile
  (documents, about, certificates) while they have candidates left. **Each new candidate they contact uses one place**:
  sending a message through AiRise (the learner is emailed and can reply to the employer) or shortlisting an
  applicant. Contacting the same person again is free. A learner's email address is only shown after they've been
  contacted, so employers can't skip the charge.
- Packs are paid **online** (Flutterwave) or **by bank transfer to Rehohub**; transfers appear in **Admin console →
  Payments to confirm** for an AiRise or super administrator to confirm.
- To change the price or size, add to the `'airise'` section of the settings file:
  `'recruit_pack_price' => 50000, 'recruit_pack_size' => 10,`

## Updating a site that is already live: GreenFed meal plan prices (30 November 2026, 21:40 WAT)

No database change. Upload `api/lib/greenfed.php` and `assets/js/greenfed-app.js`.

- A meal plan now costs **NGN 5,000 for 1 person for 1 week** up to **NGN 10,000 for 4 people for 4 weeks** (the most:
  a plan covers up to 4 people). Sizes in between scale with the number of person-weeks, rounded to NGN 100:

| People \ weeks | 1 week    | 2 weeks   | 4 weeks    |
| -------------- | --------- | --------- | ---------- |
| 1 person       | NGN 5,000 | NGN 5,300 | NGN 6,000  |
| 2 people       | NGN 5,300 | NGN 6,000 | NGN 7,300  |
| 3 people       | NGN 5,700 | NGN 6,700 | NGN 8,700  |
| 4 people       | NGN 6,000 | NGN 7,300 | NGN 10,000 |

- Administrators change the two end prices in **GreenFed → Prices and bank** ("Meal plan: 1 person, 1 week" and "Meal
  plan: 4 people, 4 weeks"); everything in between follows. The old "per person per week" price is no longer used.
- Plans already ordered keep the price they were ordered at.

## Updating a site that is already live: paid AiRise courses (30 November 2026, 22:27 WAT)

1. phpMyAdmin → **SQL**: run `database/migrations-012-paid-courses.sql` (safe to run again).
2. Upload `api/lib/airise_paid.php`, `api/lib/airise.php`, `api/lib/flutterwave.php`, `api/index.php`, `api/cron.php`,
   `assets/js/airise-app.js`, `assets/js/airise-trainer.js`, `assets/js/rh-auth.js`, `assets/js/account.js`,
   `products/airise/trainer.html`, `terms.html` and `privacy.html`.

**How it works**

- When uploading a course, trainers choose **Free** or **Paid** and, for paid, type the price (NGN 500 to
  NGN 2,000,000). The review summary shows what they receive per sale.
- In the trainer studio, a new **Payouts** tab is where trainers add the bank account they're paid into. It is
  linked to Flutterwave straight away (a subaccount), and a paid course can't be sent for review until it is.
- Learners see the price on the course card ("Free", "₦15,000" or "Bought"). A paid course they haven't bought
  shows its outline and a **Buy this course** button; lessons, files, progress and the quiz stay closed until they
  pay online. The trainer and administrators can always open it.
- **Each sale pays the trainer exactly 85% of the price** straight into their bank account (Flutterwave settles it,
  usually the next working day). Rehohub keeps the rest, out of which it pays the share of the processing fee the
  buyer doesn't. Trainers see every sale and their earnings in the Payouts tab.
- Administrators see each course's price when reviewing it. To change the share, add
  `'trainer_share_percent' => 85,` to the `'airise'` section of the settings file.
- AiRise's own series courses stay free.

## Updating a site that is already live: Rehohub's own AiRise courses become editable (30 November 2026, 23:15 WAT)

1. phpMyAdmin → **SQL**: run `database/migrations-013-rehohub-courses.sql` (safe to run again).
2. Upload `api/lib/airise_series.php` (new), `api/lib/airise.php`, `api/index.php`, `assets/js/airise-app.js`,
   `assets/js/airise-trainer.js`, `assets/js/account.js`, `products/airise/trainer.html` and `account/admin.html`.
3. Make sure the **rehohub@outlook.com** account exists and is an **AiRise administrator** (Admin console →
   Invitations, product AiRise, role administrator). To use another account as the course owner, add
   `'course_owner_email' => 'name@example.com',` to the `'airise'` section of the settings file.

**How it works**

- The nine Employability Skills Series courses and The Hack belong to the AiRise course owner
  (rehohub@outlook.com). Signed in as that account, open **AiRise → Trainer studio**: a **Rehohub courses** list
  shows all ten. **Edit** opens the course in the same course builder trainers use, filled with the current outline
  (start-here activity, one lesson per letter of the model, practice and the 90-day plan). Change the title,
  summary, modules and lessons, upload videos, documents or audio, add a cover and quiz questions, then **Send for
  approval**. Rehohub courses are always free, so there is no price box.
- **Only a super administrator approves.** In the admin console → **AiRise courses**, choose **Rehohub courses**,
  check the lessons and quiz answers (Preview opens the draft as a learner would see it), then **Publish** or **Ask
  for changes** (the owner is emailed either way). AiRise administrators can see the list but can't approve, and the
  owner can't approve their own changes even if they are also a super administrator; another super administrator
  must.
- Until a version is approved, learners keep the current one (at first, the built-in outline). Saving another
  draft later doesn't change what learners see; **Discard draft** goes back to the published version, and
  **Withdraw** takes a course back from approval so it can be edited again.
- Each course keeps its link (`learn.html?course=adaptability`), its certificate numbers (AIR-C1-…, AIR-H-… for The
  Hack) and its place in career paths, suggestions and the portfolio score. Learners' finished lessons are kept by
  position, so put new lessons at the end where you can.
- The built-in "Course quiz" is a step learners tick. In an edited course, add quiz questions in the builder: they
  are marked automatically and must be passed to finish the course and get the certificate.

## Updating a site that is already live: trainers can edit published courses (30 November 2026, 23:45 WAT)

1. phpMyAdmin → **SQL**: run `database/migrations-014-course-edits.sql` (safe to run again). Courses that are
   already published keep showing exactly as they are.
2. Upload `api/lib/airise.php`, `api/lib/airise_hub.php`, `api/lib/flutterwave.php`, `assets/js/airise-app.js`,
   `assets/js/airise-trainer.js` and `assets/js/account.js`.

**How it works**

- In the trainer studio, a published course now has an **Edit** button. The trainer changes anything (lessons,
  files, quiz, price) and saves a draft; the list shows **Published · editing** and that learners still see the
  approved version.
- **Every edit must be approved again.** The trainer sends the edits for review; AiRise administrators see it as
  **changes to a published course** in Admin console → AiRise courses, preview the new version, then **Approve
  changes**, **Ask for changes** or **Take down**. Until the edits are approved, learners, buyers and certificates
  keep using the approved version, and only files in that version can be opened by learners.
- The trainer can **Withdraw** edits from review to keep working on them, or **Discard edits** to go back to the
  approved version. A course that has been published can't be deleted; an administrator can take it down.
- Learners who bought a paid course keep it after an edit, even if the price changes. Finished lessons are kept by
  position, so trainers should add new lessons at the end where they can.

## Updating a site that is already live: leaving a service, and removing a single role (1 December 2026, 00:50 WAT)

No database change. Upload `api/lib/roles.php` (new), `api/index.php`, `assets/js/account.js` and
`account/admin.html`.

**How it works**

- **Anyone can leave a service.** In **My account → Your products and roles**, each active role has a **Leave**
  button (and a waiting application has **Withdraw**). The rest of the account stays as it is. Their history
  (orders, deliveries, certificates, wallet) is kept, so if they join again it comes back; roles that need approval
  are reviewed again. A role can't be left while it has unfinished work: open AiPay orders, AiMove deliveries on the
  way, open GreenFed orders, or published AiRise courses. A suspended role can't be left (so a suspension can't be
  got round by leaving and re-joining).
- **A super administrator can remove one role** from anyone: Admin console → **Users**, then the **×** on that role.
  The account status doesn't change and the person is emailed (with the reason, if you give one). Product
  administrators can do the same for non-administrator roles in their own product. Administrator roles can only be
  removed by a super administrator, you can't remove your own roles here (use My account → Leave), and the last super
  administrator can't be removed. Every removal is in the Activity log.
- **Example (rehohub@outlook.com):** to keep it as administrator of the four products only, remove AiPay shopper,
  AiPay merchant, AiMove rider, GreenFed employee, AiRise trainer and AiRise employer with the ×. It stays the AiRise
  course owner for Rehohub's own courses.
- **Handing a product to its own administrator later:** Admin console → **Invitations**: invite the new person as
  that product's administrator. Once they've accepted, remove the old account's administrator role for that product
  with the ×.

## Updating a site that is already live: GreenFed catalogue owner, landing page, and Rehohub on the home screen (2 December 2026, 00:30 WAT)

1. phpMyAdmin → **SQL**: run `database/migrations-015-greenfed-catalogue.sql` (safe to run again). Items on sale
   stay exactly as they are.
2. Upload these **new** files and folder: `manifest.json`, `sw.js` and `offline.html` (all three in the site's main
   folder, next to `index.html`), `assets/js/rh-app.js`, and the folder `assets/img/app/` (the app icons).
3. Upload `api/lib/greenfed.php` and `assets/js/greenfed-app.js`.
4. Upload **every `.html` page** again (the main folder, `account/`, `products/`, `products/airise/`, `services/`
   and `services/rheti/`). Each page now links to the app icon and `rh-app.js`; `index.html` and
   `services/havibank.html` also lose the store buttons.
5. Make sure **rehohub@outlook.com** is a **GreenFed administrator**. To use another account as the catalogue owner,
   add `'greenfed' => ['catalogue_owner_email' => 'name@example.com'],` to the settings file.

**GreenFed's grocery catalogue belongs to rehohub@outlook.com**

- Signed in as rehohub@outlook.com, open **GreenFed → Prices and bank → Grocery items**. **Edit** changes an item
  (name, price, unit, discount, allergens, on sale or hidden) and **Add item** adds one; each change is **sent for
  approval**.
- A **super administrator** (not the owner) sees **Change waiting for approval** with exactly what changes
  (e.g. "Price: ₦7,000 → ₦7,500") and presses **Approve** or **Send back** (with a note emailed to the owner). Until
  then customers keep the current item, and a new item stays hidden and can't be ordered.
- Other GreenFed administrators can see the catalogue but can no longer change items. Meal plan prices, the bank
  account and the hub address are still set by GreenFed administrators on the same page.

**Landing page**

- The **NEW · AiPay, AiMove, AiRise & GreenFed are here** badge is gone.
- The **App Store** and **Google Play** buttons are gone from all four products (and the Havibank page); **Open the
  Web App** stays. The text now says the site can be added to the home screen instead of mentioning a mobile app.

**Rehohub on the home screen (works like an app)**

- After a few seconds on any page, phones show **Add Rehohub to your home screen**:
  - **Android** (Chrome, Samsung Internet, Edge), and Chrome or Edge on a computer: an **Add** button opens the
    phone's own install prompt.
  - **iPhone and iPad** (Safari): short instructions: tap **Share**, then **Add to Home Screen**. Apple doesn't allow
    a one-tap button.
  - **Not now** hides it for 14 days; it never shows once Rehohub is on the home screen.
- The home-screen icon is the Rehohub logo, and Rehohub opens full screen without the browser bar.
- **Tapping the icon opens the last page used on that phone** (e.g. the GreenFed grocery screen), as long as there is
  internet. Sign-in pages, one-time links and payment returns aren't remembered.
- Pages always load fresh from the internet. A page already opened still shows if the connection drops, and other
  pages show a friendly "You're offline" screen. Nothing from accounts or payments is ever stored on the phone.
- This needs **https** (Step 7), which the site already uses.

## Updating a site that is already live: sign-in for the phone apps (2 December 2026, 01:25 WAT)

No database change. Upload `api/lib/app_clients.php` (new), `api/lib/core.php`, `api/index.php`,
`assets/js/rh-auth.js` and `assets/js/airise.js`. Nothing changes for the website.

**How it works**

- The phone apps (repo **rehohub-apps**: Rehohub Suite, AiPay, AiMove, GreenFed, AiRise) use the same pages and the
  same API as the website. Apps can't use the website's sign-in cookie, so they carry the sign-in as a token, sent
  with every request. Signing out, changing the password or an administrator blocking the account ends it, as on
  the website.
- Only Rehohub's own apps can call the API this way (their app IDs, `com.rehohub.*`, and the apps' own addresses).
  Other websites still can't call it.
- An app stays signed in for 60 days of not being used (the website: 8 hours). App sign-ins are kept in
  `api/storage/app-sessions/`, which the server creates; `api/storage` is already blocked from the web.
- To allow another app address later (rarely needed), add `'app_origins' => ['https://example'],` to the settings
  file.

## Updating a site that is already live: security hardening (3 December 2026, 13:25 WAT)

No database change.

1. Upload the new files **`.htaccess`** and **`robots.txt`** into the site's main folder (next to `index.html`).
   In cPanel's File Manager, turn on **Settings → Show Hidden Files** to see `.htaccess` (if one is already there,
   keep a copy of it first, then replace it).
2. Upload `api/index.php`, `api/cron.php`, `api/lib/greenfed.php`, `assets/js/aipay-app.js`,
   `assets/js/aimove-app.js`, and **every `.html` page** again (each page now carries a security policy).
3. Delete these unused files from the server if they are there: `assets/media/greenfed/greenfed-intro-no-voice.mp4`,
   `assets/media/greenfed/greenfed-intro.jpg`, `assets/media/aimove/aimove-intro.jpg`,
   `assets/media/airise/airise-intro.jpg`, `assets/img/logo-icon.svg`, `assets/img/rheti/the-hack-poster.jpg`,
   `assets/img/rheti/founder-thinking.jpg`, `assets/img/rheti/the-hack-book.jpg`, `assets/img/rheti/applications.jpg`,
   `assets/img/greenfed/hero-box.jpg`, `assets/img/greenfed/brand-board.jpg` and `assets/img/greenfed/box-*.jpg`.
4. Then open `https://www.rehohub.com/DEPLOY.md` and `https://www.rehohub.com/assets/`: both should say
   **Forbidden**. `http://www.rehohub.com` should switch to `https://`.

**What changed**

- **Private files can't be opened from a browser:** notes and guides (`.md`), database files (`.sql`), backups and
  logs, hidden files (`.git`, `.env`, `.htaccess`) and the settings sample. Folders never list their files.
- **Always https:** plain `http://` addresses move to `https://`, and browsers are told to remember that for a year.
- **Security headers on every page:** no other site can frame Rehohub pages (protects against tricks that hide a
  page under a fake button); browsers don't guess file types; addresses aren't leaked to other sites; camera and
  location are only for Rehohub itself, and the microphone and payment features are off.
- **A security policy in every page:** pages only run scripts from Rehohub itself and Google Maps, and load fonts from
  Google Fonts. A script slipped in from anywhere else is blocked by the browser.
- **PHP warnings are never shown to visitors**, whatever the hosting's setting; they go to the error log.
- **A safety limit of 600 changes per person per 10 minutes** on top of each action's own limit (raise it with
  `'post_limit_per_10min'` in the settings file if a busy staff account ever hits it).
- **GreenFed:** posts in a private community can only be liked by its members.
- **Spreadsheet downloads** (AiPay sales, AiMove deliveries and wallet): text that people typed can't run as a
  formula in Excel.
- Search engines are asked not to list the account area, admin console and API (`robots.txt`); the account pages
  were already marked "don't index".
- `.gitignore` now refuses settings files, keys and backups, so they can't be committed by mistake.

**Do these in cPanel (once)**

1. **Settings file permissions:** File Manager → `rehohub-config.php` (above `public_html`) → Permissions → **600**
   (owner read and write only).
2. **Database user:** cPanel → MySQL Databases → the website's database user needs only **SELECT, INSERT, UPDATE,
   DELETE** (and **CREATE, ALTER, INDEX** only while running a migration). Give it a long random password.
   **Remote MySQL** should list no hosts.
3. **PHP:** Select PHP Version → **8.3** (or 8.2). In MultiPHP INI Editor, set `display_errors` to **Off**
   and `expose_php` to **Off**.
4. **SSL:** cPanel → SSL/TLS Status → make sure **AutoSSL** covers `rehohub.com` and `www.rehohub.com`.
5. **Keys:** the Flutterwave keys pasted in chat earlier were regenerated? If not, regenerate them in Flutterwave
   (Settings → API keys) and put the new ones in the settings file. Never paste keys in chats or emails.
6. **Google Maps key:** in Google Cloud → Credentials, restrict the browser key to **Maps JavaScript API** and
   **Places API**, and to the websites `https://www.rehohub.com/*` and `https://rehohub.com/*` (plus the app
   addresses from the rehohub-apps README). The server key should be restricted to the server's IP address.
7. **cPanel login:** turn on cPanel's two-factor authentication (Security → Two-Factor Authentication) and use a
   long password; whoever controls cPanel controls the site.

## Updating a site that is already live: GreenFed product pictures (4 December 2026, 21:30 WAT)

1. phpMyAdmin → **SQL**: run `database/migrations-016-greenfed-pictures.sql` (safe to run again).
2. Upload `api/lib/greenfed.php`, `api/index.php`, `assets/js/greenfed-app.js` and `assets/css/greenfed-app.css`.
3. Upload the site's main **`.htaccess`** again (File Manager → Settings → Show Hidden Files). It now tells browsers to
   check for a newer version of pages, scripts and styles on every visit, so changes show straight after an upload
   instead of an old saved copy.

**How it works**

- Signed in as the catalogue owner (rehohub@outlook.com), switch **Your roles** to **Administrator**, open
  **Prices and bank → Grocery items**, then **Edit** an item (or **Add item**). The new **Picture** field takes a
  photo from the phone or computer (JPG, PNG or WebP). It is shrunk on the device before it is sent, so even large
  phone photos upload quickly. **Remove picture** goes back to the category icon.
- The picture is part of the item change: a **super administrator** sees it in the list ("Picture: (new)" or
  "replaces the current one") and approves it with the rest. Customers see it only after approval.
- Customers see the photo on the grocery cards and in the cart. Items without a photo keep their category icon.
- Only the catalogue owner can add pictures. Files are checked to be real pictures (SVG and other files are
  refused), up to 1.5 MB after shrinking.

## Updating a site that is already live: GreenFed approvals in the Admin console (4 December 2026, 22:55 WAT)

No database change. Upload `api/lib/greenfed.php`, `api/index.php`, `assets/js/account.js`,
`assets/js/greenfed-app.js` and `account/admin.html`.

**How it works**

- Super administrators now have an **Approvals** tab in the Admin console, with the number waiting on it. It lists
  every change the GreenFed catalogue owner made to grocery items: what it is now and what it becomes (price,
  discount, name, unit, allergens, on sale, picture), who made it and when. **Approve** puts it live for customers;
  **Send back** asks for changes (the owner is emailed the note). A super administrator doesn't need a GreenFed
  role for this.
- A super administrator can't approve a change they made themselves; another super administrator must.
- Other GreenFed administrators still see the waiting changes in GreenFed (Prices and bank → Grocery items), with a
  note that a super administrator approves them in Admin console → Approvals. They can't approve them.
- The email to administrators about a new change now links straight to the Approvals tab.

## Updating a site that is already live: deleting GreenFed items (6 December 2026, 19:00 WAT)

No database change. Upload `api/lib/greenfed.php`, `assets/js/greenfed-app.js`, `assets/js/account.js` and
`account/admin.html`.

**How it works**

- The GreenFed catalogue owner (rehohub@outlook.com) now has a red **Delete** button next to each item in GreenFed →
  Prices and bank → Grocery items.
- Deleting an item customers already see is a change like any other: it shows as **Deletion waiting for approval**,
  customers keep seeing the item, and a super administrator approves it in Admin console → Approvals (the card says
  "Delete this item"). The owner can **Withdraw** the request until then, and a super administrator can **Send back**
  with a note. A super administrator can't approve their own request.
- Once approved, the item is removed from the shop, from customers' favourites, and its picture is removed if no other
  item uses it. Past orders keep their own copy of the item's name and price, so order history is not affected. A cart
  that still holds the item is told the item is no longer available.
- A new item that was never approved (customers never saw it) is deleted straight away.
- To take an item off sale for a while without deleting it, edit it and untick **On sale** instead.

## Updating a site that is already live: no limits for admins and sellers, clearer server errors (7 December 2026, 10:30 WAT)

No database change. Upload `api/index.php`, `api/lib/core.php` and `assets/js/rh-auth.js`. Upload `api/lib/greenfed.php`,
`assets/js/greenfed-app.js`, `assets/js/account.js` and `account/admin.html` too if you haven't yet (the item-delete
update above), so every server file is from the same version.

**How it works**

- **Administrators** (of any product) and **super administrators** are no longer held by any everyday limit: uploading
  pictures, adding and editing items, approving and sending back, and the overall "changes per 10 minutes" safety net.
- **AiPay sellers** are no longer held by the limits on uploading pictures and files, adding products, handling orders
  and the overall safety net.
- These limits still apply to everyone, admins included, because they protect accounts and money: signing in,
  registering, email checks, password reset and change, first setup, invitations, starting payments and payouts.
- Customers keep their limits.
- **"The server sent an unexpected response"** meant the server replied with something that wasn't a Rehohub answer.
  Rehohub's own limits never cause it; they say "Too many attempts. Please wait a few minutes". Now:
  - a server crash (out of memory or time, or a server file missing, duplicated or cut short during upload) replies with
    a plain explanation of what to do;
  - text with broken characters can no longer blank out a reply;
  - if the web host's firewall blocks a request (ModSecurity / Imunify360 on cPanel), the screen says so, with the error
    number to give the host;
  - any other case shows the error number, and the details are in cPanel > Errors.

**If the Approvals error comes back after uploading:** note the new message. "The web host blocked this request"
means asking your host to allow `www.rehohub.com/api` in its firewall. "Some of the website's server files are missing"
means uploading the whole `api` folder again.

## Updating a site that is already live: AiRise practice questions, reading text, no live sessions (7 December 2026, 16:30 WAT)

No database change. Upload `api/index.php`, `api/lib/airise.php`, `assets/js/airise-trainer.js`, `assets/js/airise-app.js`
and `products/airise/trainer.html`.

**How it works**

- In the course builder (Upload a course → Curriculum, and the Rehohub courses the owner edits), each lesson type now
  has its own content:
  - **Video**: upload a video or audio file.
  - **Document**: upload a PDF, slides or Word document.
  - **Reading**: type or paste the text into the box; no upload. A blank line starts a new paragraph. Learners see it
    on the lesson page.
  - **Practice activity**: write multiple-choice questions (four options, tick the right one), as many as needed.
  - **Live session** is gone: live classes are run from Cohorts. Lessons saved as Live session in older courses become
    Reading lessons.
- **Modules open in order.** A learner must pass every practice activity in a module before the lessons of the next
  module, and the course quiz, open. Locked lessons show a lock, and the page links to the practice to finish.
- A practice with questions is finished by answering them, not by ticking "Mark as complete". Learners need the
  course pass mark, see which answers were right, and can try again as often as they like. The correct answers are
  never sent to the learner's browser; the server marks them.
- A course can't be sent for review while a Reading lesson has no text or a practice question has no correct answer.
- Published courses keep working as they are. To add practice questions to one, edit it; as before, the edit goes
  for approval and learners keep the approved version until then.

## Updating a site that is already live: AiRise reading formatting (7 December 2026, 17:45 WAT)

Trainers can now format a Reading lesson: bold, italic, underline, headings, bulleted and numbered lists, quotes and tables (with buttons to add or remove rows and columns). Text pasted from Word or Google Docs keeps its bold, italics, lists and tables. Learners see the formatted page.

Upload these files (replace the old ones):

- `api/lib/airise.php`
- `assets/js/airise-trainer.js`
- `assets/js/airise-app.js`
- `assets/css/airise-app.css`

No database change.

How it works:

- In the curriculum step, a Reading lesson now has a toolbar above its text box. Select text and press B, I or U. Use H/h for headings, • List or 1. List for lists, and ▦ Table to add a table. Inside a table, + Row / + Col add a row or column and − Row / − Col remove one.
- Only safe formatting is kept: paragraphs, bold, italics, underline, headings, lists, quotes, lines and tables. Scripts, images, links, colours and other styles are removed twice: once in the browser and again on the server before saving. Learners' pages clean it a third time before showing it.
- A plain-text copy is saved with each lesson. Reading lessons written before this update still show as before, and they open in the editor as ordinary paragraphs.

## Updating a site that is already live: AiRise lesson pages by type, course covers for learners (7 December 2026, 18:10 WAT)

Each lesson page now looks like its type. Rehohub's own courses show their uploaded cover to learners, and the course overview shows once instead of on every lesson.

Upload these files (replace the old ones):

- `assets/js/airise-app.js`
- `assets/js/airise-hub.js`
- `assets/css/airise-app.css`

No database change.

How it works:

- **Video (and audio):** the player is on top, with Previous / Mark as complete / Next under it.
- **Reading:** no player. The text comes first, and the buttons sit under it, so learners mark it complete after reading.
- **Document:** no player. The file is shown with its name, size and an Open button, then the buttons.
- **Practice activity:** just the questions. Passing finishes it.
- **Course quiz:** just the quiz.
- The course overview (About this course, You'll leave able to, Modules, Taught by, Learners also take) shows only on the first lesson of a course. Outcomes typed one per line keep their lines.
- A cover uploaded for one of Rehohub's own courses (for example Workplace Adaptability) now shows on the learner's course cards (dashboard, My courses, related courses). The card's own "Course 1" badge and model letters are left off when a cover is shown, because the cover already carries them. As before, learners see the edited course, its cover included, only once a super administrator has approved it.

## Updating a site that is already live: ratings and reviews across the products (10 December 2026, 03:40 WAT)

AiPay stores, AiRise courses, classes and trainers can now be rated and reviewed. AiMove rider ratings and GreenFed
reviews, which already existed, are fixed and now reach the people who need to see them.

1. **Database first.** In cPanel → **phpMyAdmin** → your database → **SQL**, paste everything from
   `database/migrations-017-reviews.sql` and press **Go**. It adds one table (`reviews`) and is safe to run again.
2. Upload these files (new ones and replacements):

- `api/index.php`
- `api/lib/reviews.php` (new)
- `api/lib/aimove.php`, `api/lib/aimove_partner.php`, `api/lib/aipay.php`, `api/lib/airise_hub.php`, `api/lib/greenfed.php`
- `assets/js/rh-reviews.js` (new)
- `assets/js/aipay-app.js`, `assets/js/aimove-app.js`, `assets/js/greenfed-app.js`
- `assets/js/airise-app.js`, `assets/js/airise-hub.js`, `assets/js/airise-trainer.js`
- `products/aipay.html`, `products/airise/courses.html`, `products/airise/classes.html`, `products/airise/learn.html`, `products/airise/trainer.html`

Who can rate what (the server checks every time):

| What is rated | Who can rate it | Where |
| --- | --- | --- |
| AiPay store | A buyer once an order from that store is **delivered** | The store's page (Store reviews), and "Rate this store" on a delivered order. The rating also shows on product details |
| AiRise course | A learner who has finished at least one lesson | Every lesson page of the course, and on the course cards |
| AiRise class | A member of the class | My classes → "Rate this class" |
| AiRise trainer | A learner in one of their classes, or who has started one of their courses | My classes → "Rate (trainer)", and "Taught by" on the trainer's course |
| AiMove rider | The customer, once per delivered delivery (unchanged) | The tracking page. AiPay and GreenFed orders delivered by AiMove now show "Rate your rider in AiMove" |
| GreenFed meal plan and order stages | The customer (unchanged) | The order page |

- One review per person for each store, course, class or trainer. Rating again updates it, and people can delete
  their own review. Reviewers are shown by first name and initial only.
- Nobody can rate their own store, course, class or themselves.
- **Store owners** see their reviews on the AiPay dashboard (Customer Reviews) and can post one public reply to
  each. **Trainers** see theirs in the Trainer studio → **Reviews**, and can reply the same way. Both get a
  notification for each new rating.
- **Moderation:** a super administrator, or an administrator of that product, sees "Hide (breaks the rules)" under
  each review. A hidden review stops counting towards the average and is hidden from everyone except its author
  and administrators. Every hide and show is written to the activity log.
- **AiMove:** a rider nobody has rated yet now shows "New rider" instead of a made-up 5.0. Ratings show how many
  they are based on, and riders now see their customers' stars and notes under Earnings → "What customers said".
- **GreenFed:** administrators have a new **Reviews** page (and a "Plan rating" figure on the overview) with plan
  reviews and the average stars for each stage (gathering, quality check, packaging, on the way, delivered).

## Updating a site that is already live: AiPay commission is now 3% (26 December 2026)

AiPay now keeps **3%** of the price of the goods on online sales (it was 5%).

1. **Settings.** In your private settings file (`rehohub-config.php` or `api/config.php`), inside the
   `'flutterwave' => [ ... ]` block, set (or add) this line:

   ```php
   'commission_percent' => 3,
   ```

   This is what Flutterwave uses to split each payment, so it is the step that actually changes the money.
2. **Upload** (replace) these files:
   - `terms.html` (the terms now say 3%)
   - `api/lib/flutterwave.php` (if the line above is missing, it now uses 3%)
3. **Check it.** Place a small test order with online payment. In the Flutterwave dashboard, the
   transaction's split should show 3% kept by Rehohub and the rest going to the seller's subaccount.

Orders paid before the change keep the commission they were charged.

## Updating a site that is already live: up to 5 photos per AiPay product (18 December 2026)

Sellers can now add **1 to 5 photos** to each product (at least one is required). The first photo is the main
one, shown in the store, cart, orders and receipts; sellers can change it with **Make main**. Buyers see all the
photos on the product page and tap the small ones to see them large. Products saved before keep their one photo.

1. **Database first.** In cPanel → **phpMyAdmin** → your database → **SQL**, paste everything from
   `database/migrations-020-aipay-product-photos.sql` and press **Go**. It adds one column and is safe to run again.
2. Upload these files (replacements):

- `api/lib/aipay.php`
- `assets/js/aipay-app.js`, `assets/css/aipay-app.css`

3. **Check it.** Open one of your products (**Products** → tap the product), add a second photo, press **Save**,
   then open the product in the store: the small photos appear under the big one.

Products that have no photo yet stay in the store, but the seller must add one the next time they edit them.

## Updating a site that is already live: short AiPay store links (18 December 2026)

Each AiPay store now has a short link, **www.rehohub.com/aipay/<handle>** (for example
`www.rehohub.com/aipay/funmis-closet`), made from its business name. Sellers can change it on their profile;
old links keep working.

1. **Database first.** In cPanel → **phpMyAdmin** → your database → **SQL**, paste everything from
   `database/migrations-019-aipay-store-links.sql` and press **Go**. It adds one column and one small table and
   is safe to run again. Existing stores get their link automatically the next time the store is opened.
2. Upload these files (new ones and replacements):

- `aipay/index.php` and `aipay/.htaccess` (new folder `aipay` at the top of the site, next to `products`).
  `.htaccess` starts with a dot, so turn on **Settings → Show Hidden Files** in cPanel's File Manager to see it.
- `api/lib/aipay.php`
- `assets/js/aipay-app.js`, `assets/css/aipay-app.css`

3. **Check it.** Open your own store's link (shown under the AiPay logo in your seller menu), e.g.
   `https://www.rehohub.com/aipay/your-store`. It should open your store. Paste it into a WhatsApp chat to see
   the preview with your store's name and logo (WhatsApp may take a few minutes to show a new preview).
   If the link shows "Not Found", the `aipay/.htaccess` file is missing.
4. The phone apps pick this up at their next update (`npm run sync` in the apps project).

## Updating a site that is already live: email flows (14 December 2026, 11:05 WAT)

Each role now gets a short series of automatic emails from no-reply@rehohub.com: a welcome listing what they can
do, a "where to find help" email two days later, and a reminder if they haven't taken the first step (no order, no
product, never gone online...). Applicants get "we've received your application" and, if refused, the reason. There
are also review requests the day after a delivery, a "your account opens our other products" email on day 14, a
"we've saved your place" email after 30 days without signing in, and a one-off launch announcement. The wording
follows the "Rehohub email flows" Word document. **Nothing is sent until you switch it on (step 3).**

1. **Database first.** In cPanel → **phpMyAdmin** → your database → **SQL**, paste everything from
   `database/migrations-018-email-flows.sql` and press **Go**. It adds three small tables and is safe to run again.
2. Upload these files (new ones and replacements):

- `api/index.php`, `api/cron.php`, `api/lib/core.php`
- `api/lib/email_flows.php` (new)
- `account/unsubscribe.html` (new), `assets/js/account.js`

3. **Switch it on** when you are ready. In your private settings file (`rehohub-config.php` or `api/config.php`),
   add this block (it is also in `api/config.sample.php`) and change the values:

```php
'email_flows' => [
    'enabled'       => true,
    'since'         => '',            // '' = only people who join or are approved from now on
    'launch_date'   => '',            // e.g. '2027-01-15' sends the launch email that morning; '' = none
    'youtube_url'   => 'https://www.youtube.com/channel/UC-sp0NujdzNiHIyOzLm7DtA', // Rehohub's channel; '' = leave the line out
    'support_email' => 'info@rehohub.com',
    'support_phone' => '+234 805 651 6548',
    'max_per_run'   => 100,
],
```

   If you leave `youtube_url` out, Rehohub's channel is used. You can set `launch_date` later; the change takes effect on the next run. Optional: add
   `'reply_to' => 'info@rehohub.com'` inside the `'mail'` block if you would rather replies reach a real inbox
   instead of the no-reply mailbox (see the Word document, "Setting up no-reply and the autoresponder").
4. The emails go out from the **hourly cron job** you already have (`php .../api/cron.php`). The welcome,
   application-received and decision emails are also sent straight away when someone confirms their email, applies,
   or is approved or refused.

How it behaves:

- Each email goes to each person once (the `email_flow_log` table records it). Switching on never mails your
  existing users, except the launch email, which goes once to everyone who joined before the launch date.
- Reminders are checked when due: if the person has already done the thing, the reminder is skipped.
  An email more than 7 days overdue is skipped rather than sent late.
- When an administrator approves or refuses an application, the person gets the fuller welcome / decision email
  instead of the old one-line "Update on your Rehohub account" (suspensions and reinstatements still use the old one).
- Tips, reminders, the come-back, cross-sell and launch emails carry an **Unsubscribe** link
  (`account/unsubscribe.html`) and a List-Unsubscribe header. Account emails (welcome, help, applications,
  review requests) are always sent.
- At most `max_per_run` emails go per hourly run; the rest wait for the next hour. Most shared hosts allow a few
  hundred emails an hour, so check your plan's limit in cPanel before raising it.
- To stop everything at once, set `'enabled' => false`.

## Updating a site that is already live: Havibank, RehoDez and the AiPay logo (14 December 2026, 11:05 WAT)

Website pages and pictures only: no database or settings changes. Upload these files (new ones and replacements):

- `services/havibank.html` (AiPay's real features instead of placeholder figures)
- `services/rehodez.html`, `index.html` (RehoDez as a branding, marketing and social media studio, with a portfolio)
- `assets/img/rehodez/site-rehohub.jpg`, `assets/img/rehodez/site-rheti.jpg` (new)
- The video poster pictures used by the RehoDez portfolio (new):
  `assets/media/aimove/aimove-intro.jpg`, `assets/media/aimove/aimove-customer-tour.jpg`,
  `assets/media/airise/airise-intro.jpg`, `assets/media/airise/airise-learner-tour.jpg`,
  `assets/media/greenfed/greenfed-intro.jpg`, `assets/media/greenfed/greenfed-tour.jpg`,
  `assets/media/rehohub/rehohub-signup-guide.jpg`, `assets/media/rehohub/rehohub-add-services-guide.jpg`
  (and the matching `.mp4` videos in the same folders, if they are not on the server yet)
- `assets/img/aipay/logo.png`, `logo-white.png`, `mark.png`, `mark-1024.png` (new: the AiPay logo files)

## Going live with Flutterwave (the staff-only live test)

Do this once both sections above are on your site. Flutterwave's agreement asks for a 1–2 week live test with your
own staff before the public uses it.

**1. Switch Flutterwave to live (dashboard, top switch "Live mode")**

1. **Settings → API keys:** copy the **live** secret key (it starts `FLWSECK-`, without `TEST`).
2. **Settings → Webhooks** (the live settings are separate from the test ones): URL
   `https://www.rehohub.com/api/pay/webhook`, a **new** secret hash (make up a long random phrase), and tick
   successful charges and transfers.
3. **Settings → Whitelisted IP addresses:** add your server's IP address (cPanel home page → Shared IP Address).
4. **Settlement:** check the bank account Rehohub's money settles into, and keep some money in your Flutterwave
   balance for rider payouts.
5. Make sure **transfers (payouts)** are enabled on your live account.

**2. Put the live keys in your settings file**

In `rehohub-config.php`, in the `'flutterwave'` section, replace `secret_key` with the live key and `webhook_hash` with
the new phrase. Save. (Tip: for the test, you can lower `'recruit_pack_price'` in the `'airise'` section to, say,
`200`, then put it back.)

**3. Check the cron jobs** (cPanel → Cron Jobs): the hourly `api/cron.php` and the daily `api/cron.php payouts`.

**4. The staff test (small real amounts, staff accounts only)**

| #   | Test                                                                                                               | What should happen                                                                                                                                                                     |
| --- | ------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | A staff member opens an AiPay store with **their own real bank account**; an admin approves it.                    | No warning to the seller; the store appears in Flutterwave → **Subaccounts**.                                                                                                          |
| 2   | Another staff member buys a NGN 200–500 product with **Pay online** (card).                                        | "Payment received", the order is "processing", the seller is told. In Flutterwave → Transactions you see the split. **Next business day** the seller's share arrives in their account. |
| 3   | Open that payment in Flutterwave and check whose share the fee came from.                                          | If it came from the **seller's** share, add `'split_fee_from' => 'subaccount',` to the settings so sellers aren't charged twice.                                                       |
| 4   | Pay with **bank transfer** and with **USSD** on Flutterwave's page (small amounts).                                | Both confirm automatically (transfer can take a few minutes; the hourly job catches it if the page was closed).                                                                        |
| 5   | AiMove: top up NGN 500 online; pay an AiMove delivery fare online.                                                 | Wallet goes up by NGN 500; the delivery is paid and a rider is sent.                                                                                                                   |
| 6   | GreenFed: save the real GreenFed bank details (GreenFed → Prices and bank), then pay a small order online.         | The save says "Online GreenFed payments go to this account"; the money settles to GreenFed's account.                                                                                  |
| 7   | AiRise: a staff employer buys a recruiting pack online (with the lowered test price) and contacts a staff learner. | "10 candidates left", then 9; the learner gets the email.                                                                                                                              |
| 7b  | A staff trainer adds a payout account (Payouts tab), publishes a NGN 500 paid course; a staff learner buys it.     | The course opens for the learner; the trainer's 85% (NGN 425) arrives in their account the next working day.                                                                           |
| 8   | A staff rider with earnings: run the daily job (or wait for 5 pm).                                                 | The money arrives in the rider's bank; their earnings go to zero; AiMove → Money shows it paid.                                                                                        |
| 9   | Refund one of the test payments in Flutterwave (Transactions → the payment → Refund).                              | You've practised refunds (each costs $3.50).                                                                                                                                           |
| 10  | Flutterwave → Settings → Webhooks → logs.                                                                          | Every webhook got a 200 reply.                                                                                                                                                         |

**5. Go live:** once Flutterwave has approved the marketplace and wallet (your pre-approval email) and you're happy with
the test, sign Flutterwave's **Go-Live** document, restore any test prices, and announce Pay online to customers.

## Invitations and approvals

**Approvals** (Admin console → Applications) are for people who **sign up themselves** for a role that needs
checking: sellers, riders, GreenFed staff, AiRise trainers and employers. **Invitations** are still needed
for **administrators**, because nobody can sign up as an administrator (that would be a security hole). You
can also invite a person straight into any role to skip their application.

Send the invitation to the person's own email and let them open it there. If you click it yourself while
signed in as the administrator, the page now explains this and offers "Sign out and continue as …".

## Google Maps for AiMove (optional, recommended)

Without keys, AiMove estimates distances from the addresses and shows an illustrated map. With
Google Maps keys, addresses suggest themselves as people type, prices use the real road
distance, and customers and operations follow the rider live on a map.

1. Go to **console.cloud.google.com** and sign in with the Google account Rehohub uses.
   Create a project called _Rehohub_.
2. **Billing**: link a billing account. Google Maps needs one, but each Maps service includes a
   free monthly allowance; check Google's current pricing page. Then open **Billing → Budgets &
   alerts** and set a monthly budget (for example ₦20,000) so you get an email before costs grow.
3. **APIs & Services → Library**: turn on **Maps JavaScript API**, **Places API (New)** and
   **Routes API**.
4. **APIs & Services → Credentials → Create credentials → API key**. Make two keys:
   - **Browser key**: under _Application restrictions_ choose **Websites** and add
     `https://www.rehohub.com/*` and `https://rehohub.com/*`. Under _API restrictions_
     allow only **Maps JavaScript API** and **Places API (New)**.
   - **Server key**: under _Application restrictions_ choose **IP addresses** and add your
     hosting server's IP (cPanel home page → right-hand column → _Shared IP Address_). Under
     _API restrictions_ allow only **Routes API**.
5. Open your private settings file (`rehohub-config.php`, above `public_html`) and add:

   ```php
   'google_maps' => [
       'server_key'  => 'PASTE-THE-SERVER-KEY',
       'browser_key' => 'PASTE-THE-BROWSER-KEY',
   ],
   ```

   (Put it before the last `];`, like the other settings. `api/config.sample.php` shows where.)

6. Open AiMove → **Send a package** and start typing an address: suggestions should appear.

If a key is wrong, AiMove quietly goes back to estimated distances and the illustrated map, so
nothing breaks. Riders share their location only while they are online in AiMove, only if they
allow it in their browser and in **Profile → Notification settings**, and it stops when they go
offline.

---

## Who can do what

| Person                                                                          | How they get access                                                                       | What they can see and do                                              |
| ------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- | --------------------------------------------------------------------- |
| Customer (shopper, sender, GreenFed customer, AiRise learner, AiPay influencer) | Signs up → confirms email → **approved automatically**                                    | Their own account and the customer side of each product they joined   |
| Rider, merchant, GreenFed employee, AiRise trainer                              | Signs up or adds the role in My account → confirms email → **waits for an administrator** | Nothing on that side until approved; then only that side              |
| Product administrator (e.g. GreenFed admin)                                     | **Invitation only**, sent by a super administrator                                        | Applications, invitations and approvals **for that product only**     |
| Super administrator                                                             | The one-time setup (you), then **invitation only**                                        | Everything: all applications, all users, account status, activity log |

- Account status (Admin console → **Users**): **active, warning, suspended, banned, deactivated**.
  Suspending, banning or deactivating signs the person out **everywhere immediately**.
- Nobody can approve their own application or change their own status, and the last super
  administrator can't be suspended or blocked.
- Every sign-up, sign-in, failed sign-in, approval, rejection, status change and invitation is
  recorded in **Admin console → Activity log**, with who did it and from which IP address.

## Security, and no hidden access

- There is **no back door**: no master password, no hidden page, no built-in account and no
  access for Claude or anyone else. The only ways to become an administrator are the one-time
  setup (which needs the phrase only you put in your private file, and closes for good once an
  administrator exists) and an invitation from an existing super administrator, both of which
  are written to the activity log. You can check this yourself: all routes are listed at the top
  of `api/index.php`.
- Google and Facebook sign-in use the standard OAuth "authorization code" flow done on the server: the
  secret keys never reach the browser, each sign-in carries a one-time check tied to the visitor's session,
  and accounts are matched by email only when Google confirms the address.
- Application documents are stored outside the web folder (or in a blocked folder), are opened only by
  their owner and that product's administrators, and every administrator view is logged.
- Passwords are stored only as secure hashes (PHP `password_hash`). Email, reset and invitation
  links are single-use, expire, and only their fingerprint (SHA-256) is stored.
- Five wrong passwords lock an account for 15 minutes; sign-up, sign-in and reset are rate-limited.
- Sessions use secure, HttpOnly cookies; every change needs a per-session security token (CSRF).
- Every database query uses prepared statements; application details are checked against a fixed
  list of allowed fields.
- The browser pages only show or hide screens. **The server decides** what each person may do, so
  changing the page code in a browser does not give anyone more access.

## What is still front-end only (next phases)

- **Online payments** are built (Flutterwave). They switch on when the Flutterwave keys are in the settings
  file; until then payments are by bank transfer.
- **Backups**: turn on cPanel → **Backup** (or JetBackup) so the database is backed up daily.

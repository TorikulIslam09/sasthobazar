# SasthoBazar – go live at https://sasthobazar.com

This is the step-by-step plan for putting **this** shop (with your products, pages, banners and settings) on the internet with cPanel hosting. Allow about **2 hours**. Do the steps in order.

> More detail for every hosting type: `docs/DEPLOYMENT.md`. Day-to-day use: `docs/USER-MANUAL.md`.

---

## Part A – on your computer (before uploading)

### A1. Clean the local shop (one time)
Open the local admin (`http://localhost/shasthobazar/admin`) and do the following:

1. **Remove demo data.** Open a command prompt in `C:\xampp\htdocs\shasthobazar` and run
   `C:\xampp\php\php.exe database\demo.php --remove`.
   This removes only what the demo added: 38 demo products, demo brands and demo reviews.
2. **Test orders.** The 3 orders in Admin → অর্ডার were tests. Cancel them (Order → Cancel) so stock and reports start clean.
3. **Publish your real products.** Go to Admin → পণ্য → tab **খসড়া (Draft)**.
   - Choose "১০০ per page", tick the page and pick **সক্রিয় করুন (Set active)**.
   - Publish products only when they have a price, a category and preferably a picture.
4. **Shop information.** Admin → সেটিংস → সাধারণ:
   - Real hotline (it currently shows the placeholder `09600000000`).
   - Shop email, address, **logo** and **favicon**.
   - Facebook page link and WhatsApp number.
5. **Your own admin account.** Admin → top-right menu → প্রোফাইল (Profile):
   - Put your **real email**. Type your current password below it to confirm. New-order emails and password reset use it.
   - Set a **new long password**.
6. Open **Admin → সেটিংস → লাইভ চেকলিস্ট (Go-live check)**. The "Shop information" and "Products & content" groups should now be green. The server items turn green on the live site.

### A2. Build the live package
Open a command prompt in the project folder:
```
C:\xampp\php\php.exe deploy\build-release.php
```
It creates a folder on your **Desktop** (the one you see – with OneDrive that is `C:\Users\YOU\OneDrive\Desktop`) called `sasthobazar-live-YYYYMMDD-HHMM` with:

| File | What it is |
|---|---|
| `sasthobazar-site.zip` | The website. It is already production-ready:<br>• debug off<br>• `https://sasthobazar.com` set<br>• HTTPS forced<br>• secure cookies<br>• no installer, logs, test files or local password |
| `sasthobazar-database.sql.gz` | A copy of your shop database. **Keep it private** – it contains customer data. |
| `database.php` | The database settings to fill in on the server |
| `GO-LIVE-STEPS.txt` | A short version of Part B |

The builder never changes your local project. It was tested: the database copy was imported into an empty database and every table matched.

---

## Part B – on cPanel (sasthobazar.com)

### B1. Domain and PHP
1. The domain `sasthobazar.com` must point to the hosting.
   - Use the nameservers the host gave you, set at the domain registrar.
   - The change can take up to 24 hours.
2. **cPanel → MultiPHP Manager** → choose **PHP 8.2** for sasthobazar.com.
3. **cPanel → Select PHP Version → Extensions**: tick pdo_mysql, mbstring, fileinfo, curl, openssl, zip, gd, intl and opcache.
4. **cPanel → MultiPHP INI Editor** → sasthobazar.com:

   | Setting | Value |
   |---|---|
   | `display_errors` | Off |
   | `upload_max_filesize` | 20M |
   | `post_max_size` | 25M |
   | `memory_limit` | 256M |
   | `max_execution_time` | 120 |

### B2. Database
1. **cPanel → MySQL® Databases**:
   - create a database (e.g. `cpuser_sasthobazar`);
   - create a user (e.g. `cpuser_sbuser`) with a **strong password** (use the generator and save it);
   - under *Add User To Database*, choose both and tick **ALL PRIVILEGES**.
2. **cPanel → phpMyAdmin** → click the new database on the left → **Import** → choose `sasthobazar-database.sql.gz` → **Go**. Wait for "Import has been successfully finished".
   - If the file is too large for phpMyAdmin, ask the host to import it, or use *Terminal*:
     `gunzip < sasthobazar-database.sql.gz | mysql -u cpuser_sbuser -p cpuser_sasthobazar`

### B3. Website files
1. **cPanel → File Manager** → `public_html` → delete the host's default page (`index.html` / `default.html`) if there is one.
2. **Upload** `sasthobazar-site.zip` → right-click → **Extract** into `public_html`.
   - The folders `app, admin, config, core, public, storage …` must be directly inside `public_html`, not in a sub-folder.
   - Then delete the zip.
3. Open `database.php` (from the Desktop folder) in Notepad, fill in the database name, user and password from B2, and upload it to `public_html/config/`. Right-click → **Change Permissions** → `600`.
4. Permissions: folders 755, files 644. These are the cPanel defaults, so usually nothing to do. `storage/` and `public/uploads/` must be writable; on cPanel 755 is enough.

### B4. HTTPS (padlock)
1. **cPanel → SSL/TLS Status** → tick sasthobazar.com and www.sasthobazar.com → **Run AutoSSL**.
2. Open `https://sasthobazar.com`. You should see the shop with a padlock, and `http://` should jump to `https://` by itself.
   - If you get a redirect loop, the host uses a proxy such as Cloudflare. Set `'trust_proxy' => true` in `config/config.php`.

### B5. Database update and cron
1. **cPanel → Terminal**, if your plan has it:
   ```
   cd ~/public_html && php database/migrate.php
   ```
   It prints "Nothing to migrate" or applies only the missing updates. No Terminal? Skip it – the package and the database copy come from the same version.
2. **cPanel → Cron Jobs** → *Common settings: Once Per Five Minutes* → command:
   ```
   /usr/local/bin/php /home/CPANELUSER/public_html/cron/cron.php >> /home/CPANELUSER/public_html/storage/logs/cron.log 2>&1
   ```
   - Replace `CPANELUSER` with your cPanel user name, which is shown in the right column of the cPanel home.
   - If the cron log says the PHP version is wrong, use `/opt/cpanel/ea-php82/root/usr/bin/php` instead of `/usr/local/bin/php`.
   - Cron sends the emails and SMS, makes the daily backup, updates courier status and releases seller earnings.

### B6. Email (so customers really get emails)
1. **Hostinger hPanel → Emails → Email Accounts** → create `no-reply@sasthobazar.com` with a strong password.
   (On cPanel hosting: cPanel → Email Accounts, and use host `mail.sasthobazar.com`.)
2. In the shop: **Admin → সেটিংস → ইমেইল** (the same values work on the local XAMPP site too):

   | Field | Value |
   |---|---|
   | Driver | SMTP |
   | Host | `smtp.hostinger.com` |
   | Port | 465 |
   | Encryption | SSL |
   | User | `no-reply@sasthobazar.com` (with its password) |
   | From | `no-reply@sasthobazar.com`, name "স্বাস্থ্যবাজার" |

   Then tick **Enabled** → **Save** → **Send test**. If 465 is blocked, use port 587 with TLS.
3. **hPanel → Emails → (your domain) → DNS / deliverability**: SPF, DKIM and DMARC must show as connected
   (automatic when the domain uses Hostinger's nameservers). Without them, Gmail may put your emails in spam.
4. Check the texts in **Admin → সেটিংস → ইমেইল টেমপ্লেট**: the welcome, order and vendor emails.

### B7. Courier (Pathao live)
1. Admin → **ডেলিভারি → কুরিয়ার → Pathao**:
   - Use the **live** API base, client id and client secret.
   - Enter the **merchant password** and **Store ID** (Pathao merchant panel → Stores).
   - Set the default city and zone, then save.
2. On the courier page, turn **Mock mode (test mode) OFF**. Only then are real parcels booked.
3. Copy the webhook URL shown on that page into the Pathao merchant panel → Developer → Webhook.

### B8. SMS (recommended)
1. Buy SMS from a Bangladeshi provider (e.g. SSL Wireless, BulkSMSBD, MiM SMS) and ask for the **HTTP API link**, your API key and your sender ID.
2. Admin → **সেটিংস → SMS** → paste the API link with placeholders, for example
   `https://api.provider.com/send?api_key={api_key}&senderid={sender}&number={to}&message={message}`
   → fill in the API key and sender ID → **Enabled** → **Send test** to your phone.

### B9. SEO and tracking (Admin → সেটিংস → SEO, ট্র্যাকিং ও কোড)
Paste each ID once. The shop adds the code to every page and sends the shop events (product view, add to cart, checkout, purchase) to every tracker you switch on. It also allows those services in the browser's security rules automatically.

| Service | Where to get it | Paste into |
|---|---|---|
| **Google Search Console** | search.google.com/search-console → Add property → *URL prefix* `https://sasthobazar.com` → *HTML tag* | "Google Search Console". The whole `<meta …>` tag is fine. Then click **Verify** in Search Console, and under **Sitemaps** submit `https://sasthobazar.com/sitemap.xml`. |
| **Google Tag Manager** | tagmanager.google.com → create a container (Web) | "Google Tag Manager ID" (`GTM-XXXXXXX`). In GTM add a GA4 tag and publish. |
| **Google Analytics 4** | analytics.google.com → Admin → Data streams → Measurement ID | Only if you do **not** use Tag Manager for GA4 (`G-XXXXXXXXXX`), otherwise leave it empty. Using both counts every visit twice. |
| **Facebook (Meta) Pixel** | business.facebook.com → Events Manager → Connect data → Web → Pixel | "Facebook Pixel ID" (digits only). Check it with Events Manager → *Test events*. |
| **Facebook domain verification** | Business settings → Brand safety → Domains → Add `sasthobazar.com` → Meta-tag | "Facebook domain verification", then Verify. Needed for Pixel ads with iOS users. |
| **Bing** | bing.com/webmasters → import from Search Console | Nothing, or the meta code |

**Custom code** on the same page (super admin only):
- **Header**, **body start** and **footer** HTML/JS, for chat widgets, TikTok pixel or Hotjar.
- **Custom CSS**.
- **Extra allowed domains**, for scripts that load more files from other servers.

PHP cannot be added there on purpose (security).

**Fonts** are on the same page: a Bangla font plus an English font. English letters automatically use the English font (default **Inter**) and Bangla letters the Bangla font (default **Hind Siliguri**).

### B10. Final check
1. **Admin → সেটিংস → লাইভ চেকলিস্ট (Go-live check)** – every item should be green. Yellow items are recommendations.
2. Place **one real order** with cash on delivery, using your own phone and email:
   - you get the order email or SMS;
   - the admin gets the new-order email;
   - the 🚚 button on the order books a Pathao parcel.

   Then cancel the order and the parcel.
3. **Google:** a few days later, Search Console → Sitemaps should show `sitemap.xml` as *Success*, and Facebook Events Manager → *Test events* should show PageView, ViewContent, AddToCart and Purchase from your test order.
4. Delete the Desktop folder `sasthobazar-live-…` or keep it somewhere safe – the database copy contains customer data.

---

## After launch – every day / week

| When | What |
|---|---|
| Every day | Admin → অর্ডার → **নতুন অর্ডার (New)** tab: confirm and send to courier (🚚). Prescriptions waiting for review. |
| Every day | Dashboard: low stock, failed messages. |
| Every week | Admin → সেটিংস → ব্যাকআপ → download the latest backup to your computer (the server keeps 14). |
| Every week | Admin → সেটিংস → লাইভ চেকলিস্ট: everything still green (cron running, backups recent). |
| Each update | Upload only the changed files (Claude lists them each time), then run `php database/migrate.php` if a migration was added. |

## If something goes wrong

| Problem | Fix |
|---|---|
| White page / "500 error" | cPanel → File Manager → `storage/logs/php-error.log` (last lines). Usually a wrong `config/database.php`. |
| "Database connection failed" | Check the name, user and password in `config/database.php`, and that the user was added to the database with ALL PRIVILEGES. |
| Pictures do not upload | `public/uploads` must be writable (755). PHP `upload_max_filesize` must be at least 20M. |
| Emails not arriving | Admin → SMS ও ইমেইল লগ shows each email's status. Re-check SMTP and Email Deliverability. |
| Orders not booked with Pathao | Mock mode is on, or the Pathao password or Store ID is missing (the Go-live check shows it). |
| Need to undo | Admin → সেটিংস → ব্যাকআপ → restore yesterday's backup. |

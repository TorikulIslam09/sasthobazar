# স্বাস্থ্যবাজার (SasthoBazar) – User Manual

For the shop owner, staff (order, pharmacist, support) and sellers.
Website: **https://sasthobazar.com** · Admin: **https://sasthobazar.com/admin** · Seller panel: **https://sasthobazar.com/vendor-panel**

Menu names are written as they appear on screen. The admin is in Bangla, and you can switch to **English** with the button at the top right.

---

## 1. Getting started

### 1.1 Logging in
- Open `sasthobazar.com/admin` and log in with your email (or mobile number) and password.
- After **5 wrong passwords** the account is locked for 15 minutes. This protects the shop.
- Forgot your password? Ask the super admin to set a new one (সিস্টেম → কর্মী).

### 1.2 The screen
- **Left menu:** every part of the shop, grouped (ক্যাটালগ, বিক্রয়, ভেন্ডর …). The search box at the top of the menu finds a page quickly.
- **🔔 Bell (top right):** new orders, prescriptions, low stock, new sellers, contact messages. A red number means unread.
- **🏪 Shop icon:** opens the shop in a new tab.
- **Profile (your name):**
  - change your name, phone and **email** (type your current password to confirm);
  - change your language and **password**.
- Each staff member sees only what their **role** allows (section 12).

### 1.3 Dashboard (ড্যাশবোর্ড)
Today's and this month's sales, orders waiting, low stock, expiring medicine and the latest orders. Click any card to open that list.

---

## 2. Orders – the daily work (বিক্রয় → অর্ডার)

### 2.1 The tabs
| Tab | Meaning |
|---|---|
| 🔔 **নতুন অর্ডার** (New) | Just placed, or waiting for prescription check. **Start here every morning.** The number is red when there are new ones. |
| ⚙ **প্রসেসিং** (Processing) | Confirmed / being prepared / packed |
| 🚚 **ডেলিভারিতে** (On delivery) | With the courier |
| ✔ **সম্পন্ন** (Completed) | Delivered |
| ✖ **বাতিল / ফেরত** | Cancelled, returned, failed |

Small sub-tabs under a tab narrow it down to one status. Search by order number, phone, name or bKash TrxID. Filter by payment method, payment status, date or Rx.

### 2.2 Handling a new order
1. Open the order (👁).
   - Check the products, the address and the **customer note**.
   - For **Rx** orders, check the prescription first (section 3).
2. Call the customer if anything is unclear.
3. **Send to courier:** click the green **🚚** button in the list. The order is confirmed and a **Pathao** parcel is created in one step. The tracking number appears under the status.
   - Or open the order and change the status yourself: **কনফার্মড → প্রস্তুত হচ্ছে → প্যাক করা হয়েছে**.
4. Courier updates (picked up, delivered, returned) arrive **by themselves**. The order status follows, and the customer gets an SMS or email.
5. **Print:** 🖨 on the order = invoice. Tick several orders and choose *ইনভয়েস প্রিন্ট* in the bulk menu to print them all at once.

### 2.3 Many orders at once
Tick orders → bulk menu → **Pathao-এ পাঠান** (send all to the courier), mark confirmed / processing / shipped / delivered / cancelled, or print invoices.

### 2.4 Orders with several sellers
An order can contain products from SasthoBazar and from sellers. Each seller's part is a **sub-order** (e.g. `SB2612010001-2`) with its own shipment. Each seller only sees and gets emails about their own part.

### 2.5 Cancel, return, refund
- **Cancel** (before delivery): open the order → status বাতিল. Stock goes back automatically.
- **Return request** from a customer: the *ফেরতের অনুরোধ* button at the top of the order list. Approve or reject, and once the item is back, mark the refund as paid. It then appears under হিসাব → রিফান্ড.

### 2.6 Payments (হিসাব → পেমেন্ট)
- **Cash on delivery:** the courier collects the money. ডেলিভারি → শিপমেন্ট → COD shows what the courier still owes. Mark it settled when Pathao pays you.
- **bKash / Nagad / Rocket (manual):**
  - the customer types the TrxID at checkout and the order shows *TrxID যাচাই হয়নি*;
  - check it in your bKash app, then mark the payment **verified** (or rejected) on the order.

---

## 3. Prescriptions (বিক্রয় → প্রেসক্রিপশন)
Customers upload prescriptions in two ways:
- for an order that contains **Rx** medicine;
- from **"প্রেসক্রিপশন আপলোড"** in the header, asking you to prepare the medicine.

1. Open the request and view the picture or PDF. Files are private; only staff can see them.
2. **Approve** (the order continues) or **Reject** with a reason (the customer is told).
3. For upload-only requests:
   - call the customer;
   - make the order;
   - mark the request as done.

---

## 4. Products (ক্যাটালগ → পণ্য)

### 4.1 Adding or editing a product
**পণ্য যোগ করুন** (Add product):

| Field | Notes |
|---|---|
| Name | English (required) and Bangla. The Bangla name is shown to Bangla visitors. |
| Generic name, strength, dosage form, pack size, unit | For medicine – customers can search by generic name. |
| Price (MRP) and sale price | Leave the sale price empty if there is no discount. Purchase price is only for your profit reports. |
| Category, brand, seller | Leave seller empty for SasthoBazar's own products. |
| **প্রেসক্রিপশন প্রয়োজন** (Rx) | The customer must upload a prescription to buy it. |
| **স্টক ট্র্যাক করুন** | On = the shop counts stock and stops selling at 0. |
| Pictures | Drag pictures in, up to 10. The first one with ★ is the **main picture**. Drag to reorder, 🗑 to remove. JPG / PNG / WEBP, max 5 MB. |
| Variants | Different pack sizes with their own price and stock (e.g. 10 tablets / box of 100). |
| Status | **খসড়া** (Draft) = hidden, **সক্রিয়** (Active) = for sale. |
| SEO | Optional title and description for Google. |

**👁 লাইভ প্রিভিউ** (bottom right) shows the product page and the product card **as you type**, before saving. Switch between computer, tablet and phone size.

### 4.2 Many products at once
- **Tick products** → the dark bar at the bottom:
  - **Delete**: products that were ever ordered are only hidden, not deleted;
  - **Set active / inactive / draft**;
  - **Featured on/off**.
- **CSV import** (*ইমপোর্ট*): download the template, fill it in Excel, and upload it with an optional ZIP of pictures. Always do a **dry run** first – it shows the errors without saving anything.
- **CSV export**: the current list, with its filters.

### 4.3 Categories and brands
- ক্যাটাগরি: a tree (main → sub-category), each with an icon and a picture. Inactive categories hide their products.
- ব্র্যান্ড: manufacturer or company, with a logo.

---

## 5. Stock (ক্যাটালগ → ইনভেন্টরি, সরবরাহকারী, ক্রয় আদেশ ও GRN)
- **Stock in:** when goods arrive, enter the quantity, **batch number, expiry date** and cost. The shop sells the earliest-expiring batch first.
- **Purchase order:** order from a supplier, then **receive (GRN)** what arrived. Stock goes up automatically.
- **Stock out / adjust:** damaged, expired or counted wrong – always with a reason. It is recorded in the stock history.
- Low-stock and **expiry** alerts appear on the dashboard and in the bell. A daily summary goes to stock staff.

---

## 6. Customers (বিক্রয় → কাস্টমার)
- Two lists: **registered** customers and **guest** buyers (ordered without an account). Search, filter by orders or date, and export.
- Open a customer to see their orders, addresses, prescriptions and tickets.
- **Block** (they are logged out at once), set a new password, or delete. Deleting needs the customer's phone typed in, and their orders are kept.
- **Send a message ✉:**
  - tick customers and click *নির্বাচিতদের বার্তা পাঠান*;
  - or press *বার্তা পাঠান* for a group: all, ordered, never ordered, or guests;
  - write a text with `{name}` and choose SMS and/or email;
  - the counter shows how many SMS parts it uses (a Bangla SMS holds 70 characters);
  - check what was sent in *পাঠানো বার্তা*.
- **Reviews** (রিভিউ): approve or hide customer reviews and reply to them.

---

## 7. Sellers / vendors (ভেন্ডর)
- **New sellers** register at `/vendor-panel/register`, or you add one with **ভেন্ডর যোগ করুন** (shop, owner login, pickup address, documents, payout details, commission).
- Open a seller to:
  - check documents (trade licence, NID, drug licence);
  - **Approve / Reject / Suspend / Reactivate**;
  - change the type or commission;
  - **Edit** all details.
- **ভেন্ডরের ধরন** (types): Pharmacy, Medical equipment, Beauty … Each type decides which documents are needed and whether the seller may sell Rx medicine.
- **Commission:** set per seller, per category or as the default. The seller's earning goes to their wallet after delivery and the hold period.
- **ভেন্ডর পেআউট:** sellers request payment → you approve → mark it **paid**, with the bKash or bank reference.

### 7.1 For sellers – the seller panel (`/vendor-panel`)
1. Log in with the mobile number and password.
2. **Products:** add your products. They go live after approval if the shop requires it.
3. **Orders:**
   - you get an email for each new order, showing only your products;
   - prepare the items for pickup;
   - update the status and print the slip.
4. **Offers:** your own discounts.
5. **Payouts:** see your balance and request a withdrawal. Add your bank or bKash details in **Profile** first.

---

## 8. Marketing (মার্কেটিং)
- **কুপন** (Coupons): a code with a % or fixed discount, minimum order, dates, a use limit and categories.
- **অফার** (Offers): automatic discounts on products, categories or brands, and "buy X get Y" offers. They show as a label on the product.
- **ফ্ল্যাশ সেল** (Flash sales): a timed sale with a countdown on the home page. Add products, a sale price and a stock limit.
- **SMS ও ইমেইল লগ**: every SMS and email the shop sent, with its status. Use ↻ to retry failed ones.

---

## 9. The website (কনটেন্ট)

### 9.1 Banners (ব্যানার)
Pick a position: home slider, home middle or bottom, store slider, deals, or **popup**.
- **Size:** make all slider banners the same size. **1920 × 820 px** is recommended, as JPG or WebP **under 400 KB**. A separate phone picture is optional.
- Each banner can have a link, start and end dates, and on/off.

### 9.2 Page Builder (পেজ বিল্ডার)
Every page – Home, Store, Products, Product, information pages – is a list of **sections** you can add, reorder, hide and schedule.
- **Section types:** heading and text, banner, picture + text, **product rows** (by category, brand, featured, newest, discounted …), categories, brands, reviews, testimonials, features, FAQ, call to action, video, track order, prescription box, HTML, spacer.
- **Built-in blocks** of the home and store pages (slider, categories, product rows, brands …) can also be moved, hidden or re-titled.
- **👁 লাইভ প্রিভিউ** shows "this section" or "the whole page" while you edit. Nothing changes for customers until you **Save**.
- **Edit on the page:** open the shop while logged in and click *এই পেজ এডিট করুন* (bottom left). Then drag sections, edit, hide, copy or delete them right on the page.
- **Templates:** save a section or a whole page and insert it again, or export and import it as a file.
- **Revisions:** every change is saved as a version. You can **preview** an old version and **restore** it with one click.

### 9.3 Other content
- **স্টোর সেকশন:** the product rows of the Store page and their "see all" pages.
- **হেডার, মেনু ও রং** (Header, menus & colours): the announcement bar, header buttons, menus (header, phone ☰ drawer, footer) and brand colours.
- **পেজ** (Pages): About, Privacy, Terms, Refund, Delivery and Contact. FAQ and blog are in the same area.
- The **Contact page form** sends messages to সাপোর্ট → যোগাযোগ বার্তা. The visitor gets a confirmation email.

---

## 10. Delivery (ডেলিভারি)
- **শিপিং জোন ও রেট:** delivery charge by zone (Dhaka city, Dhaka suburbs, outside Dhaka …), weight and express or standard. Also free-delivery-above and the COD charge.
- **কুরিয়ার:** Pathao (default), Steadfast, RedX, Paperfly, eCourier or your own delivery man.
  - **Mock mode** = test only, no real parcels. It must be **off** on the live site.
- **শিপমেন্ট:**
  - one per sub-order;
  - book with a courier (one by one or in bulk);
  - print **labels** and the **manifest** for the rider;
  - sync the status;
  - mark own deliveries yourself.
- **লোকেশন:** divisions, districts and upazilas used in addresses.

---

## 11. Money (হিসাব)
- **রিপোর্ট** (Reports): sales, products, sellers, commission, stock, expiry, customers and delivery. Choose dates and export to CSV, Excel or PDF.
- **হিসাবরক্ষণ** (Accounting): income and expenses (rent, salary, ads …) with categories, plus profit and loss.
- **রিফান্ড** (Refunds): every refund with its status.

---

## 12. Staff and permissions (সিস্টেম)
- **কর্মী** (Employees): add staff with a role. You can deactivate them; they are never deleted, which keeps history.
- **রোল ও পারমিশন** (Roles): tick exactly what each role may see or do. Ready-made roles include Manager, Order manager, Pharmacist and Support agent.
- **অডিট লগ** (Audit log): who changed what and when – orders, prices, settings and logins.

---

## 13. Settings (সিস্টেম → সেটিংস)
| Tab | What |
|---|---|
| 🚀 **লাইভ চেকলিস্ট** (Go-live check) | Green, yellow or red for everything the shop needs, with a "fix" link each. **Check it weekly.** |
| সাধারণ (General) | Shop name, logo, favicon, hotline, email, address, social links, home texts |
| অর্ডার ও পেমেন্ট | Order number prefix, minimum order, free delivery, payment methods (COD, bKash, Nagad, Rocket, card) |
| চেকআউট | Guest checkout, OTP, store pickup, prescription orders |
| ওয়াটারমার্ক | Your logo on product pictures |
| SMS / ইমেইল | Gateway settings + send a test |
| **SEO, ট্র্যাকিং ও কোড** | Facebook Pixel, Google Tag Manager, GA4 and verification codes (Search Console, Facebook, Bing). Also custom header / footer code and CSS (super admin only, no PHP), plus the **Bangla and English fonts**. |
| **ইমেইল টেমপ্লেট** | Write the text of every automatic email (welcome, order, delivered, cancelled, vendor and admin new order, contact reply). Use placeholders like `{name}` `{order_no}` `{items}`, with a live preview and a test to yourself. |
| নোটিফিকেশন | Switch each SMS or email on or off |
| ব্যাকআপ | A backup is made automatically every night. **Download one each week** and keep it on your computer. Restore only when needed – it replaces everything. |

---

## 14. How customers shop (to help them on the phone)
1. They find products by **search** (name, generic or brand), the **☰ menu → ক্যাটাগরি** on a phone, or the home page rows.
2. Filters: price, discount, category, form (tablet, syrup …), brand, seller, in stock and Rx.
3. **Add to cart** → **Checkout**:
   - they can check out as a **guest** (mobile + OTP) or with an account;
   - they enter an address (division / district / upazila);
   - they choose delivery (standard, express or store pickup) and payment (COD, bKash …).
4. Rx medicine needs a **prescription upload** at checkout.
5. They get an email or SMS at each step. They can **track** the order in **আমার অর্ডার** or on the **Track order** page (order number + phone).
6. **Account:** orders (cancel, return), addresses, wishlist, prescriptions and support tickets.

---

## 15. Problems and answers
| Question | Answer |
|---|---|
| A product does not show in the shop | Its status must be **Active**, its category active, and its seller approved. Stock must be above 0 if stock is tracked. |
| A customer did not get an email | They need an email in their account. See SMS ও ইমেইল লগ for the status, and check the Go-live check → Email. |
| 🚚 button missing on an order | The order is already with a courier, is store pickup, is waiting for a prescription check, or is completed. |
| A Pathao booking failed | The error appears at the top. Usually the address area is unclear, or mock mode / credentials are wrong. |
| A picture is refused | It must be JPG, PNG or WEBP, under 5 MB and under 6000 px. Big phone photos: resize first. |
| I changed something by mistake | Page Builder → **Revisions** → restore. Products and settings: ask the super admin (audit log + backup). |
| Somebody else made an order change | অডিট লগ shows who, what and when. |

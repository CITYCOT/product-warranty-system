# Dammaanad Electronics: user manual

This manual explains how to use the Dammaanad Electronics shop and warranty
system. Part A is for customers. Part B is for store staff and managers.
Administrators and managers also have their own guide:
[ADMIN_GUIDE.md](ADMIN_GUIDE.md).

> **Academic demonstration.** Prices, stock and delivery fees are
> demonstration data. Every payment is **simulated**: no money moves. The
> shop never asks for a card number, a PIN or a one-time code, and you must
> never type one anywhere in it. The shop shows a demonstration banner at the
> top of every page.

Where to find it:

| Copy | Address |
| --- | --- |
| Local installation ([INSTALL.md](INSTALL.md)) | `http://localhost/lab3/web/` |
| Hosted demonstration ([deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md)) | the address given by the person who installed it |

Screen names and buttons are given in English, with the Somali label in
parentheses where the screen has one. Page addresses are shown as
`?page=...` (add them after the address above).

---

## Part A: customers

### A1. Language and theme

- The shop opens in **Somali** for a new visitor. The language button in the
  header shows **EN** while Somali is on (press it for English) and **SO**
  while English is on (press it for Somali).
- The shop opens in the **light** theme for every new visitor, whatever your
  device's own setting is. The moon or sun button in the header switches
  between light and dark at once; after signing in you can also choose
  **Light** (Iftiin) or **Dark** (Madow) under **Settings** > **Appearance**.
  The button and the setting always show the same choice.
- Both choices are remembered in this browser: after a refresh, and after
  signing out and in again. They also apply in your account area.

### A2. Browsing the shop

The menu at the top has: **Home** (Bogga hore), **Smartphones**
(Taleefannada), **Laptops** (Laabtoobyo), **Offers** (Qiimo-dhimis),
**Compare** (Isbarbardhig) and **Verify a warranty** (Hubi dammaanad). On a
phone, open the menu with the menu button.

- **Search**: type in the search box in the header ("Search phones and
  laptops…" / "Raadi taleefan ama laabtoob…") and press Enter.
- The home page shows featured smartphones and laptops, new arrivals, offers,
  brands, the products you looked at recently, pickup and delivery
  information, and questions and answers.
- Each product card shows the brand, the lowest price ("From" / "Laga
  bilaabo"), the condition when it is not new, availability and the longest
  warranty. The heart button saves the product to your wishlist; the scales
  button adds it to the comparison.

Availability is shown as **In stock** (Waa la heli karaa), **Low stock**
(Kaydku wuu yar yahay) or **Out of stock** (Kaydku wuu dhammaaday). Exact
stock numbers are not shown.

### A3. Filters and sorting (`?page=shop`)

Open **Filters** (Shaandhayn) on a phone; on a wide screen they are on the
left.

| Filter | Somali | What it does |
| --- | --- | --- |
| Search | Raadi | Words in the product name |
| Brand | Summadda | One or more brands (with the number of products) |
| Price (USD): From / To | Qiimaha (USD): Laga bilaabo / Ilaa | Price range in US dollars |
| Condition | Xaaladda | New (Cusub), Used (La isticmaalay), Refurbished (Dib loo habeeyey) |
| RAM, Storage | RAM, Kaydinta | Memory and storage sizes |
| Warranty | Dammaanad | "Any warranty" or "At least …" a period |
| Availability: In stock only / On offer | Helitaanka: Kuwa la heli karo oo keliya / Qiimo-dhimis leh | Hide unavailable products, or show reduced prices only |

Press **Show results** (Tus natiijooyinka) to apply, or **Clear filters**
(Tirtir shaandhaynta). **Sort by** (Kala soocid) offers Featured, Newest,
Price: low to high, Price: high to low, and Name. Use **Previous** / **Next**
or a page number to move between pages.

### A4. The product page

- **Photo.** Under a real photo the shop shows its credit ("Photo: …" /
  "Sawir: …"). Some models have no licensed photo yet: they show a drawing of
  a phone or laptop with the note "Photo not yet available. This drawing is a
  placeholder, not the product." The zoom button enlarges a photo.
- **Choose a configuration** (Dooro nooca): memory, storage and condition,
  each with its price and availability. Then choose a **Colour** (Midabka)
  when there is a choice.
- The price note reads "Demo price in USD. No VAT is added." Reduced prices
  show the original price and "Save …%".
- The warranty line states the store warranty for that configuration, counted
  **from the day you receive the device**. In the demonstration catalog new
  devices have 1 year, refurbished 6 months and used 3 months.
- **Add to cart** (Ku dar dambiisha) or **Buy now** (Hadda iibso). Buy now
  orders only this product and leaves your cart as it is. You can order up to
  10 of one configuration.
- **Wishlist**, **Compare**, and, when the store has published a WhatsApp
  number, **Ask on WhatsApp** (Ku weydii WhatsApp).
- Below: **Specifications** (Faahfaahinta farsamada), the **Warranty terms**
  (Shuruudaha dammaanadda), **About the condition** (Ku saabsan xaaladda) and
  related products.

The buttons are disabled when the configuration is out of stock, has no
warranty period, or when online ordering is switched off.

### A5. Wishlist and comparison

- **Wishlist** (`?page=wishlist`): without an account it is kept in this
  browser; after you sign in it moves into your account.
- **Compare** (`?page=compare`): up to 4 products side by side (price,
  conditions, longest warranty, availability, release year and
  specifications). **Remove** (Ka saar) takes one out.

### A6. The cart (`?page=cart`)

- Change the quantity of a line (1 to 10) or **Remove** it. The cart holds
  up to 20 different lines.
- If a price changed since you added the product, the line is marked: press
  **Accept the new price** (Aqbal qiimaha cusub) to continue. Lines that are
  out of stock or no longer for sale must be removed or reduced first.
- The delivery fee is calculated at checkout. Store pickup is free.
- **Go to checkout** (U gudub dhammaystirka). Without an account, your cart
  stays in this browser and is added to your account when you sign in (items
  no longer for sale are left out, with a message).

### A7. Create an account and confirm your email

1. Choose **Create an account** (Samee akoon) on the sign-in page or in the
   shop footer (`?page=register`).
2. Fill in **Full name** (Magaca oo dhan), **Email** (Iimayl), **Phone**
   (Telefoon, 7 to 15 digits, for example +252 …), **Password** (Furaha
   sirta: at least 10 characters, no spaces at the start or end, not your
   email address), **Repeat the password** (Ku celi furaha sirta) and the
   **Language for emails** (Luqadda iimaylada).
3. Press **Create account** (Samee akoon). The page then says **Check your
   email** (Eeg iimaylkaaga). For your privacy it shows the same message even
   if the address already has an account.
4. Open the link in the email within 24 hours. The page **Your email is
   confirmed** (Iimaylkaaga waa la xaqiijiyey) appears. Each link works once.

You can browse and fill your cart before confirming, but you must confirm
your email before you place an order or link a store purchase. If the link
expired, sign in and use **Send a new confirmation email** (Ii soo dir iimayl
xaqiijin cusub) on the checkout page.

### A8. Sign in and forgotten passwords

- Press **Sign in** (Gal) in the shop header. On **Sign in to your account**
  (Gal akoonkaaga), enter your **Email address** and **Password**, then press
  **Sign in**.
- After signing in, the header shows **My account** (Akoonkayga), which opens
  your account area. If you came from the cart or checkout, you return there.
- **Forgot password?** (Ma ilowday furaha sirta?) sends a reset link by
  email. It works once and expires after 30 minutes. After a reset, sign in
  again.
- Sign out from the account menu in the top bar: **Sign out** (Ka bax).

### A9. Checkout (`?page=checkout`)

Checkout is for customer accounts with a confirmed email.

**Step 1: Store pickup or delivery** (Dukaanka kasoo qaado ama gaarsiin)

- **Store pickup — Free** (Dukaanka kasoo qaado — Free): collect your order in
  Boosaaso when the store tells you it is ready. Bring the order number.
- **Delivery** (Gaarsiin): choose a **Delivery zone** (Aagga gaarsiinta).
  Each zone has a fixed fee, shown with the zone; demonstration fees are
  marked "(demo fee)". The store delivers only to the zones in the list. Then
  choose a saved address under **Deliver to** (U geey) or **A new address…**
  (Cinwaan cusub…) and fill in the recipient name, phone, address and
  optional directions. Tick **Save this address to my account** to keep it.

**Step 2: Payment method** (Habka lacag-bixinta)

| Method | Somali label | Notes |
| --- | --- | --- |
| EVC Plus (simulated) | EVC Plus (jilid) | You confirm a simulated payment on the next page |
| ZAAD (simulated) | ZAAD (jilid) | Same |
| eDahab (simulated) | eDahab (jilid) | Same |
| Pay at the store | Ka bixi dukaanka | Pickup only; the store records the payment when you collect, so the order is not paid online |

**Step 3: Review and place the order** (Dib u eeg oo dalbo)

Check the items, the pickup or delivery line and the **Total (USD)**, then
press **Place order** (Dalbo).

- The store always calculates prices and fees itself. If a price or the
  delivery fee changed while you were on the page, the order is not placed:
  the new total is shown and you place the order again.
- Pressing the button twice, or reloading the page, does not create a second
  order.
- **Reservation.** Your devices are reserved for **24 hours**. An order that
  is still unpaid after that is cancelled automatically, and the devices go
  back on sale. This also applies to Pay at the store orders.
- You can hold at most 3 unpaid online orders at a time.
- Staff and manager accounts cannot place online orders; they use the point
  of sale (Part B).

### A10. The simulated payment

After you place an order with EVC Plus, ZAAD or eDahab, the order page
(`?page=order&id=…`) shows **Simulated payment** (Lacag-bixin jilid ah). No
phone number, PIN or code is needed. Choose the **Method** (Habka) and the
**Simulation outcome** (Natiijada jilidda), then press **Pay … (simulated)**
(Bixi … (jilid)).

| Simulation outcome | Somali label | What happens |
| --- | --- | --- |
| Payment succeeds | Lacag-bixintu way guulaysataa | The payment is recorded as paid (simulated). The order moves from "Waiting for payment" to **Confirmed** and the reservation clock stops. |
| Payment fails | Lacag-bixintu way fashilantaa | Nothing is paid. The order stays "Waiting for payment"; you can try again before the reservation ends. |
| Customer cancels | Macmiilku wuu joojiyaa | As if you cancelled on your phone: nothing is paid, and you can try again. |
| Provider is slow (pending) | Bixiyuhu wuu daahay (sugid) | The payment waits for an answer. Two buttons appear: **Simulate: provider confirms** (Jili: bixiyuhu wuu xaqiijiyey) and **Simulate: provider declines** (Jili: bixiyuhu wuu diiday). No new payment can be started while one is pending. If the reservation ends first, the pending payment is cancelled with the order. |

Every attempt is listed under **Payment record** (Diiwaanka lacag-bixinta)
with a reference that starts with `DEMO-`.

### A11. Your orders

Open **My orders** (Dalabyadayda) in your account area. It lists your online
orders and the purchases made in the store, plus **My returns** (Celintayda).
An order number looks like `DE-261225-00012`. The order page shows the
status, the payment status, the items and their devices, the totals and the
order history. **Print summary** (Daabac soo koobidda) prints it.

| Order status | Somali | Meaning |
| --- | --- | --- |
| Waiting for payment | Sugaya lacag-bixin | Placed and reserved, not paid yet |
| Confirmed | La xaqiijiyey | Paid, or accepted for payment at the store |
| Being prepared | Waa la diyaarinayaa | The store is preparing it |
| Ready for pickup | Diyaar u ah in laga qaado | Come to the store |
| Out for delivery | Waa la soo gaarsiinayaa | On its way to you |
| Delivered | La gaarsiiyey | Handed to you at your address |
| Completed | La dhammaystiray | Handed over; finished |
| Cancelled | La joojiyey | Cancelled (by you, by the store, or because it was not paid in time) |
| Returned | La soo celiyey | Every device came back |
| Refunded | Lacagta waa la celiyey | Returned devices refunded (simulated) |

Payment status: **Not paid** (Lama bixin), **Paid (simulated)**, **Partly
refunded (simulated)**, **Refunded (simulated)**. You receive a notification
(and, depending on your settings, an email) when the status changes.

### A12. Cancelling an order

You can cancel **your own online order** while it is **Waiting for payment**
or **Confirmed**, that is, before the store starts preparing it. Press
**Cancel this order** (Jooji dalabkan) and confirm with **Cancel order**
(Jooji dalabka), or keep it with **Keep it** (Hay).

- An unpaid order releases its reserved devices.
- A paid order is refunded in full (simulated).
- Once the order is **Being prepared**, it can no longer be cancelled online:
  contact the store. Purchases made in the store are cancelled or returned at
  the store.

### A13. My devices and warranty status

**My devices** (Qalabkayga) lists every device handed over to you, with its
warranty. A device appears here only after the store has handed it over: the
warranty starts on that day, **after payment and hand-over**, not on the
order date.

| Status | Somali | Meaning |
| --- | --- | --- |
| Covered | Daboolan | The warranty is running |
| Ending soon | Dhowaan dhammaanaysa | 30 days or fewer left |
| Expired | Dhacday | The end date has passed |
| Starts later | Waxay bilaabanaysaa mar dambe | Coverage begins on a later date |
| Ended (device returned) | Dhammaatay (qalabka la celiyey) | The device came back through a return |
| Moved to a replacement | Loo wareejiyey beddel | The coverage continues on a replacement device |

Each card shows a progress bar with the days left, the purchase, hand-over
and coverage dates, and buttons: **Warranty and QR code** (Dammaanadda iyo
koodhka QR), **Report a problem** (Soo sheeg dhibaato) or, when a claim is
open, **Follow my claim** (La soco codsigayga). Dates follow the
Africa/Mogadishu calendar.

### A14. Warranty card, QR code and verification

- **My warranties** (Dammaanadahayga) shows each digital warranty card.
  **Print or save as PDF** (Daabac ama u kaydi PDF ahaan) prints it.
- For security, a QR code is shown only at the moment it is created. To get
  one for your device, open the card and press **Create a new QR code**
  (Abuur koodh QR cusub). The new code appears with **Copy verification
  link**, **Download QR image** and **Print QR code**. Any earlier code stops
  working at once, so do this again if a printed code is lost or damaged.
- Anyone can check a warranty, without signing in, on **Verify a warranty**
  (`?page=verify`): scan the QR code with the camera (**Start camera**),
  **Upload a photo of the QR code**, or paste the code or verification link
  under **Verification code** and press **Verify**. The result does not show
  your personal details.

### A15. Reporting a fault (warranty claim)

1. Open **Submit a claim** (Gudbi codsi), or **Report a problem** on a device.
2. Choose the product. Only devices with an active warranty and no open claim
   can be chosen.
3. **Describe the problem** (Sharax dhibaatada): when it started and what you
   already tried.
4. Press **Submit claim** (Gudbi codsiga).

Follow it under **Claim tracking** (La socodka codsiga), **Repairs**
(Dayactirka) and **Replacements** (Beddelka). The store approves or rejects
the claim, then repairs the device or, with a manager's approval, replaces
it. You are notified at each step.

### A16. Requesting a return (7 days)

You can ask to return a device within **7 days of its hand-over**.

1. Open the order (from **My orders**). Next to each device that can still be
   returned there is **Request a return** (Codso celin).
2. The window shows "Allowed until …". Describe **What is wrong?** (Maxaa
   khaldan?) and choose **You would prefer** (Waxaad door bidaysaa):
   **Refund** (Lacag-celin) or **Exchange for the same model** (Ku beddel
   isla nooca).
3. Press **Send request** (Dir codsiga).

What happens next:

| Return status | Somali | Meaning |
| --- | --- | --- |
| Requested | La codsaday | Waiting for a manager's decision |
| Approved: bring the device | La oggolaaday: keen qalabka | Bring the device to the store |
| Rejected | La diiday | Not accepted; the manager's reason is shown on the return page |
| Received, awaiting inspection | La helay, baaris ayuu sugayaa | The store has the device; its warranty has ended |
| Inspected | La baaray | Checked by the store |
| Refunded (simulated) | Lacagta waa la celiyey (jilid) | The price paid for the device is refunded (simulated) |
| Exchanged | La beddelay | You received another unit of the same configuration; its warranty starts that day |

Only one return per device can be open. If a request is rejected, you may
send a new one while the 7 days last. After the 7 days, use a warranty
claim for faults.

### A17. Linking a purchase made in the store

If you bought a device in the store before you had an online account, ask
the store for a **purchase-link code** (16 letters and numbers, shown as
`XXXX-XXXX-XXXX-XXXX`). It is valid for 30 days and works once. A phone
number or receipt number alone is never enough to link a purchase.

1. Confirm your email address first (A7).
2. Open **Link a store purchase** (Isku xidh iib dukaan).
3. Type the code under **Code (16 letters and numbers)** and press **Link
   the purchase** (Isku xidh iibka).

The answer is one of:

- **Done**: the purchase and its warranties are now in your account (**See
  my devices**, **See the order**).
- **A manager will check and link it**: for example when the email address
  the store recorded is not the one of your account. You get a notification.
- **This purchase is already in your account.**

After 5 wrong codes in one hour, wait an hour or ask the store.

### A18. Addresses, notifications and settings

- **My addresses** (Cinwaannadayda): up to 10 saved delivery addresses, each
  with an optional delivery zone; one can be the default for checkout.
- The bell in the top bar shows unread notifications; **Notifications** lists
  them all.
- The account menu (your initials, name and role in the top bar) has three
  entries: **My profile** (Xogtayda), **Settings** (Dejinta) and **Sign out**
  (Ka bax).
- **Settings** (Dejinta):
  - **Appearance** (Muuqaalka): **Light** (Iftiin) or **Dark** (Madow);
  - **Language** (Luqadda): English or Soomaali;
  - **Security** (Ammaanka) > **Change password** (Beddel furaha sirta): enter
    your **Current password** (Furaha sirta hadda), the **New password**
    (Furaha sirta cusub) and **Confirm new password** (Xaqiiji furaha sirta
    cusub), then press **Update password** (Cusboonaysii furaha sirta). Your
    other devices are signed out; this one stays signed in;
  - **Account** (Akoonka), and which notices you receive in the app and by
    email, plus the email language. Security alerts cannot be turned off.
- **My profile** (Xogtayda): your name and contact details. It links to
  **Settings** > **Security** for the password.
- If an administrator reset your password, you must choose a new one first:
  after signing in with the temporary password you see only the
  **Change password** form until you have changed it.

---

## Part B: store staff and managers

Sign in at `?page=login` with the account an administrator created for you.
The workspace menu depends on your role:

| Screen | Staff | Manager |
| --- | --- | --- |
| Point of sale (Goobta iibka) | Yes | Yes |
| Orders (Dalabyada) | Yes | Yes, plus discount approvals and refunds |
| Returns (Celinta) | Receive, inspect, exchange | Also approve, reject and refund |
| Customers, Products, Warranty registration, Warranty lookup, QR verification | Yes | Yes |
| Claims, Repairs, Replacements | Yes (replacement requests and completion) | Yes (replacement decisions) |
| Store catalog (Alaabta dukaanka) | Read only | Edit |
| Inventory (Kaydka bakhaarka) | Receive units, everyday status changes | Also returned units, costs, re-grading |
| Sales reports, Purchase links | No | Yes |

The full rules are in [ROLE_PERMISSIONS.md](ROLE_PERMISSIONS.md) and
[ADMIN_GUIDE.md](ADMIN_GUIDE.md). The server enforces every rule; a screen
only offers the actions your role and the record's state allow.

> **Never ask a customer for a PIN, a one-time code or card details.** All
> payments in this demonstration are simulated.

### B1. In-store sale (Point of sale)

Open **Point of sale** (Goobta iibka), or **New in-store sale** (Iib dukaan
oo cusub) on the Orders screen.

1. **1. Customer**: **Choose the customer** (Dooro macmiilka). A new customer
   must be registered first: **Register them first** (Marka hore diiwaangeli)
   opens the Customers form. Record the customer's email address correctly:
   it is used if they later link the purchase to an online account.
2. **2. Devices**: type or scan the **IMEI or serial number** (at least 4
   characters) and press **Find** (Raadi). Press **Add** (Ku dar) next to an
   "In stock" unit. Units that are not for sale show their status instead.
   A sale holds up to 20 devices.
3. Optional **Discount (USD)** per device. The hint "up to … without
   approval" shows the limit: **5% of the device's current selling price**.
   - Staff: a larger discount is allowed, but the sale then waits for a
     manager ("A manager must approve this discount before the sale can be
     paid."). The managers are notified.
   - Managers: their discounts are approved with the sale.
4. **3. Confirm**: an optional **Note**, then **Create the sale** (Samee
   iibka).

The price always comes from the catalog; it cannot be typed. The sale opens
as an order with status **Confirmed**. Record the payment and the hand-over
next (B2 and B4).

### B2. Recording a simulated payment

On the order page, under **Actions** (Ficillada), **Payment (simulated)**
(Lacag-bixin (jilid)):

1. Choose the **Method** (EVC Plus, ZAAD, eDahab or Pay at the store).
2. Choose the **Simulated result**: Succeeds, Fails, Cancelled or Pending.
3. Press **Record payment of …** (Diiwaangeli lacag-bixin …).

A pending payment shows **Simulate: provider confirms** and **Simulate:
provider declines**. Payment is refused while a discount waits for a
manager, after the reservation has ended, or when the order is already paid.

### B3. Order list

**Orders** (Dalabyada) lists online orders and in-store sales. Filter by
**Status** (default: "Open (not finished)"), **Channel** (Online / In
store), **Payment**, and **Search** (order number, name, phone or email),
then press **Show** (Muuji). Managers also have **Discounts waiting for me**.

### B4. Order status steps

On the order page, **Progress** (Horumar) offers the next allowed steps as
**Mark as: …** (U calaamadee: …) buttons.

| Order type | Steps |
| --- | --- |
| Online, store pickup, paid online | Waiting for payment → (payment succeeds) Confirmed → Mark as: Being prepared → Mark as: Ready for pickup → **hand-over** → Completed |
| Online, store pickup, Pay at the store | Waiting for payment → Mark as: Confirmed → Being prepared → Ready for pickup → record the payment (Pay at the store) → **hand-over** → Completed |
| Online, delivery | Waiting for payment → (payment succeeds) Confirmed → Being prepared → Mark as: Out for delivery (paid orders only) → **hand-over** → Delivered → Mark as: Completed |
| In-store sale | Confirmed → (manager approves the discount, if needed) → record the payment → **hand-over** → Completed |

- An online order paid with EVC Plus, ZAAD or eDahab is confirmed only by its
  payment, never by hand.
- "Completed" for pickup and "Delivered" for delivery are reached only
  through the hand-over, because the hand-over starts the warranties.
- If a delivery cannot be completed, **Mark as: Being prepared** brings the
  order back.
- Unpaid orders are cancelled automatically when their 24-hour reservation
  ends (also Pay at the store orders and in-store sales that were never paid).

### B5. Hand-over: activating the warranties

A warranty starts only when the order is **paid** and the device is
**physically in the customer's hands**. The **Hand-over** (Dhiibis) section
appears when the order is paid and at the hand-over step (Ready for pickup,
Out for delivery, or, for in-store sales, from Confirmed).

1. Check the devices listed (each with its IMEI or serial number). Untick any
   device not handed over today: the others are handed over now and the rest
   later (partial hand-over).
2. Tick **I confirm the customer received these devices.** (Waxaan
   xaqiijinayaa in macmiilku helay qalabkan.)
3. Press **Confirm hand-over and activate warranties** (Xaqiiji dhiibista oo
   hawlgeli dammaanadaha).

Each device becomes "Handed over" (sold in inventory) and gets a warranty
from today's date (Africa/Mogadishu calendar) for the period of its
configuration, with its own QR code. When every device is handed over, the
order becomes **Completed** (pickup and in-store) or **Delivered**
(delivery). The customer is notified.

### B6. Cancelling an order

**Cancel** (Jooji): type the **Reason for cancelling** (Sababta joojinta) and
press **Cancel order** (Jooji dalabka).

- Possible while the order is Waiting for payment, Confirmed, Being prepared
  or Ready for pickup, and before any device is handed over (afterwards, use a
  return).
- Staff can cancel unpaid orders only. A paid order is cancelled by a
  manager, and its simulated payment is refunded in full.
- Reserved devices go back in stock.

### B7. Purchase-link code for an in-store customer

When a completed in-store sale belongs to a customer without an online
account, the order page shows **Online account** (Akoon online). Press
**Create a purchase-link code** (Samee koodh isku-xidhka iibka).

- Give the code to the customer at once: it is shown **only once**. **Print
  the code** (Daabac koodhka) prints it.
- It is valid for 30 days and works once. Creating a new code cancels the
  previous unused one; at most 5 codes per order per day.
- The customer enters it under **Link a store purchase** after confirming
  their email (A17).

### B8. Returns: receive, inspect, exchange

**Returns** (Celinta) lists requests (default filter: Open). Open one to see
the device, the price paid, the hand-over date, the end of the return window
and the customer's reason. **Next step** (Tallaabada xigta) shows only what
your role can do now.

| Step | Who | Button |
| --- | --- | --- |
| Decide | Manager | **Approve: ask for the device** (Oggolow: codso qalabka) or **Reject** (Diid), with a **Note to the customer** |
| Receive | Staff or manager | **Device received at the store** (Qalabka dukaanka ayaa lagu helay). Confirm: the device's warranty **ends now** and the device waits for inspection. Refused while the device has an open warranty claim. |
| Inspect | Staff or manager | **Inspection result** (Natiijada baarista): "Like new: can be resold after review", "Damaged" (Waxyeello qaba) or "Faulty" (Cillad leh); optional **Inspection notes**; **Record inspection** (Diiwaangeli baarista) |
| Refund | Manager | **Refund … (simulated)** (Celi … (jilid)): the price paid for that device |
| Exchange | Staff or manager | **Exchange** (Beddel): find an in-stock unit of the **same configuration** by IMEI or serial, then **Exchange for this unit** (Ku beddel qalabkan). The new device is handed over at once and its warranty starts today. |

A returned device never goes back on sale by itself. After inspection it
stays "Returned" (resellable) or becomes "Damaged" (damaged or faulty). Only a
manager can put it back in stock, on the Inventory screen.

### B9. Warranty claims, repairs and replacements: the basics

| Step | Who | Where |
| --- | --- | --- |
| Submit a claim | The customer, or staff for a customer | **Submit a claim** (Gudbi codsi): choose the customer (staff), the warranty, **Describe the problem**, **Submit claim**. Only active warranties without an open claim. |
| Approve or reject | Staff or manager | Claim page: **Approve claim** (Oggolow codsiga) or **Reject claim** (Diid codsiga); a reason is required when rejecting |
| Repair | Staff or manager | **Open repair** (Fur dayactirka), then **Update repair** (Cusboonaysii dayactirka) as the work goes on and when it is completed |
| Replacement request | Staff | **Request replacement** (Codso beddel), when the device cannot be repaired |
| Replacement decision | Manager | Replacements: **Approve replacement** (Oggolow beddelka) or reject with a reason |
| Replacement completion | Staff | **Complete replacement** (Dhammaystir beddelka): choose an in-stock unit of the same model. The remaining coverage moves to the new device. Refused while a repair on the same claim is open. |
| Finish | Staff or manager | **Mark as resolved** (U calaamadee la xalliyey), then **Close claim** (Xir codsiga) |

Each claim page has a **Next step** box naming the one action for your
role. Administrators can view claims but not change them.

The **Warranty registration** (Diiwaangeli dammaanad) wizard still lets staff
and managers register a warranty directly on a unit. Sales recorded through
Orders or the Point of sale do not need it: the hand-over creates the
warranty.

### B10. Inventory in short

- Staff and managers **Receive a unit** (serial number and IMEI cannot be
  changed afterwards) and make everyday **Change status** moves between In
  stock, Unavailable, Damaged and Under repair.
- Reserved, Sold, Issued as replacement and Returned are set only by the
  store workflows (orders, hand-over, replacements, returns), never by hand.
- Details, including what only managers may do: [ADMIN_GUIDE.md](ADMIN_GUIDE.md#5-inventory-statuses).

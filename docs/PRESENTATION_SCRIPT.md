# Dammaanad Electronics: presentation script (10–12 minutes)

A timed script for demonstrating the project to the course instructor and
reviewers. It shows that the **warranty system is the centre** of the
project, and that the online store feeds it: a warranty begins only when a
paid device is handed over.

Placeholders in square brackets must be filled from the final documents
before the presentation. Do not quote numbers that are not in them.

## Before the presentation

| Check | Notes |
| --- | --- |
| Local installation ready | [INSTALL.md](INSTALL.md): own database, first administrator, `php cli\catalog_seed.php store --apply` |
| Four demo accounts | One per role: Customer (email confirmed), Staff, Manager, Administrator. Use `@example.test` addresses created for the demo only |
| No credentials on screen | Sign everyone in **before** presenting. Use four separate browser profiles or private windows, labelled Customer / Staff / Manager / Administrator. Never type or show a password while sharing the screen |
| Prepared records | One order already handed over today, with a return requested by the customer (for the returns step), and one in-store sale created by Staff with a discount above 5% (for the approval step), in case time is short |
| Shop details | Optional: fill in demo opening hours under **Shop settings**; leave real business details empty |
| Display | Browser zoom about 125%, light theme, notifications muted. Open the shop in Somali first (the default for a new visitor) |
| Final numbers | Fill in: [final test count from README], [number of E2E checks from README], [browsers used in the final run from README] |
| Fallback | If a step fails, say what it would show, and move on. Do not improvise numbers |

## Timeline

| Time | Section | Role on screen |
| --- | --- | --- |
| 0:00–1:00 | 1. Introduction | (title slide or shop home page) |
| 1:00–3:00 | 2. Customer: shop and simulated payment | Customer |
| 3:00–4:30 | 3. Staff: hand-over starts the warranty | Staff |
| 4:30–6:30 | 4. The warranty at the centre | Customer, then public page |
| 6:30–8:00 | 5. In-store sale, discount approval and returns | Staff, Manager |
| 8:00–9:30 | 6. Administration and demonstration labels | Administrator |
| 9:30–10:45 | 7. Security and safety rules | (any) |
| 10:45–11:45 | 8. Testing approach and limitations | (documents) |
| 11:45–12:00 | 9. Close and questions | |

---

## 1. Introduction (0:00–1:00)

**Show:** the shop home page, in Somali, with the demonstration banner.

**Say:**

- "Dammaanad Electronics is an academic project: a warranty-management system
  for one phone and laptop shop in Boosaaso, with an online store in front of
  it. 'Dammaanad' means warranty."
- "The banner says it is a demonstration shop: prices and payments are
  simulated, and the stock and delivery fees are demonstration data too. The
  site never asks for a card, a PIN or a one-time code."
- "Somali is the default language; English is one click away. It is PHP 8.2
  with MariaDB, a REST API and a web front end."

## 2. Customer: shop and simulated payment (1:00–3:00)

**Do (Customer window):**

1. Press **EN** to switch to English. Optionally toggle the dark theme and
   back.
2. Open **Smartphones**, use a filter (Brand or Price), open a product.
3. Point at: the photo credit ("Photo: …") or the placeholder drawing note;
   "Demo price in USD. No VAT is added."; the warranty line "counted from the
   day you receive the device".
4. **Add to cart** → **Go to checkout**.
5. Step 1: **Store pickup — Free** (Somali: "Dukaanka kasoo qaado — Free"). (Mention the delivery zones and the
   "(demo fee)" label without choosing one.)
6. Step 2: **EVC Plus (simulated)**. Step 3: **Place order**.
7. On the order page: **Simulation outcome** = "Payment succeeds", press
   **Pay … (simulated)**.

**Say:**

- "Prices and fees are always recalculated on the server. If a price changes
  while the customer is on the page, the order is not placed until the
  customer has seen the new total."
- "Pressing the button twice does not create two orders: each request
  carries an idempotency key."
- "The devices are reserved for 24 hours. An unpaid order is cancelled
  automatically, and the stock is released."
- "The payment is simulated: I choose the outcome. Failure, cancellation and
  a pending provider can also be shown." (The order is now **Confirmed**
  and paid, simulated.)

## 3. Staff: hand-over starts the warranty (3:00–4:30)

**Do (Staff window):**

1. **Orders** → open the customer's order.
2. **Mark as: Being prepared**, then **Mark as: Ready for pickup**.
3. In **Hand-over**, tick **I confirm the customer received these devices.**
   and press **Confirm hand-over and activate warranties**.

**Say:**

- "This is the key rule of the project: a warranty starts only when the order
  is **paid** and the device is **physically handed over**, not when the
  order is placed."
- "Each device is a single tracked unit with its serial number or IMEI. At
  hand-over it becomes 'Sold' in inventory, and a warranty is created from
  today's date in the Africa/Mogadishu calendar, with its own QR code."
- "Staff cannot skip steps: the screen offers only the steps the server
  allows for this order."

## 4. The warranty at the centre (4:30–6:30)

**Do:**

1. Customer window: **My devices** (Qalabkayga). Show the card: "Covered",
   the progress bar with days left, the purchase, hand-over and coverage
   dates.
2. **Warranty and QR code**: show the digital warranty card. Press **Create
   a new QR code** (a QR code is shown only when it is created), then **Copy
   verification link**.
3. Open **Verify a warranty** (`?page=verify`) in a window where no one is
   signed in, paste the link under **Verification code** and press
   **Verify**. Point at the camera and **Upload a photo of the QR code**
   options.
4. Back as Customer: **Report a problem** → describe a fault → **Submit
   claim**.
5. Optional, if time allows: Staff window, open the claim and press
   **Approve claim**, then point at **Open repair**.

**Say:**

- "Everything in the store leads here. The customer has a proof of warranty
  without a paper receipt."
- "Anyone can verify a warranty with the QR code, without signing in. The
  public result shows only whether the code is recognised, the coverage
  status and the expiry date: no customer or product details. For security
  the code itself is stored only as a hash, so it is shown once, and a new
  code cancels the old one."
- "Claims follow a fixed workflow: approve or reject with a reason, repair,
  and replacement only with a manager's approval. The remaining coverage
  moves to the replacement device."

## 5. In-store sale, discount approval and returns (6:30–8:00)

**Do:**

1. Staff window: **Point of sale**: choose a customer, find a unit by IMEI or
   serial (**Find**, **Add**), enter a **Discount (USD)** above the shown
   limit, **Create the sale**. (Or open the prepared sale.)
2. Manager window: **Orders** → tick **Discounts waiting for me** → open the
   sale → **Approve discount**.
3. Manager window: **Returns**: open the prepared return request and show
   **Approve: ask for the device**; explain the next steps rather than
   completing them all.

**Say:**

- "In the store the price always comes from the catalog. Staff may give up to
  5% of the current selling price without approval; above that the sale
  waits for a manager, and payment cannot be recorded until then."
- "Returns are possible within 7 days of hand-over. When the device is
  received, its warranty ends at once. After inspection, a damaged or faulty
  device never goes back on sale by itself; only a manager can move a
  returned unit back to stock."
- "A device already handed over can only be refunded through Returns, so each
  device is inspected and its warranty is closed."

## 6. Administration and demonstration labels (8:00–9:30)

**Do (Administrator window):**

1. **Users & roles**: show the account list and **Create an account** (do not
   create one). Mention the temporary password shown once.
2. **Shop settings**: the shop details and **Delivery zones** with
   **Demonstration fee (labelled in the shop)**.
3. **Sales reports**: point at the label "Demonstration data: simulated
   payments" and the **Download CSV** button.
4. Open any order: there are no action buttons for the administrator.

**Say:**

- "The administrator manages accounts, shop settings and the catalog, but
  cannot sell, refund or approve: that is separation of duties."
- "A checkout to an unknown or inactive zone is refused. Demonstration fees
  are labelled in the shop."
- "Revenue counts only paid devices that were handed over; refunds are
  subtracted. The report and its CSV say clearly that the data is a
  demonstration."

## 7. Security and safety rules (9:30–10:45)

**Show:** one slide, or simply talk over the shop.

**Say (choose four or five):**

- "Every rule is enforced on the server. The screens only hide what a role
  cannot do; a customer who tries to open another customer's order gets
  'not found'."
- "Passwords are hashed. Email confirmation links, password-reset links, QR
  codes and purchase-link codes are stored only as hashes."
- "Sessions use HttpOnly, SameSite=Strict cookies, and every change made by
  a signed-in user needs a CSRF token. The API and the pages send security
  headers."
- "Sign-in, registration, password recovery and purchase-link codes are rate
  limited."
- "Prices come from the server, duplicate submissions are ignored, stock rows
  are locked during checkout against overselling, and any payment PIN, OTP or
  card field is refused."
- "Only the `web` and `api` folders are reachable from a browser."
- "Data safety during development: the command-line tools refuse the
  protected project databases unless their exact name is confirmed, and the
  automated tests run only on a disposable database called `test`."

## 8. Testing approach and limitations (10:45–11:45)

**Show:** the test results table in [README.md](../README.md) and
[LIMITATIONS.md](LIMITATIONS.md).

**Say:**

- "Testing is automated and repeatable. The API suite starts its own PHP
  server against the disposable `test` database, runs [final test count from
  README] checks, compares the migrated database with a fresh install, and
  empties the database again."
- "Browser tests drive the real screens in headless Edge and Firefox for every
  role, both languages and both themes: [number of E2E checks from README]
  checks. There are also a Postman collection replay, a data-integrity audit,
  keyboard checks and print checks."
- "Limitations, stated honestly: payments, prices, stock and delivery zones
  are demonstrations; email and scheduled tasks are confirmed by the provider
  but not yet tested on the hosting, nor is the database trigger privilege;
  15 of the 47 models have no licensed photo; Safari and real phones were not
  tested; there is one store, no VAT and no courier integration."

## 9. Close (11:45–12:00)

**Say:** "To sum up: a warranty system where proof of purchase, coverage,
claims and returns stay connected to each physical device, with the store as
the way devices enter that system. Thank you. I am happy to take
questions."

---

## Likely questions (short answers)

| Question | Answer, based on the documents |
| --- | --- |
| Why does the warranty not start at payment? | The rule on the hand-over screen: "A warranty starts only when the order is paid and the device is physically in the customer's hands" ([USER_MANUAL.md](USER_MANUAL.md) B5) |
| What if a delivery fails? | Staff move the order from "Out for delivery" back to "Being prepared" (USER_MANUAL B4) |
| Can a customer link an old in-store purchase? | Yes, with a single-use code from the store, after confirming their email; unclear cases go to a manager (USER_MANUAL A17, [ADMIN_GUIDE.md](ADMIN_GUIDE.md) section 9) |
| Is it deployed? | A deployment package and steps exist ([deploy/DEPLOY-LXI.md](../deploy/DEPLOY-LXI.md)); what is not yet verified there is listed in [LIMITATIONS.md](LIMITATIONS.md) |
| Real payments? | Out of scope; all methods are simulated ([LIMITATIONS.md](LIMITATIONS.md)) |

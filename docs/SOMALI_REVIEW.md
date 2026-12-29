# Somali wording review (Phase 5D)

The interface and emails are fully bilingual (English and Somali). Phase 5D
applied the corrections below, which were confirmed for this phase. It also
lists the phrases that a native Somali speaker should still check. **No native
speaker has reviewed the wording yet;** the uncertain list is a request for
review, not a claim that those phrases are wrong.

Rules followed:

- Only system-written text was changed. Names, products, serial numbers,
  IMEIs, references (`W-000001`, `CLM-000001`), notes and reasons typed by
  people are never translated or altered.
- Technical identifiers (API codes, field names, file names) stay in English.
- The English and Somali dictionaries keep exactly the same keys. There are
  314 keys in each, checked by `tests/frontend.html` ("translation key
  parity").

## Corrections applied (confirmed)

| Before | After | Where |
|---|---|---|
| Dooro furo cusub | Dooro fure cusub | Reset password email (button and text), profile and user screens ("fure sir cusub", "fure ku meel gaar") |
| Furaha sirta akoonkaaga | Furaha sirta ah ee akoonkaaga | Password emails and security notices |
| Daboolistu waxay bilaabataa | Dammaanaddu waxay bilaabataa | Warranty screens, emails, reports |
| Daboolistu waxay dhammaanaysaa | Dammaanaddu waxay dhammaanaysaa | Expiry reminders (screen and email) |
| Unugga cusub | Alaabta cusub | Replacement screens and emails (the replacement product) |
| Dhammaan u calaamadee la akhriyey | Dhammaan u calaamadee kuwo la akhriyey | Notification bell and centre ("Mark all read") |

Related forms changed for the same reason: "Daboolistu dhammaatay", "…maanta
ayay dhammaanaysaa", "…socotaa ilaa", "…bilaabatay laga bilaabo / ilaa", "…ma
bilaabmi karto" and "…u wareegtay alaab beddel ah" now start with
"Dammaanaddu". Likewise "Unugga beddelka", "Unugga la bixiyey" and "Unuggan
waxaa loo bixiyey beddel ahaan" now use "Alaabta" / "Alaabtan".

Kept on purpose:

- "daboolis" used as a noun for coverage in general.

Phase 6J: "unug" (a single physical stock unit) was replaced everywhere it
remained, 65 places across the warranty, repair, replacement, record, report,
picker, dashboard and notification screens. It now matches the catalog and
inventory screens: "qalab" (for example "Unugga asalka" became "Qalabka
asalka", "Unugyada" became "Qalabka"). For a handset the storefront says
"taleefan", and for a phone number it says "telefoon".

## Phrases for native-speaker review (uncertain)

Derived from the confirmed corrections (grammar agreement to check):

1. "Alaabta cusub waxay sidaa …": verb agreement with *alaabta*.
2. "Dammaanaddiisu …" (service screen, replacement summary): possessive
   agreement.
3. "… marka alaabta cusub diyaar noqoto" (emails): is *noqoto* natural here?
4. The "Dammaanaddu …" forms listed above, where the subject used to be
   *daboolistu*.

New in Phase 5D:

| English | Somali (current) |
|---|---|
| Today / Yesterday / Earlier this week / Older (notification groups) | Maanta / Shalay / Toddobaadkan hore / Kuwii hore |
| Preparing the scanner… | Baaraha waa la diyaarinayaa… |
| Your browser will ask to use the camera. The picture is read on this device only: nothing is recorded or uploaded. | Browser-kaagu wuxuu ku weydiin doonaa inuu isticmaalo kamaradda. Sawirka waxaa lagu akhriyaa qalabkan oo keliya: waxba lama duubo lamana diro. |
| Open the secure (https) address | Fur ciwaanka ammaanka ah (https) |
| This warranty is valid until {date}. | Dammaanaddan way shaqaynaysaa ilaa {date}. |
| This warranty ended on {date}. Repairs are no longer covered by it. | Dammaanaddan waxay dhammaatay {date}. Dayactirka hadda kuma jiro. |
| This product was replaced under warranty. The remaining coverage continues on the replacement product, which has its own card and code. | Alaabtan waxaa lagu beddelay dammaanadda. Dammaanadda haray waxay ku socotaa alaabta beddelka ah, oo leh kaar iyo koodh u gaar ah. |
| This code is not recognised. It may be mistyped, replaced by a newer code, or withdrawn. … | Koodhkan lama aqoonsan. Waxaa laga yaabaa in si khaldan loo qoray, koodh cusub lagu beddelay, ama la joojiyey. … |
| Cancel download | Jooji soo dejinta |
| Downloading… {size} received | Waa la soo dejinayaa… {size} ayaa la helay |
| Downloaded all {n} matching rows ({file}). | Waxaa la soo dejiyey dhammaan {n} saf ee u dhigma ({file}). |
| Download cancelled. No file was saved. | Soo dejinta waa la joojiyey. Fayl lama kaydin. |
| The download stopped before the end, so no file was saved. Try again. | Soo dejintu way istaagtay ka hor dhammaadka, sidaas darteed fayl lama kaydin. Mar kale isku day. |
| Need help? Contact the store where your product was registered, or your Dammaanad administrator. (emails) | Caawimaad ma u baahan tahay? La xiriir dukaanka aad ka diiwaangelisay alaabta ama maamulaha Dammaanad. |
| CSV column headings and status words (reports export) | Dammaanad, Macmiil, SKU, Summad, Nooc, Qayb, Lambarka taxanaha, IMEI, … Xaalad; Shaqaynaya, Dhacay, La buriyey, … (same words as the on-screen report) |

New in Phase 6C (storefront and product photos):

| English | Somali (current) |
|---|---|
| Cart / My orders / My warranties / Price | Dambiisha / Dalabyadayda / Dammaanadahayga / Qiimaha |
| In stock / Out of stock | Waa la heli karaa / Wuu dhammaaday |
| Add to cart / Buy now | Ku dar dambiisha / Hadda iibso |
| Store pickup / Delivery / Days left | Dukaanka kasoo qaado / Gaarsiin / Maalmaha haray (RC2: owner's spelling, see below) |
| Smartphones / Laptops (shop menu) | Taleefannada / Laabtoobyo |
| Photo of the {model}: front / back / back and front | Sawirka {model}: dhinaca hore / dhinaca dambe / dhinaca dambe iyo dhinaca hore |
| …on a shop display stand / held in a hand | …oo saaran istaandka bandhigga dukaan / oo gacan lagu hayo |
| …beside its box / resting on its box / still in its packaging film | …oo ag yaal sanduuqiisa / oo saaran sanduuqiisa / oo weli ku jira duubka baakadka |
| …with the S Pen / showing the lock screen | …oo uu la socdo qalinka S Pen / oo muujinaya shaashadda qufulka |
| Photo not yet available. This drawing is a placeholder, not the product. | Sawir weli lama hayo. Sawirkan waa meel-haye, ma aha alaabta. |
| Demonstration only: payments are simulated and no money moves. | Tijaabo keliya: lacag-bixintu waa jilid, lacagna ma dhaqaaqdo. |
| Photo credit (shown in the shop) — catalog photo form | Xuquuqda sawirka (waxaa lagu muujiyaa dukaanka) |

The terms in the first five rows come from the project brief. The rest are
new wording.

Earlier phases' review lists (still open) are in [web/README.md](../web/README.md):
"Somali wording" (Phase 5B) and "Somali wording added in Phase 5C".

## RC2: store pickup wording and terminology review

**Store pickup (owner's wording, applied).** The shop owner chose the wording
for the free pickup option:

| English | Somali |
|---|---|
| Store pickup — Free | Dukaanka kasoo qaado — Free |

"Free" is the same in both languages, as the owner wrote it. Before RC2 the
pickup option had five spellings across the shop, the staff screens and the
emails: "Dukaanka ka qaado: bilaash", "Dukaanka ka qaadasho", "Dukaanka ka
soo qaado bilaash", "Ka qaadasho bilaash" and "Dukaanka ka qaadashadu waa
bilaash". There is now one spelling:
- the option with its price is "Store pickup — Free" / "Dukaanka kasoo qaado — Free";
- the method's name alone is "Store pickup" / "Dukaanka kasoo qaado";
- the pickup fee is shown as "Free" in both languages;
- "Collect at the store in Boosaaso" is "Dukaanka Boosaaso kasoo qaado".

This applies to the checkout, order confirmation, home page, menu, staff order
page, delivery-zone settings, the order emails and the user manual. The
built-in delivery note on the home page now starts with the same words:
"Dukaanka kasoo qaado — Free. Kharashka gaarsiintu wuxuu ku xiran yahay
xaafaddaada, waxaana lagu tusayaa ka hor intaadan dalbin." (A note an
administrator already saved in Store settings is kept as it is.) Pickup costs nothing in the
API as well (`pickupFee` is `0.00`, which the automated tests check).

**Other corrections (applied):**
- "Xaalad qalab" (Condition, inventory filter and unit record) → "Xaaladda qalabka", the definite form that other labels use ("Xaaladda", "Lambarka dalabka").
- Password reset: "qalab kasta oo akoonkan ku jira / ku jiray" → "ku galsan / ku galsanaa", matching "Ku gal" (sign in) used everywhere else.

**Reviewed and kept:**
- "unug" no longer appears anywhere in the interface or the emails. "qalab" is used for a device throughout.
- "telefoon" for a phone number and "taleefan" for a handset stay as decided in Phase 6J.

**For native-speaker review:** "kasoo qaado" written as one word (the owner's
spelling; "ka soo qaado" is the separated form), and "ku galsan" for "signed in".

New error texts (RC2), also for native-speaker review:

| English | Somali (current) |
|---|---|
| You already have the most unpaid orders allowed. Pay for or cancel one of them first. | Waxaad haysataa tirada ugu badan ee dalabyo aan lacagtooda la bixin. Marka hore bixi lacagta mid ka mid ah ama jooji. |
| Your online orders that are not handed over yet already hold the most devices allowed. Collect or cancel an order first, or buy larger quantities at the store. | Dalabyadaada online ee aan weli laguu dhiibin waxay hayaan tirada ugu badan ee qalab la oggol yahay. Marka hore qaado ama jooji dalab, ama tiro badan ka iibso dukaanka. |
| Devices and warranties / Return until (printed order summary) | Qalabka iyo dammaanadda / Celin ilaa |

## RC3: labels from the owner and new texts

**Applied as the owner listed them** (shop menu, footer, buttons, page titles
and the staff screens that use the same words):

| English | Before RC3 | RC3 |
|---|---|---|
| Verify a warranty | Hubi dammaanad | Hubi dammaanadda |
| Create an account | Samee akoon | Isdiiwaangeli |
| Laptops | Laabtoobyo | Laabtoobyada |
| Offers (header menu, as written in the page before the script runs) | Dalabyo gaar ah | Qiimo-dhimis (the word the script, the footer and the offers page already used) |
| Contact (footer column) | Xiriir | Nala soo xiriir |
| Phone (footer contact line) | Telefoon | Na soo wac ("Call us") |

The pickup wording "Dukaanka kasoo qaado — Free" is unchanged.

**New texts in RC3, for native-speaker review:**

| English | Somali (current) |
|---|---|
| WhatsApp greeting (the owner's wording) | Salaan Dammaanad Electronics, waxaan rabaa faahfaahin dheeraad ah. |
| Second line on a product page | Alaabta: *product name*, then the product's link |
| Chat with us on WhatsApp (opens WhatsApp) | Nagala soo xiriir WhatsApp (wuxuu furayaa WhatsApp) |
| Chat on WhatsApp (tooltip) | Nagala soo xiriir WhatsApp |
| QR warranty verification (footer) | Hubinta dammaanadda QR |
| Pause animation / Play animation (footer button) | Jooji dhaqdhaqaaqa / Daar dhaqdhaqaaqa |
| Database compatibility (MariaDB 10.11) (dashboard) | Ku habboonaanta kaydka xogta (MariaDB 10.11) |

The English greeting is the owner's: "Hello Dammaanad Electronics, I would
like more information." Visitors can edit either greeting in WhatsApp before
sending it.

## RC4: account menu, Settings > Security and photo descriptions

The account menu keeps the existing labels: **Xogtayda** (My profile),
**Dejinta** (Settings), **Ka bax** (Sign out). "Beddel furaha sirta" is no
longer in the menu; it is now the title of the password section in
**Dejinta** > **Ammaanka**. The theme choices keep **Iftiin** (Light) and
**Madow** (Dark), now always in that order.

**New texts in RC4, for native-speaker review:**

| English | Somali (current) |
|---|---|
| Update password (button) | Cusboonaysii furaha sirta |
| Password and security (profile card) | Furaha sirta iyo ammaanka |
| Change your password in Settings, under Security. | Furaha sirta ka beddel Dejinta, qaybta Ammaanka. |
| Open security settings (button) | Fur dejinta ammaanka |
| Changing your password signs out your other devices. This device stays signed in. | Beddelka furaha sirta wuxuu kaa saarayaa qalabkaaga kale. Qalabkan wuu sii jirayaa. (unchanged from the earlier profile form) |
| Photo description, Galaxy S23 | Sawirka Samsung Galaxy S23 midabka Cream: dhinaca dambe, oo leh saddexdiisa kamarad |
| Photo description, MacBook Air M4 | Sawirka Apple MacBook Air 13-inch M4 midabka Silver: oo furan, laga eegayo dhinaca hore ee bidixda |
| Photo description, MacBook Pro 14-inch (2021) with M1 Pro (underside, photo review) | Sawirka Apple MacBook Pro 14-inch (2021) M1 Pro: dhinaca hoose, oo saaran gogol cawl ah ("dhinaca hoose" = underside, "gogol cawl ah" = grey mat) |
| Photo description, ThinkPad T14 Gen 2 (Intel) (photo review) | Sawirka Lenovo ThinkPad T14 Gen 2 (Intel) midabka Black: oo furan, miis saaran, laga eegayo xagga hore; qalabka sawirka ku jira wuxuu leeyahay kiiboodh Nordic ah ("the pictured unit has a Nordic keyboard"; "kiiboodh" = keyboard) |

Model names, colour names (Cream, Silver, Black) and the layout name "Nordic"
are not translated, as for the other photos.

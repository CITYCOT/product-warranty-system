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

- "Unugga asalka" (the original unit) and "unug" for an individual stock unit,
  where it refers to one physical item in the product catalogue.
- "daboolis" used as a noun for coverage in general.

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

Earlier phases' review lists (still open) are in [web/README.md](../web/README.md):
"Somali wording" (Phase 5B) and "Somali wording added in Phase 5C".

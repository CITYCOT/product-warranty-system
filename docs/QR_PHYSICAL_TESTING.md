# QR verification: manual checklist for real phones

Phase 5D. **No physical phone was tested during Phase 5D.** The automated tests
use synthetic QR codes and a synthetic camera (a canvas stream) in headless
Edge and Firefox (see "What is already automated" below). Real cameras,
autofocus, glare and mobile browser permission prompts can only be checked
by hand, with this list.

## Before you start

- The site is reachable over https from the phone: [HTTPS_SETUP.md](HTTPS_SETUP.md).
  On plain `http://<LAN address>` the camera is blocked by design; only the
  "camera needs a secure page" message, upload and typing can be checked there.
- Use test data only: a disposable database, or warranties you are allowed to
  print. Do not photograph or share real customers' QR cards.
- Prepare, as staff, on the computer:
  1. a new warranty (its QR card printed or shown full-screen on a second
     screen);
  2. a second warranty whose QR code you **reissue** after printing the first
     card (the printed card is now an "old" code);
  3. if available, a warranty that was **replaced** (its original card now
     reports "transferred") and one that has **expired**;
  4. one card printed at A4 size and one cut to card size.

Record each result as Pass / Fail / Not tested, with the phone model, OS
version and browser version.

## Checklist (do it on one Android phone with Chrome and one iPhone with Safari)

| # | Step | Expected |
|---|---|---|
| 1 | Open `https://<address>/lab3/web/?page=verify` | Page loads with no certificate warning; text fits the screen, no sideways scrolling |
| 2 | Read the camera card before tapping anything | "The camera is off" and the privacy note ("read on this device only: nothing is recorded or uploaded") |
| 3 | Tap **Start camera** | "Preparing the scanner…", then the browser's permission prompt |
| 4 | **Deny** the permission | A message explaining how to allow the camera; upload and typing still offered |
| 5 | Allow the camera in the browser settings, tap **Start camera** again | The **rear** camera starts (not the selfie camera) and the viewfinder shows |
| 6 | Scan the new warranty's card from 15–25 cm | Scanning stops by itself; "Valid warranty", the date in words, no owner name, phone number or serial number |
| 7 | Scan the **old** (reissued) card | "This code is not recognised… replaced by a newer code…" |
| 8 | Scan the **transferred** card, if available | "Warranty not active", explains that coverage continues on the replacement product |
| 9 | Scan the **expired** card, if available | "This warranty ended on <date>. Repairs are no longer covered by it." |
| 10 | Scan any non-Dammaanad QR code (for example a web link) | Explained as not a Dammaanad code; no navigation to that link |
| 11 | Tap **Stop camera** while scanning | Viewfinder closes; the phone's camera indicator turns off within a few seconds |
| 12 | Start the camera, then switch to another app and back | Scanning pauses when hidden, the camera is released, and it can be started again |
| 13 | Several cameras: change the camera in the list | The chosen camera starts |
| 14 | **Upload a photo of the QR code** (take a photo, or choose one from the gallery) | Same result as scanning |
| 15 | Type the code printed under the QR (with or without spaces) | Same result |
| 16 | Open the link from the QR with the phone's own camera app | Opens the verify page and shows the result; the address bar no longer shows `#token=…` afterwards |
| 17 | Switch to Somali (SO) and repeat 6 and 7 | All messages in Somali |
| 18 | Dark mode (moon button) | All text readable |
| 19 | Poor light, glare on a glossy card, small printed card | Note how reliably it reads (no fixed pass mark) |
| 20 | Open the page over plain `http://<LAN address>` | "Browsers allow the camera only on secure pages…" with upload and typing offered, plus a link to the https address when `APP_PUBLIC_URL` is https; no automatic redirect |

## Known limits to keep in mind

- QR decoding uses the browser's built-in BarcodeDetector when available.
  Otherwise it uses the bundled jsQR library (`web/assets/vendor/`). Older
  phones may scan slowly; upload and typing always work.
- iPhone: every browser on iOS uses Safari's engine, so the camera rules are
  Safari's.
- The scanner gives up after 30 seconds without a camera answer (for example
  when a permission prompt is ignored) and says so.

## What is already automated (not a replacement for this list)

- `tests/frontend.html` (Edge and Firefox): scanner steps preparing →
  requesting → scanning; rear-camera request without audio; every camera track
  stopped on Stop; a refused permission reported as "denied". These use a
  synthetic canvas camera, not a real one.
- `tests/e2e_replay.php` (Edge and Firefox), group `phase5d`:
  - public link verification, and the code removed from the address bar;
  - active, transferred and unknown codes against the real API; expired
    rendering with a stubbed answer;
  - camera privacy note; Somali at 412 px in dark theme.
- `tests/api_integration.php`: reissued codes stop working; expired, revoked
  and malformed codes; links built from the https `APP_PUBLIC_URL`.

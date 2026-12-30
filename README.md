# The Helping Hands — Rehabilitation Center website (PHP)

A premium, animated, single-page website for **The Helping Hands Rehabilitation Center**
(Dastagir Block-9, Federal B Area, Karachi) with an AI care assistant ("Hope") powered by Groq.

All wording is taken from `THE HELPING HANDS Profile_10pg.pdf` — nothing invented about the
clinic: no fake prices, statistics, certifications or testimonials.

---

## 1. Run it in 30 seconds (Windows)

Double-click **`start.bat`**.

It starts PHP's built-in server on <http://127.0.0.1:8080/> and opens your browser.
Press `Ctrl + C` in that window to stop.

* PHP 8.4 is bundled in `runtime/php` (with cURL, OpenSSL, mbstring and a CA bundle), so nothing
  has to be installed.
* If `php` is already on your PATH, `start.bat` uses that instead.

Manual start (same thing):

```powershell
cd "C:\Users\4star\Desktop\New folder (24)\the-helping-hands"
.\runtime\php\php.exe -S 127.0.0.1:8080 -t public router.php
```

---

## 2. What's inside

```
the-helping-hands/
├── public/                 <- web root (point your domain here)
│   ├── index.php           page assembly (12 partials)
│   ├── partials/           head, nav, hero, about, services, programs, journey,
│   │                       facilities, team (gallery/team/faq), booking, contact, footer, icons
│   ├── api/
│   │   ├── chat.php        streaming chat proxy (SSE) -> Groq
│   │   ├── booking.php     free slots (GET) + book (POST) for widget and form
│   │   └── contact.php     contact form: validate, rate-limit, log, optional email
│   ├── admin/
│   │   └── appointments.php  password-protected front desk (list/resend/cancel/CSV)
│   ├── assets/
│   │   ├── css/style.css   design system + all animation (~2.9k lines, no framework)
│   │   ├── js/main.js      reveals, split text, parallax, lightbox, accordion, form
│   │   ├── js/booking.js   public appointment picker (day/time chips + submit)
│   │   ├── js/chat.js      chat widget (streaming, markdown, quick replies)
│   │   └── img/            hero, about, 19 facility photos (grid + @2x), logo, icons
│   ├── .htaccess           security headers, caching, compression (Apache)
│   └── robots.txt, sitemap.php
├── app/
│   ├── Content.php         <- ALL site copy (edit here, site + bot stay in sync)
│   ├── Knowledge.php       chatbot system prompt, welcome text, quick replies
│   ├── Groq.php            streaming Groq client + tool calling (cURL, CA bundle aware)
│   ├── Booking.php         appointment diary, conflicts, .ics, confirmation e-mail
│   ├── BookingTools.php    check_availability / book_appointment tool schemas
│   ├── GoogleCalendar.php  service-account JWT -> freeBusy + event insert
│   ├── Mailer.php          raw SMTP (ssl/starttls) -> mail() -> log fallback
│   ├── RateLimit.php       file-based limiter for chat + contact + booking
│   └── Env.php, helpers.php, bootstrap.php
├── storage/                leads.jsonl, appointments.jsonl, rate-limit files
├── runtime/php/            portable PHP 8.4 (local preview only)
├── .env                    your keys (never commit / never ship)
├── router.php              router for the built-in server
├── CALENDAR-SETUP.md       Google Calendar + SMTP setup for appointment booking
└── start.bat
```

---

## 3. The chatbot ("Hope")

* Floating button bottom-right, lime accent, pulsing ring — opens a panel with a typing
  indicator, streaming answers, quick-reply chips and session memory.
* It is grounded **only** in `app/Content.php` (services, programs, journey, facilities, team,
  contact details) and has hard rules: no diagnosis, no dosages, no invented prices or bed
  availability, emergencies are redirected to the phone number, it stays on topic and never
  reveals its instructions.
* It replies in English, Urdu or Roman Urdu, whichever the visitor uses.
* If the AI is unreachable, the widget degrades to a "call us" message.

Flow: `chat.js` -> `public/api/chat.php` -> `app/Groq.php` -> `https://api.groq.com`.
The key never reaches the browser.

`.env` settings:

```ini
GROQ_API_KEY="gsk_..."
GROQ_MODEL="openai/gpt-oss-120b"
GROQ_MODEL_FALLBACK="openai/gpt-oss-20b"   # used automatically if the first model is retired
CHAT_ENABLED=true
```

See which models your key may use:

```powershell
curl.exe -s https://api.groq.com/openai/v1/models -H "Authorization: Bearer gsk_..."
```

Guards: 12 turns of context max, 2 000 characters per message, 40 requests / 10 min per IP,
escaped output, and injection rules in the system prompt.

---

## 3a. Offline mode — the assistant with no API at all

The chat can run **without Groq, without any key, without internet**. `app/LocalBrain.php` answers
from the clinic's own content (`Content::*` + `.env` settings) and runs the **same appointment flow**:
real free slots → name/e-mail/phone → book → confirmation e-mail → Google Calendar event.

Three ways to use it:

| `.env` | Behaviour |
|---|---|
| `CHAT_MODE="auto"` (default) | Groq when a key is set — and if the AI is missing, down, or rate-limited, the offline assistant answers instead of failing |
| `CHAT_MODE="local"` | never calls the API at all (zero cost, works on a disconnected server) |
| `CHAT_MODE="groq"` | API only (the old behaviour) |

Deleting `GROQ_API_KEY` also switches it to offline automatically.

What it handles locally: greeting · services · treatment programmes (heroin, alcohol, cannabis,
cocaine, ice/meth, prescription) · counseling areas · the 6-stage journey · facilities · team ·
contact numbers and address · opening hours · family support · confidentiality · emergencies ·
fees questions · refusal of medical/dosage advice · thanks/bye · **and the full booking flow**
(including "wrong password"-style edge cases: a slot taken at the last second offers alternatives).

Languages: answers in English, or Roman Urdu when the message is Urdu
(`kahan hai aap ka center?` → *"Aap hum se 0303-2748314 ya 0303-2243644 par rabta kar sakte hain…"*).

What it does **not** do (that's why the AI version exists): free-form conversation, unusual
phrasings, multi-topic questions, summarising, or anything outside the clinic's own information.

Test it without touching your live config:

```powershell
# 1. whole conversation, offline, no booking written:
.\the-helping-hands\runtime\php\php.exe _build\test_local_brain.php --dry

# 2. classification report (which intent wins for a sentence):
.\the-helping-hands\runtime\php\php.exe _build\local_brain_probe.php "how much do you charge?"

# 3. the real HTTP path with the key removed: set GROQ_API_KEY="" then
node _build\chat_booking_test.js http://127.0.0.1:8080
```

Verified end-to-end with an empty `GROQ_API_KEY`: slots offered → details parsed → **booked
`HH-FA8579`, e-mail sent, Google event created** (`engine: local` in the SSE stream).

---

## 3b. Appointment booking (chat + Google Calendar + e-mail)

The assistant can book real appointments. Full setup: **`CALENDAR-SETUP.md`**.

* **Free slots** come from Google Calendar (`freeBusy`) when a service account is configured;
  otherwise from the clinic hours in `.env` (`BOOKING_OPEN`, `BOOKING_CLOSE`, `BOOKING_DAYS`,
  `BOOKING_SLOT_MINUTES`) minus everything already booked on the site.
* **In the widget**: the model calls `check_availability`, and the free times are also rendered as
  tappable chips; after confirmation it calls `book_appointment` and a green confirmation card
  appears with the reference.
* **On confirmation** the appointment is re-validated (no double booking), inserted into the
  calendar, written to `storage/appointments.jsonl`, and a branded e-mail **with an `.ics` invite**
  goes to the client; the front desk (`NOTIFY_EMAIL`) gets a copy.
* **The model cannot invent times** — it only sees what the diary tool returns, and it must collect
  name, e-mail and phone before booking.

| Endpoint / file | Purpose |
|---|---|
| `post /api/chat.php` | streams `slots` / `booked` events during the tool loop |
| `get /api/booking.php?days=5` | free slots (JSON) for the widget or a form |
| `get /api/booking.php?action=slots&days=14&limit=400` | the full picker feed (all days) |
| `get /api/booking.php?action=day&date=Y-m-d` | free slots for one day |
| `post /api/booking.php` | book directly (CSRF token + rate limit) |
| `app/Booking.php` | diary rules, conflicts, ICS, confirmation e-mail |
| `app/GoogleCalendar.php` | service-account JWT → freeBusy + event insert |
| `app/Mailer.php` | raw SMTP (ssl/starttls) → `mail()` → log |
| `app/BookingTools.php` | the two tool schemas + runner |

`storage/appointments.jsonl` is the local diary and audit log (one JSON object per line);
`storage/booking-errors.jsonl` records any Google failure so bookings never fail silently.

**Operational scripts** (all in `_build/`, run with `runtime\php\php.exe`):

| Script | What it does |
|---|---|
| `booking_status.php` | read-only overview: mode, Google, SMTP, next slots, stored count |
| `check_google.php` | pinpoints a Google problem: file → JSON → key → token → freeBusy (`--write` also inserts + deletes a test event) |
| `google_wire.php` | one command: validates the key file, writes `GOOGLE_SA_JSON` + `GOOGLE_CALENDAR_ID` into `.env`, then runs the live test |
| `resend.php` | lists appointments, or `resend.php HH-XXXXXX` re-sends one confirmation |
| `test_booking.php` | books a slot end-to-end (creates a real record) |
| `send_test_confirmation.php` | sends one confirmation to a given address, then removes the record |
| `forget.php HH-XXXXXX` | deletes test records from the diary |
| `cancel.php HH-XXXXXX` | cancels an appointment **and deletes its Google Calendar event** |
| `mail_headers.php [--send=addr]` | shows the mail headers we transmit (deliverability check) |
| `google_wire.php --cal=ID` | validates the key file, writes both `.env` values, then tests |
| `google_e2e.php` | full proof: blocker blocks a slot → book → event in Google → cancel → event gone |
| `google_capabilities.php` | prints the calendar metadata, the share list and our exact role |

---

## 3c. Front-desk appointments page

`/admin/appointments.php` — protected by `ADMIN_PASSWORD` in `.env`
(leave it empty and the page politely switches itself off).

* Sign-in page with rate-limited attempts (6 per 15 min per IP).
* Totals: all / upcoming / cancelled, and which diary source is in use.
* Table of every appointment: when, patient, contact, topic, whether the confirmation
  was e-mailed, and status.
* **Resend** the confirmation (rebuilds the e-mail **and** the `.ics` from the stored record).
* **Cancel** an appointment — the record is marked cancelled and **the slot becomes
  available again** (and the Google Calendar event is deleted when Calendar is connected).
* **Export CSV** of the whole diary.

`storage/mail-sent.jsonl` records every outbound message (`at`, `to`, `subject`,
`transport`, `ok`), so it is always clear who received what.

---

## 3d. Public booking section (`#book`, "Book a visit in a few taps")

Between *Inside the center* and *Contact* there is a self-service picker for visitors who would
rather not chat. It is pure PHP + vanilla JS (`public/partials/booking.php`,
`public/assets/js/booking.js`) and uses the same engine as the widget, so a booking made here is
identical: same conflict checks, same `.ics` e-mail, same front-desk record.

* **Step 1** - day chips built from the diary (11-14 days ahead, weekends skipped per `BOOKING_DAYS`).
* **Step 2** - time chips for the chosen day; nothing is preselected, so nobody books by accident.
* **Step 3** - name, e-mail, phone, topic (from `Content::interests()`), optional note and a consent
  tick; the submit button stays disabled until a slot is chosen **and** consent is given.
* Client-side checks mirror the server; the server verdict is still final (`422` per field,
  `409` for a slot taken in the meantime - the picker then reloads the diary automatically).
* The section is **lazy**: `IntersectionObserver` fetches the diary only when it is ~500 px away,
  so it costs nothing on page load. Without JS it degrades to the phone number in the lead text.
* Honeypot (`website`) + CSRF token + rate limit (8 bookings/hour/IP) are the same as everywhere else.

`_build/check-booking.js` drives it in a real headless browser and prints three steps
(diary loaded -> slot selected -> validation) plus a screenshot; pass a viewport to test mobile:

```
node _build\check-booking.js http://127.0.0.1:8080/ 390 844
```

---

## 4. Contact form

* Fields: name, phone, optional email, topic, message, consent + invisible honeypot + CSRF token.
* Server-side validation returns per-field errors and the UI highlights them.
* Every enquiry is appended to `storage/leads.jsonl` (one JSON object per line), so nothing is
  lost even without a mail server. Set `CONTACT_EMAIL` in `.env` to also send it with `mail()`.

---

## 5. Editing content

Everything the visitor reads comes from `app/Content.php`:

```php
Content::services()        // 5 services
Content::treatmentAreas()  // addiction areas of support
Content::counselingAreas() // 8 counseling areas
Content::journey()         // 6 recovery stages
Content::facilities()      // 12 amenities
Content::team()            // names + designations
Content::faq()             // accordion + chatbot context
```

Change a phone number once in `Content::PHONES` and it updates the header, hero, contact block,
footer, chatbot prompt and the fallback message.

Photos live in `public/assets/img/` (`hero.jpg`, `about.jpg`, `gallery-01..19.jpg` plus the
matching `@2x` files used by the lightbox). Replace a file keeping the same name and ratio.

---

## 5b. Logo & colour palette

The site uses the real logo artwork (SVG) in four places:

| File | Used by |
|---|---|
| `assets/img/logo.svg` | full lockup with name + tagline — the white plate in the footer |
| `assets/img/logo-mark.svg` | emblem (hands + three figures + arc) — header plate and the preloader |
| `assets/img/logo-badge.svg` | figures + arc only — the chat assistant avatar |
| `assets/img/favicon.svg` · `apple-touch-icon.png` · `icon-512.png` | browser tab, iOS home screen, PWA/Android |

The logo needs a white background (its hands are dark navy with white separations), so it always
sits on a white plate — header, footer, chat header and preloader.

Every colour in `style.css` is taken from the logo hexes:

| Logo element | Logo colour | Site token / use |
|---|---|---|
| Name + tagline (darkest weight) | navy `#0b1c7c` | `--ink` — headings, buttons, Stats strip, chat launcher |
| Hands | hands navy `#0a2896` | `--ink-2` — gradient partner for `--ink` |
| Deepest surface | `#071457` | `--deep` — Programs, Contact, Footer, preloader |
| Centre figure (focal) | royal blue `#1479e8` | `--royal` — hero "joy" word, visitor's chat bubbles, one hero glow |
| Left figure (calm, care) | teal `#04b0b6` | `--sage` (`#009ea4` for small icons — contrast) — check marks, icons, tints |
| Right figure (energy, growth) | lime `#4cb914` | `--gold` — CTAs, eyebrows, section numbers, progress, chat send |
| Lime tints | `#8ad84d` / `#377d0e` | `--gold-2` (on navy) / `--gold-3` (AA on white) |
| Arc + bottom swoosh | green `#0f9b1a` | drawn in the logo; used as the success accent |
| Background | white `#ffffff` | `--paper` (base) with `--cream` `#f2f5fb` for the faint alternation |

Two helper scripts regenerate the artwork if the logo file changes:
`_build/patch_svgs.py` (intrinsic sizes + `xlink` fallbacks) and `_build/make_icon.js`
(renders the PNG touch icons with headless Edge).

---

## 5c. Share a preview link on the internet (Cloudflare Tunnel)

For showing the site to someone outside this PC, `cloudflared` publishes the local PHP server
through Cloudflare over an outbound HTTPS connection — **no port forwarding, no static IP, no
router changes**.

**Easiest:** double-click **`tunnel.bat`**. It starts the site on :8080, then prints a public link:

```
+----------------------------------------------------------------------------------+
|  Your quick Tunnel has been created! Visit it at (it may take some time to be     |
|  reachable):                                                                     |
|  https://resume-features-lambda-cookie.trycloudflare.com                         |
+----------------------------------------------------------------------------------+
```

* Keep the window open — closing it (or Ctrl+C) kills the public link.
* Close the minimised **"HH site"** window to stop the local server.
* The bundled binary lives at `runtime\cloudflared.exe` (copy it there once if missing).

**What still works through the tunnel** (verified): the whole site, CSS/JS/images, the booking
section, the chat (`/api/chat.php`), the appointments API (still `source: google`, so the real
calendar), and the front-desk page at `/admin/appointments.php`.

### Caveats — a quick tunnel is for demos, not production

* The URL is **random and changes** every time you restart it.
* Cloudflare's free quick tunnels are best-effort; they can be slow or rate-limited under traffic.
* **Anyone with the link** can open the site and book an appointment, and the chat spends your
  Groq credits (rate limits apply: 40 chat messages / 10 min per IP, 8 bookings / hour per IP).

Before sharing a link widely:

1. change `ADMIN_PASSWORD` in `.env` from the generated one,
2. rotate the Gmail app password (it has appeared in a chat transcript),
3. consider `CHAT_MODE="local"` if you do not want any API spend while the link is public.

### For a permanent link (own domain)

A *named* tunnel gives you e.g. `https://appointments.thehelpinghands.pk` that never changes:

```powershell
cloudflared tunnel login                                  # browser: pick your domain
cloudflared tunnel create helping-hands
cloudflared tunnel route dns helping-hands appointments.thehelpinghands.pk
cloudflared tunnel run --url http://127.0.0.1:8080 helping-hands
```

Better still, deploy to real hosting (section 6) — then nothing depends on this PC being on.

---

## 6. Deploying to a real host (cPanel / shared / VPS)

1. Point the domain's document root at `the-helping-hands/public`.
   If your host forces the project root as web root, move `public/*` up one level and change
   `require __DIR__ . '/../app/bootstrap.php'` in `index.php`, `api/chat.php`, `api/contact.php`
   and `sitemap.php` to the new relative path.
2. Requires PHP 8.1+ with `curl`, `openssl`, `mbstring`, `json`. No database, no composer.
3. Set `.env`: `APP_DEBUG=false`, the real `GROQ_API_KEY`, `CONTACT_EMAIL`, and `SITE_BASE`
   (empty for a domain root, `/sub-folder` otherwise).
4. Make `storage/` writable by PHP (755/775).
5. Install an SSL certificate — the page already loads Google Fonts over HTTPS.
6. `.htaccess` already adds security headers, caching and compression.

---

## 7. Rotate the API key

The Groq key used while building this was pasted into a chat window, so treat it as public:

1. Open <https://console.groq.com/keys>, **revoke** the old key, create a new one.
2. Paste the new key into `.env` (`GROQ_API_KEY`) — never into `.js`, HTML or a commit.

---

## 8. Accessibility & performance notes

* Skip link, semantic landmarks, visible focus rings, ARIA on menu/accordion/lightbox/chat,
  `aria-live` chat log, keyboard support (Esc / arrow keys) in the lightbox.
* `prefers-reduced-motion` disables parallax, split text, marquee, custom cursor and counters.
* Images are pre-sized and lazy-loaded (the hero is preloaded).
* No frameworks, no jQuery, no icon font: one CSS file, two small JS files.

---

## 9. Troubleshooting

| Symptom | Fix |
|---|---|
| Chat says "I am having trouble connecting" | Check `.env` key and `GROQ_MODEL`; read `storage/chat-errors.jsonl` |
| SSL / certificate error from PHP | Keep `runtime/php/extras/ssl/cacert.pem` or set `CA_BUNDLE` in `.env` |
| Fonts don't load offline | Expected — the site falls back to Georgia / system-ui |
| Port 8080 is busy | `.\runtime\php\php.exe -S 127.0.0.1:8090 -t public router.php` |
| Contact form says "session expired" | Cookies blocked — the CSRF check needs the session cookie |
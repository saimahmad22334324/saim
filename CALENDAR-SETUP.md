# Appointment booking — Google Calendar + e-mail setup

The chatbot can check the diary and book appointments. Everything works in two stages:

* **Stage 1 (works immediately, no setup):** slots come from the clinic's opening hours
  (`BOOKING_OPEN` / `BOOKING_CLOSE` / `BOOKING_DAYS`), minus anything already booked on the site.
  Great for testing and for going live before Google is connected.
* **Stage 2 (full setup):** availability is read from **Google Calendar** (`freeBusy`) and every
  confirmed appointment is inserted there as an event. The client gets a confirmation e-mail with
  an `.ics` invite, and the front desk gets a copy.

Check which stage you are on: `BOOKING_MODE="auto"` = Google when credentials are present,
otherwise local. Force it with `"google"` or `"local"`.

---

## ⚠️ First: an API key is not enough

A Google **API key** (`AIza...`) identifies an *application* for **public** data (Maps, YouTube,
public calendars). It cannot act for a person, so it cannot read/write someone's private calendar
or send mail. Google answers exactly that:

```
GET https://gmail.googleapis.com/gmail/v1/users/me/profile?key=AIza...
-> 401  "API keys are not supported by this API. Expected OAuth2 access token or other
         authentication credentials that assert a principal."

GET https://www.googleapis.com/calendar/v3/calendars/primary/events?key=AIza...
-> 404  Not Found
```

Use one of these instead:

| Goal | Correct credential | Where it goes |
|---|---|---|
| Read/write the clinic calendar from the website | **Service account JSON key** + share the calendar with it | `GOOGLE_SA_JSON` (file), `GOOGLE_CALENDAR_ID` |
| Read/write the calendar **and** send mail as a personal Gmail | **OAuth 2.0 client** (client id + secret) + one-time consent → refresh token | requires a "Connect Google" flow in the app (not built yet) |
| Send mail only (simplest) | **App password** for the mailbox, over SMTP | `SMTP_USER` / `SMTP_PASS` |

An exposed API key is still worth cleaning up: the one pasted into any chat should be
**deleted or restricted** (Cloud Console → Credentials → API restrictions + HTTP referrer/IP
restrictions) because unrestricted keys can be abused for quota and billing.

Run either diagnostic at any time (both are read-only):

```powershell
cd "C:\Users\4star\Desktop\New folder (24)"
.\the-helping-hands\runtime\php\php.exe _build\booking_status.php   # overview
.\the-helping-hands\runtime\php\php.exe _build\check_google.php     # step-by-step Google test
```

---

## A. Google Calendar (service account — no per-user login)

**Where:** Google Cloud Console (the same place your `AIza...` API key came from).
Reuse that project — check <https://console.cloud.google.com/apis/credentials> and pick it in the
project selector at the top.

| Step | Page |
|---|---|
| 1. Enable the API | <https://console.cloud.google.com/apis/library/calendar-json.googleapis.com> → **Enable** |
| 2. Create the robot account | <https://console.cloud.google.com/iam-admin/serviceaccounts> → **Create service account** |
| 3. Download its key | open the account → **Keys** → **Add key** → **Create new key** → **JSON** |
| 4. Share your calendar | Google Calendar → *Settings and sharing* → *Share with specific people* |

Then:

1. Open <https://console.cloud.google.com/> → create (or pick) a project.
2. **APIs & Services → Library →** enable **Google Calendar API**.
3. **IAM & Admin → Service Accounts → Create service account**
   (name it e.g. `website-booking`), then **Done**.
4. Open the new service account → **Keys → Add key → Create new key → JSON**.
   A `.json` file downloads — this is your `GOOGLE_SA_JSON`.
   Keep it **outside** `public/` (the project's `storage/` folder is fine).
5. Copy the service account e-mail (looks like
   `website-booking@your-project.iam.gserviceaccount.com`).
6. In **Google Calendar** (the calendar the clinic uses): *Settings and sharing → Share with
   specific people* → paste that e-mail → permission **"Make changes to events"** → Send.

   When Google offers you these three choices, pick the **first**:

   | Option | Use it? |
   |---|---|
   | **Make changes (see private events as free/busy)** | ✅ **pick this** — writer role (`writerWithoutPrivateAccess`); private entries stay private, we only see them as *busy* |
   | Make changes and see all event details | works, but exposes private event titles |
   | Make changes and manage sharing | more than the website needs |

   A read-only share (or a stale cache) shows up as
   `insertEvent failed: You need to have writer access to this calendar.`
7. Get the calendar id: same page, *Integrate calendar → Calendar ID*
   (looks like `abc123@group.calendar.google.com`, or your Gmail address for the primary calendar).
8. Put both values in `.env`:

```ini
BOOKING_MODE="google"
GOOGLE_SA_JSON="C:/Users/4star/Desktop/New folder (24)/the-helping-hands/storage/google-service-account.json"
GOOGLE_CALENDAR_ID="abc123@group.calendar.google.com"
```

9. Test it:

```powershell
cd "C:\Users\4star\Desktop\New folder (24)"
.\the-helping-hands\runtime\php\php.exe _build\check_google.php --write
```

Expected output ends with:

```
  [ OK ] OAuth token obtained (valid ~3599s)
  [ OK ] freeBusy works - 0 busy block(s) in the next 2 days
Write test (insert + delete a 15-minute event)
  [ OK ] event inserted (id abc123xyz)
  [ OK ] event deleted again - nothing left behind

Everything is wired. Booking mode: google
```

Then a real booking shows `mode: google` / `calendar: google` and the event appears in your
calendar. (`_build\test_booking.php` books a slot end-to-end, but leaves a record behind —
use `_build\forget.php HH-XXXXXX` afterwards.)

**Shortcut:** if the key file is already in `storage\google-service-account.json`, one command does
steps 7-9 for you (writes both `.env` values, then runs the read + write test):

```powershell
.\the-helping-hands\runtime\php\php.exe _build\google_wire.php --cal=abc123@group.calendar.google.com
```

> The access token is cached in `storage/google-token.json` (about 55 minutes).
> Errors are appended to `storage/booking-errors.jsonl`.

---

## B. Outgoing e-mail (SMTP)

The mailer speaks plain SMTP (SSL or STARTTLS, `AUTH LOGIN`) — no library needed.

**Gmail (quickest for testing):**

1. Turn on 2-Step Verification on the Google account.
2. <https://myaccount.google.com/apppasswords> → create an app password for "Mail".
3. In `.env`:

```ini
SMTP_HOST="smtp.gmail.com"
SMTP_PORT=465
SMTP_SECURE="ssl"
SMTP_USER="your.address@gmail.com"
SMTP_PASS="the 16 character app password"
MAIL_FROM="your.address@gmail.com"
MAIL_FROM_NAME="The Helping Hands"
NOTIFY_EMAIL="front-desk@thehelpinghands.pk"
```

**cPanel / Zoho / Outlook:** use the host, port and credentials from the mailbox provider
(`SMTP_SECURE="tls"` with port `587` when they require STARTTLS).

If SMTP is left empty the booking still succeeds, the mail is written to `storage/mail.log`, and
the chatbot tells the visitor the team will confirm by phone.

### Deliverability (why mail can land in spam)

Two things in the original setup pushed mail towards the spam folder, both now fixed:

| Problem | Fix |
|---|---|
| `Message-ID` and `EHLO` used `localhost` / `127.0.0.1` (the dev server's host) | `Mailer::domain()` now uses `MAIL_DOMAIN`, else the `MAIL_FROM` domain, else a real dotted host — never an IP |
| No `Reply-To` | added (`MAIL_FROM`) |

Remaining advice:

* **Do not use the same address for From and To while testing** — a self-addressed copy of an
  HTML message with an attachment is exactly what Gmail's classifier dislikes. Test with a
  different mailbox (or a `+alias`, then check Inbox *and* Spam).
* In Gmail, open the message → **Not spam**, and add the sender to **Contacts**. Gmail learns
  quickly per sender.
* Avoid bursts: sending 10+ identical messages within minutes (as happens during testing) lowers
  the temporary reputation of the account.
* **Best long-term fix:** send from a mailbox on your own domain (e.g.
  `appointments@thehelpinghands.pk`) and publish these DNS records — then every receiver can
  verify you cryptographically:

```
; SPF - authorise the mail host
thehelpinghands.pk.        TXT  "v=spf1 include:_spf.google.com ~all"     ; or your host's include

; DKIM - your mail host gives you the value (cPanel/Zoho/Google Workspace)
<selector>._domainkey.thehelpinghands.pk.  TXT  "v=DKIM1; k=rsa; p=MIIB..."

; DMARC - policy + reports
_dmarc.thehelpinghands.pk. TXT  "v=DMARC1; p=none; rua=mailto:you@thehelpinghands.pk"
```

Set `MAIL_DOMAIN="thehelpinghands.pk"` in `.env` so the Message-ID uses that domain too.

Check what we transmit at any time, and optionally send a live test:

```powershell
.\the-helping-hands\runtime\php\php.exe _build\mail_headers.php
.\the-helping-hands\runtime\php\php.exe _build\mail_headers.php --send=you@example.com
```

Verify the mailer without sending anything real — run a local sink:

```powershell
py -3.12 _build\fake_smtp.py          # terminal 1: listens on 127.0.0.1:1025, writes _build/mail-inbox/*.eml
# in .env: SMTP_HOST="127.0.0.1", SMTP_PORT=1025, SMTP_SECURE="none"
.\the-helping-hands\runtime\php\php.exe _build\test_booking.php
```

---

## C. How the chatbot books

1. Visitor: "I want to book an appointment."
2. Bot asks what it is for, then calls **`check_availability`** → the tool reads Google Calendar
   free/busy (or clinic hours) and returns the truly free slots. The widget also shows them as
   tappable chips.
3. Bot collects full name, e-mail and phone, reads the details back and asks for confirmation.
4. On "yes" it calls **`book_appointment`** → the slot is re-validated (a race cannot double-book),
   the Google Calendar event is created, the record is appended to `storage/appointments.jsonl`,
   the client gets the confirmation e-mail + `.ics`, and the front desk gets a copy.
5. Bot replies with the reference (`HH-XXXXXX`), the date/time and a note to check the inbox.

Everything the bot can see is what the tools return — it can never invent a time.

---

## D. Tuning the diary

| Setting | Meaning |
|---|---|
| `BOOKING_SLOT_MINUTES` | length of one appointment (30 by default) |
| `BOOKING_OPEN` / `BOOKING_CLOSE` | clinic hours, e.g. `09:00` / `18:00` |
| `BOOKING_DAYS` | open days, e.g. `mon,tue,wed,thu,fri,sat` (use `sun` if open) |
| `BOOKING_LEAD_HOURS` | earliest bookable slot = now + this many hours |
| `BOOKING_HORIZON_DAYS` | how far ahead slots are offered (14 days) |
| `BOOKING_LOCATION` | address printed in the e-mail and the calendar event |

Blocked times (staff meetings, holidays) are handled the Google way: put them in the calendar —
`freeBusy` automatically hides those slots.
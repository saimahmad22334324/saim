# Permanent Cloud Hosting Setup

This project is ready for permanent Docker hosting on **Render** (free tier), **Railway**, or **Fly.io** — without uploading your `.env`, `runtime/`, or local logs.

## Option A: Deploy to Render (Free, Permanent HTTPS URL)

1. **Create a GitHub repository** (private is recommended) and push `the-helping-hands`:
   ```powershell
   cd "c:\Users\4star\Desktop\New folder (24)\the-helping-hands"
   git init
   git add .
   git commit -m "Initial deploy"
   git branch -M main
   git remote add origin https://github.com/<your-username>/the-helping-hands.git
   git push -u origin main
   ```
   *(Your `.env`, `storage/*.json`, `storage/*.jsonl`, and `runtime/` are already ignored by `.gitignore`.)*

2. **Connect to Render**:
   - Go to https://dashboard.render.com → **New** → **Blueprint**
   - Select your `the-helping-hands` GitHub repository (Render reads `render.yaml` automatically).
   - Fill in the secret values when prompted (from your local `.env`):
     - `GROQ_API_KEY` (optional — falls back to offline assistant if empty)
     - `SMTP_HOST`, `SMTP_USER`, `SMTP_PASS`, `MAIL_FROM`, `NOTIFY_EMAIL`, `CONTACT_EMAIL`
     - `ADMIN_PASSWORD` (use a strong password for `/admin/appointments.php`)
     - `GOOGLE_CALENDAR_ID` (if using Google Calendar)
     - **Google Service Account JSON**: on Render, add it as a **Secret File** at `/var/www/html/storage/google-service-account.json` and set `GOOGLE_SA_JSON` to `storage/google-service-account.json`.

3. **Redeploy anytime**:
   Whenever you make changes here (e.g., photos or text), just tell me to push it — or run:
   ```powershell
   git add .
   git commit -m "Update site"
   git push
   ```
   Render automatically rebuilds and updates your live URL within ~1 minute.

> **Note on Render's free tier:** The free web service spins down after 15 minutes of inactivity (takes ~30s to wake on the next visit), and local `storage/*.jsonl` files reset on redeploy. Google Calendar + SMTP keep all bookings permanently safe. If you need 24/7 instant wake + persistent local logs, upgrade to Render Starter or attach a persistent disk at `/var/www/html/storage`.

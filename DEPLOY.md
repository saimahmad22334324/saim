# Permanent Cloud Hosting (Paste Secrets & Go)

This project is ready for permanent Docker hosting — **no Secret File uploads required**, because `GOOGLE_SA_JSON` accepts a file path, raw JSON, **or** single-line base64 directly in the environment variable.

## Step 1: Prepare your paste-ready secrets (local only)

On your PC (outside the Git repo), run:

```powershell
powershell -ExecutionPolicy Bypass -File "..\_build\make-cloud-env.ps1"
```

This creates `_build\cloud.env.txt` with all your configured keys — and automatically encodes `storage/google-service-account.json` into a single-line base64 `GOOGLE_SA_JSON` value. **Never commit or share `_build\cloud.env.txt`.**

---

## Option A: Render **Web Service** (uses your GitHub repo)

> Use **Web Service** (not Blueprint) and choose **Free (`$0/month`)**.

1. Go to https://dashboard.render.com → **New +** → **Web Service**.
2. Select **`saimahmad22334324/saim`**, Branch = **`main`**, Language = **`Docker`**, Instance Type = **`Free`**.
3. Under **Environment Variables**, click **Add from .env** and paste the contents of `_build\cloud.env.txt`.
4. Click **Create Web Service**. After ~1–2 minutes, your permanent `https://...onrender.com` URL is live!

## Option B: Hugging Face Spaces (100% Free, No Card Ever)

1. Go to https://huggingface.co → **Spaces** → **Create new Space**.
2. Select **Docker** SDK + **CPU basic (Free)**.
3. Add the contents of `_build\cloud.env.txt` under **Settings → Variables and secrets**.
4. Give your Space URL to deploy (uses the same `Dockerfile` with `PORT=7860`).

---

## Updating the live site later

Whenever you change photos or text here, just say **"put it"** (or run):

```powershell
git add .
git commit -m "Update site"
git push
```

Your cloud host automatically rebuilds and updates within ~1 minute.

> **Free-tier note:** Render free services sleep after 15 min of inactivity (~30s wake on first visit), and local `storage/*.jsonl` files reset on redeploy. Google Calendar + SMTP keep every booking permanently safe.

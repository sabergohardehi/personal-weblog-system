# Personal Site Kit — v0.04

Generic bilingual personal site with blog and file-based CMS.  
Install on **any domain** — no personal names or URLs baked in.

**Kit by Saber Gohardehi** — attribution shown in the installer only.

## Requirements

- Node.js 18+
- Writable `data/` directory

## Fresh install

1. Upload and unzip `main.zip` to your domain folder (`server.js` at app root).
2. In cPanel → **Setup Node.js App** → create app → **Run NPM Install** → **Start**.
3. Open your domain in the browser → **installer** appears automatically.
4. Follow the bilingual (EN/FA) steps:
   - Confirm server setup (upload, npm, restart)
   - Confirm domain (auto-detected)
   - Enter site name, tagline, admin password, accent color
   - Optional: hero background, profile initials
5. **Save the admin URL** shown at the end — it is randomly generated (e.g. `/p/a8f3k2x1`).

The installer writes `.env` and `data/config.json` for you. Restart Node app if prompted.

## After install

| URL | Purpose |
|-----|---------|
| `/` | Home |
| `/blog` | Blog |
| `/p/xxxxxxxx` | Admin console (your unique path) |

Admin tabs: **Text** · **Cards** · **Blog** (with live preview) · **Images** · **Theme** · **Style** · **Messages**

## Theme

- **Accent color** — site-wide buttons, links, highlights (`Theme` tab or installer)
- **Hero background** — optional full-width image on home hero
- **Custom CSS** — extra rules in `Style` tab

## Data layout

```
data/
├── config.json     # installed flag, admin path, domain
├── site.json       # Content, theme, backgrounds, cards
├── custom.css      # Extra CSS
├── blog/           # Posts as JSON
├── messages/       # Contact form
└── uploads/        # Images
```

## Upgrading from v0.03

Existing sites with content or a `.env` file are **auto-migrated** on first boot (keeps `/p/sg-console` if already in use).

## Local dev

```bash
cp .env.example .env   # or run /install on first visit
npm install
npm start
```

If `config.json` has `"installed": false`, visit `/install`.
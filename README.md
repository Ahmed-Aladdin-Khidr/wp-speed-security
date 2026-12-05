# Speed & Security Toolkit (WordPress plugin)

Small, safe speed and hardening switches for WordPress, each one a toggle under **Settings → Speed & Security**, plus a one-screen audit.

**Speed:** remove emoji and oEmbed scripts, eager-load the first content image with `fetchpriority="high"` (LCP), optional script defer, slower Heartbeat.
**Security:** disable XML-RPC, hide the WP version, security headers (nosniff, frame, referrer, permissions, HSTS on HTTPS), block `?author=` and guest REST user listing, limit failed logins (5 per 15 min per IP).

## Local development
```bash
docker compose up -d            # WordPress on http://localhost:8088
docker compose run --rm cli wp core install --url=http://localhost:8088 --title=Demo --admin_user=demo --admin_password=<pick> --admin_email=demo@example.com
docker compose run --rm cli wp plugin activate speed-security-toolkit
```

## Deploy
GitHub Actions lints PHP 8.1/8.3/8.4 on every PR and push, then deploys `plugin/speed-security-toolkit/` over FTP to the demo site on push to `main`.
Repository secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_PLUGIN_DIR` (e.g. `/htdocs/wp-content/plugins/speed-security-toolkit/`).

License: GPL-2.0-or-later.

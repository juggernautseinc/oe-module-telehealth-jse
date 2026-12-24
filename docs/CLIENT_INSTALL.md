# 8x8 Telehealth Module — Client Installation & Configuration Guide

**Package:** `juggernautsei/oe-module-telehealth-jse`  
**Module directory:** `interface/modules/custom_modules/oe-module-telehealth-jse/`  
**Current release:** 1.8.1  
**Audience:** Clinic system administrators and technical contacts installing after Packagist / Composer  

This guide covers everything required **after** the module code is on the server so telehealth works in production: database setup, server environment, licensing (Stripe trial), provider seats, SMTP, and go-live checks.

> **Important:** Installing from Packagist places the code only. It does **not** fully self-configure production. You must run Module Manager SQL, set environment variables, configure SMTP, and complete the subscription trial.

### What Packagist does vs does not do

| Automatic with package install | Still required manually |
|--------------------------------|-------------------------|
| Module files under `custom_modules/oe-module-telehealth-jse/` | Module Manager **Register → Install/Upgrade SQL → Enable** (each tenant) |
| PHP dependencies in the module `vendor/` tree (via Composer) | Production `OE_TELEHEALTH_*` env vars on **php-fpm** / web SAPI |
| Default MHDC base URL in code | Vendor-issued `OE_TELEHEALTH_MHDC_API_KEY` |
| | OpenEMR SMTP (email invites) |
| | Admin **Start 14-day free trial** + Stripe + **Refresh status** |
| | Enable **provider seats** |

### Recommended order

1. Install package → 2. SQL + Enable → 3. Server env vars → 4. SMTP → 5. Start trial → 6. Provider seats → 7. Smoke test.

Do **not** start the free trial before SQL and env vars are in place (that produces missing-table errors and MHDC **401** responses).

---

## 1. How the system works (short)

```text
Clinic OpenEMR + this module
        │  HTTPS (license, checkout, meeting JWT)
        ▼
My Health Data Connect (MHDC) control plane
  app.myhealthdataconnect.com
        │
        ├── Stripe (trial + per-provider subscription)
        └── 8x8 JaaS (signs short-lived meeting tokens)

Provider/patient browsers  ──WebRTC──►  8x8.vc  (video/audio; not via OpenEMR or MHDC)
```

| Component | Responsibility |
|-----------|----------------|
| **This module (clinic)** | UI, soft paywall, invites, presence, local license cache |
| **MHDC** | Stripe Checkout, license status, hosted JaaS JWT minting |
| **Stripe** | Payment method, 14-day trial, recurring per-provider seats |
| **8x8 JaaS** | Live meeting media in the browser |

**You never put Stripe secret keys or the master 8x8 private key in OpenEMR.** Those stay on MHDC.

---

## 2. Prerequisites

| Requirement | Notes |
|-------------|--------|
| OpenEMR | 7.0 or newer (module conflicts with older cores) |
| PHP | 7.4+ (match your OpenEMR version) |
| Composer | Recommended for Packagist install; or files deployed by your host |
| Outbound HTTPS from PHP | Must reach `https://app.myhealthdataconnect.com` |
| Browser access | Users must reach `https://8x8.vc` (and related 8x8 endpoints) |
| Admin access | User with `admin` / `super` ACL for settings |
| Public site URL | Stable `https://` hostname for Stripe return URLs and patient links |
| SMTP (for email invites) | OpenEMR Admin email/SMTP; clinic owns deliverability |
| MHDC API key | Issued by your telehealth vendor (JSE / Tarevo); not created in OpenEMR |

Optional:

- Compatible **texting / SMS module** for SMS invites (feature upgrade; not required to go live)
- Multi-tenant OpenEMR: plan to run SQL **per tenant** that will use telehealth

---

## 3. Install the package (Packagist / Composer)

From the **OpenEMR application root** (the directory that contains `interface/`, `composer.json`, etc.):

```bash
composer require juggernautsei/oe-module-telehealth-jse
```

### Expected result

Module files appear at:

```text
interface/modules/custom_modules/oe-module-telehealth-jse/
```

Confirm at least:

- `version.php`
- `table.sql`
- `openemr.bootstrap.php`
- `public/settings.php`
- `vendor/` (module dependencies)

### If Composer is not used on the server

Your vendor or host may copy a release tarball/zip into the same path and run `composer install` **inside the module directory** only (do **not** run `composer dump-autoload` in the OpenEMR root solely for this module). End state must match the path above.

### Version pin (optional)

```bash
composer require juggernautsei/oe-module-telehealth-jse:^1.8.1
```

---

## 4. Register, Install SQL, and Enable (Module Manager)

Do this while logged into OpenEMR as a super-admin.

1. Open **Modules → Manage Modules**.
2. Locate **Telehealth** / **8x8 Telehealth** (`oe-module-telehealth-jse`).
3. **Register** the module (if not already registered).
4. **Install SQL** (first install) or **Upgrade SQL** (updates).
5. **Enable** the module.

### Multi-tenant OpenEMR

Each tenant has its own database. For **every tenant** that will use telehealth:

- Log into that tenant (correct tenant context in the login URL or tenant selector).
- Run **Install SQL** or **Upgrade SQL** again for that tenant.
- Enable the module if required per tenant.

Skipping SQL on a tenant causes errors such as missing table `module_oe_telehealth_8x8_jitsi` when opening Settings or starting a trial.

Server environment variables (`OE_TELEHEALTH_*`) are usually **host-wide** (one set per server). Schema and license cache rows are **per tenant**.

### What SQL / Enable creates

- Tables: `module_oe_telehealth_8x8_jitsi`, presence, recordings, provider seats, etc.
- Calendar categories (idempotent): **Telehealth New Patient**, **Telehealth Established**
- Background service: **`Telehealth_License_Refresh`** (daily license status refresh; activated on Enable)

### Verify SQL version

In Module Manager, module SQL version should reflect current release (e.g. **1.8.1**). If the UI offers **Upgrade SQL**, run it after every module update from Packagist.

---

## 5. Production server environment (required)

Production clinics must configure environment variables for the **PHP process that serves the website** (php-fpm pool and/or Apache). Shell-only `export` in an SSH session is **not** enough.

### Required variables

| Variable | Example | Purpose |
|----------|---------|---------|
| `OE_TELEHEALTH_ENV` | `production` | Production mode; file-based API keys are ignored |
| `OE_TELEHEALTH_MHDC_BASE_URL` | `https://app.myhealthdataconnect.com` | MHDC control plane |
| `OE_TELEHEALTH_MHDC_API_KEY` | *(vendor-issued)* | Shared bootstrap key; must match MHDC `TELEHEALTH_API_KEY` |
| `OE_TELEHEALTH_PUBLIC_BASE_URL` | `https://ehr.yourclinic.com` | Absolute base URL for invites and Stripe return pages |

### Obtain the API key

Contact your telehealth vendor (JSE / Tarevo). They issue `OE_TELEHEALTH_MHDC_API_KEY`.  
**Do not invent a key.** Wrong or missing key → **HTTP 401** from MHDC and “Could not open Stripe billing”.

### php-fpm example (Ubuntu)

Create a pool snippet (paths vary by PHP version):

```ini
; /etc/php/8.x/fpm/pool.d/zz-oe-telehealth-env.conf
[www]
env[OE_TELEHEALTH_ENV] = "production"
env[OE_TELEHEALTH_MHDC_BASE_URL] = "https://app.myhealthdataconnect.com"
env[OE_TELEHEALTH_MHDC_API_KEY] = "PASTE_VENDOR_KEY_HERE"
env[OE_TELEHEALTH_PUBLIC_BASE_URL] = "https://ehr.yourclinic.com"
```

```bash
sudo systemctl restart php8.x-fpm
sudo systemctl reload apache2   # or nginx
```

### Apache note

If you use `PassEnv`, the variables must already exist in the Apache process environment (e.g. loaded from a root-owned env file in `/etc/apache2/envvars`). Prefer **php-fpm `env[...]`** when OpenEMR is served via `proxy_fcgi`.

### Security

- Store secrets with restrictive permissions (e.g. root-owned config, mode `640`, group readable by the web user only).
- Never commit keys to git.
- Do **not** rely on `config/mhdc.local.php` in production (`OE_TELEHEALTH_ENV=production` ignores file API keys). That file is for local/dev only.

### Optional variables

| Variable | Purpose |
|----------|---------|
| `OE_TELEHEALTH_DOWNLOAD_HOST_SUFFIXES` | Extra allowlisted CDN host suffixes for media download |
| `OE_TELEHEALTH_MHDC_INSTALL_API_KEY` | Usually set automatically after install-key claim; rarely set by hand |

---

## 6. OpenEMR SMTP (email invites)

Email invites use OpenEMR core mail (`MyMailer`), not a separate telehealth mailer.

1. Configure **Administration → Globals** (or your site’s email/SMTP settings):
   - Method: SMTP  
   - Host, port, auth, TLS/SSL as required by your provider  
   - From / practice return address  
2. Ensure the **email background service** processes `email_queue`.
3. Open **Telehealth Settings** and confirm the UI reports SMTP as configured.

**Copy link** always works without SMTP. **Email invites** require SMTP.  
**SMS** requires a separate texting module (optional upgrade).

---

## 7. Activate the subscription (14-day free trial)

1. Open **Modules → 8x8 Telehealth Settings**  
   (or **Modules → Manage Modules** → gear on this module).
2. Note the **Unique Installation ID** (support may ask for it). It binds this OpenEMR install to billing.
3. Under **Start your 14-day free trial**:
   - Enter **billing email**
   - Enter **clinic / organization name**
4. Click **Start 14-day free trial**.
5. Allow the **new browser window/tab** (Stripe cannot run inside the Module Manager iframe). If nothing opens, allow pop-ups for your OpenEMR hostname and try again.
6. Complete payment method setup in Stripe (you are not charged until the trial ends, subject to Stripe/trial rules).
7. Stripe returns to a simple success page. **Close that tab** and return to the **original** OpenEMR Telehealth Settings window.
8. Click **Refresh status** until status shows **Free trial active** or **Subscription active** and meetings are unlocked.

### Billing later

- **Manage billing** opens the Stripe Customer Portal (new window) to update card or cancel.
- After portal changes, click **Refresh status** again.
- Seat quantity follows **enabled provider seats** (see below); billing updates apply on the **next invoice** (no immediate proration).

### Pricing model (summary)

- Subscription is **per enabled provider seat**, billed through Stripe via MHDC.
- Product/price IDs live on MHDC only; clinics do not paste Stripe price IDs into OpenEMR.
- Your contract / order form controls commercial terms; the module enforces license status from MHDC.

---

## 8. Enable provider seats

Only **authorized OpenEMR providers** (`users.authorized = 1`) who are **enabled for telehealth** can start meetings.

1. In Telehealth Settings, open the provider seat section.
2. Enable each provider who should host visits.
3. Save. Billing seat count syncs to MHDC when the license service is reachable.

Staff who only send Flow Board invites need appropriate appointment/patient ACL; they do not all need a billed provider seat unless they start the video session as moderator.

---

## 9. Day-to-day clinical use (smoke test)

After license is `trialing` or `active`:

| Role | Action | Expected |
|------|--------|----------|
| Front desk | Flow Board → camera on telehealth visit | Blue = queue invite; green = already queued/sent |
| Provider | Direct Telehealth / launch with patient selected | Meeting loads on `8x8.vc` |
| Patient | Link from email or copy-link | Joins same room |

Patient chart should have a usable email (`email_direct` preferred, or standard email) for automated invites.

---

## 10. Network and URL checklist

- [ ] OpenEMR server → HTTPS → `app.myhealthdataconnect.com`
- [ ] Staff/patient browsers → `8x8.vc` (firewalls must allow)
- [ ] `OE_TELEHEALTH_PUBLIC_BASE_URL` is the real public `https://` host (no internal-only name for production Stripe returns)
- [ ] Site is served over HTTPS in production (patient links and cookies)

---

## 11. Post-install verification checklist

### A. Module & database

- [ ] Module enabled in Module Manager  
- [ ] Install/Upgrade SQL completed for **this tenant**  
- [ ] Settings page opens (no PHP parse error, no “table doesn’t exist”)  
- [ ] Unique Installation ID displayed  

### B. Connectivity & auth

- [ ] `OE_TELEHEALTH_*` set in **php-fpm/Apache**, not only SSH shell  
- [ ] Start trial does **not** return MHDC **401 Unauthorized**  
- [ ] Checkout opens on `checkout.stripe.com` in a new window  

### C. License

- [ ] After Stripe + **Refresh status**, status is `trialing` or `active`  
- [ ] Meetings unlocked in the settings badge  

### D. Operations

- [ ] SMTP configured if email invites are required  
- [ ] Email background service running  
- [ ] At least one provider seat enabled  
- [ ] Test provider launch + patient join  

### E. Optional

- [ ] Texting module installed for SMS  
- [ ] Recording enabled only if webhook URL/secret configured per vendor docs  

---

## 12. Troubleshooting

| Symptom | Likely cause | What to do |
|---------|--------------|------------|
| Settings crash / Parse error in `mhdc.local.php` | Broken local config file | Remove or fix file; prefer env vars in production |
| `Table '…module_oe_telehealth_8x8_jitsi' doesn't exist` | SQL not installed for this tenant | Module Manager → Install/Upgrade SQL |
| **MHDC HTTP 401** | Missing/wrong API key or key not visible to php-fpm | Set `OE_TELEHEALTH_MHDC_API_KEY` on web SAPI; reload fpm; confirm key with vendor |
| **MHDC HTTP 502** / “Not a valid URL” | Relative success/cancel URLs | Set `OE_TELEHEALTH_PUBLIC_BASE_URL` to full `https://host` |
| Stripe blank inside Module Manager | Expected if opened in iframe | Must use **new window** (`target=_blank`) |
| Status stuck `checkout_pending` | Checkout not finished or webhook delay | Complete Stripe window; wait; **Refresh status** |
| Meetings locked after payment | Cache not refreshed | **Refresh status**; confirm `trialing`/`active` |
| Provider cannot start meeting | Not authorized or seat not enabled | Enable seat; ensure `users.authorized=1` and active user |
| Email invite never arrives | SMTP / queue / spam | Fix OpenEMR SMTP; process `email_queue`; check spam |
| Meeting UI loads but no A/V | Browser blocked from 8x8 | Allow `8x8.vc` / WebRTC on client network |
| Works on one tenant, not another | SQL/env only on one DB | Upgrade SQL on the failing tenant |

### Logs

On Linux hosts, check:

- Web server / php-fpm error log (e.g. `/var/log/apache2/error.log`)
- OpenEMR tenant logs under `sites/<tenant>/documents/logs/` when enabled  

Search for: `telehealth`, `MHDC`, `module_oe_telehealth`, `Unauthorized`.

---

## 13. Updates from Packagist

```bash
composer update juggernautsei/oe-module-telehealth-jse
```

Then for **each tenant**:

1. Module Manager → **Upgrade SQL** if offered  
2. Confirm module still **Enabled**  
3. Smoke-test Settings → Refresh status → one test meeting  

Env vars usually remain unchanged across updates.

---

## 14. Uninstall / disable

- **Disable:** stops day-to-day use; deactivates license background job.  
- **Unregister:** module listener may drop telehealth tables — **data loss**. Backup first.  

Billing: cancel or manage the Stripe subscription via **Manage billing** (or your vendor) so you are not charged after uninstall.

---

## 15. Support information to collect

Before contacting support, gather:

1. OpenEMR version and module version (`version.php` / Module Manager)  
2. **Unique Installation ID** from Telehealth Settings  
3. Tenant id (multi-tenant installs)  
4. Whether `OE_TELEHEALTH_ENV` and API key are set on **php-fpm** (yes/no — do not send the key value in email/chat if avoidable)  
5. Exact error text or screenshot (Settings or Stripe window)  
6. Timestamp (UTC) of the failure for log correlation  
7. Result of **Refresh status** (status label)  

---

## 16. Responsibilities split

| Party | Owns |
|-------|------|
| **Clinic** | OpenEMR host, SSL, SMTP, Module Manager SQL, provider seats, day-to-day use, spam/DNS for email |
| **Clinic IT / hoster** | Packagist/composer deploy, php-fpm env vars, firewalls, backups |
| **Telehealth vendor (JSE/Tarevo)** | MHDC control plane, Stripe product/price, JaaS master credentials, shared API key issuance, product support |
| **Stripe** | Payment processing, trial timing, invoices |
| **8x8** | Meeting media platform availability |

---

## 17. Quick-start (minimum path)

1. `composer require juggernautsei/oe-module-telehealth-jse`  
2. Module Manager: Register → Install SQL → Enable (**each tenant**)  
3. Set four `OE_TELEHEALTH_*` env vars on php-fpm; restart fpm  
4. Configure OpenEMR SMTP  
5. Telehealth Settings → Start 14-day free trial → complete Stripe → Refresh status  
6. Enable provider seats  
7. Test provider + patient meeting  

---

## Related documents

| Document | Audience |
|----------|----------|
| `Readme.md` (module root) | Architecture, API map, advanced troubleshooting |
| `config/mhdc.local.php.example` | Dev-only local MHDC config sample |
| `docs/PACKAGIST_TOKEN_ROTATION.md` | Vendor Packagist token ops (not for clinics) |

---

*Document version: 2026-12-24 — aligns with module 1.8.1 and hosted MHDC production.*

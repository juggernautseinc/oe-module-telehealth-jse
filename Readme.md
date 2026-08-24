# OpenEMR 8x8 Jitsi Telehealth Module

Custom module that launches provider/patient telehealth meetings through 8x8 JaaS
(Jitsi as a Service), with an in-module subscription paywall and patient invite
options.

## Features

- Provider meeting launcher and patient join page
- Module Manager gear configuration (`moduleConfig.php`) and
  **Modules → 8x8 Telehealth Settings**
- Stripe Checkout subscription / 14-day free trial via MHDC license service
  (no Stripe secrets stored in OpenEMR)
- Soft paywall: settings always available; meetings locked when trial/subscription
  is inactive
- Encrypted module settings storage in the database (not Admin → Config globals)
- Optional local JaaS credential mode for development / air-gapped installs
- Patient presence tracking for waiting-room status
- Session recording download via 8x8 webhook (optional)
- **Patient invites (baseline):** copy meeting link + email via OpenEMR SMTP
- **Patient invites (upgrade):** SMS when a compatible texting module is installed

## Patient contact: SMTP (required baseline) and texting (feature upgrade)

Getting the meeting link to the patient is a major part of the telehealth workflow.
This module supports two channels. They are intentionally separated so clinics can
go live with the lowest bar to entry.

### Baseline: OpenEMR native SMTP (clinic responsibility)

Email invites use OpenEMR core mail (`MyMailer`) and the site’s existing SMTP
globals (Admin email / SMTP configuration).

**Important:** SMTP setup, deliverability, sender address, and spam reputation are
**the clinic’s responsibility**. This module does not ship or host an email
provider. If SMTP is not configured, the settings page shows a warning and email
invites will not send.

What the clinic must configure in OpenEMR (typical fields):

- Email method = SMTP
- SMTP host, port, auth user/password (if required)
- Secure transport (TLS/SSL) as required by the provider
- From / practice return email path used by OpenEMR mail

The telehealth settings UI reports whether `MyMailer::isConfigured()` is true so
admins can see SMTP readiness before inviting patients.

**Baseline invite options when SMTP works:**

1. **Copy link** — always available to staff
2. **Email** — sent through OpenEMR SMTP to the patient email on file

### Feature upgrade: texting module (SMS)

SMS invites are an **optional upgrade**, not part of the minimum install.

When a compatible OpenEMR texting / SMS custom module is installed and configured
(for example a Juggernaut text-messaging app that exposes telemedicine send
helpers such as `SendTelemedicineMessage`), this module can text the patient
meeting link.

| Capability | Baseline (this module only) | With texting module upgrade |
|------------|-----------------------------|-----------------------------|
| Copy meeting link | Yes | Yes |
| Email invite (OpenEMR SMTP) | Yes (clinic configures SMTP) | Yes |
| SMS / text invite | No | Yes, if texting module is active and credentials work |
| Texting vendor account / fees | N/A | Clinic’s responsibility via the texting module |

**Documentation for sales / onboarding:**

- Market **email + copy link** as included once SMTP is configured.
- Market **SMS patient invites** as a **feature upgrade** that requires installing
  and licensing/configuring the separate texting module.
- Do not imply that SMS works out of the box with telehealth alone.

If the texting module is missing, telehealth must fail gracefully (no fatal error):
staff can still copy the link or email the patient.

## Subscription and paywall

Configuration stays inside the module (gear icon and settings menu). Nothing is
added to core **Administration → Config**.

1. Open **Modules → Manage Modules** → gear on this module, or
   **Modules → 8x8 Telehealth Settings**.
2. Enter billing email and clinic name.
3. Click **Start 14-day free trial** (Stripe Checkout via MHDC).
4. Complete Checkout; status becomes `trialing` / `active` after webhook + refresh.
5. Meetings unlock only while the license is allowed; settings remain editable.

Trial countdown, days until card charge, and a 2-day pre-charge notice (audited on
MHDC) are part of the license control plane. Stripe secrets and JaaS private keys
for hosted mode live on MHDC, not in the clinic database.

## Database migration (settings storage)

Module table `module_oe_telehealth_8x8_jitsi` stores:

- Optional local JaaS fields: `jaas_app_id`, `jaas_api_key`, `jaas_private_key`
- `webhook_secret`, `recording_enabled`
- License/paywall cache: `billing_email`, `clinic_name`, `license_status`,
  `license_checked_at`, `trial_ends_at`, `license_expires_at`,
  `install_uuid_snapshot`, `stripe_customer_id`, `checkout_session_id`,
  `credential_mode`

Sensitive values use OpenEMR crypto helpers where applicable.

Related tables:

- `module_oe_telehealth_patient_presence` — waiting / presence
- `module_oe_telehealth_recordings` — recording metadata

### Fresh install

1. Deploy under `interface/modules/custom_modules/oe-telehealth-8x8-jitsi/`.
2. **Modules → Manage Modules** → Register → Install SQL → Enable.
3. Confirm `version.php` reports **1.3.0**.
4. Configure OpenEMR **SMTP** (required for email invites).
5. Open **8x8 Telehealth Settings**, start the free trial / subscription.
6. Optionally install and configure the **texting module** if SMS invites are desired.
7. Smoke-test: provider launch, patient join, copy link, email invite; SMS only if
   texting module is present.

### Existing install upgrade

1. Deploy module code (`version.php`, `table.sql`, `sql/`, settings UI).
2. In **Modules → Manage Modules**, run **Upgrade SQL** for
   `oe-telehealth-8x8-jitsi` when offered.
3. Schema path includes versioned files such as:
   - `sql/1_0_0-to-1_1_0_upgrade.sql`
   - `sql/1_1_0-to-1_2_0_upgrade.sql`
   - `sql/1_2_0-to-1_3_0_upgrade.sql` (license/paywall columns)
4. Re-open settings, confirm subscription status, and verify SMTP warning/status.
5. Smoke-test meetings and invites.

### Optional environment overrides

Runtime overrides (mainly local/dev or host secrets):

- `OE_TELEHEALTH_JAAS_APP_ID`
- `OE_TELEHEALTH_JAAS_API_KEY`
- `OE_TELEHEALTH_JAAS_PRIVATE_KEY`
- `OE_TELEHEALTH_MHDC_BASE_URL`
- `OE_TELEHEALTH_MHDC_API_KEY`
- `OE_TELEHEALTH_SHOW_LOCAL_CREDENTIALS=1` — show local JaaS key fields in UI

Docker/dev may also use gitignored `config/mhdc.local.php` for MHDC API base URL
and key. Prefer real environment secrets in production.

### Uninstall cleanup

Unregistering the module drops:

- `module_oe_telehealth_patient_presence`
- `module_oe_telehealth_recordings`
- `module_oe_telehealth_8x8_jitsi`

## Runtime notes

- Settings require `admin/super` ACL and CSRF validation.
- Meeting entry points soft-block when the subscription/trial is not allowed.
- Hosted credential mode does not require clinics to paste JaaS private keys.
- Local credential mode remains available for air-gapped or development use.
- Patient SMS depends on an external texting module; absence must not break the UI.

## Session recording

1. Enable **Enable session recording** in **8x8 Telehealth Settings**.
2. In the 8x8/JaaS console, add a webhook endpoint:
   - URL:
     `/interface/modules/custom_modules/oe-telehealth-8x8-jitsi/public/webhooks/recording.php`
   - Event: `RECORDING_UPLOADED`
   - Use the webhook secret from module settings.
3. During a meeting, a moderator starts recording in the JaaS UI.
4. When 8x8 finishes processing, the webhook downloads the file:
   - stored under `sites/<site>/documents/telehealth_recordings/`
   - metadata in `module_oe_telehealth_recordings`
   - attached as a patient document when room→patient mapping is known
5. Download from **Modules → 8x8 Telehealth Recordings**.

Notes:

- JaaS cloud recording links are short-lived; this module downloads on webhook.
- Recording must also be enabled on your 8x8 plan/app.

## Troubleshooting

### SMTP / email invites

- Settings shows SMTP not configured → fix OpenEMR Admin email/SMTP settings.
- SMTP configured but mail not received → clinic must check host/port/auth, From
  address, TLS, and provider logs. This is outside the telehealth module.
- Do not open tickets against the telehealth module for third-party SMTP outages.

### SMS invites

- SMS button missing or no-op → texting module not installed, not enabled, or not
  configured. Install/configure the texting module upgrade.
- SMS fails with vendor errors → resolve in the texting module (API keys, numbers,
  compliance). Telehealth only hands off the meeting link payload.

### Schema not applied

If logs show missing columns/tables (for example `recording_enabled` or
`module_oe_telehealth_recordings`):

1. Confirm deploy includes current `version.php` and `sql/` upgrades.
2. **Modules → Manage Modules** → **Install SQL** / **Upgrade SQL**.
3. If no button appears, apply the appropriate manual SQL under `sql/` and sync:

```sql
UPDATE modules
SET sql_version = '1.3.0'
WHERE mod_directory = 'oe-telehealth-8x8-jitsi';
```

### Subscription / meetings locked

- Complete Stripe Checkout and click **Refresh status**.
- Confirm MHDC can be reached and `OE_TELEHEALTH_MHDC_API_KEY` matches the server.
- Meetings stay locked for `unconfigured`, `checkout_pending`, `inactive`,
  `canceled`, `past_due`, or stale/failed status checks.

## Isolated tests

From the OpenEMR project root (when the suite is present):

```bash
php /path/to/phpunit -c phpunit-isolated.xml
# or
composer test
```

See `tests/README.md` for suite details when available.

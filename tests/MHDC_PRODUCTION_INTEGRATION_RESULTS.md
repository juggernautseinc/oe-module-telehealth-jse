# OpenEMR module ↔ production MHDC integration results

Date: 2026-12-01 UTC  
Module branch: `main` @ `6008d8e`  
MHDC production: `https://app.myhealthdataconnect.com`  
MHDC code deploy: `client_facing_app` main (C3 + claim fixes, post PR #3)  
OpenEMR staging: Docker `development-easy-openemr-1` host port **8300**

## Summary

| Suite | Result |
|-------|--------|
| Production control-plane (status / claim / mint gate) | **PASS** |
| Module config auth against production | **PASS** (after API key alignment) |
| OpenEMR :8300 module surface | **PASS** |
| **Overall** | **14/14 PASS** |

Licensed JWT mint (**200** + `jwt`) was **not** expected: install remains `unconfigured` (no Checkout yet). Mint correctly returned **403**.

## Prerequisites verified on production

- C3 routes live (`has_install_credential` on status; `POST …/credentials/claim` no longer empty 500)
- Shared-key auth required (no key → **401**)
- Claim bootstrap / duplicate handling: **200** or **409**
- Install-key headers accepted by mint path (not **401** when unlicensed)

## Integration checks (module-oriented)

| # | Check | Result | Detail |
|---|--------|--------|--------|
| 1 | Auth gate rejects missing key | PASS | HTTP 401 |
| 2 | License status with module MHDC key | PASS | HTTP 200 |
| 3 | Status payload shape | PASS | `status`, `allowed` present |
| 4 | C3 field on status | PASS | `has_install_credential` present |
| 5 | Claim (or already exists) | PASS | HTTP 409 then rotate 200 |
| 6 | Claim rotate returns `install_api_key` | PASS | HTTP 200 |
| 7 | Status after claim | PASS | `has_install_credential=true` |
| 8 | JWT mint while unconfigured | PASS | HTTP 403 `Subscription not active` |
| 9 | Mint with install-key auth | PASS | HTTP 403 (authorized, still unlicensed) |
| 10 | :8300 module claims on `unconfigured` | PASS | code path present |
| 11 | :8300 `claimInstallCredential` | PASS | present |
| 12 | :8300 SafeOutbound DNS pin files | PASS | present |
| 13 | OpenEMR :8300 HTTP | PASS | 302 |
| 14 | Module public page on :8300 | PASS | `license_success.php` 200 |

## Configuration notes (no secrets in git)

### Production MHDC
- App root: `/var/www/html` on `app.myhealthdataconnect.com`
- Runtime secrets: `config/.env` (not in git)
- `TELEHEALTH_API_KEY` must match the key the clinic module sends as `X-Telehealth-Api-Key` or `OE_TELEHEALTH_MHDC_API_KEY`

### Clinic OpenEMR module
- **Do not commit** `config/mhdc.local.php` (gitignored)
- Copy `config/mhdc.local.php.example` → `mhdc.local.php` for local/Docker only
- Production clinics should prefer env:
  - `OE_TELEHEALTH_MHDC_BASE_URL=https://app.myhealthdataconnect.com`
  - `OE_TELEHEALTH_MHDC_API_KEY=<same as MHDC TELEHEALTH_API_KEY>`
  - `OE_TELEHEALTH_ENV=production` (file `api_key` ignored on non-local hosts)
- Local Docker :8300 may use gitignored `mhdc.local.php` when host is treated as local/dev

### Key alignment finding
Before alignment, module local key length **64** did not match production key length **48** → production **401**.  
After aligning gitignored local config with production `TELEHEALTH_API_KEY`, integration checks passed.

## Related PRs

| PR | Repo | Role |
|----|------|------|
| [client_facing_app#3](https://github.com/juggernautseinc/client_facing_app/pull/3) | MHDC | C3 credentials + claim 500 fixes (merged, deployed) |
| [oe-module-telehealth-jse#7](https://github.com/juggernautseinc/oe-module-telehealth-jse/pull/7) | Clinic module | Claim on `unconfigured` (merged) |
| [oe-module-telehealth-jse#5](https://github.com/juggernautseinc/oe-module-telehealth-jse/pull/5) | Clinic module | C3 client + mock harness (merged earlier) |

## Residual / next product steps

1. Complete Stripe Checkout for the install UUID so status becomes `trialing`/`active`
2. Re-test `POST /api/telehealth/v1/meetings/token` → expect **200** with `jwt` + `app_id`
3. Browser join via module provider/patient pages against `8x8.vc`
4. Confirm production clinic hosts set `OE_TELEHEALTH_MHDC_API_KEY` via env (not file)

## How to re-run (high level)

1. Ensure module `mhdc.local.php` or env key matches MHDC `TELEHEALTH_API_KEY`
2. Exercise status + claim + mint against `https://app.myhealthdataconnect.com` with the install UUID
3. Confirm OpenEMR :8300 serves the module public path

Secrets must never be pasted into this document or committed to git.

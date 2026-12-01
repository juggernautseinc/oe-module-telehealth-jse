# Deployment status — telehealth module + MHDC control plane

Verified: **2026-12-01**  
Status: **CLOSED / COMPLETE** for control-plane deploy + module integration  
(Licensed meeting E2E still optional product follow-up.)

## Production MHDC (`app.myhealthdataconnect.com`)

| Check | Status |
|-------|--------|
| Host reachable HTTPS | OK |
| Code: `InstallCredentialController` | Deployed |
| Code: claim route `POST …/credentials/claim` | Deployed |
| Code: Stripe lazy-init `ensureApiKey` | Deployed |
| `config/.env` restored (full secrets) | OK (~4541 bytes) |
| `GET …/license/status` + module API key | **200**, `has_install_credential=true` |
| `POST …/credentials/claim` | **409** Credential already exists (healthy) |
| Missing API key | **401** |

## OpenEMR staging (Docker :8300)

| Check | Status |
|-------|--------|
| Container / site HTTP | **302** |
| Module path present | OK |
| Module code (claim on `unconfigured`, C3 client, TOCTOU pin) | OK |
| `mhdc.local.php` aligned with prod `TELEHEALTH_API_KEY` | OK (gitignored) |

## Integration suite

See `tests/MHDC_PRODUCTION_INTEGRATION_RESULTS.md` — **14/14 PASS**.

## Git / tickets

| Item | State |
|------|--------|
| `oe-module-telehealth-jse` open PRs | **None** |
| `oe-module-telehealth-jse` open issues | **None** |
| `client_facing_app` open PRs | **None** |
| `client_facing_app` open issues | **None** |
| Module PR #5–#7 | Merged |
| MHDC PR #1–#3 | Merged |

No open GitHub issue remained to close; work is tracked as completed via merged PRs + this status file.

## Security / publishing (2026-12-01)

| Check | Status |
|-------|--------|
| Packagist package `juggernautsei/oe-module-telehealth-jse` | Listed (**v1.8.1**) |
| GitHub source | `juggernautseinc/oe-module-telehealth-jse` |
| Packagist GitHub webhook secret | Rotated to new SAFE token; ping **202** |
| Ops runbook | `docs/PACKAGIST_TOKEN_ROTATION.md` |
| Security log entry | `docs/SECURITY_LOG.md` |

No module code change required for the token rotation.

## Out of scope / remaining product work

- Stripe Checkout for install UUID → `trialing`/`active`
- Live `meetings/token` **200** + browser join on `8x8.vc`
- Production clinic hosts: set `OE_TELEHEALTH_MHDC_API_KEY` via environment

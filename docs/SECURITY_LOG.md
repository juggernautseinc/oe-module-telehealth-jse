# OEMR Modules — Security Log

Operational security events for Juggernaut OpenEMR modules and related publishing
(Packagist / GitHub). **Do not record secret values in this file.**

| Date (UTC) | Event | Severity | Status | Operator |
|------------|--------|----------|--------|----------|
| 2026-12-01 | Packagist API token exposure in chat; tokens rotated; GitHub webhook secrets updated | Medium | Closed | Warp agent + maintainer |

---

## 2026-12-01 — Packagist API token rotation

### Summary
A Packagist API token had been shared in an agent chat session while publishing
modules. Tokens were rotated on packagist.org. GitHub webhook secrets for all
known Packagist-linked module repos were updated to the new **SAFE** API token.
The temporary handoff file was archived. The previous token no longer authenticates.

### Trigger
- Credential hygiene after token appeared in conversation history during Packagist publishing work.

### Scope
| Package (Packagist) | GitHub repository | Webhook |
|---------------------|-------------------|---------|
| `juggernautsei/oe-auto-claim-batch-generator` | `juggernautsei/oe-auto-claim-batch-generator` | Updated; ping **202** |
| `juggernautsei/oe-module-dosespot` | `juggernautsei/oe-module-dosespot` | Updated; ping **202** |
| `juggernautsei/oe-module-fiserv-cc` | `juggernautsei/oe-module-fiserv-cc` | Updated; ping **202** |
| `juggernautsei/oe-module-telehealth-jse` | `juggernautseinc/oe-module-telehealth-jse` | Updated; ping **202** |

Notes:
- Packagist vendor account: **`juggernautsei`**
- Telehealth source of truth on GitHub is the **`juggernautseinc`** org (not `juggernautsei` user).
- Webhook URL pattern: `https://packagist.org/api/github?username=juggernautsei`
- Webhook **secret** must be the Packagist **SAFE** API token (not the main token).

### Actions taken
1. Maintainer rotated Packagist API tokens via profile UI (`POST /profile/token/rotate`).
2. New SAFE token provided via temporary local file (not committed to git).
3. Token parsed and stored only at `~/.config/packagist/safe_api_token` (mode `600`).
4. GitHub hooks patched with new secret; pings verified **HTTP 202**.
5. Packagist `update-package` API verified with new token (**202**); old token rejected (**403**).
6. Temporary file moved to  
   `Documents/Programming Notes/archive/Packagist_Safe_Token.20261201T122032Z.txt` (mode `600`).

### Verification
- New SAFE token: Packagist update API success.
- Old leaked token: invalid username/apiToken (**403**).
- All four module webhooks: latest ping **202 OK**.
- Packages still listed on Packagist under vendor `juggernautsei`.

### Residual risk / follow-up
- [ ] Prefer deleting or shredding archived token handoff files after a retention window (canonical copy is `~/.config/packagist/safe_api_token`).
- [ ] Do not paste Packagist **main** or **SAFE** tokens into chat, commits, or PR bodies.
- [ ] Confirm MFA remains enabled on Packagist and GitHub for `juggernautsei` / `juggernautseinc`.
- [ ] If additional module repos are published later, attach the Packagist webhook using the runbook before first tag push.

### References
- Runbook: [`docs/PACKAGIST_TOKEN_ROTATION.md`](PACKAGIST_TOKEN_ROTATION.md)
- Packagist profile (rotate UI): https://packagist.org/profile/
- Packagist API docs: https://packagist.org/apidoc

---

## How to add entries

1. Newest events at the top of the table and as a dated `##` section below.
2. Record **what** changed and **where**, never the secret itself.
3. Link to runbooks under `docs/` when the event is procedural.
4. Mark status **Open** until verification rows are complete, then **Closed**.

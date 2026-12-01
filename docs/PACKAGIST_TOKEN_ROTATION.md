# Packagist API token rotation (Juggernaut modules)

Runbook for rotating packagist.org API tokens and updating GitHub webhook secrets
for OpenEMR modules published under vendor **`juggernautsei`**.

**Never commit tokens. Never paste tokens into chat, issues, or PR descriptions.**

## Token types

Packagist profile exposes two tokens:

| Token | Use |
|-------|-----|
| **SAFE** | Webhook secrets and `update-package` / read-style automation. Prefer this everywhere automation runs. |
| **MAIN** | Unsafe operations (create/edit package, maintainers). Keep offline; do not put in GitHub secrets or webhooks. |

Rotation regenerates **both**. Every consumer of either token must be updated in the same change window.

## When to rotate

- Token appeared in chat, logs, screenshots, or a ticket
- Staff laptop loss / suspected compromise
- Offboarding someone who had profile access
- Routine hygiene (e.g. quarterly)

## Procedure

### 1. Rotate on Packagist (interactive login required)

1. Sign in as `juggernautsei` at https://packagist.org/login/
2. Open https://packagist.org/profile/
3. Use **Rotate API Tokens** (CSRF-protected `POST /profile/token/rotate`)
4. Copy the new **SAFE** token only into a local file you control:

```bash
mkdir -p ~/.config/packagist
umask 077
# paste token when prompted, or write from a one-line editor — do not echo to the terminal scrollback if avoidable
printf '%s' 'PASTE_SAFE_TOKEN_HERE' > ~/.config/packagist/safe_api_token
chmod 600 ~/.config/packagist/safe_api_token
```

If you must hand a token to an agent, use a **file path**, not chat text. Prefer a single-line file containing only the token (no `TOKEN =` labels).

### 2. Update GitHub webhook secrets

Webhook URL (all repos):

`https://packagist.org/api/github?username=juggernautsei`

Secret: contents of `~/.config/packagist/safe_api_token`

Known module hooks (IDs may change if hooks are recreated):

| GitHub repo | Typical hook purpose |
|-------------|----------------------|
| `juggernautsei/oe-auto-claim-batch-generator` | Auto-update Packagist on push/tag/release |
| `juggernautsei/oe-module-dosespot` | same |
| `juggernautsei/oe-module-fiserv-cc` | same |
| `juggernautseinc/oe-module-telehealth-jse` | same (org repo; Packagist package still `juggernautsei/...`) |

Example using `gh` (token loaded from file, not printed):

```bash
TOKEN=$(cat ~/.config/packagist/safe_api_token)
REPO=juggernautsei/oe-auto-claim-batch-generator   # or juggernautseinc/oe-module-telehealth-jse
HOOK_ID=$(gh api "repos/${REPO}/hooks" \
  --jq '.[] | select(.config.url|test("packagist")) | .id')

gh api -X PATCH "repos/${REPO}/hooks/${HOOK_ID}" \
  -f 'config[url]=https://packagist.org/api/github?username=juggernautsei' \
  -f 'config[content_type]=json' \
  -f "config[secret]=${TOKEN}" \
  -F 'config[insecure_ssl]=0' \
  -F active=true

gh api -X POST "repos/${REPO}/hooks/${HOOK_ID}/pings"
# Expect delivery status_code 202

unset TOKEN
```

Create the hook if missing (`events`: `push`, `create`, `release`).

### 3. Verify

```bash
TOKEN=$(cat ~/.config/packagist/safe_api_token)

# New token must succeed
curl -sS -X POST \
  "https://packagist.org/api/update-package?username=juggernautsei&apiToken=${TOKEN}" \
  -H 'Content-Type: application/json' \
  -d '{"repository":{"url":"https://github.com/juggernautsei/oe-auto-claim-batch-generator"}}'
# Expect: {"status":"success",...}

unset TOKEN

# GitHub → Packagist ping deliveries should show 202 OK
gh api repos/OWNER/REPO/hooks/HOOK_ID/deliveries \
  --jq '.[0] | {status_code, status, event, delivered_at}'
```

Old token must return an auth error (e.g. HTTP 403 / invalid apiToken).

Composer metadata check (no auth):

`https://repo.packagist.org/p2/juggernautsei/<package>.json`

### 4. Clean up handoff material

- Remove temporary token files from Desktop/Downloads/chat drop folders
- Optional archive under `Documents/Programming Notes/archive/` with mode `600` and a timestamped name, then delete after a short retention window
- Canonical runtime copy: `~/.config/packagist/safe_api_token` only
- Append an entry to `docs/SECURITY_LOG.md` (no secret values)

### 5. Publish new modules later

1. Ensure `composer.json` `"name"` uses vendor `juggernautsei/...`
2. Submit package on Packagist once (or API create with **MAIN** token offline)
3. Add GitHub webhook with **SAFE** token secret before relying on tag auto-updates
4. Tag releases (`vX.Y.Z`); confirm versions on Packagist

## Failure modes

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| Webhook delivery **403** “Signature verification failed” | Wrong secret, header+token concatenated, or old token after rotate | Re-read SAFE token file; PATCH hook secret; ping again |
| Update API “Missing or invalid username/apiToken” | Typo, MAIN vs SAFE confusion, or label text included in file | File must be token-only; username `juggernautsei` |
| Repo hooks API **404** | Wrong owner (`juggernautsei` vs `juggernautseinc`) | Use `git remote -v` / `gh repo view` |
| Package exists but empty versions | Crawl lag or private repo | Repo must be public (or Packagist GitHub auth); trigger update; ensure tags exist |

## Related paths

| Path | Purpose |
|------|---------|
| `~/.config/packagist/safe_api_token` | Canonical SAFE token (mode 600) |
| `docs/SECURITY_LOG.md` | Security event log |
| `Documents/Packagist.txt` | MFA backup codes only — not API tokens; protect offline |

## Last verified

- **2026-12-01** — Full rotation + all four module webhooks **202**; old token rejected. See `docs/SECURITY_LOG.md`.

# PR #5 test plan results (C3 install credentials)

Date: 2026-11-30 12:31:54 UTC
Branch: security/mhdc-install-credentials
Runner: `php tests/unit/MhdcInstallCredentialTest.php`

## Summary

- Assertions passed: **38**
- Assertions failed: **0**
- Overall: **PASS**

## Test plan mapping

| # | Plan item | Result | Notes |
|---|-----------|--------|-------|
| 1 | License status with shared key claims and stores install key | PASS | Mock MHDC: status with shared `X-Telehealth-Api-Key` auto-claims; key stored encrypted |
| 2 | Subsequent MHDC calls use install headers | PASS | `meetings/token` used install headers; shared key not sent |
| 3 | Module upgrade 1.8.0 → 1.8.1 adds column | PASS | Scratch table ALTER from upgrade SQL; TEXT NULL |

## Assertion log

- PASS: upgrade file guards missing column
- PASS: upgrade ALTER adds TEXT NULL column
- PASS: table.sql defines mhdc_install_api_key
- PASS: table.sql has idempotent column guard
- PASS: version.php is 1.8.1
- PASS: v_database bumped for schema ship
- PASS: created 1.8.0-like scratch table
- PASS: column absent before upgrade
- PASS: applied 1.8.1 ALTER successfully
- PASS: column present after upgrade
- PASS: column type is TEXT
- PASS: column is NULL-able
- PASS: second ALTER fails without guard (proves #IfMissingColumn needed)
- PASS: mock MHDC listening on http://127.0.0.1:8765
- PASS: status is trialing
- PASS: install_api_key_saved flagged on status
- PASS: has_install_credential true after claim
- PASS: install key stored encrypted in settings row
- PASS: decrypted stored key matches claimed install key
- PASS: process env set to install key after claim
- PASS: mock received license status GET
- PASS: status used shared X-Telehealth-Api-Key
- PASS: status had no install key yet
- PASS: mock received credentials claim POST
- PASS: claim used shared API key
- PASS: meeting token minted
- PASS: meeting app_id returned
- PASS: mock received meetings/token POST
- PASS: token sent X-Telehealth-Install-Uuid
- PASS: token sent X-Telehealth-Install-Key
- PASS: token did not fall back to shared API key
- PASS: DB row still has encrypted key
- PASS: token mint works with DB install key only
- PASS: DB-backed install key used when env empty
- PASS: shared key not sent when install key available from DB
- PASS: live MHDC reachable (status code observed)
- PASS: live MHDC returned expected auth/business status
- PASS: live status payload has status/allowed

## Live MHDC

HTTP 200; body_keys=allowed,status,trial_end,current_period_end,customer_email,subscription_id,stripe_customer_id,trial_days_remaining,seconds_remaining,precharge_notice_due,days_until_charge,trial_days_total,precharge_notice_days; status=unconfigured; has_install_credential=no

## Environment notes

- openemr703 does not currently have `module_oe_telehealth_8x8_jitsi` installed; upgrade verified on a scratch table with the same ALTER as `sql/1_8_0-to-1_8_1_upgrade.sql`.
- Claim/store/header behavior verified against local mock MHDC (`tests/fixtures/mock_mhdc_server.php`) with OpenEMR stubs (`tests/fixtures/openemr_stubs.php`).
- Live claim against production MHDC was not force-run from this harness to avoid rotating real install credentials; optional read-only status smoke is reported above when configured.

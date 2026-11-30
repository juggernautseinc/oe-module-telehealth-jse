#!/usr/bin/env bash
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
fail=0

echo "== PHP unit tests =="
php tests/unit/PatientInviteLogicTest.php || fail=1
php tests/unit/InviteApiContractTest.php || fail=1
php tests/unit/SecurityHardeningTest.php || fail=1

echo "== JS unit tests =="
node tests/js/flowboard_invite_helpers.test.js || fail=1

if [[ "$fail" -eq 0 ]]; then
  echo "ALL TESTS PASSED"
  exit 0
fi
echo "SOME TESTS FAILED"
exit 1

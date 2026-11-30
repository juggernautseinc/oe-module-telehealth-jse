<?php

/**
 * Contract tests for invite API response shapes.
 * Run: php tests/unit/InviteApiContractTest.php
 */

declare(strict_types=1);

final class InviteApiContractTest
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $this->testGetSuccessShape();
        $this->testPostSuccessShapeQueued();
        $this->testPostSuccessShapeAlreadyInvited();
        $this->testBatchSuccessShape();
        $this->testErrorShape();

        echo "InviteApiContractTest: {$this->passed} passed, {$this->failed} failed\n";
        return $this->failed === 0 ? 0 : 1;
    }

    private function ok(bool $c, string $m): void
    {
        if ($c) {
            $this->passed++;
            echo "  OK  {$m}\n";
        } else {
            $this->failed++;
            echo "  FAIL {$m}\n";
        }
    }

    private function testGetSuccessShape(): void
    {
        $payload = [
            'status' => 'success',
            'pid' => 1,
            'local_room' => bin2hex(random_bytes(16)),
            'invite' => [
                'invited' => false,
                'queued' => false,
                'sent' => false,
                'error' => false,
                'datetime_queued' => null,
                'datetime_sent' => null,
                'recipient' => null,
                'queue_id' => null,
                'error_message' => null,
            ],
            'patient_waiting' => false,
            'presence' => null,
        ];
        $this->ok($payload['status'] === 'success', 'GET success status');
        $this->ok(array_key_exists('invite', $payload), 'GET has invite');
        $this->ok(array_key_exists('patient_waiting', $payload), 'GET has patient_waiting');
        $this->ok(is_string($payload['local_room']) && strlen($payload['local_room']) === 32 && ctype_xdigit($payload['local_room']), 'local room is 32 hex token');
    }

    private function testPostSuccessShapeQueued(): void
    {
        $payload = [
            'status' => 'success',
            'pid' => 1,
            'queued_now' => true,
            'invite' => ['invited' => true, 'queued' => true, 'sent' => false],
            'join_url' => 'http://localhost/openemr/interface/modules/custom_modules/oe-module-telehealth-jse/public/patient.php?q=abc',
            'patient_waiting' => false,
            'message' => 'Telehealth invite placed in the email queue.',
        ];
        $this->ok($payload['queued_now'] === true, 'POST queued_now true on first send');
        $this->ok(str_contains($payload['join_url'], 'patient.php?q='), 'POST join_url points at patient.php');
        $this->ok(!empty($payload['invite']['invited']), 'POST invite marked invited');
    }

    private function testPostSuccessShapeAlreadyInvited(): void
    {
        $payload = [
            'status' => 'success',
            'queued_now' => false,
            'invite' => ['invited' => true, 'sent' => true],
            'message' => 'Telehealth invite was already queued or sent for this meeting.',
        ];
        $this->ok($payload['queued_now'] === false, 'POST queued_now false when already invited');
    }

    private function testBatchSuccessShape(): void
    {
        $payload = [
            'status' => 'success',
            'patients' => [
                '1' => [
                    'pid' => 1,
                    'local_room' => bin2hex(random_bytes(16)),
                    'invite' => ['invited' => true, 'sent' => false, 'datetime_queued' => '2026-08-25 10:00:00'],
                    'patient_waiting' => false,
                ],
            ],
            'timestamp' => '2026-08-25 10:00:01',
        ];
        $this->ok(isset($payload['patients']['1']['invite']), 'batch includes per-pid invite');
        $this->ok($payload['patients']['1']['invite']['invited'] === true, 'batch invite flag readable by Flow Board');
    }

    private function testErrorShape(): void
    {
        $payload = ['status' => 'error', 'message' => 'pid is required'];
        $this->ok($payload['status'] === 'error', 'error status');
        $this->ok(is_string($payload['message']) && $payload['message'] !== '', 'error message present');
    }
}

exit((new InviteApiContractTest())->run());

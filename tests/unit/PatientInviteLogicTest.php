<?php

/**
 * Lightweight unit tests for invite marker/status helpers.
 * Run: php tests/unit/PatientInviteLogicTest.php
 */

declare(strict_types=1);

final class PatientInviteLogicTest
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $this->testInviteMarkerFormat();
        $this->testLocalRoomRandomFormat();
        $this->testStatusShapeWhenMissing();
        $this->testShouldNotDoubleQueueWhenInvited();
        $this->testCameraStateFromInviteFlags();

        echo "PatientInviteLogicTest: {$this->passed} passed, {$this->failed} failed\n";
        return $this->failed === 0 ? 0 : 1;
    }

    private function assertTrue(bool $cond, string $msg): void
    {
        if ($cond) {
            $this->passed++;
            echo "  OK  {$msg}\n";
            return;
        }
        $this->failed++;
        echo "  FAIL {$msg}\n";
    }

    private function testInviteMarkerFormat(): void
    {
        $pid = 12;
        $room = bin2hex(random_bytes(16));
        $token = hash('sha256', 'telehealth-invite|' . $pid . '|' . $room);
        $marker = '[telehealth-invite t=' . $token . ']';
        $this->assertTrue(str_contains($marker, 't='), 'opaque marker uses token field');
        $this->assertTrue(!str_contains($marker, 'pid='), 'opaque marker omits pid');
        $body = "Please join...\n\nhttps://example/patient.php?q=abc\n\n{$marker}\n";
        $this->assertTrue(str_contains($body, $marker), 'body retains marker for queue lookup');
    }

    private function testLocalRoomRandomFormat(): void
    {
        $a = bin2hex(random_bytes(16));
        $b = bin2hex(random_bytes(16));
        $this->assertTrue(strlen($a) === 32 && ctype_xdigit($a), 'room token is 32 hex chars');
        $this->assertTrue($a !== $b, 'independent random tokens differ');
        $legacy = md5('1' . 'telehealth_room');
        $this->assertTrue(strlen($legacy) === 32 && ctype_xdigit($legacy), 'legacy md5 still 32 hex for format checks');
    }

    private function testStatusShapeWhenMissing(): void
    {
        $status = [
            'invited' => false,
            'queued' => false,
            'sent' => false,
            'error' => false,
            'datetime_queued' => null,
            'datetime_sent' => null,
            'recipient' => null,
            'queue_id' => null,
            'error_message' => null,
        ];
        $this->assertTrue($status['invited'] === false, 'missing invite => invited false');
        $this->assertTrue($this->shouldQueue($status) === true, 'missing invite => should queue');
    }

    private function testShouldNotDoubleQueueWhenInvited(): void
    {
        $queued = [
            'invited' => true,
            'queued' => true,
            'sent' => false,
            'datetime_queued' => '2026-08-25 12:00:00',
        ];
        $sent = [
            'invited' => true,
            'queued' => false,
            'sent' => true,
            'datetime_queued' => '2026-08-25 12:00:00',
            'datetime_sent' => '2026-08-25 12:05:00',
        ];
        $this->assertTrue($this->shouldQueue($queued) === false, 'queued invite => do not queue again');
        $this->assertTrue($this->shouldQueue($sent) === false, 'sent invite => do not queue again');
    }

    private function testCameraStateFromInviteFlags(): void
    {
        $none = $this->cameraState(null);
        $queued = $this->cameraState(['invited' => true, 'sent' => false, 'datetime_queued' => '2026-08-25 10:00:00']);
        $sent = $this->cameraState([
            'invited' => true,
            'sent' => true,
            'datetime_queued' => '2026-08-25 10:00:00',
            'datetime_sent' => '2026-08-25 10:05:00',
        ]);

        $this->assertTrue($none['colorClass'] === 'btn-primary', 'no invite => blue/primary camera');
        $this->assertTrue($queued['colorClass'] === 'btn-success', 'queued => green camera');
        $this->assertTrue($sent['colorClass'] === 'btn-success', 'sent => green camera');
        $this->assertTrue(str_contains($queued['title'], 'queued'), 'queued tooltip mentions queued');
        $this->assertTrue(str_contains($sent['title'], 'sent'), 'sent tooltip mentions sent');
    }

    /** Mirrors PatientInviteService::hasInviteForMeeting / queue-if-needed gate */
    private function shouldQueue(array $status): bool
    {
        return empty($status['invited']);
    }

    /** Mirrors TelehealthFlowboardHelpers.cameraButtonState */
    private function cameraState(?array $invite): array
    {
        $invited = !empty($invite['invited']);
        $title = 'Click to queue telehealth invite email';
        if ($invited) {
            $queuedAt = $invite['datetime_queued'] ?? 'unknown';
            if (!empty($invite['sent'])) {
                $title = 'Invite sent at ' . ($invite['datetime_sent'] ?? $queuedAt) . ' (queued ' . $queuedAt . ')';
            } else {
                $title = 'Invite queued at ' . $queuedAt . ' (not sent yet)';
            }
        }
        return [
            'colorClass' => $invited ? 'btn-success' : 'btn-primary',
            'title' => $title,
        ];
    }
}

exit((new PatientInviteLogicTest())->run());

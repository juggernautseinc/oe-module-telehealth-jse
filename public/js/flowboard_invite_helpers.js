/**
 * Pure helpers for Flow Board telehealth camera icons (testable in Node).
 * Browser script may use global TelehealthFlowboardHelpers.
 */
(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.TelehealthFlowboardHelpers = factory();
    }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    function isTelehealthVisitText(text) {
        return String(text || '').toLowerCase().includes('telehealth');
    }

    function isTelehealthRowLike(row) {
        if (!row) {
            return false;
        }
        if (typeof row.isTelehealth === 'boolean') {
            return row.isTelehealth;
        }
        if (isTelehealthVisitText(row.visitType || row.visit_type || '')) {
            return true;
        }
        if (Array.isArray(row.cells)) {
            return row.cells.some(function (c) {
                return isTelehealthVisitText(c);
            });
        }
        return false;
    }

    function buildInviteTooltip(invite) {
        if (!invite || !invite.invited) {
            return 'Click to queue telehealth invite email';
        }
        var queuedAt = invite.datetime_queued || 'unknown';
        if (invite.sent) {
            return 'Invite sent at ' + (invite.datetime_sent || queuedAt) + ' (queued ' + queuedAt + ')';
        }
        if (invite.error) {
            return (
                'Invite queued ' +
                queuedAt +
                ' but send error' +
                (invite.error_message ? ': ' + invite.error_message : '')
            );
        }
        return 'Invite queued at ' + queuedAt + ' (not sent yet)';
    }

    function cameraButtonLabel(invite) {
        var sent = !!(invite && invite.sent);
        var errored = !!(invite && invite.error);
        var invited = !!(invite && invite.invited);
        if (sent) {
            return 'invited';
        }
        if (errored) {
            return 'error';
        }
        if (invited) {
            return 'queued';
        }
        return 'invite';
    }

    function cameraButtonState(invite) {
        var invited = !!(invite && invite.invited);
        var sent = !!(invite && invite.sent);
        var errored = !!(invite && invite.error);
        // Green only when the meeting link email was actually sent.
        // Queued-but-not-sent = warning (amber); error = danger; none = blue.
        var colorClass = 'btn-primary';
        if (sent) {
            colorClass = 'btn-success';
        } else if (errored) {
            colorClass = 'btn-danger';
        } else if (invited) {
            colorClass = 'btn-warning';
        }
        return {
            invited: invited,
            colorClass: colorClass,
            title: buildInviteTooltip(invite),
            label: cameraButtonLabel(invite),
            dataInvited: invited ? '1' : '0',
            dataSent: sent ? '1' : '0',
        };
    }

    function shouldQueueInviteOnClick(invite) {
        return !(invite && invite.invited);
    }

    /**
     * Build warning text when arrived/encounter gates fail.
     * @param {{ok?:boolean, message?: string, warnings?: string[], arrived?: boolean, has_active_encounter?: boolean}} gate
     */
    function buildSessionGateWarning(gate) {
        if (!gate) {
            return 'Cannot start telehealth session yet. Patient must be arrived and have an active encounter.';
        }
        if (gate.message) {
            return String(gate.message);
        }
        var parts = [];
        if (Array.isArray(gate.warnings) && gate.warnings.length) {
            parts = gate.warnings.slice();
        } else {
            if (!gate.arrived) {
                parts.push('Patient is not marked as arrived on the Flow Board.');
            }
            if (!gate.has_active_encounter) {
                parts.push('There is no active encounter for this patient today.');
            }
        }
        if (!parts.length) {
            parts.push('Patient must be arrived and have an active encounter before starting telehealth.');
        }
        return 'Cannot start telehealth session yet. ' + parts.join(' ');
    }

    function canStartSessionFromGate(gate) {
        return !!(gate && gate.ok);
    }

    function collectTelehealthPidsFromRows(rows) {
        var map = {};
        (rows || []).forEach(function (row) {
            if (!isTelehealthRowLike(row)) {
                return;
            }
            var pid = parseInt(row.pid || row.dataPid || 0, 10);
            if (pid > 0) {
                map[String(pid)] = pid;
            }
        });
        return map;
    }

    function dashboardButtonClass(patientWaiting) {
        return patientWaiting ? 'btn-success' : 'btn-warning';
    }

    return {
        isTelehealthVisitText: isTelehealthVisitText,
        isTelehealthRowLike: isTelehealthRowLike,
        buildInviteTooltip: buildInviteTooltip,
        cameraButtonState: cameraButtonState,
        cameraButtonLabel: cameraButtonLabel,
        shouldQueueInviteOnClick: shouldQueueInviteOnClick,
        buildSessionGateWarning: buildSessionGateWarning,
        canStartSessionFromGate: canStartSessionFromGate,
        collectTelehealthPidsFromRows: collectTelehealthPidsFromRows,
        dashboardButtonClass: dashboardButtonClass,
    };
});

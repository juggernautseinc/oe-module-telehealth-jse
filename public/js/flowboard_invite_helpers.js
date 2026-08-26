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

    function cameraButtonState(invite) {
        var invited = !!(invite && invite.invited);
        return {
            invited: invited,
            colorClass: invited ? 'btn-success' : 'btn-primary',
            title: buildInviteTooltip(invite),
            dataInvited: invited ? '1' : '0',
            dataSent: invite && invite.sent ? '1' : '0',
        };
    }

    function shouldQueueInviteOnClick(invite) {
        return !(invite && invite.invited);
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
        shouldQueueInviteOnClick: shouldQueueInviteOnClick,
        collectTelehealthPidsFromRows: collectTelehealthPidsFromRows,
        dashboardButtonClass: dashboardButtonClass,
    };
});

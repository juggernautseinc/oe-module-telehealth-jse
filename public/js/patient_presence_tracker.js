/**
 * Patient chart Direct Telehealth button status:
 * - green when patient is waiting in room
 * - otherwise default yellow/warning
 */
const PatientTracker = (function () {
    const POLLING_INTERVAL = 15000;
    const DEFAULT_BUTTON_CLASS = 'btn-warning';
    const PATIENT_WAITING_CLASS = 'btn-success';
    let pollingTimer = null;

    const moduleBase = (function () {
        // Bootstrap injects full URL path via button page; derive from script if needed
        const scripts = document.getElementsByTagName('script');
        for (let i = 0; i < scripts.length; i++) {
            const src = scripts[i].src || '';
            const idx = src.indexOf('/interface/modules/custom_modules/oe-module-telehealth-jse/');
            if (idx >= 0) {
                return src.substring(0, idx + '/interface/modules/custom_modules/oe-module-telehealth-jse'.length);
            }
        }
        return (top.webroot_url || '') + '/interface/modules/custom_modules/oe-module-telehealth-jse';
    })();

    const checkPatientPresence = function () {
        const telehealthButton = document.getElementById('directconnectelehealth');
        if (!telehealthButton) {
            stopPolling();
            return;
        }

        if (typeof top.restoreSession === 'function') {
            top.restoreSession();
        }

        const pid = telehealthButton.getAttribute('data-pid') || '';
        const params = new URLSearchParams({
            pid: pid || '0',
            // Background presence poll must not reset OpenEMR idle timeout.
            skip_timeout_reset: '1',
        });
        const url = moduleBase + '/public/api/invite.php?' + params.toString();

        fetch(url, {
            method: 'GET',
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then((data) => {
                const waiting = !!(data && data.patient_waiting);
                if (waiting) {
                    telehealthButton.classList.remove(DEFAULT_BUTTON_CLASS);
                    telehealthButton.classList.add(PATIENT_WAITING_CLASS);
                    telehealthButton.setAttribute('title', 'Patient is waiting in the telehealth room');
                } else {
                    telehealthButton.classList.remove(PATIENT_WAITING_CLASS);
                    telehealthButton.classList.add(DEFAULT_BUTTON_CLASS);
                    const invite = data && data.invite ? data.invite : null;
                    if (invite && invite.invited) {
                        const when = invite.datetime_queued || '';
                        const sentLabel = invite.sent ? 'sent' : 'queued (not sent yet)';
                        telehealthButton.setAttribute(
                            'title',
                            'Direct Telehealth — invite ' + sentLabel + (when ? (' at ' + when) : '')
                        );
                    } else {
                        telehealthButton.setAttribute('title', 'Direct Telehealth');
                    }
                }
            })
            .catch((error) => {
                console.error('Error checking for patient presence:', error);
            });
    };

    const stopPolling = function () {
        if (pollingTimer) {
            clearInterval(pollingTimer);
            pollingTimer = null;
        }
    };

    return {
        startPolling: function () {
            checkPatientPresence();
            if (!pollingTimer) {
                pollingTimer = setInterval(checkPatientPresence, POLLING_INTERVAL);
            }
        },
        stopPolling: stopPolling,
        checkNow: checkPatientPresence,
    };
})();

document.addEventListener('DOMContentLoaded', function () {
    setTimeout(function () {
        PatientTracker.startPolling();
    }, 1000);
});

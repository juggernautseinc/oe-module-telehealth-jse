/**
 * Flow Board telehealth camera icons.
 *
 * Blue camera  = no invite yet (click queues email)
 * Green camera = invite already queued or sent
 * Tooltip      = queue time + sent/not sent
 *
 * Scripts are injected in <head> via ScriptFilterEvent before the Flow Board
 * table is AJAX-rendered, so we observe DOM mutations and re-hook drawTable.
 */
(function () {
    const H = (typeof TelehealthFlowboardHelpers !== 'undefined') ? TelehealthFlowboardHelpers : null;

    function moduleBase() {
        // Resolve module root from this script's path. Must index pathname only
        // (not full URL), otherwise invite API URLs become 404s.
        const marker = '/interface/modules/custom_modules/oe-module-telehealth-jse/';
        const scripts = document.getElementsByTagName('script');
        for (let i = 0; i < scripts.length; i++) {
            const src = scripts[i].src || '';
            if (!src) {
                continue;
            }
            try {
                const pathname = new URL(src, window.location.origin).pathname;
                const idx = pathname.indexOf(marker);
                if (idx >= 0) {
                    // Keep trailing module folder, drop anything after it (e.g. /public/js/...)
                    return pathname.substring(0, idx + marker.length - 1);
                }
            } catch (e) {
                const idx = src.indexOf(marker);
                if (idx >= 0) {
                    return marker.slice(0, -1);
                }
            }
        }
        return '/interface/modules/custom_modules/oe-module-telehealth-jse';
    }

    const BASE = moduleBase();
    const BATCH_URL = BASE + '/public/api/invite_status_batch.php';
    const INVITE_URL = BASE + '/public/api/invite.php';
    const READY_URL = BASE + '/public/api/session_ready.php';
    const START_URL = BASE + '/public/index.php';

    let refreshTimer = null;
    let hooked = false;

    function csrfToken() {
        const candidates = [];
        try {
            if (typeof top !== 'undefined' && top.csrf_token_js) {
                candidates.push(top.csrf_token_js);
            }
        } catch (e) {}
        if (typeof window.csrf_token_js === 'string' && window.csrf_token_js) {
            candidates.push(window.csrf_token_js);
        }
        document.querySelectorAll('input[name="csrf_token_form"]').forEach((el) => {
            if (el && el.value) {
                candidates.push(el.value);
            }
        });
        // parent/opener frames sometimes hold the token
        try {
            if (window.parent && window.parent !== window && window.parent.csrf_token_js) {
                candidates.push(window.parent.csrf_token_js);
            }
        } catch (e) {}
        for (let i = 0; i < candidates.length; i++) {
            if (typeof candidates[i] === 'string' && candidates[i].length > 0) {
                return candidates[i];
            }
        }
        return '';
    }

    function isTelehealthRow(row) {
        let textHit = false;
        row.querySelectorAll('td').forEach((td) => {
            const txt = (td.textContent || '');
            if (H ? H.isTelehealthVisitText(txt) : txt.toLowerCase().includes('telehealth')) {
                textHit = true;
            }
        });
        return textHit;
    }

    function buildTooltip(invite) {
        if (H) {
            return H.buildInviteTooltip(invite);
        }
        if (!invite || !invite.invited) {
            return 'Click to queue telehealth invite email';
        }
        const queuedAt = invite.datetime_queued || 'unknown';
        if (invite.sent) {
            return 'Invite sent at ' + (invite.datetime_sent || queuedAt) + ' (queued ' + queuedAt + ')';
        }
        return 'Invite queued at ' + queuedAt + ' (not sent yet)';
    }

    function paintButton(btn, invite) {
        const state = H
            ? H.cameraButtonState(invite)
            : {
                invited: !!(invite && invite.invited),
                colorClass: invite && invite.invited ? 'btn-success' : 'btn-primary',
                title: buildTooltip(invite),
                dataInvited: invite && invite.invited ? '1' : '0',
                dataSent: invite && invite.sent ? '1' : '0',
            };
        btn.classList.remove('btn-primary', 'btn-success', 'btn-danger', 'btn-info', 'btn-secondary');
        btn.classList.add(state.colorClass);
        btn.setAttribute('title', state.title);
        btn.setAttribute('data-invited', state.dataInvited);
        btn.setAttribute('data-sent', state.dataSent);
        if (invite && invite.datetime_queued) {
            btn.setAttribute('data-queued-at', invite.datetime_queued);
        }
    }

    function ensureButton(row, pid) {
        let btn = row.querySelector('.telehealth-camera-btn');
        if (btn) {
            return btn;
        }

        btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-primary ml-1 telehealth-camera-btn';
        // Use both FA4 and FA5 classes + text fallback so icon is visible across themes.
        btn.innerHTML = '<i class="fa fa-video-camera fa-video" aria-hidden="true"></i><span class="telehealth-cam-label"> cam</span>';
        btn.style.whiteSpace = 'nowrap';
        btn.setAttribute('aria-label', 'Telehealth invite');
        btn.setAttribute('data-pid', String(pid));
        const pcEid = parseInt(row.getAttribute('data-appteid') || row.getAttribute('data-eid') || '0', 10);
        if (pcEid > 0) {
            btn.setAttribute('data-pc-eid', String(pcEid));
        }
        const apptStatus = row.getAttribute('data-apptstatus') || '';
        if (apptStatus !== '') {
            btn.setAttribute('data-apptstatus', apptStatus);
        }
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            handleCameraClick(btn, pid);
        });

        const cells = row.querySelectorAll('td');
        // Patient column is typically index 1 when PID is shown.
        let target = null;
        if (cells.length > 1) {
            target = cells[1];
        } else if (cells.length > 0) {
            target = cells[0];
        } else {
            target = row;
        }
        target.appendChild(btn);
        return btn;
    }

    function collectTelehealthRows() {
        const map = {};
        const root = document.getElementById('flb_table') || document;
        root.querySelectorAll('tr[data-pid]').forEach((row) => {
            if (!isTelehealthRow(row)) {
                return;
            }
            const pid = parseInt(row.getAttribute('data-pid') || '0', 10);
            if (pid > 0) {
                map[String(pid)] = row;
            }
        });
        return map;
    }

    function refreshIcons() {
        const rowsByPid = collectTelehealthRows();
        const pids = Object.keys(rowsByPid);
        if (!pids.length) {
            return;
        }

        pids.forEach((pid) => {
            ensureButton(rowsByPid[pid], parseInt(pid, 10));
        });

        if (typeof top !== 'undefined' && typeof top.restoreSession === 'function') {
            top.restoreSession();
        }

        const batchParams = new URLSearchParams({
            pids: pids.join(','),
            // Flow Board status poll must not reset OpenEMR idle timeout.
            skip_timeout_reset: '1',
        });
        fetch(BATCH_URL + '?' + batchParams.toString(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        })
            .then((r) => r.json())
            .then((data) => {
                if (!data || data.status !== 'success' || !data.patients) {
                    return;
                }
                Object.keys(data.patients).forEach((pidKey) => {
                    const row = rowsByPid[pidKey];
                    if (!row) {
                        return;
                    }
                    const btn = ensureButton(row, parseInt(pidKey, 10));
                    paintButton(btn, data.patients[pidKey].invite || null);
                });
            })
            .catch((err) => console.error('Telehealth camera status failed', err));
    }

    function scheduleRefresh(delay) {
        if (refreshTimer) {
            clearTimeout(refreshTimer);
        }
        refreshTimer = setTimeout(function () {
            refreshTimer = null;
            refreshIcons();
        }, typeof delay === 'number' ? delay : 300);
    }

    function rowPcEid(btn) {
        const fromBtn = parseInt(btn.getAttribute('data-pc-eid') || '0', 10);
        if (fromBtn > 0) {
            return fromBtn;
        }
        const row = btn.closest('tr');
        if (!row) {
            return 0;
        }
        return parseInt(row.getAttribute('data-appteid') || row.getAttribute('data-eid') || '0', 10);
    }

    function checkSessionReady(pid, pcEid) {
        let url = READY_URL + '?pid=' + encodeURIComponent(String(pid));
        if (pcEid > 0) {
            url += '&pc_eid=' + encodeURIComponent(String(pcEid));
        }
        return fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        }).then(async (r) => {
            const data = await r.json().catch(() => ({}));
            if (!r.ok) {
                throw new Error(data.message || ('HTTP ' + r.status));
            }
            return data;
        });
    }

    function warnGateFailed(gate) {
        const msg = H
            ? H.buildSessionGateWarning(gate)
            : (gate && gate.message) ||
              'Cannot start telehealth session yet. Patient must be arrived and have an active encounter.';
        window.alert(msg);
    }

    function openSession(pid) {
        if (typeof top !== 'undefined' && typeof top.restoreSession === 'function') {
            top.restoreSession();
        }
        window.open(START_URL + '?patient_id=' + encodeURIComponent(String(pid)), '_blank');
    }

    function handleCameraClick(btn, pid) {
        if (typeof top !== 'undefined' && typeof top.restoreSession === 'function') {
            top.restoreSession();
        }

        const pcEid = rowPcEid(btn);
        btn.disabled = true;
        checkSessionReady(pid, pcEid)
            .then((gate) => {
                const ok = H ? H.canStartSessionFromGate(gate) : !!(gate && gate.ok);
                if (!ok) {
                    warnGateFailed(gate);
                    return null;
                }
                // Conditions met: queue invite if needed, then open provider session.
                return queueInvite(btn, pid, { silentIfAlready: true }).then(() => {
                    openSession(pid);
                });
            })
            .catch((err) => {
                console.error(err);
                window.alert(err.message || 'Unable to verify telehealth start conditions.');
            })
            .finally(() => {
                btn.disabled = false;
            });
    }

    function queueInvite(btn, pid, opts) {
        opts = opts || {};
        const invitedAlready = btn.getAttribute('data-invited') === '1';
        if (H ? !H.shouldQueueInviteOnClick({ invited: invitedAlready }) : invitedAlready) {
            if (!opts.silentIfAlready) {
                window.alert(btn.getAttribute('title') || 'Invite already queued or sent.');
            }
            return Promise.resolve({ skipped: true });
        }

        if (typeof top !== 'undefined' && typeof top.restoreSession === 'function') {
            top.restoreSession();
        }

        const body = new URLSearchParams();
        body.set('pid', String(pid));
        body.set('csrf_token_form', csrfToken());

        return fetch(INVITE_URL, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            },
            body: body.toString(),
        })
            .then(async (r) => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok) {
                    throw new Error(data.message || ('HTTP ' + r.status));
                }
                return data;
            })
            .then((data) => {
                paintButton(btn, data.invite || { invited: true, queued: true, sent: false, datetime_queued: 'just now' });
                if (!opts.silentIfAlready) {
                    window.alert(data.message || 'Invite queued.');
                }
                return data;
            });
    }

    function setupHooks() {
        if (typeof window.refreshMe === 'function' && !window.__telehealthRefreshHooked) {
            window.__telehealthRefreshHooked = true;
            const original = window.refreshMe;
            window.refreshMe = function (fromTimer) {
                const ret = original.apply(this, arguments);
                scheduleRefresh(800);
                return ret;
            };
        }
        if (typeof window.drawTable === 'function' && !window.__telehealthDrawHooked) {
            window.__telehealthDrawHooked = true;
            const originalDraw = window.drawTable;
            window.drawTable = function (data) {
                const ret = originalDraw.apply(this, arguments);
                scheduleRefresh(200);
                return ret;
            };
        }
        if (typeof window.initTableButtons === 'function' && !window.__telehealthInitHooked) {
            window.__telehealthInitHooked = true;
            const originalInit = window.initTableButtons;
            window.initTableButtons = function () {
                const ret = originalInit.apply(this, arguments);
                scheduleRefresh(100);
                return ret;
            };
        }
        hooked = window.__telehealthDrawHooked || window.__telehealthRefreshHooked;
    }

    function observeTable() {
        const root = document.getElementById('flb_table') || document.body;
        if (!root || root.__telehealthObserved) {
            return;
        }
        root.__telehealthObserved = true;
        const obs = new MutationObserver(function () {
            setupHooks();
            scheduleRefresh(150);
        });
        obs.observe(root, { childList: true, subtree: true });
    }

    function init() {
        setupHooks();
        observeTable();
        scheduleRefresh(100);
        // Keep trying briefly while Flow Board AJAX loads
        let tries = 0;
        const boot = setInterval(function () {
            tries += 1;
            setupHooks();
            observeTable();
            refreshIcons();
            if (tries >= 20) {
                clearInterval(boot);
            }
        }, 500);
        setInterval(refreshIcons, 30000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

/**
 * Flow Board telehealth camera icons — invite email only.
 *
 * Blue camera    = no invite yet (click queues email)
 * Amber camera   = invite queued in email_queue but not sent yet
 * Green camera   = invite email sent
 * Red camera     = invite send error
 *
 * Provider session start + arrived/encounter gate is NOT on this button.
 * That lives on Direct Telehealth (patient chart) via session_ready.php.
 */
(function () {
    const HANDLER_VERSION = 'invite-only-v2';
    const H = (typeof TelehealthFlowboardHelpers !== 'undefined') ? TelehealthFlowboardHelpers : null;

    function moduleBase() {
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

    let refreshTimer = null;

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
            : (function () {
                const invited = !!(invite && invite.invited);
                const sent = !!(invite && invite.sent);
                const errored = !!(invite && invite.error);
                let colorClass = 'btn-primary';
                let label = 'invite';
                if (sent) {
                    colorClass = 'btn-success';
                    label = 'invited';
                } else if (errored) {
                    colorClass = 'btn-danger';
                    label = 'error';
                } else if (invited) {
                    colorClass = 'btn-warning';
                    label = 'queued';
                }
                return {
                    invited: invited,
                    colorClass: colorClass,
                    title: buildTooltip(invite),
                    label: label,
                    dataInvited: invited ? '1' : '0',
                    dataSent: sent ? '1' : '0',
                };
            })();
        btn.classList.remove('btn-primary', 'btn-success', 'btn-warning', 'btn-danger', 'btn-info', 'btn-secondary');
        btn.classList.add(state.colorClass);
        btn.setAttribute('title', state.title);
        btn.setAttribute('data-invited', state.dataInvited);
        btn.setAttribute('data-sent', state.dataSent);
        btn.setAttribute('aria-label', state.label === 'invited'
            ? 'Telehealth invite sent'
            : (state.label === 'queued'
                ? 'Telehealth invite queued'
                : 'Queue telehealth invite email'));
        let labelEl = btn.querySelector('.telehealth-cam-label');
        if (!labelEl) {
            labelEl = document.createElement('span');
            labelEl.className = 'telehealth-cam-label';
            btn.appendChild(labelEl);
        }
        labelEl.textContent = ' ' + (state.label || 'invite');
        if (invite && invite.datetime_queued) {
            btn.setAttribute('data-queued-at', invite.datetime_queued);
        }
    }

    function onCameraClick(e) {
        e.preventDefault();
        e.stopPropagation();
        const btn = e.currentTarget;
        const pid = parseInt(btn.getAttribute('data-pid') || '0', 10);
        if (pid <= 0) {
            window.alert('Missing patient id on telehealth invite button.');
            return;
        }
        handleCameraClick(btn, pid);
    }

    function bindCameraClick(btn) {
        if (btn.getAttribute('data-th-handler') === HANDLER_VERSION) {
            return;
        }
        // Replace any prior gate/start handlers from older script versions.
        btn.removeEventListener('click', onCameraClick);
        btn.addEventListener('click', onCameraClick);
        btn.setAttribute('data-th-handler', HANDLER_VERSION);
    }

    function ensureButton(row, pid) {
        let btn = row.querySelector('.telehealth-camera-btn');
        if (!btn) {
            btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-primary ml-1 telehealth-camera-btn';
            btn.innerHTML = '<i class="fa fa-envelope" aria-hidden="true"></i><span class="telehealth-cam-label"> invite</span>';
            btn.style.whiteSpace = 'nowrap';
            btn.setAttribute('aria-label', 'Queue telehealth invite email');
            btn.setAttribute('data-pid', String(pid));

            const cells = row.querySelectorAll('td');
            let target = null;
            if (cells.length > 1) {
                target = cells[1];
            } else if (cells.length > 0) {
                target = cells[0];
            } else {
                target = row;
            }
            target.appendChild(btn);
        }

        btn.setAttribute('data-pid', String(pid));
        const pcEid = parseInt(row.getAttribute('data-appteid') || row.getAttribute('data-eid') || '0', 10);
        if (pcEid > 0) {
            btn.setAttribute('data-pc-eid', String(pcEid));
        }
        const apptStatus = row.getAttribute('data-apptstatus') || '';
        if (apptStatus !== '') {
            btn.setAttribute('data-apptstatus', apptStatus);
        }
        bindCameraClick(btn);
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
            .catch((err) => console.error('Telehealth invite status failed', err));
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

    /**
     * Flow Board button is front-desk invite only. Never calls session_ready.
     */
    function handleCameraClick(btn, pid) {
        if (typeof top !== 'undefined' && typeof top.restoreSession === 'function') {
            top.restoreSession();
        }

        btn.disabled = true;
        queueInvite(btn, pid, { silentIfAlready: false })
            .catch((err) => {
                console.error(err);
                window.alert(err.message || 'Unable to queue telehealth invite.');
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

        const token = csrfToken();
        if (!token) {
            return Promise.reject(new Error(
                'Security token missing. Reload Flow Board (full page refresh) and try again.'
            ));
        }

        const body = new URLSearchParams();
        body.set('pid', String(pid));
        body.set('csrf_token_form', token);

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

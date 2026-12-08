(function () {
    const SHIELD_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="currentColor"><path d="M12,1L3,5V11C3,16.55 6.84,21.74 12,23C17.16,21.74 21,16.55 21,11V5L12,1M12,7C13.4,7 14.8,8.6 14.8,10V11.5C15.4,11.9 16,12.4 16,13V16.5C16,17.1 15.4,17.5 14.8,17.5H9.2C8.6,17.5 8,17.1 8,16.5V13C8,12.4 8.6,11.9 9.2,11.5V10C9.2,8.6 10.6,7 12,7M12,8.2C11.2,8.2 10.5,8.7 10.5,9.5V11.5H13.5V9.5C13.5,8.7 12.8,8.2 12,8.2Z"/></svg>';

    function notify(msg) {
        try {
            if (window.OC?.Notification?.showTemporary) {
                OC.Notification.showTemporary(msg);
            }
        } catch (_) {}
    }

    function witnessFile(fileId, fileName, row) {
        const meaning = prompt(
            'Sign & Seal "' + fileName + '"\n\nApproval / Attestation Reason (e.g. Approved, Reviewed, Authored):',
            'Approved'
        );
        if (!meaning) return;

        if (!confirm(
            'Identity Confirmation:\n\nConfirm that you are authorizing the cryptographic seal for "' + fileName + '"?'
        )) return;

        const existingBtn = row?.querySelector('.deepvault-witness-btn');
        if (existingBtn) {
            existingBtn.disabled = true;
            existingBtn.style.opacity = '0.5';
        }

        fetch(OC.generateUrl('/apps/deepvault/api/witness'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'requesttoken': OC.requestToken
            },
            body: JSON.stringify({
                fileId: parseInt(fileId, 10),
                meaning: meaning,
                mfaConfirmed: true
            })
        })
        .then(res => res.json().then(data => ({ status: res.status, data })))
        .then(({ status, data }) => {
            if (existingBtn) {
                existingBtn.disabled = false;
                existingBtn.style.opacity = '1';
            }

            if (status === 402 || data.payment_required) {
                notify('DeepVault is in Read-Only Mode: Upgrade required to seal new files.');
                alert('DeepVault Sealing Paused (Read-Only Mode):\n\n' + data.error + '\n\nExisting dossiers and CSV exports remain accessible.');
                return;
            }

            if (data.error) {
                notify('DeepVault Error: ' + data.error);
                alert('DeepVault Witness Error:\n' + data.error);
                return;
            }

            const prevCount = statusCache[fileId]?.seal_count || 0;
            statusCache[fileId] = {
                sealed: true,
                drifted: false,
                seal_count: prevCount + 1,
                last_sealed_at: data.witnessed_at || new Date().toISOString(),
                dossier_url: data.dossier_url || statusCache[fileId]?.dossier_url
            };
            if (row) syncRowButton(row, fileId);
            if (data.near_limit) {
                notify('Document sealed (#' + data.audit_log_id + ') — Warning: ' + data.seals_used + '/' + data.max_objects + ' seals used.');
            } else {
                notify('Document sealed! Audit ID #' + data.audit_log_id);
            }

            if (confirm('Document cryptographically sealed!\n\nAudit ID: #' + data.audit_log_id + '\nSeal: ' + data.system_seal_hash.substring(0, 16) + '...\n\nOpen Verification Dossier?')) {
                window.open(data.dossier_url, '_blank');
            }
        })
        .catch(err => {
            if (existingBtn) {
                existingBtn.disabled = false;
                existingBtn.style.opacity = '1';
            }
            alert('DeepVault Request Failed: ' + err.message);
        });
    }

    const statusCache = {};
    let statusTimer = null;
    let lastMenuTrigger = null;

    function syncRowButton(row, fileId) {
        const info = statusCache[fileId];
        let btn = row.querySelector('.deepvault-witness-btn');

        if (info && info.sealed) {
            if (!btn) {
                const actionsContainer = row.querySelector('.files-list__row-actions .action-items');
                if (!actionsContainer) return;
                btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'action-item action-item--single files-list__row-action files-list__row-action--inline deepvault-witness-btn';
                btn.style.border = 'none';
                btn.style.background = 'transparent';
                btn.style.boxShadow = 'none';
                btn.style.padding = '0 6px';
                btn.style.cursor = 'pointer';
                btn.style.display = 'inline-flex';
                btn.style.alignItems = 'center';
                btn.style.justifyContent = 'center';
                btn.setAttribute('aria-label', 'View DeepVault Verification Dossier');
                btn.innerHTML = '<span aria-hidden="true" role="img" class="icon-vue files-list__row-action-icon" style="display:flex;align-items:center;justify-content:center;">' + SHIELD_SVG + '</span>';
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const currentFileId = row.getAttribute('data-cy-files-list-row-fileid');
                    const currentFileName = row.getAttribute('data-cy-files-list-row-name') || 'file';
                    if (!currentFileId) return;
                    const currentInfo = statusCache[currentFileId];
                    if (currentInfo?.sealed && currentInfo.dossier_url) {
                        window.open(currentInfo.dossier_url, '_blank');
                    } else {
                        witnessFile(currentFileId, currentFileName, row);
                    }
                });
                const shareTarget = actionsContainer.querySelector('[aria-label*="Share" i], [data-cy-files-list-row-action="share"]')?.closest('.action-item')
                    || actionsContainer.firstElementChild;
                if (shareTarget) {
                    actionsContainer.insertBefore(btn, shareTarget);
                } else {
                    actionsContainer.appendChild(btn);
                }
            }
            btn.dataset.lastFileId = fileId;
            const shieldColor = info.drifted ? '#c53030' : '#22c55e';
            btn.style.setProperty('color', shieldColor, 'important');
            btn.style.setProperty('opacity', '1', 'important');
            const iconSpan = btn.querySelector('.icon-vue');
            if (iconSpan) iconSpan.style.setProperty('color', shieldColor, 'important');
            const svg = btn.querySelector('svg');
            if (svg) {
                svg.style.setProperty('color', shieldColor, 'important');
                svg.style.setProperty('fill', shieldColor, 'important');
            }
            if (info.drifted) {
                btn.title = 'DRIFT DETECTED: File modified since last seal (' + info.last_sealed_at + ') — Click to inspect Dossier';
            } else {
                btn.title = 'Sealed (' + info.seal_count + 'x, last: ' + info.last_sealed_at + ') — Click to open Verification Dossier';
            }
        } else {
            if (btn) btn.remove();
        }
    }

    function scheduleStatusSync() {
        if (statusTimer) clearTimeout(statusTimer);
        statusTimer = setTimeout(() => {
            const rows = document.querySelectorAll('tr[data-cy-files-list-row]');
            const toFetch = [];
            rows.forEach(row => {
                if (row.querySelector('.folder-icon')) return;
                const fid = row?.getAttribute('data-cy-files-list-row-fileid');
                if (!fid) return;
                if (statusCache[fid] !== undefined) {
                    syncRowButton(row, fid);
                } else if (!toFetch.includes(fid)) {
                    toFetch.push(fid);
                }
            });

            if (toFetch.length === 0) return;

            fetch(OC.generateUrl('/apps/deepvault/api/status'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'requesttoken': OC.requestToken
                },
                body: JSON.stringify({ fileIds: toFetch.map(id => parseInt(id, 10)) })
            })
            .then(r => r.json())
            .then(data => {
                const statuses = data?.statuses || {};
                toFetch.forEach(fid => {
                    statusCache[fid] = statuses[fid] || { sealed: false };
                });
                document.querySelectorAll('tr[data-cy-files-list-row]').forEach(row => {
                    if (row.querySelector('.folder-icon')) return;
                    const fid = row?.getAttribute('data-cy-files-list-row-fileid');
                    if (fid) syncRowButton(row, fid);
                });
            })
            .catch(() => {});
        }, 120);
    }

    function injectMenuAction() {
        if (!lastMenuTrigger || (Date.now() - lastMenuTrigger.ts > 2000)) return;
        const { row, fileId, fileName } = lastMenuTrigger;
        if (!fileId) return;

        const menu = row.querySelector('[role="menu"], ul.action-item__menu')
            || document.querySelector('.v-popper__popper--shown ul, .v-popper__popper[aria-hidden="false"] ul, body > .v-popper__popper [role="menu"]');
        if (!menu) return;

        const existing = menu.querySelector('.deepvault-menu-action');
        if (existing) {
            if (existing.dataset.fileId === fileId) return;
            existing.remove();
        }

        const templateLi = menu.querySelector('li');
        if (!templateLi) return;

        const li = templateLi.cloneNode(true);
        li.classList.add('deepvault-menu-action');
        li.dataset.fileId = fileId;

        const iconEl = li.querySelector('.icon-vue, .action-button__icon, svg');
        if (iconEl) {
            if (iconEl.tagName.toLowerCase() === 'svg') {
                iconEl.outerHTML = SHIELD_SVG;
            } else {
                iconEl.innerHTML = SHIELD_SVG;
            }
        }

        const textEl = li.querySelector('.action-button__text, .button-vue__text') || li.querySelector('span:last-child');
        const isSealed = Boolean(statusCache[fileId]?.sealed);
        const isDrifted = Boolean(statusCache[fileId]?.drifted);
        if (textEl) {
            textEl.textContent = isDrifted ? 'Re-seal Modified File (DeepVault)' : (isSealed ? 'Re-seal with DeepVault' : 'Seal with DeepVault');
        }

        const actionTarget = li.querySelector('button, a') || li;
        actionTarget.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
            document.body.click();
            witnessFile(fileId, fileName, row);
        });

        menu.prepend(li);
    }

    document.addEventListener('click', function (e) {
        const row = e.target.closest('tr[data-cy-files-list-row]');
        const trigger = e.target.closest('.files-list__row-actions .action-item:last-child, button[aria-haspopup="menu"], button[aria-expanded]');
        if (row && trigger && !row.querySelector('.folder-icon')) {
            lastMenuTrigger = {
                row: row,
                fileId: row.getAttribute('data-cy-files-list-row-fileid'),
                fileName: row.getAttribute('data-cy-files-list-row-name') || 'file',
                ts: Date.now()
            };
            [20, 80, 180, 350].forEach(ms => setTimeout(injectMenuAction, ms));
        }
    }, true);

    let lastHref = location.href;
    function attachButtons() {
        if (location.href !== lastHref) {
            lastHref = location.href;
            Object.keys(statusCache).forEach(k => delete statusCache[k]);
        }
        const rows = document.querySelectorAll('tr[data-cy-files-list-row]');
        rows.forEach(row => {
            if (row.querySelector('.folder-icon')) return;
            const fileId = row.getAttribute('data-cy-files-list-row-fileid');
            if (fileId && statusCache[fileId] !== undefined) {
                syncRowButton(row, fileId);
            }
        });
        scheduleStatusSync();
        injectMenuAction();
    }

    let scheduled = false;
    const observer = new MutationObserver(() => {
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(() => {
            scheduled = false;
            attachButtons();
        });
    });

    observer.observe(document.body, { childList: true, subtree: true });
    attachButtons();
    console.log('[DeepVault] Inline Witness UI active.');
})();

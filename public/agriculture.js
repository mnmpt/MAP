
const userId = String(document.body.dataset.user);
const prefix = 'agrioffice-record:' + userId + ':';
const syncLabel = document.querySelector('[data-sync-label]');
const items = document.querySelector('[data-sync-items]');
const toast = document.querySelector('.toast');
const offlineWorkspace = document.body.hasAttribute('data-offline-workspace');
const localDataChannel = 'BroadcastChannel' in window ? new BroadcastChannel('map-local-data') : null;
let busy = false;
let queuedPage = 0;
const queuedPageSize = 5;
let toastTimer;
let legacyMigration;

const localDatabase = new Promise((resolve, reject) => {
    if (!('indexedDB' in window)) {
        reject(new Error('This browser does not support offline storage.'));
        return;
    }
    const request = indexedDB.open('map-agriculture-offline', 1);
    request.onupgradeneeded = () => {
        const database = request.result;
        if (!database.objectStoreNames.contains('entries')) database.createObjectStore('entries', {keyPath: 'key'});
        if (!database.objectStoreNames.contains('settings')) database.createObjectStore('settings', {keyPath: 'key'});
    };
    request.onsuccess = () => {
        request.result.onversionchange = () => request.result.close();
        resolve(request.result);
    };
    request.onerror = () => reject(request.error || new Error('Could not open offline storage.'));
});

async function databaseRequest(storeName, mode, operation) {
    const database = await localDatabase;
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, mode);
        const request = operation(transaction.objectStore(storeName));
        let result;
        request.onsuccess = () => { result = request.result; };
        request.onerror = () => reject(request.error || new Error('Offline storage request failed.'));
        transaction.oncomplete = () => resolve(result);
        transaction.onabort = () => reject(transaction.error || new Error('Offline storage transaction failed.'));
        transaction.onerror = () => reject(transaction.error || new Error('Offline storage transaction failed.'));
    });
}

async function writeRows(storeName, rows) {
    if (!rows.length) return;
    const database = await localDatabase;
    await new Promise((resolve, reject) => {
        const transaction = database.transaction(storeName, 'readwrite');
        const store = transaction.objectStore(storeName);
        rows.forEach(row => store.put(row));
        transaction.oncomplete = resolve;
        transaction.onabort = () => reject(transaction.error || new Error('Offline storage migration failed.'));
        transaction.onerror = () => reject(transaction.error || new Error('Offline storage migration failed.'));
    });
}

async function migrateLegacyStorage() {
    if (!legacyMigration) {
        legacyMigration = (async () => {
            const marker = await databaseRequest('settings', 'readonly', store => store.get('legacy-storage-migrated-v1'));
            if (marker?.value) return;

            const entryRows = [];
            const settingRows = [];
            const keysToRemove = [];
            let storageReadable = true;
            try {
                for (const key of Object.keys(localStorage)) {
                    const value = localStorage.getItem(key);
                    if (value === null) continue;
                    if (key.startsWith('agrioffice-record:')) {
                        const [, legacyUserId] = key.split(':');
                        try {
                            const entry = JSON.parse(value);
                            if (legacyUserId && entry?.fields && entry.url) {
                                entryRows.push({key, userId: legacyUserId, entry});
                                keysToRemove.push(key);
                            }
                        } catch {
                            // Leave malformed legacy data in place for recovery.
                        }
                    } else if (key.startsWith('map-offline-passcode:')) {
                        try {
                            const setting = JSON.parse(value);
                            if (setting?.salt && setting?.verifier) {
                                settingRows.push({key, value: setting});
                                keysToRemove.push(key);
                            }
                        } catch {
                            // Leave malformed legacy data in place for recovery.
                        }
                    }
                }
            } catch {
                storageReadable = false;
            }

            await writeRows('entries', entryRows);
            await writeRows('settings', storageReadable
                ? [...settingRows, {key: 'legacy-storage-migrated-v1', value: true}]
                : settingRows);
            keysToRemove.forEach(key => {
                try { localStorage.removeItem(key); } catch { /* IndexedDB now has the saved copy. */ }
            });
        })();
    }

    return legacyMigration;
}

async function getLocalSetting(key) {
    await migrateLegacyStorage();
    const row = await databaseRequest('settings', 'readonly', store => store.get(key));

    return row?.value;
}

async function setLocalSetting(key, value) {
    await migrateLegacyStorage();
    await databaseRequest('settings', 'readwrite', store => store.put({key, value}));
    localDataChannel?.postMessage({type: 'updated'});
}

async function putQueuedEntry(key, entry) {
    await migrateLegacyStorage();
    await databaseRequest('entries', 'readwrite', store => store.put({key, userId, entry}));
    localDataChannel?.postMessage({type: 'updated'});
}

async function getQueuedEntry(key) {
    await migrateLegacyStorage();
    const row = await databaseRequest('entries', 'readonly', store => store.get(key));

    return row?.userId === userId ? row.entry : null;
}

async function removeQueuedEntry(key) {
    await migrateLegacyStorage();
    await databaseRequest('entries', 'readwrite', store => store.delete(key));
    localDataChannel?.postMessage({type: 'updated'});
}

async function queued() {
    await migrateLegacyStorage();
    const rows = await databaseRequest('entries', 'readonly', store => store.getAll());

    return rows.filter(row => row.userId === userId && row.entry?.fields && row.entry.url)
        .map(row => [row.key, row.entry]);
}

function notify(message) {
    toast.textContent = message;
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 6500);
}

function clearFormErrors(form) {
    form.querySelectorAll('[data-field-error]').forEach(message => {
        const field = form.elements.namedItem(message.dataset.fieldName);
        const controls = field instanceof RadioNodeList ? Array.from(field) : [field];
        controls.forEach(control => {
            if (!control) return;
            control.classList.remove('field-invalid');
            control.removeAttribute('aria-invalid');
            const describedBy = (control.getAttribute('aria-describedby') || '').split(/\s+/)
                .filter(id => id && id !== message.id);
            if (describedBy.length) control.setAttribute('aria-describedby', describedBy.join(' '));
            else control.removeAttribute('aria-describedby');
        });
        message.remove();
    });
    form.querySelector('[data-form-error]')?.remove();
}

function showFormError(form, errors, fallback) {
    clearFormErrors(form);
    let message = form.querySelector('[data-form-error]');
    if (!message) {
        message = document.createElement('div');
        message.className = 'notice error';
        message.dataset.formError = '';
        message.setAttribute('role', 'alert');
        form.prepend(message);
    }
    const messages = Object.values(errors || {}).flat(Infinity).filter(value => typeof value === 'string');
    message.textContent = messages.length ? messages.join(' ') : fallback;

    let firstInvalidField = null;
    Object.entries(errors || {}).forEach(([fieldName, fieldErrors]) => {
        const field = form.elements.namedItem(fieldName);
        const control = field instanceof RadioNodeList ? field.item(0) : field;
        const fieldMessage = Object.values({messages: fieldErrors}).flat(Infinity)
            .filter(value => typeof value === 'string').join(' ');
        if (!control || control.type === 'hidden' || !fieldMessage) return;

        const fieldNotice = document.createElement('small');
        fieldNotice.className = 'field-error-message';
        fieldNotice.dataset.fieldError = '';
        fieldNotice.dataset.fieldName = fieldName;
        fieldNotice.id = `field-error-${crypto.randomUUID()}`;
        fieldNotice.textContent = fieldMessage;
        control.classList.add('field-invalid');
        control.setAttribute('aria-invalid', 'true');
        const describedBy = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        control.setAttribute('aria-describedby', [...describedBy, fieldNotice.id].join(' '));
        control.insertAdjacentElement('afterend', fieldNotice);
        firstInvalidField ??= control;
    });

    if (firstInvalidField) {
        firstInvalidField.focus({preventScroll: true});
        firstInvalidField.scrollIntoView({block: 'center', behavior: 'smooth'});
    } else {
        message.scrollIntoView({block: 'nearest', behavior: 'smooth'});
    }
}

async function showState() {
    if (!syncLabel || !items) return;

    let entries;
    try {
        entries = await queued();
    } catch {
        syncLabel.textContent = 'Offline storage unavailable';
        items.textContent = 'This browser could not open the offline record store.';
        return;
    }
    for (const [, entry] of entries) {
        const recordId = entry.fields._method === 'DELETE' ? entry.fields.record_id : null;
        if (recordId && /^\d+$/.test(String(recordId))) {
            document.querySelectorAll('[data-record-id]').forEach(row => {
                if (row.dataset.recordId === String(recordId)) row.remove();
            });
        }
    }
    const connected = navigator.onLine;
    syncLabel.textContent = (connected ? 'Online' : 'Offline') + (entries.length ? ' · ' + entries.length + ' queued' : '');
    syncLabel.parentElement.classList.toggle('offline', !connected);
    items.replaceChildren();
    if (!entries.length) items.textContent = 'No saved drafts.';
    const editing = new Map(Array.from(document.querySelectorAll('form[data-editing-draft]')).map(form => [form.dataset.editingDraft, form]));
    const pageCount = Math.ceil(entries.length / queuedPageSize);
    queuedPage = Math.min(queuedPage, Math.max(0, pageCount - 1));
    const pageStart = queuedPage * queuedPageSize;
    for (const [key, entry] of entries.slice(pageStart, pageStart + queuedPageSize)) {
        const row = document.createElement('div');
        row.className = 'queue-item';
        const description = document.createElement('span');
        const title = entry.fields.name || entry.fields.farmer_name || entry.fields.first_name || 'Record draft';
        description.textContent = title + ' · ' + (entry.error || 'Waiting to sync');
        const editForm = offlineWorkspace && !entry.fields._method
            ? Array.from(document.querySelectorAll('[data-draft-form]')).find(form => form.dataset.draftForm ===
                (entry.fields.register || entry.fields.crop || (entry.fields.transaction ? 'tilapia' : new URL(entry.url, location.href).pathname.split('/').pop())))
            : null;
        if (editForm) {
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'secondary';
            edit.textContent = 'Edit draft';
            edit.disabled = busy || editing.has(key);
            edit.addEventListener('click', () => {
                editForm.dataset.editingDraft = key;
                for (const [field, value] of Object.entries(entry.fields)) {
                    const input = editForm.elements.namedItem(field);
                    if (!input || input.type === 'hidden' && field !== 'submission_id') continue;
                    if (value && input instanceof HTMLSelectElement && input.hasAttribute('data-barangay-select') &&
                        !Array.from(input.options).some(option => option.value === value)) {
                        const option = new Option(value, value);
                        option.dataset.draftBarangay = '';
                        input.add(option);
                    }
                    if (input.type === 'checkbox') input.checked = input.value === value;
                    else input.value = value ?? '';
                }
                if (editForm.dataset.draftForm === 'tilapia' && entry.fields.area_sqm != null) {
                    editForm.elements.hectares.value = entry.fields.area_sqm;
                    editForm.elements.hectares_unit.value = 'sqm';
                }
                editForm.closest('dialog').showModal();
            });
            row.append(description, edit);
        }
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'secondary';
        remove.textContent = 'Discard';
        remove.disabled = busy || editing.has(key);
        remove.addEventListener('click', async () => {
            if (confirm('Discard this unsynced entry?')) {
                try {
                    await removeQueuedEntry(key);
                    await showState();
                } catch {
                    notify('This device could not remove the saved draft.');
                }
            }
        });
        if (!editForm) row.append(description);
        row.append(remove);
        items.append(row);
    }
    if (pageCount > 1) {
        const pager = document.createElement('div');
        pager.className = 'records-pagination';
        const status = document.createElement('p');
        status.textContent = `Page ${queuedPage + 1} of ${pageCount}`;
        pager.append(status);
        for (const [label, offset] of [['Previous', -1], ['Next', 1]]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'secondary';
            button.textContent = label;
            const targetPage = queuedPage + offset;
            button.disabled = targetPage < 0 || targetPage >= pageCount;
            button.addEventListener('click', () => {
                queuedPage = targetPage;
                showState();
            });
            pager.append(button);
        }
        items.append(pager);
    }
}

async function currentSession() {
    const result = await fetch(document.body.dataset.sync, {headers: {Accept: 'application/json'}, cache: 'no-store'});
    if (!result.ok || result.redirected) return null;
    const session = await result.json();
    return String(session.user) === document.body.dataset.user ? session : null;
}

function offlinePasscodeKey(userId) {
    return 'map-offline-passcode:' + userId;
}

function offlineLockKey(userId) {
    return 'map-offline-locked:' + userId;
}

function bytesToHex(bytes) {
    return Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
}

function hexToBytes(hex) {
    return new Uint8Array(hex.match(/.{2}/g).map(byte => Number.parseInt(byte, 16)));
}

async function deriveOfflineVerifier(passcode, salt) {
    const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(passcode), 'PBKDF2', false, ['deriveBits']);
    const bits = await crypto.subtle.deriveBits({
        name: 'PBKDF2', salt: hexToBytes(salt), iterations: 310000, hash: 'SHA-256',
    }, key, 256);

    return bytesToHex(new Uint8Array(bits));
}

function sameVerifier(left, right) {
    if (typeof left !== 'string' || typeof right !== 'string' || left.length !== right.length) return false;
    let difference = 0;
    for (let index = 0; index < left.length; index++) difference |= left.charCodeAt(index) ^ right.charCodeAt(index);
    return difference === 0;
}

const passcodeLabels = Array.from(document.querySelectorAll('[data-offline-passcode-reset-label]'), element => ({
    element,
    setupLabel: element.textContent,
}));

function updatePasscodeLabels(hasPasscode) {
    passcodeLabels.forEach(({element, setupLabel}) => {
        element.textContent = hasPasscode ? element.dataset.offlinePasscodeResetLabel : setupLabel;
    });
}

async function refreshPasscodeLabels() {
    if (!passcodeLabels.length) return;
    const savedPasscode = await getLocalSetting(offlinePasscodeKey(userId)).catch(() => null);
    updatePasscodeLabels(Boolean(savedPasscode?.salt && savedPasscode?.verifier));
}

async function initializeOfflineAccess() {
    const lock = document.querySelector('[data-offline-lock]');
    if (!lock) {
        await refreshPasscodeLabels();
        return;
    }

    const userId = document.body.dataset.user;
    const content = document.querySelector('[data-offline-content]');
    const setupPanel = document.querySelector('[data-offline-setup]');
    const unlockForm = document.querySelector('[data-offline-unlock]');
    const setupForm = document.querySelector('[data-offline-passcode-form]');
    const logoutButton = document.querySelector('[data-offline-logout]');
    const message = document.querySelector('[data-offline-lock-message]');
    const showLockMessage = (value, isError = true) => {
        message.textContent = value;
        message.classList.toggle('error', isError);
        message.hidden = false;
    };
    const showMissingPasscode = () => {
        unlockForm.reset();
        unlockForm.hidden = true;
        showLockMessage('No offline passcode is saved here for this account. Reconnect, sign in, and choose Set offline passcode from your account menu.', false);
    };

    const savedPasscode = await getLocalSetting(offlinePasscodeKey(userId)).catch(() => null);
    logoutButton.hidden = !savedPasscode?.salt || !savedPasscode?.verifier;
    updatePasscodeLabels(!logoutButton.hidden);
    logoutButton.addEventListener('click', async () => {
        try {
            await setLocalSetting(offlineLockKey(userId), true);
        } catch {
            notify('Could not save the offline logout on this device.');
            return;
        }
        lock.hidden = false;
        content.hidden = true;
        setupPanel.hidden = true;
        unlockForm.hidden = false;
        unlockForm.reset();
        showLockMessage('Enter your offline passcode to unlock this workspace again.', false);
    });

    const [onlineSession, isLocked] = await Promise.all([
        navigator.onLine ? currentSession().catch(() => null) : null,
        getLocalSetting(offlineLockKey(userId)).catch(() => false),
    ]);
    if (onlineSession && (!isLocked || savedPasscode === undefined)) {
        lock.hidden = true;
        content.hidden = false;
        setupPanel.hidden = false;
        if (location.hash === '#offline-passcode') {
            setupForm.elements.passcode.focus();
        }
    } else {
        lock.hidden = false;
        content.hidden = true;
        setupPanel.hidden = true;
        if (!window.crypto?.subtle) {
            unlockForm.hidden = true;
            showLockMessage('Offline sign-in requires this workspace to be opened over HTTPS.');
            return;
        }
        try {
            const savedPasscode = await getLocalSetting(offlinePasscodeKey(userId));
            unlockForm.hidden = !savedPasscode?.salt || !savedPasscode?.verifier;
            if (unlockForm.hidden) {
                showMissingPasscode();
            } else {
                message.hidden = true;
            }
        } catch {
            unlockForm.hidden = true;
            showLockMessage('This device could not read its saved offline sign-in.');
        }
    }

    unlockForm.addEventListener('submit', async event => {
        event.preventDefault();
        const button = unlockForm.querySelector('button[type=submit], button:not([type])');
        button.disabled = true;
        try {
            const savedPasscode = await getLocalSetting(offlinePasscodeKey(userId));
            if (!savedPasscode?.salt || !savedPasscode?.verifier) {
                showMissingPasscode();
                return;
            }
            const verifier = await deriveOfflineVerifier(unlockForm.elements.passcode.value, savedPasscode.salt);
            if (!sameVerifier(verifier, savedPasscode.verifier)) {
                showLockMessage('That offline passcode is incorrect. Try again.');
                return;
            }
            await setLocalSetting(offlineLockKey(userId), false);
            lock.hidden = true;
            content.hidden = false;
            unlockForm.reset();
            showState();
        } catch {
            showLockMessage('MAPS couldn’t unlock the offline workspace. Reconnect and sign in to check your offline passcode settings.');
        } finally {
            button.disabled = false;
        }
    });
}

function initializePasscodeForm() {
    const setupForm = document.querySelector('[data-offline-passcode-form]');
    if (!setupForm) return;

    const setupStatus = setupForm.querySelector('[data-offline-passcode-status]');
    const logoutButton = document.querySelector('[data-offline-logout]');
    setupForm.closest('dialog')?.addEventListener('close', () => {
        setupForm.reset();
        if (setupStatus) setupStatus.textContent = '';
    });

    setupForm.addEventListener('submit', async event => {
        event.preventDefault();
        const button = setupForm.querySelector('button[type=submit], button:not([type])');
        button.disabled = true;
        if (setupStatus) {
            setupStatus.textContent = '';
            setupStatus.classList.remove('error');
        }
        try {
            const current = await currentSession();
            if (!current) throw new Error('Reconnect and sign in again before setting an offline passcode.');
            const passcode = setupForm.elements.passcode.value;
            if (passcode !== setupForm.elements.passcode_confirmation.value) {
                throw new Error('The offline passcodes do not match.');
            }
            const salt = bytesToHex(crypto.getRandomValues(new Uint8Array(16)));
            const verifier = await deriveOfflineVerifier(passcode, salt);
            const previousPasscode = await getLocalSetting(offlinePasscodeKey(userId));
            await setLocalSetting(offlinePasscodeKey(userId), {salt, verifier});
            const savedMessage = previousPasscode?.salt && previousPasscode?.verifier
                ? 'Offline passcode reset in this browser.'
                : 'Offline passcode saved in this browser.';
            if (logoutButton) logoutButton.hidden = false;
            updatePasscodeLabels(true);
            prepareOfflineWorkspace();
            setupForm.reset();
            if (setupStatus) setupStatus.textContent = savedMessage;
            else notify(savedMessage);
        } catch (error) {
            const errorMessage = error.message || 'Could not save the offline passcode in this browser.';
            if (setupStatus) {
                setupStatus.classList.add('error');
                setupStatus.textContent = errorMessage;
            } else {
                notify(errorMessage);
            }
        } finally {
            button.disabled = false;
        }
    });
}

async function send(entry, token) {
    const url = new URL(entry.url, location.href);
    if (url.origin !== location.origin) return {status: 422, error: 'Invalid draft destination.'};
    const response = await fetch(url, {
        method: entry.fields._method || 'POST',
        headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token},
        body: JSON.stringify(entry.fields),
    });
    if (response.ok && !response.redirected) return {};
    const payload = await response.json().catch(() => null);
    return {
        status: response.status,
        error: payload?.message || 'Sign in again before syncing.',
        errors: payload?.errors || {},
    };
}

async function sync() {
    if (busy || !navigator.onLine) return;
    busy = true;
    let entries;
    try {
        entries = await queued();
    } catch {
        busy = false;
        notify('This device could not open its offline record store.');
        return;
    }
    if (!entries.some(([, entry]) => !entry.error)) {
        busy = false;
        return;
    }
    await showState();
    let saved = 0;
    try {
        const session = await currentSession();
        if (!session) {
            notify('Sign in to the same account to sync your entries.');
            return;
        }
        for (const [key, entry] of entries) {
            if (entry.error || !(await getQueuedEntry(key)) || Array.from(document.querySelectorAll('form[data-editing-draft]'))
                .some(form => form.dataset.editingDraft === key)) continue;
            const result = await send(entry, session.token);
            if (!result.error) {
                await removeQueuedEntry(key);
                saved++;
            } else if ([403, 404, 409, 422].includes(result.status)) {
                await putQueuedEntry(key, {...entry, error: result.error});
            } else {
                notify(result.error);
                break;
            }
        }
    } catch {
        notify('The office server could not be reached. Entries are still queued.');
    } finally {
        busy = false;
        await showState();
        if (saved) notify(saved + (saved === 1 ? ' entry synced. Reload to refresh the records.' : ' entries synced. Reload to refresh the records.'));
    }
}

const sidebarToggle = document.querySelector('.sidebar-toggle');
if (sidebarToggle) {
    const sidebar = document.getElementById(sidebarToggle.getAttribute('aria-controls'));
    const shell = sidebar.closest('.shell');
    const navigation = sidebar.querySelector('nav');
    const compactLayout = window.matchMedia('(max-width: 900px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const sidebarStateKey = `map-sidebar:${document.body.dataset.user}`;
    let savedSidebar;
    let closingAnimations = null;
    try {
        savedSidebar = JSON.parse(sessionStorage.getItem(sidebarStateKey));
    } catch {
        // The menu still works when browser storage is unavailable.
    }
    const setSidebarOpen = open => {
        sidebar.hidden = !open;
        sidebar.inert = false;
        shell.classList.toggle('sidebar-closed', !open);
        sidebarToggle.setAttribute('aria-expanded', String(open));
        closingAnimations?.forEach(animation => animation.cancel());
        closingAnimations = null;
    };
    setSidebarOpen(!compactLayout.matches && (savedSidebar?.open ?? true));
    sidebarToggle.hidden = false;
    const restoreSidebar = () => {
        if (sidebar.hidden) return;
        if (savedSidebar) {
            sidebar.scrollTop = savedSidebar.scrollTop ?? 0;
            if (savedSidebar.href === location.href && Number.isFinite(savedSidebar.linkOffset)) {
                const link = Array.from(navigation.querySelectorAll('a')).find(item => item.href === savedSidebar.href);
                if (link) {
                    sidebar.scrollTop += link.getBoundingClientRect().top - sidebar.getBoundingClientRect().top
                        - savedSidebar.linkOffset;
                }
            }
        }
        const activeLink = navigation.querySelector('a.active');
        if (!activeLink) return;
        const bounds = sidebar.getBoundingClientRect();
        const active = activeLink.getBoundingClientRect();
        const inset = 8;
        if (active.top < bounds.top + inset) {
            sidebar.scrollTop += active.top - bounds.top - inset;
        } else if (active.bottom > bounds.bottom - inset) {
            sidebar.scrollTop += active.bottom - bounds.bottom + inset;
        }
    };
    restoreSidebar();
    window.addEventListener('pageshow', restoreSidebar);
    const saveSidebar = link => {
        const open = sidebarToggle.getAttribute('aria-expanded') === 'true';
        savedSidebar = {
            open,
            scrollTop: open ? sidebar.scrollTop : (savedSidebar?.scrollTop ?? 0),
            href: link?.href,
            linkOffset: link ? link.getBoundingClientRect().top - sidebar.getBoundingClientRect().top : undefined,
        };
        try {
            sessionStorage.setItem(sidebarStateKey, JSON.stringify(savedSidebar));
        } catch {
            // Navigation still works when browser storage is unavailable.
        }
    };
    let openedWithToggle = false;
    const closeSidebar = (animate = false) => {
        if (sidebar.hidden || closingAnimations) return;

        const focusWasInSidebar = sidebar.contains(document.activeElement);
        saveSidebar();
        if (focusWasInSidebar) sidebarToggle.focus({preventScroll: true});

        if (animate && !reducedMotion.matches && typeof sidebar.animate === 'function') {
            const {width, height} = sidebar.getBoundingClientRect();
            const timing = {duration: 380, easing: 'ease-in-out', fill: 'forwards'};
            const compact = compactLayout.matches;
            const keyframes = compact ? [
                {height: `${height}px`, opacity: 1},
                {height: '0px', paddingBlock: '0px', borderBottomWidth: '0px', opacity: 0, transform: 'translateY(-8px)'},
            ] : [
                {width: `${width}px`, opacity: 1},
                {width: `${width}px`, opacity: 0, transform: 'translateX(-100%)'},
            ];
            const animations = [sidebar.animate(keyframes, timing)];
            if (!compact) {
                animations.push(shell.animate([
                    {gridTemplateColumns: `${width}px minmax(0, 1fr)`},
                    {gridTemplateColumns: '0px minmax(0, 1fr)'},
                ], timing));
            }

            closingAnimations = animations;
            sidebar.inert = true;
            sidebarToggle.setAttribute('aria-expanded', 'false');
            Promise.allSettled(animations.map(animation => animation.finished)).then(() => {
                if (closingAnimations === animations) setSidebarOpen(false);
            });
        } else {
            setSidebarOpen(false);
        }
        saveSidebar();
    };
    const dismissOutside = event => {
        if (sidebar.hidden || !(compactLayout.matches || openedWithToggle)) return;
        if (!sidebar.contains(event.target) && !sidebarToggle.contains(event.target)) closeSidebar(true);
    };
    document.addEventListener('click', dismissOutside);
    document.addEventListener('touchmove', dismissOutside, {passive: true});
    document.addEventListener('wheel', dismissOutside, {passive: true});
    sidebar.addEventListener('pointerleave', event => {
        if (event.pointerType === 'mouse' && !sidebar.hidden && (compactLayout.matches || openedWithToggle)
            && !sidebarToggle.contains(event.relatedTarget)) {
            closeSidebar(true);
        }
    });
    let followingSidebarLink = false;
    navigation.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        followingSidebarLink = link.hash === '' || link.pathname !== location.pathname || link.search !== location.search;
        if (compactLayout.matches) closeSidebar();
        else saveSidebar(link);
    });
    window.addEventListener('pagehide', () => {
        if (closingAnimations) setSidebarOpen(false);
        if (!followingSidebarLink) saveSidebar();
        followingSidebarLink = false;
    });
    sidebarToggle.addEventListener('click', () => {
        if (!sidebar.hidden && !closingAnimations) {
            closeSidebar();
            return;
        }
        openedWithToggle = true;
        setSidebarOpen(true);
        restoreSidebar();
        saveSidebar();
    });
    sidebar.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            closeSidebar();
            sidebarToggle.focus();
        }
    });
}

const pausedDraftForms = new WeakSet();

document.querySelectorAll('[data-open]').forEach(button => {
    button.addEventListener('click', () => {
        const dialog = document.getElementById(button.dataset.open);
        const form = dialog.querySelector('[data-draft-form]');
        if (form && !pausedDraftForms.delete(form)) {
            form.reset();
            form.elements.record_date.value = new Intl.DateTimeFormat('en-CA', {timeZone: 'Asia/Manila'}).format(new Date());
        }
        dialog.showModal();
    });
});
document.querySelectorAll('[data-close]').forEach(button => {
    button.addEventListener('click', () => button.closest('dialog').close());
});
document.querySelectorAll('[data-history-pages]').forEach(dialog => {
    const controls = dialog.querySelector('[data-history-controls]');
    if (!controls) return;

    const pages = Array.from(dialog.querySelectorAll('[data-history-page]'));
    const previous = controls.querySelector('[data-history-previous]');
    const next = controls.querySelector('[data-history-next]');
    const count = controls.querySelector('[data-history-count]');
    let currentPage = 0;
    const showPage = page => {
        currentPage = page;
        pages.forEach((rows, index) => { rows.hidden = index !== page; });
        count.textContent = `Page ${page + 1} of ${pages.length}`;
        previous.disabled = page === 0;
        next.disabled = page === pages.length - 1;
    };
    previous.addEventListener('click', () => showPage(currentPage - 1));
    next.addEventListener('click', () => showPage(currentPage + 1));
    showPage(0);
    controls.hidden = false;
});
document.querySelector('[data-retry]')?.addEventListener('click', sync);

document.querySelectorAll('[data-record]').forEach(form => {
    const dialog = form.closest('dialog');
    const loadedAnimals = form.querySelector('[data-mortality-source="loaded"]');
    const harvestedAnimals = form.querySelector('[data-mortality-source="harvested"]');
    const mortalityCount = form.querySelector('[data-mortality-result]');
    if (loadedAnimals && harvestedAnimals && mortalityCount) {
        const updateMortalityCount = () => {
            if (loadedAnimals.value === '') {
                mortalityCount.value = '';
                return;
            }

            const loadedCount = Number(loadedAnimals.value);
            const harvestedCount = Number(harvestedAnimals.value || 0);
            mortalityCount.value = Number.isFinite(loadedCount) && Number.isFinite(harvestedCount)
                ? Math.max(loadedCount - harvestedCount, 0)
                : '';
        };

        loadedAnimals.addEventListener('input', updateMortalityCount);
        harvestedAnimals.addEventListener('input', updateMortalityCount);
        updateMortalityCount();
    }
    if (dialog) {
        let startedOutside = false;
        let closingFromBackdrop = false;
        const isBackdrop = event => {
            const {left, right, top, bottom} = dialog.getBoundingClientRect();
            return event.target === dialog &&
                (event.clientX < left || event.clientX >= right || event.clientY < top || event.clientY >= bottom);
        };

        dialog.addEventListener('pointerdown', event => {
            startedOutside = event.button === 0 && isBackdrop(event);
        });
        dialog.addEventListener('click', async event => {
            const dismiss = startedOutside && isBackdrop(event);
            startedOutside = false;
            if (!dismiss || closingFromBackdrop) return;

            closingFromBackdrop = true;
            if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
                const animation = dialog.animate([
                    {opacity: 1, transform: 'translateY(0)'},
                    {opacity: 0, transform: 'translateY(8px)'},
                ], {duration: 150, easing: 'ease-in', fill: 'forwards'});
                await animation.finished.catch(() => {});
                if (closingFromBackdrop && dialog.open) dialog.close();
                animation.cancel();
            } else {
                dialog.close();
            }
        });
        dialog.addEventListener('close', () => {
            const preserve = closingFromBackdrop;
            closingFromBackdrop = false;
            if (!form.dataset.draftForm) return;
            if (preserve) {
                pausedDraftForms.add(form);
                return;
            }

            delete form.dataset.editingDraft;
            form.querySelectorAll('[data-draft-barangay]').forEach(option => option.remove());
            form.reset();
            showState();
        });
    }
    form.addEventListener('input', () => clearFormErrors(form));
    form.addEventListener('change', () => clearFormErrors(form));
    form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        clearFormErrors(form);
        const button = form.querySelector('button[type=submit], button:not([type])');
        const fields = Object.fromEntries(new FormData(form));
        const token = fields._token;
        delete fields._token;
        const entry = {url: form.action, fields};
        const queueKey = form.dataset.editingDraft || prefix + crypto.randomUUID();
        if (fields.submission_id === '') fields.submission_id = crypto.randomUUID();
        button.disabled = true;
        try {
            if (navigator.onLine && !offlineWorkspace) {
                let result;
                try {
                    result = await send(entry, token);
                } catch {
                    // A reconnect can retry the same submission ID or revision.
                }
                if (result) {
                    if (!result.error) {
                        location.reload();
                        return;
                    }
                    if (result.status < 500) {
                        showFormError(form, result.errors, result.error);
                        return;
                    }
                }
            }
            await putQueuedEntry(queueKey, entry);
            if (fields.submission_id) {
                form.reset();
                form.elements.submission_id.value = crypto.randomUUID();
            }
            dialog?.close();
            if (form.dataset.deleteRecordId) {
                document.querySelectorAll('[data-record-id]').forEach(row => {
                    if (row.dataset.recordId === form.dataset.deleteRecordId) row.remove();
                });
            }
            notify('Draft saved on this device. It will sync when the server is reachable.');
            showState();
            if (offlineWorkspace) {
                delete form.dataset.editingDraft;
                sync();
            }
        } catch {
            notify('This device could not store the entry. Keep the form open and try again.');
        } finally {
            button.disabled = false;
        }
    });
});

window.addEventListener('online', () => { showState(); sync(); });
window.addEventListener('offline', showState);
localDataChannel?.addEventListener('message', () => showState());
localDataChannel?.addEventListener('message', refreshPasscodeLabels);
window.addEventListener('pageshow', event => {
    if (event.persisted) refreshPasscodeLabels();
});
showState();
sync();
setInterval(sync, 30000);

const offlineStatus = document.querySelector('[data-offline-status]');
let preparingOfflineWorkspace;

function prepareOfflineWorkspace() {
    if (!offlineStatus || !navigator.onLine || preparingOfflineWorkspace) return;
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        offlineStatus.textContent = 'Offline reopening requires HTTPS or localhost.';
        return;
    }

    offlineStatus.textContent = 'Preparing offline workspace…';
    let timeout;
    let channel;
    const preparation = navigator.serviceWorker.register(document.body.dataset.workerUrl)
        .then(() => navigator.serviceWorker.ready)
        .then(registration => new Promise((resolve, reject) => {
            if (timeout === undefined) {
                reject(new Error('Offline workspace preparation expired.'));
                return;
            }
            channel = new MessageChannel();
            channel.port1.onmessage = ({data}) => resolve(data.ready);
            registration.active.postMessage({type: 'prepare-workspace', user: userId}, [channel.port2]);
        }));
    const deadline = new Promise((resolve, reject) => {
        timeout = setTimeout(() => reject(new Error('Offline workspace preparation timed out.')), 15000);
    });
    preparingOfflineWorkspace = Promise.race([preparation, deadline])
        .then(async ready => {
            const passcode = await getLocalSetting(offlinePasscodeKey(userId)).catch(() => null);
            offlineStatus.textContent = ready
                ? (passcode?.salt && passcode?.verifier ? 'Ready to use offline.' : 'Set an offline passcode from your account menu first.')
                : 'Could not prepare the offline workspace.';
        })
        .catch(() => { offlineStatus.textContent = 'Offline workspace could not be prepared.'; })
        .finally(() => {
            clearTimeout(timeout);
            timeout = undefined;
            channel?.port1.close();
            preparingOfflineWorkspace = null;
        });
}

window.addEventListener('online', prepareOfflineWorkspace);
prepareOfflineWorkspace();
initializePasscodeForm();
initializeOfflineAccess();

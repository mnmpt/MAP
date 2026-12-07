<header class="offline-passcode-heading">
    <span class="tile-icon" aria-hidden="true"><span class="passcode-icon"></span></span>
    <div>
        <h2 id="offline-setup-heading" data-offline-passcode-reset-label="Reset offline passcode">Set an offline passcode</h2>
        <p>Unlock your saved workspace in this browser when you lose your connection.</p>
    </div>
</header>
<form class="offline-passcode-form" data-offline-passcode-form>
    <div class="offline-passcode-fields">
        <label>
            Offline passcode
            <input name="passcode" type="password" autocomplete="new-password" minlength="8" aria-describedby="offline-passcode-hint" required>
            <span id="offline-passcode-hint">Use at least 8 characters.</span>
        </label>
        <label>
            Confirm offline passcode
            <input name="passcode_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        </label>
    </div>
    <div class="offline-passcode-actions">
        @if ($showClose ?? false)
            <button class="secondary" type="button" data-close>Close</button>
        @endif
        <button type="submit" data-offline-passcode-reset-label="Reset passcode">Save passcode</button>
        <p class="offline-passcode-status" role="status" data-offline-passcode-status></p>
    </div>
</form>

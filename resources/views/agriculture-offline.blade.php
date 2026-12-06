<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Offline workspace · MAP | LGU Sulop</title>
    <link rel="stylesheet" href="{{ asset('agriculture.css') }}">
    <script src="{{ asset('agriculture.js') }}" defer></script>
</head>
<body data-user="{{ $user->id }}" data-sync="{{ route('sync.session') }}" data-offline-workspace>
<main class="content offline-workspace">
    <section class="panel" data-offline-lock aria-labelledby="offline-login-heading">
        <h1 id="offline-login-heading">Sign in offline</h1>
        <p>Unlock this device's saved workspace with your offline passcode.</p>
        <form class="stack" data-offline-unlock hidden>
            <label>Offline passcode <input name="passcode" type="password" autocomplete="current-password" required></label>
            <button type="submit">Unlock workspace</button>
        </form>
        <p class="notice error" data-offline-lock-message role="status" hidden></p>
    </section>
    <div data-offline-content hidden>
        <header class="banner">
            <div>
                <p class="kicker">LGU SULOP</p>
                <h1>Offline workspace</h1>
                <p>Save record drafts on this device. MAP syncs them once it can reach the server and confirm your sign-in.</p>
            </div>
            <div class="offline-actions">
                <a class="button light" href="{{ route('dashboard') }}">Open online dashboard</a>
                <button class="button light" type="button" data-offline-logout hidden>Log out</button>
            </div>
        </header>
        <section class="panel" data-offline-setup hidden aria-labelledby="offline-setup-heading">
            <h2 id="offline-setup-heading">Set an offline passcode</h2>
            <p>Choose a passcode with at least 8 characters. You need to set it while signed in and online on this device.</p>
            <form class="stack" data-offline-passcode-form>
                <label>Offline passcode <input name="passcode" type="password" autocomplete="new-password" minlength="8" required></label>
                <label>Confirm offline passcode <input name="passcode_confirmation" type="password" autocomplete="new-password" minlength="8" required></label>
                <button type="submit">Save passcode on this device</button>
            </form>
        </section>
        <section class="panel" aria-labelledby="draft-heading">
            <div class="section-head">
                <h2 id="draft-heading">Record drafts</h2>
                <button class="sync-control" type="button" data-retry><span class="dot"></span><span data-sync-label>Checking connection</span></button>
            </div>
            <div data-sync-items></div>
        </section>
        <section class="panel" aria-labelledby="offline-forms">
            <h2 id="offline-forms">Add a record</h2>
            <div class="offline-form-list">
                @foreach ($forms as $key => $definition)
                    <button type="button" class="secondary" data-open="draft-{{ $key }}">{{ $definition['label'] }}</button>
                    <dialog id="draft-{{ $key }}" aria-labelledby="draft-title-{{ $key }}">
                        <h2 id="draft-title-{{ $key }}">{{ $definition['label'] }}</h2>
                        <form method="post" action="{{ route('records.store', $definition['sector']) }}" class="stack" data-record data-draft-form="{{ $key }}">
                            <input type="hidden" name="submission_id" value="">
                            @if ($key === 'tilapia')
                                @include('agriculture-tilapia-fields', ['entry' => null])
                            @else
                                @include('agriculture-fields', [
                                    'entry' => null, 'sector' => $definition['sector'], 'livestockRegister' => $definition['register'] ?? null,
                                    'livestockRegisters' => $modules['livestock'][4], 'crop' => $definition['crop'] ?? null,
                                    'cropLabels' => $modules['high-value-crops'][4], 'year' => now('Asia/Manila')->year,
                                    'plantingMonth' => null, 'monthlyAccomplished' => false, 'barangay' => '',
                                ])
                            @endif
                            <div class="dialog-actions"><button type="button" class="secondary" data-close>Cancel</button><button>Save draft</button></div>
                        </form>
                    </dialog>
                @endforeach
            </div>
        </section>
    </div>
</main>
<div class="toast" role="status" hidden></div>
</body>
</html>

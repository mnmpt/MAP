<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Offline workspace · MAPS | LGU Sulop</title>
    <link rel="stylesheet" href="{{ asset('agriculture.css') }}">
    <script src="{{ asset('agriculture.js') }}" defer></script>
</head>
<body data-user="{{ $user->id }}" data-sync="{{ route('sync.session') }}" data-offline-workspace>
<main class="content offline-workspace">
    <section class="panel" data-offline-lock aria-labelledby="offline-login-heading">
        <header class="offline-lock-heading">
            <span class="tile-icon" aria-hidden="true"><span class="passcode-icon"></span></span>
            <h1 id="offline-login-heading">Sign in offline</h1>
        </header>
        <p>Enter your offline passcode to open the workspace saved in this browser.</p>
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
                @if ($summary !== null)
                    <h1>Offline Office Overview</h1>
                    <p>{{ $snapshot->year }} totals · Updated {{ $snapshot->format('M j, Y, g:i A') }} Philippine time</p>
                @else
                    <h1>Offline workspace</h1>
                    <p>Save record drafts on this device. MAPS syncs them once it can reach the server and confirm your sign-in.</p>
                @endif
            </div>
            <div class="offline-actions">
                <a class="button light" href="{{ route('dashboard') }}">
                    Open online dashboard <span aria-hidden="true">→</span>
                </a>
                <button class="secondary offline-logout" type="button" data-offline-logout hidden>
                    Log out <span class="passcode-icon" aria-hidden="true"></span>
                </button>
            </div>
        </header>
        <section class="panel offline-passcode" id="offline-passcode" data-offline-setup hidden aria-labelledby="offline-setup-heading">
            @include('agriculture-offline-passcode')
        </section>
        @if ($summary !== null)
            <div class="cards">
                @foreach ($summary as $key => $metrics)
                    <article class="panel sector-card">
                        <h2>{{ $modules[$key][0] }}</h2>
                        <dl>
                            @foreach ($metrics as $label => $value)
                                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                            @endforeach
                        </dl>
                    </article>
                @endforeach
            </div>
        @else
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
        @endif
    </div>
</main>
<div class="toast" role="status" hidden></div>
</body>
</html>

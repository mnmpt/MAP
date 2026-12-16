<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AgricultureController extends Controller
{
    private const RECORDS_PER_PAGE = 5;

    private const REGISTRATION_SECTORS = [
        'corn' => 'Corn',
        'rice' => 'Rice',
        'livestock' => 'Poultry and Livestock',
        'high-value-crops' => 'High Value Crops',
        'fisheries' => 'Fisheries',
    ];

    public function loginPage(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('dashboard') : view('agriculture-login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);

        if (! Auth::attemptWhen($credentials, fn (User $user): bool => $user->hasApprovedWorkspace())) {
            throw ValidationException::withMessages(['email' => 'Check your email and password. New accounts require approval before signing in.']);
        }

        $request->session()->regenerate();

        $sector = $request->user()->sector;
        $destination = $sector === 'head' ? route('dashboard') : route('sector', $sector);

        return redirect()->intended($destination);
    }

    public function registrationPage(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('dashboard') : view('agriculture-login', ['sectors' => self::REGISTRATION_SECTORS]);
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users',
            'password' => ['bail', 'required', 'string', 'min:12', 'confirmed', function (string $attribute, string $password, \Closure $fail): void {
                if (strlen($password) > 72 || str_contains($password, "\0")) {
                    $fail('Use a password of at most 72 bytes without null characters.');
                }
            }],
            'sector' => ['required', 'string', Rule::in(array_keys(self::REGISTRATION_SECTORS))],
        ]);

        try {
            DB::transaction(function () use ($data): void {
                $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
                DB::table('sector_requests')->insert([
                    'user_id' => $user->id,
                    'sector' => $data['sector'],
                    'reason' => 'New employee registration',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'The email has already been taken.']);
        }

        return redirect()->route('login')->with('notice', 'Registration submitted. The Agriculture Head must approve your sector before you can sign in.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function syncSession(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->id, 'token' => csrf_token()])
            ->header('Cache-Control', 'no-store');
    }

    public function resign(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->sector === 'head', 403);

        User::query()->whereKey($user->id)->whereNull('resigned_at')->update([
            'resigned_at' => now(),
            'remember_token' => null,
        ]);

        return $this->logout($request)->with('notice', 'You have resigned. Your saved records have been archived.');
    }

    public function archive(Request $request, ?int $employee = null): View
    {
        abort_unless($request->user()->sector === 'head', 403);

        $visible = $this->visible($request);
        $archivedEmployees = User::query()->whereNotNull('resigned_at');
        $archivedEmployee = $employee === null ? null : (clone $archivedEmployees)->findOrFail($employee);
        $employees = $archivedEmployee === null
            ? $archivedEmployees->latest('resigned_at')->orderByDesc('id')->paginate(self::RECORDS_PER_PAGE)
            : null;
        $archivedRecords = $archivedEmployee === null
            ? null
            : $this->records()->where('user_id', $archivedEmployee->id)->orderByDesc('record_date')->orderByDesc('id')->paginate(self::RECORDS_PER_PAGE);

        return view('agriculture', compact('visible', 'employees', 'archivedEmployee', 'archivedRecords'));
    }

    public function offlineWorkspace(Request $request): Response
    {
        $user = $request->user();
        $modules = config('agriculture');
        $snapshot = now('Asia/Manila');
        $summary = $user->sector === 'head' ? $this->overviewSummary($modules, $snapshot->year, 0) : null;
        $forms = [];
        foreach ($summary === null ? $modules : [] as $sector => [$label]) {
            if (! $this->canCreateRecord($user, $sector)) {
                continue;
            }
            $forms[$sector] = ['sector' => $sector, 'label' => $label];
            if ($sector === 'livestock') {
                foreach ($modules['livestock'][4] as $register => [$registerLabel]) {
                    $forms[$register] = ['sector' => $sector, 'label' => $registerLabel, 'register' => $register];
                }
            }
            if ($sector === 'fisheries') {
                $forms['tilapia'] = ['sector' => $sector, 'label' => 'Tilapia Dispersal'];
            }
            if ($sector === 'high-value-crops') {
                foreach ($modules[$sector][4] as $crop => $cropLabel) {
                    $forms[$crop] = ['sector' => $sector, 'label' => $cropLabel.' Production Report', 'crop' => $crop];
                }
            }
        }

        return response()->view('agriculture-offline', compact('user', 'forms', 'modules', 'summary', 'snapshot'))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-MAP-Offline-Workspace', (string) $user->id);
    }

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->sector !== 'head') {
            return redirect()->route('sector', $user->sector);
        }

        $visible = $this->visible($request);
        [$year, $quarter] = $this->period($request);
        $summary = $this->overviewSummary($visible, $year, $quarter);
        $previous = $this->previousRice($visible, $year, $quarter);
        $recent = $this->records()->whereIn('sector', array_keys($visible))
            ->latest()->orderByDesc('id')->paginate(self::RECORDS_PER_PAGE)->withQueryString();

        return view('agriculture', compact('visible', 'summary', 'recent', 'year', 'quarter', 'previous'));
    }

    private function overviewSummary(array $visible, int $year, int $quarter): array
    {
        $overviewSectors = array_diff(array_keys($visible), ['vaccine', 'fertilizer']);
        $summary = $this->summary($overviewSectors, $year, $quarter);
        $farmerNames = [];
        $farmerRecords = $this->records()->whereIn('sector', array_keys($visible))
            ->select('id', 'sector', 'details->name as name', 'details->farmer_name as farmer_name')->lazyById();
        foreach ($farmerRecords as $record) {
            [$name, $key] = $this->farmerIdentity($record->sector, (array) $record);
            if ($name !== '') {
                $farmerNames[$key] = true;
            }
        }
        $summary['farmers'] = ['Total farmers (all time)' => count($farmerNames)];

        return $summary;
    }

    public function sector(Request $request, string $sector): View|RedirectResponse|Response
    {
        if ($sector === 'farmers' && ! $request->boolean('profiles')) {
            return redirect()->route('farmers.directory', $request->only('q'));
        }
        $visible = $this->visible($request);
        abort_unless(isset(config('agriculture')[$sector]), 404);
        abort_unless(isset($visible[$sector]), 403);
        [$year, $quarter] = $this->period($request);
        $search = $request->validate(['q' => 'nullable|string|max:160'])['q'] ?? '';
        $query = $this->visibleRecords()->where('sector', $sector);
        $recordId = $request->validate(['record_id' => 'nullable|integer|min:1'])['record_id'] ?? null;
        if ($recordId !== null) {
            $query->where('id', $recordId);
        }
        $format = $request->validate(['format' => ['nullable', 'in:pdf']])['format'] ?? null;
        $livestockRegister = null;
        $poultryTotals = null;
        if ($sector === 'livestock') {
            $livestockRegister = $request->validate([
                'register' => ['nullable', 'string', Rule::in(array_keys(config('agriculture.livestock')[4]))],
            ])['register'] ?? null;
            if ($livestockRegister === null) {
                $query->whereNull('details->register');
            } else {
                $query->where('details->register', $livestockRegister);
            }
        }
        $tilapiaRegister = $sector === 'fisheries' && $request->query('register') === 'tilapia';
        $showTilapiaSection = $sector === 'fisheries' && ! $tilapiaRegister;
        if ($tilapiaRegister) {
            $query->whereLike('details->species', 'Tilapia');
        }
        $plantingMonth = null;
        $plantingTotals = [];
        $crop = null;
        $barangay = '';
        $monthlyAccomplished = $sector === 'high-value-crops' && $request->query('report') === 'monthly-accomplished';
        if ($sector === 'high-value-crops') {
            $filters = $request->validate([
                'crop' => ['nullable', Rule::in(array_keys(config('agriculture.high-value-crops')[4]))],
                'barangay' => 'nullable|string|max:100',
            ]);
            $crop = $filters['crop'] ?? null;
            $barangay = $filters['barangay'] ?? '';
            if ($crop !== null) {
                $query->where('details->crop', $crop);
            }
            if ($barangay !== '') {
                $query->where('details->area', $barangay);
            }
        }
        $cropReport = $crop !== null || $monthlyAccomplished;
        abort_if($format !== null && ! ($sector === 'corn' || $tilapiaRegister || $cropReport || $livestockRegister !== null), 404);
        $month = $request->validate(['month' => 'nullable|date_format:Y-m'])['month'] ?? null;
        if ($month === null && ($sector === 'corn' || $crop !== null || $monthlyAccomplished || $livestockRegister === 'vaccination')) {
            $month = now('Asia/Manila')->format('Y-m');
        }
        if ($search !== '') {
            $query->where(fn (Builder $query) => $query->whereLike('details->name', '%'.$search.'%')
                ->orWhereLike($sector === 'farmers' ? 'details->barangay' : 'details->area', '%'.$search.'%')
                ->orWhereLike('details->farmer_name', '%'.$search.'%'));
        }
        if ($sector === 'fertilizer' && in_array($request->query('status'), ['Collected', 'Pending'], true)) {
            $query->where('details->status', $request->query('status'));
        }
        if ($month !== null) {
            $plantingMonth = Carbon::createFromFormat('!Y-m', $month);
            $start = $plantingMonth->toDateString();
            $end = $plantingMonth->copy()->addMonth()->toDateString();
        } else {
            [$start, $end] = $this->periodBounds($year, $livestockRegister === null ? $quarter : 0);
        }
        $query->where('record_date', '>=', $start)->where('record_date', '<', $end);
        $canWrite = $this->canWriteSector($request->user(), $sector);
        $vaccinationColumns = $livestockRegister === 'vaccination' ? $this->vaccinationColumns($canWrite) : [];
        if ($vaccinationColumns !== [] && $format === 'pdf') {
            return $this->livestockVaccinationPdfReport(
                $plantingMonth,
                $query->orderByDesc('record_date')->orderByDesc('id')->get(['record_date', 'details']),
                $vaccinationColumns,
            );
        }
        if ($sector === 'corn') {
            $plantingTotals = $this->cornAreas((clone $query)->select('id', 'details')->lazyById()
                ->map(fn (object $record) => json_decode($record->details, true)));
            if ($format === 'pdf') {
                return $this->cornPdfReport(
                    $plantingMonth,
                    (clone $query)->orderByDesc('record_date')->orderByDesc('id')->get(['details']),
                );
            }
        }
        if ($tilapiaRegister && $format === 'pdf') {
            return $this->tilapiaPdfReport(
                (clone $query)->orderByDesc('record_date')->orderByDesc('id')->get(['record_date', 'details']),
                $this->canWriteSector($request->user(), $sector),
            );
        }
        if ($livestockRegister === 'routine-services' && $format === 'pdf') {
            return $this->routineServicesPdfReport(
                $query->orderByDesc('record_date')->orderByDesc('id')->get(['record_date', 'details']),
                $this->canWriteSector($request->user(), $sector),
            );
        }
        if ($cropReport && $format === 'pdf') {
            $reportRecords = $query->orderByDesc('record_date')->orderByDesc('id')->get(['details']);

            return $monthlyAccomplished
                ? $this->monthlyAccomplishedPdfReport($plantingMonth, $barangay, $reportRecords)
                : $this->cropPdfReport($crop, $plantingMonth, $barangay, $reportRecords);
        }
        if ($livestockRegister === 'poultry-farms') {
            $poultryTotals = (clone $query)->select('id', 'details')->lazyById()->reduce(
                function (array $totals, object $record): array {
                    $details = json_decode($record->details, true);

                    return [$totals[0] + ($details['heads'] ?? 0), $totals[1] + ($details['eggs'] ?? 0)];
                },
                [0, 0],
            );
            if ($format === 'pdf') {
                return $this->poultryFarmsPdfReport(
                    $year,
                    $query->orderByDesc('record_date')->orderByDesc('id')->get(['details']),
                    $poultryTotals,
                );
            }
        }
        if ($livestockRegister === null) {
            $summary = $this->summarize([$sector], collect([$sector => (clone $query)->get(['details'])]));
        } else {
            $summary = [$sector => ['Records' => (clone $query)->count()]];
        }
        $cropOverview = $sector === 'high-value-crops' && $crop === null && ! $monthlyAccomplished;
        $cropSummaries = [];
        if ($cropOverview) {
            $cropRows = (clone $query)->get(['details'])->map(fn (object $record): array => json_decode($record->details, true));
            $cropSummaries = collect(config('agriculture.high-value-crops')[4])
                ->mapWithKeys(function (string $label, string $cropKey) use ($cropRows): array {
                    $cropRecords = $cropRows->filter(fn (array $details): bool => ($details['crop'] ?? null) === $cropKey);

                    return [$cropKey => [
                        'label' => $label,
                        'records' => $cropRecords->count(),
                        'production' => $cropRecords->sum(fn (array $details): float => (float) ($details['quantity'] ?? 0)),
                    ]];
                })->all();
        }
        $records = $query->orderByDesc('record_date')->orderByDesc('id')->paginate(self::RECORDS_PER_PAGE)->withQueryString();
        $farmerProfileUrls = $sector !== 'farmers' && isset($visible['farmers'])
            ? $this->farmerProfileUrls($sector, $records->items()) : [];
        $canCreate = $this->canCreateRecord($request->user(), $sector)
            && ($request->user()->sector !== 'head' || $sector === 'farmers')
            && ! $cropOverview;
        $canManageRecords = $canCreate && ($request->user()->sector !== 'head' || $sector === 'farmers');

        return view('agriculture', compact('visible', 'summary', 'sector', 'records', 'farmerProfileUrls', 'canWrite', 'canManageRecords', 'canCreate', 'year', 'quarter', 'search', 'plantingMonth', 'plantingTotals', 'tilapiaRegister', 'showTilapiaSection', 'crop', 'barangay', 'monthlyAccomplished', 'livestockRegister', 'poultryTotals', 'vaccinationColumns', 'cropOverview', 'cropSummaries'));
    }

    public function store(Request $request, string $sector): JsonResponse|RedirectResponse
    {
        abort_unless(isset(config('agriculture')[$sector]), 404);
        abort_unless($this->canCreateRecord($request->user(), $sector), 403);
        $data = $this->validateRecord($request->all(), $sector, true);
        $this->records()->insertOrIgnore($this->recordValues($data, $request->user()->id, $sector, $data['submission_id']));

        return $request->expectsJson() ? response()->json(['message' => 'Record saved.']) : back()->with('notice', 'Record saved.');
    }

    public function update(Request $request, string $sector, int $record): JsonResponse|RedirectResponse
    {
        $this->authorizeWrite($request, $sector);
        $query = $this->records()->where('sector', $sector)->where('id', $record);
        if ($request->user()->sector !== 'head' || $sector !== 'farmers') {
            $query->where('user_id', $request->user()->id);
        }
        $current = $query->first();
        abort_if($current === null, 404);
        $data = $this->validateRecord($request->all(), $sector);
        if ($sector === 'livestock' && ($data['register'] ?? null) !== (json_decode($current->details, true)['register'] ?? null)) {
            throw ValidationException::withMessages(['register' => 'A livestock record must stay in its original register.']);
        }
        if ($sector === 'high-value-crops') {
            $data += array_intersect_key(
                json_decode($current->details, true),
                array_flip(['price', 'expenses', 'gross_income', 'net_income']),
            );
        }
        if ($sector === 'high-value-crops' && ! array_key_exists('remarks', $data)) {
            $data['remarks'] = json_decode($current->details, true)['remarks'] ?? null;
        }
        if ($sector === 'farmers') {
            $data += array_intersect_key(json_decode($current->details, true), ['area' => true]);
        }
        $revision = $request->validate(['revision' => 'required|string|max:80'])['revision'];
        $values = $this->recordValues($data, $current->user_id, $sector, $current->submission_id);
        unset($values['created_at']);
        $updated = $query->where('updated_at', $revision)->update($values);
        if (! $updated) {
            $latest = $this->records()->where('sector', $sector)->where('id', $record)->first();
            abort_unless($latest && $latest->details === $values['details'] && $latest->record_date === $values['record_date'], 409, 'This record changed. Reopen it before editing.');
        }

        return $request->expectsJson() ? response()->json(['message' => 'Record updated.']) : back()->with('notice', 'Record updated.');
    }

    public function destroy(Request $request, string $sector, int $record): JsonResponse|RedirectResponse
    {
        $this->authorizeWrite($request, $sector);
        $query = $this->records()->where('sector', $sector)->where('id', $record);
        if ($request->user()->sector !== 'head' || $sector !== 'farmers') {
            $query->where('user_id', $request->user()->id);
        }
        $deleted = $query->delete();
        abort_unless($deleted === 1, 404);

        return $request->expectsJson() ? response()->json(['message' => 'Record removed.']) : back()->with('notice', 'Record removed.');
    }

    public function reports(Request $request): View|Response
    {
        $visible = $this->visible($request);
        [$year, $quarter] = $this->period($request);
        $filters = $request->validate(['sector' => ['nullable', 'string', Rule::in(array_keys(config('agriculture')))], 'format' => 'nullable|in:pdf']);
        $selected = $filters['sector'] ?? null;
        abort_if($selected !== null && ! isset($visible[$selected]), 403);
        $reportSectors = $selected ? [$selected] : array_keys($visible);
        $records = $this->periodRecords($reportSectors, $year, $quarter);
        $summary = $this->summarize($reportSectors, $records);
        $previous = $this->previousRice(array_intersect_key($visible, $summary), $year, $quarter);
        $format = $filters['format'] ?? null;
        $reportTitle = ($quarter ? 'Quarter '.$quarter.' · ' : 'Annual · ').$year;

        if ($format === 'pdf') {
            return $this->pdfReport($reportTitle, $summary, $previous);
        }

        $charts = $this->reportCharts($reportSectors, $records, $summary, $year, $quarter);
        if (in_array('livestock', $reportSectors, true)) {
            $charts['vaccine-types'] = [
                'sector' => 'livestock',
                'title' => 'Livestock vaccinations by vaccine type',
                'values' => $this->vaccinationCounts($year, $quarter),
                'unit' => 'vaccinations',
            ];
        }

        return view('agriculture', compact('visible', 'summary', 'year', 'quarter', 'selected', 'previous', 'reportTitle', 'charts'));
    }

    public function farmerDirectory(Request $request): Response
    {
        $visible = $this->visible($request);
        $search = $request->validate(['q' => 'nullable|string|max:160'])['q'] ?? '';
        $needle = Str::lower(Str::squish($search));
        $directory = [];
        $records = $this->visibleRecords()->whereIn('sector', array_keys($visible))
            ->select('id', 'sector', 'record_date', 'details')->lazyById();

        foreach ($records as $record) {
            $details = json_decode($record->details, true);
            [$name, $key] = $this->farmerIdentity($record->sector, $details);
            if ($name === '' || ! str_contains(Str::lower($name), $needle)) {
                continue;
            }

            $directory[$key] ??= ['name' => $name, 'history' => [], 'restricted' => []];
            $barangay = $record->sector === 'farmers' ? ($details['barangay'] ?? null) : ($details['area'] ?? null);
            $recordUrl = $this->sectorRecordUrl($record, match ($record->sector) {
                'farmers' => ['profiles' => 1],
                'livestock' => ['register' => $details['register'] ?? null],
                'fisheries' => strcasecmp($details['species'] ?? '', 'Tilapia') === 0 ? ['register' => 'tilapia'] : [],
                'high-value-crops' => ['crop' => $details['crop'] ?? null],
                default => [],
            });
            $directory[$key]['history'][] = [
                'date' => $record->record_date,
                'sector' => $record->sector,
                'barangay' => $barangay,
                'url' => $recordUrl,
                'service' => match ($record->sector) {
                    'livestock' => match ($details['register'] ?? null) {
                        'routine-services' => 'Routine animal health service',
                        'vaccination' => 'Animal vaccination',
                        default => 'Livestock loading',
                    },
                    'vaccine' => 'Pet vaccination',
                    'fisheries' => ($details['transaction'] ?? null) === 'Sold' ? 'Tilapia fingerling sale' : 'Fingerling distribution',
                    'fertilizer' => ($details['status'] ?? null) === 'Collected' ? 'Fertilizer allocation (collected)' : 'Fertilizer allocation (pending collection)',
                    'rice' => 'Rice harvest recorded',
                    'corn' => 'Corn planting recorded',
                    'high-value-crops' => 'High value crop production recorded',
                    default => 'Farmer registration',
                },
            ];
            if ($record->sector === 'fertilizer' && ($details['status'] ?? null) === 'Collected' && ! empty($details['collected_at'])) {
                $directory[$key]['history'][] = ['date' => $details['collected_at'], 'sector' => 'fertilizer', 'barangay' => $barangay, 'service' => 'Fertilizer collected', 'url' => $recordUrl];
            }
            if ($record->sector === 'livestock' && ! empty($details['unloaded_at'])) {
                $directory[$key]['history'][] = [
                    'date' => substr($details['unloaded_at'], 0, 10),
                    'sector' => 'livestock',
                    'barangay' => $barangay,
                    'service' => 'Livestock harvest',
                    'url' => $recordUrl,
                ];
            }
        }

        ksort($directory, SORT_NATURAL);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $entries = array_slice($directory, ($page - 1) * self::RECORDS_PER_PAGE, self::RECORDS_PER_PAGE, true);
        $restrictedSectors = array_diff_key(config('agriculture'), $visible);
        if ($entries !== [] && $restrictedSectors !== []) {
            $pending = DB::table('sector_requests')->where('user_id', $request->user()->id)
                ->where('status', 'pending')->pluck('sector')->flip();
            $restrictedRecords = $this->visibleRecords()->whereIn('sector', array_keys($restrictedSectors))
                ->select('id', 'sector', 'details->name as name', 'details->farmer_name as farmer_name')->lazyById();
            foreach ($restrictedRecords as $record) {
                [$name, $key] = $this->farmerIdentity($record->sector, (array) $record);
                if ($name !== '' && isset($entries[$key])) {
                    $entries[$key]['restricted'][$record->sector] = $pending->has($record->sector);
                }
            }
        }
        foreach ($entries as &$farmer) {
            $farmer['history'] = collect($farmer['history'])->sortByDesc('date')->values();
            $farmer['profileUrl'] = $farmer['history']->firstWhere('sector', 'farmers')['url'] ?? null;
            $farmer['registered'] = $farmer['profileUrl'] !== null
                || array_key_exists('farmers', $farmer['restricted']);
            $farmer['barangays'] = $farmer['history']->pluck('barangay')->filter()
                ->unique(fn (string $barangay) => Str::lower(Str::squish($barangay)))->implode(', ');
        }
        unset($farmer);

        $farmerList = new LengthAwarePaginator(array_values($entries), count($directory), self::RECORDS_PER_PAGE, $page, ['path' => $request->url()]);
        $farmerList->withQueryString();

        return response()->view('agriculture', compact('visible', 'farmerList', 'search'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function sectorRecordUrl(object $record, array $options): string
    {
        return route('sector', [
            'sector' => $record->sector,
            'record_id' => $record->id,
            'year' => substr($record->record_date, 0, 4),
            'month' => substr($record->record_date, 0, 7),
        ] + $options).'#sector-record-'.$record->id;
    }

    private function farmerProfileUrls(string $sector, array $records): array
    {
        $recordIdsByName = [];
        foreach ($records as $record) {
            [, $key] = $this->farmerIdentity($sector, json_decode($record->details, true));
            if ($key !== '') {
                $recordIdsByName[$key][] = $record->id;
            }
        }

        $urls = [];
        if ($recordIdsByName === []) {
            return $urls;
        }

        $profiles = $this->visibleRecords()->where('sector', 'farmers')
            ->select('id', 'sector', 'record_date', 'details->name as name')->lazyByIdDesc();
        foreach ($profiles as $profile) {
            [, $key] = $this->farmerIdentity('farmers', (array) $profile);
            if (! isset($recordIdsByName[$key])) {
                continue;
            }

            $url = $this->sectorRecordUrl($profile, ['profiles' => 1]);
            foreach ($recordIdsByName[$key] as $id) {
                $urls[$id] = $url;
            }
            unset($recordIdsByName[$key]);
            if ($recordIdsByName === []) {
                break;
            }
        }

        return $urls;
    }

    private function farmerIdentity(string $sector, array $details): array
    {
        $livestockName = Str::squish($details['farmer_name'] ?? '');
        if ($livestockName === '') {
            $livestockName = ($details['first_name'] ?? '').' '.($details['last_name'] ?? '');
        }

        $name = match ($sector) {
            'livestock' => $livestockName,
            'vaccine', 'rice' => $details['farmer_name'] ?? '',
            default => $details['name'] ?? '',
        };
        $name = Str::squish($name);

        return [$name, Str::lower($name)];
    }

    public function access(Request $request): View
    {
        $visible = $this->visible($request);
        $head = $request->user()->sector === 'head';
        $requests = DB::table('sector_requests')->join('users', 'users.id', '=', 'sector_requests.user_id')
            ->select('sector_requests.*', 'users.name', 'users.email', 'users.sector as assigned_sector')
            ->whereNull('users.resigned_at')
            ->when(! $head, fn (Builder $query) => $query->where('user_id', $request->user()->id))
            ->latest('sector_requests.updated_at')->orderByDesc('sector_requests.id')->paginate(self::RECORDS_PER_PAGE);

        return view('agriculture', compact('visible', 'requests', 'head'));
    }

    public function requestAccess(Request $request): RedirectResponse
    {
        abort_if(in_array($request->user()->sector, ['head', null], true), 403);
        $data = $request->validate([
            'sector' => ['required', Rule::in(array_keys(array_diff_key(config('agriculture'), $this->visible($request))))],
            'reason' => 'required|string|max:500',
        ]);
        $values = ['user_id' => $request->user()->id, 'sector' => $data['sector']];
        $query = DB::table('sector_requests')->where($values)->where('status', 'denied');
        $query->update(['reason' => $data['reason'], 'status' => 'pending', 'updated_at' => now()]);
        DB::table('sector_requests')->insertOrIgnore($values + ['reason' => $data['reason'], 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('notice', 'Access request submitted.');
    }

    public function decideAccess(Request $request, int $grant): RedirectResponse
    {
        abort_unless($request->user()->sector === 'head', 403);
        $data = $request->validate(['status' => 'required|in:approved,denied']);
        DB::transaction(function () use ($grant, $data): void {
            $query = DB::table('sector_requests')->where('id', $grant);
            $access = DB::table('sector_requests')
                ->join('users', 'users.id', '=', 'sector_requests.user_id')
                ->where('sector_requests.id', $grant)
                ->whereNull('users.resigned_at')
                ->select('sector_requests.user_id', 'sector_requests.sector', 'sector_requests.status', 'users.sector as assigned_sector')
                ->lockForUpdate()->first();
            abort_if($access === null, 404);
            if ($access->status === $data['status']) {
                return;
            }
            abort_if($access->assigned_sector === $access->sector, 409, 'This is the employee’s assigned sector.');
            $updated = $query->whereIn('status', $data['status'] === 'approved' ? ['pending'] : ['pending', 'approved'])
                ->update(['status' => $data['status'], 'updated_at' => now()]);
            abort_unless($updated, 409, 'The request was already updated.');
            if ($data['status'] === 'approved' && $access->assigned_sector === null) {
                User::query()->whereKey($access->user_id)->update(['sector' => $access->sector]);
            }
        });

        return back()->with('notice', 'Access updated.');
    }

    private function visible(Request $request): array
    {
        $user = $request->user();
        $sectors = config('agriculture');
        if ($user->sector === 'head') {
            return $sectors;
        }

        $approved = DB::table('sector_requests')->where('user_id', $user->id)->where('status', 'approved')->pluck('sector')->all();
        if ($user->sector === 'livestock') {
            $approved[] = 'vaccine';
        }
        if (in_array($user->sector, ['rice', 'corn'], true)) {
            $approved[] = 'fertilizer';
        }

        return array_intersect_key($sectors, array_flip([$user->sector ?? '', ...$approved]));
    }

    private function authorizeWrite(Request $request, string $sector): void
    {
        abort_unless(isset(config('agriculture')[$sector]), 404);
        abort_unless($this->canCreateRecord($request->user(), $sector), 403);
    }

    private function canCreateRecord(User $user, string $sector): bool
    {
        return $this->canWriteSector($user, $sector)
            || ($sector === 'fertilizer' && in_array($user->sector, ['rice', 'corn'], true));
    }

    private function canWriteSector(User $user, string $sector): bool
    {
        return in_array($user->sector, ['head', $sector], true)
            || ($user->sector === 'livestock' && $sector === 'vaccine');
    }

    private function records(): Builder
    {
        return DB::table('agriculture_records');
    }

    private function visibleRecords(): Builder
    {
        return $this->records()->when(Auth::user()->sector !== 'head', fn (Builder $query): Builder => $query
            ->whereIn('user_id', User::query()->select('id')->whereNull('resigned_at')));
    }

    private function validateRecord(array $input, string $sector, bool $submission = false): array
    {
        $rules = ['record_date' => 'required|date_format:Y-m-d'];
        $fields = config('agriculture')[$sector][3];
        $register = null;
        if ($sector === 'livestock') {
            $registers = config('agriculture.livestock')[4];
            $rules['register'] = ['nullable', 'string', Rule::in(array_keys($registers))];
            $register = is_string($input['register'] ?? null) ? $input['register'] : null;
            $fields = $registers[$register][1] ?? $fields;
        }
        foreach ($fields as $field => [$label, $rule]) {
            $rules[$field] = $rule;
        }
        if ($sector === 'high-value-crops' && ($input['frequency'] ?? null) === 'Monthly') {
            $rules['frequency'] = 'required|in:Monthly';
        }
        $isTilapia = $sector === 'fisheries' && is_string($input['species'] ?? null)
            && strcasecmp(trim($input['species']), 'Tilapia') === 0;
        if ($isTilapia) {
            $rules['hectares'] = 'nullable|required_without:area_sqm|numeric|min:0|max:100000000';
            $rules['area_sqm'] = 'nullable|numeric|min:0|max:1000000000000';
            foreach (config('agriculture.fisheries')[4] as $field => [$label, $rule]) {
                $rules[$field] = $rule;
            }
        }
        if ($submission) {
            $rules['submission_id'] = 'required|uuid';
        }
        if ($sector === 'livestock' && $register === null && is_numeric($input['loaded'] ?? null)) {
            $input['deaths'] = max(0, (int) $input['loaded'] - (int) ($input['harvested'] ?? 0));
        }
        $areaFactors = ['ha' => 1, 'sqm' => 0.0001, 'acre' => 0.40468564224];
        $areaFields = array_keys(array_filter($fields, fn (array $definition): bool => ($definition[2] ?? null) === 'land-area'));
        $unitRules = [];
        foreach ($areaFields as $field) {
            $unitRules[$field.'_unit'] = ['nullable', 'string', Rule::in(array_keys($areaFactors))];
        }
        $units = Validator::make($input, $unitRules)->validate();
        foreach ($areaFields as $field) {
            $unit = $units[$field.'_unit'] ?? 'ha';
            if ($unit !== 'ha' && is_numeric($input[$field] ?? null)) {
                $input[$field] = (float) $input[$field] * $areaFactors[$unit];
            }
        }
        $attributes = $sector === 'livestock' ? ['unloaded_at' => 'harvest time'] : [];
        $data = Validator::make($input, $rules, [], $attributes)->validate();
        $nonTitleCaseFields = ['contact', 'lot_number', 'reference_number', 'register', 'signature'];
        foreach ($data as $field => $value) {
            $fieldRules = $rules[$field] ?? '';
            $fieldRules = is_array($fieldRules) ? implode('|', array_filter($fieldRules, 'is_string')) : $fieldRules;
            if (is_string($value) && str_contains($fieldRules, 'string') && ! in_array($field, $nonTitleCaseFields, true)) {
                $data[$field] = Str::title(Str::squish($value));
            }
        }
        $barangayField = $sector === 'farmers' ? 'barangay' : 'area';
        if (isset($data[$barangayField])) {
            $data[$barangayField] = $this->canonicalBarangay($data[$barangayField]) ?? $data[$barangayField];
        }
        if ($sector === 'vaccine' && strcasecmp(trim($data['vaccine']), 'rabies') === 0) {
            $data['vaccine'] = 'Anti-Rabies';
        }
        if ($sector === 'vaccine') {
            $data['farmer_name'] = $data['name'];
        }
        if ($sector === 'fertilizer') {
            if ($data['bags_collected'] > $data['quantity']) {
                throw ValidationException::withMessages(['bags_collected' => 'Bags collected cannot exceed the bags allocated.']);
            }
            $data['bags_remaining'] = $data['quantity'] - $data['bags_collected'];
            $data['status'] = $data['bags_remaining'] === 0 ? 'Collected' : 'Pending';
            if ($data['status'] === 'Collected' && empty($data['collected_at'])) {
                throw ValidationException::withMessages(['collected_at' => 'Enter the collection date after all allocated bags are collected.']);
            }
        }
        if (in_array($register, ['routine-services', 'vaccination'], true)) {
            $data['name'] = Str::squish($data['first_name'].' '.$data['last_name']);
            $data['farmer_name'] = $data['name'];
        }
        if ($isTilapia && isset($data['area_sqm'])) {
            $data['hectares'] = $data['area_sqm'] / 10000;
            unset($data['area_sqm']);
        }
        if ($sector === 'corn' && $this->totalCornArea($this->cornAreas([$data])) <= 0) {
            throw ValidationException::withMessages(['gmo_yellow' => 'Enter a planted area greater than zero for at least one corn variety.']);
        }
        if ($sector === 'livestock' && $register === null && ($data['harvested'] ?? 0) + $data['deaths'] > $data['loaded']) {
            throw ValidationException::withMessages(['harvested' => 'Harvested animals plus deaths cannot exceed animals loaded.']);
        }

        return $data;
    }

    private function recordValues(array $data, int $user, string $sector, string $submission): array
    {
        $date = $data['record_date'];
        unset($data['record_date'], $data['submission_id']);
        $timestamp = now()->format('Y-m-d H:i:s.u');

        return [
            'user_id' => $user, 'sector' => $sector, 'submission_id' => $submission,
            'record_date' => $date, 'details' => json_encode($data, JSON_THROW_ON_ERROR),
            'updated_at' => $timestamp, 'created_at' => $timestamp,
        ];
    }

    private function period(Request $request): array
    {
        $values = $request->validate(['year' => 'nullable|integer|between:1900,2200', 'quarter' => 'nullable|integer|between:0,4']);

        return [(int) ($values['year'] ?? now('Asia/Manila')->year), (int) ($values['quarter'] ?? 0)];
    }

    private function previousRice(array $visible, int $year, int $quarter): ?float
    {
        if (! isset($visible['rice'])) {
            return null;
        }
        $previousYear = $quarter <= 1 ? $year - 1 : $year;
        $previousQuarter = $quarter === 1 ? 4 : max(0, $quarter - 1);
        $previous = $this->summary(['rice'], $previousYear, $previousQuarter)['rice'];

        return $previous['Records'] > 0 ? (float) $previous['Harvest (kg)'] : null;
    }

    private function summary(array $sectors, int $year, int $quarter): array
    {
        return $this->summarize($sectors, $this->periodRecords($sectors, $year, $quarter));
    }

    private function periodRecords(array $sectors, int $year, int $quarter): Collection
    {
        [$start, $end] = $this->periodBounds($year, $quarter);

        return $this->visibleRecords()->whereIn('sector', $sectors)
            ->where(fn (Builder $query) => $query->where('sector', '!=', 'livestock')->orWhereNull('details->register'))
            ->where('record_date', '>=', $start)->where('record_date', '<', $end)
            ->get(['sector', 'record_date', 'details'])->groupBy('sector');
    }

    /** @return array{string, string} */
    private function periodBounds(int $year, int $quarter): array
    {
        $start = Carbon::create($year, $quarter ? $quarter * 3 - 2 : 1, 1);

        return [$start->toDateString(), $start->addMonths($quarter ? 3 : 12)->toDateString()];
    }

    private function vaccinationCounts(int $year, int $quarter): array
    {
        [$start, $end] = $this->periodBounds($year, $quarter);
        $vaccinations = $this->visibleRecords()->where('sector', 'livestock')->where('details->register', 'vaccination')
            ->where('record_date', '>=', $start)->where('record_date', '<', $end)
            ->select('id', 'details')->lazyById();
        $counts = [];
        $vaccineTypes = [];
        foreach ($vaccinations as $vaccination) {
            $type = Str::squish(json_decode($vaccination->details, true)['vaccine_type'] ?? '') ?: 'Unspecified';
            $label = $vaccineTypes[Str::lower($type)] ??= $type;
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }
        arsort($counts);

        return $counts;
    }

    private function summarize(array $sectors, Collection $records): array
    {
        $results = [];
        foreach ($sectors as $sector) {
            $details = $records->get($sector, collect())->pluck('details')->map(fn (string $json) => json_decode($json, true));
            $results[$sector] = ['Records' => $details->count()] + $this->metrics($sector, $details);
        }

        return $results;
    }

    private function reportCharts(array $sectors, Collection $records, array $summary, int $year, int $quarter): array
    {
        $charts = [];
        $firstMonth = $quarter ? $quarter * 3 - 2 : 1;
        $reportMonths = range($firstMonth, $firstMonth + ($quarter ? 2 : 11));
        foreach ($sectors as $sector) {
            $rows = $records->get($sector, collect());
            $details = $rows->pluck('details')->map(fn (string $json) => json_decode($json, true));
            [$title, $unit, $metric] = match ($sector) {
                'rice' => ['Rice harvest by month', 'kg', 'Harvest (kg)'],
                'corn' => ['Corn area planted by month', 'ha', 'Area planted (ha)'],
                'livestock' => ['Livestock mortality rate by loading month', '%', 'Mortality rate'],
                'fisheries' => ['Fingerlings distributed by month', 'fingerlings', 'Fingerlings distributed'],
                'vaccine' => ['Pet vaccination doses by month', 'doses', 'Doses administered'],
                'fertilizer' => ['Fertilizer collection status', 'bags', null],
                'high-value-crops' => ['High Value Crops harvest by crop', 'kg', null],
                'farmers' => ['Registered farmer profiles by type', 'profiles', null],
            };
            if ($metric !== null) {
                $months = $rows->groupBy(fn (object $row) => (int) substr($row->record_date, 5, 2));
                $values = [];
                foreach ($reportMonths as $month) {
                    $monthDetails = $months->get($month, collect())->pluck('details')->map(fn (string $json) => json_decode($json, true));
                    $value = $this->metrics($sector, $monthDetails)[$metric];
                    $values[Carbon::create($year, $month, 1)->format('M')] = $value === '—' ? null : (float) $value;
                }
            } else {
                $values = match ($sector) {
                    'fertilizer' => ['Collected' => $summary[$sector]['Bags collected'], 'Pending' => $summary[$sector]['Bags pending']],
                    'high-value-crops' => collect(config('agriculture.high-value-crops')[4])
                        ->mapWithKeys(fn (string $label, string $crop) => [$label => round($details->where('crop', $crop)->sum('quantity'), 3)])->all(),
                    'farmers' => $details->countBy(fn (array $profile) => Str::headline(Str::lower(Str::squish($profile['type']))))
                        ->sortDesc()->take(10)->all(),
                };
            }
            $charts[$sector] = compact('title', 'unit', 'values');
            if (! in_array($sector, ['fertilizer', 'vaccine', 'livestock'], true)) {
                $charts['top-barangays-'.$sector] = $this->barangayRankingChart($sector, $details);
            }
            if ($sector === 'rice') {
                $wet = $details->where('season', 'Wet');
                $dry = $details->where('season', 'Dry');
                $charts['rice-harvest-by-season'] = [
                    'sector' => $sector,
                    'title' => 'Rice harvest by season',
                    'unit' => 'kg',
                    'values' => $wet->isEmpty() && $dry->isEmpty() ? [] : [
                        'Wet season' => $wet->isEmpty() ? null : round($wet->sum('quantity'), 2),
                        'Dry season' => $dry->isEmpty() ? null : round($dry->sum('quantity'), 2),
                    ],
                ];
            }
            if ($sector === 'high-value-crops') {
                $cropsByMonth = $rows->groupBy(fn (object $row): int => (int) substr($row->record_date, 5, 2))
                    ->map(fn (Collection $monthRows): Collection => $monthRows->pluck('details')
                        ->map(fn (string $json): array => json_decode($json, true))->groupBy('crop'));
                foreach (config('agriculture.high-value-crops')[4] as $crop => $label) {
                    $cropValues = [];
                    foreach ($reportMonths as $month) {
                        $cropRows = $cropsByMonth->get($month)?->get($crop);
                        $cropValues[Carbon::create($year, $month, 1)->format('M')] = $cropRows === null
                            ? null : round($cropRows->sum('quantity'), 3);
                    }
                    $charts['production-'.$crop] = [
                        'sector' => $sector,
                        'title' => $label.' production by month',
                        'unit' => 'kg',
                        'monthly' => true,
                        'values' => array_filter($cropValues, fn (?float $value): bool => $value !== null) === [] ? [] : $cropValues,
                    ];
                }
            }
            if ($sector === 'fisheries') {
                $loaded = (int) $details->sum('fingerlings_loaded');
                $charts['fingerling-transport'] = [
                    'sector' => $sector,
                    'title' => 'Fingerlings loaded',
                    'unit' => 'fingerlings',
                    'values' => $loaded > 0 ? ['Loaded' => $loaded] : [],
                ];
                $fisheriesByMonth = $rows->groupBy(fn (object $row): int => (int) substr($row->record_date, 5, 2));
                $soldValues = [];
                foreach ($reportMonths as $month) {
                    $monthRows = $fisheriesByMonth->get($month, collect());
                    $soldValues[Carbon::create($year, $month, 1)->format('M')] = $monthRows->isEmpty()
                        ? null
                        : (int) $monthRows->sum(function (object $row): int {
                            $record = json_decode($row->details, true);

                            return ($record['transaction'] ?? null) === 'Sold' ? (int) ($record['quantity'] ?? 0) : 0;
                        });
                }
                $charts['fingerlings-sold'] = [
                    'sector' => $sector,
                    'title' => 'Fingerlings sold by month',
                    'unit' => 'fingerlings',
                    'monthly' => true,
                    'description' => 'Counts records marked Sold in each reporting month.',
                    'values' => $soldValues,
                ];
            }
            if ($sector === 'livestock') {
                $deathsByCause = $details->filter(fn (array $batch): bool => ($batch['deaths'] ?? 0) > 0)
                    ->groupBy(fn (array $batch): string => Str::headline(Str::lower(Str::squish($batch['cause_of_death'] ?? ''))) ?: 'Unspecified')
                    ->map(fn (Collection $batches): int => (int) $batches->sum('deaths'))
                    ->sortDesc()->all();
                $charts['deaths-by-cause'] = [
                    'sector' => $sector,
                    'title' => 'Livestock deaths by cause',
                    'unit' => 'deaths',
                    'values' => $deathsByCause,
                ];
            }
        }

        return $charts;
    }

    private function barangayRankingChart(string $sector, Collection $records): array
    {
        $rankingLimit = 10;
        [$metric, $unit] = match ($sector) {
            'rice' => ['Harvest (kg)', 'kg'],
            'high-value-crops' => ['Production (kg)', 'kg'],
            'corn' => ['Area planted (ha)', 'ha'],
            'fisheries' => ['Fingerlings distributed', 'fingerlings'],
            'farmers' => ['Registered farmer profiles', 'profiles'],
        };

        $barangayField = $sector === 'farmers' ? 'barangay' : 'area';
        $barangayName = fn (array $record): string => Str::squish($record[$barangayField] ?? '');
        $values = $records->groupBy(fn (array $record): string => Str::lower($barangayName($record)))
            ->forget('')
            ->mapWithKeys(fn (Collection $barangayRecords): array => [
                ($this->canonicalBarangay($barangayName($barangayRecords->first())) ?? $barangayName($barangayRecords->first())) => $sector === 'farmers'
                    ? $barangayRecords->count()
                    : $this->metrics($sector, $barangayRecords)[$metric],
            ])->filter(fn (int|float $value): bool => $value > 0)
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)->sortDesc(SORT_NUMERIC)->take($rankingLimit)->all();

        return [
            'sector' => $sector,
            'title' => 'Highest Harvest (Barangay)',
            'description' => 'Top '.$rankingLimit.' barangays by '.Str::lower($metric),
            'unit' => $unit,
            'values' => $values,
        ];
    }

    private function canonicalBarangay(string $barangay): ?string
    {
        $normalized = Str::lower(Str::squish($barangay));

        return array_find(config('barangays'), fn (string $option): bool => Str::lower($option) === $normalized);
    }

    private function metrics(string $sector, Collection $records): array
    {
        $quantity = $records->sum('quantity');
        $distributedFingerlings = $records->sum(fn (array $record): int => ($record['transaction'] ?? null) === 'Sold' ? 0 : (int) ($record['quantity'] ?? 0));
        $soldFingerlings = $records->sum(fn (array $record): int => ($record['transaction'] ?? null) === 'Sold' ? (int) ($record['quantity'] ?? 0) : 0);
        $bagsCollected = $records->sum(fn (array $record): int => isset($record['bags_collected'])
            ? (int) $record['bags_collected']
            : (($record['status'] ?? null) === 'Collected' ? (int) ($record['quantity'] ?? 0) : 0));

        return match ($sector) {
            'corn' => ['Area planted (ha)' => $this->totalCornArea($this->cornAreas($records)), 'Barangays served' => $records->pluck('area')->unique()->count()],
            'high-value-crops' => ['Production (kg)' => round($quantity, 3)],
            'livestock' => [
                'Animals loaded' => $loaded = $records->sum('loaded'),
                'Animals harvested' => $records->sum('harvested'),
                'Deaths' => $deaths = $records->sum('deaths'),
                'Mortality rate' => $loaded ? round($deaths / $loaded * 100, 2).'%' : '—',
            ],
            'vaccine' => ['Doses administered' => $quantity, 'Barangays served' => $records->pluck('area')->unique()->count()],
            'fisheries' => [
                'Fingerlings distributed' => $distributedFingerlings,
                'Fingerlings sold' => $soldFingerlings,
                'Deaths' => $records->sum('deaths'),
                'Areas served' => $records->pluck('area')->unique()->count(),
            ],
            'fertilizer' => ['Bags allocated' => $quantity, 'Bags collected' => $bagsCollected, 'Bags pending' => $quantity - $bagsCollected],
            'rice' => ['Harvest (kg)' => round($quantity, 2), 'Area harvested (ha)' => round($records->sum('hectares'), 4)],
            'farmers' => ['Farmer types' => $records->pluck('type')->map(fn (string $type) => mb_strtolower($type))->unique()->count()],
        };
    }

    private function cornAreas(iterable $records): array
    {
        $totals = [];
        foreach (config('agriculture.corn')[4] as $key => $label) {
            $totals[$key] = ['yellow' => 0.0, 'white' => 0.0];
        }
        foreach ($records as $record) {
            foreach ($totals as $key => $colors) {
                foreach ($colors as $color => $area) {
                    $totals[$key][$color] += (float) ($record[$key.'_'.$color] ?? 0);
                }
            }
        }

        return $totals;
    }

    private function totalCornArea(array $totals): float
    {
        return round(array_sum(array_map('array_sum', $totals)), 4);
    }

    private function cornPdfReport(Carbon $plantingMonth, Collection $records): Response
    {
        $varieties = config('agriculture.corn')[4];
        $totals = $this->cornAreas([]);
        $totalYellow = 0.0;
        $totalWhite = 0.0;
        $sheetRows = [];
        foreach ($records as $index => $record) {
            $details = json_decode($record->details, true);
            $row = [
                $details['technician'] ?? '',
                $details['area'] ?? '',
                $index + 1,
                $details['name'] ?? '',
                $details['gender'] ?? '',
                $details['association'] ?? '',
            ];
            $rowYellow = 0.0;
            $rowWhite = 0.0;
            foreach ($varieties as $key => $label) {
                $yellow = (float) ($details[$key.'_yellow'] ?? 0);
                $white = (float) ($details[$key.'_white'] ?? 0);
                $varietyTotal = $yellow + $white;
                $row[] = $yellow;
                $row[] = $white;
                $row[] = $varietyTotal;
                $totals[$key]['yellow'] += $yellow;
                $totals[$key]['white'] += $white;
                $rowYellow += $yellow;
                $rowWhite += $white;
            }
            $row[] = $rowYellow;
            $row[] = $rowWhite;
            $row[] = $rowYellow + $rowWhite;
            $totalYellow += $rowYellow;
            $totalWhite += $rowWhite;
            $sheetRows[] = $row;
        }

        $footer = ['', '', '', 'TOTAL', '', ''];
        foreach ($varieties as $key => $label) {
            $footer[] = $totals[$key]['yellow'];
            $footer[] = $totals[$key]['white'];
            $footer[] = $totals[$key]['yellow'] + $totals[$key]['white'];
        }
        $footer[] = $totalYellow;
        $footer[] = $totalWhite;
        $footer[] = $totalYellow + $totalWhite;

        $columns = ["AT/s\n(Name)", "Barangay/s\n(Name)", 'Number', "Farmers\n(Name)", 'Gender', 'Association'];
        $groups = [['', 6]];
        $widths = [26, 19, 12, 30, 12, 20];
        foreach ([...array_values($varieties), 'TOTAL'] as $variety) {
            $groups[] = [strtoupper($variety), 3];
            array_push($columns, "Yellow\nArea\nPlanted\n(ha)", "White\nArea\nPlanted\n(ha)", "Total\nArea\nPlanted\n(ha)");
            array_push($widths, 12, 12, 12);
        }

        return $this->downloadPdfTable(
            'corn-monthly-planting-accomplishment-'.$plantingMonth->format('Y-m').'.pdf',
            ['CORN PROGRAM', 'MONTHLY PLANTING ACCOMPLISHMENT (in hectares)', 'For the month of: '.$plantingMonth->format('F Y'), 'PROVINCE: Davao del Sur', 'MUNICIPALITY: SULOP'],
            $columns,
            [...$sheetRows, $footer],
            $widths,
            headerGroups: [
                [['', 6], [strtoupper($plantingMonth->format('F')), count($columns) - 6]],
                $groups,
            ],
            highlightLastRow: true,
        );
    }

    private function vaccinationColumns(bool $canWrite): array
    {
        return [
            ['', [
                ...($canWrite ? ['reason' => ['Reason', 12]] : []),
                'record_date' => ['Date', 12],
                ...($canWrite ? ['purok' => ['Purok', 9]] : []),
                'area' => ['Barangay', 14],
            ]],
            ['Client information', [
                'first_name' => ['First name', 13], 'last_name' => ['Last name', 13],
                ...($canWrite ? ['sex' => ['Sex', 5], 'contact' => ['Contact no.', 13]] : []),
            ]],
            ['Animal information', [
                'species' => ['Species', 10], 'animal_sex' => ['Sex', 5], 'animal_age' => ['Age', 8],
                'animal_color' => ['Color', 9], 'animal_name' => ['Name', 12],
                'breed' => ['Breed', 10], 'animal_birth_date' => ["Date of\nbirth", 12],
            ]],
            ['Vaccine information', [
                'disease' => ['Disease', 11], 'vaccine_type' => ['Vaccine type', 12],
                'lot_number' => ["Batch / lot\nnumber", 12], 'vaccine_source' => ['Vaccine source', 14],
            ]],
            ...($canWrite ? [['', ['remarks' => ['Remarks', 17]]]] : []),
        ];
    }

    private function livestockVaccinationPdfReport(Carbon $month, Collection $records, array $groups): Response
    {
        $columns = array_merge(...array_column($groups, 1));
        $rows = $records->map(function (object $record) use ($columns): array {
            $details = ['record_date' => $record->record_date] + json_decode($record->details, true);

            return array_map(fn (string $field) => $details[$field] ?? '', array_keys($columns));
        })->all();

        return $this->downloadPdfTable(
            'livestock-vaccination-report-'.$month->format('Y-m').'.pdf',
            ['Republic of the Philippines', 'Province of Davao del Sur', 'Municipality of Sulop', 'MUNICIPAL AGRICULTURE OFFICE', 'VACCINATION REPORT', 'For the month of '.$month->format('F Y')],
            array_column($columns, 0),
            $rows,
            array_column($columns, 1),
            headerGroups: [array_map(fn (array $group): array => [$group[0], count($group[1])], $groups)],
            centerHeadings: true,
        );
    }

    private function poultryFarmsPdfReport(int $year, Collection $records, array $totals): Response
    {
        $rows = $records->map(function (object $record, int $index): array {
            $details = json_decode($record->details, true);
            $government = $details['government'] ?? null;

            return [
                $index + 1, $details['name'] ?? '', $government === 'Yes' ? '/' : '', $government === 'No' ? '/' : '',
                $details['purok'] ?? '', $details['area'] ?? '',
                isset($details['heads']) ? number_format($details['heads']) : '',
                isset($details['eggs']) ? number_format($details['eggs']) : '',
                $details['remarks'] ?? '',
            ];
        })->all();
        $rows[] = ['', 'TOTAL', '', '', '', '', number_format($totals[0]), number_format($totals[1]), ''];

        return $this->downloadPdfTable(
            'list-of-poultry-farms-'.$year.'.pdf',
            ['Republic of the Philippines', 'Province of Davao del Sur', 'Municipality of Sulop', 'MUNICIPAL AGRICULTURE OFFICE', 'LIST OF POULTRY FARMS', 'CY '.$year],
            ['No.', 'Name of Poultry Farm', 'Yes', 'No', 'Purok', 'Barangay', "Number of\nHeads", "Number of\nEggs", 'Remarks'],
            $rows,
            [6, 25, 6, 6, 11, 14, 12, 13, 25],
            headerGroups: [[['', 2], ['Government', 2], ['Location', 2], ['', 3]]],
            highlightLastRow: true,
            centerHeadings: true,
        );
    }

    private function routineServicesPdfReport(Collection $records, bool $canWrite): Response
    {
        $clientFields = $canWrite ? ['first_name', 'last_name', 'sex', 'contact'] : ['first_name', 'last_name'];
        $columns = [
            'Date', 'Barangay', 'First name', 'Last name', ...($canWrite ? ['Sex', 'Contact no.'] : []),
            'Species', 'M', 'F', 'M', 'F', 'M', 'F', ...($canWrite ? ['Signature'] : []),
        ];
        $fields = [
            'area', ...$clientFields, 'species', 'deworming_m', 'deworming_f',
            'vitamins_m', 'vitamins_f', 'treatment_m', 'treatment_f', ...($canWrite ? ['signature'] : []),
        ];
        $rows = $records->map(function (object $record) use ($fields): array {
            $details = json_decode($record->details, true);

            return [$record->record_date, ...array_map(fn (string $field) => $details[$field] ?? '', $fields)];
        })->all();

        return $this->downloadPdfTable(
            'routine-services-monitoring-report.pdf',
            [
                'Republic of the Philippines', 'Province of Davao del Sur', 'Municipality of Sulop',
                'MUNICIPAL AGRICULTURE OFFICE', 'ROUTINE SERVICES MONITORING REPORT',
            ],
            $columns,
            $rows,
            [13, 17, 16, 16, ...($canWrite ? [6, 17] : []), 16, 7, 7, 7, 7, 7, 7, ...($canWrite ? [23] : [])],
            headerGroups: [
                [['', 2], ['Client information', count($clientFields)], ["Animal\ninformation", 1], ['Activity (no. of heads)', 6], ...($canWrite ? [['', 1]] : [])],
                [['', 3 + count($clientFields)], ['Deworming', 2], ['Vitamin supplement', 2], ['Treatment', 2], ...($canWrite ? [['', 1]] : [])],
            ],
            centerHeadings: true,
        );
    }

    private function monthlyAccomplishedPdfReport(Carbon $month, string $barangay, Collection $records): Response
    {
        $rows = $records->map(function (object $record): array {
            $details = json_decode($record->details, true);

            return [
                $details['name'] ?? '',
                $details['hectares'] ?? '',
                $details['commodity'] ?? '',
                $details['quantity'] ?? '',
                $details['remarks'] ?? '',
            ];
        })->all();

        return $this->downloadPdfTable(
            'hvc-monthly-accomplishment-report-'.$month->format('Y-m').'.pdf',
            [
                'Republic of the Philippines',
                'Province of Davao del Sur',
                'MUNICIPALITY OF SULOP',
                'MONTHLY ACCOMPLISHMENT REPORT',
                'Month: '.$month->format('F Y').'    Barangay: '.($barangay === '' ? 'All barangays' : $barangay),
            ],
            ['Name', 'Area (ha)', 'Commodity', "Total Production\n(kg)", 'Remarks'],
            $rows,
            [27, 9, 16, 12, 25],
            centerHeadings: true,
        );
    }

    private function cropPdfReport(string $crop, Carbon $month, string $barangay, Collection $records): Response
    {
        $banana = $crop === 'banana';
        $columns = [
            'Name of Farmer', config('agriculture.high-value-crops')[5][$crop], 'Ha.',
            ...($banana ? ["Expansion\n(ha)"] : []),
            "Frequency\nof Harvest", "Total Production\nHarvested (kg)",
        ];
        $fields = ['name', 'commodity', 'hectares', ...($banana ? ['expansion'] : []), 'frequency', 'quantity'];
        $rows = $records->map(function (object $record) use ($fields): array {
            $details = json_decode($record->details, true);

            return array_map(fn (string $field) => $details[$field] ?? '', $fields);
        })->all();

        return $this->downloadPdfTable(
            $crop.'-production-report-'.$month->format('Y-m').'.pdf',
            [strtoupper($crop).' PRODUCTION REPORT', 'Barangay: '.($barangay === '' ? 'All barangays' : $barangay).'    Month: '.$month->format('F Y')],
            $columns,
            $rows,
            $banana ? [24, 17, 6, 9, 10, 14] : [25, 17, 7, 11, 13],
            centerHeadings: true,
        );
    }

    private function tilapiaPdfReport(Collection $records, bool $canWrite): Response
    {
        $columns = ['Date', 'Name'];
        if ($canWrite) {
            array_push($columns, 'M', 'F');
        }
        array_push($columns, 'Barangay', 'Dispersal', 'Sold', 'Deaths');
        if ($canWrite) {
            array_push($columns, 'IPs', '4Ps', 'PWD', 'OSY', 'Elderly');
        }
        array_push($columns, "Area\n(sq. m.)", "No. of Pcs.\nReceived");
        if ($canWrite) {
            $columns[] = 'Signature';
        }

        $rows = [];
        foreach ($records as $record) {
            $details = json_decode($record->details, true);
            $row = [Carbon::parse($record->record_date)->format('m/d/Y'), $details['name'] ?? ''];
            if ($canWrite) {
                $gender = $details['gender'] ?? '';
                array_push(
                    $row,
                    $gender === 'M' ? 'M' : '',
                    $gender === 'F' ? 'F' : '',
                );
            }
            $transaction = $details['transaction'] ?? null;
            array_push(
                $row,
                $details['area'] ?? '',
                $transaction !== 'Sold' ? (int) ($details['quantity'] ?? 0) : '',
                $transaction === 'Sold' ? (int) ($details['quantity'] ?? 0) : '',
                (int) ($details['deaths'] ?? 0),
            );
            if ($canWrite) {
                foreach (['ips', 'four_ps', 'pwd', 'osy', 'elderly'] as $flag) {
                    $row[] = $details[$flag] ?? '';
                }
            }
            $row[] = (float) ($details['hectares'] ?? 0) * 10000;
            $row[] = (int) ($details['quantity'] ?? 0);
            if ($canWrite) {
                $row[] = $details['signature'] ?? '';
            }
            $rows[] = $row;
        }

        return $this->downloadPdfTable(
            'tilapia-dispersal-and-sold.pdf',
            ['Department of Agriculture Bureau of Fisheries and Aquatic Resources', 'PROVINCIAL TILAPIA NURSERY AND HATCHERY', 'Bansalan, Davao del Sur', 'TILAPIA FINGERLINGS DISPERSAL AND SOLD'],
            $columns,
            $rows,
            $canWrite ? [14, 31, 5, 5, 20, 13, 11, 10, 6, 6, 6, 6, 10, 13, 17, 23] : [14, 31, 20, 13, 11, 10, 13, 17],
            headerGroups: $canWrite ? [[['', 2], ['Gender', 2], ['', count($columns) - 4]]] : [],
            footer: 'Prepared by: ___________________________',
            centerHeadings: true,
        );
    }

    private function pdfReport(string $title, array $summary, ?float $previous): Response
    {
        $rows = [];
        foreach ($summary as $sector => $metrics) {
            if ($sector === 'rice' && $previous !== null && $metrics['Records'] > 0) {
                $metrics['Harvest change from previous period (kg)'] = round($metrics['Harvest (kg)'] - $previous, 2);
            }
            $sectorName = config('agriculture')[$sector][0];
            foreach ($metrics as $label => $value) {
                $rows[] = [$sectorName, $label, $value];
                $sectorName = '';
            }
        }

        return $this->downloadPdfTable(
            'agriculture-report.pdf',
            ['MUNICIPALITY OF SULOP - DAVAO DEL SUR', 'AGRICULTURE OFFICE STATISTICAL REPORT', $title],
            ['Sector', 'Indicator', 'Value'],
            $rows,
            [27, 55, 18],
        );
    }

    /**
     * @param  list<string>  $headings
     * @param  list<string>  $columns
     * @param  list<list<mixed>>  $rows
     * @param  list<int>  $widths
     * @param  list<list<array{string, int}>>  $headerGroups
     */
    private function downloadPdfTable(string $filename, array $headings, array $columns, array $rows, array $widths, array $headerGroups = [], ?string $footer = null, bool $highlightLastRow = false, bool $centerHeadings = false): Response
    {
        [$pageWidth, $pageHeight] = match (true) {
            count($columns) > 10 => [1191, 842],
            count($columns) > 3 => [842, 595],
            default => [595, 842],
        };
        $margin = 30;
        $fontSize = $pageWidth > 595 ? 8 : 9;
        $columnWidths = array_map(fn (int $width): int => (int) floor($width * ($pageWidth - 2 * $margin) / array_sum($widths)), $widths);
        $text = static function (string $value, int $size, int $x, int $y, string $font = 'F1'): string {
            $literal = mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
            $literal = addcslashes($literal, "\\\\()\r\n");

            return "BT /$font $size Tf $x $y Td ($literal) Tj ET\n";
        };

        $tableRow = static function (array $values, array $cellWidths, int $top, bool $header = false) use ($text, $margin, $fontSize): array {
            $lineHeight = $fontSize + 2;
            $cells = [];
            foreach ($values as $index => $value) {
                $cellWidth = $cellWidths[$index];
                $padding = $header ? 6 : 8;
                $capacity = max(1, (int) floor(($cellWidth - $padding) / ($fontSize * .6)));
                $whitespace = $header ? '/[^\S\n]+/u' : '/\s+/u';
                $value = preg_replace($whitespace, ' ', (string) $value) ?? '';
                $encoded = mb_convert_encoding($value, 'Windows-1252', 'UTF-8');
                $wrapped = wordwrap($encoded, $capacity, "\n", true);
                $cells[] = explode("\n", mb_convert_encoding($wrapped, 'UTF-8', 'Windows-1252'));
            }
            $height = max(array_map('count', $cells)) * $lineHeight + 8;
            $bottom = $top - $height;
            $commands = '';
            if ($header) {
                $commands .= ".90 .94 .91 rg $margin $bottom ".array_sum($cellWidths)." $height re f 0 g\n";
            }
            $x = $margin;
            foreach ($cells as $index => $lines) {
                $width = $cellWidths[$index];
                $commands .= "$x $bottom $width $height re S\n";
                foreach ($lines as $line => $value) {
                    $inset = $header ? max(3, (int) (($width - mb_strlen($value) * $fontSize * .6) / 2)) : 4;
                    $commands .= $text($value, $fontSize, $x + $inset, $top - $fontSize - 4 - $line * $lineHeight);
                }
                $x += $width;
            }

            return [$commands, $bottom];
        };

        $pageHeading = ".45 .51 .47 RG .5 w\n";
        $tableTop = $pageHeight - $margin;
        foreach ($headings as $index => $heading) {
            $size = $index < 2 ? 13 : 10;
            $x = $centerHeadings ? (int) (($pageWidth - mb_strlen($heading) * $size * .6) / 2) : $margin;
            $pageHeading .= $text($heading, $size, $x, $tableTop - $size, ! $centerHeadings && $index < 2 ? 'F2' : 'F1');
            $tableTop -= $size + 6;
        }
        $tableTop -= 7;
        foreach ($headerGroups as $groups) {
            $columnIndex = 0;
            $groupWidths = [];
            foreach ($groups as [, $span]) {
                $groupWidths[] = array_sum(array_slice($columnWidths, $columnIndex, $span));
                $columnIndex += $span;
            }
            [$groupHeader, $tableTop] = $tableRow(array_column($groups, 0), $groupWidths, $tableTop, true);
            $pageHeading .= $groupHeader;
        }
        [$columnHeader, $tableTop] = $tableRow($columns, $columnWidths, $tableTop, true);
        $pageHeading .= $columnHeader;

        $pages = [];
        $content = $pageHeading;
        $top = $tableTop;
        foreach ($rows as $index => $row) {
            $highlight = $highlightLastRow && $index === array_key_last($rows);
            [$commands, $bottom] = $tableRow($row, $columnWidths, $top, $highlight);
            if ($bottom < $margin + 34 && $top !== $tableTop) {
                $pages[] = $content;
                [$commands, $bottom] = $tableRow($row, $columnWidths, $tableTop, $highlight);
                $content = $pageHeading;
            }
            $content .= $commands;
            $top = $bottom;
        }
        if ($footer !== null) {
            $content .= $text($footer, 10, $margin, $top - 24);
        }
        $pages[] = $content;

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $pageReferences = [];
        foreach ($pages as $index => $content) {
            $pageObject = count($objects) + 1;
            $contentObject = $pageObject + 1;
            $pageReferences[] = "$pageObject 0 R";
            $content .= $text('Page '.($index + 1).' of '.count($pages), 8, $margin, 18);
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $pageWidth $pageHeight] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $contentObject 0 R >>";
            $objects[] = '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream";
        }
        $objects[1] = '<< /Type /Pages /Kids ['.implode(' ', $pageReferences).'] /Count '.count($pages).' >>';
        $pdf = "%PDF-1.4\n";
        $offsets = "0000000000 65535 f \n";
        foreach ($objects as $index => $object) {
            $offsets .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 $size\n".$offsets."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'"', 'Cache-Control' => 'no-store']);
    }
}

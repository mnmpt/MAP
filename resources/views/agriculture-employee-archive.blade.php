<section class="panel" id="employee-archive">
    @if ($archivedEmployee)
        <a href="{{ route('archive') }}">Back to employee archive</a>
        <h2>{{ $archivedEmployee->name }}</h2>
        <p>{{ $archivedEmployee->email }} · {{ $modules[$archivedEmployee->sector][0] ?? $archivedEmployee->sector }}</p>
        <p>Resigned {{ $archivedEmployee->resigned_at->timezone('Asia/Manila')->format('M j, Y') }}</p>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Archived records">
            <table>
                <thead><tr><th>Date</th><th>Sector</th><th>Record details</th></tr></thead>
                <tbody>
                    @forelse ($archivedRecords as $entry)
                        <tr>
                            <td>{{ $entry->record_date }}</td>
                            <td>{{ $modules[$entry->sector][0] ?? $entry->sector }}</td>
                            <td>
                                @foreach (json_decode($entry->details, true) ?? [] as $field => $value)
                                    @continue($value === null || $value === '')
                                    <div><strong>{{ str($field)->headline() }}</strong> {{ is_array($value) ? json_encode($value) : $value }}</div>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="empty">This employee has no saved records.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('agriculture-pagination', ['paginator' => $archivedRecords->fragment('employee-archive')])
    @else
        <div class="table-wrap" tabindex="0" role="region" aria-label="Resigned employees">
            <table>
                <thead><tr><th>Employee</th><th>Sector</th><th>Resigned</th></tr></thead>
                <tbody>
                    @forelse ($employees as $employee)
                        <tr>
                            <td><a href="{{ route('archive', $employee->id) }}">{{ $employee->name }}</a><br><small>{{ $employee->email }}</small></td>
                            <td>{{ $modules[$employee->sector][0] ?? $employee->sector }}</td>
                            <td>{{ $employee->resigned_at->timezone('Asia/Manila')->format('M j, Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="empty">No employees have resigned.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('agriculture-pagination', ['paginator' => $employees->fragment('employee-archive')])
    @endif
</section>

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AgricultureTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('approvedAccountTypes')]
    public function test_each_approved_account_type_can_sign_in_and_open_its_workspace(string $sector, string $destination): void
    {
        $user = User::factory()->create(['sector' => $sector]);
        $landing = $sector === 'head' ? '/' : '/sector/'.$sector;

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($landing);
        $this->assertAuthenticatedAs($user);
        $this->followingRedirects()->get($landing)->assertOk()->assertViewIs('agriculture');
        $this->get($destination)->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public static function approvedAccountTypes(): array
    {
        return [
            'Agriculture Head' => ['head', '/'],
            'Corn' => ['corn', '/sector/corn'],
            'Rice' => ['rice', '/sector/rice'],
            'Livestock' => ['livestock', '/sector/livestock'],
            'High Value Crops' => ['high-value-crops', '/sector/high-value-crops'],
            'Fisheries' => ['fisheries', '/sector/fisheries'],
            'Pet Vaccination' => ['vaccine', '/sector/vaccine'],
            'Fertilizer' => ['fertilizer', '/sector/fertilizer'],
            'Farmers' => ['farmers', '/farmers/directory'],
        ];
    }

    public function test_head_can_add_a_registered_farmer_from_the_profiles_page(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 12:00:00', 'Asia/Manila'));
        $head = User::factory()->create(['sector' => 'head']);
        $this->actingAs($head)->get('/farmers/directory')->assertOk()
            ->assertSee('<h1>History</h1>', false)
            ->assertSee('href="'.route('sector', ['sector' => 'farmers', 'profiles' => 1]).'"', false);
        $this->get('/sector/farmers?profiles=1')->assertOk()
            ->assertSee('<h1>Registered Farmers</h1>', false)
            ->assertSee('data-open="new-record"', false)
            ->assertSeeInOrder(['<th>Date of Register</th>', '<th>Reference number</th>', '<th>Full name</th>', '<th>Gender</th>'], false)
            ->assertSeeInOrder(['name="barangay"', 'name="municipality"', 'name="province"'], false)
            ->assertDontSee('name="area"', false)
            ->assertSee('id="new-record"', false);
        $this->get('/sector/rice')->assertOk()->assertDontSee('data-open="new-record"', false);

        $this->postJson('/sector/farmers', [
            'submission_id' => (string) Str::uuid(),
            'record_date' => '2026-05-01',
            'reference_number' => '001-RICE-24',
            'name' => 'New Registered Farmer',
            'gender' => 'Female',
            'birth_date' => '1990-12-14',
            'municipality' => 'Sulop',
            'province' => 'Davao del Sur',
            'type' => 'Rice',
        ])->assertOk();

        $this->assertDatabaseHas('agriculture_records', ['user_id' => $head->id, 'sector' => 'farmers']);
        $this->get('/sector/farmers?profiles=1')->assertOk()
            ->assertSeeInOrder(['<th>Date of Birth</th>', '<th>Age</th>'], false)
            ->assertSeeInOrder(['<td>001-RICE-24</td>', '<td>New Registered Farmer</td>', '<td>Female</td>', '<td>1990-12-14</td>', '<td>35</td>', '<td>Sulop</td>', '<td>Davao del Sur</td>'], false);
    }

    public function test_sector_peers_can_preview_records_but_cannot_change_them(): void
    {
        $owner = User::factory()->create(['sector' => 'rice']);
        $peer = User::factory()->create(['sector' => 'rice']);
        $this->actingAs($owner)->postJson('/sector/rice', [
            'submission_id' => (string) Str::uuid(), 'record_date' => '2026-05-01',
            'name' => 'Original Farm', 'area' => 'North', 'hectares' => 1, 'quantity' => 20,
        ])->assertOk();
        $record = DB::table('agriculture_records')->where('user_id', $owner->id)->first();
        $this->actingAs($peer)->get('/sector/rice?year=2026')->assertOk()
            ->assertSee('Original Farm')
            ->assertDontSee('id="record-'.$record->id.'"', false);
        $this->patchJson('/sector/rice/'.$record->id)->assertNotFound();
        $this->deleteJson('/sector/rice/'.$record->id)->assertNotFound();
        $this->assertDatabaseCount('agriculture_records', 1);
        $this->assertDatabaseHas('agriculture_records', ['id' => $record->id, 'details' => $record->details]);
    }

    public function test_resignation_disables_workspace_access_and_preserves_records_in_the_head_archive(): void
    {
        $employee = User::factory()->create(['sector' => 'rice']);
        $peer = User::factory()->create(['sector' => 'rice']);
        $head = User::factory()->create(['sector' => 'head']);
        $this->actingAs($employee)->get('/sector/rice')->assertOk()->assertSee('Confirm resignation');
        $this->postJson('/sector/rice', [
            'submission_id' => (string) Str::uuid(), 'record_date' => '2026-05-01',
            'name' => 'Archived Farm', 'area' => 'North', 'hectares' => 1, 'quantity' => 25,
        ])->assertOk();

        $this->post('/resign')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotNull($employee->fresh()->resigned_at);
        $this->assertDatabaseHas('agriculture_records', ['user_id' => $employee->id]);
        $this->post('/login', ['email' => $employee->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($employee->fresh())->get('/sync/session')->assertForbidden();

        $this->actingAs($peer)->get('/archive/'.$employee->id)->assertForbidden();
        $this->get('/sector/rice?year=2026')->assertOk()->assertDontSee('Archived Farm');
        $this->actingAs($head)->get('/archive')->assertOk()->assertSee($employee->email);
        $this->get('/archive/'.$employee->id)->assertOk()->assertSee('Archived Farm');
        $this->get('/archive/'.$peer->id)->assertNotFound();
        $this->post('/resign')->assertForbidden();
    }

    public function test_offline_workspace_only_prepares_blank_forms_the_employee_can_write(): void
    {
        $this->get('/offline')->assertRedirect('/login');
        $staff = User::factory()->create(['sector' => 'livestock']);
        $this->actingAs($staff)->get('/offline')->assertOk()
            ->assertHeader('X-MAP-Offline-Workspace', (string) $staff->id)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('data-draft-form="poultry-farms"', false)
            ->assertSee('data-draft-form="vaccination"', false)
            ->assertSee('data-draft-form="vaccine"', false)
            ->assertDontSee('data-draft-form="corn"', false)
            ->assertDontSee('name="_token"', false);

        $this->actingAs(User::factory()->create(['sector' => 'head']))->get('/offline')->assertOk()
            ->assertSee('Offline Office Overview')
            ->assertDontSee('data-draft-form', false)
            ->assertDontSee('Record drafts');
    }

    public function test_statistical_charts_follow_the_selected_period_and_sector_permissions(): void
    {
        $rice = User::factory()->create(['sector' => 'rice']);
        $this->actingAs($rice)->postJson('/sector/rice', [
            'submission_id' => Str::uuid()->toString(), 'record_date' => '2026-04-01',
            'name' => 'Test plot', 'area' => 'North', 'hectares' => 1, 'quantity' => 275,
        ])->assertOk();
        $this->get('/reports?year=2026&quarter=2')->assertOk()
            ->assertSee('Rice harvest by month')->assertDontSee('Corn area planted by month')
            ->assertViewHas('charts.rice.values', ['Apr' => 275.0, 'May' => 0.0, 'Jun' => 0.0]);
        $this->get('/reports?year=2026&quarter=1&sector=rice')->assertOk()->assertSee('No records for this period.');
        $this->get('/reports?sector=corn')->assertForbidden();

        $this->actingAs(User::factory()->create(['sector' => 'head']));
        foreach (['Collected' => 15, 'Pending' => 5] as $status => $quantity) {
            $this->postJson('/sector/fertilizer', [
                'submission_id' => Str::uuid()->toString(), 'record_date' => '2026-04-01',
                'name' => 'Test farmer', 'area' => 'North', 'type' => 'Compost',
                'quantity' => $quantity, 'status' => $status, 'collected_at' => '2026-04-02',
            ])->assertOk();
        }
        $this->get('/reports?year=2026&quarter=2')->assertOk()
            ->assertSee('Corn area planted by month')->assertSee('Fertilizer collection status')
            ->assertSee('75 percent collected');
    }

    public function test_head_overview_counts_unique_farmers_from_all_sectors_and_dates(): void
    {
        $this->actingAs(User::factory()->create(['sector' => 'head']));
        $this->postJson('/sector/corn', [
            'submission_id' => Str::uuid()->toString(), 'record_date' => '2025-11-01',
            'name' => 'Example Farmer', 'area' => 'North', 'technician' => 'Test Technician', 'gmo_yellow' => 1,
        ])->assertOk();

        $this->get('/?year=2026')->assertOk()
            ->assertViewHas('summary.farmers', ['Total farmers (all time)' => 1])
            ->assertViewHas('summary', fn (array $summary): bool => ! isset($summary['vaccine']) && ! isset($summary['fertilizer']))
            ->assertSee('Pet Vaccination')->assertSee('Fertilizer / Abuno');

        foreach (range(1, 6) as $day) {
            $this->postJson('/sector/fisheries', [
                'submission_id' => Str::uuid()->toString(), 'record_date' => sprintf('2026-11-%02d', $day),
                'name' => 'example  farmer', 'area' => 'South', 'species' => 'Tilapia', 'quantity' => 10, 'hectares' => 1,
            ])->assertOk();
        }
        $this->get('/?year=2026')->assertOk()->assertViewHas('summary.farmers', ['Total farmers (all time)' => 1])
            ->assertSee('Showing 1–5 of 7')->assertSee('year=2026&amp;page=2#recent-activity', false);
        $this->get('/?year=2026&page=2')->assertOk()
            ->assertSee('Showing 6–7 of 7')->assertSee('Example Farmer');
        $this->get('/offline')->assertOk()
            ->assertViewHas('summary.farmers', ['Total farmers (all time)' => 1])
            ->assertDontSee('Example Farmer', false);
    }

    public function test_rice_and_corn_staff_can_add_fertilizer_records(): void
    {
        foreach (['rice' => 'Rice Production', 'corn' => 'Corn Program'] as $sector => $label) {
            $this->actingAs(User::factory()->create(['sector' => $sector]))
                ->get('/sector/'.$sector)->assertOk()
                ->assertSeeTextInOrder([$label, 'Fertilizer / Abuno'])
                ->assertDontSee('Fertilized (plants)');
            $this->get('/sector/fertilizer')->assertOk()->assertSee('New record')->assertDontSee('Edit record')
                ->assertSeeInOrder(['>Urea</option>', '>Potash</option>', '>Complete</option>'], false)
                ->assertSeeInOrder(['<th>Collection Date</th>', '<th>Farmer name</th>'], false)
                ->assertDontSee('<th>Date</th>', false)->assertDontSee('Allocation date');
            $this->get('/offline')->assertOk()->assertSee('data-draft-form="fertilizer"', false);
            $submission = Str::uuid()->toString();
            $fertilizerType = $sector === 'rice' ? 'Potash' : 'Complete';
            $this->postJson('/sector/fertilizer', [
                'submission_id' => $submission, 'record_date' => '2026-11-26',
                'name' => 'Example farmer', 'area' => 'North', 'type' => $fertilizerType, 'quantity' => 5, 'bags_collected' => 0,
                'crop_type' => ucfirst($sector), 'fertilized_count' => 120, 'unfertilized_count' => 0,
            ])->assertOk();
            $record = DB::table('agriculture_records')->where('submission_id', $submission)->first();
            $details = json_decode($record->details, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(ucfirst($sector), $details['crop_type']);
            $this->assertSame($fertilizerType, $details['type']);
            $this->assertSame(120, $details['fertilized_count']);
            $this->assertSame(0, $details['unfertilized_count']);
            $this->get('/sector/fertilizer?year=2026')->assertOk()
                ->assertSeeTextInOrder(['Fertilized (plants)', 'Not fertilized (plants)', 'Example farmer', ucfirst($sector), '120', '0']);
            $this->patchJson('/sector/fertilizer/'.$record->id, array_replace($details, [
                'record_date' => $record->record_date,
                'revision' => $record->updated_at,
                'unfertilized_count' => 15,
                'bags_collected' => 5,
                'collected_at' => '2026-11-25',
            ]))->assertOk();
            $this->get('/sector/fertilizer?year=2026')->assertOk()
                ->assertSeeTextInOrder(['2026-11-25', 'Example farmer', ucfirst($sector), '120', '15']);
        }
    }

    public function test_only_the_selected_fertilizer_sidebar_link_is_highlighted_for_the_head(): void
    {
        $this->actingAs(User::factory()->create(['sector' => 'head']));
        foreach (['rice' => 'corn', 'corn' => 'rice'] as $selected => $other) {
            $url = '/sector/fertilizer?from='.$selected;
            $this->get($url)->assertOk()
                ->assertSee('class="subnav active" href="'.url($url).'"', false)
                ->assertSee('class="subnav" href="'.url('/sector/fertilizer?from='.$other).'"', false);
        }
    }

    public function test_livestock_staff_can_manage_pet_vaccination_from_their_sidebar(): void
    {
        $staff = User::factory()->create(['sector' => 'livestock']);
        $this->actingAs($staff)->get('/sector/livestock')->assertOk()
            ->assertSeeTextInOrder(['Poultry & Livestock', 'List of Poultry Farms', 'Pet Vaccination']);
        $this->postJson('/sector/vaccine', [
            'submission_id' => Str::uuid()->toString(), 'record_date' => '2026-11-26',
            'name' => 'Test pet', 'species' => 'Dog', 'vaccine' => 'Rabies', 'quantity' => 1, 'area' => 'North',
        ])->assertOk();
        $this->get('/sector/vaccine')->assertOk()->assertSee('Test pet');
        $this->actingAs(User::factory()->create(['sector' => 'corn']))
            ->get('/sector/vaccine')->assertForbidden();
    }

    public function test_registration_requires_head_approval_before_sector_sign_in(): void
    {
        $this->get('/login')->assertOk()->assertSee('Register for a sector');
        $this->get('/register')->assertOk()->assertSee('Select your sector')
            ->assertSeeTextInOrder(['Corn', 'Rice', 'Poultry and Livestock', 'High Value Crops', 'Fisheries'])
            ->assertDontSee('Pet Vaccination')->assertDontSee('Fertilizer')->assertDontSee('Farmers Masterlist');
        $registration = [
            'name' => 'New Employee', 'email' => 'employee@example.test',
            'password' => 'test-password-2026', 'password_confirmation' => 'test-password-2026',
        ];
        $this->post('/register', $registration + ['sector' => 'head'])->assertSessionHasErrors('sector');
        $this->post('/register', $registration + ['sector' => 'fertilizer'])->assertSessionHasErrors('sector');
        $this->post('/register', $registration + ['sector' => 'corn'])->assertRedirect('/login');
        $this->assertDatabaseHas('users', ['email' => $registration['email'], 'sector' => null]);
        $credentials = array_intersect_key($registration, ['email' => true, 'password' => true]);
        $this->post('/login', $credentials)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs(User::where('email', $registration['email'])->firstOrFail());
        $this->get('/')->assertForbidden();
        $this->get('/sector/corn')->assertForbidden();
        $this->get('/reports')->assertForbidden();
        $this->get('/farmers/directory')->assertForbidden();

        $grant = DB::table('sector_requests')->value('id');
        $this->actingAs(User::factory()->create(['sector' => 'head']));
        $this->get('/access')->assertOk()->assertSee('New employee registration')->assertSee($registration['email']);
        $this->patch('/access/'.$grant, ['status' => 'approved'])->assertRedirect();
        $this->patch('/access/'.$grant, ['status' => 'approved'])->assertRedirect();
        $this->patch('/access/'.$grant, ['status' => 'denied'])->assertConflict();
        $this->assertDatabaseHas('users', ['email' => $registration['email'], 'sector' => 'corn']);
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', $credentials)->assertRedirect('/sector/corn');
        $this->get('/sector/corn')->assertOk();
        $this->get('/')->assertRedirect('/sector/corn');
        $this->get('/sector/fisheries')->assertForbidden();
    }

    public function test_livestock_vaccination_is_monthly_and_masks_private_details_for_other_sectors(): void
    {
        $staff = User::factory()->create(['sector' => 'livestock']);
        $other = User::factory()->create(['sector' => 'corn']);
        $path = '/sector/livestock';
        $report = $path.'?register=vaccination&month=2026-11';
        $vaccination = [
            'register' => 'vaccination',
            'record_date' => '2026-11-13', 'area' => 'North', 'first_name' => 'Mila', 'last_name' => 'Reyes',
            'species' => 'Dog', 'disease' => 'Rabies', 'vaccine_type' => 'Inactivated', 'contact' => '09123456789',
        ];
        $this->actingAs($staff);
        foreach ([['Inactivated', '2026-11-13'], ['inactivated', '2026-11-14'], ['Recombinant', '2026-11-15'], ['Other', '2026-09-30']] as [$type, $date]) {
            $this->postJson($path, array_replace($vaccination, [
                'submission_id' => Str::uuid()->toString(), 'vaccine_type' => $type, 'record_date' => $date,
            ]))->assertOk();
        }
        $this->get($report)->assertOk()->assertSee('Vaccination Report')->assertSee('Mila')->assertSee('09123456789')
            ->assertSeeInOrder(['Client information', 'Animal information', 'Vaccine information'])
            ->assertSee('Download PDF')
            ->assertDontSee('Livestock vaccinations by vaccine type');
        $this->get($report.'&format=pdf')->assertOk()->assertDownload('livestock-vaccination-report-2026-11.pdf')
            ->assertSeeInOrder(['VACCINATION REPORT', 'November 2026', '(Client information)', '(Animal information)', '(Vaccine information)', '(Mila)', '(09123456789)', '(Dog)', '(Rabies)'], false)
            ->assertDontSee('2026-09-30');
        $this->get($path.'?register=vaccination&month=2026-10')->assertOk()->assertDontSee('Mila');
        $statistics = '/reports?year=2026&quarter=4';
        $this->get($statistics)->assertOk()
            ->assertSee('Livestock mortality rate by loading month')->assertSee('Livestock vaccinations by vaccine type')
            ->assertSeeInOrder(['id="report-sector-livestock"', 'id="chart-livestock"', 'id="chart-vaccine-types"', 'id="report-sector-vaccine"', 'id="chart-vaccine"'], false)
            ->assertViewHas('charts', fn (array $charts): bool => $charts['vaccine-types']['values'] === ['Inactivated' => 2, 'Recombinant' => 1])
            ->assertDontSee('09123456789');
        $this->get('/farmers/directory')->assertOk()->assertSee('Mila Reyes')
            ->assertSee('Animal vaccination')->assertDontSee('09123456789');
        $this->actingAs($other)->get($report)->assertForbidden();
        $this->get($statistics)->assertOk()->assertDontSee('Livestock vaccinations by vaccine type');
        DB::table('sector_requests')->insert(['user_id' => $other->id, 'sector' => 'livestock', 'status' => 'approved', 'reason' => 'Review report']);
        $this->get($report)->assertOk()->assertSee('Mila')->assertDontSee('09123456789');
        $this->get($report.'&format=pdf')->assertOk()->assertSee('Mila')
            ->assertDontSee('09123456789')->assertDontSee('Contact no.')->assertDontSee('Purok');
    }

    public function test_livestock_registers_filter_records_total_poultry_and_protect_client_details(): void
    {
        $staff = User::factory()->create(['sector' => 'livestock']);
        $other = User::factory()->create(['sector' => 'corn']);
        $this->actingAs($staff);
        $path = '/sector/livestock';
        $routine = $path.'?register=routine-services&year=2025';
        $farms = $path.'?register=poultry-farms&year=2025';
        $this->postJson($path, [
            'submission_id' => Str::uuid()->toString(), 'record_date' => '2025-03-01',
            'register' => 'routine-services', 'first_name' => 'Casey', 'last_name' => 'Reyes',
            'area' => 'North', 'species' => 'Goat', 'deworming_m' => 3, 'contact' => '09123456789',
        ])->assertOk();
        foreach (['Farm One' => 800, 'Farm Two' => 500] as $name => $heads) {
            $this->postJson($path, [
                'submission_id' => Str::uuid()->toString(), 'record_date' => '2025-03-02',
                'register' => 'poultry-farms', 'name' => $name, 'area' => 'North',
                'government' => 'No', 'heads' => $heads, 'eggs' => 2000,
            ])->assertOk();
        }
        $this->get($farms)->assertOk()->assertSee('List of Poultry Farms')->assertSee('Farm One')
            ->assertSeeInOrder(['Name of Poultry Farm', 'Government', 'Location', 'Number of Heads', 'Number of Eggs'])
            ->assertSee('Download PDF')->assertSee('1,300')->assertSee('4,000')->assertDontSee('Casey');
        $this->get($farms.'&format=pdf')->assertOk()->assertDownload('list-of-poultry-farms-2025.pdf')
            ->assertSeeInOrder(['LIST OF POULTRY FARMS', 'CY 2025', '(Government)', '(Location)', '(Yes)', '(No)', '(Purok)', '(Barangay)', '(TOTAL)', '(1,300)', '(4,000)'], false)
            ->assertDontSee('Casey');
        $this->get($path.'?register=poultry-farms&year=2026')->assertOk()->assertDontSee('Farm One');
        $this->get($routine)->assertOk()->assertSee('Routine Services Monitoring Report')->assertSee('09123456789')
            ->assertSeeInOrder(['Client information', 'Animal information', 'Activity (no. of heads)', 'Deworming', 'Vitamin supplement', 'Treatment'])
            ->assertSee('Download PDF')->assertDontSee('Farm One');
        $this->get($routine.'&format=pdf')->assertOk()->assertDownload('routine-services-monitoring-report.pdf')
            ->assertSeeInOrder(['ROUTINE SERVICES MONITORING REPORT', '(Client information)', '(Deworming)', '(Treatment)', '(Casey)', '(09123456789)', '(Goat)', '(3)'], false)
            ->assertDontSee('Farm One')->assertDontSee('Birthday');
        $this->get($path)->assertOk()->assertDontSee('Farm One')->assertDontSee('Casey');
        $this->get('/farmers/directory')->assertOk()->assertSee('Casey Reyes')
            ->assertSee('Routine animal health service')->assertDontSee('09123456789')->assertDontSee('Farm One');

        $this->actingAs($other)->get($routine)->assertForbidden();
        DB::table('sector_requests')->insert(['user_id' => $other->id, 'sector' => 'livestock', 'status' => 'approved', 'reason' => 'Review records']);
        $this->get($routine)->assertOk()->assertSee('Casey')->assertDontSee('09123456789')->assertDontSee('Birthday');
        $this->get($routine.'&format=pdf')->assertOk()->assertSee('Casey')
            ->assertDontSee('09123456789')->assertDontSee('Contact no.')->assertDontSee('Signature');
    }

    public function test_high_value_crop_reports_filter_by_crop_month_and_barangay_without_income_fields(): void
    {
        $staff = User::factory()->create(['sector' => 'high-value-crops']);
        $other = User::factory()->create(['sector' => 'corn']);
        $path = '/sector/high-value-crops';
        $this->actingAs($other)->get($path.'?crop=banana')->assertForbidden();
        $this->actingAs($staff);

        $base = [
            'record_date' => '2026-11-26', 'area' => 'North', 'hectares' => 1,
            'frequency' => 2, 'quantity' => 100, 'remarks' => 'Harvest verified',
        ];
        foreach (['banana' => 'Saba', 'cacao' => 'Criollo', 'vegetable' => 'Okra'] as $crop => $commodity) {
            $this->postJson($path, array_replace($base, [
                'submission_id' => Str::uuid()->toString(), 'crop' => $crop,
                'commodity' => $commodity, 'name' => 'Farmer '.$commodity, 'expansion' => 2500, 'expansion_unit' => 'sqm',
                'frequency' => $crop === 'banana' ? 'Monthly' : 2,
                'vegetable_type' => $crop === 'vegetable' ? 'Fruit vegetable' : null,
                'quantity' => ['banana' => 100, 'cacao' => 80, 'vegetable' => 60][$crop],
            ]))->assertOk();
        }

        $this->get($path.'?crop=banana&month=2026-11&barangay=North')->assertOk()
            ->assertSee('Vegetable Production Report')->assertSee('Cacao Production Report')->assertSee('Banana Production Report')
            ->assertSee('Farmer Saba')->assertDontSee('Farmer Criollo')->assertDontSee('Farmer Okra')
            ->assertSee('<td>Monthly</td>', false)
            ->assertSee('Expansion (ha)')->assertDontSee('<td>1,050.00</td>', false)
            ->assertSeeTextInOrder(['New Banana production record', 'Variety of Banana', 'Expansion'])
            ->assertDontSee('Price per kilogram (PHP)')->assertDontSee('Gross income (PHP)')
            ->assertDontSee('Expenses (PHP)')->assertDontSee('Net income (PHP)')
            ->assertSee('name="expansion_unit"', false);
        $this->get($path.'?crop=cacao&month=2026-11')->assertOk()->assertSee('Farmer Criollo')->assertDontSee('Expansion (ha)')
            ->assertSeeTextInOrder(['New Cacao production record', 'Variety of Cacao'])
            ->assertSee('Download PDF');
        $this->get($path.'?crop=cacao&month=2026-11&barangay=North&format=pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertDownload('cacao-production-report-2026-11.pdf')
            ->assertSeeInOrder(['CACAO PRODUCTION REPORT', 'Barangay: North', 'Month: November 2026', '(Variety of Cacao)', '(Frequency)'], false)
            ->assertSeeInOrder(['(Farmer Criollo)', '(Criollo)'], false)
            ->assertDontSee('Price')->assertDontSee('Gross Income')->assertDontSee('Expenses')->assertDontSee('Net Income')
            ->assertDontSee('Expansion')->assertDontSee('Farmer Saba')->assertDontSee('Farmer Okra');
        $this->get($path.'?crop=vegetable&month=2026-11')->assertOk()->assertSee('Farmer Okra')->assertDontSee('Expansion (ha)')
            ->assertSee('<th>Vegetable type</th>', false)->assertSee('<td>Fruit vegetable</td>', false)
            ->assertSeeTextInOrder(['New Vegetable production record', 'Commodity', 'Vegetable type'])
            ->assertSee('Download PDF');
        $this->get($path.'?crop=vegetable&month=2026-11&barangay=North&format=pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertDownload('vegetable-production-report-2026-11.pdf')
            ->assertSeeInOrder(['VEGETABLE PRODUCTION REPORT', 'Barangay: North', 'Month: November 2026', '(Name of Farmer)', '(Commodity)', '(Frequency)', '(Total Production)'], false)
            ->assertSeeInOrder(['(Farmer Okra)', '(Okra)'], false)
            ->assertDontSee('Price')->assertDontSee('Gross Income')->assertDontSee('Expenses')->assertDontSee('Net Income')
            ->assertDontSee('Farmer Saba')->assertDontSee('Farmer Criollo');
        $this->get($path.'?crop=banana&month=2026-10')->assertOk()->assertDontSee('Farmer Saba');
        $this->get($path.'?crop=banana&month=2026-11&barangay=North&format=pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertDownload('banana-production-report-2026-11.pdf')
            ->assertSeeInOrder(['BANANA PRODUCTION REPORT', 'Barangay: North', 'Month: November 2026', '(Variety of Banana)', '(Expansion)', '(Frequency)'], false)
            ->assertSeeInOrder(['(Farmer Saba)', '(Saba)', '(0.25)', '(Monthly)'], false)
            ->assertDontSee('Price')->assertDontSee('Gross Income')->assertDontSee('Expenses')->assertDontSee('Net Income')
            ->assertDontSee('Farmer Okra');
        $this->get($path.'?crop=banana&month=2026-11&barangay=South')->assertOk()->assertDontSee('Farmer Saba');
        $this->get($path.'?report=monthly-accomplished&month=2026-11&barangay=North')->assertOk()
            ->assertViewHas('summary', fn (array $summary): bool => $summary['high-value-crops'] === [
                'Records' => 3, 'Production (kg)' => 240.0,
            ])
            ->assertSee('Monthly Accomplished Report')->assertSee('Farmer Saba')->assertSee('Farmer Criollo')->assertSee('Farmer Okra')
            ->assertSee('Harvest verified')->assertDontSee('<td>1,050.00</td>', false);
        $this->get($path.'?report=monthly-accomplished&month=2026-11')->assertOk()
            ->assertSee('Download PDF')
            ->assertSeeInOrder(['<th>Total production (kg)</th>', '<th>Remarks</th>', '<td>Harvest verified</td>'], false)
            ->assertDontSee('<th>Price per Kilo (PHP)</th>', false)
            ->assertDontSee('<th>Barangay</th>', false);
        $this->get($path.'?report=monthly-accomplished&month=2026-11&barangay=North&q=Okra&format=pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertDownload('hvc-monthly-accomplishment-report-2026-11.pdf')
            ->assertSeeInOrder(['MUNICIPALITY OF SULOP', 'MONTHLY ACCOMPLISHMENT REPORT', 'Month: November 2026', 'Barangay: North', '(Name)', '(Commodity)', '(Total Production)', '(Remarks)'], false)
            ->assertSeeInOrder(['(Farmer Okra)', '(Okra)', '(60)', '(Harvest verified)'], false)
            ->assertDontSee('Price per Kilo')
            ->assertDontSee('Farmer Saba')->assertDontSee('Farmer Criollo');
        $this->get($path.'?report=financial&year=2026&quarter=4')->assertOk()
            ->assertSee('Production by crop')->assertSee('Vegetable')->assertSee('Cacao')->assertSee('Banana')
            ->assertDontSee('New record')->assertDontSee('Financial Records');
        $bananaDetails = json_decode(DB::table('agriculture_records')->where('details->crop', 'banana')->value('details'), true);
        $this->assertArrayNotHasKey('gross_income', $bananaDetails);
        $this->assertArrayNotHasKey('net_income', $bananaDetails);
        $this->get('/reports?sector=high-value-crops&year=2026&quarter=4')->assertOk()
            ->assertSeeInOrder(['id="report-sector-high-value-crops"', 'Vegetable production by month', 'Cacao production by month', 'Banana production by month'], false)
            ->assertViewHas('charts', fn (array $charts): bool => $charts['production-vegetable']['values'] === ['Oct' => null, 'Nov' => 60.0, 'Dec' => null]
                && $charts['production-cacao']['values']['Nov'] === 80.0
                && $charts['production-banana']['values']['Nov'] === 100.0
                && $charts['top-barangays-high-value-crops']['values'] === ['North' => 240.0]);
        $this->get($path.'?report=monthly-accomplished&month=2026-10')->assertOk()->assertDontSee('Farmer Saba');
        $this->get($path.'?report=monthly-accomplished&month=2026-11&barangay=South')->assertOk()->assertDontSee('Farmer Saba');
    }

    public function test_tilapia_register_filters_fisheries_records_and_protects_private_fields(): void
    {
        $staff = User::factory()->create(['sector' => 'fisheries']);
        $other = User::factory()->create(['sector' => 'corn']);
        $this->actingAs($staff);
        $record = [
            'submission_id' => Str::uuid()->toString(),
            'record_date' => '2026-11-26',
            'name' => 'Test Tilapia Farmer',
            'area' => 'Test Barangay',
            'species' => 'Tilapia',
            'transaction' => 'Sold',
            'quantity' => 100,
            'area_sqm' => 250,
            'birth_date' => '1987-01-01',
            'signature' => 'Private acknowledgment ID',
        ];
        $this->postJson('/sector/fisheries', $record)->assertOk();
        $this->postJson('/sector/fisheries', [
            ...$record, 'submission_id' => Str::uuid()->toString(), 'name' => 'Test Catfish Farmer', 'species' => 'Catfish', 'hectares' => 1,
        ])->assertOk();
        $this->get('/sector/fisheries?register=tilapia')->assertOk()
            ->assertSee('Tilapia Fingerlings Dispersal and Sales')->assertSee('<th>Area (ha)</th>', false)->assertSee('<td>0.025</td>', false)
            ->assertSee('name="hectares_unit"', false)
            ->assertSee('Test Tilapia Farmer')->assertDontSee('Date of birth')->assertDontSee('1987-01-01')
            ->assertDontSee('Age at transaction')->assertDontSee('Test Catfish Farmer');
        $this->postJson('/sector/fisheries', [
            ...$record, 'submission_id' => Str::uuid()->toString(), 'name' => 'Area Unit Test Farmer',
            'area_sqm' => null, 'hectares' => 1, 'hectares_unit' => 'acre',
        ])->assertOk();
        $this->get('/sector/fisheries?register=tilapia')->assertOk()->assertSee('<td>0.40468564224</td>', false);
        $this->get('/sector/fisheries?register=tilapia&format=pdf')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('tilapia-dispersal-and-sold.pdf')
            ->assertSee('TILAPIA FINGERLINGS DISPERSAL AND SOLD')
            ->assertSeeInOrder(['(Gender)', '(Date)', '(Name)', '(M)', '(F)', '(Barangay)', '(Dispersal)', '(Sold)', '(Deaths)', '(Signature)', '(11/26/2026)', 'Prepared by:'], false)
            ->assertDontSee('Date of Birth')->assertDontSee('(Age)', false)
            ->assertDontSee('01/01/1987')->assertDontSee('Test Catfish Farmer');
        $this->get('/farmers/directory')->assertOk()->assertSee('Tilapia fingerling sale')->assertDontSee('1987-01-01');

        $this->actingAs($other)->get('/sector/fisheries?register=tilapia')->assertForbidden();
        DB::table('sector_requests')->insert(['user_id' => $other->id, 'sector' => 'fisheries', 'status' => 'approved', 'reason' => 'Review records']);
        $this->get('/sector/fisheries?register=tilapia')->assertOk()->assertSee('Test Tilapia Farmer')
            ->assertDontSee('1987-01-01')->assertDontSee('Private acknowledgment ID');
        $this->get('/sector/fisheries?register=tilapia&format=pdf')
            ->assertOk()->assertSee('Test Tilapia Farmer')
            ->assertDontSee('01/01/1987')->assertDontSee('Date of Birth')->assertDontSee('Signature');
    }

    public function test_statistical_reports_total_loaded_fingerlings(): void
    {
        $this->actingAs(User::factory()->create(['sector' => 'fisheries']));
        $record = [
            'record_date' => '2026-11-26', 'name' => 'Example farmer', 'area' => 'North',
            'species' => 'Tilapia', 'transaction' => 'Dispersal', 'quantity' => 80, 'area_sqm' => 250,
        ];
        foreach ([100, 300, null] as $loaded) {
            $this->postJson('/sector/fisheries', $record + [
                'submission_id' => Str::uuid()->toString(), 'fingerlings_loaded' => $loaded,
            ])->assertOk();
        }

        $this->get('/reports?sector=fisheries&year=2026&quarter=4')->assertOk()
            ->assertSeeInOrder(['id="report-sector-fisheries"', 'Fingerlings loaded'], false)
            ->assertViewHas('charts', fn (array $charts): bool => $charts['fingerling-transport']['values'] === ['Loaded' => 400]);
        $this->get('/reports?sector=fisheries&year=2026&quarter=3')->assertOk()
            ->assertSee('No fingerling loading counts recorded for this period.');
    }

    public function test_farmer_directory_combines_allowed_services_and_keeps_private_fields_out_of_its_html(): void
    {
        $head = User::factory()->create(['sector' => 'head']);
        $staff = User::factory()->create(['sector' => 'fisheries']);
        $this->get('/farmers/directory')->assertRedirect('/login');
        $this->actingAs($head);

        $records = [
            'farmers' => ['name' => 'Mila Santos', 'area' => 'Private street address', 'barangay' => 'North', 'type' => 'Rice', 'contact' => '09123456789', 'assets' => 'Private equipment list'],
            'fisheries' => ['name' => 'Mila Santos', 'area' => 'north', 'species' => 'Tilapia', 'quantity' => 100, 'hectares' => 1],
            'fertilizer' => ['name' => 'Mila  Santos', 'area' => 'North', 'type' => 'Urea', 'quantity' => 5, 'bags_collected' => 5, 'collected_at' => '2026-11-05'],
            'vaccine' => ['name' => 'Mila Santos', 'area' => 'North', 'species' => 'Dog', 'vaccine' => 'Rabies', 'quantity' => 1],
            'rice' => ['name' => 'Private farm reference', 'farmer_name' => 'Mila Santos', 'area' => 'North', 'hectares' => 1, 'quantity' => 100],
            'corn' => ['name' => 'Mila Santos', 'area' => 'South', 'technician' => 'Private technician name', 'gmo_yellow' => 1],
            'livestock' => ['name' => 'Private batch name', 'farmer_name' => 'Mila Santos', 'area' => 'North', 'species' => 'Chicken', 'loaded' => 10, 'deaths' => 0],
        ];
        foreach ($records as $sector => $details) {
            $this->postJson('/sector/'.$sector, $details + [
                'submission_id' => Str::uuid()->toString(),
                'record_date' => '2026-11-01',
            ])->assertOk();
        }

        $cornId = DB::table('agriculture_records')->where('sector', 'corn')->value('id');
        $cornRecordUrl = route('sector', ['sector' => 'corn', 'record_id' => $cornId, 'year' => 2026, 'month' => '2026-11']);
        $profileId = DB::table('agriculture_records')->where('sector', 'farmers')->value('id');
        $profileUrl = route('sector', ['sector' => 'farmers', 'record_id' => $profileId, 'year' => 2026, 'month' => '2026-11', 'profiles' => 1]);
        $this->get('/sector/farmers?q=mila')->assertRedirect('/farmers/directory?q=mila');
        $this->get('/farmers/directory?q=mila')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Farmer Service History')->assertSee('Mila Santos')->assertSee('8 entries')
            ->assertSee('data-history-controls', false)
            ->assertSee('>Farmer</span>', false)
            ->assertSee('href="'.e($profileUrl).'#sector-record-'.$profileId.'">Mila Santos</a>', false)
            ->assertDontSee('Recorded barangays')->assertSee('South')
            ->assertSee('href="'.e($cornRecordUrl).'#sector-record-'.$cornId.'">Corn planting recorded</a>', false)
            ->assertDontSee('GMO yellow area (ha)')
            ->assertSee('Fertilizer collected')
            ->assertDontSee('09123456789')->assertDontSee('Private street address')
            ->assertDontSee('Private equipment list')->assertDontSee('Anti-Rabies');
        $this->get($cornRecordUrl)->assertOk()->assertSee('id="sector-record-'.$cornId.'"', false)
            ->assertSee('href="'.e($profileUrl).'#sector-record-'.$profileId.'">Mila Santos</a>', false);
        $this->get('/sector/fisheries?register=tilapia&month=2026-11')->assertOk()
            ->assertSee('href="'.e($profileUrl).'#sector-record-'.$profileId.'">Mila Santos</a>', false);
        $this->get('/sector/rice?month=2026-11')->assertOk()
            ->assertSee('href="'.e($profileUrl).'#sector-record-'.$profileId.'">Mila Santos</a>', false);
        $this->get($profileUrl)->assertOk()->assertSee('id="sector-record-'.$profileId.'"', false);

        $this->actingAs($staff)->get('/farmers/directory')->assertOk()
            ->assertSee('Fingerling distribution')->assertSee('1 entry')
            ->assertSee('>Farmer</span>', false)
            ->assertDontSee(e($profileUrl), false)
            ->assertSee('north')->assertDontSee('South')
            ->assertSee('Request access to Corn Program')->assertDontSee('GMO yellow area (ha)')
            ->assertSee('Request access to Fertilizer / Abuno')
            ->assertDontSee('Fertilizer collected')->assertDontSee('2026-11-05')->assertDontSee('Farmer registration');
        $this->get($cornRecordUrl)->assertForbidden();
        $this->get('/sector/fisheries?register=tilapia&month=2026-11')->assertOk()
            ->assertSee('Mila Santos')->assertDontSee(e($profileUrl), false);
        $this->postJson('/sector/fisheries', [
            'submission_id' => Str::uuid()->toString(), 'record_date' => '2026-11-01',
            'name' => 'Service Recipient', 'area' => 'North', 'species' => 'Tilapia', 'quantity' => 50, 'hectares' => 1,
        ])->assertOk();
        $this->get('/farmers/directory?q=Service+Recipient')->assertOk()
            ->assertSee('>Not registered</span>', false);
        $this->from('/farmers/directory')->post('/access', ['sector' => 'fertilizer', 'reason' => 'Review farmer history'])
            ->assertRedirect('/farmers/directory');
        $this->get('/farmers/directory')->assertOk()->assertSee('Request pending')->assertDontSee('Fertilizer collected');
        $grant = DB::table('sector_requests')->value('id');
        $this->actingAs($head)->patch('/access/'.$grant, ['status' => 'approved'])->assertRedirect();
        $this->actingAs($staff)->get('/farmers/directory')->assertOk()
            ->assertSee('Fertilizer collected')->assertSee('2026-11-05')
            ->assertDontSee('Request access to Fertilizer / Abuno')->assertDontSee('09123456789');
    }

    public function test_corn_dashboard_calculates_totals_for_the_selected_planting_month(): void
    {
        $cornStaff = User::factory()->create(['sector' => 'corn']);
        $otherStaff = User::factory()->create(['sector' => 'rice']);
        $planting = [
            'submission_id' => Str::uuid()->toString(),
            'record_date' => '2026-12-03',
            'technician' => 'Test Technician',
            'area' => 'Test Barangay',
            'name' => 'December Farmer',
        ];

        $this->actingAs($otherStaff)->get('/sector/corn')->assertForbidden();
        $this->actingAs($cornStaff)->postJson('/sector/corn', $planting)->assertUnprocessable();
        $this->postJson('/sector/corn', $planting + ['gmo_yellow' => 2500, 'gmo_yellow_unit' => 'sqm', 'sige_sige_white' => 1.5])->assertOk();
        $this->postJson('/sector/corn', array_replace($planting, [
            'submission_id' => Str::uuid()->toString(),
            'record_date' => '2026-11-01',
            'name' => 'November Farmer',
            'hybrid_white' => 50,
        ]))->assertOk();

        $this->get('/sector/corn?month=2026-12')->assertOk()
            ->assertSee('name="gmo_yellow_unit"', false)
            ->assertViewHas('summary', fn (array $summary): bool => $summary['corn'] === [
                'Records' => 1, 'Area planted (ha)' => 1.75, 'Barangays served' => 1,
            ])
            ->assertSee('Monthly Planting Accomplishment')
            ->assertSee('December Farmer')
            ->assertDontSee('November Farmer')
            ->assertSee('1.7500');
        $this->get('/sector/corn?month=2026-12&format=pdf')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('corn-monthly-planting-accomplishment-2026-12.pdf')
            ->assertSeeInOrder(['CORN PROGRAM', 'December 2026', 'PROVINCE: Davao del Sur', 'MUNICIPALITY: SULOP', '(DECEMBER)', '(GMO)', '(HYBRID)', '(OPV)', '(SIGE-SIGE)', '(TRADITIONAL)', '(TOTAL)'], false)
            ->assertSeeInOrder(['(Barangay/s)', '(Number)', '(Farmers)', '(Yellow)', '(Area)', '(Planted)'], false)
            ->assertSee('December Farmer')
            ->assertDontSee('November Farmer')->assertSee('1.75');
        $this->getJson('/sector/corn?month=2026-12&format=xlsx')
            ->assertUnprocessable()->assertJsonValidationErrors('format');
    }

    public function test_sector_records_show_five_filtered_rows_per_page_and_keep_full_report_totals(): void
    {
        $this->actingAs(User::factory()->create(['sector' => 'corn']));
        foreach (range(1, 6) as $day) {
            $this->postJson('/sector/corn', [
                'submission_id' => Str::uuid()->toString(),
                'record_date' => sprintf('2026-11-%02d', $day),
                'name' => 'Planting Farmer '.$day,
                'area' => 'North',
                'technician' => 'Test Technician',
                'gmo_yellow' => 1,
            ])->assertOk();
        }

        $path = '/sector/corn?month=2026-11&q=Planting';
        $this->get($path)->assertOk()
            ->assertSee('Showing 1–5 of 6')
            ->assertSee('month=2026-11&amp;q=Planting&amp;page=2#monthly-planting-accomplishment', false)
            ->assertSee('Planting Farmer 6')->assertDontSee('Planting Farmer 1')
            ->assertSee('6.0000')
            ->assertViewHas('summary.corn.Records', 6);

        $this->actingAs(User::factory()->create(['sector' => 'head']))->get($path.'&page=2')->assertOk()
            ->assertSee('Showing 6–6 of 6')
            ->assertSee('Planting Farmer 1')->assertDontSee('Planting Farmer 6')
            ->assertSee('6.0000');

        $this->get($path.'&format=pdf')->assertOk()
            ->assertDownload('corn-monthly-planting-accomplishment-2026-11.pdf')
            ->assertSee('Planting Farmer 1')->assertSee('Planting Farmer 6');
    }

    public function test_access_is_read_only_after_head_approval_and_can_be_revoked(): void
    {
        $staff = User::factory()->create(['sector' => 'fisheries']);
        $head = User::factory()->create(['sector' => 'head']);

        $this->actingAs($staff)->get('/')->assertRedirect('/sector/fisheries');
        $this->get('/sector/fisheries')->assertOk()->assertSee('New record');
        $this->get('/sector/rice')->assertForbidden();
        $this->get('/reports?sector=rice&format=pdf')->assertForbidden();
        $this->post('/access', ['sector' => 'rice', 'reason' => 'Consolidate statistics'])->assertRedirect();
        $grant = DB::table('sector_requests')->value('id');
        $this->patch('/access/'.$grant, ['status' => 'approved'])->assertForbidden();

        $this->actingAs($head)->get('/')->assertOk()->assertSee('Office Overview');
        $this->get('/access')->assertOk()->assertSee('Consolidate statistics');
        $this->patch('/access/'.$grant, ['status' => 'approved'])->assertRedirect();
        $this->actingAs($staff)->get('/sector/rice')->assertOk()->assertDontSee('New record');
        $this->postJson('/sector/rice', [])->assertForbidden();

        $this->actingAs($head)->patch('/access/'.$grant, ['status' => 'denied'])->assertRedirect();
        $this->actingAs($staff)->get('/sector/rice')->assertForbidden();
    }

    public function test_an_offline_retry_does_not_duplicate_a_livestock_batch(): void
    {
        $this->actingAs(User::factory()->create(['sector' => 'livestock']));
        $batch = [
            'submission_id' => Str::uuid()->toString(),
            'record_date' => '2026-04-01',
            'name' => 'Batch A',
            'species' => 'Chicken',
            'loaded' => 50,
            'deaths' => 5,
            'farmer_name' => 'Example farmer',
            'area' => 'North',
        ];

        $this->postJson('/sector/livestock', $batch + ['harvested' => 49])->assertUnprocessable();
        $this->postJson('/sector/livestock', $batch)->assertOk();
        $this->postJson('/sector/livestock', $batch)->assertOk();
        $this->assertDatabaseCount('agriculture_records', 1);

        $record = DB::table('agriculture_records')->first();
        $this->patchJson('/sector/livestock/'.$record->id, $batch + [
            'revision' => $record->updated_at,
            'unloaded_at' => '2026-04-17T15:30',
            'harvested' => 45,
        ])->assertOk();
        $this->get('/sector/livestock?year=2026&quarter=2')->assertOk()->assertSee('10%')->assertSee('Batch A');
        $this->get('/reports?sector=livestock&year=2026&quarter=2')->assertOk()
            ->assertSee('Livestock mortality rate by loading month')
            ->assertDontSee('Highest Harvest (Barangay)');
        $this->get('/reports?year=2026&quarter=2&format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson('/reports?year=2026&quarter=2&format=docx')
            ->assertUnprocessable()->assertJsonValidationErrors('format');
    }

    public function test_statistical_reports_compare_livestock_deaths_by_cause(): void
    {
        $this->actingAs(User::factory()->create(['sector' => 'livestock']));
        foreach ([['Heat stress', 3], ['heat stress', 2], ['Injury', 1], [null, 2], ['Other', 0]] as [$cause, $deaths]) {
            $this->postJson('/sector/livestock', [
                'submission_id' => Str::uuid()->toString(), 'record_date' => '2026-05-01',
                'name' => 'Test batch', 'species' => 'Chicken', 'loaded' => 10,
                'deaths' => $deaths, 'cause_of_death' => $cause,
            ])->assertOk();
        }

        $this->get('/reports?sector=livestock&year=2026&quarter=2')->assertOk()
            ->assertSeeInOrder(['id="report-sector-livestock"', 'Livestock deaths by cause', 'Total deaths'], false)
            ->assertViewHas('charts', fn (array $charts): bool => $charts['deaths-by-cause']['values'] === [
                'Heat Stress' => 5, 'Unspecified' => 2, 'Injury' => 1,
            ]);
        $this->get('/reports?sector=livestock&year=2026&quarter=3')->assertOk()
            ->assertSee('No deaths recorded for this period.');
    }

    public function test_statistical_reports_rank_the_top_ten_barangays_for_applicable_sectors(): void
    {
        $this->actingAs(User::factory()->create(['sector' => 'rice']));
        $harvests = [
            ['Farm A', 'North', 20, '2026-05-01'],
            ['Farm B', 'north', 125, '2026-05-01'],
            ['Farm C', 'South', 90, '2026-05-01'],
            ['Farm D', 'East', 200, '2026-05-01'],
            ['Farm E', 'Outside', 500, '2026-08-01'],
            ['Farm F', 'West', 50, '2026-05-01'],
            ['Farm G', 'Central', 40, '2026-05-01'],
            ['Farm H', 'Upland', 35, '2026-05-01'],
            ['Farm I', 'Lowland', 30, '2026-05-01'],
            ['Farm J', 'Riverside', 25, '2026-05-01'],
            ['Farm K', 'Hillside', 15, '2026-05-01'],
            ['Farm L', 'Valley', 10, '2026-05-01'],
            ['Farm M', 'Coastal', 5, '2026-05-01'],
        ];
        foreach ($harvests as [$name, $area, $quantity, $date]) {
            $this->postJson('/sector/rice', [
                'submission_id' => (string) Str::uuid(), 'record_date' => $date,
                'name' => $name, 'area' => $area, 'hectares' => 1, 'quantity' => $quantity,
            ])->assertOk();
        }

        $this->get('/reports?sector=rice&year=2026&quarter=2')->assertOk()
            ->assertSeeInOrder(['id="report-sector-rice"', 'Highest Harvest (Barangay)', 'Top 10 barangays by harvest (kg)', 'East', 'North', 'South'], false)
            ->assertViewHas('charts', fn (array $charts): bool => $charts['top-barangays-rice']['values'] === [
                'East' => 200.0, 'North' => 145.0, 'South' => 90.0, 'West' => 50.0, 'Central' => 40.0,
                'Upland' => 35.0, 'Lowland' => 30.0, 'Riverside' => 25.0, 'Hillside' => 15.0, 'Valley' => 10.0,
            ]);

        $response = $this->actingAs(User::factory()->create(['sector' => 'head']))->get('/reports?year=2026&quarter=2')->assertOk();
        $response->assertSeeInOrder(['id="report-sector-fertilizer"', 'Fertilizer collection status'], false)
            ->assertDontSee('id="chart-top-barangays-fertilizer"', false);
        $response->assertSeeInOrder(['id="report-sector-vaccine"', 'Pet vaccination doses by month'], false)
            ->assertDontSee('id="chart-top-barangays-vaccine"', false);
        $response->assertSeeInOrder(['id="report-sector-livestock"', 'Livestock mortality rate by loading month'], false)
            ->assertDontSee('id="chart-top-barangays-livestock"', false);
        foreach (array_keys(config('agriculture')) as $sector) {
            if (in_array($sector, ['fertilizer', 'vaccine', 'livestock'], true)) {
                continue;
            }

            $response->assertSeeInOrder(['id="report-sector-'.$sector.'"', 'id="chart-top-barangays-'.$sector.'"', 'Highest Harvest (Barangay)'], false);
        }
    }

    public function test_rice_harvests_show_period_change_without_file_imports(): void
    {
        $this->actingAs(User::factory()->create(['sector' => 'rice']));
        foreach ([['2026-03-01', 100, 'Dry'], ['2026-05-01', 160, 'Wet']] as [$date, $quantity, $season]) {
            $this->postJson('/sector/rice', [
                'submission_id' => (string) Str::uuid(), 'record_date' => $date,
                'name' => 'Farm A', 'area' => 'North', 'hectares' => 1, 'quantity' => $quantity,
                'season' => $season,
            ])->assertOk();
        }
        $this->assertDatabaseCount('agriculture_records', 2);
        $this->post('/rice/import')->assertNotFound();
        $this->get('/sector/rice?year=2026&quarter=2')->assertOk()
            ->assertDontSee('Import rice harvest CSV')->assertDontSee('Rice harvest comparison')
            ->assertSee('<th>Season</th>', false)->assertSee('<td>Wet</td>', false);
        $this->get('/sector/rice?year=2026&month=2026-03')->assertOk()
            ->assertSee('name="month" value="2026-03"', false)
            ->assertViewHas('summary', fn (array $summary): bool => $summary['rice'] === [
                'Records' => 1, 'Harvest (kg)' => 100.0, 'Area harvested (ha)' => 1.0,
            ]);
        $this->get('/reports?sector=rice&year=2026&quarter=2&format=pdf')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/reports?sector=rice&year=2026&quarter=2')->assertOk()
            ->assertSeeInOrder(['id="report-sector-rice"', 'class="report-charts"', 'Rice harvest by month', 'Rice harvest comparison', 'Increased by 60.00 kg', 'class="cards"'], false)
            ->assertViewHas('charts', fn (array $charts): bool => $charts['rice-harvest-by-season']['values'] === ['Wet season' => 160.0, 'Dry season' => null])
            ->assertDontSee('id="report-sector-livestock"', false);
        $this->get('/reports?sector=rice&year=2026')->assertOk()
            ->assertSeeInOrder(['Rice harvest by season', 'Wet season', 'Dry season'])
            ->assertViewHas('charts', fn (array $charts): bool => $charts['rice-harvest-by-season']['values'] === ['Wet season' => 160.0, 'Dry season' => 100.0]);
    }
}

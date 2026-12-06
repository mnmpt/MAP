<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ReplaceAgricultureRecordsWithDummyDataSeeder extends Seeder
{
    public function run(): void
    {
        $userId = DB::table('users')->where('sector', 'head')->orderBy('id')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');

        if ($userId === null) {
            throw new RuntimeException('Create a login account before seeding agriculture records.');
        }

        $recordDate = now('Asia/Manila')->toDateString();
        $timestamp = now()->format('Y-m-d H:i:s.u');
        $records = $this->dummyRecords((int) $userId, $recordDate, $timestamp);

        DB::transaction(function () use ($records): void {
            DB::table('agriculture_records')->delete();
            DB::table('agriculture_records')->insert($records);
        });

        $this->command?->info('Replaced agriculture records with '.count($records).' fictional sample records. Login accounts were preserved.');
    }

    /**
     * @return list<array{user_id: int, sector: string, submission_id: string, source_key: string, record_date: string, details: string, created_at: string, updated_at: string}>
     */
    private function dummyRecords(int $userId, string $recordDate, string $timestamp): array
    {
        $farmers = [
            ['name' => 'Alicia Manalang', 'area' => 'Carre', 'type' => 'Corn and rice', 'contact' => '09171234001', 'assets' => 'Small corn and rice farm'],
            ['name' => 'Rolando Pineda', 'area' => 'Katipunan', 'type' => 'Rice', 'contact' => '09171234002', 'assets' => 'Rice farm and hand tractor'],
            ['name' => 'Marites Villaflor', 'area' => 'Roxas', 'type' => 'Vegetables', 'contact' => '09171234003', 'assets' => 'Vegetable plot'],
            ['name' => 'Ernesto Lumba', 'area' => 'Luparan', 'type' => 'Banana and rice', 'contact' => '09171234004', 'assets' => 'Banana and rice farm'],
            ['name' => 'Celia Montalban', 'area' => 'Tanwalang', 'type' => 'Cacao and banana', 'contact' => '09171234005', 'assets' => 'Cacao and banana farm'],
            ['name' => 'Dennis Abad', 'area' => 'Tibulan', 'type' => 'Poultry and livestock', 'contact' => '09171234006', 'assets' => 'Poultry and small livestock'],
            ['name' => 'Lourdes Magsino', 'area' => 'Clib', 'type' => 'Fisheries', 'contact' => '09171234007', 'assets' => 'Small fishpond'],
            ['name' => 'Wilfredo Bañez', 'area' => 'Poblacion', 'type' => 'Mixed crops', 'contact' => '09171234008', 'assets' => 'Mixed crop farm'],
        ];

        $records = [];
        $addRecord = static function (string $sector, array $details) use (&$records, $userId, $recordDate, $timestamp): void {
            $records[] = [
                'user_id' => $userId,
                'sector' => $sector,
                'submission_id' => (string) Str::uuid(),
                'source_key' => 'dummy-'.Str::uuid(),
                'record_date' => $recordDate,
                'details' => json_encode($details, JSON_THROW_ON_ERROR),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        };

        foreach ($farmers as $farmer) {
            $addRecord('farmers', [
                'name' => $farmer['name'],
                'area' => $farmer['area'],
                'barangay' => $farmer['area'],
                'contact' => $farmer['contact'],
                'type' => $farmer['type'],
                'assets' => $farmer['assets'],
            ]);
        }

        $addRecord('corn', [
            'technician' => 'Levy A. Lopez', 'area' => 'Carre', 'name' => 'Alicia Manalang', 'gender' => 'F',
            'association' => 'Carre Farmers Association', 'gmo_yellow' => 0.50, 'gmo_white' => 0,
            'hybrid_yellow' => 0.25, 'hybrid_white' => 0, 'opv_yellow' => 0, 'opv_white' => 0,
            'sige_sige_yellow' => 0, 'sige_sige_white' => 0, 'traditional_yellow' => 0, 'traditional_white' => 0,
        ]);
        $addRecord('corn', [
            'technician' => 'Levy A. Lopez', 'area' => 'Katipunan', 'name' => 'Rolando Pineda', 'gender' => 'M',
            'association' => 'Katipunan Corn Growers', 'gmo_yellow' => 0, 'gmo_white' => 0,
            'hybrid_yellow' => 0, 'hybrid_white' => 0, 'opv_yellow' => 0.75, 'opv_white' => 0,
            'sige_sige_yellow' => 0, 'sige_sige_white' => 0, 'traditional_yellow' => 0, 'traditional_white' => 0,
        ]);

        $addRecord('rice', [
            'name' => 'Pineda Rice Farm', 'farmer_name' => 'Rolando Pineda', 'area' => 'Katipunan',
            'hectares' => 1.25, 'quantity' => 4200,
        ]);
        $addRecord('rice', [
            'name' => 'Lumba Family Farm', 'farmer_name' => 'Ernesto Lumba', 'area' => 'Luparan',
            'hectares' => 0.80, 'quantity' => 2800,
        ]);

        $addRecord('livestock', [
            'name' => 'Abad Family Poultry', 'farmer_name' => 'Dennis Abad', 'area' => 'Tibulan',
            'species' => 'Chicken', 'loaded' => 120, 'harvested' => 116, 'deaths' => 4,
            'cause_of_death' => 'Heat stress',
        ]);
        $addRecord('livestock', [
            'register' => 'routine-services', 'area' => 'Tibulan', 'first_name' => 'Dennis', 'last_name' => 'Abad',
            'name' => 'Dennis Abad', 'farmer_name' => 'Dennis Abad', 'sex' => 'M', 'contact' => '09171234006',
            'species' => 'Goat', 'deworming_m' => 2, 'deworming_f' => 3, 'vitamins_m' => 2, 'vitamins_f' => 3,
            'treatment_m' => 0, 'treatment_f' => 0,
        ]);
        $addRecord('livestock', [
            'register' => 'vaccination', 'area' => 'Tibulan', 'first_name' => 'Dennis', 'last_name' => 'Abad',
            'name' => 'Dennis Abad', 'farmer_name' => 'Dennis Abad', 'sex' => 'M', 'contact' => '09171234006',
            'species' => 'Goat', 'disease' => 'Foot and mouth disease', 'vaccine_type' => 'FMD vaccine',
            'animal_sex' => 'F', 'animal_age' => '2 years', 'animal_color' => 'Brown', 'animal_name' => 'Daisy',
        ]);
        $addRecord('livestock', [
            'register' => 'poultry-farms', 'name' => 'Abad Family Poultry', 'government' => 'No',
            'purok' => 'Purok 2', 'area' => 'Tibulan', 'heads' => 120, 'eggs' => 95,
        ]);

        $addRecord('high-value-crops', [
            'crop' => 'vegetable', 'name' => 'Marites Villaflor', 'area' => 'Roxas', 'commodity' => 'Eggplant',
            'hectares' => 0.25, 'frequency' => 4, 'quantity' => 380, 'price' => 45, 'expenses' => 4200,
            'gross_income' => 17100, 'net_income' => 12900,
        ]);
        $addRecord('high-value-crops', [
            'crop' => 'cacao', 'name' => 'Celia Montalban', 'area' => 'Tanwalang', 'commodity' => 'UF18',
            'hectares' => 0.75, 'frequency' => 2, 'quantity' => 520, 'price' => 110, 'expenses' => 12000,
            'gross_income' => 57200, 'net_income' => 45200,
        ]);
        $addRecord('high-value-crops', [
            'crop' => 'banana', 'name' => 'Ernesto Lumba', 'area' => 'Luparan', 'commodity' => 'Cavendish',
            'hectares' => 1.10, 'expansion' => 0.10, 'frequency' => 3, 'quantity' => 1600, 'price' => 32,
            'expenses' => 18500, 'gross_income' => 51200, 'net_income' => 32700,
        ]);

        $addRecord('fisheries', [
            'name' => 'Lourdes Magsino', 'area' => 'Clib', 'species' => 'Tilapia', 'quantity' => 1200,
            'hectares' => 0.08, 'transaction' => 'Dispersal', 'gender' => 'F', 'birth_date' => '1984-06-15',
            'deaths' => 18, 'signature' => 'LM-001',
        ]);
        $addRecord('fisheries', [
            'name' => 'Wilfredo Bañez', 'area' => 'Poblacion', 'species' => 'Tilapia', 'quantity' => 250,
            'hectares' => 0.05, 'transaction' => 'Sold', 'gender' => 'M', 'birth_date' => '1978-03-22',
            'deaths' => 2, 'signature' => 'WB-001',
        ]);

        $addRecord('fertilizer', [
            'name' => 'Alicia Manalang', 'area' => 'Carre', 'quantity' => 5, 'type' => 'Complete',
            'bags_collected' => 3, 'bags_remaining' => 2, 'status' => 'Pending',
        ]);
        $addRecord('fertilizer', [
            'name' => 'Rolando Pineda', 'area' => 'Katipunan', 'quantity' => 5, 'type' => 'Urea',
            'bags_collected' => 5, 'bags_remaining' => 0, 'status' => 'Collected', 'collected_at' => $recordDate,
        ]);
        $addRecord('fertilizer', [
            'name' => 'Marites Villaflor', 'area' => 'Roxas', 'quantity' => 5, 'type' => 'Complete',
            'bags_collected' => 0, 'bags_remaining' => 5, 'status' => 'Pending',
        ]);

        $addRecord('vaccine', [
            'name' => 'Dennis Abad', 'farmer_name' => 'Dennis Abad', 'contact' => '09171234006',
            'species' => 'Dog', 'vaccine' => 'Anti-Rabies', 'quantity' => 1, 'area' => 'Tibulan',
        ]);
        $addRecord('vaccine', [
            'name' => 'Marites Villaflor', 'farmer_name' => 'Marites Villaflor', 'contact' => '09171234003',
            'species' => 'Cat', 'vaccine' => 'Anti-Rabies', 'quantity' => 1, 'area' => 'Roxas',
        ]);

        return $records;
    }
}

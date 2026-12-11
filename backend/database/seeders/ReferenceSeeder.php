<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\ExpenseCategory;
use Illuminate\Database\Seeder;

class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['USD' => 'US dollar', 'EUR' => 'Euro', 'GBP' => 'Pound sterling', 'KES' => 'Kenyan shilling', 'TZS' => 'Tanzanian shilling', 'UGX' => 'Ugandan shilling', 'ZAR' => 'South African rand'] as $code => $name) {
            Currency::firstOrCreate(['code' => $code], ['name' => $name, 'decimals' => $code === 'UGX' ? 0 : 2]);
        }

        // Administrators manage these afterwards, so existing ones are left alone.
        if (! ExpenseCategory::exists()) {
            foreach ([
                'transportation' => ['Transportation', 'Taxis, buses, trains, parking'],
                'accommodation' => ['Accommodation', 'Hotels and lodging'],
                'meals' => ['Meals', 'Business meals and per diem'],
                'fuel' => ['Fuel', 'Fuel for business trips'],
                'communication' => ['Communication', 'Airtime, data, courier'],
                'office_supplies' => ['Office supplies', 'Stationery and small equipment'],
                'travel' => ['Travel', 'Flights, visas, travel insurance'],
                'other' => ['Other expenses', 'Anything that fits nowhere else'],
            ] as $code => [$name, $description]) {
                ExpenseCategory::create(['code' => $code, 'name' => $name, 'description' => $description, 'receipt_required_above' => '75.00']);
            }
        }
    }
}

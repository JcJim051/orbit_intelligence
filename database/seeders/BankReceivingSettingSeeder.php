<?php

namespace Database\Seeders;

use App\Models\BankReceivingSetting;
use Illuminate\Database\Seeder;

class BankReceivingSettingSeeder extends Seeder
{
    public function run(): void
    {
        BankReceivingSetting::query()->firstOrCreate(['id' => 1]);
    }
}

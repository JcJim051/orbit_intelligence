<?php

namespace Database\Factories;

use App\Models\BankReceivingSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BankReceivingSetting> */
class BankReceivingSettingFactory extends Factory
{
    protected $model = BankReceivingSetting::class;

    public function definition(): array
    {
        return ['id' => 1, 'restriction_enabled' => true, 'opens_at' => '08:00', 'closes_at' => '15:00'];
    }
}

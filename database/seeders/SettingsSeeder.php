<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Setting::defaults() as $key => $value) {
            if ($value !== null) {
                Setting::firstOrCreate(['key' => $key], ['value' => $value, 'group' => 'general']);
            }
        }
    }
}

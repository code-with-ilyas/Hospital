<?php

namespace Database\Factories;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Patient> */
class PatientFactory extends Factory
{
    protected $model = Patient::class;

    public function definition(): array
    {
        $cnic = fake()->numerify('#####-#######-#');

        return [
            'full_name' => fake()->name(),
            'gender' => fake()->randomElement(array_keys(Patient::GENDERS)),
            'date_of_birth' => fake()->dateTimeBetween('-70 years', '-1 year')->format('Y-m-d'),
            'blood_group' => fake()->randomElement(Patient::BLOOD_GROUPS),
            'phone' => fake()->numerify('03##-#######'),
            'email' => fake()->safeEmail(),
            'cnic' => $cnic,
            'address' => fake()->address(),
            'status' => 'active',
        ];
    }
}

<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            ['Cardiology', 'heart-pulse', 'Heart care, ECG, echocardiography and cardiac consultations.'],
            ['Neurology', 'brain', 'Brain, spine and nervous system disorders.'],
            ['Orthopedics', 'bone', 'Bones, joints, fractures and sports injuries.'],
            ['Gynecology', 'baby', "Women's health, maternity and fertility care."],
            ['Pediatrics', 'blocks', 'Child health, vaccination and growth monitoring.'],
            ['General Medicine', 'stethoscope', 'Primary care, internal medicine and chronic disease management.'],
            ['Surgery', 'scissors', 'General and laparoscopic surgical care.'],
            ['Dermatology', 'sparkles', 'Skin, hair and nail treatments.'],
            ['ENT', 'ear', 'Ear, nose and throat care.'],
            ['Ophthalmology', 'eye', 'Eye examinations, cataract and vision care.'],
            ['Emergency', 'siren', '24/7 emergency and trauma care.'],
            ['Radiology', 'scan', 'X-Ray, ultrasound, CT scan and MRI imaging.'],
            ['Pathology', 'flask-conical', 'Laboratory testing and diagnostics.'],
            ['Dentistry', 'smile', 'Dental care, orthodontics and oral surgery.'],
            ['Gastroenterology', 'activity', 'Digestive system, liver and endoscopy services.'],
        ];

        foreach ($departments as $i => [$name, $icon, $description]) {
            Department::updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'icon' => $icon, 'description' => $description, 'is_active' => true, 'sort_order' => $i + 1]
            );
        }
    }
}

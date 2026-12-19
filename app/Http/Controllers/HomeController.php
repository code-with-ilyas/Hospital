<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Doctor;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        return view('home', [
            'departments' => Department::active()->withCount(['doctors' => fn ($q) => $q->where('is_active', true)])->get(),
            'doctors' => Doctor::active()->with('department')->where('is_featured', true)->orderBy('name')->limit(8)->get(),
            'stats' => [
                'departments' => Department::where('is_active', true)->count(),
                'doctors' => Doctor::active()->count(),
            ],
        ]);
    }
}

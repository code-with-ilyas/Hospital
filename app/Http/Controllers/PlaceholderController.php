<?php

namespace App\Http\Controllers;

use App\Support\Menu;
use Illuminate\View\View;

class PlaceholderController extends Controller
{
    public function __invoke(string $module): View
    {
        $modules = Menu::modules();
        abort_unless(isset($modules[$module]), 404);

        [$title, $phase, $description, $icon] = $modules[$module];

        return view('module.placeholder', compact('module', 'title', 'phase', 'description', 'icon'));
    }
}

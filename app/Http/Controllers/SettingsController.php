<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Setting;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $settings = [];
        foreach (Setting::defaults() as $key => $default) {
            $settings[$key] = Setting::get($key, $default);
        }

        return view('settings.index', compact('settings'));
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('hospital', 'public');
        }
        unset($data['logo']);

        foreach ($data as $key => $value) {
            Setting::set($key, $value);
        }

        AuditLogger::log('settings.updated', null, 'Hospital settings updated');

        return back()->with('success', 'Settings saved successfully.');
    }
}

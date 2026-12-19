<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\ImageProcessor;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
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

    public function update(UpdateSettingsRequest $request, ImageProcessor $images): RedirectResponse
    {
        $data = $request->validated();

        $this->handleLogo($request, $data);
        $this->handleFavicon($request, $images, $data);

        unset($data['logo'], $data['remove_logo'], $data['favicon'], $data['remove_favicon']);

        foreach ($data as $key => $value) {
            Setting::set($key, $value);
        }

        AuditLogger::log('settings.updated', null, 'Hospital settings updated');

        return back()->with('success', 'Settings saved successfully.');
    }

    /**
     * A newly uploaded logo replaces the old file; the remove flag (without a
     * new upload) clears it so the default logo mark is shown again.
     */
    private function handleLogo(UpdateSettingsRequest $request, array &$data): void
    {
        if ($request->hasFile('logo')) {
            $this->deletePublicFile(Setting::get('logo_path'));
            $data['logo_path'] = $request->file('logo')->store('hospital', 'public');
        } elseif ($request->boolean('remove_logo')) {
            $this->deletePublicFile(Setting::get('logo_path'));
            $data['logo_path'] = null;
        }
    }

    private function handleFavicon(UpdateSettingsRequest $request, ImageProcessor $images, array &$data): void
    {
        if ($request->hasFile('favicon')) {
            $this->deleteFaviconFiles();
            $stored = $images->storeFavicon($request->file('favicon'));
            $data['favicon_path'] = $stored['favicon_path'];
            $data['favicon_32_path'] = $stored['favicon_32_path'];
            $data['apple_touch_icon_path'] = $stored['apple_touch_icon_path'];
        } elseif ($request->boolean('remove_favicon')) {
            $this->deleteFaviconFiles();
            $data['favicon_path'] = null;
            $data['favicon_32_path'] = null;
            $data['apple_touch_icon_path'] = null;
        }
    }

    private function deleteFaviconFiles(): void
    {
        foreach (['favicon_path', 'favicon_32_path', 'apple_touch_icon_path'] as $key) {
            $this->deletePublicFile(Setting::get($key));
        }
    }

    private function deletePublicFile(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}

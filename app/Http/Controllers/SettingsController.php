<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\ImageProcessor;
use App\Support\AuditLogger;
use App\Support\PublicImage;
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

        // Phase 7 toggles: an unchecked checkbox submits nothing, so read
        // them explicitly — otherwise turning a policy OFF would never save.
        $securityKeys = ['session_timeout_minutes', 'password_min_length', 'password_require_mixed_case', 'password_require_number', 'backup_retention_count'];
        $securityChanged = false;
        foreach (['password_require_mixed_case', 'password_require_number'] as $toggle) {
            $data[$toggle] = $request->boolean($toggle) ? '1' : '0';
        }
        foreach ($securityKeys as $key) {
            if (array_key_exists($key, $data) && (string) $data[$key] !== (string) Setting::get($key)) {
                $securityChanged = true;
            }
        }

        foreach ($data as $key => $value) {
            Setting::set($key, $value, in_array($key, $securityKeys, true) ? 'security' : 'general');
        }

        AuditLogger::log('settings.updated', null, 'Hospital settings updated');
        // Phase 7: security-setting changes get their own audit action.
        if ($securityChanged) {
            AuditLogger::log('security.settings_updated', null, 'Security settings updated (session timeout / password policy / backup retention)');
        }

        return back()->with('success', 'Settings saved successfully.');
    }

    /**
     * A newly uploaded logo replaces the old file; the remove flag (without a
     * new upload) clears it so the default logo mark is shown again.
     */
    private function handleLogo(UpdateSettingsRequest $request, array &$data): void
    {
        if ($request->hasFile('logo')) {
            $oldLogo = Setting::get('logo_path');
            $data['logo_path'] = PublicImage::store($request->file('logo'), 'hospital', 'logo', 'logo');
            $this->deletePublicFile($oldLogo);
        } elseif ($request->boolean('remove_logo')) {
            $this->deletePublicFile(Setting::get('logo_path'));
            $data['logo_path'] = null;
        }
    }

    private function handleFavicon(UpdateSettingsRequest $request, ImageProcessor $images, array &$data): void
    {
        if ($request->hasFile('favicon')) {
            $oldFaviconPaths = [
                Setting::get('favicon_path'),
                Setting::get('favicon_32_path'),
                Setting::get('apple_touch_icon_path'),
            ];
            $stored = $images->storeFavicon($request->file('favicon'));
            $data['favicon_path'] = $stored['favicon_path'];
            $data['favicon_32_path'] = $stored['favicon_32_path'];
            $data['apple_touch_icon_path'] = $stored['apple_touch_icon_path'];
            foreach ($oldFaviconPaths as $oldPath) {
                $this->deletePublicFile($oldPath);
            }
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
        PublicImage::delete($path);
    }
}

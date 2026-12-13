<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSiteSettingsRequest;
use App\Models\Setting;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The website name (navbar, dashboard, footer, page titles) and the payment instructions guests see
 * when they upload a payment slip. Owner only, see the manage-settings gate.
 * Saved values replace config/app.php and config/hotel.php (see SettingsService).
 */
class SiteSettingsController extends Controller
{
    public function edit(): View
    {
        $last = Setting::query()
            ->whereIn('key', ['app.name', 'hotel.payment_instructions'])
            ->with('updater')
            ->latest('updated_at')
            ->first();

        return view('admin.settings.site', [
            'values' => [
                'site_name' => (string) config('app.name'),
                'payment_instructions' => (string) config('hotel.payment_instructions'),
            ],
            'last' => $last,
        ]);
    }

    public function update(UpdateSiteSettingsRequest $request, SettingsService $settings): RedirectResponse
    {
        $data = $request->validated();

        $settings->save([
            'app.name' => trim($data['site_name']),
            'hotel.payment_instructions' => filled($data['payment_instructions'] ?? null) ? trim($data['payment_instructions']) : null,
        ], $request->user()->id);

        return redirect()->route('admin.settings.site.edit')
            ->with('status', __('Site settings saved.'));
    }
}

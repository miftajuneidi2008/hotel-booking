<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_owner_can_open_the_site_settings(): void
    {
        $this->actingAs(User::factory()->owner()->create())->get(route('admin.settings.site.edit'))->assertOk();
        $this->actingAs(User::factory()->receptionist()->create())->get(route('admin.settings.site.edit'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('admin.settings.site.edit'))->assertForbidden();
    }

    public function test_the_owner_can_change_the_website_name(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->put(route('admin.settings.site.update'), [
            'site_name' => 'Sunrise Hotel',
            'payment_instructions' => 'CBE account 1000123456789',
        ])->assertRedirect(route('admin.settings.site.edit'));

        $this->assertSame('Sunrise Hotel', Setting::query()->where('key', 'app.name')->firstOrFail()->value);

        // The saved name is applied to the config on every request.
        app(SettingsService::class)->applyToConfig();

        $this->assertSame('Sunrise Hotel', config('app.name'));
        $this->assertSame('CBE account 1000123456789', config('hotel.payment_instructions'));

        $this->get('/')->assertOk()->assertSee('Sunrise Hotel');
    }

    public function test_the_name_is_required(): void
    {
        $this->actingAs(User::factory()->owner()->create())
            ->put(route('admin.settings.site.update'), ['site_name' => ''])
            ->assertSessionHasErrors('site_name');
    }

    public function test_a_receptionist_cannot_change_the_name(): void
    {
        $this->actingAs(User::factory()->receptionist()->create())
            ->put(route('admin.settings.site.update'), ['site_name' => 'Hacked'])
            ->assertForbidden();

        $this->assertSame(0, Setting::query()->where('key', 'app.name')->count());
    }
}

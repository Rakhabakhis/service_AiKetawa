<?php

namespace Tests\Feature;

use App\Enums\SourceTrigger;
use App\Enums\TokenStatus;
use App\Models\SiteSetting;
use App\Models\Token;
use App\Services\Content\SiteSettingService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PhaseZeroFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_trap_admin_routes_return_404(): void
    {
        $this->get('/admin')->assertNotFound();
        $this->get('/dashboard')->assertNotFound();
        $this->get('/cms')->assertNotFound();
    }

    public function test_dynamic_admin_login_page_is_accessible_with_noindex_header(): void
    {
        $adminPath = config('aiketawa.admin_path');

        $response = $this->get("/{$adminPath}/login");

        $response->assertOk();
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $response->assertSee("/{$adminPath}/livewire/update", false);
    }

    public function test_livewire_update_route_is_prefixed_under_admin_path(): void
    {
        $adminPath = config('aiketawa.admin_path');
        $uri = route('admin.livewire.update', [], false);

        $this->assertSame("/{$adminPath}/livewire/update", $uri);
    }

    public function test_tokens_table_enforces_used_count_check_constraint_and_composite_unique(): void
    {
        Token::query()->create([
            'code' => 'TESTABCD12',
            'max_uses' => 3,
            'used_count' => 3,
            'status' => TokenStatus::Active,
            'source_trigger' => SourceTrigger::PaymentGateway,
            'reference_id' => 'INV-1001',
        ]);

        // Duplicate (source_trigger, reference_id) must fail.
        $this->expectException(QueryException::class);
        Token::query()->create([
            'code' => 'TESTEFGH34',
            'max_uses' => 3,
            'used_count' => 0,
            'status' => TokenStatus::Active,
            'source_trigger' => SourceTrigger::PaymentGateway,
            'reference_id' => 'INV-1001',
        ]);
    }

    public function test_tokens_table_rejects_used_count_exceeding_max_uses(): void
    {
        $this->expectException(QueryException::class);

        Token::query()->create([
            'code' => 'TESTOVER99',
            'max_uses' => 3,
            'used_count' => 4,
            'status' => TokenStatus::Active,
            'source_trigger' => SourceTrigger::Manual,
        ]);
    }

    public function test_site_setting_observer_invalidates_cache_on_save(): void
    {
        $service = app(SiteSettingService::class);

        SiteSetting::query()->create([
            'key' => 'global_access_mode',
            'value' => 'open_landing',
        ]);

        $this->assertSame('open_landing', $service->getGlobalAccessMode());
        $this->assertTrue(Cache::has(SiteSettingService::CACHE_KEY));

        SiteSetting::query()->where('key', 'global_access_mode')->update(['value' => 'full_token_gated']);
        // Using model save triggers observer
        $setting = SiteSetting::query()->where('key', 'global_access_mode')->firstOrFail();
        $setting->value = 'full_token_gated';
        $setting->save();

        $this->assertTrue($service->isFullTokenGated());
    }
}

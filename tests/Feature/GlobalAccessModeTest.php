<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Services\Token\TokenService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalAccessModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, SiteSettingSeeder::class]);
    }

    public function test_open_landing_allows_public_home_and_public_api(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Lagi Butuh Hiburan? Yuk, Ketawa Bareng AI!')
            ->assertSee('/images/hero-ketawa.jpg')
            ->assertSee('Receh')
            ->assertSee('Jokes Hari Ini')
            ->assertSee('Kuis &amp; Tantangan Lucu', false)
            ->assertSee('Konten Favorit Pengguna');
        $this->getJson('/api/content/public')->assertOk();
        $this->get('/faq')->assertOk();
    }

    public function test_full_token_gated_blocks_home_and_public_api_until_token_is_active(): void
    {
        $setting = SiteSetting::query()->where('key', 'global_access_mode')->firstOrFail();
        $setting->value = 'full_token_gated';
        $setting->save();

        $this->get('/')->assertRedirect(route('token.gate'));
        $this->getJson('/api/content/public')->assertStatus(403);

        // Exceptions remain accessible with OG tags
        $this->get('/token-gate')->assertOk()->assertSee('og:title', false);
        $this->get('/faq')->assertOk();

        // With active token header/cookie, access is granted
        $token = app(TokenService::class)->generate(maxUses: 3);
        $this->withHeader('X-Access-Token', $token->code)
            ->get('/')
            ->assertOk();

        $this->withHeader('X-Access-Token', $token->code)
            ->getJson('/api/content/public')
            ->assertOk();
    }
}

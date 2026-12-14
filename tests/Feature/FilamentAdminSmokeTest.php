<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteAndAiSettingsPage;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\StaticJokes\StaticJokeResource;
use App\Filament\Resources\TokenLogs\TokenLogResource;
use App\Filament\Resources\Tokens\TokenResource;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SiteSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FilamentAdminSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_admin_with_mfa_can_render_all_phase_one_filament_pages(): void
    {
        $this->seed([CategorySeeder::class, SiteSettingSeeder::class]);

        $admin = User::factory()->create([
            'app_authentication_secret' => 'TESTSECRETKEY12345',
        ]);

        $this->actingAs($admin);

        $adminPath = config('aiketawa.admin_path');

        $this->get("/{$adminPath}")->assertOk();
        $this->get(TokenResource::getUrl('index'))->assertOk();
        $this->get(TokenLogResource::getUrl('index'))->assertOk();
        $this->get(CategoryResource::getUrl('index'))->assertOk();
        $this->get(StaticJokeResource::getUrl('index'))->assertOk();
        $this->get(SiteAndAiSettingsPage::getUrl())->assertOk();
    }
}

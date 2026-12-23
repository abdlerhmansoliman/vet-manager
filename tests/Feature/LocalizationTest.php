<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Http\Middleware\SetLocaleMiddleware;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    public function test_accept_language_header_sets_arabic_locale_and_content_language_header(): void
    {
        $response = $this->withHeader('Accept-Language', 'ar-EG,ar;q=0.9,en;q=0.8')
            ->getJson('/api/v1/auth/resolve-tenants?email=test@example.com');

        $response->assertHeader('Content-Language', 'ar');
        $this->assertSame('ar', App::getLocale());
        $this->assertSame('تم فتح الحالة الطبية بنجاح.', __('messages.cases.created'));
    }

    public function test_accept_language_header_sets_english_locale_and_content_language_header(): void
    {
        $response = $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->getJson('/api/v1/auth/resolve-tenants?email=test@example.com');

        $response->assertHeader('Content-Language', 'en');
        $this->assertSame('en', App::getLocale());
        $this->assertSame('Clinical case opened successfully.', __('messages.cases.created'));
    }

    public function test_explicit_query_param_sets_arabic_locale(): void
    {
        $response = $this->getJson('/api/v1/auth/resolve-tenants?email=test@example.com&lang=ar');

        $response->assertHeader('Content-Language', 'ar');
        $this->assertSame('ar', App::getLocale());
    }

    public function test_default_fallback_is_english_when_no_accept_language_header(): void
    {
        $response = $this->getJson('/api/v1/auth/resolve-tenants?email=test@example.com');

        $response->assertHeader('Content-Language', 'en');
        $this->assertSame('en', App::getLocale());
    }

    public function test_validation_errors_use_arabic_translations_when_header_is_arabic(): void
    {
        $response = $this->withHeader('Accept-Language', 'ar')
            ->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', []);

        $response->assertStatus(422);
        $errors = $response->json('errors');
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('مطلوب', implode(' ', $errors['email'] ?? []));
    }

    public function test_post_locale_persists_session_and_cookie(): void
    {
        $response = $this->from('/portal/login')->post('/locale', ['locale' => 'ar']);

        $response->assertRedirect('/portal/login');
        $response->assertSessionHas('locale', 'ar');
        $response->assertCookie(SetLocaleMiddleware::COOKIE_NAME, 'ar');
    }

    public function test_cookie_persists_locale_across_fresh_session_and_overrides_accept_language(): void
    {
        $response = $this->withCookie(SetLocaleMiddleware::COOKIE_NAME, 'ar')
            ->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->get('/portal/login');

        $response->assertStatus(200);
        $response->assertHeader('Content-Language', 'ar');
        $this->assertSame('ar', session('locale'));
    }

    public function test_query_param_sets_persistent_cookie_for_subsequent_navigation(): void
    {
        $response = $this->get('/portal/login?lang=ar');

        $response->assertStatus(200);
        $response->assertCookie(SetLocaleMiddleware::COOKIE_NAME, 'ar');
        $this->assertSame('ar', session('locale'));
    }

    public function test_portal_logout_preserves_selected_locale_in_session(): void
    {
        $response = $this->withSession(['locale' => 'ar'])
            ->post('/portal/logout');

        $response->assertRedirect('/portal/login');
        $response->assertSessionHas('locale', 'ar');
    }

    public function test_api_patch_auth_locale_persists_user_locale_in_tenant_db_and_returns_in_me_and_login(): void
    {
        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);

        $tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($tenant);

        $user = User::query()->create([
            'name' => 'Locale API Vet',
            'email' => 'locale-api-'.uniqid().'@vet.test',
            'password' => Hash::make('secret123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
            'locale' => null,
        ]);
        $token = $user->createToken('mobile-test')->plainTextToken;
        $tenantManager->reset();

        $headers = [
            'X-Tenant-ID' => $tenant->id,
            'Authorization' => "Bearer {$token}",
        ];

        $this->withHeaders($headers)
            ->patchJson('/api/v1/auth/locale', ['locale' => 'ar'])
            ->assertStatus(200)
            ->assertJsonPath('locale', 'ar')
            ->assertJsonPath('user.locale', 'ar');

        $this->withHeaders($headers)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('user.locale', 'ar');

        $this->withHeaders(['X-Tenant-ID' => $tenant->id])
            ->postJson('/api/v1/auth/login', [
                'email' => $user->email,
                'password' => 'secret123',
            ])
            ->assertStatus(200)
            ->assertJsonPath('user.locale', 'ar');

        $tenantManager->switch($tenant);
        $user->tokens()->delete();
        $user->delete();
        $tenantManager->reset();
    }

    public function test_web_post_locale_updates_authenticated_user_db_and_fresh_login_restores_db_locale(): void
    {
        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);

        $tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($tenant);

        $user = User::query()->create([
            'name' => 'Locale Web Vet',
            'email' => 'locale-web-'.uniqid().'@vet.test',
            'password' => Hash::make('secret123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
            'locale' => null,
        ]);
        $tenantManager->reset();

        $this->actingAs($user, 'web')
            ->withSession(['active_tenant_id' => $tenant->id])
            ->from('/portal/dashboard')
            ->post('/locale', ['locale' => 'ar'])
            ->assertRedirect('/portal/dashboard')
            ->assertSessionHas('locale', 'ar')
            ->assertCookie(SetLocaleMiddleware::COOKIE_NAME, 'ar');

        $tenantManager->switch($tenant);
        $this->assertSame('ar', $user->fresh()->locale);
        $tenantManager->reset();

        // Simulate logging in from a fresh browser (no cookie, no session locale)
        auth('web')->logout();
        $loginResp = $this->post('/portal/login', [
            'email' => $user->email,
            'password' => 'secret123',
            'tenant_id' => $tenant->id,
        ]);

        $loginResp->assertRedirect(route('portal.dashboard'));
        $loginResp->assertSessionHas('locale', 'ar');
        $loginResp->assertCookie(SetLocaleMiddleware::COOKIE_NAME, 'ar');

        $tenantManager->switch($tenant);
        $user->delete();
        $tenantManager->reset();
    }
}

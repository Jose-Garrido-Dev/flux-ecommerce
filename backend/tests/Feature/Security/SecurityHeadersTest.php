<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fase 13: cabeceras de seguridad del backend. */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_responses_cannot_be_framed_or_run_content(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('X-Powered-By')
            ->assertHeaderMissing('Strict-Transport-Security');
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
    }

    public function test_admin_pages_only_frame_and_post_to_the_same_site_and_are_not_cached(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('sales');

        $response = $this->actingAs($user)->get('/admin');
        $response->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $csp = $response->headers->get('Content-Security-Policy');
        foreach (["frame-ancestors 'self'", "object-src 'none'", "base-uri 'self'", "form-action 'self'"] as $rule) {
            $this->assertStringContainsString($rule, $csp);
        }
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->get('/admin/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_api_only_allows_cross_origin_requests_from_the_store(): void
    {
        // Hallazgo del escaneo OWASP ZAP (Fase 14): antes respondía Access-Control-Allow-Origin: *
        $store = rtrim((string) config('cors.allowed_origins')[0], '/');
        // Con un solo origen permitido se responde siempre ese origen: el navegador bloquea a los demás
        $foreign = $this->getJson('/api/storefront/v1/store', ['Origin' => 'https://sitio-ajeno.example'])->assertOk();
        $this->assertNotContains($foreign->headers->get('Access-Control-Allow-Origin'), ['*', 'https://sitio-ajeno.example']);
        $this->getJson('/api/storefront/v1/store', ['Origin' => $store])
            ->assertHeader('Access-Control-Allow-Origin', $store);
    }

    public function test_hsts_is_sent_over_https(): void
    {
        $this->get('https://localhost/api/health')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_backend_root_does_not_show_the_framework_page(): void
    {
        config(['flux.storefront_url' => 'https://tienda.example']);

        $this->get('/')->assertRedirect('https://tienda.example');
    }

    public function test_errors_do_not_leak_details_in_production(): void
    {
        config(['app.debug' => false]);

        $response = $this->getJson('/api/storefront/v1/catalog/products/no-existe');
        $response->assertNotFound();
        $this->assertStringNotContainsString('vendor/laravel', $response->getContent());
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }
}

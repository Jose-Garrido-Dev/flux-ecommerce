<?php

namespace Tests\Feature\Security;

use App\Domain\Customers\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Checkout\CheckoutFixtures;
use Tests\TestCase;

/** Fase 13: controles de acceso, asignación masiva y fuerza bruta en la API de la tienda. */
class StorefrontApiSecurityTest extends TestCase
{
    use CheckoutFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->prepareStore();
        config(['flux.revalidate_secret' => 'secreto-de-prueba']);
    }

    /** Como el servidor de la tienda, que informa la IP real del visitante */
    private function fromIp(string $ip): static
    {
        return $this->flushHeaders()->withHeaders(['X-Flux-Storefront-Key' => 'secreto-de-prueba', 'X-Flux-Client-IP' => $ip]);
    }

    private function register(string $email, array $extra = [], string $ip = '10.0.0.1'): string
    {
        return $this->fromIp($ip)->postJson(self::API.'/auth/register', [
            'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => $email,
            'password' => 'clave1234', 'password_confirmation' => 'clave1234', 'accepts_terms' => true,
            ...$extra,
        ])->assertCreated()->json('data.token');
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withHeaders(['Authorization' => "Bearer $token"]);
    }

    public function test_a_customer_cannot_touch_another_customers_addresses(): void
    {
        $ana = $this->register('ana@correo.cl');
        $luis = $this->register('luis@correo.cl');
        $address = $this->as($ana)->postJson(self::API.'/me/addresses', [
            'recipient' => 'Ana', 'phone' => '912345678', 'street' => 'Los Leones', 'number' => '100', 'region_code' => 'CL-RM', 'commune' => 'Providencia',
        ])->assertCreated()->json('data');

        $this->as($luis)->patchJson(self::API.'/me/addresses/'.$address['id'], ['street' => 'Otra'])->assertNotFound();
        $this->as($luis)->deleteJson(self::API.'/me/addresses/'.$address['id']); // responde igual, pero no borra nada ajeno
        $this->as($luis)->getJson(self::API.'/me/addresses')->assertJsonCount(0, 'data');
        $this->as($ana)->getJson(self::API.'/me/addresses')->assertJsonPath('data.0.street', 'Los Leones');
    }

    public function test_protected_fields_cannot_be_set_from_the_api(): void
    {
        $token = $this->register('ana@correo.cl', ['status' => 'blocked', 'email_verified_at' => now()->toIso8601String(), 'id' => 999]);
        $this->as($token)->patchJson(self::API.'/me', [
            'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'otra@correo.cl', 'status' => 'blocked', 'email_verified_at' => now()->toIso8601String(),
        ]);

        $customer = Customer::query()->sole();
        $this->assertSame('ana@correo.cl', $customer->email);
        $this->assertSame('active', $customer->status);
        $this->assertNull($customer->email_verified_at);
        $this->assertNotSame(999, $customer->id);
    }

    public function test_login_attempts_are_limited_per_account_even_from_many_ips(): void
    {
        $this->register('ana@correo.cl');

        for ($i = 0; $i < 20; $i++) {
            $this->fromIp('10.1.'.intdiv($i, 4).'.'.($i % 4 + 1))
                ->postJson(self::API.'/auth/login', ['email' => 'ana@correo.cl', 'password' => 'mala-1234'])->assertUnprocessable();
        }

        $this->fromIp('10.9.9.9')->postJson(self::API.'/auth/login', ['email' => 'ana@correo.cl', 'password' => 'clave1234'])->assertStatus(429);
        // Otra cuenta no se ve afectada
        $this->register('luis@correo.cl', ip: '10.2.0.1');
        $this->fromIp('10.9.9.9')->postJson(self::API.'/auth/login', ['email' => 'luis@correo.cl', 'password' => 'clave1234'])->assertOk();
    }

    public function test_login_answers_the_same_for_unknown_accounts(): void
    {
        $this->register('ana@correo.cl');

        $known = $this->fromIp('10.3.0.1')->postJson(self::API.'/auth/login', ['email' => 'ana@correo.cl', 'password' => 'mala-1234']);
        $unknown = $this->fromIp('10.3.0.1')->postJson(self::API.'/auth/login', ['email' => 'nadie@correo.cl', 'password' => 'mala-1234']);

        $known->assertUnprocessable();
        $unknown->assertUnprocessable();
        $this->assertSame($known->json('errors'), $unknown->json('errors'));
    }

    public function test_mass_registration_from_one_ip_is_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->register("cliente$i@correo.cl", ip: '10.4.0.1');
        }

        $this->fromIp('10.4.0.1')->postJson(self::API.'/auth/register', [
            'first_name' => 'X', 'last_name' => 'Y', 'email' => 'once@correo.cl',
            'password' => 'clave1234', 'password_confirmation' => 'clave1234', 'accepts_terms' => true,
        ])->assertStatus(429);
    }

    public function test_changing_the_password_limits_wrong_current_passwords(): void
    {
        $token = $this->register('ana@correo.cl');

        for ($i = 0; $i < 5; $i++) {
            $this->as($token)->putJson(self::API.'/me/password', ['current_password' => 'mala', 'password' => 'nueva12345', 'password_confirmation' => 'nueva12345'])->assertUnprocessable();
        }
        $this->as($token)->putJson(self::API.'/me/password', ['current_password' => 'clave1234', 'password' => 'nueva12345', 'password_confirmation' => 'nueva12345'])->assertStatus(429);
    }

    public function test_the_client_ip_header_is_ignored_without_the_shared_key(): void
    {
        $this->register('ana@correo.cl');

        // Un atacante que cambia X-Flux-Client-IP sin la clave sigue contando como la misma IP
        for ($i = 0; $i < 5; $i++) {
            $this->flushHeaders()->withHeaders(['X-Flux-Client-IP' => "10.5.0.$i"])
                ->postJson(self::API.'/auth/login', ['email' => 'ana@correo.cl', 'password' => 'mala-1234'])->assertUnprocessable();
        }
        $this->flushHeaders()->withHeaders(['X-Flux-Client-IP' => '10.5.0.99'])
            ->postJson(self::API.'/auth/login', ['email' => 'ana@correo.cl', 'password' => 'clave1234'])->assertStatus(429);
    }

    public function test_injection_like_input_is_treated_as_text(): void
    {
        $this->stockedProduct('Taza', 10000, 5);

        foreach (["' OR 1=1 --", '"; DROP TABLE products; --', '%_%', '<script>alert(1)</script>'] as $q) {
            $this->getJson(self::API.'/catalog/products?q='.urlencode($q))->assertOk()->assertJsonPath('meta.total', 0);
        }
        $this->getJson(self::API.'/catalog/products')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_unknown_or_guessed_tokens_reveal_nothing(): void
    {
        $this->getJson(self::API.'/orders/'.str_repeat('a', 40))->assertNotFound();
        $this->getJson(self::API.'/shipments/'.str_repeat('b', 40))->assertNotFound();
        $this->getJson(self::API.'/me')->assertUnauthorized();
        $this->withHeaders(['Authorization' => 'Bearer 1|falso'])->getJson(self::API.'/me')->assertUnauthorized();
    }
}

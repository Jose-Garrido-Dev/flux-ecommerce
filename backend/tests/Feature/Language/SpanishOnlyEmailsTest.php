<?php

namespace Tests\Feature\Language;

use App\Domain\Customers\Mail\CustomerMail;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Mail\MarketingMail;
use App\Domain\Marketing\Mail\NewsletterConfirmMail;
use App\Domain\Marketing\Models\NewsletterSubscriber;
use App\Domain\Orders\Mail\NewOrderNotificationMail;
use App\Domain\Orders\Mail\OrderPlacedMail;
use App\Domain\Orders\Mail\PaymentConfirmedMail;
use App\Domain\Orders\Mail\RefundMail;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Refund;
use App\Domain\Shipping\Mail\ShipmentMail;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\System\Mail\SystemAlertMail;
use App\Domain\System\Services\SettingsRepository;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Los correos que envía el sistema (plantilla de Laravel) también van en español. */
class SpanishOnlyEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_email_is_in_spanish(): void
    {
        ResetPassword::createUrlUsing(fn () => 'https://tienda.test/restablecer');
        $user = User::factory()->create();
        $html = (string) (new ResetPassword('token'))->toMail($user)->render();

        $this->assertStringContainsString('¡Hola!', $html);
        $this->assertSame([], SpanishOnlyAdminTest::englishFragments($html));
    }

    public function test_store_emails_are_in_spanish(): void
    {
        $this->seed(DatabaseSeeder::class);
        app(SettingsRepository::class)->putMany('business', ['store_name' => 'Tienda Flux']);
        $order = Order::query()->create([
            'email' => 'ana@correo.cl', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'subtotal' => 10000, 'tax_total' => 1597,
            'shipping_total' => 0, 'grand_total' => 10000, 'tracking_token_hash' => str_repeat('a', 64), 'placed_at' => now(),
        ]);
        $order->items()->create(['product_name' => 'Taza', 'sku' => 'TAZA-0', 'quantity' => 1, 'unit_price' => 10000, 'tax_rate_bp' => 1900, 'tax_amount' => 1597, 'line_total' => 10000]);
        $order->shippingLine()->create(['method_code' => 'retiro', 'method_name' => 'Retiro en tienda', 'type' => 'pickup', 'amount' => 0, 'tax_amount' => 0]);
        $customer = Customer::query()->create(['first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@correo.cl', 'password' => 'clave1234']);

        $shipment = Shipment::query()->create([
            'uuid' => (string) Str::uuid(), 'order_id' => $order->id, 'tracking_token_hash' => str_repeat('b', 64),
            'carrier_name' => 'Starken', 'tracking_number' => 'ABC123', 'tracking_url' => 'https://courier.example/ABC123', 'status' => 'shipped',
        ]);
        $shipment->items()->create(['order_item_id' => $order->items()->first()->id, 'quantity' => 1]);
        $mails = [
            new OrderPlacedMail($order),
            new PaymentConfirmedMail($order),
            new NewOrderNotificationMail($order),
            new RefundMail($order, new Refund(['amount' => 1000, 'reason' => 'Demora'])),
            new ShipmentMail($order, $shipment, 'shipped'),
            new ShipmentMail($order, $shipment, 'ready_for_pickup'),
            new ShipmentMail($order, $shipment, 'delivered'),
            new ShipmentMail($order, $shipment, 'picked_up'),
            new CustomerMail($customer, 'verify', 'https://tienda.test/cuenta/verificar'),
            new CustomerMail($customer, 'reset', 'https://tienda.test/cuenta/restablecer'),
            new NewsletterConfirmMail(NewsletterSubscriber::query()->create(['email' => 'luis@correo.cl', 'source' => 'footer']), 'https://tienda.test/newsletter/confirmar?token=a'),
            // Campañas y automatizaciones (con productos del carrito abandonado)
            // Aviso del monitoreo del servidor (Fase 14)
            new SystemAlertMail([['key' => 'backup_old', 'label' => 'Respaldo atrasado', 'detail' => 'El último respaldo exitoso es de ayer.', 'color' => 'danger']]),
            new MarketingMail('ana@correo.cl', 'Ofertas', 'Cyber', 'Hola **{nombre}**', 'Ver ofertas', 'https://tienda.test/catalogo', 'Solo hoy', ['nombre' => 'Ana'], [['name' => 'Taza', 'variant' => 'Negra', 'quantity' => 1]]),
        ];
        foreach ($mails as $mail) {
            $html = $mail->render();
            $this->assertSame([], SpanishOnlyAdminTest::englishFragments($html), $mail::class);
            $this->assertStringNotContainsString('Laravel', $html);
        }
        $this->assertStringContainsString('Recibimos tu pedido', $mails[0]->envelope()->subject);
    }

    public function test_http_error_pages_are_in_spanish(): void
    {
        $this->get('/no-existe-esta-pagina')->assertNotFound()->assertSee('No encontrado');
    }
}

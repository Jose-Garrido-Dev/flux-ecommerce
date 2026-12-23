<?php

namespace Tests\Feature\Finance;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Services\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Finance\Models\OperatingCost;
use App\Domain\Finance\Models\ReportExport;
use App\Domain\Finance\Reports\ReportCatalog;
use App\Domain\Finance\Reports\ReportWriter;
use App\Domain\Finance\Services\FinanceSettings;
use App\Domain\Finance\Services\FinanceSummary;
use App\Domain\Finance\Services\SalesMetrics;
use App\Domain\Finance\Support\Period;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Services\OrderPayments;
use App\Domain\Orders\Services\PlaceOrder;
use App\Domain\Payments\Services\RefundService;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\System\Services\SettingsRepository;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FinancePanel;
use App\Filament\Pages\FinanceSettingsPage;
use App\Filament\Pages\Reports;
use App\Filament\Resources\OperatingCosts\Pages\ManageOperatingCosts;
use App\Filament\Support\DashboardPreferences;
use App\Filament\Widgets\Dashboard\PeriodKpisWidget;
use App\Filament\Widgets\Dashboard\SalesSummaryWidget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\Feature\Catalog\CatalogBuilder;
use Tests\TestCase;

/**
 * Fase 11. Criterio de aceptación: las cifras del tablero cuadran con una consulta manual
 * sobre datos de prueba y las ventas fallidas (pendientes, vencidas, anuladas) no cuentan como ingreso.
 */
class FinanceTest extends TestCase
{
    use CatalogBuilder, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Mediodía en Chile del 15 de diciembre de 2026
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00', 'America/Santiago'));
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->assignRole('super-admin');
    }

    /** Pedido con una línea, insertado directo para controlar cada monto. */
    private function order(string $paymentStatus, ?string $paidAt, array $o = [], array $line = []): Order
    {
        $grand = $o['grand_total'] ?? 11900;
        $order = Order::query()->create([
            'email' => $o['email'] ?? 'ana@correo.cl', 'first_name' => 'Ana', 'last_name' => 'Pérez',
            'status' => $o['status'] ?? (in_array($paymentStatus, ['paid', 'partially_refunded'], true) ? 'processing' : ($paymentStatus === 'pending' ? 'pending' : 'cancelled')),
            'payment_status' => $paymentStatus, 'fulfillment_status' => $o['fulfillment_status'] ?? 'unfulfilled',
            'subtotal' => $grand + ($o['discount_total'] ?? 0) - ($o['shipping_total'] ?? 0), 'discount_total' => $o['discount_total'] ?? 0,
            'tax_total' => $o['tax_total'] ?? 1900, 'shipping_total' => $o['shipping_total'] ?? 0, 'grand_total' => $grand,
            'paid_total' => $paidAt ? $grand : 0, 'refunded_total' => $o['refunded_total'] ?? 0,
            'shipping_address' => ['region' => $o['region'] ?? 'Metropolitana de Santiago', 'region_code' => 'CL-RM'],
            'tracking_token_hash' => hash('sha256', Str::random(20)),
            'placed_at' => $o['placed_at'] ?? ($paidAt ? CarbonImmutable::parse($paidAt, 'America/Santiago')->utc() : now()),
            'paid_at' => $paidAt ? CarbonImmutable::parse($paidAt, 'America/Santiago')->utc() : null,
        ]);
        $order->items()->create([
            'product_name' => $line['name'] ?? 'Polera', 'sku' => $line['sku'] ?? 'POL-1', 'quantity' => $line['quantity'] ?? 1,
            'unit_price' => $grand, 'unit_cost' => array_key_exists('unit_cost', $line) ? $line['unit_cost'] : 5000,
            'discount_amount' => $o['discount_total'] ?? 0, 'tax_rate_bp' => 1900, 'tax_amount' => $o['tax_total'] ?? 1900,
            'line_total' => $grand + ($o['discount_total'] ?? 0) - ($o['shipping_total'] ?? 0),
        ]);
        if ($paidAt) {
            $order->payments()->create(['method_code' => $o['method'] ?? 'webpay_plus', 'amount' => $grand, 'status' => 'paid', 'confirmed_at' => $order->paid_at]);
        }

        return $order;
    }

    private function stock(Product $product, int $units): void
    {
        app(InventoryService::class)->move($product->variants()->first(), Warehouse::default(),
            MovementType::PurchaseIn, $units, 'Compra');
    }

    private function seedSales(): void
    {
        $this->order('paid', '2026-12-15 09:00');                                                     // hoy
        $this->order('partially_refunded', '2026-12-10 18:30', ['grand_total' => 23800, 'tax_total' => 3800, 'refunded_total' => 5950, 'email' => 'luis@correo.cl'], ['unit_cost' => null]);
        $this->order('refunded', '2026-12-05 10:00', ['refunded_total' => 11900, 'email' => 'eva@correo.cl'], ['unit_cost' => 4000]);
        $this->order('pending', null, ['grand_total' => 50000]);                                       // pendiente: no cuenta
        $this->order('expired', null, ['grand_total' => 70000]);                                       // vencido: no cuenta
        $this->order('cancelled', null, ['grand_total' => 80000]);                                     // anulado: no cuenta
        $this->order('paid', '2026-11-05 10:00', ['grand_total' => 9990, 'tax_total' => 1595]);       // fuera de los últimos 30 días
        // Pagado a las 23:30 del 15 de noviembre en Chile = 02:30 UTC del 16: cae el 15 en hora chilena
        $this->order('paid', '2026-11-15 23:30', ['grand_total' => 5000, 'tax_total' => 798, 'email' => 'eva@correo.cl']);
    }

    public function test_dashboard_figures_match_a_manual_query_and_exclude_failed_sales(): void
    {
        $this->seedSales();
        $period = Period::preset('last_30'); // 16-11 al 15-12 en hora de Chile
        $s = app(SalesMetrics::class)->summary($period);

        // Consulta manual, escrita aparte del servicio
        $manual = DB::selectOne("select count(*) as n, sum(grand_total) as gross, sum(refunded_total) as refunds, sum(tax_total) as tax
            from orders where payment_status in ('paid', 'partially_refunded', 'refunded') and paid_at >= ? and paid_at < ?",
            [CarbonImmutable::parse('2026-11-16 00:00', 'America/Santiago')->utc()->toDateTimeString(), CarbonImmutable::parse('2026-12-16 00:00', 'America/Santiago')->utc()->toDateTimeString()]);

        $this->assertSame((int) $manual->n, $s['orders']);
        $this->assertSame(3, $s['orders']);
        $this->assertSame((int) $manual->gross, $s['gross']);
        $this->assertSame(11900 + 23800 + 11900, $s['gross']);
        $this->assertSame((int) $manual->refunds, $s['refunds']);
        $this->assertSame(47600 - 17850, $s['revenue']);
        // IVA: 1900 + 3800 + 1900 menos lo reembolsado (950 de 5.950 y 1.900 de 11.900)
        $this->assertSame(7600 - 950 - 1900, $s['net_tax']);
        $this->assertSame(29750 - 4750, $s['net_revenue']);
        $this->assertSame((int) round(47600 / 3), $s['average_ticket']);
        // Costo: solo el pedido de hoy (el parcial no tiene costo, el reembolsado completo no suma)
        $this->assertSame(5000, $s['cogs']);
        $this->assertSame(1, $s['lines_without_cost']);

        // Los pendientes, vencidos y anulados nunca entran: 200.000 que no deben aparecer
        $this->assertSame(0, app(SalesMetrics::class)->summary(Period::between('2025-01-01', '2026-12-15'))['gross'] - (47600 + 9990 + 5000));

        // Clientes: ana y eva ya habían comprado antes del período (recurrentes); luis compra por primera vez (nuevo)
        $c = app(SalesMetrics::class)->customers($period);
        $this->assertSame(['buyers' => 3, 'new' => 1, 'returning' => 2], $c);
    }

    public function test_periods_use_chile_time_and_compare_with_the_previous_period(): void
    {
        $this->seedSales();
        $metrics = app(SalesMetrics::class);

        $today = Period::preset('today');
        $this->assertSame(11900, $metrics->summary($today)['revenue']);
        $this->assertSame(0, $metrics->summary($today->previous())['revenue']);
        $this->assertNull(SalesMetrics::change(11900, 0));
        $this->assertSame(50.0, SalesMetrics::change(150, 100));

        // El pedido de las 23:30 del 15-11 (hora de Chile) es del 15, no del 16
        $this->assertSame(5000, $metrics->summary(Period::between('2026-11-15', '2026-11-15'))['revenue']);
        $this->assertSame(0, $metrics->summary(Period::between('2026-11-16', '2026-11-16'))['revenue']);

        $series = $metrics->revenueSeries(Period::preset('last_7'));
        $this->assertCount(7, $series);
        $this->assertSame(11900, $series['2026-12-15']);
        $this->assertSame(23800 - 5950, $series['2026-12-10']);

        $year = Period::preset('this_year');
        $this->assertSame('month', $year->granularity());
        $this->assertSame('2025-01-01', $year->previous()->start->toDateString());

        $lastMonth = Period::preset('last_month');
        $this->assertSame(['from' => '2026-11-01', 'to' => '2026-11-30'], $lastMonth->toArray());
        $this->assertSame(['from' => '2026-10-01', 'to' => '2026-10-31'], $lastMonth->previous()->toArray());
    }

    public function test_finance_summary_subtracts_costs_commissions_and_operating_costs(): void
    {
        $this->seedSales();
        app(SettingsRepository::class)->putMany('finance', [
            'commissions' => ['webpay_plus' => ['rate_bp' => 295, 'fixed' => 0], 'bank_transfer' => ['rate_bp' => 0, 'fixed' => 0]],
            'packaging_per_order' => 500, 'configured_at' => now()->toIso8601String(),
        ]);
        $order = Order::query()->where('paid_at', '>=', now()->subHours(5))->first();
        $order->shipments()->create(['uuid' => (string) Str::uuid(), 'tracking_token_hash' => hash('sha256', 'x'), 'carrier_name' => 'Starken', 'status' => 'shipped', 'cost_amount' => 3000]);
        OperatingCost::query()->create(['category' => 'rent', 'description' => 'Arriendo', 'amount' => 10000, 'incurred_on' => '2026-12-01']);
        OperatingCost::query()->create(['category' => 'rent', 'description' => 'Arriendo de octubre', 'amount' => 99999, 'incurred_on' => '2026-10-01']);

        $f = app(FinanceSummary::class)->for(Period::preset('last_30'));

        $this->assertSame(25000, $f['net_revenue']);
        $this->assertSame(3000, $f['shipping_cost']);
        $this->assertSame(25000 - 5000 - 3000, $f['gross_margin']);
        // 2,95% de 47.600 cobrados por Webpay
        $this->assertSame(intdiv(47600 * 295 + 5000, 10000), $f['commissions']);
        // Embalaje: 2 pedidos no reembolsados por completo
        $this->assertSame(1000, $f['packaging']);
        $this->assertSame(10000, $f['operating_total']);
        $this->assertSame($f['gross_margin'] - $f['commissions'] - 1000 - 10000, $f['profit']);
    }

    public function test_real_checkout_payment_and_refund_flow_feeds_the_figures(): void
    {
        app(SettingsRepository::class)->putMany('payments', [
            'bank_transfer_enabled' => true, 'bank_name' => 'Banco', 'account_type' => 'Cuenta corriente', 'account_number' => '1',
            'account_holder' => 'Tienda', 'account_rut' => '76.123.456-0',
        ]);
        ShippingMethod::query()->updateOrCreate(['code' => 'retiro-prueba'], ['name' => 'Retiro en tienda', 'type' => 'pickup', 'amount' => 0, 'status' => 'active']);
        $product = $this->product('Taza', [['price' => 11900, 'cost' => 4000]]);
        $this->stock($product, 10);
        [$cart] = app(CartService::class)->create(null);
        app(CartService::class)->setQuantity($cart, $product->variants()->first()->sku, 2);
        $order = app(PlaceOrder::class)->handle($cart, [
            'email' => 'ana@correo.cl', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'phone' => '912345678',
            'shipping_method' => 'retiro-prueba', 'payment_method' => 'bank_transfer',
        ], null, 'clave');

        $period = Period::preset('today');
        $this->assertSame(0, app(SalesMetrics::class)->summary($period)['orders'], 'Un pedido sin pago no es venta');

        app(OrderPayments::class)->confirm($order, $order->grand_total, 'OP-1');
        app(RefundService::class)->refund($order->fresh(), 2000, 'Descuento por demora');

        $s = app(SalesMetrics::class)->summary($period);
        $this->assertSame(1, $s['orders']);
        $this->assertSame(23800, $s['gross']);
        $this->assertSame(21800, $s['revenue']);
        $this->assertSame(8000, $s['cogs']);
        $this->assertSame([['label' => 'Transferencia bancaria', 'code' => 'bank_transfer', 'orders' => 1, 'amount' => 23800]], app(SalesMetrics::class)->byPaymentMethod($period));
        $this->assertSame('Taza', app(SalesMetrics::class)->topProducts($period)[0]['name']);
    }

    public function test_reports_export_to_csv_excel_and_pdf_without_external_services(): void
    {
        $this->seedSales();
        Storage::fake('local');
        $this->actingAs($this->admin);

        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            Livewire::test(Reports::class)
                ->set('data.report', 'sales_by_period')->set('data.period', 'last_30')->set('data.format', $format)
                ->call('export')->assertHasNoErrors();
        }
        $exports = ReportExport::query()->orderBy('id')->get();
        $this->assertSame(['completed', 'completed', 'completed'], $exports->pluck('status')->all());
        $this->assertSame(30, $exports[0]->rows);

        // Excel: los totales cuadran con el tablero
        $reader = new XlsxReader;
        $reader->open(Storage::disk('local')->path($exports[0]->path));
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        $this->assertSame('Ventas por período', $rows[0][0]);
        $total = end($rows);
        $this->assertSame('Total', $total[0]);
        $this->assertEquals(app(SalesMetrics::class)->summary(Period::preset('last_30'))['revenue'], $total[5]);

        $csv = Storage::disk('local')->get($exports[1]->path);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Período;Pedidos;"Ventas brutas"', $csv);

        $pdf = Storage::disk('local')->get($exports[2]->path);
        $this->assertStringStartsWith('%PDF', $pdf);

        // Descarga solo para quien lo pidió
        Livewire::test(Reports::class)->call('download', $exports[0]->uuid)->assertFileDownloaded($exports[0]->fileName());
        $other = User::factory()->create(['status' => 'active']);
        $other->assignRole('finance');
        $this->actingAs($other);
        Livewire::test(Reports::class)->call('download', $exports[0]->uuid)->assertNotFound();
    }

    public function test_every_report_renders_with_data_and_with_an_empty_store(): void
    {
        $catalog = app(ReportCatalog::class);
        $writer = app(ReportWriter::class);
        $dir = sys_get_temp_dir().'/flux-informes-'.Str::random(6);
        mkdir($dir);

        foreach ([false, true] as $withData) {
            if ($withData) {
                $this->seedSales();
                OperatingCost::query()->create(['category' => 'software', 'description' => 'Hosting', 'amount' => 20000, 'incurred_on' => '2026-12-02']);
            }
            foreach (array_keys(ReportCatalog::REPORTS) as $report) {
                $period = ReportCatalog::REPORTS[$report]['period'] ? Period::preset('last_30') : null;
                $count = count($catalog->columns($report));
                foreach (iterator_to_array($catalog->rows($report, $period), false) as $row) {
                    $this->assertCount($count, $row, "Columnas de {$report}");
                }
                foreach (['csv', 'xlsx', 'pdf'] as $format) {
                    $writer->write($report, $period, $format, "{$dir}/{$report}.{$format}");
                    $this->assertFileExists("{$dir}/{$report}.{$format}");
                }
            }
        }

        $costs = iterator_to_array($catalog->rows('costs', Period::preset('last_30')), false);
        $this->assertContains(['2026-12-02', 'Software y suscripciones', 'Hosting', 20000], $costs);
        $vat = iterator_to_array($catalog->rows('vat', Period::preset('last_30')), false);
        $this->assertSame(['nov 2026', 'dic 2026'], array_column($vat, 0));
        $this->assertSame(4750, array_sum(array_column($vat, 3)));
    }

    public function test_dashboard_renders_widgets_and_saves_preferences_per_user(): void
    {
        $this->seedSales();
        $this->actingAs($this->admin);

        $this->get('/admin')->assertOk()->assertSee('Ingresos confirmados')->assertSee('Alertas')->assertSee('Productos más y menos vendidos');
        Livewire::test(SalesSummaryWidget::class)->assertSee('$11.900');
        Livewire::test(PeriodKpisWidget::class, ['pageFilters' => ['period' => 'last_30']])
            ->assertSee('$29.750')->assertSee('Margen comercial estimado');

        Livewire::test(Dashboard::class)
            ->callAction('customize', data: [
                'period' => 'this_month', 'kpis' => ['revenue', 'orders'],
                'widgets' => [['key' => 'sales_chart', 'visible' => true], ['key' => 'alerts', 'visible' => true], ['key' => 'activity', 'visible' => false]],
            ])->assertHasNoActionErrors();

        $this->assertSame(['sales_chart', 'alerts'], DashboardPreferences::widgets($this->admin));
        $this->assertSame(['revenue', 'orders'], DashboardPreferences::kpis($this->admin));
        $this->assertSame('this_month', DashboardPreferences::defaultPeriod($this->admin));
        $this->get('/admin')->assertOk()->assertDontSee('Actividad reciente');

        // Exportar el resumen deja registro en auditoría
        Livewire::test(Dashboard::class)->callAction('export')->assertFileDownloaded();
        $this->assertDatabaseHas('audit_logs', ['action' => 'Dashboard.exported']);
    }

    public function test_margins_and_finance_pages_are_hidden_without_finance_permission(): void
    {
        $this->seedSales();
        $sales = User::factory()->create(['status' => 'active']);
        $sales->assignRole('sales');
        $this->actingAs($sales);

        $this->get('/admin')->assertOk()->assertSee('Ingresos confirmados')->assertDontSee('Margen comercial estimado');
        $this->get(FinancePanel::getUrl())->assertForbidden();
        $this->get(Reports::getUrl())->assertForbidden();
        $this->get(FinanceSettingsPage::getUrl())->assertForbidden();
        $this->get('/admin/costos-operativos')->assertForbidden();

        $finance = User::factory()->create(['status' => 'active']);
        $finance->assignRole('finance');
        $this->actingAs($finance);
        $this->get(FinancePanel::getUrl())->assertOk()->assertSee('Utilidad comercial estimada');
        $this->get(Reports::getUrl())->assertOk();
        $this->get('/admin/costos-operativos')->assertOk();
    }

    public function test_finance_settings_and_operating_costs_are_saved_and_audited(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(FinanceSettingsPage::class)
            ->set('data.webpay_plus_percent', '2.95')->set('data.webpay_plus_fixed', 0)
            ->set('data.bank_transfer_percent', 0)->set('data.bank_transfer_fixed', 0)
            ->set('data.packaging_per_order', 450)
            ->call('save')->assertHasNoErrors();

        $this->assertSame(['rate_bp' => 295, 'fixed' => 0], app(FinanceSettings::class)->commissions()['webpay_plus']);
        $this->assertSame(450, app(FinanceSettings::class)->packagingPerOrder());

        Livewire::test(ManageOperatingCosts::class)
            ->callAction('create', data: ['category' => 'marketing', 'description' => 'Avisos en redes', 'amount' => 35000, 'incurred_on' => '2026-12-10'])
            ->assertHasNoActionErrors();
        $cost = OperatingCost::query()->firstOrFail();
        $this->assertSame($this->admin->id, $cost->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'OperatingCost.created', 'auditable_id' => $cost->id]);

        Livewire::test(ManageOperatingCosts::class)
            ->callAction('create', data: ['category' => 'marketing', 'description' => 'Negativo', 'amount' => -5, 'incurred_on' => '2026-12-10'])
            ->assertHasActionErrors(['amount']);
    }

    public function test_abandoned_carts_and_funnel_only_count_identifiable_data(): void
    {
        $product = $this->product('Polera', [['price' => 9990]]);
        $this->stock($product, 10);
        $sku = $product->variants()->first()->sku;
        $service = app(CartService::class);
        [$identified] = $service->create(null);
        $service->setQuantity($identified, $sku, 1);
        $identified->update(['email' => 'luis@correo.cl', 'last_activity_at' => now()->subHours(3)]);
        [$anonymous] = $service->create(null);
        $service->setQuantity($anonymous, $sku, 1);
        $anonymous->update(['last_activity_at' => now()->subHours(3)]);

        $this->assertSame(1, app(SalesMetrics::class)->abandonedCarts());
        $this->assertNull(app(SalesMetrics::class)->funnel(Period::preset('today')), 'Con menos de 20 carritos no se muestra');

        Cart::query()->insert(array_map(fn ($i) => ['uuid' => (string) Str::uuid(), 'token_hash' => hash('sha256', "c{$i}"), 'status' => 'active',
            'currency' => 'CLP', 'created_at' => now(), 'updated_at' => now()], range(1, 20)));
        $funnel = app(SalesMetrics::class)->funnel(Period::preset('today'));
        $this->assertSame([22, 1, 0, 0], array_column($funnel, 'count'));
    }
}

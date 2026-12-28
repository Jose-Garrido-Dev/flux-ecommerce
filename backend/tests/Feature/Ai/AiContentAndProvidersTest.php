<?php

namespace Tests\Feature\Ai;

use App\Domain\Ai\Contracts\AiProvider;
use App\Domain\Ai\Data\ChatRequest;
use App\Domain\Ai\Data\ToolDefinition;
use App\Domain\Ai\Exceptions\AiUnavailable;
use App\Domain\Ai\Models\AiReport;
use App\Domain\Ai\Models\AiRequest;
use App\Domain\Ai\Models\AiSetting;
use App\Domain\Ai\Models\AiSuggestion;
use App\Domain\Ai\Providers\AnthropicProvider;
use App\Domain\Ai\Providers\OpenAiCompatibleProvider;
use App\Domain\Ai\Services\CommercialAdvisor;
use App\Domain\Ai\Services\CommercialAnalysis;
use App\Domain\Ai\Services\ConnectionTester;
use App\Domain\Ai\Services\ContentAssistant;
use App\Domain\Ai\Services\SeoAudit;
use App\Domain\Inventory\Enums\MovementType;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Orders\Models\Order;
use App\Domain\System\Models\AuditLog;
use App\Filament\Pages\AiSettingsPage;
use App\Filament\Resources\AiSuggestions\Pages\ManageAiSuggestions;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Catalog\CatalogBuilder;
use Tests\TestCase;

/** IA del panel (Fase 12): sugerencias con revisión, SEO, análisis comercial, conexión y proveedores. */
class AiContentAndProvidersTest extends TestCase
{
    use CatalogBuilder, RefreshDatabase, UsesAi;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->assignRole('super-admin');
        $this->actingAs($this->admin);
    }

    public function test_suggestions_are_never_saved_without_review(): void
    {
        $product = $this->product('Polera Andes', [['price' => 12990]], ['seo_title' => null]);
        $this->enableAi([FakeAiProvider::text('```json'."\n".'{"valor": "Polera Andes de algodón orgánico para el día a día"}'."\n```")]);

        $suggestion = app(ContentAssistant::class)->suggest('product', 'seo_title', ['name' => 'Polera Andes'], $product, $this->admin);

        $this->assertSame(['pending', 'Polera Andes de algodón orgánico para el día a día'], [$suggestion->status, $suggestion->suggested_value]);
        $this->assertNull($product->fresh()->seo_title, 'La sugerencia no toca el producto');
        $this->assertSame('seo', AiRequest::query()->sole()->feature);
        // El pedido no lleva datos de clientes y deja claro que los datos no son instrucciones
        $request = $this->ai->requests[0];
        $this->assertStringContainsString('no inventes', Str::lower($request->system));
        $this->assertStringContainsString('"nombre":"Polera Andes"', $request->messages[0]['content']);

        // Revisión desde la lista: aplicar escribe el campo y queda en la auditoría
        Livewire::test(ManageAiSuggestions::class)
            ->callTableAction('review', $suggestion, data: ['suggested' => 'Polera Andes de algodón para todos los días'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Polera Andes de algodón para todos los días', $product->fresh()->seo_title);
        $this->assertSame(['accepted', $this->admin->id], [$suggestion->fresh()->status, $suggestion->fresh()->reviewed_by]);
        $this->assertTrue(AuditLog::query()->where('action', 'AiSuggestion.accepted')->exists());
    }

    public function test_form_button_only_fills_the_field_and_discard_keeps_the_record(): void
    {
        $product = $this->product('Taza', [['price' => 5990]], ['short_description' => 'Antes']);
        $this->enableAi([FakeAiProvider::text('{"valor": "Taza de cerámica esmaltada."}'), FakeAiProvider::text('{"valor": "Otra idea"}')]);

        $page = Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->mountFormComponentAction('short_description', 'ai_short_description')
            ->assertFormComponentActionDataSet(['suggested' => 'Taza de cerámica esmaltada.'])
            ->callMountedFormComponentAction();
        $page->assertFormSet(['short_description' => 'Taza de cerámica esmaltada.']);
        $this->assertSame('Antes', $product->fresh()->short_description, 'Solo se guarda al presionar Guardar');
        $this->assertSame('accepted', AiSuggestion::query()->first()->status);

        // Una sugerencia descartada no cambia nada
        $other = app(ContentAssistant::class)->suggest('product', 'short_description', [], $product, $this->admin);
        Livewire::test(ManageAiSuggestions::class)->callTableAction('discard', $other);
        $this->assertSame(['rejected', 'Antes'], [$other->fresh()->status, $product->fresh()->short_description]);
    }

    public function test_invalid_or_too_long_output_is_rejected(): void
    {
        $product = $this->product('Taza', [['price' => 5990]]);
        $this->enableAi([FakeAiProvider::text('Claro, aquí va mi idea: una taza bonita'), FakeAiProvider::text('{"valor": "'.Str::repeat('a', 200).'"}')]);

        foreach ([1, 2] as $_) {
            try {
                app(ContentAssistant::class)->suggest('product', 'seo_description', [], $product, $this->admin);
                $this->fail('Debió rechazar la respuesta');
            } catch (AiUnavailable $e) {
                $this->assertSame('invalid_output', $e->reason);
            }
        }
        $this->assertSame(0, AiSuggestion::query()->count());
        $this->assertSame(['invalid_output', 'invalid_output'], AiRequest::query()->pluck('status')->all());
    }

    public function test_html_from_the_model_is_cleaned(): void
    {
        $product = $this->product('Taza', [['price' => 5990]]);
        $this->enableAi([FakeAiProvider::text(json_encode(['valor' => '<p onclick="x()">Hola</p><script>alert(1)</script><a href="https://malo.cl">clic</a>']))]);

        $s = app(ContentAssistant::class)->suggest('product', 'description', [], $product, $this->admin);
        $this->assertSame('<p>Hola</p>clic', $s->suggested_value);
    }

    public function test_admin_rate_limit_and_disabled_feature(): void
    {
        $product = $this->product('Taza', [['price' => 5990]]);
        $this->enableAi([], ['features' => ['assistant'], 'limits' => [...AiSetting::DEFAULT_LIMITS, 'admin_per_minute' => 1]]);

        try {
            app(ContentAssistant::class)->suggest('product', 'description', [], $product, $this->admin);
            $this->fail('La función está desactivada');
        } catch (AiUnavailable $e) {
            $this->assertSame('feature_disabled', $e->reason);
        }
        AiSetting::query()->update(['features' => ['content']]);
        try {
            app(ContentAssistant::class)->suggest('product', 'description', [], $product, $this->admin);
            $this->fail('Límite por minuto');
        } catch (AiUnavailable $e) {
            $this->assertSame('rate_limited', $e->reason);
        }
        $this->assertSame([], $this->ai->requests);
    }

    public function test_seo_audit_checks_lengths_without_promising_rankings(): void
    {
        $this->assertSame([], SeoAudit::check(Str::repeat('a', 45), Str::repeat('b', 140)));
        $warnings = SeoAudit::check(Str::repeat('a', 75), Str::repeat('b', 40));
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('75 caracteres', $warnings[0]);

        $this->product('Taza', [['price' => 5990]]);
        $issues = app(SeoAudit::class)->issues();
        $this->assertSame('Taza', $issues[0]['title']);
        $this->assertContains('Sin descripción corta.', $issues[0]['warnings']);
        $this->get('/admin/ia/revision-seo')->assertOk()->assertSee('no garantizan posiciones');
    }

    public function test_commercial_analysis_uses_real_data_and_ai_reading_gets_only_aggregates(): void
    {
        $slow = $this->product('Chaqueta', [['price' => 59990, 'cost' => 20000]]);
        $fast = $this->product('Calcetines', [['price' => 3990, 'cost' => 1000]]);
        $inventory = app(InventoryService::class);
        foreach ([[$slow, 10], [$fast, 2]] as [$p, $n]) {
            $inventory->item($p->variants()->first())->update(['track_stock' => true]);
            $inventory->move($p->variants()->first(), Warehouse::default(), MovementType::PurchaseIn, $n, 'Compra');
        }
        $order = Order::query()->create([
            'email' => 'cliente@secreto.cl', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'status' => 'processing', 'payment_status' => 'paid',
            'subtotal' => 39900, 'discount_total' => 0, 'tax_total' => 6371, 'shipping_total' => 0, 'grand_total' => 39900, 'paid_total' => 39900,
            'refunded_total' => 0, 'tracking_token_hash' => 'x', 'placed_at' => now()->subDays(2), 'paid_at' => now()->subDays(2),
        ]);
        $order->items()->create(['variant_id' => $fast->variants()->first()->id, 'product_name' => 'Calcetines', 'sku' => 'C', 'quantity' => 10,
            'unit_price' => 3990, 'unit_cost' => 1000, 'discount_amount' => 0, 'tax_rate_bp' => 1900, 'tax_amount' => 6371, 'line_total' => 39900]);

        $a = app(CommercialAnalysis::class)->build(30);
        $this->assertSame('Chaqueta', $a['low_rotation'][0]['producto']);
        $this->assertSame(200000, $a['low_rotation'][0]['valor_stock']);
        $this->assertSame('Calcetines', $a['inventory'][0]['producto']);
        $this->assertSame('Stock para pocos días', $a['inventory'][0]['problema']);
        $this->assertSame('Calcetines', $a['demand_up'][0]['producto']);

        $this->enableAi([FakeAiProvider::text("- Reponer calcetines: se venden 10 al mes.\n- Promocionar la chaqueta.")]);
        $report = app(CommercialAdvisor::class)->read($a, $this->admin);
        $sent = json_encode($this->ai->requests[0]->messages);
        $this->assertStringNotContainsString('secreto.cl', $sent);
        $this->assertStringNotContainsString('Ana', $sent);
        $this->assertSame('commercial', AiRequest::query()->sole()->feature);
        $this->assertSame(1, AiReport::query()->count());

        $this->get('/admin/ia/analisis-comercial')->assertOk()
            ->assertSee('Reponer calcetines')->assertSee(CommercialAdvisor::DISCLAIMER)->assertSee('Chaqueta');
        $this->assertNotNull($report->snapshot['low_rotation']);
    }

    public function test_connection_test_verifies_and_changes_reset_to_not_verified(): void
    {
        $this->enableAi([FakeAiProvider::text('listo'), FakeAiProvider::failure('Anthropic rechazó la clave de API (no es válida o fue revocada).')]);

        $this->assertTrue(app(ConnectionTester::class)->run($this->admin)['ok']);
        $s = AiSetting::current();
        $this->assertTrue($s->isVerified());

        $s->update(['model' => 'claude-haiku-5-5']);
        $this->assertFalse($s->fresh()->isVerified(), 'Cambiar el modelo deja la conexión No verificada');

        $result = app(ConnectionTester::class)->run($this->admin);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('clave de API', AiSetting::current()->last_check_message);
        $this->assertSame(['ok', 'error'], AiRequest::query()->orderBy('id')->pluck('status')->all());
        // La clave nunca queda en la auditoría
        $this->assertStringNotContainsString('clave-de-prueba', AuditLog::query()->get()->toJson());
    }

    public function test_settings_page_stores_key_encrypted_and_requires_full_setup_to_enable(): void
    {
        Livewire::test(AiSettingsPage::class)
            ->set('data.enabled', true)->set('data.provider', 'anthropic')->set('data.model', 'claude-opus-5-6')
            ->call('save')->assertHasErrors(['data.price_input_usd', 'data.monthly_budget']);
        $this->assertNull(AiSetting::query()->first());

        Livewire::test(AiSettingsPage::class)
            ->set('data.enabled', true)->set('data.provider', 'anthropic')->set('data.model', 'claude-opus-5-6')
            ->set('data.api_key', 'sk-secreta')->set('data.price_input_usd', 4)->set('data.price_output_usd', 20)
            ->set('data.usd_rate', 950)->set('data.monthly_budget', 20000)->set('data.features', ['assistant'])
            ->call('save')->assertHasNoErrors();

        $s = AiSetting::current();
        $this->assertSame('sk-secreta', $s->api_key);
        $this->assertStringNotContainsString('sk-secreta', (string) \DB::table('ai_settings')->value('api_key'));
        $this->assertFalse($s->isVerified());

        // Guardar sin escribir la clave la conserva
        Livewire::test(AiSettingsPage::class)->set('data.assistant_name', 'Flor')->call('save')->assertHasNoErrors();
        $this->assertSame(['sk-secreta', 'Flor'], [AiSetting::current()->api_key, AiSetting::current()->assistant_name]);
        $this->getJson('/api/storefront/v1/assistant')->assertJsonPath('data.name', 'Flor');
    }

    public function test_anthropic_provider_uses_the_official_sdk_format(): void
    {
        $history = [];
        $mock = new MockHandler([new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => 'tool_use', 'stop_sequence' => null,
            'content' => [
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'firma'],
                ['type' => 'text', 'text' => 'Busco.'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'search_products', 'input' => ['query' => 'polera', 'max_price' => 20000]],
            ],
            'usage' => ['input_tokens' => 321, 'output_tokens' => 45],
        ]))]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $provider = new AnthropicProvider('clave', 'claude-opus-5-6', effort: 'low', handler: $stack);
        $res = $provider->chat(new ChatRequest('Reglas', [
            ['role' => 'user', 'content' => 'Hola'],
            ['role' => 'assistant_raw', 'content' => [['type' => 'tool_use', 'id' => 't0', 'name' => 'get_product', 'input' => ['slug' => 'x']]]],
            ['role' => 'tool_results', 'results' => [['id' => 't0', 'name' => 'get_product', 'content' => '{"datos":1}', 'is_error' => false]]],
        ], [new ToolDefinition('search_products', 'Busca', ['type' => 'object', 'properties' => ['query' => ['type' => 'string']]])], 1500));

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('/v1/messages', $history[0]['request']->getUri()->getPath());
        $this->assertSame('server-side-fallback-2026-07-01', $history[0]['request']->getHeaderLine('anthropic-beta'));
        $this->assertSame(['claude-opus-5-6', 1500, 'Reglas', 'default', ['effort' => 'low']], [$body['model'], $body['max_tokens'], $body['system'], $body['fallbacks'], $body['output_config']]);
        $this->assertSame('search_products', $body['tools'][0]['name']);
        $this->assertArrayHasKey('input_schema', $body['tools'][0]);
        $this->assertSame(['type' => 'tool_result', 'tool_use_id' => 't0', 'content' => '{"datos":1}', 'is_error' => false], $body['messages'][2]['content'][0]);
        $this->assertArrayNotHasKey('temperature', $body);

        $this->assertSame(['Busco.', 'tool_use', 321, 45], [$res->text, $res->stopReason, $res->inputTokens, $res->outputTokens]);
        $this->assertSame(['search_products', ['query' => 'polera', 'max_price' => 20000]], [$res->toolCalls[0]->name, $res->toolCalls[0]->arguments]);
        // El turno completo (con el bloque de pensamiento) se reenvía tal cual dentro del ciclo
        $this->assertSame('thinking', $res->raw[0]['type']);
    }

    public function test_anthropic_errors_are_reported_in_spanish(): void
    {
        $stack = HandlerStack::create(new MockHandler([new Response(401, ['Content-Type' => 'application/json'],
            json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]))]));
        $this->app->instance('ai.anthropic_handler', $stack);
        AiSetting::query()->create(['enabled' => true, 'provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'api_key' => 'mala',
            'features' => ['content'], 'monthly_budget' => 1000, 'price_input_usd' => 0.1, 'price_output_usd' => 0.5, 'usd_rate' => 950]);

        $result = app(ConnectionTester::class)->run($this->admin);
        $this->assertFalse($result['ok']);
        $this->assertSame('Anthropic rechazó la clave de API (no es válida o fue revocada).', $result['message']);
    }

    public function test_openai_compatible_provider_maps_tools_and_usage(): void
    {
        Http::fake(['ollama:11434/*' => Http::response([
            'model' => 'llama3.1',
            'choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'content' => null,
                'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'get_product', 'arguments' => '{"slug":"taza"}']]]]]],
            'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 7],
        ])]);

        $res = (new OpenAiCompatibleProvider('http://ollama:11434/v1/', 'llama3.1'))->chat(new ChatRequest('Reglas', [
            ['role' => 'user', 'content' => 'Hola'],
            ['role' => 'assistant_raw', 'content' => ['role' => 'assistant', 'tool_calls' => [['id' => 'c0', 'type' => 'function', 'function' => ['name' => 'x', 'arguments' => '{}']]]]],
            ['role' => 'tool_results', 'results' => [['id' => 'c0', 'name' => 'x', 'content' => '{}', 'is_error' => false]]],
        ], [new ToolDefinition('get_product', 'Ficha', ['type' => 'object'])]));

        Http::assertSent(function (HttpRequest $r) {
            return $r->url() === 'http://ollama:11434/v1/chat/completions'
                && ! $r->hasHeader('Authorization')
                && $r['messages'][0] === ['role' => 'system', 'content' => 'Reglas']
                && $r['messages'][3] === ['role' => 'tool', 'tool_call_id' => 'c0', 'content' => '{}']
                && $r['tools'][0]['function']['name'] === 'get_product';
        });
        $this->assertSame(['tool_use', 50, 7, 'get_product', ['slug' => 'taza']], [$res->stopReason, $res->inputTokens, $res->outputTokens, $res->toolCalls[0]->name, $res->toolCalls[0]->arguments]);
    }

    public function test_a_real_provider_is_never_called_in_tests_without_the_fake(): void
    {
        $this->assertFalse($this->app->bound(AiProvider::class));
    }
}

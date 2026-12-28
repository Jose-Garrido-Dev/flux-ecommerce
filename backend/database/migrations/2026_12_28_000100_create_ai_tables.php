<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 12 — IA: configuración, historial de solicitudes (sin datos personales), conversaciones del asistente
 * de compradores, sugerencias que esperan revisión humana y lecturas del análisis comercial.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Una sola fila. La clave del proveedor se guarda cifrada con APP_KEY.
        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('provider', 30)->nullable()->comment('anthropic, openai_compatible');
            $table->string('model', 120)->nullable();
            $table->string('base_url')->nullable();
            $table->text('api_key')->nullable();
            $table->string('effort', 10)->nullable();
            $table->json('features')->nullable();
            $table->json('tools')->nullable()->comment('Herramientas del asistente habilitadas');
            $table->unsignedBigInteger('monthly_budget')->default(0)->comment('CLP');
            $table->decimal('price_input_usd', 10, 4)->nullable()->comment('USD por millón de tokens de entrada');
            $table->decimal('price_output_usd', 10, 4)->nullable()->comment('USD por millón de tokens de salida');
            $table->unsignedInteger('usd_rate')->nullable()->comment('CLP por dólar');
            $table->json('limits')->nullable();
            $table->string('assistant_name', 60)->nullable();
            $table->string('welcome_message', 300)->nullable();
            $table->text('instructions')->nullable();
            $table->string('language', 10)->default('es-CL');
            $table->json('knowledge')->nullable()->comment('Guía de tallas, políticas y preguntas frecuentes');
            $table->unsignedSmallInteger('retention_days')->default(90);
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_fingerprint', 64)->nullable();
            $table->timestamp('last_check_at')->nullable();
            $table->string('last_check_message', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_requests', function (Blueprint $table) {
            $table->id();
            $table->string('feature', 40)->index();
            $table->string('actor_type', 20)->comment('user, customer, visitor, system');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('provider', 30)->nullable();
            $table->string('model', 120)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_estimate', 12, 4)->default(0)->comment('CLP');
            $table->string('status', 20)->index()->comment('ok, error, blocked, invalid_output');
            $table->string('error', 500)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedInteger('tool_calls')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('token_hash', 64)->unique();
            $table->string('channel', 20)->default('storefront');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_hash', 64)->nullable();
            $table->unsignedInteger('message_count')->default(0);
            $table->timestamp('handoff_requested_at')->nullable();
            $table->timestamp('last_activity_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->string('role', 12)->comment('user, assistant');
            $table->text('content');
            $table->json('tool_calls')->nullable()->comment('Nombre y resultado resumido de cada herramienta');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('ai_suggestions', function (Blueprint $table) {
            $table->id();
            $table->string('target_type', 40)->comment('product, category, blog_post');
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('field', 40);
            $table->string('kind', 40);
            $table->text('current_value')->nullable();
            $table->text('suggested_value');
            $table->string('status', 12)->default('pending')->index()->comment('pending, accepted, rejected');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('ai_request_id')->nullable()->constrained('ai_requests')->nullOnDelete();
            $table->timestamps();
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('ai_reports', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->default('commercial');
            $table->date('period_start');
            $table->date('period_end');
            $table->json('snapshot')->comment('Cifras agregadas enviadas a la IA');
            $table->text('content');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ai_request_id')->nullable()->constrained('ai_requests')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_reports');
        Schema::dropIfExists('ai_suggestions');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('ai_requests');
        Schema::dropIfExists('ai_settings');
    }
};

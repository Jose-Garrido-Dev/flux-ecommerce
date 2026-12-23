<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 11: finanzas, tablero e informes.
 * - operating_costs: otros costos del negocio (arriendo, publicidad, software…), en pesos sin IVA.
 * - admin_preferences: preferencias por usuario del panel (widgets del tablero, período guardado).
 * - report_exports: informes exportados en segundo plano (CSV, Excel o PDF) y su archivo en disco local.
 * - tax_documents: interfaz futura para documentos tributarios (SII). No hay emisor: no se emiten documentos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operating_costs', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30)->comment('packaging, marketing, rent, salaries, software, services, other');
            $table->string('description', 150);
            $table->unsignedBigInteger('amount')->comment('CLP sin IVA');
            $table->date('incurred_on')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('admin_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'key']);
        });

        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('report', 40);
            $table->string('format', 5)->comment('csv, xlsx, pdf');
            $table->json('params')->nullable();
            $table->string('status', 16)->default('queued')->comment('queued, processing, completed, failed');
            $table->unsignedInteger('rows')->nullable();
            $table->string('path')->nullable()->comment('Disco local, carpeta privada');
            $table->string('error', 500)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('tax_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('provider', 40);
            $table->string('type', 20)->comment('boleta, factura, nota_credito');
            $table->string('folio', 30)->nullable();
            $table->string('status', 20)->default('pending');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        // Las cifras del tablero se agrupan por fecha de pago confirmado
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['payment_status', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_status', 'paid_at']);
        });
        Schema::dropIfExists('tax_documents');
        Schema::dropIfExists('report_exports');
        Schema::dropIfExists('admin_preferences');
        Schema::dropIfExists('operating_costs');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pedidos de Viagem. Todas as datas são guardadas em UTC, em DATETIME (sem conversão de fuso pelo MySQL).
     */
    public function up(): void
    {
        Schema::create('travel_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('Identificador público do Pedido de Viagem');

            // Cópia do Solicitante no momento da criação.
            $table->string('requester_id')->comment('Claim sub do Solicitante no Keycloak');
            $table->string('requester_name');
            $table->string('requester_email');

            $table->unsignedInteger('destination_id')->comment('Código IBGE do Destino');
            $table->foreign('destination_id')->references('id')->on('destinations')->restrictOnDelete();

            $table->dateTime('departure_at')->comment('Ida, em UTC');
            $table->dateTime('return_at')->nullable()->comment('Volta, em UTC; nula no pedido só de ida');
            $table->string('status', 20);

            // Decisão: nulas enquanto o pedido está Solicitado.
            $table->string('decided_by_id')->nullable()->comment('Claim sub do Administrador que decidiu');
            $table->string('decided_by_name')->nullable();
            $table->dateTime('decided_at')->nullable()->comment('Em UTC');

            $table->dateTimes();

            $table->index(['requester_id', 'created_at']);
            $table->index('status');
            $table->index('departure_at');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_orders');
    }
};

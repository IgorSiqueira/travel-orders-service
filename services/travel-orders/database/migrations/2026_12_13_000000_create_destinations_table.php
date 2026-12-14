<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogo de Destinos: os municípios do IBGE, identificados pelo código IBGE.
     */
    public function up(): void
    {
        Schema::create('destinations', function (Blueprint $table) {
            // Comparação de texto insensível a acento e maiúscula, para a busca por nome.
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->unsignedInteger('id')->primary()->comment('Código IBGE do município');
            $table->string('name', 100);
            $table->char('state', 2)->comment('UF');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destinations');
    }
};

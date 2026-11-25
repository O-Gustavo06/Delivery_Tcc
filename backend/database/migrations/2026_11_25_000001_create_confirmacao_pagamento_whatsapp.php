<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedido', function (Blueprint $table) {
            $table->dateTime('dt_consentimento_whatsapp')->nullable();
        });

        Schema::table('whatsapp_mensagem', function (Blueprint $table) {
            $table->bigInteger('id_pedido')->nullable();
            $table->foreign('id_pedido')->references('id_pedido')->on('pedido')->nullOnDelete();
            $table->index('id_pedido');
        });

        Schema::create('confirmacao_pagamento_whatsapp', function (Blueprint $table) {
            $table->id('id_confirmacao_pagamento_whatsapp');
            $table->bigInteger('id_pedido')->nullable();
            $table->string('status', 20)->default('AGENDADA');
            $table->unsignedInteger('tentativas')->default(0);
            $table->string('ds_resultado', 255)->nullable();
            $table->dateTime('dt_enviado')->nullable();
            $table->dateTime('dt_cadastro')->useCurrent();
            $table->dateTime('dt_atualizacao')->nullable();

            $table->foreign('id_pedido')->references('id_pedido')->on('pedido')->nullOnDelete();
            $table->unique('id_pedido');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('confirmacao_pagamento_whatsapp');
        Schema::table('whatsapp_mensagem', function (Blueprint $table) {
            $table->dropForeign(['id_pedido']);
            $table->dropIndex(['id_pedido']);
            $table->dropColumn('id_pedido');
        });
        Schema::table('pedido', function (Blueprint $table) {
            $table->dropColumn('dt_consentimento_whatsapp');
        });
    }
};

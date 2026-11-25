<?php

namespace Tests\Feature;

use App\Jobs\EnviarConfirmacaoPagamentoWhatsapp;
use App\Models\ConfirmacaoPagamentoWhatsapp;
use App\Services\WhatsApp\WhatsAppService;
use App\Services\PromocaoService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ConfirmacaoPagamentoWhatsappTest extends TestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('queue.connections.database.connection', null);
        $app['config']->set('services.asaas.webhook_token', 'token-teste');
        $app['config']->set('services.evolution.base_url', 'https://evolution.test');
        $app['config']->set('services.evolution.api_key', 'token-teste');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('usuario', function (Blueprint $table) {
            $table->id('id_usuario');
            $table->string('nm_usuario');
            $table->string('email')->nullable();
            $table->string('senha_hash')->nullable();
            $table->string('perfil')->nullable();
            $table->boolean('fl_ativo')->default(true);
        });
        Schema::create('cliente', function (Blueprint $table) {
            $table->id('id_cliente');
            $table->unsignedBigInteger('id_usuario');
            $table->string('telefone_normalizado')->nullable();
            $table->unsignedBigInteger('id_cliente_principal')->nullable();
            $table->dateTime('dt_cadastro')->nullable();
        });
        Schema::create('empresa', function (Blueprint $table) {
            $table->id('id_empresa');
            $table->string('nm_empresa');
            $table->boolean('fl_aberto')->default(true);
        });
        Schema::create('pedido', function (Blueprint $table) {
            $table->id('id_pedido');
            $table->unsignedBigInteger('id_empresa');
            $table->unsignedBigInteger('id_cliente');
            $table->string('telefone_contato')->nullable();
            $table->string('canal_origem');
            $table->string('status');
            $table->unsignedInteger('nr_pedido_delivery')->nullable();
            $table->string('codigo_qr')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->string('tipo_pedido')->nullable();
            $table->decimal('vl_total', 10, 2)->nullable();
            $table->decimal('vl_taxa_entrega', 10, 2)->nullable();
            $table->string('ds_observacao')->nullable();
            $table->string('ds_nota_pedido')->nullable();
            $table->dateTime('dt_pedido')->nullable();
            $table->dateTime('dt_atualizacao')->nullable();
        });
        Schema::create('produto', function (Blueprint $table) {
            $table->id('id_produto');
            $table->unsignedBigInteger('id_empresa');
            $table->boolean('fl_ativo')->default(true);
        });
        Schema::create('item_pedido', function (Blueprint $table) {
            $table->id('id_item_pedido');
            $table->unsignedBigInteger('id_pedido');
            $table->unsignedBigInteger('id_produto');
            $table->integer('nr_quantidade');
            $table->decimal('vl_preco_unitario', 10, 2);
            $table->decimal('vl_subtotal', 10, 2);
            $table->dateTime('dt_cadastro')->nullable();
        });
        Schema::create('pagamento', function (Blueprint $table) {
            $table->id('id_pagamento');
            $table->unsignedBigInteger('id_pedido');
            $table->string('forma');
            $table->string('status');
            $table->decimal('vl_final', 10, 2);
            $table->decimal('vl_total', 10, 2)->nullable();
            $table->decimal('vl_desconto', 10, 2)->nullable();
            $table->decimal('troco_para', 10, 2)->nullable();
            $table->dateTime('dt_cadastro')->nullable();
            $table->dateTime('dt_atualizacao')->nullable();
        });
        Schema::create('transacao_pagamento', function (Blueprint $table) {
            $table->id('id_transacao');
            $table->unsignedBigInteger('id_pagamento');
            $table->string('provedor');
            $table->string('nsu');
            $table->string('status');
            $table->text('payload_json')->nullable();
            $table->dateTime('dt_cadastro')->nullable();
        });
        Schema::create('whatsapp_instancia', function (Blueprint $table) {
            $table->id('id_whatsapp_instancia');
            $table->unsignedBigInteger('id_empresa');
            $table->string('nm_instancia');
            $table->string('status_conexao');
        });
        Schema::create('whatsapp_mensagem', function (Blueprint $table) {
            $table->id('id_whatsapp_mensagem');
            $table->unsignedBigInteger('id_whatsapp_instancia');
            $table->unsignedBigInteger('id_cliente')->nullable();
            $table->unsignedBigInteger('id_pos_venda')->nullable();
            $table->string('direcao');
            $table->string('telefone');
            $table->text('conteudo')->nullable();
            $table->string('tipo');
            $table->string('id_externo')->nullable();
            $table->string('status_envio')->nullable();
            $table->dateTime('dt_mensagem');
            $table->dateTime('dt_cadastro')->nullable();
        });
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        (require database_path('migrations/2026_11_25_000001_create_confirmacao_pagamento_whatsapp.php'))->up();

        DB::table('usuario')->insert(['id_usuario' => 1, 'nm_usuario' => 'Cliente Teste']);
        DB::table('cliente')->insert(['id_cliente' => 1, 'id_usuario' => 1]);
        DB::table('empresa')->insert(['id_empresa' => 1, 'nm_empresa' => 'Restaurante']);
        DB::table('pedido')->insert([
            'id_pedido' => 1,
            'id_empresa' => 1,
            'id_cliente' => 1,
            'telefone_contato' => '11999999999',
            'canal_origem' => 'ONLINE',
            'status' => 'PENDENTE',
            'nr_pedido_delivery' => 7,
            'dt_consentimento_whatsapp' => now(),
        ]);
        DB::table('pagamento')->insert([
            'id_pagamento' => 1, 'id_pedido' => 1, 'forma' => 'PIX',
            'status' => 'PENDENTE', 'vl_final' => 28,
        ]);
        DB::table('transacao_pagamento')->insert([
            'id_transacao' => 1, 'id_pagamento' => 1, 'provedor' => 'ASAAS',
            'nsu' => 'pay-teste', 'status' => 'PENDENTE',
        ]);
        DB::table('whatsapp_instancia')->insert([
            'id_whatsapp_instancia' => 1, 'id_empresa' => 1,
            'nm_instancia' => 'teste', 'status_conexao' => 'open',
        ]);
        Http::preventStrayRequests();
    }

    private function webhook(string $event = 'PAYMENT_CONFIRMED', string $token = 'token-teste'): void
    {
        $this->postJson('/api/asaas/webhook', [
            'event' => $event,
            'payment' => ['id' => 'pay-teste'],
        ], ['asaas-access-token' => $token])->assertOk();
    }

    public function test_apenas_confirmacao_autenticada_com_consentimento_enfileira_uma_vez(): void
    {
        $this->postJson('/api/asaas/webhook', [
            'event' => 'PAYMENT_CONFIRMED',
            'payment' => ['id' => 'pay-teste'],
        ], ['asaas-access-token' => 'incorreto'])->assertUnauthorized();
        $this->webhook('PAYMENT_OVERDUE');
        $this->assertSame(0, DB::table('jobs')->count());

        DB::table('pagamento')->where('id_pagamento', 1)->update(['status' => 'PENDENTE']);
        DB::table('pedido')->where('id_pedido', 1)->update(['dt_consentimento_whatsapp' => null]);
        $this->webhook();
        $this->assertSame(0, DB::table('jobs')->count());

        DB::table('pedido')->where('id_pedido', 1)->update(['dt_consentimento_whatsapp' => now()]);
        $this->webhook();
        $this->webhook('PAYMENT_RECEIVED');
        $this->assertSame(1, DB::table('jobs')->where('queue', 'whatsapp')->count());
        $this->assertSame(1, ConfirmacaoPagamentoWhatsapp::count());
    }

    public function test_envio_confirmado_registra_historico_e_nao_repete(): void
    {
        Http::fake(['evolution.test/*' => Http::response(['key' => ['id' => 'msg-teste']], 201)]);
        $this->webhook();
        $confirmacao = ConfirmacaoPagamentoWhatsapp::firstOrFail();
        $job = new EnviarConfirmacaoPagamentoWhatsapp($confirmacao->id_confirmacao_pagamento_whatsapp);
        $job->handle(app(WhatsAppService::class));
        $job->handle(app(WhatsAppService::class));

        $this->assertSame('ENVIADA', $confirmacao->fresh()->status);
        $this->assertDatabaseHas('whatsapp_mensagem', [
            'id_pedido' => 1,
            'id_externo' => 'msg-teste',
            'status_envio' => 'ENVIADO',
        ]);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request['text'], 'Cliente Teste')
            && str_contains($request['text'], '#7')
            && str_contains($request['text'], 'R$ 28,00 via Pix')
            && str_contains($request['text'], 'Pagamento aprovado'));
    }

    public function test_resposta_incerta_nao_e_reenviada_automaticamente(): void
    {
        Http::fake(['evolution.test/*' => Http::response([], 503)]);
        $this->webhook();
        $confirmacao = ConfirmacaoPagamentoWhatsapp::firstOrFail();
        $job = new EnviarConfirmacaoPagamentoWhatsapp($confirmacao->id_confirmacao_pagamento_whatsapp);
        $job->handle(app(WhatsAppService::class));
        $job->handle(app(WhatsAppService::class));

        $this->assertSame('INCERTO', $confirmacao->fresh()->status);
        $this->assertSame(0, DB::table('whatsapp_mensagem')->count());
        Http::assertSentCount(1);
    }

    public function test_instancia_desconectada_permite_nova_tentativa_segura(): void
    {
        Http::fake(['evolution.test/*' => Http::response(['key' => ['id' => 'msg-teste']], 201)]);
        $this->webhook();
        DB::table('whatsapp_instancia')->where('id_whatsapp_instancia', 1)->update(['status_conexao' => 'close']);
        $confirmacao = ConfirmacaoPagamentoWhatsapp::firstOrFail();
        $job = new EnviarConfirmacaoPagamentoWhatsapp($confirmacao->id_confirmacao_pagamento_whatsapp);
        try {
            $job->handle(app(WhatsAppService::class));
            $this->fail('A indisponibilidade deveria acionar nova tentativa.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('indisponível', $exception->getMessage());
        }
        $this->assertSame('AGENDADA', $confirmacao->fresh()->status);
        $this->assertSame(1, $confirmacao->fresh()->tentativas);
        Http::assertNothingSent();
        DB::table('whatsapp_instancia')->where('id_whatsapp_instancia', 1)->update(['status_conexao' => 'open']);
        $job->handle(app(WhatsAppService::class));
        $this->assertSame('ENVIADA', $confirmacao->fresh()->status);
        $this->assertSame(2, $confirmacao->fresh()->tentativas);
        Http::assertSentCount(1);
    }

    public function test_resposta_sem_identificador_e_tratada_como_incerta(): void
    {
        Http::fake(['evolution.test/*' => Http::response([], 200)]);
        $this->webhook();
        $confirmacao = ConfirmacaoPagamentoWhatsapp::firstOrFail();
        $job = new EnviarConfirmacaoPagamentoWhatsapp($confirmacao->id_confirmacao_pagamento_whatsapp);
        $job->handle(app(WhatsAppService::class));
        $job->handle(app(WhatsAppService::class));

        $this->assertSame('INCERTO', $confirmacao->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_pagamento_estornado_antes_do_envio_nao_gera_mensagem(): void
    {
        $this->webhook();
        $this->webhook('PAYMENT_REFUNDED');
        $confirmacao = ConfirmacaoPagamentoWhatsapp::firstOrFail();
        (new EnviarConfirmacaoPagamentoWhatsapp($confirmacao->id_confirmacao_pagamento_whatsapp))
            ->handle(app(WhatsAppService::class));

        $this->assertSame('CANCELADA', $confirmacao->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_consentimento_e_persistido_somente_quando_cliente_aceita(): void
    {
        config(['services.asaas.api_key' => null]);
        DB::table('produto')->insert(['id_produto' => 1, 'id_empresa' => 1, 'fl_ativo' => true]);
        $this->mock(PromocaoService::class, function ($mock) {
            $mock->shouldReceive('calcular')->twice()->andReturn([
                'original_subtotal' => 25, 'subtotal' => 25, 'discount' => 0,
                'order_items' => [['id_produto' => 1, 'qty' => 1, 'unit_price' => 25, 'subtotal' => 25]],
            ]);
            $mock->shouldReceive('registrarUtilizacoes')->twice();
        });
        $payload = [
            'nome' => 'Cliente Teste', 'telefone' => '11999999999', 'tipo_entrega' => 'retirada',
            'payment_method' => 'pix', 'cpf_cnpj' => '12345678909',
            'items' => [['id_produto' => 1, 'qty' => 1]],
        ];

        $semConsentimento = $this->postJson('/api/pedir', $payload)->assertCreated()->json('number');
        $comConsentimento = $this->postJson('/api/pedir', [
            ...$payload, 'consentimento_whatsapp' => true,
        ])->assertCreated()->json('number');

        $this->assertNull(DB::table('pedido')->where('id_pedido', $semConsentimento)->value('dt_consentimento_whatsapp'));
        $this->assertNotNull(DB::table('pedido')->where('id_pedido', $comConsentimento)->value('dt_consentimento_whatsapp'));
    }

    public function test_fila_em_conexao_distinta_reverte_a_confirmacao(): void
    {
        config([
            'database.connections.outra' => config('database.connections.sqlite'),
            'queue.connections.database.connection' => 'outra',
        ]);
        $this->postJson('/api/asaas/webhook', [
            'event' => 'PAYMENT_CONFIRMED', 'payment' => ['id' => 'pay-teste'],
        ], ['asaas-access-token' => 'token-teste'])->assertStatus(500);

        $this->assertSame('PENDENTE', DB::table('pagamento')->where('id_pagamento', 1)->value('status'));
        $this->assertSame(0, ConfirmacaoPagamentoWhatsapp::count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_pagamento_com_cartao_online_informa_a_forma_correta(): void
    {
        DB::table('pagamento')->where('id_pagamento', 1)->update(['forma' => 'CARTAO']);
        Http::fake(['evolution.test/*' => Http::response(['key' => ['id' => 'msg-teste']], 201)]);
        $this->webhook();
        $confirmacao = ConfirmacaoPagamentoWhatsapp::firstOrFail();
        (new EnviarConfirmacaoPagamentoWhatsapp($confirmacao->id_confirmacao_pagamento_whatsapp))
            ->handle(app(WhatsAppService::class));

        Http::assertSent(fn ($request) => str_contains($request['text'], 'R$ 28,00 via Cartão online'));
    }
}

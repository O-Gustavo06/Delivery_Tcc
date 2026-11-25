<?php

namespace App\Jobs;

use App\Models\ConfirmacaoPagamentoWhatsapp;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Services\ClienteIdentityService;
use App\Services\WhatsApp\EvolutionApiService;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class EnviarConfirmacaoPagamentoWhatsapp implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $idConfirmacao)
    {
        $this->onQueue('whatsapp');
    }

    public function backoff(): array
    {
        return [60, 180];
    }

    public function handle(WhatsAppService $whatsApp): void
    {
        $idPedido = ConfirmacaoPagamentoWhatsapp::whereKey($this->idConfirmacao)->value('id_pedido');
        if (!$idPedido) {
            return;
        }

        $envio = DB::transaction(function () use ($idPedido, $whatsApp) {
            $pagamento = Pagamento::where('id_pedido', $idPedido)->lockForUpdate()->first();
            $confirmacao = ConfirmacaoPagamentoWhatsapp::whereKey($this->idConfirmacao)->lockForUpdate()->first();
            if (!$confirmacao || $confirmacao->status !== 'AGENDADA') {
                return null;
            }

            $pedido = Pedido::with(['empresa', 'cliente.usuario'])->find($idPedido);
            if (!$pedido || $pedido->canal_origem !== 'ONLINE' || !$pedido->dt_consentimento_whatsapp
                || $pedido->status === 'CANCELADO' || $pagamento?->status !== 'APROVADO'
                || !in_array($pagamento->forma, ['PIX', 'CARTAO'], true)
                || !$pagamento->transacoes()->where('provedor', 'ASAAS')->where('status', 'APROVADA')->exists()) {
                $confirmacao->update(['status' => 'CANCELADA', 'ds_resultado' => 'Pedido ou pagamento não elegível.']);
                return null;
            }

            $nome = trim((string) $pedido->cliente?->usuario?->nm_usuario);
            $telefone = ClienteIdentityService::normalizarTelefone($pedido->telefone_contato);
            if (!$pedido->empresa || !$nome || !$telefone) {
                $confirmacao->update(['status' => 'FALHA', 'ds_resultado' => 'Dados do destinatário ou da empresa indisponíveis.']);
                Log::warning('Confirmação WhatsApp não enviada por dados incompletos.', ['id_pedido' => $idPedido]);
                return null;
            }

            $confirmacao->increment('tentativas');
            $instancia = $whatsApp->instanciaDaEmpresa($pedido->empresa);
            if (!$instancia || !$instancia->conectada() || !app(EvolutionApiService::class)->configurado()) {
                $confirmacao->update(['ds_resultado' => 'WhatsApp indisponível; envio será tentado novamente.']);
                return ['retry' => true];
            }

            $numero = $pedido->nr_pedido_delivery ?? $pedido->id_pedido;
            $forma = $pagamento->forma === 'PIX' ? 'Pix' : 'Cartão online';
            $total = number_format((float) $pagamento->vl_final, 2, ',', '.');
            $mensagem = "Olá, {$nome}! Recebemos seu pedido #{$numero}.\n"
                . "Pagamento aprovado: R$ {$total} via {$forma}.";

            $confirmacao->update(['status' => 'ENVIANDO', 'ds_resultado' => null]);

            return [
                'empresa' => $pedido->empresa,
                'telefone' => $telefone,
                'mensagem' => $mensagem,
            ];
        });

        if (!$envio) {
            return;
        }
        if (!empty($envio['retry'])) {
            throw new RuntimeException('WhatsApp indisponível para confirmação de pagamento.');
        }

        $enviado = $whatsApp->sendMessage(
            $envio['empresa'],
            $envio['telefone'],
            $envio['mensagem'],
            idPedido: (int) $idPedido,
        );

        ConfirmacaoPagamentoWhatsapp::whereKey($this->idConfirmacao)
            ->where('status', 'ENVIANDO')
            ->update([
                'status' => $enviado ? 'ENVIADA' : 'INCERTO',
                'ds_resultado' => $enviado ? null : 'Resultado do envio não confirmado; conferir antes de reenviar.',
                'dt_enviado' => $enviado ? now() : null,
            ]);

        if (!$enviado) {
            Log::warning('Resultado incerto ao enviar confirmação WhatsApp; não será reenviado automaticamente.', [
                'id_pedido' => $idPedido,
                'id_confirmacao' => $this->idConfirmacao,
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        ConfirmacaoPagamentoWhatsapp::whereKey($this->idConfirmacao)
            ->where('status', 'AGENDADA')
            ->update(['status' => 'FALHA', 'ds_resultado' => 'Tentativas de envio esgotadas.']);

        Log::error('Falha definitiva na confirmação WhatsApp.', [
            'id_confirmacao' => $this->idConfirmacao,
            'tipo_erro' => $exception ? $exception::class : null,
        ]);
    }
}

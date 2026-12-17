<?php

namespace App\Controllers;

use App\Libraries\Payments\PaymentGatewayFactory;
use App\Models\PagamentoModel;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

/**
 * Webhooks públicos (sem auth de sessão).
 */
class WebhookController extends BaseController
{
    /**
     * Notificações do Mercado Pago.
     * Configurar no painel MP: https://seudominio/webhooks/mercadopago
     */
    public function mercadopago(): ResponseInterface
    {
        $payload = $this->request->getJSON(true);
        if (! is_array($payload) || $payload === []) {
            $payload = $this->request->getPost();
        }
        if (! is_array($payload)) {
            $payload = [];
        }

        // Query string style: ?topic=payment&id=123
        $topic = $this->request->getGet('topic')
            ?? $this->request->getGet('type')
            ?? ($payload['type'] ?? ($payload['topic'] ?? null));
        $id = $this->request->getGet('id')
            ?? $this->request->getGet('data.id')
            ?? ($payload['data']['id'] ?? ($payload['id'] ?? null));

        log_message('info', 'MP Webhook: topic={topic} id={id} body={body}', [
            'topic' => (string) $topic,
            'id'    => (string) $id,
            'body'  => json_encode($payload),
        ]);

        if ($topic && in_array((string) $topic, ['payment', 'merchant_order'], true) === false
            && ! str_contains((string) $topic, 'payment')) {
            return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'ignored' => true]);
        }

        if (! $id) {
            return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'empty' => true]);
        }

        try {
            $gw     = PaymentGatewayFactory::make('mercadopago');
            $client = new \App\Libraries\Payments\MercadoPagoClient();
            $pag    = model(PagamentoModel::class)->where('mp_payment_id', (string) $id)->first();

            if ($pag !== null) {
                $gw->sincronizarPagamento((int) $pag['agendamento_id'], (string) $id);
            } else {
                $topicStr = (string) $topic;
                $paymentId = (string) $id;

                // merchant_order → extrai payment id
                if (str_contains($topicStr, 'merchant_order') || $topicStr === 'topic_merchant_order_wh') {
                    $order = $client->getMerchantOrder($paymentId);
                    $payments = $order['payments'] ?? [];
                    foreach ($payments as $p) {
                        if (! empty($p['id']) && ($p['status'] ?? '') === 'approved') {
                            $paymentId = (string) $p['id'];
                            break;
                        }
                        if (! empty($p['id'])) {
                            $paymentId = (string) $p['id'];
                        }
                    }
                }

                $pay = $client->getPayment($paymentId);
                $ext = (string) ($pay['external_reference'] ?? '');
                // Só aceita referências desta instalação (a conta MP é compartilhada com outros ambientes)
                $agId = \App\Libraries\Payments\MercadoPagoGateway::agendamentoDaReferencia($ext) ?? 0;

                if ($agId > 0) {
                    $gw->sincronizarPagamento($agId, $paymentId);
                }
            }
        } catch (RuntimeException $e) {
            log_message('error', 'MP Webhook error: ' . $e->getMessage());
            // 200 evita reenvios infinitos em erro de config; loga para diagnóstico
        }

        return $this->response->setStatusCode(200)->setJSON(['ok' => true]);
    }

    /**
     * Notificações do Asaas (cobranças e transferências).
     * Cadastrar no Asaas: https://seudominio/webhooks/asaas, com o token de asaas.webhookToken.
     * O status é sempre reconsultado na API: o conteúdo do aviso só diz o que mudou.
     */
    public function asaas(): ResponseInterface
    {
        $token = (string) config(\Config\Asaas::class)->webhookToken;
        if ($token !== '' && ! hash_equals($token, (string) $this->request->getHeaderLine('asaas-access-token'))) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false]);
        }

        $payload = $this->request->getJSON(true);
        $evento  = is_array($payload) ? (string) ($payload['event'] ?? '') : '';
        if ($evento === '') {
            return $this->response->setStatusCode(200)->setJSON(['ok' => true, 'empty' => true]);
        }

        try {
            $gw = PaymentGatewayFactory::make('asaas');

            if (str_starts_with($evento, 'PAYMENT_') && ! empty($payload['payment']['id'])) {
                $agId = \App\Libraries\Payments\MercadoPagoGateway::agendamentoDaReferencia(
                    (string) ($payload['payment']['externalReference'] ?? '')
                );
                if ($agId !== null) {
                    $pag = model(PagamentoModel::class)->doAgendamento($agId);
                    if ($pag !== null && ($pag['gateway'] ?? '') === 'asaas'
                        && in_array((string) ($pag['gateway_ref'] ?? ''), ['', (string) $payload['payment']['id']], true)) {
                        $gw->sincronizarPagamento($agId, (string) $payload['payment']['id']);
                    }
                }
            } elseif (str_starts_with($evento, 'TRANSFER_') && ! empty($payload['transfer']['id'])) {
                $pag = model(PagamentoModel::class)->where('payout_ref', (string) $payload['transfer']['id'])->first();
                if ($pag !== null && $gw instanceof \App\Libraries\Payments\AsaasGateway) {
                    $gw->sincronizarRepasse((int) $pag['id']);
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'Asaas Webhook {ev}: {msg}', ['ev' => $evento, 'msg' => $e->getMessage()]);
            // 200 para o Asaas não pausar a fila de avisos; o status também é consultado pela tela
        }

        return $this->response->setStatusCode(200)->setJSON(['ok' => true]);
    }

    /**
     * Validação de saque do Asaas (Integrações > Mecanismos de segurança): responde se um Pix
     * pedido pela API pode sair. Na dúvida recusa: sem token configurado, nada é aprovado.
     */
    public function asaasSaque(): ResponseInterface
    {
        $token = (string) config(\Config\Asaas::class)->webhookToken;
        if ($token === '' || ! hash_equals($token, (string) $this->request->getHeaderLine('asaas-access-token'))) {
            return $this->response->setStatusCode(401)
                ->setJSON(['status' => 'REFUSED', 'refuseReason' => 'Token inválido.']);
        }

        try {
            $payload = json_decode((string) $this->request->getBody(), true);
            $motivo  = (new \App\Libraries\Payments\AsaasGateway())->motivoParaRecusarSaque(is_array($payload) ? $payload : []);
        } catch (\Throwable $e) {
            log_message('error', 'Asaas saque: {msg}', ['msg' => $e->getMessage()]);
            $motivo = 'Não foi possível validar o repasse.';
        }

        if ($motivo !== null) {
            log_message('warning', 'Asaas saque recusado: {motivo}', ['motivo' => $motivo]);

            return $this->response->setJSON(['status' => 'REFUSED', 'refuseReason' => $motivo]);
        }

        return $this->response->setJSON(['status' => 'APPROVED']);
    }
}

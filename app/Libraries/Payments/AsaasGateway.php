<?php

namespace App\Libraries\Payments;

use App\Libraries\PixChave;
use App\Models\PagamentoModel;
use App\Models\UsuarioModel;
use Config\Asaas;
use RuntimeException;

/**
 * Integração Asaas.
 *
 * Cobrança: o cliente paga (Pix na página do site ou cartão/boleto na fatura do Asaas) e o valor
 * entra na conta Asaas da plataforma. Repasse: o admin envia um Pix de verdade, pela API do Asaas,
 * para a chave cadastrada pelo prestador; a comissão fica no saldo da plataforma.
 */
class AsaasGateway implements PaymentGatewayInterface
{
    /** Status de cobrança do Asaas → status local */
    private const STATUS = [
        'PENDING'                      => 'pendente',
        'AWAITING_RISK_ANALYSIS'       => 'pendente',
        'OVERDUE'                      => 'pendente',
        'DUNNING_REQUESTED'            => 'pendente',
        'CONFIRMED'                    => 'autorizado',
        'RECEIVED'                     => 'autorizado',
        'RECEIVED_IN_CASH'             => 'autorizado',
        'DUNNING_RECEIVED'             => 'autorizado',
        'REFUND_REQUESTED'             => 'estornado',
        'REFUND_IN_PROGRESS'           => 'estornado',
        'REFUNDED'                     => 'estornado',
        'CHARGEBACK_REQUESTED'         => 'estornado',
        'CHARGEBACK_DISPUTE'           => 'estornado',
        'AWAITING_CHARGEBACK_REVERSAL' => 'estornado',
    ];

    /** Tipo de chave do app → pixAddressKeyType do Asaas */
    private const TIPO_CHAVE = [
        'cpf'       => 'CPF',
        'cnpj'      => 'CNPJ',
        'email'     => 'EMAIL',
        'celular'   => 'PHONE',
        'aleatoria' => 'EVP',
    ];

    public function __construct(
        private PagamentoModel $pagamentos = new PagamentoModel(),
        private AsaasClient $client = new AsaasClient(),
        private Asaas $config = new Asaas(),
    ) {
    }

    public function nome(): string
    {
        return 'asaas';
    }

    public static function referencia(int $agendamentoId): string
    {
        return MercadoPagoGateway::referencia($agendamentoId);
    }

    /**
     * Pagamentos de outro meio (ex.: Mercado Pago antes da troca) continuam com o gateway de origem.
     */
    private function gatewayDe(?array $pag): ?PaymentGatewayInterface
    {
        $g = (string) ($pag['gateway'] ?? 'asaas');
        if ($pag === null || $g === 'asaas') {
            return null;
        }
        if ($g === 'mercadopago' && config(\Config\MercadoPago::class)->isConfigured()) {
            return new MercadoPagoGateway();
        }

        return new MockGateway();
    }

    /* ------------------------------------------------------------------ cobrança */

    /**
     * Só registra a cobrança no app: a cobrança no Asaas é criada quando o cliente escolhe
     * como pagar (o Asaas exige o CPF do pagador, pedido nessa hora).
     */
    public function criarCobranca(array $dados): array
    {
        $agId  = (int) $dados['agendamento_id'];
        $bruto = round((float) $dados['valor_bruto'], 2);
        if ($bruto < 5) {
            throw new RuntimeException('Valor mínimo para cobrança no Asaas é R$ 5,00.');
        }

        $row = [
            'agendamento_id'          => $agId,
            'gateway'                 => 'asaas',
            'gateway_ref'             => null,
            'mp_preference_id'        => null,
            'mp_payment_id'           => null,
            'mp_status'               => null,
            'checkout_url'            => null,
            'status'                  => 'pendente',
            'valor_bruto'             => $bruto,
            'valor_comissao'          => round((float) $dados['comissao'], 2),
            'valor_liquido_prestador' => round((float) $dados['liquido'], 2),
            'payout_status'           => 'nao_aplicavel',
            'meta_json'               => json_encode(['descricao' => (string) ($dados['descricao'] ?? '')], JSON_UNESCAPED_UNICODE),
        ];

        $existente = $this->pagamentos->doAgendamento($agId);
        if ($existente && in_array($existente['status'], ['pendente', 'falhou'], true)) {
            if (($existente['gateway'] ?? '') === 'asaas' && ! empty($existente['gateway_ref'])) {
                return $existente; // já existe cobrança no Asaas para este agendamento
            }
            $this->pagamentos->update($existente['id'], $row);

            return $this->pagamentos->find($existente['id']);
        }
        if ($existente) {
            return $existente;
        }

        $id = $this->pagamentos->insert($row);

        return $this->pagamentos->find($id);
    }

    /**
     * Cliente do Asaas para o usuário (cria na primeira vez; o id é guardado por ambiente).
     */
    public function garantirCliente(int $usuarioId, string $cpfCnpj): string
    {
        $usuarios = model(UsuarioModel::class);
        $u        = $usuarios->find($usuarioId);
        if ($u === null) {
            throw new RuntimeException('Usuário não encontrado.');
        }

        $prefixo = $this->config->ambiente() . ':';
        $salvo   = (string) ($u['asaas_customer_id'] ?? '');
        if (str_starts_with($salvo, $prefixo) && ($u['cpf_cnpj'] ?? '') === $cpfCnpj) {
            return substr($salvo, strlen($prefixo));
        }

        $body = [
            'name'                 => (string) $u['nome'],
            'cpfCnpj'              => $cpfCnpj,
            'email'                => (string) $u['email'],
            'externalReference'    => 'usuario-' . $usuarioId . '-' . MercadoPagoGateway::sufixoAmbiente(),
            'notificationDisabled' => true,
        ];
        $fone = preg_replace('/\D/', '', (string) ($u['telefone'] ?? ''));
        if (strlen($fone) === 11) {
            $body['mobilePhone'] = $fone;
        }

        $c = $this->client->post('/customers', $body);
        if (empty($c['id'])) {
            throw new RuntimeException('O Asaas não retornou o cadastro do cliente.');
        }

        $usuarios->update($usuarioId, [
            'cpf_cnpj'          => $cpfCnpj,
            'asaas_customer_id' => $prefixo . $c['id'],
        ]);

        return (string) $c['id'];
    }

    /**
     * Garante uma cobrança aberta no Asaas para o agendamento (billingType UNDEFINED:
     * a mesma cobrança aceita Pix na página do site e cartão/boleto na fatura do Asaas).
     */
    private function cobrancaRemota(int $agendamentoId, int $clienteId, string $cpfCnpj): array
    {
        $pag = $this->pagamentos->doAgendamento($agendamentoId);
        if ($pag === null || ($pag['gateway'] ?? '') !== 'asaas') {
            throw new RuntimeException('Pagamento não encontrado.');
        }

        if (! empty($pag['gateway_ref'])) {
            $pag = $this->sincronizarPagamento($agendamentoId) ?? $pag;
            if (! empty($pag['gateway_ref']) && in_array($pag['status'], ['pendente', 'autorizado', 'capturado'], true)) {
                return $pag;
            }
        }

        $customer = $this->garantirCliente($clienteId, $cpfCnpj);
        $meta     = json_decode((string) ($pag['meta_json'] ?? ''), true) ?: [];
        $body     = [
            'customer'          => $customer,
            'billingType'       => 'UNDEFINED',
            'value'             => round((float) $pag['valor_bruto'], 2),
            'dueDate'           => date('Y-m-d', strtotime('+1 day')),
            'description'       => mb_substr((string) ($meta['descricao'] ?? ('Agendamento #' . $agendamentoId)), 0, 500),
            'externalReference' => self::referencia($agendamentoId),
        ];

        $base = rtrim(base_url(), '/');
        if (str_starts_with($base, 'https://')) {
            $body['callback'] = [
                'successUrl'   => $base . '/pagamentos/retorno?status=success&agendamento=' . $agendamentoId,
                'autoRedirect' => true,
            ];
        }

        try {
            $cob = $this->postarCobranca($body);
        } catch (AsaasException $e) {
            if ($e->codigoAsaas !== 'invalid_customer') {
                throw $e;
            }
            // Cadastro é de outra conta Asaas (a conta foi trocada) ou foi removido: cadastra de novo
            model(UsuarioModel::class)->update($clienteId, ['asaas_customer_id' => null]);
            $body['customer'] = $this->garantirCliente($clienteId, $cpfCnpj);
            $cob = $this->postarCobranca($body);
        }

        unset($meta['pix']);
        $this->pagamentos->update($pag['id'], [
            'gateway_ref'  => (string) $cob['id'],
            'mp_status'    => (string) ($cob['status'] ?? 'PENDING'),
            'checkout_url' => (string) ($cob['invoiceUrl'] ?? ''),
            'status'       => 'pendente',
            'meta_json'    => json_encode($meta, JSON_UNESCAPED_UNICODE),
        ]);

        return $this->pagamentos->find($pag['id']);
    }

    private function postarCobranca(array $body): array
    {
        try {
            return $this->client->post('/payments', $body);
        } catch (AsaasException $e) {
            if (! isset($body['callback']) || $e->codigoAsaas === 'invalid_customer') {
                throw $e;
            }
            // O Asaas só aceita successUrl do domínio cadastrado na conta: tenta sem o retorno automático
            unset($body['callback']);

            return $this->client->post('/payments', $body);
        }
    }

    /**
     * Gera (ou reaproveita) o QR Code Pix da cobrança.
     */
    public function criarPix(int $agendamentoId, int $clienteId, string $cpfCnpj): array
    {
        $pag = $this->cobrancaRemota($agendamentoId, $clienteId, $cpfCnpj);
        if (in_array($pag['status'], ['autorizado', 'capturado'], true)) {
            return $pag;
        }

        $meta = json_decode((string) ($pag['meta_json'] ?? ''), true) ?: [];
        $pix  = $meta['pix'] ?? null;
        if (is_array($pix) && ($pix['payment_id'] ?? '') === $pag['gateway_ref']
            && strtotime((string) ($pix['expira_em'] ?? '')) > time() + 120) {
            return $pag;
        }

        $qr = $this->client->get('/payments/' . rawurlencode((string) $pag['gateway_ref']) . '/pixQrCode');
        if (empty($qr['payload'])) {
            throw new RuntimeException('O Asaas não retornou o QR Code do Pix.');
        }

        // Mostra validade de até 24 h na tela (a cobrança vence amanhã)
        $expira = strtotime((string) ($qr['expirationDate'] ?? '')) ?: time() + 86400;
        $meta['pix'] = [
            'payment_id'     => (string) $pag['gateway_ref'],
            'qr_code'        => (string) $qr['payload'],
            'qr_code_base64' => (string) ($qr['encodedImage'] ?? ''),
            'expira_em'      => date('Y-m-d H:i:s', min($expira, time() + 86400)),
        ];
        $this->pagamentos->update($pag['id'], ['meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE)]);

        return $this->pagamentos->find($pag['id']);
    }

    /**
     * Fatura do Asaas (cartão, boleto ou Pix).
     */
    public function urlFatura(int $agendamentoId, int $clienteId, string $cpfCnpj): string
    {
        $pag = $this->cobrancaRemota($agendamentoId, $clienteId, $cpfCnpj);
        if (empty($pag['checkout_url'])) {
            throw new RuntimeException('O Asaas não retornou o link da fatura.');
        }

        return (string) $pag['checkout_url'];
    }

    public function sincronizarPagamento(int $agendamentoId, ?string $paymentId = null): ?array
    {
        $pag = $this->pagamentos->doAgendamento($agendamentoId);
        if ($pag === null) {
            return null;
        }
        if ($outro = $this->gatewayDe($pag)) {
            return $outro->sincronizarPagamento($agendamentoId, $paymentId);
        }

        $id = $paymentId ?: (string) ($pag['gateway_ref'] ?? '');
        if ($id === '') {
            return $pag;
        }

        try {
            $cob = $this->client->get('/payments/' . rawurlencode($id));
        } catch (AsaasException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
            $cob = ['id' => $id, 'deleted' => true, 'externalReference' => self::referencia($agendamentoId)];
        }

        if (($cob['externalReference'] ?? '') !== self::referencia($agendamentoId)) {
            log_message('warning', 'Asaas: cobrança {id} ignorada — não é do agendamento {ag} desta instalação', [
                'id' => $id, 'ag' => $agendamentoId,
            ]);

            return $pag;
        }

        $meta = json_decode((string) ($pag['meta_json'] ?? ''), true) ?: [];
        $meta['ultima_cobranca'] = array_intersect_key($cob, array_flip([
            'id', 'status', 'billingType', 'value', 'netValue', 'paymentDate', 'clientPaymentDate', 'confirmedDate', 'creditDate', 'estimatedCreditDate', 'invoiceUrl', 'deleted',
        ]));

        // Cobrança removida no Asaas antes de pagar: o agendamento volta a aguardar pagamento
        if (! empty($cob['deleted'])) {
            if (in_array($pag['status'], ['pendente', 'falhou'], true)) {
                unset($meta['pix']);
                $this->pagamentos->where('status', $pag['status'])->update($pag['id'], [
                    'gateway_ref'  => null,
                    'checkout_url' => null,
                    'mp_status'    => 'DELETED',
                    'status'       => 'pendente',
                    'meta_json'    => json_encode($meta, JSON_UNESCAPED_UNICODE),
                ]);
            }

            return $this->pagamentos->find($pag['id']);
        }

        $statusAsaas = (string) ($cob['status'] ?? '');
        $local       = self::STATUS[$statusAsaas] ?? $pag['status'];

        if ($pag['status'] === 'estornado' && $local === 'autorizado') {
            return $this->conferirEstorno($pag, $meta);
        }

        if ($pag['status'] === 'capturado' && $local === 'autorizado') {
            $local = 'capturado';
        }
        if (in_array($pag['status'], ['autorizado', 'capturado'], true) && $local === 'pendente') {
            return $pag; // pagamento aprovado nunca volta para pendente
        }
        if ($local === 'estornado' && in_array($pag['status'], ['pendente', 'falhou'], true)) {
            $local = 'falhou';
        }

        $update = [
            'gateway_ref'  => (string) $cob['id'],
            'mp_status'    => $statusAsaas,
            'checkout_url' => (string) ($cob['invoiceUrl'] ?? $pag['checkout_url']),
            'status'       => $local,
            'meta_json'    => json_encode($meta, JSON_UNESCAPED_UNICODE),
        ];
        if (in_array($local, ['autorizado', 'capturado'], true)) {
            if (empty($pag['autorizado_em'])) {
                $update['autorizado_em'] = date('Y-m-d H:i:s');
            }
            if (isset($cob['value'], $cob['netValue'])) {
                $update['taxa_gateway'] = max(0, round((float) $cob['value'] - (float) $cob['netValue'], 2));
            }
        }

        // Só grava se ninguém mudou o status enquanto consultávamos (webhook x tela ao mesmo tempo)
        $this->pagamentos->where('status', $pag['status'])->update($pag['id'], $update);

        return $this->pagamentos->find($pag['id']);
    }

    public function capturar(int $agendamentoId): ?array
    {
        $pag = $this->pagamentos->doAgendamento($agendamentoId);
        if ($pag === null) {
            return null;
        }
        if ($outro = $this->gatewayDe($pag)) {
            return $outro->capturar($agendamentoId);
        }

        if (! in_array($pag['status'], ['autorizado', 'capturado'], true) && ! empty($pag['gateway_ref'])) {
            $pag = $this->sincronizarPagamento($agendamentoId) ?? $pag;
        }
        if (! in_array($pag['status'], ['autorizado', 'capturado'], true)) {
            return null;
        }
        if ($pag['status'] === 'capturado' && $pag['payout_status'] !== 'nao_aplicavel') {
            return $pag;
        }

        $this->pagamentos->update($pag['id'], [
            'status'        => 'capturado',
            'capturado_em'  => date('Y-m-d H:i:s'),
            'payout_status' => $pag['payout_status'] === 'pago' ? 'pago' : 'pendente',
        ]);

        return $this->pagamentos->find($pag['id']);
    }

    public function estornar(int $agendamentoId): ?array
    {
        $pag = $this->pagamentos->doAgendamento($agendamentoId);
        if ($pag === null) {
            return null;
        }
        if ($outro = $this->gatewayDe($pag)) {
            return $outro->estornar($agendamentoId);
        }

        if ($pag['status'] === 'estornado') {
            return $pag;
        }
        if ($pag['status'] === 'capturado') {
            throw new RuntimeException('Pagamento já capturado contabilmente. Estorne pelo painel do Asaas e registre manualmente.');
        }

        $ref = (string) ($pag['gateway_ref'] ?? '');
        if ($ref !== '') {
            if ($pag['status'] === 'autorizado') {
                // Marca antes de pedir: o Asaas pergunta em segundos se este estorno pode sair
                $this->marcarEstorno($pag, date('Y-m-d H:i:s'));
                try {
                    $this->client->post('/payments/' . rawurlencode($ref) . '/refund'); // devolve ao cliente
                } catch (\Throwable $e) {
                    $this->marcarEstorno($pag, null);
                    throw $e;
                }
            } else {
                try {
                    $this->client->delete('/payments/' . rawurlencode($ref)); // cobrança ainda não paga
                } catch (AsaasException $e) {
                    log_message('warning', 'Asaas: não removeu a cobrança {id}: {msg}', ['id' => $ref, 'msg' => $e->getMessage()]);
                }
            }
        }

        $this->pagamentos->update($pag['id'], [
            'status'        => 'estornado',
            'payout_status' => 'nao_aplicavel',
            'mp_status'     => $pag['status'] === 'autorizado' ? 'REFUND_REQUESTED' : 'DELETED',
        ]);

        return $this->pagamentos->find($pag['id']);
    }

    /* ------------------------------------------------------------------ repasse */

    /**
     * Registro manual (sem transferência pelo sistema), igual aos outros meios.
     */
    /**
     * Data (Y-m-d) em que o Asaas libera o dinheiro de um pagamento aprovado e ainda não recebido.
     * Null quando já está liberado ou quando não há previsão.
     */
    public static function dataLiberacao(array $pag): ?string
    {
        if (($pag['gateway'] ?? '') !== 'asaas' || ($pag['mp_status'] ?? '') !== 'CONFIRMED') {
            return null;
        }
        $cob  = (json_decode((string) ($pag['meta_json'] ?? ''), true) ?: [])['ultima_cobranca'] ?? [];
        $data = (string) ($cob['creditDate'] ?? $cob['estimatedCreditDate'] ?? '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1 ? $data : null;
    }

    public function registrarRepasse(int $pagamentoId, array $extra = []): ?array
    {
        $pag = $this->pagamentos->find($pagamentoId);
        if ($pag === null || $pag['status'] !== 'capturado') {
            return null;
        }

        $this->pagamentos->update($pagamentoId, [
            'payout_status' => 'pago',
            'payout_ref'    => $extra['ref'] ?? ('MANUAL-' . date('YmdHis')),
            'payout_em'     => date('Y-m-d H:i:s'),
            'payout_nota'   => $extra['nota'] ?? 'Repasse ao prestador registrado pelo admin.',
        ]);

        return $this->pagamentos->find($pagamentoId);
    }

    /**
     * Envia o líquido ao prestador por Pix (API de transferências do Asaas).
     * O repasse fica "processando" até o Asaas confirmar (sincronizarRepasse / webhook).
     */
    public function transferirPix(int $pagamentoId, string $pixTipo, string $pixChave, float $valor, string $descricao): array
    {
        $tipo = self::TIPO_CHAVE[$pixTipo] ?? null;
        if ($tipo === null || trim($pixChave) === '') {
            throw new RuntimeException('O prestador não tem chave Pix válida cadastrada no perfil.');
        }
        [$chave, $erro] = PixChave::normalizar($pixTipo, $pixChave);
        if ($erro !== null) {
            throw new RuntimeException('Chave Pix do prestador inválida: ' . $erro);
        }
        if ($tipo === 'PHONE') {
            $chave = preg_replace('/^\+?55/', '', $chave); // Asaas: DDD + número, 11 dígitos
        }
        $valor = round($valor, 2);
        if ($valor <= 0) {
            throw new RuntimeException('Valor do repasse precisa ser maior que zero.');
        }

        // Cartão: o Asaas aprova na hora, mas só libera o dinheiro semanas depois. Antes disso, o Pix
        // sairia do saldo de outras pessoas. Consulta agora, porque o aviso de liberação pode não ter chegado.
        $pag = $this->pagamentos->find($pagamentoId);
        if ($pag !== null && ($pag['mp_status'] ?? '') === 'CONFIRMED') {
            $pag = $this->sincronizarPagamento((int) $pag['agendamento_id']) ?? $pag;
            if (($pag['mp_status'] ?? '') === 'CONFIRMED') {
                $data = self::dataLiberacao($pag);
                throw new RuntimeException('O Asaas ainda não liberou o dinheiro deste pagamento. '
                    . ($data !== null ? 'Previsão: ' . date('d/m/Y', strtotime($data)) . '.' : 'Tente de novo mais tarde.'));
            }
        }

        // Trava: só um envio por pagamento (evita Pix em dobro com clique duplo)
        $db = \Config\Database::connect();
        $db->table('pagamentos')
            ->where('id', $pagamentoId)
            ->where('status', 'capturado')
            ->whereIn('payout_status', ['pendente', 'falhou'])
            ->update(['payout_status' => 'processando', 'payout_ref' => null, 'payout_nota' => 'Enviando Pix pelo Asaas…']);
        if ($db->affectedRows() !== 1) {
            throw new RuntimeException('Este repasse já foi enviado ou não está mais pendente.');
        }

        try {
            $tr = $this->client->post('/transfers', [
                'value'             => $valor,
                'pixAddressKey'     => $chave,
                'pixAddressKeyType' => $tipo,
                'description'       => mb_substr($descricao, 0, 140),
                'externalReference' => 'repasse-' . $pagamentoId . '-' . MercadoPagoGateway::sufixoAmbiente(),
            ]);
        } catch (\Throwable $e) {
            $this->pagamentos->update($pagamentoId, [
                'payout_status' => 'falhou',
                'payout_nota'   => 'Pix não enviado: ' . $e->getMessage(),
            ]);
            throw new RuntimeException('O Asaas recusou o Pix: ' . $e->getMessage(), 0, $e);
        }

        $this->pagamentos->update($pagamentoId, [
            'payout_ref'  => (string) ($tr['id'] ?? ''),
            'payout_nota' => $this->notaTransferencia($tr),
        ]);

        return $this->aplicarTransferencia($pagamentoId, $tr);
    }

    private function marcarEstorno(array $pag, ?string $pedidoEm): void
    {
        $meta = json_decode((string) ($pag['meta_json'] ?? ''), true) ?: [];
        unset($meta['estorno_pedido_em']);
        if ($pedidoEm !== null) {
            $meta['estorno_pedido_em'] = $pedidoEm;
        }
        $this->pagamentos->update($pag['id'], ['meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE)]);
    }

    /**
     * Estorno pedido, mas a cobrança continua paga no Asaas: ou ainda está em andamento, ou foi
     * recusado e o dinheiro não voltou ao cliente. Recusado, o pagamento volta a "autorizado"
     * para o admin poder devolver de novo.
     */
    private function conferirEstorno(array $pag, array $meta): array
    {
        $lista  = $this->client->get('/payments/' . rawurlencode((string) $pag['gateway_ref']) . '/refunds');
        $status = array_column((array) ($lista['data'] ?? []), 'status');
        if ($status === [] || array_diff($status, ['CANCELLED']) !== []) {
            return $pag;
        }

        unset($meta['estorno_pedido_em']);
        $this->pagamentos->where('status', 'estornado')->update($pag['id'], [
            'status'    => 'autorizado',
            'mp_status' => 'REFUND_DENIED',
            'meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE),
        ]);
        log_message('warning', 'Asaas: estorno do pagamento {id} não foi concluído', ['id' => $pag['id']]);

        return $this->pagamentos->find($pag['id']);
    }

    /**
     * Estorno de Pix: só vale o que o próprio site pediu, da mesma cobrança e com o valor inteiro.
     */
    private function motivoParaRecusarEstorno(mixed $estorno): ?string
    {
        if (! is_array($estorno) || ! is_string($estorno['payment'] ?? null) || $estorno['payment'] === '') {
            return 'Estorno não reconhecido pelo Casa em Dia.';
        }

        $pag = $this->pagamentos->where('gateway_ref', $estorno['payment'])->where('gateway', 'asaas')->first();
        if ($pag === null) {
            return 'O estorno não é de uma cobrança do Casa em Dia.';
        }
        $meta = json_decode((string) ($pag['meta_json'] ?? ''), true) ?: [];
        if (empty($meta['estorno_pedido_em']) || ! in_array($pag['status'], ['autorizado', 'estornado'], true)) {
            return 'O Casa em Dia não pediu este estorno.';
        }
        if (! is_numeric($estorno['value'] ?? null) || abs((float) $estorno['value'] - (float) $pag['valor_bruto']) > 0.009) {
            return 'Valor diferente do que o cliente pagou.';
        }

        return null;
    }

    /**
     * Validação de saque: o Asaas pergunta se a transferência pedida pela API pode sair.
     * Só vale a que o admin enviou pela fila de repasses, com o mesmo id e o mesmo valor.
     * Retorna o motivo da recusa, ou null quando pode sair.
     */
    public function motivoParaRecusarSaque(array $payload): ?string
    {
        if (($payload['type'] ?? '') === 'PIX_REFUND') {
            return $this->motivoParaRecusarEstorno($payload['pixRefund'] ?? null);
        }

        $tr = $payload['transfer'] ?? null;
        if (($payload['type'] ?? '') !== 'TRANSFER' || ! is_array($tr) || ! is_string($tr['id'] ?? null) || $tr['id'] === '') {
            return 'Operação não reconhecida pelo Casa em Dia.';
        }

        $pag = $this->pagamentos->where('payout_ref', $tr['id'])->where('gateway', 'asaas')->first();
        if ($pag === null) {
            return 'Transferência não foi enviada pelo Casa em Dia.';
        }
        if ($pag['status'] !== 'capturado' || $pag['payout_status'] !== 'processando') {
            return 'O repasse não está aguardando envio.';
        }
        if (! is_numeric($tr['value'] ?? null) || abs((float) $tr['value'] - (float) $pag['valor_liquido_prestador']) > 0.009) {
            return 'Valor diferente do repasse registrado.';
        }

        return null;
    }

    /**
     * Consulta a transferência no Asaas e atualiza o repasse.
     */
    public function sincronizarRepasse(int $pagamentoId): ?array
    {
        $pag = $this->pagamentos->find($pagamentoId);
        if ($pag === null || ($pag['payout_status'] ?? '') !== 'processando' || empty($pag['payout_ref'])) {
            return $pag;
        }

        $tr = $this->client->get('/transfers/' . rawurlencode((string) $pag['payout_ref']));

        return $this->aplicarTransferencia($pagamentoId, $tr);
    }

    private function aplicarTransferencia(int $pagamentoId, array $tr): array
    {
        $status = (string) ($tr['status'] ?? '');
        $update = ['payout_nota' => $this->notaTransferencia($tr)];

        if ($status === 'DONE') {
            $pag = $this->pagamentos->find($pagamentoId);
            $update['payout_status'] = 'pago';
            $update['payout_em']     = date('Y-m-d H:i:s');
            if (empty($pag['comissao_creditada_em'])) {
                $update['comissao_creditada_em'] = date('Y-m-d H:i:s'); // comissão fica no saldo da plataforma
            }
        } elseif (in_array($status, ['FAILED', 'CANCELLED'], true)) {
            $update['payout_status'] = 'falhou';
        }

        $this->pagamentos->where('payout_status', 'processando')->update($pagamentoId, $update);

        return $this->pagamentos->find($pagamentoId);
    }

    private function notaTransferencia(array $tr): string
    {
        $status = (string) ($tr['status'] ?? '');

        return match (true) {
            $status === 'DONE'      => 'Pix enviado ao prestador pelo Asaas' . (! empty($tr['effectiveDate']) ? ' em ' . date('d/m/Y', strtotime((string) $tr['effectiveDate'])) : '') . '.',
            $status === 'FAILED'    => 'Pix falhou no Asaas' . (! empty($tr['failReason']) ? ': ' . $tr['failReason'] : '.'),
            $status === 'CANCELLED' => 'Pix cancelado no Asaas' . (! empty($tr['failReason']) ? ': ' . $tr['failReason'] : '.'),
            $status === 'PENDING' && empty($tr['authorized']) => 'Pix aguardando sua aprovação no app ou no site do Asaas.',
            default                 => 'Pix em processamento no Asaas.',
        };
    }
}

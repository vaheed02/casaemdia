<?php

namespace App\Controllers;

use App\Libraries\Payments\AsaasGateway;
use App\Libraries\Payments\MockGateway;
use App\Libraries\PixChave;
use CodeIgniter\HTTP\ResponseInterface;
use App\Libraries\Payments\PaymentGatewayFactory;
use App\Models\AgendamentoModel;
use App\Models\PagamentoModel;
use App\Models\UsuarioModel;
use RuntimeException;

class PaymentController extends BaseController
{
    /**
     * Inicia / reabre o checkout (Mercado Pago ou mock).
     */
    public function checkout(int $agendamentoId): mixed
    {
        $ag = model(AgendamentoModel::class)->comRelacoes($agendamentoId);
        if ($ag === null) {
            return redirect()->to(base_url('agendamentos'))->with('error', 'Agendamento não encontrado.');
        }

        $uid  = $this->usuarioId();
        $role = $this->usuarioRole();
        if ($role !== 'admin' && (int) $ag['cliente_id'] !== $uid) {
            return redirect()->to(base_url('dashboard'))->with('error', 'Acesso negado.');
        }

        $pagModel = model(PagamentoModel::class);
        $pag      = $pagModel->doAgendamento($agendamentoId);

        // Pagamento ainda não iniciado em outro meio: passa a usar o meio ativo (ex.: Mercado Pago → Asaas)
        $ativo = PaymentGatewayFactory::driverAtivo();
        if ($pag !== null && $pag['status'] === 'pendente' && $ativo !== 'mock' && ($pag['gateway'] ?? '') !== $ativo
            && empty($pag['mp_payment_id']) && empty($pag['gateway_ref'])) {
            $pag = null;
        }

        if ($pag === null) {
            // Cria cobrança se o agendamento ficou sem pagamento
            try {
                $pag = $this->recriarCobranca($ag);
            } catch (RuntimeException $e) {
                log_message('error', 'Checkout: {msg}', ['msg' => $e->getMessage()]);

                return redirect()->to(base_url('agendamentos/' . $agendamentoId))
                    ->with('error', 'Não foi possível gerar o pagamento no momento. Tente novamente em alguns minutos.');
            }
        }

        if (in_array($pag['status'], ['autorizado', 'capturado'], true)) {
            return redirect()->to(base_url('agendamentos/' . $agendamentoId))
                ->with('success', 'Pagamento já confirmado. O prestador já pode aceitar o serviço.');
        }

        // Mock: tela local de confirmação (somente fora de produção)
        if (($pag['gateway'] ?? '') === 'mock' && ENVIRONMENT !== 'production') {
            return $this->renderPage('pages/pagamentos/mock_checkout', [
                'title'      => 'Pagar agendamento #' . $agendamentoId,
                'activePage' => 'meus-agendamentos',
                'ag'         => $ag,
                'pagamento'  => $pag,
            ]);
        }

        // Pagamento simulado nunca é aceito em produção
        if (($pag['gateway'] ?? '') === 'mock') {
            return redirect()->to(base_url('agendamentos/' . $agendamentoId))
                ->with('error', 'Link de pagamento indisponível no momento. Tente novamente em alguns minutos.');
        }

        // Cliente escolhe Pix (QR na própria página) ou cartão/outros (página do Mercado Pago ou do Asaas)
        $cliente = model(UsuarioModel::class)->find((int) $ag['cliente_id']);

        return $this->renderPage('pages/pagamentos/escolher', [
            'title'      => 'Pagar agendamento #' . $agendamentoId,
            'activePage' => 'meus-agendamentos',
            'ag'         => $ag,
            'pagamento'  => $pag,
            'gateway'    => (string) $pag['gateway'],
            'cpfSalvo'   => (string) ($cliente['cpf_cnpj'] ?? ''),
        ]);
    }

    /**
     * Carrega agendamento + pagamento do cliente logado (ou admin). Retorna [ag, pag] ou um redirect.
     */
    private function agendamentoDoCliente(int $agendamentoId): array|\CodeIgniter\HTTP\RedirectResponse
    {
        $ag = model(AgendamentoModel::class)->comRelacoes($agendamentoId);
        if ($ag === null) {
            return redirect()->to(base_url('agendamentos'))->with('error', 'Agendamento não encontrado.');
        }
        if ($this->usuarioRole() !== 'admin' && (int) $ag['cliente_id'] !== $this->usuarioId()) {
            return redirect()->to(base_url('dashboard'))->with('error', 'Acesso negado.');
        }
        $pag = model(PagamentoModel::class)->doAgendamento($agendamentoId);
        if ($pag === null || ! in_array($pag['gateway'] ?? '', ['mercadopago', 'asaas'], true)) {
            return redirect()->to(base_url('pagamentos/checkout/' . $agendamentoId));
        }
        if (in_array($pag['status'], ['autorizado', 'capturado'], true)) {
            return redirect()->to(base_url('agendamentos/' . $agendamentoId))
                ->with('success', 'Pagamento confirmado! O prestador já pode aceitar o serviço.');
        }

        return [$ag, $pag];
    }

    /**
     * Gera (ou reaproveita) o Pix e mostra o QR Code.
     */
    public function gerarPix(int $agendamentoId): mixed
    {
        $r = $this->agendamentoDoCliente($agendamentoId);
        if (! is_array($r)) {
            return $r;
        }
        [$ag, $pag] = $r;

        try {
            $cliente = model(UsuarioModel::class)->find((int) $ag['cliente_id']);
            $gw      = PaymentGatewayFactory::paraPagamento($pag);
            if ($gw instanceof AsaasGateway) {
                [$doc, $erro] = $this->documentoDoPagador($cliente);
                if ($erro !== null) {
                    return redirect()->to(base_url('pagamentos/checkout/' . $agendamentoId))->withInput()->with('error', $erro);
                }
                $gw->criarPix($agendamentoId, (int) $ag['cliente_id'], $doc);
            } elseif ($gw instanceof \App\Libraries\Payments\MercadoPagoGateway) {
                $gw->criarPix(
                    $agendamentoId,
                    $cliente['email'] ?? null,
                    config('Servicos')->label((string) $ag['tipo_servico']) . ' — Agendamento #' . $agendamentoId
                );
            } else {
                throw new RuntimeException('Pix indisponível.');
            }
        } catch (RuntimeException $e) {
            log_message('error', 'Pix: {msg}', ['msg' => $e->getMessage()]);

            return redirect()->to(base_url('pagamentos/checkout/' . $agendamentoId))
                ->with('error', 'Não foi possível gerar o Pix agora. Tente novamente ou pague com cartão.');
        }

        return redirect()->to(base_url('pagamentos/pix/' . $agendamentoId));
    }

    public function pix(int $agendamentoId): mixed
    {
        $r = $this->agendamentoDoCliente($agendamentoId);
        if (! is_array($r)) {
            return $r;
        }
        [$ag, $pag] = $r;

        $meta = json_decode((string) ($pag['meta_json'] ?? ''), true) ?: [];
        $pix  = $meta['pix'] ?? null;
        if (! is_array($pix) || empty($pix['qr_code']) || strtotime((string) $pix['expira_em']) <= time()) {
            $redir = redirect()->to(base_url('pagamentos/checkout/' . $agendamentoId));

            return is_array($pix) ? $redir->with('error', 'O Pix expirou. Gere um novo para pagar.') : $redir;
        }

        return $this->renderPage('pages/pagamentos/pix', [
            'title'      => 'Pagar com Pix — agendamento #' . $agendamentoId,
            'activePage' => 'meus-agendamentos',
            'ag'         => $ag,
            'pagamento'  => $pag,
            'pix'        => $pix,
        ]);
    }

    /**
     * Cartão e outros meios: Checkout Pro do Mercado Pago.
     */
    public function cartao(int $agendamentoId): mixed
    {
        $r = $this->agendamentoDoCliente($agendamentoId);
        if (! is_array($r)) {
            return $r;
        }
        [$ag, $pag] = $r;

        if (($pag['gateway'] ?? '') === 'asaas') {
            $cliente = model(UsuarioModel::class)->find((int) $ag['cliente_id']);
            [$doc, $erro] = $this->documentoDoPagador($cliente);
            if ($erro !== null) {
                return redirect()->to(base_url('pagamentos/checkout/' . $agendamentoId))->withInput()->with('error', $erro);
            }
            try {
                $gw = PaymentGatewayFactory::paraPagamento($pag);

                return redirect()->to($gw->urlFatura($agendamentoId, (int) $ag['cliente_id'], $doc));
            } catch (RuntimeException $e) {
                log_message('error', 'Asaas fatura: {msg}', ['msg' => $e->getMessage()]);

                return redirect()->to(base_url('pagamentos/checkout/' . $agendamentoId))
                    ->with('error', 'Não foi possível abrir a página de pagamento agora. Tente o Pix ou aguarde alguns minutos.');
            }
        }

        try {
            if (empty($pag['checkout_url']) || $pag['status'] === 'falhou') {
                $pag = $this->recriarCobranca($ag);
            }
        } catch (RuntimeException $e) {
            log_message('error', 'Checkout: {msg}', ['msg' => $e->getMessage()]);

            return redirect()->to(base_url('pagamentos/checkout/' . $agendamentoId))
                ->with('error', 'Não foi possível abrir o Mercado Pago agora. Tente o Pix ou aguarde alguns minutos.');
        }

        if (! empty($pag['checkout_url'])) {
            return redirect()->to($pag['checkout_url']);
        }

        return redirect()->to(base_url('pagamentos/checkout/' . $agendamentoId))
            ->with('error', 'Link de pagamento indisponível no momento. Tente novamente em alguns minutos.');
    }

    /**
     * Confirma pagamento no gateway mock (cliente clica "Já paguei / simular").
     */
    public function confirmarMock(int $agendamentoId): mixed
    {
        if (ENVIRONMENT === 'production') {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $ag = model(AgendamentoModel::class)->find($agendamentoId);
        if ($ag === null) {
            return redirect()->to(base_url('agendamentos'))->with('error', 'Agendamento não encontrado.');
        }

        $uid  = $this->usuarioId();
        $role = $this->usuarioRole();
        if ($role !== 'admin' && (int) $ag['cliente_id'] !== $uid) {
            return redirect()->to(base_url('dashboard'))->with('error', 'Acesso negado.');
        }

        $pag = model(PagamentoModel::class)->doAgendamento($agendamentoId);
        if ($pag === null || ($pag['gateway'] ?? '') !== 'mock') {
            return redirect()->to(base_url('agendamentos/' . $agendamentoId))
                ->with('error', 'Este pagamento não é mock. Use o checkout do Mercado Pago.');
        }

        $gw = PaymentGatewayFactory::make('mock');
        if ($gw instanceof MockGateway) {
            $gw->confirmarPagamentoMock($agendamentoId);
        }

        return redirect()->to(base_url('agendamentos/' . $agendamentoId))
            ->with('success', 'Pagamento confirmado! O valor está retido na plataforma. O prestador já pode aceitar.');
    }

    /**
     * Retorno do Checkout Pro (success/failure/pending).
     */
    public function retorno(): mixed
    {
        $status    = (string) $this->request->getGet('status');
        $agId      = (int) $this->request->getGet('agendamento');
        $paymentId = $this->request->getGet('payment_id')
            ?? $this->request->getGet('collection_id');

        if ($agId > 0) {
            try {
                // Com ou sem payment_id: busca no MP por external_reference se precisar
                PaymentGatewayFactory::paraPagamento(model(PagamentoModel::class)->doAgendamento($agId))->sincronizarPagamento(
                    $agId,
                    ($paymentId && $paymentId !== 'null') ? (string) $paymentId : null
                );
            } catch (RuntimeException $e) {
                log_message('error', 'MP retorno sync: ' . $e->getMessage());
            }
        }

        $msg = match ($status) {
            'success' => 'Pagamento recebido! A plataforma reteve o valor; o prestador poderá aceitar o serviço.',
            'pending' => 'Pagamento em análise no Mercado Pago. Atualize esta página em instantes.',
            'failure' => 'Pagamento não concluído. Você pode tentar novamente pelo botão Pagar.',
            default   => 'Retorno do pagamento processado.',
        };

        $type = $status === 'failure' ? 'error' : 'success';

        if ($agId > 0) {
            return redirect()->to(base_url('agendamentos/' . $agId))->with($type, $msg);
        }

        return redirect()->to(base_url('dashboard'))->with($type, $msg);
    }

    /**
     * Status do pagamento em JSON, consultado pela tela do agendamento enquanto o pagamento está pendente.
     * Consulta o Mercado Pago no máximo a cada 8 s por agendamento (não depende do webhook).
     */
    public function status(int $agendamentoId): ResponseInterface
    {
        $ag = model(AgendamentoModel::class)->find($agendamentoId);
        $uid  = $this->usuarioId();
        $role = $this->usuarioRole();
        if ($ag === null || ($role !== 'admin' && (int) $ag['cliente_id'] !== $uid && (int) $ag['prestador_id'] !== $uid)) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false]);
        }

        $pag = model(PagamentoModel::class)->doAgendamento($agendamentoId);
        if ($pag !== null && in_array($pag['gateway'] ?? '', ['mercadopago', 'asaas'], true)
            && in_array($pag['status'], ['pendente', 'falhou'], true)
            && (($pag['gateway'] ?? '') === 'mercadopago' || ! empty($pag['gateway_ref']))) {
            $chave = 'mp_status_' . $agendamentoId;
            if (cache($chave) === null) {
                cache()->save($chave, 1, 8);
                try {
                    $pag = PaymentGatewayFactory::paraPagamento($pag)->sincronizarPagamento($agendamentoId) ?? $pag;
                } catch (\Throwable $e) {
                    log_message('error', 'MP status sync: {msg}', ['msg' => $e->getMessage()]);
                }
            }
        }

        $this->response->removeHeader('Cache-Control');

        return $this->response
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON([
                'ok'         => true,
                'pagamento'  => $pag['status'] ?? null,
                'agendamento'=> $ag['status'],
                'pago'       => in_array($pag['status'] ?? '', ['autorizado', 'capturado'], true),
            ]);
    }

    /**
     * Cliente pede re-sincronização do status (útil se webhook não chegou).
     */
    public function sincronizar(int $agendamentoId): mixed
    {
        $ag = model(AgendamentoModel::class)->find($agendamentoId);
        if ($ag === null) {
            return redirect()->to(base_url('agendamentos'))->with('error', 'Agendamento não encontrado.');
        }

        $uid  = $this->usuarioId();
        $role = $this->usuarioRole();
        if ($role !== 'admin' && (int) $ag['cliente_id'] !== $uid && (int) $ag['prestador_id'] !== $uid) {
            return redirect()->to(base_url('dashboard'))->with('error', 'Acesso negado.');
        }

        try {
            $pag = PaymentGatewayFactory::paraPagamento(model(PagamentoModel::class)->doAgendamento($agendamentoId))
                ->sincronizarPagamento($agendamentoId);
            $st  = $pag['status'] ?? 'desconhecido';

            return redirect()->to(base_url('agendamentos/' . $agendamentoId))
                ->with('success', 'Status sincronizado: ' . $st);
        } catch (RuntimeException $e) {
            return redirect()->to(base_url('agendamentos/' . $agendamentoId))
                ->with('error', $e->getMessage());
        }
    }

    /**
     * CPF/CNPJ do pagador: o informado no formulário ou o já salvo no cadastro. Retorna [documento, erro].
     */
    private function documentoDoPagador(?array $cliente): array
    {
        $doc = preg_replace('/\D/', '', (string) ($this->request->getPost('cpf_cnpj') ?? ''));
        if ($doc === '') {
            $doc = (string) ($cliente['cpf_cnpj'] ?? '');
        }
        if ($doc === '') {
            return [null, 'Informe seu CPF para pagar.'];
        }
        [$ok, $erro] = PixChave::normalizar(strlen($doc) === 14 ? 'cnpj' : 'cpf', $doc);

        return $erro !== null ? [null, str_replace(' da chave Pix', '', $erro)] : [$ok, null];
    }

    private function recriarCobranca(array $ag): array
    {
        $cliente = model(UsuarioModel::class)->find((int) $ag['cliente_id']);
        $tipoLbl = config('Servicos')->label((string) $ag['tipo_servico']);
        $gw      = PaymentGatewayFactory::make();

        return $gw->criarCobranca([
            'agendamento_id'     => (int) $ag['id'],
            'valor_bruto'        => (float) $ag['valor_total'],
            'comissao'           => (float) $ag['comissao_valor'],
            'liquido'            => (float) $ag['valor_prestador'],
            'descricao'          => $tipoLbl . ' — Agendamento #' . $ag['id'],
            'payer_email'        => $cliente['email'] ?? null,
        ]);
    }
}

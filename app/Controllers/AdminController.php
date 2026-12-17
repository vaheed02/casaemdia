<?php

namespace App\Controllers;

use App\Libraries\AgendamentoService;
use App\Libraries\Payments\PaymentGatewayFactory;
use App\Models\ConfiguracaoModel;
use App\Models\PagamentoModel;
use App\Models\UsuarioModel;
use Config\MercadoPago;
use RuntimeException;

class AdminController extends BaseController
{
    public function usuarios(): string
    {
        $this->exigeRole('admin');

        return $this->renderPage('pages/admin/usuarios', [
            'title'      => 'Usuários',
            'activePage' => 'admin-usuarios',
            'usuarios'   => model(UsuarioModel::class)->orderBy('nome')->findAll(),
        ]);
    }

    public function pagamentos(): string
    {
        $this->exigeRole('admin');
        $mp = config(MercadoPago::class);

        // Pix de repasse em andamento no Asaas: atualiza antes de mostrar (o webhook pode não ter chegado)
        $emAndamento = model(PagamentoModel::class)->where('gateway', 'asaas')->where('payout_status', 'processando')
            ->where('payout_ref IS NOT NULL', null, false)->findAll(10);
        if ($emAndamento !== []) {
            try {
                $gw = PaymentGatewayFactory::make('asaas');
                foreach ($emAndamento as $p) {
                    $gw->sincronizarRepasse((int) $p['id']);
                }
            } catch (\Throwable $e) {
                log_message('error', 'Asaas repasses: {msg}', ['msg' => $e->getMessage()]);
            }
        }
        // Devolução pedida: confere se o dinheiro voltou mesmo ao cliente
        $devolvendo = model(PagamentoModel::class)->where('gateway', 'asaas')->where('status', 'estornado')
            ->where('mp_status', 'REFUND_REQUESTED')->where('gateway_ref IS NOT NULL', null, false)->findAll(10);
        foreach ($devolvendo as $p) {
            try {
                PaymentGatewayFactory::make('asaas')->sincronizarPagamento((int) $p['agendamento_id']);
            } catch (\Throwable $e) {
                log_message('error', 'Asaas devoluções: {msg}', ['msg' => $e->getMessage()]);
            }
        }
        $gatewayAtivo = PaymentGatewayFactory::driverAtivo();

        return $this->renderPage('pages/admin/pagamentos', [
            'gatewayAtivo' => $gatewayAtivo,
            'title'      => 'Pagamentos',
            'activePage' => 'admin-pagamentos',
            'lista'      => model(PagamentoModel::class)->listarComDetalhes(),
            'totais'     => model(PagamentoModel::class)->totaisPlataforma(),
            'aRepassar'  => model(PagamentoModel::class)->aRepassar(),
            'aLiberar'   => model(PagamentoModel::class)->aguardandoLiberacao(),
            'mpDriver'   => $mp->driver,
            'mpOk'       => $mp->isConfigured(),
        ]);
    }

    /**
     * Controle financeiro das comissões: período (mês), totais, conferência com a conta MP,
     * resumo por prestador, extrato e exportação CSV.
     */
    public function comissoes(): mixed
    {
        $this->exigeRole('admin');
        $cfg = model(ConfiguracaoModel::class);
        $pg  = model(PagamentoModel::class);

        $mes = (string) $this->request->getGet('mes');
        if ($mes === '') {
            $mes = date('Y-m');
        }
        $ini = $fim = null;
        if ($mes !== 'todos') {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
                $mes = date('Y-m');
            }
            $ini = $mes . '-01';
            $fim = date('Y-m-t', strtotime($ini));
        }

        $extrato = $pg->extrato($ini, $fim);

        if ($this->request->getGet('formato') === 'csv') {
            return $this->extratoCsv($extrato, $mes);
        }

        return $this->renderPage('pages/admin/comissoes', [
            'title'      => 'Comissões e financeiro',
            'activePage' => 'admin-comissao',
            'mes'        => $mes,
            'totais'     => $pg->totaisPlataforma($ini, $fim),
            'geral'      => $pg->totaisPlataforma(),
            'prestadores'=> $pg->porPrestador($ini, $fim),
            'lista'      => $extrato,
            'pct'        => $cfg->comissaoPercentual(),
        ]);
    }

    private function extratoCsv(array $linhas, string $mes): \CodeIgniter\HTTP\ResponseInterface
    {
        $n   = static fn ($v) => number_format((float) $v, 2, ',', '');
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // BOM para o Excel abrir acentos
        fputcsv($out, ['Data pagamento', 'Agendamento', 'Cliente', 'Prestador', 'Valor pago', 'Taxa Mercado Pago',
            'Comissão plataforma', 'Líquido prestador', 'Situação', 'Repasse em', 'Ref. repasse'], ';');
        foreach ($linhas as $l) {
            $sit = ($l['payout_status'] ?? '') === 'pago' ? 'Repassado / comissão creditada'
                : (($l['status'] ?? '') === 'capturado' ? 'Aguardando repasse' : 'Serviço em andamento');
            fputcsv($out, [
                date('d/m/Y H:i', strtotime((string) $l['data_pagamento'])), $l['agendamento_id'], $l['cliente_nome'], $l['prestador_nome'],
                $n($l['valor_bruto']), $n($l['taxa_gateway'] ?? 0), $n($l['valor_comissao']), $n($l['valor_liquido_prestador']), $sit,
                ! empty($l['payout_em']) ? date('d/m/Y H:i', strtotime((string) $l['payout_em'])) : '', $l['payout_ref'] ?? '',
            ], ';');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="extrato-casaemdia-' . $mes . '.csv"')
            ->setBody($csv);
    }

    public function salvarComissao(): mixed
    {
        $this->exigeRole('admin');

        $pct = (float) str_replace(',', '.', (string) $this->request->getPost('comissao_percentual'));
        if ($pct < 0 || $pct > 90) {
            return redirect()->back()->with('error', 'Informe um percentual entre 0 e 90.');
        }

        model(ConfiguracaoModel::class)->salvarValor('comissao_percentual', (string) $pct);

        return redirect()->to(base_url('admin/comissoes'))
            ->with('success', 'Comissão padrão atualizada para ' . number_format($pct, 2, ',', '.') . '%. Novos agendamentos usarão este valor.');
    }

    /**
     * Admin define líquido e comissão e registra o repasse:
     * o líquido vai para o prestador e a comissão é creditada à plataforma.
     */
    public function repassar(int $pagamentoId): mixed
    {
        $this->exigeRole('admin');

        $pagModel = model(PagamentoModel::class);
        $pag      = $pagModel->find($pagamentoId);
        if ($pag === null || $pag['status'] !== 'capturado' || ! in_array($pag['payout_status'] ?? '', ['pendente', 'falhou'], true)) {
            return redirect()->back()->with('error', 'Só é possível repassar pagamentos capturados e com repasse pendente.');
        }

        $num = static function ($v): ?float {
            $v = trim((string) $v);
            if ($v === '') {
                return null;
            }
            $v = str_contains($v, ',') ? str_replace(['.', ','], ['', '.'], $v) : $v;

            return is_numeric($v) ? round((float) $v, 2) : null;
        };

        $bruto    = round((float) $pag['valor_bruto'], 2);
        $liquido  = $num($this->request->getPost('liquido')) ?? round((float) $pag['valor_liquido_prestador'], 2);
        $comissao = $num($this->request->getPost('comissao')) ?? round((float) $pag['valor_comissao'], 2);

        if ($liquido < 0 || $comissao < 0) {
            return redirect()->back()->with('error', 'Líquido e comissão não podem ser negativos.');
        }
        if (abs(($liquido + $comissao) - $bruto) > 0.009) {
            return redirect()->back()->with('error', sprintf(
                'Líquido (R$ %s) + comissão (R$ %s) precisa somar o valor pago (R$ %s).',
                number_format($liquido, 2, ',', '.'),
                number_format($comissao, 2, ',', '.'),
                number_format($bruto, 2, ',', '.')
            ));
        }

        $nota = trim((string) $this->request->getPost('nota'));
        $ref  = trim((string) $this->request->getPost('ref'));
        $ajustado = abs($liquido - (float) $pag['valor_liquido_prestador']) > 0.009;

        if (($pag['gateway'] ?? '') === 'asaas') {
            return $this->repassarPeloAsaas($pag, $liquido, $comissao);
        }

        $db = \Config\Database::connect();
        $db->transStart();

        // Valores definidos pelo admin passam a valer no pagamento e no agendamento
        $pagModel->update($pagamentoId, [
            'valor_liquido_prestador' => $liquido,
            'valor_comissao'          => $comissao,
        ]);
        model(\App\Models\AgendamentoModel::class)->update((int) $pag['agendamento_id'], [
            'valor_prestador'     => $liquido,
            'comissao_valor'      => $comissao,
            'comissao_percentual' => $bruto > 0 ? round($comissao / $bruto * 100, 2) : 0,
        ]);

        try {
            $ok = PaymentGatewayFactory::paraPagamento($pag)->registrarRepasse($pagamentoId, [
                'nota' => $nota !== '' ? $nota : ($ajustado ? 'Valores ajustados pelo admin no repasse.' : null),
                'ref'  => $ref !== '' ? $ref : null,
            ]);
        } catch (RuntimeException $e) {
            $db->transRollback();

            return redirect()->back()->with('error', $e->getMessage());
        }
        if ($ok === null) {
            $db->transRollback();

            return redirect()->back()->with('error', 'Só é possível repassar pagamentos capturados e com repasse pendente.');
        }

        $pagModel->update($pagamentoId, [
            'comissao_creditada_em' => date('Y-m-d H:i:s'),
            'repasse_admin_id'      => $this->usuarioId(),
        ]);
        $db->transComplete();

        if (! $db->transStatus()) {
            return redirect()->back()->with('error', 'Não foi possível registrar o repasse. Tente novamente.');
        }

        return redirect()->to(base_url('admin/pagamentos'))->with('success', sprintf(
            'Repasse #%d registrado: R$ %s para o prestador e R$ %s de comissão creditada à plataforma.',
            $pagamentoId,
            number_format($liquido, 2, ',', '.'),
            number_format($comissao, 2, ',', '.')
        ));
    }

    /**
     * Asaas: grava os valores definidos pelo admin e envia o líquido por Pix à chave do prestador.
     * A comissão é creditada quando o Asaas confirma a transferência.
     */
    private function repassarPeloAsaas(array $pag, float $liquido, float $comissao): mixed
    {
        $pagamentoId = (int) $pag['id'];
        $bruto       = round((float) $pag['valor_bruto'], 2);
        $prest = \Config\Database::connect()->table('agendamentos a')
            ->select('pf.pix_tipo, pf.pix_chave, u.nome')
            ->join('perfis_prestador pf', 'pf.usuario_id = a.prestador_id', 'left')
            ->join('usuarios u', 'u.id = a.prestador_id', 'left')
            ->where('a.id', (int) $pag['agendamento_id'])
            ->get()->getRowArray();
        if (empty($prest['pix_chave']) || empty($prest['pix_tipo'])) {
            return redirect()->back()->with('error', 'O prestador ainda não cadastrou a chave Pix no perfil. Peça para ele cadastrar antes do repasse.');
        }

        model(PagamentoModel::class)->update($pagamentoId, [
            'valor_liquido_prestador' => $liquido,
            'valor_comissao'          => $comissao,
            'repasse_admin_id'        => $this->usuarioId(),
        ]);
        model(\App\Models\AgendamentoModel::class)->update((int) $pag['agendamento_id'], [
            'valor_prestador'     => $liquido,
            'comissao_valor'      => $comissao,
            'comissao_percentual' => $bruto > 0 ? round($comissao / $bruto * 100, 2) : 0,
        ]);

        try {
            $gw = PaymentGatewayFactory::make('asaas');
            if (! $gw instanceof \App\Libraries\Payments\AsaasGateway) {
                throw new RuntimeException('Asaas indisponível.');
            }
            $r = $gw->transferirPix(
                $pagamentoId,
                (string) $prest['pix_tipo'],
                (string) $prest['pix_chave'],
                $liquido,
                'Repasse Casa em Dia - agendamento #' . $pag['agendamento_id']
            );
        } catch (RuntimeException $e) {
            log_message('error', 'Repasse Asaas #{id}: {msg}', ['id' => $pagamentoId, 'msg' => $e->getMessage()]);

            return redirect()->to(base_url('admin/pagamentos'))->with('error', $e->getMessage());
        }

        $valor = 'R$ ' . number_format($liquido, 2, ',', '.');
        if (($r['payout_status'] ?? '') === 'pago') {
            return redirect()->to(base_url('admin/pagamentos'))->with('success', sprintf(
                'Pix de %s enviado a %s. Comissão de R$ %s creditada à plataforma.',
                $valor, $prest['nome'], number_format($comissao, 2, ',', '.')
            ));
        }

        return redirect()->to(base_url('admin/pagamentos'))->with('success', sprintf(
            'Pix de %s para %s enviado ao Asaas. %s',
            $valor, $prest['nome'], (string) ($r['payout_nota'] ?? '')
        ));
    }

    /**
     * Atualiza o status do Pix de repasse enviado pelo Asaas.
     */
    public function repasseStatus(int $pagamentoId): mixed
    {
        $this->exigeRole('admin');
        $pag = model(PagamentoModel::class)->find($pagamentoId);
        if ($pag === null || ($pag['gateway'] ?? '') !== 'asaas') {
            return redirect()->back()->with('error', 'Pagamento não encontrado.');
        }

        try {
            $gw = PaymentGatewayFactory::make('asaas');
            $r  = $gw instanceof \App\Libraries\Payments\AsaasGateway ? $gw->sincronizarRepasse($pagamentoId) : $pag;
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->to(base_url('admin/pagamentos'))->with(
            ($r['payout_status'] ?? '') === 'falhou' ? 'error' : 'success',
            'Repasse #' . $pagamentoId . ': ' . ($r['payout_nota'] ?? 'sem novidades.')
        );
    }

    public function sincronizar(int $pagamentoId): mixed
    {
        $this->exigeRole('admin');
        $pag = model(PagamentoModel::class)->find($pagamentoId);
        if ($pag === null) {
            return redirect()->back()->with('error', 'Pagamento não encontrado.');
        }

        try {
            $updated = PaymentGatewayFactory::paraPagamento($pag)->sincronizarPagamento(
                (int) $pag['agendamento_id'],
                $pag['mp_payment_id'] ?: null
            );
            $st = $updated['status'] ?? '?';
            $mp = $updated['mp_status'] ?? '';

            return redirect()->back()->with(
                'success',
                'Sincronizado com ' . (($pag['gateway'] ?? '') === 'asaas' ? 'o Asaas' : 'o Mercado Pago') . '. Status: ' . $st
                . ($mp !== '' ? ' · MP ' . $mp : '')
                . (! empty($updated['mp_payment_id']) ? ' · pay ' . $updated['mp_payment_id'] : '')
            );
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Admin confirma serviço + envia para fila de repasse (quando o cliente não confirma ou o webhook falhou).
     */
    /**
     * Devolve ao cliente o valor de um agendamento cancelado cuja devolução não aconteceu.
     */
    public function devolver(int $pagamentoId): mixed
    {
        $this->exigeRole('admin');
        $pag = model(PagamentoModel::class)->find($pagamentoId);
        $ag  = $pag === null ? null : model(\App\Models\AgendamentoModel::class)->find((int) $pag['agendamento_id']);
        if ($pag === null || $ag === null || ($pag['gateway'] ?? '') !== 'asaas' || $pag['status'] !== 'autorizado'
            || ! in_array($ag['status'], ['cancelado', 'rejeitado'], true)) {
            return redirect()->back()->with('error', 'Só é possível devolver pagamentos aprovados de agendamentos cancelados.');
        }

        try {
            PaymentGatewayFactory::make('asaas')->estornar((int) $pag['agendamento_id']);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', 'O Asaas não aceitou a devolução: ' . $e->getMessage());
        }

        return redirect()->to(base_url('admin/pagamentos'))->with(
            'success',
            'Devolução do agendamento #' . $pag['agendamento_id'] . ' pedida ao Asaas. Abra esta tela de novo em 1 minuto para conferir.'
        );
    }

    public function liberar(int $pagamentoId): mixed
    {
        $this->exigeRole('admin');
        $pag = model(PagamentoModel::class)->find($pagamentoId);
        if ($pag === null) {
            return redirect()->back()->with('error', 'Pagamento não encontrado.');
        }

        try {
            (new AgendamentoService())->adminLiberarRepasse((int) $pag['agendamento_id']);

            return redirect()->to(base_url('admin/pagamentos'))
                ->with('success', 'Agendamento #' . $pag['agendamento_id'] . ' liberado: comissão retida e líquido na fila de repasse.');
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}

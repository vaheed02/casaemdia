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

        return $this->renderPage('pages/admin/pagamentos', [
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
        if ($pag === null || $pag['status'] !== 'capturado' || ($pag['payout_status'] ?? '') === 'pago') {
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
            $ok = PaymentGatewayFactory::make()->registrarRepasse($pagamentoId, [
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

    public function sincronizar(int $pagamentoId): mixed
    {
        $this->exigeRole('admin');
        $pag = model(PagamentoModel::class)->find($pagamentoId);
        if ($pag === null) {
            return redirect()->back()->with('error', 'Pagamento não encontrado.');
        }

        try {
            $updated = PaymentGatewayFactory::make()->sincronizarPagamento(
                (int) $pag['agendamento_id'],
                $pag['mp_payment_id'] ?: null
            );
            $st = $updated['status'] ?? '?';
            $mp = $updated['mp_status'] ?? '';

            return redirect()->back()->with(
                'success',
                'Sincronizado com o Mercado Pago (sem precisar de webhook). Status: ' . $st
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

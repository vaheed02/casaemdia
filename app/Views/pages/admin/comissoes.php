<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$fmt = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
$t   = $totais;
$meses = ['01' => 'jan', '02' => 'fev', '03' => 'mar', '04' => 'abr', '05' => 'mai', '06' => 'jun',
          '07' => 'jul', '08' => 'ago', '09' => 'set', '10' => 'out', '11' => 'nov', '12' => 'dez'];
$rotuloMes = $mes === 'todos' ? 'todo o período' : ($meses[substr($mes, 5, 2)] . '/' . substr($mes, 0, 4));
$opcoesMes = [];
for ($i = 0; $i < 12; $i++) {
    $opcoesMes[] = date('Y-m', strtotime(date('Y-m-01') . " -{$i} months"));
}
?>
<section class="view active">
  <div class="page-title-row">
    <div class="t">
      <h2>Comissões e financeiro</h2>
      <p>Controle do que entrou na conta de pagamentos, do que é dos prestadores e do que é da plataforma.</p>
    </div>
    <form method="get" class="btn-row fin-filtro">
      <select class="input" name="mes" onchange="this.form.submit()" aria-label="Período">
        <?php foreach ($opcoesMes as $m): ?>
          <option value="<?= $m ?>" <?= $m === $mes ? 'selected' : '' ?>><?= $meses[substr($m, 5, 2)] . '/' . substr($m, 0, 4) ?></option>
        <?php endforeach; ?>
        <option value="todos" <?= $mes === 'todos' ? 'selected' : '' ?>>Todo o período</option>
      </select>
      <a class="btn btn-ghost" href="<?= base_url('admin/comissoes?mes=' . $mes . '&formato=csv') ?>">Exportar CSV</a>
    </form>
  </div>

  <h3 class="fin-secao">Comissão da plataforma · <?= esc($rotuloMes) ?></h3>
  <div class="stats">
    <div class="stat" style="--accent:var(--imbel-emerald);--accent-bg:#ecfdf5">
      <div class="num"><?= $fmt($t['comissao_creditada']) ?></div>
      <div class="lbl">Creditada (repasses feitos · <?= (int) $t['qtd_repassado'] ?>)</div>
    </div>
    <div class="stat" style="--accent:var(--amber);--accent-bg:var(--amber-bg)">
      <div class="num"><?= $fmt($t['comissao_a_creditar']) ?></div>
      <div class="lbl">A creditar (aguardando repasse · <?= (int) $t['qtd_a_repassar'] ?>)</div>
    </div>
    <div class="stat" style="--accent:var(--imbel-navy);--accent-bg:#e8eef5">
      <div class="num"><?= $fmt($t['comissao_em_andamento']) ?></div>
      <div class="lbl">Prevista (serviços em andamento)</div>
    </div>
    <div class="stat" style="--accent:var(--teal);--accent-bg:var(--teal-bg)">
      <div class="num"><?= $fmt($t['lucro_liquido']) ?></div>
      <div class="lbl">Lucro líquido (creditada − taxas <?= $fmt($t['taxas_creditadas'] + $t['taxas_devolvidos']) ?>)</div>
    </div>
  </div>

  <div class="panel" style="margin:16px 0">
    <div class="panel-head"><h3>Conferência com a conta de pagamentos · <?= esc($rotuloMes) ?></h3></div>
    <div class="panel-body">
      <table class="fin-conf">
        <tr><td>Recebido dos clientes (<?= (int) $t['qtd'] ?> pagamento<?= (int) $t['qtd'] === 1 ? '' : 's' ?>)</td><td class="money">+ <?= $fmt($t['recebido']) ?></td></tr>
        <tr><td>Taxas dos pagamentos</td><td class="money neg">− <?= $fmt($t['taxas']) ?></td></tr>
        <?php if ($t['taxas_devolvidos'] > 0): ?>
        <tr><td>Taxas de Pix devolvidos ao cliente (não voltam)</td><td class="money neg">− <?= $fmt($t['taxas_devolvidos']) ?></td></tr>
        <?php endif; ?>
        <tr><td>Repassado aos prestadores</td><td class="money neg">− <?= $fmt($t['repassado']) ?></td></tr>
        <tr class="fin-total"><td>Deve estar na conta de pagamentos</td><td class="money"><?= $fmt($t['saldo_esperado_mp']) ?></td></tr>
        <tr class="fin-sub"><td>↳ dos prestadores (a repassar <?= $fmt($t['a_repassar']) ?> + em andamento <?= $fmt($t['liquido_em_andamento']) ?>)</td><td class="money"><?= $fmt($t['saldo_prestadores']) ?></td></tr>
        <tr class="fin-sub"><td>↳ da plataforma (comissões − taxas)</td><td class="money"><?= $fmt($t['saldo_plataforma']) ?></td></tr>
      </table>
      <p class="hint" style="margin-top:10px">
        O valor inteiro entra numa conta só; a divisão entre prestador e plataforma é feita aqui.
        Esta conferência soma os pagamentos do Asaas e do Mercado Pago. O extrato da conta mostra o valor cheio:
        use esta tela para saber quanto do saldo é de cada um.
      </p>
    </div>
  </div>

  <div class="panel" style="margin-bottom:16px">
    <div class="panel-head"><h3>Por prestador · <?= esc($rotuloMes) ?></h3></div>
    <div class="tbl-wrap">
      <table>
        <thead><tr><th>Prestador</th><th>Serviços</th><th>Repassado</th><th>A repassar</th><th>Em andamento</th><th>Comissão gerada</th></tr></thead>
        <tbody>
          <?php foreach ($prestadores as $p): ?>
            <tr>
              <td><?= esc($p['prestador_nome']) ?><br><small style="color:var(--ink-500)"><?= $p['pix_chave'] ? 'Pix ' . esc(\App\Libraries\PixChave::rotulo($p['pix_tipo'])) . ': ' . esc(\App\Libraries\PixChave::formatar($p['pix_tipo'], $p['pix_chave'])) : 'sem chave Pix' ?></small></td>
              <td><?= (int) $p['qtd'] ?></td>
              <td class="money"><?= $fmt($p['repassado']) ?></td>
              <td class="money"><?= (float) $p['a_repassar'] > 0 ? '<b>' . $fmt($p['a_repassar']) . '</b>' : $fmt(0) ?></td>
              <td class="money"><?= $fmt($p['em_andamento']) ?></td>
              <td class="money"><?= $fmt($p['comissao']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($prestadores)): ?>
            <tr><td colspan="6" style="text-align:center;color:var(--ink-500)">Nenhum pagamento no período.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="panel" style="margin-bottom:16px">
    <div class="panel-head"><h3>Extrato · <?= esc($rotuloMes) ?></h3></div>
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr><th>Data</th><th>Agend.</th><th>Prestador</th><th>Pago</th><th>Taxa</th><th>Comissão</th><th>Líquido prestador</th><th>Situação</th></tr>
        </thead>
        <tbody>
          <?php foreach ($lista as $p): ?>
            <tr>
              <td><?= esc(date('d/m/Y', strtotime((string) $p['data_pagamento']))) ?></td>
              <td><a href="<?= base_url('agendamentos/' . $p['agendamento_id']) ?>">#<?= (int) $p['agendamento_id'] ?></a></td>
              <td><?= esc($p['prestador_nome']) ?></td>
              <td class="money"><?= $fmt($p['valor_bruto']) ?></td>
              <td class="money"><?= $fmt($p['taxa_gateway'] ?? 0) ?></td>
              <td class="money"><b><?= $fmt($p['valor_comissao']) ?></b></td>
              <td class="money"><?= $fmt($p['valor_liquido_prestador']) ?></td>
              <td>
                <?php if (($p['payout_status'] ?? '') === 'pago'): ?>
                  <span class="tag green">comissão creditada</span>
                  <small style="color:var(--ink-500);display:block"><?= ! empty($p['payout_em']) ? 'repasse ' . esc(date('d/m H:i', strtotime((string) $p['payout_em']))) : '' ?></small>
                <?php elseif ($p['status'] === 'capturado'): ?>
                  <span class="tag amber">aguardando repasse</span>
                <?php else: ?>
                  <span class="tag blue">serviço em andamento</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($lista)): ?>
            <tr><td colspan="8" style="text-align:center;color:var(--ink-500)">Nenhum pagamento no período.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="panel">
    <div class="panel-head"><h3>Percentual de comissão</h3></div>
    <div class="panel-body">
      <form method="post" action="<?= base_url('admin/comissoes') ?>" class="grid-2" style="align-items:end">
        <?= csrf_field() ?>
        <div class="field" style="margin:0">
          <label>Comissão padrão sobre novos serviços (%)</label>
          <input class="input" type="number" name="comissao_percentual" inputmode="decimal" min="0" max="90" step="0.01"
            value="<?= esc(number_format((float) $pct, 2, '.', '')) ?>" required>
          <p class="hint">Aplicada no momento do agendamento. Para um serviço já feito, ajuste a comissão na fila de repasses.</p>
        </div>
        <div>
          <button class="btn btn-green" type="submit">Salvar comissão</button>
        </div>
      </form>
      <p class="hint" style="margin-top:10px">Desde o início: <?= $fmt($geral['comissao_creditada']) ?> creditados · <?= $fmt($geral['comissao_a_creditar']) ?> a creditar · lucro líquido <?= $fmt($geral['lucro_liquido']) ?>.</p>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php $fmt = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); ?>
<section class="view active">
  <div class="page-title-row">
    <div class="t">
      <h2>Ganhos</h2>
      <p>O valor só conta como recebido depois que a plataforma registra o repasse para você.</p>
    </div>
  </div>
  <div class="stats">
    <div class="stat" style="--accent:var(--imbel-emerald);--accent-bg:#ecfdf5">
      <div class="num"><?= $fmt($resumo['total_recebido'] ?? 0) ?></div>
      <div class="lbl">Recebido (repasses feitos)</div>
    </div>
    <div class="stat" style="--accent:var(--amber);--accent-bg:var(--amber-bg)">
      <div class="num"><?= $fmt($resumo['a_receber'] ?? 0) ?></div>
      <div class="lbl">A receber (aguardando repasse)</div>
    </div>
    <div class="stat" style="--accent:var(--imbel-navy);--accent-bg:#e8eef5">
      <div class="num"><?= $fmt($resumo['em_andamento'] ?? 0) ?></div>
      <div class="lbl">Serviços pagos em andamento</div>
    </div>
    <div class="stat" style="--accent:var(--imbel-gold);--accent-bg:#fbf1dc">
      <div class="num"><?= $fmt($resumo['total_comissao'] ?? 0) ?></div>
      <div class="lbl">Comissão da plataforma</div>
    </div>
  </div>
  <div class="panel">
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr>
            <th>Agendamento</th>
            <th>Cliente</th>
            <th>Tipo</th>
            <th>Data</th>
            <th>Bruto</th>
            <th>Comissão</th>
            <th>Líquido</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($lista as $p): ?>
            <tr>
              <td><a href="<?= base_url('agendamentos/' . $p['agendamento_id']) ?>">#<?= (int) $p['agendamento_id'] ?></a></td>
              <td><?= esc($p['cliente_nome']) ?></td>
              <td><?= esc($tiposServico[$p['tipo_servico']]['label'] ?? $p['tipo_servico']) ?></td>
              <td><?= esc(date('d/m/Y', strtotime($p['data_servico']))) ?></td>
              <td class="money"><?= $fmt($p['valor_bruto']) ?></td>
              <td class="money"><?= $fmt($p['valor_comissao']) ?></td>
              <td class="money"><?= $fmt($p['valor_liquido_prestador']) ?></td>
              <td>
                <?php if (($p['payout_status'] ?? '') === 'pago'): ?>
                  <span class="tag green">recebido</span>
                  <?php if (! empty($p['payout_em'])): ?><small style="display:block;color:var(--ink-500)"><?= esc(date('d/m/Y', strtotime((string) $p['payout_em']))) ?></small><?php endif; ?>
                <?php elseif ($p['status'] === 'capturado'): ?>
                  <span class="tag amber">a receber</span>
                  <?php if ($libera = \App\Libraries\Payments\AsaasGateway::dataLiberacao($p)): ?><small style="display:block;color:var(--ink-500)">cartão: a partir de <?= esc(date('d/m/Y', strtotime($libera))) ?></small><?php endif; ?>
                <?php elseif ($p['status'] === 'autorizado'): ?>
                  <span class="tag blue">serviço em andamento</span>
                <?php else: ?>
                  <span class="tag"><?= esc($p['status'] === 'pendente' ? 'aguardando pagamento do cliente' : $p['status']) ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($lista)): ?>
            <tr><td colspan="8" style="text-align:center;color:var(--ink-500)">Nenhum pagamento ainda.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php $fmt = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); ?>
<section class="view active">
  <div class="page-title-row">
    <div class="t">
      <h2>Comissões da plataforma</h2>
      <p>A comissão é creditada à plataforma quando o admin registra o repasse do líquido ao prestador.</p>
    </div>
  </div>

  <div class="panel" style="margin-bottom:16px">
    <div class="panel-body">
      <form method="post" action="<?= base_url('admin/comissoes') ?>" class="grid-2" style="align-items:end">
        <?= csrf_field() ?>
        <div class="field" style="margin:0">
          <label>Comissão padrão sobre novos serviços (%)</label>
          <input class="input" type="number" name="comissao_percentual" inputmode="decimal" min="0" max="90" step="0.01"
            value="<?= esc(number_format((float) $pct, 2, '.', '')) ?>" required>
          <p class="hint">Aplicada no momento do agendamento (não altera serviços já criados).</p>
        </div>
        <div>
          <button class="btn btn-green" type="submit">Salvar comissão</button>
        </div>
      </form>
    </div>
  </div>

  <div class="stats">
    <div class="stat" style="--accent:var(--imbel-emerald);--accent-bg:#ecfdf5">
      <div class="num"><?= $fmt($totais['comissao_creditada'] ?? 0) ?></div>
      <div class="lbl">Comissão creditada à plataforma</div>
    </div>
    <div class="stat" style="--accent:var(--amber);--accent-bg:var(--amber-bg)">
      <div class="num"><?= $fmt($totais['comissao_a_creditar'] ?? 0) ?></div>
      <div class="lbl">A creditar (repasse pendente)</div>
    </div>
    <div class="stat" style="--accent:var(--imbel-navy);--accent-bg:#e8eef5">
      <div class="num"><?= (int) ($totais['qtd'] ?? 0) ?></div>
      <div class="lbl">Serviços faturados</div>
    </div>
    <div class="stat" style="--accent:var(--amber);--accent-bg:var(--amber-bg)">
      <div class="num"><?= number_format((float) $pct, 2, ',', '.') ?>%</div>
      <div class="lbl">Percentual atual</div>
    </div>
  </div>

  <div class="panel">
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr>
            <th>Agend.</th>
            <th>Cliente</th>
            <th>Prestador</th>
            <th>Bruto</th>
            <th>Comissão</th>
            <th>Situação</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($lista as $p): ?>
            <tr>
              <td><a href="<?= base_url('agendamentos/' . $p['agendamento_id']) ?>">#<?= (int) $p['agendamento_id'] ?></a></td>
              <td><?= esc($p['cliente_nome']) ?></td>
              <td><?= esc($p['prestador_nome']) ?></td>
              <td class="money"><?= $fmt($p['valor_bruto']) ?></td>
              <td class="money"><?= $fmt($p['valor_comissao']) ?></td>
              <td>
                <?php if (($p['payout_status'] ?? '') === 'pago'): ?>
                  <span class="tag green">creditada</span>
                  <small style="color:var(--ink-500)"><?= ! empty($p['comissao_creditada_em']) ? esc(date('d/m/Y H:i', strtotime($p['comissao_creditada_em']))) : '' ?></small>
                <?php else: ?>
                  <span class="tag gold">aguardando repasse</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($lista)): ?>
            <tr><td colspan="6" style="text-align:center;color:var(--ink-500)">Nenhuma comissão ainda.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

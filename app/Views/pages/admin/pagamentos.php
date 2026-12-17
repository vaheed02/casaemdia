<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$fmt = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
$tagPag = static function (string $s): string {
    return match ($s) {
        'capturado'  => 'green',
        'autorizado' => 'gold',
        'pendente'   => 'blue',
        'estornado', 'falhou' => 'red',
        default      => 'gray',
    };
};
?>
<section class="view active">
  <div class="page-title-row">
    <div class="t">
      <h2>Pagamentos & repasses</h2>
      <p>
        <?php if (($gatewayAtivo ?? '') === 'asaas'): ?>
          Asaas <span class="tag green">ativo</span> — cobranças e Pix de repasse pelo Asaas
        <?php elseif (! empty($mpOk)): ?>
          Mercado Pago <span class="tag green">configurado</span>
        <?php else: ?>
          <span class="tag gold">Mercado Pago não configurado</span> — pagamentos indisponíveis
        <?php endif; ?>
      </p>
    </div>
  </div>

  <div class="stats">
    <div class="stat" style="--accent:var(--imbel-navy);--accent-bg:#e8eef5">
      <div class="num"><?= $fmt($totais['retido_aguardando_servico'] ?? 0) ?></div>
      <div class="lbl">Pago, serviço em andamento</div>
    </div>
    <div class="stat" style="--accent:var(--amber);--accent-bg:var(--amber-bg)">
      <div class="num"><?= $fmt($totais['a_repassar'] ?? 0) ?></div>
      <div class="lbl">A repassar aos prestadores (<?= (int) ($totais['qtd_a_repassar'] ?? 0) ?>)</div>
    </div>
    <div class="stat" style="--accent:var(--teal);--accent-bg:var(--teal-bg)">
      <div class="num"><?= $fmt($totais['repassado'] ?? 0) ?></div>
      <div class="lbl">Já repassado aos prestadores</div>
    </div>
    <a class="stat" href="<?= base_url('admin/comissoes?mes=todos') ?>" style="--accent:var(--imbel-emerald);--accent-bg:#ecfdf5;text-decoration:none;color:inherit">
      <div class="num"><?= $fmt($totais['comissao_creditada'] ?? 0) ?></div>
      <div class="lbl">Comissão creditada · ver financeiro →</div>
    </a>
  </div>

  <div class="panel" style="margin-bottom:16px;border-color:var(--amber)">
    <div class="panel-body" style="font-size:13px;line-height:1.55;color:var(--ink-700)">
      <strong>Como funciona:</strong>
      <ol style="margin:8px 0 0 18px">
        <li>Cliente paga (Pix ou cartão) → o valor inteiro entra na conta <?= ($gatewayAtivo ?? '') === 'asaas' ? 'Asaas' : 'Mercado Pago' ?> da plataforma.</li>
        <li>Prestador aceita → inicia → conclui.</li>
        <li>Cliente confirma o serviço <strong>ou</strong> o admin clica em <strong>Liberar repasse</strong> → entra na <strong>fila de repasses</strong>.</li>
        <?php if (($gatewayAtivo ?? '') === 'asaas'): ?>
        <li>Admin confere os valores e clica em <strong>Enviar Pix</strong> → o Asaas envia o líquido para a chave Pix do prestador e a comissão fica no saldo da plataforma (creditada quando o Asaas confirma o Pix).</li>
        <?php else: ?>
        <li>Admin transfere o líquido ao prestador (Pix) e clica em <strong>Marcar repassado</strong> → a comissão é creditada à plataforma.</li>
        <?php endif; ?>
      </ol>
      <p class="hint" style="margin-top:10px">Os totais de comissão, taxas do meio de pagamento e o saldo de cada um estão em <a href="<?= base_url('admin/comissoes') ?>">Comissões e financeiro</a>.</p>
    </div>
  </div>

  <?php if (! empty($aLiberar)): ?>
  <div class="panel" style="margin-bottom:16px">
    <div class="panel-head"><h3>Aguardando liberação (cliente ou admin)</h3></div>
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr>
            <th>Pag.</th>
            <th>Agend.</th>
            <th>Cliente</th>
            <th>Prestador</th>
            <th>Serviço</th>
            <th>Pagamento</th>
            <th>Líquido</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($aLiberar as $p): ?>
            <tr>
              <td>#<?= (int) $p['id'] ?></td>
              <td><a href="<?= base_url('agendamentos/' . $p['agendamento_id']) ?>">#<?= (int) $p['agendamento_id'] ?></a></td>
              <td><?= esc($p['cliente_nome']) ?></td>
              <td><?= esc($p['prestador_nome']) ?></td>
              <td><span class="tag gold"><?= esc($p['agendamento_status']) ?></span></td>
              <td><span class="tag <?= $tagPag($p['status']) ?>"><?= esc($p['status']) ?></span></td>
              <td class="money"><?= $fmt($p['valor_liquido_prestador']) ?></td>
              <td class="btn-row">
                <form method="post" action="<?= base_url('admin/pagamentos/' . $p['id'] . '/sincronizar') ?>">
                  <?= csrf_field() ?>
                  <button class="btn btn-ghost" type="submit" style="height:34px;padding:0 10px;font-size:12px">Sync MP</button>
                </form>
                <form method="post" action="<?= base_url('admin/pagamentos/' . $p['id'] . '/liberar') ?>" onsubmit="return confirm('Confirmar serviço e colocar líquido na fila de repasse?');">
                  <?= csrf_field() ?>
                  <button class="btn btn-green" type="submit" style="height:34px;padding:0 10px;font-size:12px">Liberar repasse</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="panel-body hint">
      Estes casos já têm pagamento retido e o serviço avançou, mas ainda não entraram na fila de repasse
      (falta confirmação do cliente). Use <strong>Liberar repasse</strong> para não depender de webhook.
    </div>
  </div>
  <?php endif; ?>

  <?php if (! empty($aRepassar)): ?>
  <div class="panel" style="margin-bottom:16px">
    <div class="panel-head"><h3>Fila de repasses</h3></div>
    <div class="panel-body repasse-lista">
      <?php foreach ($aRepassar as $p): ?>
        <?php $asaas = ($p['gateway'] ?? '') === 'asaas'; ?>
        <?php if ($asaas && ($p['payout_status'] ?? '') === 'processando'): ?>
        <form method="post" action="<?= base_url('admin/pagamentos/' . $p['id'] . '/repasse-status') ?>" class="repasse-card repasse-enviado">
          <?= csrf_field() ?>
          <div class="repasse-topo">
            <div>
              <b><?= esc($p['prestador_nome']) ?></b>
              <small>Pag. #<?= (int) $p['id'] ?> · <a href="<?= base_url('agendamentos/' . $p['agendamento_id']) ?>">agend. #<?= (int) $p['agendamento_id'] ?></a> · cliente <?= esc($p['cliente_nome']) ?></small>
            </div>
            <div class="repasse-bruto">Pago pelo cliente<strong><?= $fmt($p['valor_bruto']) ?></strong></div>
          </div>
          <div class="repasse-status-pix">
            <span class="tag blue">Pix enviado</span>
            Líquido <b><?= $fmt($p['valor_liquido_prestador']) ?></b> · comissão <b><?= $fmt($p['valor_comissao']) ?></b>
            <p><?= esc($p['payout_nota'] ?? 'Pix em processamento no Asaas.') ?></p>
          </div>
          <div class="repasse-rodape">
            <span class="hint">Se o Asaas pedir aprovação, aprove o Pix no app ou no site do Asaas.</span>
            <button class="btn btn-ghost" type="submit">Atualizar status</button>
          </div>
        </form>
        <?php continue; endif; ?>
        <?php
          $libera     = \App\Libraries\Payments\AsaasGateway::dataLiberacao($p);
          $aguardando = $libera !== null && $libera > date('Y-m-d');
        ?>
        <form method="post" action="<?= base_url('admin/pagamentos/' . $p['id'] . '/repassar') ?>" class="repasse-card" data-bruto="<?= esc(number_format((float) $p['valor_bruto'], 2, '.', '')) ?>"
          onsubmit="return confirm(<?= esc(json_encode($asaas
            ? 'Enviar o líquido por Pix para a chave do prestador pelo Asaas? O dinheiro sai da conta Asaas da plataforma.'
            : 'Confirma que transferiu o líquido ao prestador? A comissão será creditada à plataforma.'), 'attr') ?>);">
          <?= csrf_field() ?>
          <div class="repasse-topo">
            <div>
              <b><?= esc($p['prestador_nome']) ?></b>
              <small>Pag. #<?= (int) $p['id'] ?> · <a href="<?= base_url('agendamentos/' . $p['agendamento_id']) ?>">agend. #<?= (int) $p['agendamento_id'] ?></a> · cliente <?= esc($p['cliente_nome']) ?></small>
            </div>
            <div class="repasse-bruto">Pago pelo cliente<strong><?= $fmt($p['valor_bruto']) ?></strong></div>
          </div>
          <?php if (! empty($p['pix_chave'])): ?>
            <div class="pix-repasse">
              <span>Pix (<?= esc(\App\Libraries\PixChave::rotulo($p['pix_tipo'])) ?>):</span>
              <code data-pix="<?= esc($p['pix_chave'], 'attr') ?>"><?= esc(\App\Libraries\PixChave::formatar($p['pix_tipo'], $p['pix_chave'])) ?></code>
              <button class="btn btn-ghost" type="button" data-copiar-pix>Copiar chave</button>
            </div>
          <?php else: ?>
            <div class="pix-repasse sem">O prestador ainda não cadastrou a chave Pix no perfil.</div>
          <?php endif; ?>
          <?php if (($p['payout_status'] ?? '') === 'falhou'): ?>
            <div class="pix-repasse sem"><?= esc($p['payout_nota'] ?: 'O último Pix falhou.') ?> Veja o motivo antes de enviar de novo.</div>
          <?php endif; ?>
          <?php if ($aguardando): ?>
            <div class="pix-repasse sem">Pago com cartão. O Asaas libera o dinheiro em <b><?= esc(date('d/m/Y', strtotime($libera))) ?></b>; até lá o Pix fica bloqueado.</div>
          <?php endif; ?>
          <div class="repasse-campos">
            <label>Líquido p/ prestador (R$)
              <input class="input money" name="liquido" inputmode="decimal" required data-campo="liquido"
                value="<?= esc(number_format((float) $p['valor_liquido_prestador'], 2, ',', '')) ?>">
            </label>
            <label>Comissão da plataforma (R$)
              <input class="input money" name="comissao" inputmode="decimal" required data-campo="comissao"
                value="<?= esc(number_format((float) $p['valor_comissao'], 2, ',', '')) ?>">
            </label>
            <?php if (! $asaas): ?>
            <label>Ref. transferência
              <input class="input" name="ref" placeholder="ex.: ID da transação Pix">
            </label>
            <label>Nota
              <input class="input" name="nota" placeholder="opcional">
            </label>
            <?php endif; ?>
          </div>
          <div class="repasse-rodape">
            <span class="repasse-pct" data-pct></span>
            <button class="btn btn-green" type="submit"<?= $asaas && (empty($p['pix_chave']) || $aguardando) ? ' disabled' : '' ?>><?= $asaas ? 'Enviar Pix e marcar repassado' : 'Marcar repassado' ?></button>
          </div>
        </form>
      <?php endforeach; ?>
    </div>
    <div class="panel-body hint">
      <?php if (($gatewayAtivo ?? '') === 'asaas'): ?>
      O valor pago pelo cliente está na conta Asaas da plataforma. Ajuste o líquido ou a comissão se precisar
      (um recalcula o outro). Ao enviar, o Asaas transfere o <b>líquido</b> por Pix para a chave do prestador
      e a <b>comissão</b> fica no saldo da plataforma (veja em Comissões).
      <?php else: ?>
      O valor pago pelo cliente está na conta Mercado Pago da plataforma. Ajuste o líquido ou a comissão se precisar
      (um recalcula o outro). Ao marcar como repassado, o <b>líquido</b> fica registrado como pago ao prestador
      e a <b>comissão</b> é creditada à plataforma (veja em Comissões).
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="panel">
    <div class="panel-head"><h3>Todos os pagamentos</h3></div>
    <div class="tbl-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Agend.</th>
            <th>Cliente</th>
            <th>Prestador</th>
            <th>Bruto</th>
            <th>Comissão</th>
            <th>Líquido</th>
            <th>MP / Gateway</th>
            <th>Status</th>
            <th>Repasse</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($lista as $p): ?>
            <tr>
              <td><?= (int) $p['id'] ?></td>
              <td><a href="<?= base_url('agendamentos/' . $p['agendamento_id']) ?>">#<?= (int) $p['agendamento_id'] ?></a></td>
              <td><?= esc($p['cliente_nome']) ?></td>
              <td><?= esc($p['prestador_nome']) ?></td>
              <td class="money"><?= $fmt($p['valor_bruto']) ?></td>
              <td class="money"><?= $fmt($p['valor_comissao']) ?></td>
              <td class="money"><?= $fmt($p['valor_liquido_prestador']) ?></td>
              <td>
                <code><?= esc($p['gateway']) ?></code>
                <?php if (! empty($p['mp_payment_id'])): ?>
                  <br><small>pay <?= esc($p['mp_payment_id']) ?></small>
                <?php elseif (! empty($p['gateway_ref'])): ?>
                  <br><small><?= esc($p['gateway_ref']) ?></small>
                <?php endif; ?>
              </td>
              <td><span class="tag <?= $tagPag($p['status']) ?>"><?= esc($p['status']) ?></span>
                <?php if (! empty($p['mp_status'])): ?><br><small><?= esc($p['mp_status']) ?></small><?php endif; ?>
              </td>
              <td><span class="tag <?= ($p['payout_status'] ?? '') === 'pago' ? 'green' : (($p['payout_status'] ?? '') === 'pendente' ? 'gold' : 'gray') ?>"><?= esc($p['payout_status'] ?? '—') ?></span></td>
              <td class="btn-row">
                <?php if (in_array($p['gateway'] ?? '', ['mercadopago', 'asaas'], true)): ?>
                  <form method="post" action="<?= base_url('admin/pagamentos/' . $p['id'] . '/sincronizar') ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-ghost" type="submit" style="height:34px;padding:0 10px;font-size:12px">Sync</button>
                  </form>
                <?php endif; ?>
                <?php $cancelado = in_array($p['agendamento_status'] ?? '', ['cancelado', 'rejeitado'], true); ?>
                <?php if ($cancelado && $p['status'] === 'autorizado' && ($p['gateway'] ?? '') === 'asaas'): ?>
                  <form method="post" action="<?= base_url('admin/pagamentos/' . $p['id'] . '/devolver') ?>" onsubmit="return confirm('Devolver o valor pago ao cliente?');">
                    <?= csrf_field() ?>
                    <small style="display:block;color:var(--ink-500)">Cancelado sem devolução</small>
                    <button class="btn btn-green" type="submit" style="height:34px;padding:0 10px;font-size:12px">Devolver ao cliente</button>
                  </form>
                <?php elseif (! $cancelado && in_array($p['status'], ['autorizado', 'pendente'], true)): ?>
                  <form method="post" action="<?= base_url('admin/pagamentos/' . $p['id'] . '/liberar') ?>" onsubmit="return confirm('Liberar este pagamento para a fila de repasse?');">
                    <?= csrf_field() ?>
                    <button class="btn btn-green" type="submit" style="height:34px;padding:0 10px;font-size:12px">Liberar</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($lista)): ?>
            <tr><td colspan="11" style="text-align:center;color:var(--ink-500)">Nenhum pagamento.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  function num(v){ v = String(v).trim(); if (v.indexOf(',') >= 0) { v = v.replace(/\./g, '').replace(',', '.'); } var n = parseFloat(v); return isNaN(n) ? null : n; }
  function fmt(n){ return n.toFixed(2).replace('.', ','); }
  document.querySelectorAll('[data-copiar-pix]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var chave = btn.parentNode.querySelector('[data-pix]').dataset.pix;
      var ok = function(){ btn.textContent = 'Copiada!'; setTimeout(function(){ btn.textContent = 'Copiar chave'; }, 2000); };
      var alternativo = function(){ var t = document.createElement('textarea'); t.value = chave; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); ok(); };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(chave).then(ok, alternativo); }
      else { alternativo(); }
    });
  });
  document.querySelectorAll('.repasse-card').forEach(function(card){
    var bruto = parseFloat(card.dataset.bruto);
    var liq = card.querySelector('[data-campo=liquido]'), com = card.querySelector('[data-campo=comissao]');
    var pct = card.querySelector('[data-pct]'), btn = card.querySelector('button[type=submit]');
    function atualizar(){
      var l = num(liq.value), c = num(com.value);
      var ok = l !== null && c !== null && l >= 0 && c >= 0 && Math.abs(l + c - bruto) < 0.009;
      pct.textContent = ok ? ('Comissão de ' + (bruto > 0 ? (c / bruto * 100).toFixed(1).replace('.', ',') : '0') + '%')
                           : 'Líquido + comissão precisa somar R$ ' + fmt(bruto);
      pct.classList.toggle('erro', !ok);
      btn.disabled = !ok;
    }
    liq.addEventListener('input', function(){ var l = num(liq.value); if (l !== null && l >= 0 && l <= bruto) { com.value = fmt(Math.round((bruto - l) * 100) / 100); } atualizar(); });
    com.addEventListener('input', function(){ var c = num(com.value); if (c !== null && c >= 0 && c <= bruto) { liq.value = fmt(Math.round((bruto - c) * 100) / 100); } atualizar(); });
    atualizar();
  });
})();
</script>
<?= $this->endSection() ?>

<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php $fmt = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); ?>
<section class="view active">
  <div class="page-title-row">
    <div class="t">
      <h2>Pagar com Pix</h2>
      <p>Agendamento #<?= (int) $ag['id'] ?> · <?= esc($ag['prestador_nome']) ?> · <?= esc($tiposServico[$ag['tipo_servico']]['label'] ?? $ag['tipo_servico']) ?></p>
    </div>
  </div>

  <div class="panel pix-panel">
    <div class="panel-body">
      <div class="pix-valor"><?= $fmt($pagamento['valor_bruto']) ?></div>

      <div id="pixAguardando">
        <?php if (! empty($pix['qr_code_base64'])): ?>
          <img class="pix-qr" src="data:image/png;base64,<?= esc($pix['qr_code_base64'], 'attr') ?>" alt="QR Code do Pix" width="240" height="240">
        <?php endif; ?>
        <p class="hint" style="text-align:center">Abra o app do seu banco, escolha <b>Pix &gt; Ler QR Code</b> ou use o código abaixo em <b>Pix copia e cola</b>.</p>

        <label for="pixCodigo" class="pix-label">Pix copia e cola</label>
        <textarea class="input pix-codigo" id="pixCodigo" rows="3" readonly><?= esc($pix['qr_code']) ?></textarea>
        <button class="btn btn-green pix-copiar" type="button" id="pixCopiar">Copiar código Pix</button>

        <p class="pag-espera" style="justify-content:center">
          <span class="pag-espera-ponto"></span>
          Aguardando o pagamento — esta página confirma sozinha.
        </p>
        <p class="hint" style="text-align:center">Válido até <b id="pixExpira" data-expira="<?= esc((string) strtotime($pix['expira_em'])) ?>"><?= esc(date(date('Y-m-d', strtotime($pix['expira_em'])) === date('Y-m-d') ? 'H:i' : 'd/m \à\s H:i', strtotime($pix['expira_em']))) ?></b>.</p>
      </div>

      <div id="pixPago" class="pix-pago" hidden>
        <div class="pix-pago-ico" aria-hidden="true">✓</div>
        <h3>Pagamento confirmado!</h3>
        <p>Levando você ao agendamento…</p>
      </div>

      <div class="btn-row" style="justify-content:center;margin-top:8px">
        <a class="btn btn-ghost" href="<?= base_url('pagamentos/checkout/' . $ag['id']) ?>">Outra forma de pagamento</a>
        <a class="btn btn-ghost" href="<?= base_url('agendamentos/' . $ag['id']) ?>">Ver agendamento</a>
      </div>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var statusUrl = <?= json_encode(base_url('pagamentos/' . $ag['id'] . '/status')) ?>;
  var destino   = <?= json_encode(base_url('pagamentos/retorno?status=success&agendamento=' . $ag['id'])) ?>;
  var codigo = document.getElementById('pixCodigo');
  var botao  = document.getElementById('pixCopiar');

  botao.addEventListener('click', function(){
    var ok = function(){ botao.textContent = 'Código copiado!'; setTimeout(function(){ botao.textContent = 'Copiar código Pix'; }, 2500); };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(codigo.value).then(ok, function(){ codigo.select(); document.execCommand('copy'); ok(); });
    } else { codigo.select(); document.execCommand('copy'); ok(); }
  });

  var expira = parseInt(document.getElementById('pixExpira').dataset.expira, 10) * 1000;
  var timer = null, emAndamento = false, pago = false;
  function agendar(ms){ clearTimeout(timer); timer = setTimeout(checar, ms); }
  function checar(){
    if (pago || emAndamento) { return; }
    if (Date.now() > expira + 60000) { window.location.reload(); return; } // expirou: volta à escolha
    if (document.hidden) { return agendar(4000); }
    emAndamento = true;
    fetch(statusUrl, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', cache: 'no-store'})
      .then(function(r){ return r.ok ? r.json() : null; })
      .then(function(d){
        emAndamento = false;
        if (d && d.pago) {
          pago = true;
          document.getElementById('pixAguardando').hidden = true;
          document.getElementById('pixPago').hidden = false;
          setTimeout(function(){ window.location.href = destino; }, 1200);
          return;
        }
        agendar(4000);
      })
      .catch(function(){ emAndamento = false; agendar(8000); });
  }
  // Ao voltar do app do banco, confere na hora
  document.addEventListener('visibilitychange', function(){ if (!document.hidden) { agendar(0); } });
  agendar(3000);
})();
</script>
<?= $this->endSection() ?>

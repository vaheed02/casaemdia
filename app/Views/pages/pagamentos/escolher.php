<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php $fmt = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); ?>
<section class="view active">
  <div class="page-title-row">
    <div class="t">
      <h2>Pagamento do agendamento #<?= (int) $ag['id'] ?></h2>
      <p>Escolha como pagar. O valor fica retido na plataforma até você confirmar o serviço.</p>
    </div>
  </div>

  <div class="pag-layout">
    <div class="panel">
      <div class="panel-head"><h3>Resumo</h3></div>
      <div class="panel-body">
        <div class="prest-linha" style="margin-bottom:12px">
          <?= \App\Libraries\FotoPrestador::avatar($ag['prestador_foto'] ?? null, (string) $ag['prestador_nome'], 'foto-avatar foto-avatar-md') ?>
          <span><b><?= esc($ag['prestador_nome']) ?></b><br><small style="color:var(--ink-500)"><?= esc($tiposServico[$ag['tipo_servico']]['label'] ?? $ag['tipo_servico']) ?></small></span>
        </div>
        <div class="field"><label>Data</label><div><?= esc(date('d/m/Y', strtotime($ag['data_servico']))) ?> às <?= esc(substr((string) $ag['hora_inicio'], 0, 5)) ?></div></div>
        <div class="field"><label>Valor</label><div class="money" style="font-size:24px;color:var(--imbel-emerald)"><?= $fmt($pagamento['valor_bruto']) ?></div></div>
      </div>
    </div>

    <div class="panel">
      <div class="panel-head"><h3>Forma de pagamento</h3></div>
      <div class="panel-body pag-opcoes">
        <?php if (($gateway ?? '') === 'asaas'): ?>
        <form method="post" action="<?= base_url('pagamentos/pix/' . $ag['id']) ?>" class="pag-opcoes">
          <?= csrf_field() ?>
          <div class="field pag-cpf">
            <label for="cpfCnpj">Seu CPF <small>(exigido para emitir a cobrança)</small></label>
            <input class="input" id="cpfCnpj" name="cpf_cnpj" inputmode="numeric" autocomplete="off" maxlength="18" required
              placeholder="000.000.000-00" value="<?= esc(old('cpf_cnpj') ?? \App\Libraries\PixChave::formatar(strlen($cpfSalvo ?? '') === 14 ? 'cnpj' : 'cpf', $cpfSalvo ?? '')) ?>">
          </div>
          <button class="pag-opcao pag-opcao-destaque" type="submit">
            <span class="pag-opcao-ico" aria-hidden="true">⚡</span>
            <span><b>Pix</b><small>QR Code e copia e cola aqui mesmo · confirmação em segundos</small></span>
          </button>
          <button class="pag-opcao" type="submit" formaction="<?= base_url('pagamentos/cartao/' . $ag['id']) ?>">
            <span class="pag-opcao-ico" aria-hidden="true">💳</span>
            <span><b>Cartão ou boleto</b><small>Na página segura do Asaas (cartão de crédito ou boleto)</small></span>
          </button>
        </form>
        <?php else: ?>
        <form method="post" action="<?= base_url('pagamentos/pix/' . $ag['id']) ?>">
          <?= csrf_field() ?>
          <button class="pag-opcao pag-opcao-destaque" type="submit">
            <span class="pag-opcao-ico" aria-hidden="true">⚡</span>
            <span><b>Pix</b><small>QR Code e copia e cola aqui mesmo · confirmação em segundos</small></span>
          </button>
        </form>
        <a class="pag-opcao" href="<?= base_url('pagamentos/cartao/' . $ag['id']) ?>">
          <span class="pag-opcao-ico" aria-hidden="true">💳</span>
          <span><b>Cartão ou outros meios</b><small>Pelo Mercado Pago (cartão de crédito, débito, saldo)</small></span>
        </a>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= base_url('agendamentos/' . $ag['id']) ?>" style="justify-content:center">Voltar ao agendamento</a>
      </div>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var cpf = document.getElementById('cpfCnpj');
  if (!cpf) { return; }
  cpf.addEventListener('input', function(){
    var d = cpf.value.replace(/\D/g, '').slice(0, 14), v = d;
    if (d.length <= 11) {
      v = d.replace(/^(\d{3})(\d)/, '$1.$2').replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3').replace(/\.(\d{3})(\d{1,2})$/, '.$1-$2');
    } else {
      v = d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{0,2})$/, '$1.$2.$3/$4-$5');
    }
    cpf.value = v;
  });
})();
</script>
<?= $this->endSection() ?>

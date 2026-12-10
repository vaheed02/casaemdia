<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
  $temFoto = ! empty($perfil['foto']);
?>
<section class="view active">
  <div class="page-title-row">
    <div class="t">
      <h2>Meu perfil de prestador</h2>
      <p>Foto, tipos de serviço, valores e área de atendimento</p>
    </div>
  </div>

  <?php if (! $temFoto): ?>
    <div class="alert-foto">
      <b>Falta sua foto.</b> Ela é obrigatória e aparece para os clientes quando escolhem o prestador. Envie abaixo e salve o perfil.
    </div>
  <?php endif; ?>

  <div class="panel">
    <div class="panel-body">
      <form method="post" action="<?= base_url('prestador/perfil') ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>

        <div class="field">
          <label for="fotoInput">Sua foto <span style="color:var(--red)">*</span></label>
          <div class="foto-upload">
            <span id="fotoPreviewWrap"><?= \App\Libraries\FotoPrestador::avatar($perfil['foto'] ?? null, (string) session('nome'), 'foto-avatar foto-avatar-lg') ?></span>
            <div>
              <input class="input" type="file" name="foto" id="fotoInput" accept="image/jpeg,image/png,image/webp" <?= $temFoto ? '' : 'required' ?>>
              <p class="hint"><?= $temFoto ? 'Para trocar, escolha outra imagem e salve.' : 'Obrigatória.' ?> Foto de rosto, bem iluminada. JPG, PNG ou WEBP até 8 MB.</p>
            </div>
          </div>
        </div>

        <div class="field">
          <label>Tipos de serviço</label>
          <div class="tipo-check-grid">
            <?php foreach ($tiposServico as $key => $info): ?>
              <label class="tipo-check">
                <input type="checkbox" name="tipos[]" value="<?= esc($key) ?>"
                  <?= in_array($key, $tiposSel ?? [], true) ? 'checked' : '' ?>>
                <span class="tipo-check-ico"><?= esc($info['icone'] ?? '•') ?></span>
                <span>
                  <b><?= esc($info['label']) ?></b>
                  <small><?= esc($info['descricao']) ?></small>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field">
          <label>Bio</label>
          <textarea class="input" name="bio" rows="3" placeholder="Conte sua experiência e diferenciais"><?= esc($perfil['bio'] ?? '') ?></textarea>
        </div>

        <h3 class="form-subhead">Valores por serviço (R$)</h3>
        <div class="grid-2">
          <?php foreach ($tiposServico as $key => $info): ?>
            <?php $campo = $info['campo_valor']; ?>
            <div class="field">
              <label><?= esc($info['icone'] . ' ' . $info['label']) ?> <small style="text-transform:none;letter-spacing:0;color:var(--ink-500)">(<?= esc($info['unidade']) ?>)</small></label>
              <input class="input" type="number" inputmode="decimal" step="0.01" min="0" name="<?= esc($campo) ?>"
                value="<?= esc($perfil[$campo] ?? '0') ?>">
            </div>
          <?php endforeach; ?>
          <div class="field">
            <label>Cidade</label>
            <input class="input" name="cidade" value="<?= esc($perfil['cidade'] ?? '') ?>">
          </div>
          <div class="field">
            <label>Bairro</label>
            <input class="input" name="bairro" value="<?= esc($perfil['bairro'] ?? '') ?>">
          </div>
          <div class="field">
            <label>E-mail Mercado Pago (repasse)</label>
            <input class="input" type="email" name="mp_email" placeholder="conta@mercado-pago..." value="<?= esc($perfil['mp_email'] ?? '') ?>">
            <p class="hint">Usado pelo admin para identificar a conta de recebimento do líquido.</p>
          </div>
        </div>

        <label class="check-inline">
          <input type="checkbox" name="disponivel" value="1" <?= ! isset($perfil['disponivel']) || $perfil['disponivel'] ? 'checked' : '' ?>>
          Disponível para novos agendamentos
        </label>

        <button class="btn btn-green" type="submit">Salvar perfil</button>
      </form>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  var input = document.getElementById('fotoInput');
  var wrap  = document.getElementById('fotoPreviewWrap');
  input.addEventListener('change', function(){
    var f = input.files && input.files[0];
    if (!f) return;
    if (f.size > 8 * 1024 * 1024) { alert('A foto é muito grande. Envie uma imagem de até 8 MB.'); input.value = ''; return; }
    wrap.innerHTML = '';
    var img = document.createElement('img');
    img.className = 'foto-avatar foto-avatar-lg'; img.alt = 'Prévia da foto';
    img.src = URL.createObjectURL(f);
    wrap.appendChild(img);
  });
})();
</script>
<?= $this->endSection() ?>

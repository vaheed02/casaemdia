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
        </div>

        <?php
          $pixTipoAtual  = old('pix_tipo', $perfil['pix_tipo'] ?? '');
          $pixChaveAtual = old('pix_chave', \App\Libraries\PixChave::formatar($perfil['pix_tipo'] ?? null, $perfil['pix_chave'] ?? null));
        ?>
        <fieldset class="pix-perfil">
          <legend>Chave Pix para receber os repasses *</legend>
          <?php if (empty($perfil['pix_chave'])): ?>
            <div class="alert-foto" style="margin:0 0 10px"><b>Falta sua chave Pix.</b> Sem ela a plataforma não tem para onde enviar seus pagamentos.</div>
          <?php endif; ?>
          <div class="grid-2">
            <div class="field" style="margin:0">
              <label for="pixTipo">Tipo de chave</label>
              <select class="input" id="pixTipo" name="pix_tipo" required>
                <option value="">Selecione…</option>
                <?php foreach (\App\Libraries\PixChave::TIPOS as $k => $rot): ?>
                  <option value="<?= $k ?>" <?= $pixTipoAtual === $k ? 'selected' : '' ?>><?= $rot ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field" style="margin:0">
              <label for="pixChave">Chave</label>
              <input class="input" id="pixChave" name="pix_chave" required autocomplete="off" maxlength="120" value="<?= esc($pixChaveAtual) ?>">
            </div>
          </div>
          <p class="hint">Pode ser de qualquer banco. A chave só aparece para a administração da plataforma.</p>
        </fieldset>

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

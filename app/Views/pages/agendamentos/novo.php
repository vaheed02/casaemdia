<?= $this->extend('layouts/main') ?>

<?= $this->section('content') ?>
<?php
$fmt = static fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
$tiposCfg = $tiposCfg ?? ($tiposServico ?? []);
$duracaoDefault = isset($tiposCfg[$tipo]['duracao_padrao']) ? $tiposCfg[$tipo]['duracao_padrao'] : 4;
?>
<section class="view active">
  <div class="page-title-row">
    <div class="t">
      <h2>Novo agendamento</h2>
      <p>Ao confirmar, o valor é <strong>reservado</strong> no gateway e só é liberado depois da sua confirmação do serviço.</p>
    </div>
  </div>

  <?php if (empty($enderecos)): ?>
    <div class="alert alert-error">
      Você precisa cadastrar um endereço antes de agendar.
      <a href="<?= base_url('enderecos') ?>" style="font-weight:700;margin-left:6px">Cadastrar endereço</a>
    </div>
  <?php endif; ?>

  <div class="panel">
    <div class="panel-body">
      <form method="post" action="<?= base_url('agendamentos') ?>">
        <?= csrf_field() ?>

        <div class="grid-2">
          <div class="field">
            <label>Prestador</label>
            <select class="input" name="prestador_id" required id="prestadorSelect">
              <option value="">Selecione…</option>
              <?php foreach ($prestadores as $p): ?>
                <?php
                  $priceMap = [];
                  foreach ($tiposCfg as $tk => $ti) {
                      $priceMap[$tk] = (float) ($p[$ti['campo_valor']] ?? 0);
                  }
                ?>
                <option value="<?= (int) $p['usuario_id'] ?>"
                  data-prices="<?= esc(json_encode($priceMap, JSON_UNESCAPED_UNICODE)) ?>"
                  data-tipos="<?= esc($p['tipos_servico']) ?>"
                  data-foto="<?= esc(\App\Libraries\FotoPrestador::url($p['foto'] ?? null) ?? '') ?>"
                  data-nome="<?= esc($p['nome']) ?>"
                  data-local="<?= esc(trim(($p['bairro'] ? $p['bairro'] . ', ' : '') . ($p['cidade'] ?? ''), ', ')) ?>"
                  <?= (int) $prestadorId === (int) $p['usuario_id'] ? 'selected' : '' ?>>
                  <?= esc($p['nome']) ?> — <?= esc($p['cidade'] ?: 'sem cidade') ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="prest-escolhido" id="prestEscolhido" hidden>
              <span id="prestFoto"></span>
              <div><b id="prestNome"></b><small id="prestLocal"></small></div>
            </div>
          </div>

          <div class="field">
            <label>Tipo de serviço</label>
            <select class="input" name="tipo_servico" id="tipoSelect" required>
              <?php foreach ($tiposCfg as $key => $info): ?>
                <option value="<?= esc($key) ?>"
                  data-duracao="<?= esc($info['duracao_padrao'] ?? 4) ?>"
                  <?= ($tipo ?? '') === $key ? 'selected' : '' ?>>
                  <?= esc(($info['icone'] ?? '') . ' ' . $info['label']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <p class="hint" id="tipoAviso"></p>
          </div>

          <div class="field">
            <label>Endereço do serviço</label>
            <select class="input" name="endereco_id" required>
              <option value="">Selecione…</option>
              <?php foreach ($enderecos as $e): ?>
                <option value="<?= (int) $e['id'] ?>">
                  <?= esc($e['titulo']) ?> — <?= esc($e['logradouro']) ?>, <?= esc($e['numero']) ?> · <?= esc($e['bairro']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label>Data</label>
            <input class="input" type="date" name="data_servico" required min="<?= date('Y-m-d') ?>" value="<?= esc(old('data_servico') ?? '') ?>">
          </div>

          <div class="field">
            <label>Horário</label>
            <input class="input" type="time" name="hora_inicio" required value="<?= esc(old('hora_inicio') ?? '09:00') ?>">
          </div>

          <div class="field">
            <label>Duração (horas)</label>
            <input class="input" type="number" name="duracao_horas" id="duracaoInput" min="0.5" step="0.5" value="<?= esc(old('duracao_horas') ?? $duracaoDefault) ?>">
          </div>
        </div>

        <div class="field">
          <label>Observações para o prestador</label>
          <textarea class="input" name="observacoes_cliente" rows="3" placeholder="Ex.: acesso, materiais, preferências…"><?= esc(old('observacoes_cliente') ?? '') ?></textarea>
        </div>

        <div class="panel value-summary">
          <div class="value-summary-row">
            <div>
              <div class="value-label">Valor do serviço</div>
              <div class="money" id="valorBox"><?= $fmt($valorSugerido) ?></div>
            </div>
            <div>
              <div class="value-label">Comissão (<?= (float) $comissaoPct ?>%)</div>
              <div class="money" id="comissaoBox">—</div>
            </div>
            <div>
              <div class="value-label">Prestador recebe</div>
              <div class="money" id="liquidoBox">—</div>
            </div>
          </div>
          <p class="hint" style="margin-top:10px">
            Ao confirmar você será levado ao <strong>pagamento</strong> pelo Mercado Pago.
            O valor fica <strong>retido na plataforma</strong> até o serviço ser confirmado; a comissão fica com o app e o líquido é repassado ao prestador pelo admin.
          </p>
        </div>

        <div class="btn-row">
          <button class="btn btn-green" type="submit" <?= empty($enderecos) ? 'disabled' : '' ?>>Agendar e pagar</button>
          <a class="btn btn-ghost" href="<?= base_url('prestadores') ?>">Voltar</a>
        </div>
      </form>
    </div>
  </div>
</section>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function(){
  const pct = <?= json_encode((float) $comissaoPct) ?>;
  const prest = document.getElementById('prestadorSelect');
  const tipo = document.getElementById('tipoSelect');
  const duracao = document.getElementById('duracaoInput');
  const valorBox = document.getElementById('valorBox');
  const comissaoBox = document.getElementById('comissaoBox');
  const liquidoBox = document.getElementById('liquidoBox');

  function money(v){
    return 'R$ ' + Number(v).toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2});
  }

  function pricesOf(opt){
    try { return JSON.parse(opt.dataset.prices || '{}'); } catch(e){ return {}; }
  }

  const box = document.getElementById('prestEscolhido');
  function mostrarPrestador(){
    const opt = prest.options[prest.selectedIndex];
    if (!opt || !opt.value) { box.hidden = true; return; }
    const nome = opt.dataset.nome || '';
    const foto = document.getElementById('prestFoto');
    foto.innerHTML = '';
    if (opt.dataset.foto) {
      const img = document.createElement('img');
      img.className = 'foto-avatar foto-avatar-md'; img.alt = 'Foto de ' + nome; img.src = opt.dataset.foto;
      foto.appendChild(img);
    } else {
      const s = document.createElement('span');
      s.className = 'foto-avatar foto-avatar-md foto-avatar-ini';
      const p = nome.trim().split(/\s+/);
      s.textContent = ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase();
      foto.appendChild(s);
    }
    document.getElementById('prestNome').textContent = nome;
    document.getElementById('prestLocal').textContent = opt.dataset.local || '';
    box.hidden = false;
  }
  prest.addEventListener('change', mostrarPrestador);
  mostrarPrestador();

  function recalc(){
    const opt = prest.options[prest.selectedIndex];
    if (!opt || !opt.value) {
      valorBox.textContent = 'R$ 0,00';
      comissaoBox.textContent = '—';
      liquidoBox.textContent = '—';
      return;
    }
    const map = pricesOf(opt);
    const v = parseFloat(map[tipo.value] || 0);
    const com = Math.round(v * pct) / 100;
    const liq = Math.round((v - com) * 100) / 100;
    valorBox.textContent = money(v);
    comissaoBox.textContent = money(com);
    liquidoBox.textContent = money(liq);
  }

  tipo.addEventListener('change', function(){
    const d = parseFloat(tipo.options[tipo.selectedIndex].dataset.duracao || 4);
    if (duracao && !duracao.dataset.userEdited) duracao.value = d;
    recalc();
  });
  if (duracao) {
    duracao.addEventListener('input', () => { duracao.dataset.userEdited = '1'; });
  }
  // Tipos de serviço: só os que o prestador escolhido atende (com preço definido).
  // Reconstrói as opções a partir da lista completa (esconder <option> não funciona no iPhone).
  const todosTipos = Array.from(tipo.options).map(o => o.cloneNode(true));
  const tipoAviso = document.getElementById('tipoAviso');
  function filtrarTipos(){
    const opt = prest.options[prest.selectedIndex];
    const atual = tipo.value;
    let permitidos = null;
    if (opt && opt.value) {
      const map = pricesOf(opt);
      const csv = (opt.dataset.tipos || '').split(',').map(t => t.trim()).filter(Boolean);
      permitidos = csv.filter(t => parseFloat(map[t] || 0) > 0);
    }
    tipo.innerHTML = '';
    todosTipos.forEach(o => {
      if (permitidos === null || permitidos.includes(o.value)) tipo.appendChild(o.cloneNode(true));
    });
    if (tipo.options.length === 0) {
      const vazio = document.createElement('option');
      vazio.value = ''; vazio.textContent = 'Prestador sem serviços com preço';
      tipo.appendChild(vazio);
    }
    tipo.value = Array.from(tipo.options).some(o => o.value === atual) ? atual : tipo.options[0].value;
    if (tipoAviso) {
      tipoAviso.textContent = permitidos === null ? '' :
        (permitidos.length === 1 ? 'Este prestador atende apenas este serviço.' : 'Serviços atendidos por este prestador.');
    }
    tipo.dispatchEvent(new Event('change'));
  }

  prest.addEventListener('change', filtrarTipos);
  filtrarTipos();
})();
</script>
<?= $this->endSection() ?>

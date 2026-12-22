<?php
/** Período por defecto para el desplegable: el filtrado, o el más reciente sincronizado. */
$periodoSel = $filtros['periodo'] ?: (array_key_first($sincronizados) ?: '');
$fmtPer = fn(string $p): string => substr($p, 4, 2) . '/' . substr($p, 0, 4);
?>

<div class="tarjeta">
  <div class="tarjeta-cab">
    <h2>Traer comprobantes del SIRE</h2>
    <a class="btn btn-sm btn-gris" href="<?= url('sunat.php') ?>">Credenciales</a>
  </div>

  <form method="post" class="tarjeta-cuerpo">
    <?= Csrf::campo() ?>
    <div class="alerta alerta-info">
      El SIRE dice <strong>qué comprobantes existen</strong> en el período y sus montos, pero
      <strong>no trae el detalle de productos</strong>: eso llega al descargar cada comprobante,
      en la siguiente fase. Esta pantalla <strong>no modifica el inventario</strong>.
    </div>

    <div class="filtros">
      <div class="campo">
        <label>Período *</label>
        <select name="periodo" required>
          <?php foreach ($periodosSunat as $per => $estado): ?>
            <option value="<?= e($per) ?>" <?= (string) $per === (string) $periodoSel ? 'selected' : '' ?>>
              <?= e($fmtPer($per)) ?> — <?= e($estado) ?>
              <?= isset($sincronizados[$per]) ? ' (ya traído)' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-verde" type="submit">Traer del SIRE</button>
    </div>
    <p style="color:var(--suave);font-size:12.5px;margin-bottom:0">
      Traer un período ya sincronizado lo <strong>actualiza</strong>, no duplica.
      Cada período son unas cuantas llamadas a SUNAT: puede tardar algunos segundos.
    </p>
  </form>
</div>

<?php if ($sincronizacion): ?>
<div class="tarjeta">
  <div class="tarjeta-cab"><h2>Resultado de la sincronización — <?= e($fmtPer($sincronizacion['periodo'])) ?></h2></div>
  <div class="tabla-scroll">
    <table class="tabla">
      <thead><tr>
        <th>Tipo</th><th class="num">Traídos</th><th class="num">Docs. según SUNAT</th>
        <th class="num">Base (detalle)</th><th class="num">Base (SUNAT)</th>
        <th class="num">IGV (detalle)</th><th class="num">IGV (SUNAT)</th><th>Contraste</th>
      </tr></thead>
      <tbody>
      <?php foreach ($sincronizacion['tipos'] as $tipo => $r): ?>
        <tr>
          <td><strong><?= e(ucfirst($tipo)) ?></strong></td>
          <td class="num">
            <?= (int) $r['descargados'] ?>
            <?php $excl = (int) ($r['excluidos'] ?? 0); ?>
            <?php if ($r['guardados'] + $excl !== $r['descargados']): ?>
              <span class="badge badge-error" title="Se guardaron <?= (int) $r['guardados'] ?>">
                guardados: <?= (int) $r['guardados'] ?></span>
            <?php endif; ?>
            <?php if ($excl): ?>
              <span class="badge badge-warn" title="Comprobantes que se excluyeron a mano: no se vuelven a guardar">
                excluidos: <?= $excl ?></span>
            <?php endif; ?>
          </td>
          <td class="num"><?= (int) $r['sunat_docs'] ?></td>
          <td class="num"><?= Vista::num($r['suma_base']) ?></td>
          <td class="num"><?= Vista::num($r['sunat_base']) ?></td>
          <td class="num"><?= Vista::num($r['suma_igv']) ?></td>
          <td class="num"><?= Vista::num($r['sunat_igv']) ?></td>
          <td>
            <?php if ($r['vacio']): ?><span class="badge badge-warn">Período sin comprobantes</span>
            <?php elseif ($r['cuadra']): ?><span class="badge badge-ok">Cuadra</span>
            <?php else: ?><span class="badge badge-error">No cuadra</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="tarjeta-cuerpo">
    <p style="color:var(--suave);font-size:12.5px;margin:0">
      El contraste compara la suma del detalle descargado con los totales que declara el propio
      SIRE. Si no cuadra, el detalle está incompleto y no conviene seguir a la siguiente fase.
    </p>
  </div>
</div>
<?php endif; ?>

<?php if ($sincronizados): ?>
<div class="tarjeta">
  <div class="tarjeta-cab"><h2>Períodos ya traídos</h2></div>
  <div class="tabla-scroll">
    <table class="tabla">
      <thead><tr><th>Período</th><th class="num">Ventas</th><th class="num">Compras</th><th>Última sincronización</th><th class="no-export"></th></tr></thead>
      <tbody>
      <?php foreach ($sincronizados as $per => $s): $generados = (int) ($s['generados'] ?? 0); ?>
        <tr>
          <td><strong><?= e($fmtPer($per)) ?></strong></td>
          <td class="num"><?= (int) $s['ventas'] ?></td>
          <td class="num"><?= (int) $s['compras'] ?></td>
          <td><?= Vista::fecha($s['ultima'], true) ?></td>
          <td class="no-export">
            <div class="acciones">
              <a class="btn btn-sm btn-gris" href="<?= url('sunat_comprobantes.php?periodo=' . $per) ?>">Ver detalle</a>
              <?php if ($generados > 0): ?>
                <button class="btn btn-sm btn-gris" type="button" disabled
                        title="<?= e($generados) ?> comprobante(s) de este período ya generaron un movimiento de inventario: eliminar así perdería ese enlace.">
                  Eliminar período
                </button>
                <form method="post" style="display:inline-flex;align-items:center;gap:6px"
                      data-confirmar="¿Eliminar TODO el período <?= e($fmtPer($per)) ?>, incluidos los <?= e($generados) ?> movimiento(s) de inventario (entradas/salidas) que ya generó? Esto va a CAMBIAR EL STOCK Y EL COSTO PROMEDIO reales de los productos afectados, recalculando lo que queda de las demás fechas. No hay forma de deshacer esto desde el sistema. Sólo confirme si está seguro.">
                  <?= Csrf::campo() ?>
                  <input type="hidden" name="op" value="eliminar_periodo">
                  <input type="hidden" name="periodo" value="<?= e($per) ?>">
                  <label style="display:flex;align-items:center;gap:4px;font-size:12px;color:var(--suave)">
                    <input type="checkbox" name="con_movimientos" value="1" required style="width:auto">
                    incluir inventario
                  </label>
                  <button class="btn btn-sm btn-rojo" type="submit">Eliminar todo (avanzado)</button>
                </form>
              <?php else: ?>
                <form method="post" style="display:inline"
                      data-confirmar="¿Eliminar todo lo traído del período <?= e($fmtPer($per)) ?>? Se borran los <?= (int) $s['ventas'] + (int) $s['compras'] ?> comprobante(s) guardados de este período (no toca el inventario). Se puede volver a traer del SIRE después.">
                  <?= Csrf::campo() ?>
                  <input type="hidden" name="op" value="eliminar_periodo">
                  <input type="hidden" name="periodo" value="<?= e($per) ?>">
                  <button class="btn btn-sm btn-rojo" type="submit">Eliminar período</button>
                </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="tarjeta">
  <div class="tarjeta-cab">
    <h2>Comprobantes guardados (<?= (int) $totales['documentos'] ?>)</h2>
    <div class="acciones">
      <button type="submit" form="formExcluirCpe" class="btn btn-sm btn-rojo" id="btnExcluirCpe" disabled
              title="Para comprobantes que no deben entrar al inventario, como notas de crédito de meses en que no se llevaba stock"
              data-confirmar="¿Excluir los comprobantes seleccionados? Se borran del sistema con sus líneas y no se vuelven a traer del SIRE ni a descargar. Se puede deshacer más abajo, en Excluidos.">Excluir seleccionados</button>
      <button class="btn btn-sm btn-gris" onclick="exportarCSV('tablaCpe','comprobantes_sunat')">Exportar CSV</button>
    </div>
  </div>
  <form method="post" id="formExcluirCpe">
    <?= Csrf::campo() ?>
    <input type="hidden" name="op" value="excluir">
    <input type="hidden" name="volver" value="<?= e(http_build_query(array_filter($filtros))) ?>">
  </form>

  <div class="tarjeta-cuerpo">
    <form class="filtros" method="get">
      <div class="campo">
        <label>Período</label>
        <select name="periodo">
          <option value="">Todos</option>
          <?php foreach ($sincronizados as $per => $s): ?>
            <option value="<?= e($per) ?>" <?= (string) $filtros['periodo'] === (string) $per ? 'selected' : '' ?>><?= e($fmtPer($per)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="campo">
        <label>Tipo</label>
        <select name="tipo">
          <option value="">Ventas y compras</option>
          <option value="ventas"  <?= $filtros['tipo'] === 'ventas'  ? 'selected' : '' ?>>Ventas</option>
          <option value="compras" <?= $filtros['tipo'] === 'compras' ? 'selected' : '' ?>>Compras</option>
        </select>
      </div>
      <div class="campo">
        <label>Documento</label>
        <select name="cod">
          <option value="">Todos</option>
          <?php foreach (['01' => 'Factura', '03' => 'Boleta', '07' => 'Nota de crédito', '08' => 'Nota de débito'] as $c => $n): ?>
            <option value="<?= $c ?>" <?= $filtros['cod'] === $c ? 'selected' : '' ?>><?= e($n) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="campo">
        <label>Buscar</label>
        <input type="text" name="q" value="<?= e($filtros['q']) ?>" placeholder="Serie, número, RUC o nombre">
      </div>
      <button class="btn">Filtrar</button>
      <a class="btn btn-gris" href="<?= url('sunat_comprobantes.php') ?>">Limpiar</a>
    </form>
  </div>

  <div class="tabla-scroll">
    <?php if (!$comprobantes): ?>
      <p class="vacio">No hay comprobantes guardados con esos criterios. Traiga un período del SIRE.</p>
    <?php else: ?>
    <table class="tabla" id="tablaCpe">
      <thead><tr>
        <th class="no-export"><input type="checkbox" id="marcarTodosCpe" style="width:auto" title="Marcar todos"></th>
        <th>Tipo</th><th>Documento</th><th>Serie-Número</th><th>Fecha</th>
        <th>RUC</th><th>Contraparte</th>
        <th class="num">Base</th><th class="num">IGV</th><th class="num">Total</th><th>Moneda</th>
      </tr></thead>
      <tbody>
      <?php foreach ($comprobantes as $c): ?>
        <tr>
          <td class="no-export">
            <?php if ($c['mov_id'] === null): ?>
              <input type="checkbox" name="ids[]" value="<?= (int) $c['id'] ?>" form="formExcluirCpe"
                     class="marca-excluir-cpe" style="width:auto">
            <?php else: ?>
              <span title="Ya generó un movimiento de inventario: deshágalo en Generar movimientos para poder excluirlo" style="color:var(--suave)">—</span>
            <?php endif; ?>
          </td>
          <td><span class="badge <?= $c['tipo'] === 'ventas' ? 'badge-ok' : '' ?>"><?= e(ucfirst($c['tipo'])) ?></span></td>
          <td><?= e(SunatComprobante::tipoDoc($c['cod_tipo_cdp'])) ?></td>
          <td><strong><?= e($c['serie']) ?>-<?= e($c['numero']) ?></strong></td>
          <td><?= Vista::fecha($c['fecha_emision']) ?></td>
          <td><?= e($c['ruc_contraparte'] ?? '—') ?></td>
          <td style="white-space:normal;max-width:260px"><?= e($c['nombre_contraparte'] ?? '—') ?></td>
          <td class="num"><?= Vista::num($c['base_gravada']) ?></td>
          <td class="num"><?= Vista::num($c['igv']) ?></td>
          <td class="num"><strong><?= Vista::num($c['total']) ?></strong></td>
          <td><?= e($c['moneda'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr>
        <th colspan="7" class="num">TOTALES</th>
        <th class="num"><?= Vista::num($totales['base']) ?></th>
        <th class="num"><?= Vista::num($totales['igv']) ?></th>
        <th class="num"><?= Vista::num($totales['total']) ?></th>
        <th></th>
      </tr></tfoot>
    </table>
    <?php endif; ?>
  </div>
</div>
<script>
(function () {
  var todos = document.getElementById('marcarTodosCpe');
  var boton = document.getElementById('btnExcluirCpe');
  if (!todos || !boton) return;
  var marcas = document.querySelectorAll('.marca-excluir-cpe');
  function actualizar() {
    var n = document.querySelectorAll('.marca-excluir-cpe:checked').length;
    boton.disabled = n === 0;
    boton.textContent = n ? 'Excluir seleccionados (' + n + ')' : 'Excluir seleccionados';
  }
  todos.addEventListener('change', function () {
    marcas.forEach(function (m) { m.checked = todos.checked; });
    actualizar();
  });
  marcas.forEach(function (m) { m.addEventListener('change', actualizar); });
})();
</script>

<?php if ($excluidos): ?>
<div class="tarjeta">
  <div class="tarjeta-cab"><h2>Excluidos (<?= count($excluidos) ?>)</h2></div>
  <div class="tarjeta-cuerpo">
    <p style="color:var(--suave);font-size:12.5px;margin:0">
      Estos comprobantes se quitaron a pedido: no se descargan, no se convierten en movimientos
      y el SIRE no los vuelve a traer. «Restaurar» quita la exclusión; el comprobante vuelve la
      próxima vez que traiga su período.
    </p>
  </div>
  <div class="tabla-scroll">
    <table class="tabla">
      <thead><tr>
        <th>Período</th><th>Tipo</th><th>Documento</th><th>Serie-Número</th><th>Fecha</th>
        <th>Contraparte</th><th class="num">Total</th><th>Excluido el</th><th class="no-export"></th>
      </tr></thead>
      <tbody>
      <?php foreach ($excluidos as $x): ?>
        <tr>
          <td><?= e($fmtPer($x['periodo'])) ?></td>
          <td><span class="badge <?= $x['tipo'] === 'ventas' ? 'badge-ok' : '' ?>"><?= e(ucfirst($x['tipo'])) ?></span></td>
          <td><?= e(SunatComprobante::tipoDoc($x['cod_tipo_cdp'])) ?></td>
          <td><strong><?= e($x['serie']) ?>-<?= e($x['numero']) ?></strong></td>
          <td><?= Vista::fecha($x['fecha_emision']) ?></td>
          <td style="white-space:normal;max-width:260px"><?= e($x['nombre_contraparte'] ?? '—') ?></td>
          <td class="num"><?= Vista::num($x['total']) ?></td>
          <td><?= e(date('d/m/Y H:i', strtotime($x['creado_en']))) ?></td>
          <td class="no-export">
            <form method="post" style="display:inline">
              <?= Csrf::campo() ?>
              <input type="hidden" name="op" value="restaurar">
              <input type="hidden" name="id" value="<?= (int) $x['id'] ?>">
              <input type="hidden" name="volver" value="<?= e(http_build_query(array_filter($filtros))) ?>">
              <button class="btn btn-sm btn-gris" type="submit"
                      data-confirmar="¿Quitar la exclusión de <?= e($x['serie'] . '-' . $x['numero']) ?>? Volverá a entrar la próxima vez que traiga el período del SIRE, y se podrá descargar y convertir en movimiento.">Restaurar</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

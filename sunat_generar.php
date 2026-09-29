<?php
/**
 * Fase 4: convertir los comprobantes de SUNAT en movimientos de inventario.
 * Esta pantalla SÍ modifica el stock.
 */
require_once __DIR__ . '/bootstrap.php';
Auth::requierePermiso('sunat.gestionar');
Auth::requierePermiso('entradas.registrar');   // genera movimientos reales

$almacenes = Catalogo::opciones('almacenes');
$almacenId = (int) ($_REQUEST['almacen_id'] ?? array_key_first($almacenes));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verificar();
    set_time_limit(300);
    try {
        if (($_POST['op'] ?? '') === 'inicial') {
            $r = GeneradorMovimientos::aplicarStockInicial($almacenId);
            $omitidos = $r['omitidos'] ?? [];
            $msg = $r['aplicados']
                ? "Saldo inicial aplicado a {$r['aplicados']} producto(s), con fecha {$r['fecha']}."
                : 'No había stock inicial pendiente de aplicar.';
            if ($omitidos) {
                // Sin esto, "0 aplicados" parece que no había nada que hacer,
                // cuando en realidad SÍ había productos con saldo capturado
                // pero se saltaron porque ya tenían movimiento antes de esa
                // fecha (típico: se cargó una entrada manual de arranque).
                $msg .= ' ' . count($omitidos) . ' producto(s) NO se aplicaron porque ya tenían un '
                      . 'movimiento (entrada, ajuste) en esa fecha o antes — su stock ya viene de ahí, '
                      . 'no del saldo inicial: ' . implode(', ', array_slice($omitidos, 0, 8))
                      . (count($omitidos) > 8 ? '…' : '') . '.';
            }
            Sesion::flash($r['aplicados'] ? 'ok' : 'warning', $msg);
        }

        if (($_POST['op'] ?? '') === 'recalcular') {
            $r = Kardex::recalcularSaldos();
            Sesion::flash($r['corregidos'] ? 'ok' : 'warning', $r['corregidos']
                ? "Saldos recalculados: {$r['corregidos']} movimiento(s) corregidos en "
                  . "{$r['productos']} producto(s). Las cantidades y el valor del inventario no cambian."
                : 'Los saldos del kardex ya estaban en orden: no hizo falta corregir nada.');
        }

        if (($_POST['op'] ?? '') === 'deshacer') {
            $r = GeneradorMovimientos::deshacerTodo();
            Sesion::flash('ok', sprintf(
                'Se deshicieron los movimientos: %d del kardex, %d entrada(s) y %d salida(s). '
                . '%d comprobante(s) vuelven a estar por convertir y %d saldo(s) inicial(es) '
                . 'quedan pendientes. Revise los costos antes de volver a aplicarlos.',
                $r['kardex'], $r['entradas'], $r['salidas'], $r['comprobantes'], $r['inicial']));
        }

        if (($_POST['op'] ?? '') === 'generar') {
            $resultado = GeneradorMovimientos::generar($almacenId, [], 25);
            $ok = count(array_filter($resultado, fn($h) => $h['ok']));
            Sesion::flash('ok', 'Lote procesado: ' . $ok . ' de ' . count($resultado) . ' comprobante(s) convertidos.');
            // El detalle del lote viaja por la sesión porque la respuesta ya no
            // se pinta aquí, sino después de la redirección.
            Sesion::set('gen_resultado', $resultado);
        }

        if (($_POST['op'] ?? '') === 'rehacer_todo') {
            // Un solo botón que encadena deshacer + aplicar saldo inicial +
            // convertir TODOS los lotes que quepan en el tiempo disponible.
            // Pedido explícito: "no complicarse con muchos botones", el
            // contador quiere rehacer todo de una sola vez sin pasos sueltos.
            set_time_limit(280);
            $inicio = microtime(true);

            $d   = GeneradorMovimientos::deshacerTodo();
            $ini = GeneradorMovimientos::aplicarStockInicial($almacenId);

            // Lo hecho hasta aquí no se pierde aunque falle un lote: se avisa
            // el motivo, pero el mensaje sigue contando lo que sí se logró.
            $convertidos = 0;
            $fallaron    = 0;
            $error       = null;
            try {
                do {
                    $lote = GeneradorMovimientos::generar($almacenId, [], 25);
                    $convertidos += count(array_filter($lote, fn($h) => $h['ok']));
                    $fallaron    += count(array_filter($lote, fn($h) => !$h['ok']));
                } while ($lote && (microtime(true) - $inicio) < 250);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }

            // Las entradas/salidas nuevas quedan fechadas en el pasado, antes
            // de cualquier ajuste manual que se haya conservado: ese ajuste
            // guarda el saldo de cuando se insertó, que ya no es el último.
            // Se recalcula todo por fecha y se pone `stock` al día.
            Kardex::recalcularSaldos();
            GeneradorMovimientos::resincronizarStock();

            $quedan   = GeneradorMovimientos::revisar([])['total'];
            $omitidos = $ini['omitidos'] ?? [];

            Sesion::flash($error ? 'warning' : 'ok', sprintf(
                'Rehecho: %d movimiento(s) de SUNAT deshecho(s) (los ajustes y entradas cargadas a '
                . 'mano no se tocaron), saldo inicial aplicado a %d producto(s), '
                . '%d comprobante(s) convertidos%s.%s%s%s',
                $d['kardex'],
                $ini['aplicados'], $convertidos,
                $fallaron ? " ($fallaron con motivo, revise abajo)" : '',
                $quedan ? " Quedan $quedan por convertir (se acabó el tiempo del servidor: pulse "
                          . '"Rehacer todo" de nuevo o use "Convertir siguiente lote" para seguir).' : '',
                $omitidos ? ' ' . count($omitidos) . ' producto(s) con saldo inicial NO se aplicaron '
                          . 'porque ya tenían un movimiento en esa fecha o antes (su stock ya viene de '
                          . 'ahí): ' . implode(', ', array_slice($omitidos, 0, 8))
                          . (count($omitidos) > 8 ? '…' : '') . '.' : '',
                $error ? " Se detuvo antes de terminar: $error" : ''
            ));
        }
    } catch (Throwable $e) {
        Sesion::flash('error', $e->getMessage());
    }

    // Redirección después del POST. Sin esto, pulsar F5 reenvía el formulario y
    // se lanza OTRO lote de movimientos que nadie pidió: en esta pantalla eso
    // significa tocar el stock por accidente.
    Vista::redirigir('sunat_generar.php?almacen_id=' . $almacenId);
}

// Detalle del último lote, si se viene de generarlo. Se consume una sola vez:
// al recargar ya no reaparece, porque no correspondería a nada recién hecho.
$resultado = Sesion::get('gen_resultado');
Sesion::quitar('gen_resultado');

Vista::render('sunat/generar', [
    'revision'  => GeneradorMovimientos::revisar([]),
    'almacenes' => $almacenes,
    'almacenId' => $almacenId,
    'resultado' => $resultado,
    'fallidos'  => GeneradorMovimientos::fallidos(),
    'generados' => GeneradorMovimientos::generados(30),
    // Acotado al almacén elegido arriba: son las mismas filas que
    // aplicarStockInicial() va a tocar. Antes esta cuenta no filtraba por
    // almacén y podía quedar mostrando "hay N pendientes" para siempre
    // aunque esas N filas fueran de otro almacén y "Aplicar" no tuviera
    // nada que hacer con ellas.
    'inicialPendiente' => (int) DB::valor(
        'SELECT COUNT(*) FROM sunat_stock_inicial
          WHERE ' . Empresa::filtro() . ' AND almacen_id = :a AND aplicado_en IS NULL AND cantidad > 0',
        Empresa::param() + [':a' => $almacenId]),
    // De los pendientes, los que entrarían al kardex sin valor.
    'inicialSinCosto' => (int) DB::valor(
        'SELECT COUNT(*) FROM sunat_stock_inicial
          WHERE ' . Empresa::filtro() . ' AND almacen_id = :a AND aplicado_en IS NULL
            AND cantidad > 0 AND costo_unitario = 0',
        Empresa::param() + [':a' => $almacenId]),
    'inicialAplicado' => (int) DB::valor(
        'SELECT COUNT(*) FROM sunat_stock_inicial
          WHERE ' . Empresa::filtro() . ' AND almacen_id = :a AND aplicado_en IS NOT NULL',
        Empresa::param() + [':a' => $almacenId]),
    // Y los que YA entraron así: el aviso llega tarde, pero es peor no darlo.
    'inicialAplicadoSinCosto' => (int) DB::valor(
        'SELECT COUNT(*) FROM sunat_stock_inicial
          WHERE ' . Empresa::filtro() . ' AND almacen_id = :a AND aplicado_en IS NOT NULL
            AND cantidad > 0 AND costo_unitario = 0',
        Empresa::param() + [':a' => $almacenId]),
], 'Generar movimientos');

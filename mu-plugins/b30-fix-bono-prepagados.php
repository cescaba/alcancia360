<?php
/**
 * TOOL TEMPORAL — Fix conteo del bono Prepagados (umbral 6 ×2).
 *
 * Problema: la regla se guardó por primera vez desde el admin el 30 nov 2026,
 * lo que puso creada_en = 30 nov y reinició el conteo: las ventas del
 * 13/28 nov no cuentan hacia el umbral ni reciben retroactivo.
 *
 * Uso (logueado como administrador, en cualquier URL del sitio):
 *   /?b30_action=ver              → Diagnóstico: config de todas las reglas + conteos.
 *   /?b30_action=fix              → Aplica: retrodata creada_en de la regla Prepagados a
 *                                   2026-11-01 00:00:00 y reprocesa el mes (asesor + espejos
 *                                   del jefe) con el motor de bonos del propio plugin.
 *   /?b30_action=fechas           → Lista las ventas guardadas como 2026-12-01 00:00:00
 *                                   (medianoche, sin hora: las del bug de zona horaria UTC).
 *   /?b30_action=fechas&aplicar=1 → Las regresa a 2026-11-30 19:00:00 y reprocesa el bono.
 *                                   Solo seguro el MISMO 30 nov. Otro día exige &forzar=1.
 *   /?b30_action=fechas&aplicar=1&ids=123,124
 *                                 → Modo seguro para ejecutar OTRO día: solo mueve los IDs
 *                                   indicados (verificados con el asesor por su VIN/OT).
 *
 * Después de usarla, ELIMINAR este archivo. Sin parámetro no hace nada.
 */

if (!defined('ABSPATH')) {
    // mu-plugins siempre carga dentro de WP; guard adicional por si se incluye a mano.
    return;
}

add_action('init', function () {
    if (!isset($_GET['b30_action'])) {
        return;
    }
    if (!current_user_can('manage_options')) {
        wp_die('Solo administradores.');
    }
    $accion = sanitize_key($_GET['b30_action']);

    header('Content-Type: text/html; charset=utf-8');
    echo '<pre style="font:13px/1.5 monospace;white-space:pre-wrap;">';
    echo "TOOL TEMPORAL b30 — " . esc_html(current_time('Y-m-d H:i:s')) . "\n";

    if (!function_exists('billetera_bonus_reglas')) {
        echo "ERROR: el plugin billetera-catalog no está activo.\n</pre>";
        exit;
    }

    if ($accion === 'ver') {
        b30_ver();
    } elseif ($accion === 'fix') {
        b30_fix();
    } elseif ($accion === 'fechas') {
        b30_fechas(isset($_GET['aplicar']) && sanitize_key($_GET['aplicar']) === '1');
    } elseif ($accion === 'detalle') {
        b30_detalle(intval($_GET['user'] ?? 0));
    } else {
        echo "Acción desconocida. Usa ?b30_action=ver | fix | fechas | detalle&user=ID\n";
    }

    echo "\n(Recuerda eliminar este archivo mu-plugin al terminar.)\n</pre>";
    exit;
});

/** Reglas cuyo alcance es la categoría Prepagados. */
function b30_es_prepagados($r) {
    if (strtolower(trim((string) ($r['scope_slug'] ?? ($r['slug'] ?? '')))) === 'prepagados') {
        return true;
    }
    if (strtolower(trim((string) ($r['nombre'] ?? ''))) === 'prepagados') {
        return true;
    }
    $cat_id = intval($r['scope_categoria_id'] ?? 0);
    if ($cat_id > 0) {
        global $wpdb;
        $slug = $wpdb->get_var($wpdb->prepare(
            "SELECT slug FROM {$wpdb->prefix}billetera_categorias WHERE id = %d", $cat_id
        ));
        if (strtolower((string) $slug) === 'prepagados') {
            return true;
        }
    }
    return false;
}

function b30_ver() {
    global $wpdb;
    echo "=== REGLAS CONFIGURADAS (option billetera_bonus_reglas) ===\n";
    foreach (billetera_bonus_reglas() as $r) {
        printf(
            "· id=%s | nombre=%s | activo=%d | umbral=%d | efecto=%s/%s (jefe %s) | banner_desde=%s | banner_hasta=%s | creada_en=%s\n",
            $r['id'] ?? '?',
            $r['nombre'] ?? '?',
            !empty($r['activo']) ? 1 : 0,
            max(1, intval($r['umbral'] ?? 1)),
            $r['efecto_tipo'] ?? 'multiplicar',
            $r['efecto_valor'] ?? ($r['multiplicador'] ?? '?'),
            $r['efecto_jefe_valor'] ?? '-',
            $r['banner_desde'] ?? '(vacío)',
            $r['banner_hasta'] ?? '(vacío)',
            $r['creada_en'] ?? '(vacío)'
        );
        printf(
            "    alcance: cat_id=%s | slug=%s | marca=%s | linea=%s | sub=%s | dealer=%s | ambito=%s\n",
            $r['scope_categoria_id'] ?? '?',
            $r['scope_slug'] ?? '?',
            $r['scope_marca_id'] ?? '?',
            $r['scope_linea_codigo'] ?? '?',
            $r['scope_subcategoria_id'] ?? '?',
            $r['scope_dealer_id'] ?? '?',
            $r['ambito'] ?? '?'
        );
        if (function_exists('billetera_bonus_admin_dry_run')) {
            $dry = billetera_bonus_admin_dry_run($r);
            printf(
                "    este mes (según la regla): %d ventas de %d asesores\n",
                $dry['ventas'],
                $dry['asesores']
            );
        }
    }

    echo "\n=== VENTAS DE PREPAGADOS EN NOVIEMBRE (propias, por usuario) ===\n";
    $ventas = $wpdb->prefix . 'billetera_ventas';
    $sub    = $wpdb->prefix . 'billetera_subcategorias';
    $cat    = $wpdb->prefix . 'billetera_categorias';
    $rows = $wpdb->get_results("
        SELECT v.usuario_id, u.user_login, COUNT(*) AS ventas,
               SUM(v.bonus_multiplier > 1) AS con_x2
        FROM $ventas v
        JOIN $sub s ON v.subcategoria_id = s.id
        JOIN $cat c ON s.categoria_id = c.id
        JOIN {$wpdb->users} u ON u.ID = v.usuario_id
        WHERE v.asesor_id IS NULL
          AND (LOWER(c.slug) = 'prepagados' OR LOWER(c.nombre) = 'prepagados')
          AND v.creado_en >= '2026-11-01 00:00:00'
        GROUP BY v.usuario_id, u.user_login
    ");
    if (!$rows) {
        echo "(ninguna)\n";
    }
    foreach ((array) $rows as $row) {
        printf("· usuario %d (%s): %d ventas, %d con ×2\n", $row->usuario_id, $row->user_login, $row->ventas, $row->con_x2);
    }
}

function b30_fix() {
    global $wpdb;

    // ---- 1) Retrodatar creada_en de la(s) regla(s) Prepagados a inicio de mes ----
    $nuevo = '2026-11-01 00:00:00';
    $reglas = billetera_bonus_reglas();
    $cambiadas = [];
    foreach ($reglas as $i => $r) {
        if (!b30_es_prepagados($r)) {
            continue;
        }
        $actual = trim((string) ($r['creada_en'] ?? ''));
        if ($actual === '' || $actual > $nuevo) {
            $reglas[$i]['creada_en'] = $nuevo;
            $cambiadas[] = ($r['id'] ?? '?') . ': ' . ($actual !== '' ? $actual : '(vacío)') . ' → ' . $nuevo;
        }
    }
    if ($cambiadas) {
        update_option('billetera_bonus_reglas', $reglas, false);
        echo "creada_en retrodatada:\n  - " . implode("\n  - ", $cambiadas) . "\n";
    } else {
        echo "creada_en de Prepagados ya era anterior a $nuevo; sin cambios.\n";
    }

    // ---- 2) Reprocesar noviembre para cada usuario con ventas propias ----
    $ventas = $wpdb->prefix . 'billetera_ventas';
    $sub    = $wpdb->prefix . 'billetera_subcategorias';
    $cat    = $wpdb->prefix . 'billetera_categorias';
    $owners = $wpdb->get_col("
        SELECT DISTINCT v.usuario_id
        FROM $ventas v
        JOIN $sub s ON v.subcategoria_id = s.id
        JOIN $cat c ON s.categoria_id = c.id
        WHERE v.asesor_id IS NULL
          AND (LOWER(c.slug) = 'prepagados' OR LOWER(c.nombre) = 'prepagados')
          AND v.creado_en >= '2026-11-01 00:00:00'
    ");
    if (!$owners) {
        echo "No hay ventas de Prepagados en noviembre; nada que reprocesar.\n</pre>";
        exit;
    }

    $wpdb->query('START TRANSACTION');
    $resultado = [];
    foreach ($owners as $owner_id) {
        $resultado[] = b30_reprocesar_usuario(intval($owner_id), '2026-11-30');
    }
    $wpdb->query('COMMIT');
    if (function_exists('billetera_rank_cache_bust')) {
        billetera_rank_cache_bust();
    }

    echo "\nReprocesado:\n  - " . implode("\n  - ", array_map('esc_html', $resultado)) . "\n";
    echo "\nRecarga el admin de bonos: la columna \"Este mes\" de Prepagados debe mostrar el total real del mes,\ny las ventas del 13/28 nov deben quedar con ×2 si el umbral quedó alcanzado.\n";
}

/**
 * Ventas guardadas con creado_en = '2026-12-01 00:00:00': son ventas del
 * 30 nov registradas entre las 19:00 y 23:59 (el registro usaba la fecha UTC,
 * que ya era 1 dic). Se regresan al 30 nov 19:00 (hora local de Perú).
 *
 * Dos modos:
 *  - Todo (solo el mismo 30 nov, o &forzar=1 otro día).
 *  - Por IDs (&ids=123,124): seguro cualquier día; solo mueve esas filas
 *    verificadas, y exige que sigan en '2026-12-01 00:00:00'.
 */
function b30_fechas($aplicar) {
    global $wpdb;
    $ventas = $wpdb->prefix . 'billetera_ventas';
    $hoy = current_time('Y-m-d');

    $ids_param = trim((string) ($_GET['ids'] ?? ''));
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $ids_param)))));

    echo "=== VENTAS PASADAS A 1/12 (creado_en = '2026-12-01 00:00:00') ===\n";
    $rows = $wpdb->get_results("
        SELECT v.id, v.usuario_id, u.user_login, v.asesor_id, v.cantidad,
               v.monto_comision_sol, v.bonus_multiplier, v.id_type, v.id_value
        FROM $ventas v
        JOIN {$wpdb->users} u ON u.ID = v.usuario_id
        WHERE v.creado_en = '2026-12-01 00:00:00'
        ORDER BY v.id ASC
    ");
    if (!$rows) {
        echo "(ninguna — no hay nada que corregir)\n</pre>";
        exit;
    }
    foreach ($rows as $r) {
        printf(
            "· id=%d usuario %d (%s) %s | %s %s | %d und | S/ %s ×%s\n",
            $r->id,
            $r->usuario_id,
            $r->user_login,
            $r->asesor_id ? '(espejo jefe)' : '(propia)',
            ucfirst((string) $r->id_type),
            $r->id_value,
            $r->cantidad,
            number_format((float) $r->monto_comision_sol, 2, '.', ''),
            rtrim(rtrim(number_format((float) $r->bonus_multiplier, 2, '.', ''), '0'), '.')
        );
    }

    if (!$aplicar) {
        echo "\nRevísalas con el asesor por el VIN/OT: todas deben ser ventas registradas el 30 nov de noche.\n";
        echo "Mismo 30 nov, todas:      ?b30_action=fechas&aplicar=1\n";
        echo "Otro día, solo algunas:   ?b30_action=fechas&aplicar=1&ids=id1,id2,...\n";
        echo "</pre>";
        exit;
    }

    // ---- Determinar qué filas se mueven ----
    if ($ids) {
        // Modo por IDs: el operador confirmó fila por fila (seguro cualquier día).
        $ids_propias = [];
        foreach ($rows as $r) {
            if (in_array(intval($r->id), $ids, true)) {
                $ids_propias[] = intval($r->id);
            }
        }
        $omitidas = array_diff($ids, $ids_propias);
        if ($omitidas) {
            echo "⚠ IDs no encontrados en la lista de medianoche (se ignoran): " . implode(', ', $omitidas) . "\n";
        }
        if (!$ids_propias) {
            echo "Ningún ID válido. Nada que mover.\n</pre>";
            exit;
        }
        echo "Modo por IDs: se moverán " . count($ids_propias) . " fila(s): " . implode(', ', $ids_propias) . "\n";
    } else {
        // Modo todo: solo seguro el mismo 30 nov.
        if ($hoy !== '2026-11-30' && sanitize_key($_GET['forzar'] ?? '') !== '1') {
            echo "⚠ HOY ES $hoy: ya no es seguro distinguir ventas del 30 nov noche de\n";
            echo "ventas legítimas del 1 dic registradas antes de actualizar el código.\n";
            echo "Opciones seguras:\n";
            echo "  - Mover solo algunas:  ?b30_action=fechas&aplicar=1&ids=id1,id2,...\n";
            echo "  - Mover todas:         ?b30_action=fechas&aplicar=1&forzar=1 (solo si TODAS las\n";
            echo "    filas de arriba son del 30 nov; verifica cada VIN/OT con el asesor)\n</pre>";
            exit;
        }
        echo "Modo todas las filas de medianoche.\n";
    }

    // Mover propias + espejos de esas ventas (los espejos comparten la tupla
    // venta-asesor y el mismo creado_en exacto).
    $wpdb->query('START TRANSACTION');
    if ($ids) {
        // 1) Espejos del jefe: misma tupla (asesor, subcategoría, id_type, id_value)
        //    con el creado_en de medianoche, cuya propia va a moverse.
        $idlist = implode(',', $ids_propias);
        $upd_esp = $wpdb->query("
            UPDATE $ventas m
            JOIN $ventas o ON o.id IN ($idlist)
                AND m.asesor_id = o.usuario_id
                AND m.subcategoria_id = o.subcategoria_id
                AND m.id_type = o.id_type
                AND m.id_value = o.id_value
            SET m.creado_en = '2026-11-30 19:00:00'
            WHERE m.creado_en = '2026-12-01 00:00:00'
        ");
        // 2) Propias confirmadas.
        $upd = $wpdb->query("
            UPDATE $ventas
            SET creado_en = '2026-11-30 19:00:00'
            WHERE creado_en = '2026-12-01 00:00:00' AND id IN ($idlist)
        ");
        if ($upd_esp) {
            echo "Espejos del jefe movidos: $upd_esp\n";
        }
    } else {
        $upd = $wpdb->query("
            UPDATE $ventas
            SET creado_en = '2026-11-30 19:00:00'
            WHERE creado_en = '2026-12-01 00:00:00'
        ");
    }

    // Reprocesar el bono de cada asesor dueño de esas ventas (con espejos y jefes).
    $owners = $wpdb->get_col("
        SELECT DISTINCT usuario_id FROM $ventas
        WHERE asesor_id IS NULL AND creado_en = '2026-11-30 19:00:00'
    ");
    $rep = [];
    foreach ((array) $owners as $owner_id) {
        $rep[] = b30_reprocesar_usuario(intval($owner_id), '2026-11-30');
    }
    $wpdb->query('COMMIT');
    if (function_exists('billetera_rank_cache_bust')) {
        billetera_rank_cache_bust();
    }

    echo "\nFilas movidas a 2026-11-30 19:00:00: $upd\n";
    echo "Reprocesado:\n  - " . implode("\n  - ", array_map('esc_html', $rep)) . "\n";
    echo "Verifica en la app que esas ventas aparezcan con 30 nov y con el ×2 si el umbral quedó alcanzado.\n";
}

/**
 * Estado real de un usuario en noviembre: sus ventas propias (con el
 * multiplicador guardado) y los espejos de sus jefes. Para diagnosticar
 * montos/×2 fila por fila.
 */
function b30_detalle($user_id) {
    global $wpdb;
    if ($user_id <= 0) {
        echo "Agrega &user=ID (ej. ?b30_action=detalle&user=716)\n</pre>";
        exit;
    }
    $ventas = $wpdb->prefix . 'billetera_ventas';
    $sub    = $wpdb->prefix . 'billetera_subcategorias';
    $u = get_userdata($user_id);
    echo "=== USUARIO $user_id (" . ($u ? $u->user_login : '?') . ") — NOVIEMBRE ===\n";

    $filas = $wpdb->get_results($wpdb->prepare("
        SELECT v.*, s.nombre AS sub_nombre
        FROM $ventas v
        JOIN $sub s ON s.id = v.subcategoria_id
        WHERE v.usuario_id = %d AND v.asesor_id IS NULL
          AND v.creado_en >= '2026-11-01 00:00:00' AND v.creado_en < '2026-12-01 00:00:00'
        ORDER BY v.creado_en ASC, v.id ASC
    ", $user_id));
    if (!$filas) {
        echo "(sin ventas propias en noviembre)\n</pre>";
        exit;
    }
    $con_x2 = 0;
    $cat    = $wpdb->prefix . 'billetera_categorias';
    $tienda_id = get_user_meta($user_id, '_tienda_asociada', true);
    $dealer_id = $tienda_id ? intval(get_post_meta($tienda_id, '_dealer_id', true)) : 0;
    foreach ($filas as $f) {
        $mult = (float) $f->bonus_multiplier;
        if ($mult > 1) { $con_x2++; }
        printf(
            "· id=%d %s | %s %s | sub %d (%s) | linea %s | S/ %s | ×%s | aplicado=%d\n",
            $f->id,
            $f->creado_en,
            ucfirst((string) $f->id_type),
            $f->id_value,
            $f->subcategoria_id,
            $f->sub_nombre,
            $f->linea_codigo ?: '-',
            number_format((float) $f->monto_comision_sol, 2, '.', ''),
            rtrim(rtrim(number_format($mult, 2, '.', ''), '0'), '.'),
            $f->bonus_aplicado
        );
        // Trazado del motor: por qué esta fila recibe (o no) el bono hoy.
        if (!function_exists('billetera_bonus_find_best_regla')) {
            continue;
        }
        $fymd = substr((string) $f->creado_en, 0, 10);
        $gan = billetera_bonus_find_best_regla(intval($f->subcategoria_id), $dealer_id, $fymd, (string) ($f->linea_codigo ?? ''));
        if (!$gan) {
            echo "    → motor: SIN regla ganadora para esta venta (dealer $dealer_id)\n";
            continue;
        }
        $grupo = billetera_bonus_escalera_grupo($gan, $fymd);
        if (empty($grupo)) {
            $grupo = [billetera_bonus_normalize_regla($gan)];
        }
        $inicio = billetera_bonus_grupo_inicio($grupo, substr($fymd, 0, 7) . '-01 00:00:00');
        list($cond, $cp) = billetera_bonus_cond_v2($gan);
        $params = array_merge([$user_id, (string) $f->creado_en, (string) $f->creado_en, intval($f->id)], $cp, [$inicio]);
        $sql_cnt = $wpdb->prepare("
            SELECT COUNT(v2.id) FROM $ventas v2
            JOIN $sub s2 ON v2.subcategoria_id = s2.id
            JOIN $cat c ON s2.categoria_id = c.id
            WHERE v2.usuario_id = %d AND (v2.creado_en < %s OR (v2.creado_en = %s AND v2.id < %d))
              AND $cond AND v2.creado_en >= %s
        ", ...$params);
        $cnt = (int) $wpdb->get_var($sql_cnt);
        $tramo_txt = 'NINGUNO (count insuficiente)';
        foreach ($grupo as $t) {
            if ($cnt >= max(1, intval($t['umbral'] ?? 1)) - 1) {
                $tramo_txt = 'umbral ' . $t['umbral'] . ' → efecto ' . ($t['efecto_tipo'] ?? '?') . ' ' . ($t['efecto_valor'] ?? '?');
            }
        }
        printf(
            "    → motor: regla=%s | inicio=%s | previas=%d | tramo=%s\n",
            $gan['id'] ?? '?',
            $inicio,
            $cnt,
            $tramo_txt
        );
        // ¿Qué filas exactas está contando? (para ver espejos/filas ajenas)
        $previas = $wpdb->get_results($wpdb->prepare("
            SELECT v2.id, v2.creado_en, v2.asesor_id, v2.usuario_id, v2.id_value
            FROM $ventas v2
            JOIN $sub s2 ON v2.subcategoria_id = s2.id
            JOIN $cat c ON s2.categoria_id = c.id
            WHERE v2.usuario_id = %d AND (v2.creado_en < %s OR (v2.creado_en = %s AND v2.id < %d))
              AND $cond AND v2.creado_en >= %s
            ORDER BY v2.id ASC
        ", ...$params));
        $lista = [];
        foreach ((array) $previas as $p) {
            $lista[] = sprintf('#%d(%s%s %s)', $p->id, $p->asesor_id ? 'ESPEJO de ' . $p->asesor_id . ', ' : '', $p->creado_en, $p->id_value);
        }
        echo "      filas contadas: " . ($lista ? implode(' | ', $lista) : '(ninguna)') . "\n";
        echo "      [dbg] sql: " . preg_replace('/\s+/', ' ', (string) $wpdb->last_query) . "\n";
        if ($wpdb->last_error) {
            echo "      [dbg] error: " . $wpdb->last_error . "\n";
        }
    }
    printf("Propias: %d filas, %d con ×2\n", count($filas), $con_x2);

    $esp = $wpdb->get_results($wpdb->prepare("
        SELECT v.id, v.usuario_id, v.creado_en, v.id_type, v.id_value,
               v.monto_comision_sol, v.bonus_multiplier, s.nombre AS sub_nombre
        FROM $ventas v
        JOIN $sub s ON s.id = v.subcategoria_id
        WHERE v.asesor_id = %d
          AND v.creado_en >= '2026-11-01 00:00:00' AND v.creado_en < '2026-12-01 00:00:00'
        ORDER BY v.id ASC
    ", $user_id));
    echo "\n=== ESPEJOS (comisiones del jefe por sus ventas) ===\n";
    if (!$esp) {
        echo "(ningún espejo — ojo si sus ventas deberían pagar al jefe)\n";
    }
    foreach ((array) $esp as $e) {
        printf(
            "· id=%d jefe=%d %s | %s %s (%s) | S/ %s | ×%s\n",
            $e->id,
            $e->usuario_id,
            $e->creado_en,
            ucfirst((string) $e->id_type),
            $e->id_value,
            $e->sub_nombre,
            number_format((float) $e->monto_comision_sol, 2, '.', ''),
            rtrim(rtrim(number_format((float) $e->bonus_multiplier, 2, '.', ''), '0'), '.')
        );
    }

    // Config de comisiones (asesor y jefe) de las subcategorías que vende —
    // para diagnosticar espejos con monto 0.
    $subs = array_values(array_unique(array_map(function ($f) { return intval($f->subcategoria_id); }, $filas)));
    $dealer_row = $tienda_id ? get_post_meta($tienda_id, '_dealer_id', true) : '';
    echo "\n=== COMISIONES CONFIGURADAS (dealer " . ($dealer_row !== '' ? $dealer_row : 'sin dealer') . ") ===\n";
    if ($subs) {
        $where_dealer = ($dealer_row !== '')
            ? $wpdb->prepare(" AND (c.distribuidor_id = %s OR c.distribuidor_id IS NULL)", $dealer_row)
            : '';
        $coms = $wpdb->get_results("
            SELECT c.subcategoria_id, c.linea_codigo, c.rol, c.distribuidor_id, c.monto, c.moneda, c.activo
            FROM {$wpdb->prefix}billetera_comisiones c
            WHERE c.subcategoria_id IN (" . implode(',', $subs) . ")
              AND c.rol IN ('asesor', 'jefe_venta')" . $where_dealer . "
            ORDER BY c.subcategoria_id, c.rol, c.distribuidor_id IS NULL
        ");
        foreach ((array) $coms as $c) {
            printf(
                "· sub %d linea %s rol %s dealer %s | %s %s | activo=%d\n",
                $c->subcategoria_id,
                $c->linea_codigo ?: '*',
                $c->rol,
                $c->distribuidor_id !== null ? $c->distribuidor_id : 'GENÉRICA',
                $c->monto,
                $c->moneda,
                $c->activo
            );
        }
    }
}

/**
 * Mismo pipeline que el borrado de una venta (billetera_ajax_delete_sale):
 * 1) recalc del asesor con el motor de tramos, 2) borrar y recrear los espejos
 * del jefe del mes, 3) recalc de cada jefe.
 */
function b30_reprocesar_usuario($owner_id, $mes_ref_ymd) {
    global $wpdb;
    $ventas = $wpdb->prefix . 'billetera_ventas';
    $mes_ini = substr($mes_ref_ymd, 0, 7) . '-01 00:00:00';
    $mes_fin = (new DateTime($mes_ini))->modify('first day of next month')->format('Y-m-d H:i:s');
    $tienda_id = get_user_meta($owner_id, '_tienda_asociada', true);

    // 1) Recalc de las filas propias del usuario (usa la config ya corregida).
    billetera_bonus_recalcular_usuario_mes($owner_id, $mes_ref_ymd);

    if (!$tienda_id) {
        return "usuario $owner_id: recalc propio (sin tienda/jefe).";
    }

    // 2) Espejos del jefe: borrar los del mes y recrearlos venta por venta.
    $restantes = $wpdb->get_results($wpdb->prepare("
        SELECT * FROM $ventas
        WHERE usuario_id = %d AND asesor_id IS NULL AND creado_en >= %s AND creado_en < %s
        ORDER BY creado_en ASC, id ASC
    ", $owner_id, $mes_ini, $mes_fin));

    $wpdb->query($wpdb->prepare(
        "DELETE FROM $ventas WHERE asesor_id = %d AND creado_en >= %s AND creado_en < %s",
        $owner_id, $mes_ini, $mes_fin
    ));

    $dealer_id = get_post_meta($tienda_id, '_dealer_id', true);
    $sub = $wpdb->prefix . 'billetera_subcategorias';
    $cat = $wpdb->prefix . 'billetera_categorias';

    foreach ($restantes as $r) {
        $fymd = substr((string) $r->creado_en, 0, 10);
        $gan = billetera_bonus_find_best_regla(intval($r->subcategoria_id), $dealer_id, $fymd, (string) ($r->linea_codigo ?? ''));
        if (!$gan) {
            billetera_register_jefe_comision($tienda_id, intval($r->subcategoria_id), max(1, intval($r->cantidad ?? 1)), $dealer_id, (string) ($r->id_type ?? ''), (string) ($r->id_value ?? ''), $owner_id, (string) $r->creado_en, 1.0, null, null, (string) ($r->linea_codigo ?? ''));
            continue;
        }
        $grupo = billetera_bonus_escalera_grupo($gan, $fymd);
        if (empty($grupo)) {
            $grupo = [billetera_bonus_normalize_regla($gan)];
        }
        $inicio = billetera_bonus_grupo_inicio($grupo, $mes_ini);
        list($cond, $cp) = billetera_bonus_cond_v2($gan);
        $cnt_params = array_merge([$owner_id, (string) $r->creado_en, (string) $r->creado_en, intval($r->id)], $cp, [$inicio]);
        $cnt = (int) $wpdb->get_var($wpdb->prepare("
            SELECT COUNT(v2.id) FROM $ventas v2
            JOIN $sub s ON v2.subcategoria_id = s.id
            JOIN $cat c ON s.categoria_id = c.id
            WHERE v2.usuario_id = %d AND (v2.creado_en < %s OR (v2.creado_en = %s AND v2.id < %d))
              AND $cond AND v2.creado_en >= %s
        ", ...$cnt_params));
        $tr = null;
        foreach ($grupo as $t) {
            if ($cnt >= max(1, intval($t['umbral'] ?? 1)) - 1) {
                $tr = $t;
            }
        }
        $jm = 1.0;
        $jo = null;
        $ja = null;
        if ($tr) {
            $tt = (string) ($tr['efecto_tipo'] ?? 'multiplicar');
            $cj = !empty($tr['aplica_jefe']);
            $tcf = (isset($r->tc_aplicado) && floatval($r->tc_aplicado) > 0) ? floatval($r->tc_aplicado) : billetera_get_tipo_cambio();
            $fac = (($tr['efecto_moneda'] ?? 'USD') === 'PEN') ? 1.0 : $tcf;
            $cant = max(1, intval($r->cantidad ?? 1));
            if ($tt === 'fijo') {
                $fj = round((float) ($tr['efecto_jefe_valor'] ?? 0) * $fac * $cant, 2);
                $jo = ($cj && (float) ($tr['efecto_jefe_valor'] ?? 0) > 0) ? $fj : null;
            } elseif ($tt === 'sumar') {
                $fj = round((float) ($tr['efecto_jefe_valor'] ?? 0) * $fac * $cant, 2);
                $ja = ($cj && (float) ($tr['efecto_jefe_valor'] ?? 0) > 0) ? $fj : null;
            } else {
                $m = (float) ($tr['efecto_valor'] ?? ($tr['multiplicador'] ?? 1));
                $jm = $cj ? $m : 1.0;
            }
        }
        billetera_register_jefe_comision($tienda_id, intval($r->subcategoria_id), max(1, intval($r->cantidad ?? 1)), $dealer_id, (string) ($r->id_type ?? ''), (string) ($r->id_value ?? ''), $owner_id, (string) $r->creado_en, $jm, $jo, $ja, (string) ($r->linea_codigo ?? ''));
    }

    // 3) Recalc de los jefes de la tienda (sus filas espejo son asesor_id = owner,
    //    que el recalc del jefe no toca; aquí se reevalúan sus ventas propias).
    $jefes = array_values(array_filter(array_map('intval', (array) get_post_meta($tienda_id, '_jefes_venta_asociados', true))));
    foreach ($jefes as $jid) {
        billetera_bonus_recalcular_usuario_mes($jid, $mes_ref_ymd);
    }

    return "usuario $owner_id: recalc propio + " . count($restantes) . " espejo(s) recreado(s) + recalc jefes [" . implode(', ', $jefes) . "].";
}

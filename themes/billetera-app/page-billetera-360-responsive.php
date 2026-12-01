<?php
/**
 * Template Name: Mi alcancia 360 Responsive
 * Description: Mi alcancia 360 con diseño responsive (Desktop + Móvil)
 */

if (!is_user_logged_in()) {
    wp_redirect(wp_login_url());
    exit;
}

$current_user = wp_get_current_user();
// Los jefes de venta no registran ventas: redirigirlos a "Mi alcancía".
if (!billetera_puede_registrar($current_user)) {
    if (function_exists('billetera_gerente_o_redirect')) { billetera_gerente_o_redirect(); }
    $url_mov = function_exists('billetera_get_template_url') ? billetera_get_template_url('page-billetera-360-movimientos.php') : '';
    if ($url_mov && $url_mov !== '#') {
        wp_safe_redirect($url_mov);
        exit;
    }
    wp_die('Acceso restringido. Solo asesores y administradores pueden registrar ventas.');
}

// Detectar URL de página con template Mi alcancia 360 Movimientos
function get_page_by_template($template_name) {
    global $wpdb;
    $page = $wpdb->get_row($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts}
         INNER JOIN {$wpdb->postmeta} ON {$wpdb->posts}.ID = {$wpdb->postmeta}.post_id
         WHERE {$wpdb->posts}.post_type = 'page'
         AND {$wpdb->posts}.post_status = 'publish'
         AND {$wpdb->postmeta}.meta_key = '_wp_page_template'
         AND {$wpdb->postmeta}.meta_value = %s
         LIMIT 1",
        $template_name
    ));
    return $page ? get_permalink($page->ID) : '#';
}

$movimientos_url = get_page_by_template('page-billetera-360-movimientos.php');
$alcancia_img   = billetera_asset_url('/assets/img/alcancia.svg');

$meses_cortos = array('ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic');
$hoy_label = 'Hoy · ' . current_time('j') . ' ' . $meses_cortos[intval(current_time('n')) - 1] . ' ' . current_time('Y');

// Solo backoffice (administrator / administrador_hyundai) puede elegir la
// fecha de venta; para el resto el campo va bloqueado y el servidor fuerza
// la fecha y hora del registro.
$b360_puede_elegir_fecha = current_user_can('manage_billetera_catalog');
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi alcancia 360</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo billetera_asset_url('/assets/css/billetera-360-fonts.css'); ?>">
    <link rel="stylesheet" href="<?php echo billetera_asset_url('/assets/css/billetera-360-responsive.css'); ?>">
    <link rel="stylesheet" href="<?php echo billetera_asset_url('/assets/css/billetera-360-header.css'); ?>">
    <link rel="stylesheet" href="<?php echo billetera_asset_url('/assets/css/billetera-360-registro.css'); ?>">
    <link rel="stylesheet" href="<?php echo billetera_asset_url('/assets/css/billetera-360-adjuntos.css?v=3'); ?>">
    <link rel="stylesheet" href="<?php echo billetera_asset_url('/assets/css/popup-racha.css'); ?>">
    <link rel="stylesheet" href="<?php echo billetera_asset_url('/assets/css/popup-primera.css'); ?>">
</head>
<body <?php body_class(); ?>>

<?php get_template_part('template-parts/header-app'); ?>

<div class="site-wrapper">
    <!-- MAIN CONTENT -->
    <div class="main-content">

        <!-- SCREEN: REGISTRO VENTA -->
        <div class="screen active" id="screen-registro">
            <div class="reg-wrap">

                <div class="reg-head">
                    <h1 class="reg-title">Registrar venta</h1>
                </div>

                <div class="reg-body">

                    <!-- Alcancía -->
                    <div class="alcancia">
                        <div class="alcancia__pig">
                            <img class="alcancia__pig-base" src="<?php echo esc_url($alcancia_img); ?>" alt="Alcancía">
                            <img class="alcancia__pig-fill" id="alcancia-pig-fill" src="<?php echo esc_url($alcancia_img); ?>" alt="">
                        </div>
                        <div class="alcancia__info">
                            <div class="alcancia__label">Mi pocito</div>
                            <div class="alcancia__balance" id="alcancia-balance">S/ 0.00</div>
                            <div class="alcancia__bar"><div class="alcancia__bar-fill" id="alcancia-bar-fill"></div></div>
                            <div class="alcancia__missing">Te faltan <b id="alcancia-missing">S/ 0.00</b></div>
                        </div>
                    </div>

                    <!-- Identificar con -->
                    <p class="reg-label">Identificar con</p>
                    <div class="reg-seg" id="id-seg">
                        <button type="button" data-type="placa">Placa</button>
                        <button type="button" data-type="vin">VIN</button>
                        <button type="button" data-type="ot">OT</button>
                        <button type="button" data-type="factura" class="is-active">Factura</button>
                    </div>

                    <!-- Identificador -->
                    <p class="reg-label" id="id-label">N° Factura</p>
                    <div class="reg-field">
                        <input type="text" id="id-input" placeholder="F001-000123">
                    </div>

                    <!-- Fecha de venta -->
                    <p class="reg-label">Fecha de venta</p>
                    <div class="reg-field">
                        <input type="date" id="fecha-input" value="<?php echo current_time('Y-m-d'); ?>" <?php echo $b360_puede_elegir_fecha ? '' : 'disabled title="La fecha se registra automáticamente con el día y hora actual"'; ?>>
                    </div>

                    <!-- Marca -->
                    <p class="reg-label">Marca</p>
                    <div class="reg-field">
                        <select id="marca-select">
                            <option value="">Selecciona una marca</option>
                        </select>
                    </div>

                    <!-- Documento adjunto (opcional) -->
                    <div data-adjuntos data-adjuntos-variant="movil"></div>

                    <!-- Categoría -->
                    <p class="reg-label">Categoría</p>
                    <div class="reg-field">
                        <select id="cat-select" disabled>
                            <option value="">Primero elige una marca</option>
                        </select>
                    </div>

                    <!-- Subcategoría -->
                    <p class="reg-label">Subcategoría</p>
                    <div class="reg-field">
                        <select id="sub-select" disabled>
                            <option value="">Primero elige una categoría</option>
                        </select>
                    </div>

                    <!-- Cantidad -->
                    <div id="cantidad-wrap" style="display: none;">
                        <p class="reg-label">Cantidad</p>
                        <div class="reg-field reg-qty">
                            <button type="button" class="reg-qty__btn" id="cantidad-minus" aria-label="Quitar una unidad">−</button>
                            <input type="number" id="cantidad-input" min="1" value="1">
                            <button type="button" class="reg-qty__btn" id="cantidad-plus" aria-label="Agregar una unidad">+</button>
                        </div>
                    </div>

                    <!-- Agregar producto a la venta -->
                    <button type="button" class="reg-add" id="add-item-btn" disabled>Agregar a la venta</button>

                    <!-- Carrito: productos de esta venta -->
                    <div class="reg-cart" id="reg-cart" hidden>
                        <div class="reg-cart__head">
                            <span>Productos en esta venta</span>
                            <span class="reg-cart__count" id="cart-count">0</span>
                        </div>
                        <div class="reg-cart__list" id="cart-list"></div>
                        <div class="reg-cart__total">
                            <span>Total</span>
                            <span id="cart-total">S/ 0.00</span>
                        </div>
                    </div>

                    <!-- Comisión -->
                    <div class="reg-comision" id="reg-comision">
                        <span class="reg-comision__label">Comisión a registrar</span>
                        <span class="reg-comision__value" id="preview-amt">S/ 0.00</span>
                    </div>

                    <!-- Submit -->
                    <button class="reg-submit" id="submit-btn" disabled>Registrar venta</button>
                    <p class="reg-note">La comisión se acredita al cierre del mes previa validación del jefe de taller.</p>

                </div>
            </div>

            <!-- DESKTOP: Registrar venta -->
            <div class="reg-desk">
                <div class="reg-desk__head">
                    <div>
                        <div class="reg-desk__title">Registrar venta</div>
                        <div class="reg-desk__sub">Identifica el vehículo y elige el producto vendido. La comisión sale del catálogo oficial.</div>
                    </div>
                </div>

                <div class="reg-desk__grid">
                    <div class="reg-desk__form">
                        <div class="reg-desk__label">Identificar con</div>
                        <div class="reg-desk__seg" id="desk-id-seg">
                            <button type="button" data-type="placa">Placa</button>
                            <button type="button" data-type="vin">VIN</button>
                            <button type="button" data-type="ot">OT</button>
                            <button type="button" data-type="factura" class="is-active">Factura</button>
                        </div>

                        <div class="reg-desk__row" style="margin-bottom: 18px;">
                            <div>
                                <div class="reg-desk__label" id="desk-id-label">N° Factura</div>
                                <input type="text" id="desk-id-input" placeholder="F001-000123">
                            </div>
                            <div>
                                <div class="reg-desk__label">Fecha de venta</div>
                                <input type="date" id="desk-fecha-input" value="<?php echo current_time('Y-m-d'); ?>" <?php echo $b360_puede_elegir_fecha ? '' : 'disabled title="La fecha se registra automáticamente con el día y hora actual"'; ?>>
                            </div>
                        </div>

                        <div class="reg-desk__label">Marca</div>
                        <select id="desk-marca-select">
                            <option value="">Selecciona una marca</option>
                        </select>

                        <!-- Documento adjunto (opcional) -->
                        <div data-adjuntos data-adjuntos-variant="desk"></div>

                        <div class="reg-desk__row">
                            <div>
                                <div class="reg-desk__label">Categoría</div>
                                <select id="desk-cat-select" disabled>
                                    <option value="">Primero elige una marca</option>
                                </select>
                            </div>
                            <div>
                                <div class="reg-desk__label">Subcategoría</div>
                                <select id="desk-sub-select" disabled>
                                    <option value="">Primero elige una categoría</option>
                                </select>
                            </div>
                        </div>

                        <div class="reg-desk__cantidad" id="desk-cantidad-wrap" style="display: none;">
                            <div class="reg-desk__label">Cantidad</div>
                            <div class="reg-qty">
                                <button type="button" class="reg-qty__btn" id="desk-cantidad-minus" aria-label="Quitar una unidad">−</button>
                                <input type="number" id="desk-cantidad-input" min="1" value="1">
                                <button type="button" class="reg-qty__btn" id="desk-cantidad-plus" aria-label="Agregar una unidad">+</button>
                            </div>
                        </div>

                        <button type="button" class="reg-add" id="desk-add-item-btn" disabled>Agregar a la venta</button>

                        <!-- Carrito: productos de esta venta -->
                        <div class="reg-cart" id="desk-cart" hidden>
                            <div class="reg-cart__head">
                                <span>Productos en esta venta</span>
                                <span class="reg-cart__count" id="desk-cart-count">0</span>
                            </div>
                            <div class="reg-cart__list" id="desk-cart-list"></div>
                            <div class="reg-cart__total">
                                <span>Total</span>
                                <span id="desk-cart-total">S/ 0.00</span>
                            </div>
                        </div>

                        <div class="reg-desk__foot">
                            <div class="reg-desk__note">La comisión se acredita al cierre del mes previa validación del jefe de taller.</div>
                            <div class="reg-desk__actions">
                                <button type="button" class="reg-desk__clear" id="desk-clear">Limpiar</button>
                                <button type="button" class="reg-desk__submit" id="desk-submit" disabled>Registrar venta</button>
                            </div>
                        </div>
                    </div>

                    <div class="reg-desk__side">
                        <div class="reg-desk__comision" id="desk-comision">
                            <div class="reg-desk__label">Comisión a registrar</div>
                            <div class="reg-desk__comision-val" id="desk-preview-amt">S/ 0.00</div>
                            <div class="reg-desk__comision-hint" id="desk-preview-hint">Elige categoría y subcategoría para ver el monto.</div>
                        </div>

                        <div class="reg-desk__alcancia">
                            <div class="reg-desk__alcancia-pig">
                                <img src="<?php echo esc_url($alcancia_img); ?>" alt="Alcancía">
                                <img id="desk-pig-fill" src="<?php echo esc_url($alcancia_img); ?>" alt="">
                            </div>
                            <div class="reg-desk__alcancia-info">
                                <div class="reg-desk__label">En tu alcancía</div>
                                <div class="reg-desk__alcancia-bal" id="desk-balance">S/ 0.00</div>
                                <div class="reg-desk__alcancia-bar"><div id="desk-bar-fill"></div></div>
                                <div class="reg-desk__alcancia-missing">Te faltan <b id="desk-faltan">S/ 0.00</b></div>
                            </div>
                        </div>

                        <div class="reg-desk__recent">
                            <div class="reg-desk__recent-head">Tus últimos registros</div>
                            <div id="desk-recent"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- BOTTOM TABBAR -->
        <?php get_template_part('template-parts/bottom-tabbar'); ?>
    </div>
</div>

<!-- OVERLAY DE CELEBRACIÓN -->
<div class="overlay" id="overlay">
    <div class="celebrate">
        <div class="celebrate__pig">
            <div class="celebrate__rings">
                <span></span><span></span>
            </div>
            <div class="burst-zone" id="burst-zone"></div>
            <img class="celebrate__pig-base" src="<?php echo esc_url($alcancia_img); ?>" alt="Alcancía">
            <img class="celebrate__pig-fill" id="celebrate-pig-fill" src="<?php echo esc_url($alcancia_img); ?>" alt="">
        </div>
        <div class="celebrate__amount" id="gain-amount">+S/ 0.00</div>
        <div class="celebrate__bonus" id="gain-bonus" hidden></div>
        <div class="celebrate__label">Comisión acreditada</div>
        <button class="celebrate__btn" id="continue-btn">Ver mi alcancía</button>
    </div>
</div>

<!-- POPUP DE RACHA (semana perfecta): se muestra al cerrar la celebración -->
<?php get_template_part('template-parts/popup-racha'); ?>

<!-- POPUP PRIMERA MONEDA DEL MES: entra a la misma cola tras una venta -->
<?php get_template_part('template-parts/popup-primera'); ?>

<?php if (isset($_GET['primera_test'])): ?>
<script>
// PRUEBA del popup de primera moneda: ?primera_test=1 (datos de ejemplo).
document.addEventListener('DOMContentLoaded', function () {
    if (window.BilleteraPopupPrimera) {
        window.BilleteraPopupPrimera.show({
            monto: 175, hora: '7:42 a.m.', mes: 'noviembre',
            pct: 89, saludo: '¡Madrugador!', mes_key: 'test'
        });
    }
});
</script>
<?php endif; ?>

<script>
window.billetera = {
    ajax_url: '<?php echo admin_url('admin-ajax.php'); ?>',
    movimientos_url: '<?php echo esc_url($movimientos_url); ?>',
    nonce_register_sale: '<?php echo wp_create_nonce('billetera_register_sale'); ?>',
    nonce_get_balance: '<?php echo wp_create_nonce('billetera_get_balance'); ?>',
    nonce_get_comision: '<?php echo wp_create_nonce('billetera_get_comision'); ?>',
    nonce_get_all_movements: '<?php echo wp_create_nonce('billetera_get_all_movements'); ?>',
    nonce_change_password: '<?php echo wp_create_nonce('billetera_change_password'); ?>'
};
</script>
<script src="<?php echo billetera_asset_url('/assets/js/billetera-adjuntos.js?v=2'); ?>"></script>
<script src="<?php echo billetera_asset_url('/assets/js/billetera-360-logic.js?v=2'); ?>"></script>
<script src="<?php echo billetera_asset_url('/assets/js/billetera-360-logic-desk.js?v=2'); ?>"></script>

<?php
// PRUEBA del popup de racha: ?racha_test=1 (cualquier usuario de la app).
// Muestra el popup al cargar la página sin necesidad de registrar una venta.
if (isset($_GET['racha_test'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.BilleteraPopupRacha) {
        window.BilleteraPopupRacha.show({ dias: 6, pct: 12, semana: 'test' });
    }
});
</script>
<?php endif; ?>

</body>
</html>

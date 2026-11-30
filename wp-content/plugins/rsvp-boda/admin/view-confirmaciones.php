<?php
/**
 * Pantalla "Confirmaciones": contadores, tabla filtrable y exportación CSV.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$contadores = RSVP_Boda_DB::obtener_contadores();
// Personas (titulares + sus +1) sacadas de la misma lista que la pantalla Mesas: así cuadran siempre.
$resumen    = RSVP_Boda_Mesas::resumen_confirmadas();
$num_mas_uno = $resumen['personas'] - $contadores['confirmados'];

$tabla = new RSVP_Boda_List_Table();
$tabla->prepare_items();

global $wpdb;
$canciones = $wpdb->get_results(
	'SELECT nombre_completo, cancion FROM ' . rsvp_boda_tabla_respuestas() . " WHERE cancion IS NOT NULL AND cancion != '' ORDER BY creado_en ASC",
	ARRAY_A
);

$url_export = wp_nonce_url( admin_url( 'admin-post.php?action=rsvp_boda_export' ), 'rsvp_boda_export' );
?>
<div class="wrap rsvp-boda-wrap">
	<h1 class="wp-heading-inline">Confirmaciones</h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . RSVP_Boda_Manual::PAGINA ) ); ?>" class="page-title-action">Añadir confirmación por teléfono</a>
	<a href="<?php echo esc_url( $url_export ); ?>" class="page-title-action">Exportar a CSV</a>
	<hr class="wp-header-end">

	<div class="rsvp-boda-contadores">
		<div class="rsvp-boda-contador">
			<span class="rsvp-boda-contador__numero"><?php echo esc_html( $resumen['personas'] ); ?></span>
			<span class="rsvp-boda-contador__etiqueta">Personas que vienen</span>
			<span class="rsvp-boda-contador__detalle">
				<?php echo esc_html( $contadores['confirmados'] . ( 1 === $contadores['confirmados'] ? ' confirmación' : ' confirmaciones' ) . ' + ' . $num_mas_uno . ' acompañante' . ( 1 === $num_mas_uno ? '' : 's' ) ); ?>
			</span>
		</div>
		<a class="rsvp-boda-contador rsvp-boda-contador--enlace" href="<?php echo esc_url( admin_url( 'admin.php?page=rsvp-boda-mesas' ) ); ?>">
			<span class="rsvp-boda-contador__numero"><?php echo esc_html( $resumen['sin_mesa'] ); ?></span>
			<span class="rsvp-boda-contador__etiqueta">Sin mesa todavía</span>
			<span class="rsvp-boda-contador__detalle">Ir a Mesas &rarr;</span>
		</a>
		<div class="rsvp-boda-contador">
			<span class="rsvp-boda-contador__numero"><?php echo esc_html( $contadores['no_vienen'] ); ?></span>
			<span class="rsvp-boda-contador__etiqueta">No vienen</span>
		</div>
		<div class="rsvp-boda-contador">
			<span class="rsvp-boda-contador__numero"><?php echo esc_html( $contadores['pendientes'] ); ?></span>
			<span class="rsvp-boda-contador__etiqueta">Pendientes de responder</span>
		</div>
		<div class="rsvp-boda-contador">
			<span class="rsvp-boda-contador__numero"><?php echo esc_html( $resumen['con_alergias'] ); ?></span>
			<span class="rsvp-boda-contador__etiqueta">Personas con alergias/menú especial</span>
		</div>
	</div>

	<?php if ( ! empty( $contadores['bus_por_parada'] ) ) : ?>
		<p class="rsvp-boda-bus-resumen">
			<strong>Plazas de autobús por parada:</strong>
			<?php
			$partes = array();
			foreach ( $contadores['bus_por_parada'] as $fila ) {
				$partes[] = esc_html( $fila['parada_bus'] ) . ' (' . esc_html( $fila['total'] ) . ')';
			}
			echo implode( ' &middot; ', $partes );
			?>
		</p>
	<?php endif; ?>

	<?php if ( $canciones ) : ?>
		<details class="rsvp-boda-canciones">
			<summary><strong>Canciones pedidas (<?php echo count( $canciones ); ?>)</strong> — lista para pasar al DJ</summary>
			<textarea readonly rows="8" class="large-text" id="rsvp-boda-lista-canciones"><?php
			foreach ( $canciones as $fila ) {
				echo esc_textarea( $fila['cancion'] . ' (' . $fila['nombre_completo'] . ')' ) . "\n";
			}
			?></textarea>
			<button type="button" class="button rsvp-boda-copiar" data-copiar="rsvp-boda-lista-canciones">Copiar lista</button>
		</details>
	<?php endif; ?>

	<?php
	// Una línea por persona que viene (titular o +1) con alergias o menú infantil, para el catering.
	$lineas_alergias = array();
	foreach ( $resumen['por_respuesta'] as $personas_respuesta ) {
		foreach ( $personas_respuesta as $persona ) {
			$alergia = trim( (string) $persona['alergias'] );
			if ( '' === $alergia && ! $persona['menu_infantil'] ) {
				continue;
			}
			$partes = array();
			if ( '' !== $alergia ) {
				$partes[] = $alergia;
			}
			if ( $persona['menu_infantil'] ) {
				$partes[] = 'menú infantil';
			}
			$quien = $persona['nombre'];
			if ( 'acompanante' === $persona['tipo'] ) {
				$quien .= ' (+1 de ' . $persona['de'] . ')';
			}
			$lineas_alergias[] = $quien . ': ' . implode( '; ', $partes ) . ' — ' . ( '' !== $persona['mesa'] ? $persona['mesa'] : 'sin mesa' );
		}
	}
	?>
	<?php if ( $lineas_alergias ) : ?>
		<details class="rsvp-boda-canciones">
			<summary><strong>Alergias y menús especiales por persona (<?php echo count( $lineas_alergias ); ?>)</strong> — lista para pasar al catering</summary>
			<textarea readonly rows="8" class="large-text" id="rsvp-boda-lista-alergias"><?php
			foreach ( $lineas_alergias as $linea ) {
				echo esc_textarea( $linea ) . "\n";
			}
			?></textarea>
			<button type="button" class="button rsvp-boda-copiar" data-copiar="rsvp-boda-lista-alergias">Copiar lista</button>
		</details>
	<?php endif; ?>

	<form method="get">
		<input type="hidden" name="page" value="rsvp-boda-confirmaciones" />
		<?php
		$tabla->views();
		$tabla->search_box( 'Buscar por nombre', 'rsvp-boda-buscar' );
		$tabla->display();
		?>
	</form>
</div>

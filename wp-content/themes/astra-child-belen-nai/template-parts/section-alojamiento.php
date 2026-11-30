<?php
/**
 * 5. Alojamientos recomendados.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! boda_theme_hay_alojamiento() ) {
	return;
}

$contenido = rsvp_boda_get_option( 'alojamiento_html' );
?>
<section id="alojamiento" class="boda-seccion boda-seccion--alojamiento">
	<div class="boda-seccion__contenido">
		<h2 class="boda-seccion__titulo">Alojamientos recomendados</h2>
		<div class="boda-contenido-libre"><?php echo wp_kses_post( wpautop( $contenido ) ); ?></div>
	</div>
</section>

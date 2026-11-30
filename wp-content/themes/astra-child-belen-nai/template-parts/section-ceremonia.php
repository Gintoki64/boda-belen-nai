<?php
/**
 * 3. Ceremonia y celebración: mapa ilustrado del recorrido, hora, lugar y mapas embebidos.
 * ("Cómo llegar y aparcamiento" quitado a petición del usuario el 2026-11-30.)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section id="ceremonia" class="boda-seccion boda-seccion--ceremonia">

	<div class="boda-seccion__contenido">
		<h2 class="boda-seccion__titulo">Ceremonia y celebración</h2>

		<figure class="boda-ceremonia__ilustracion">
			<img
				src="<?php echo esc_url( get_stylesheet_directory_uri() . '/assets/images/mapa-boda.png' ); ?>"
				width="1400" height="827" loading="lazy" decoding="async"
				alt="Mapa ilustrado: de Sevilla a Villarrasa, donde es la ceremonia, y de allí a Lucena del Puerto, donde es la celebración"
			/>
		</figure>

		<div class="boda-ceremonia__bloques">
			<div class="boda-ceremonia__bloque">
				<h3>Ceremonia</h3>
				<p class="boda-ceremonia__hora"><?php echo esc_html( rsvp_boda_get_option( 'hora_ceremonia' ) ); ?></p>
				<p>
					<strong><?php echo esc_html( rsvp_boda_get_option( 'lugar_ceremonia' ) ); ?></strong><br />
					<?php echo esc_html( rsvp_boda_get_option( 'direccion_ceremonia' ) ); ?>
				</p>
				<?php if ( rsvp_boda_get_option( 'mapa_ceremonia_url' ) ) : ?>
					<iframe
						class="boda-mapa"
						src="<?php echo esc_url( rsvp_boda_get_option( 'mapa_ceremonia_url' ) ); ?>"
						loading="lazy"
						referrerpolicy="no-referrer-when-downgrade"
						title="Mapa de la ceremonia"
					></iframe>
				<?php endif; ?>
			</div>

			<div class="boda-ceremonia__bloque">
				<h3>Celebración</h3>
				<?php if ( rsvp_boda_get_option( 'hora_banquete' ) ) : ?>
					<p class="boda-ceremonia__hora"><?php echo esc_html( rsvp_boda_get_option( 'hora_banquete' ) ); ?></p>
				<?php endif; ?>
				<p>
					<strong><?php echo esc_html( rsvp_boda_get_option( 'lugar_banquete' ) ); ?></strong><br />
					<?php echo esc_html( rsvp_boda_get_option( 'direccion_banquete' ) ); ?>
				</p>
				<?php if ( rsvp_boda_get_option( 'mapa_banquete_url' ) ) : ?>
					<iframe
						class="boda-mapa"
						src="<?php echo esc_url( rsvp_boda_get_option( 'mapa_banquete_url' ) ); ?>"
						loading="lazy"
						referrerpolicy="no-referrer-when-downgrade"
						title="Mapa de la celebración"
					></iframe>
				<?php endif; ?>
			</div>
		</div>

	</div>
</section>

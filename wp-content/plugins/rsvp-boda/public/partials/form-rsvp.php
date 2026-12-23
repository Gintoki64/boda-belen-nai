<?php
/**
 * Markup del formulario RSVP. Variables recibidas desde rsvp_boda_render_form():
 * $slug, $clave_acceso, $invitado, $respuesta_previa, $permite_acompanantes, $nombre_prefijado, $paradas_bus.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$nombre_valor    = $respuesta_previa['nombre_completo'] ?? $nombre_prefijado;
$mote_valor      = (string) ( $respuesta_previa['mote'] ?? '' );
$asiste_valor    = $respuesta_previa['asiste'] ?? '';
$acompanantes_previos = $respuesta_previa ? rsvp_boda_decodificar_acompanantes( $respuesta_previa['acompanantes'] ) : array();
$alergias_valor  = $respuesta_previa['alergias'] ?? '';
$bus_valor       = $respuesta_previa['necesita_bus'] ?? 'no';
$parada_valor    = $respuesta_previa['parada_bus'] ?? '';
$cancion_valor   = $respuesta_previa['cancion'] ?? '';
$telefono_valor  = $respuesta_previa['telefono'] ?? '';
$email_valor     = $respuesta_previa['email'] ?? '';
?>
<div class="rsvp-boda-form-wrap">

	<?php if ( $respuesta_previa ) : ?>
		<p class="rsvp-boda-aviso-previo" id="rsvp-boda-aviso-previo" role="status">
			Ya habías confirmado tu asistencia. Puedes modificar tu respuesta y volver a enviarla cuando quieras.
			<?php if ( ! $slug && '1' === rsvp_boda_get_option( 'formulario_activado', '1' ) ) : ?>
				<?php // Mismo móvil para dos personas: sin esto, la segunda sobrescribiría la respuesta de la primera. ?>
				<br />
				<button type="button" class="rsvp-boda-nueva-respuesta" id="rsvp-boda-nueva-respuesta">
					¿No eres <?php echo esc_html( $respuesta_previa['nombre_completo'] ); ?>? Enviar una respuesta nueva
				</button>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( '1' !== rsvp_boda_get_option( 'formulario_activado', '1' ) ) : ?>
		<p class="rsvp-boda-cerrado" role="status">
			El plazo para confirmar ya se ha cerrado. Si necesitas avisarnos de algo, llámanos al
			<?php echo esc_html( rsvp_boda_get_option( 'telefono_contacto', '' ) ); ?>.
		</p>
	<?php else : ?>

	<form id="rsvp-boda-form" class="rsvp-boda-form" novalidate>
		<?php wp_nonce_field( RSVP_Boda_Ajax::NONCE_ACTION, 'nonce' ); ?>
		<input type="hidden" name="guest_slug" value="<?php echo esc_attr( $slug ); ?>" />
		<input type="hidden" name="acceso" value="<?php echo esc_attr( $clave_acceso ); ?>" />
		<input type="hidden" name="nueva" value="0" />

		<p class="rsvp-boda-campo rsvp-boda-honeypot" aria-hidden="true">
			<label for="rsvp_boda_web">Deja este campo vacío</label>
			<input type="text" id="rsvp_boda_web" name="rsvp_boda_web" tabindex="-1" autocomplete="off" />
		</p>

		<p class="rsvp-boda-campo">
			<label for="rsvp-nombre">Nombre y apellidos <span class="rsvp-boda-obligatorio">*</span></label>
			<input type="text" id="rsvp-nombre" name="nombre_completo" required maxlength="191" value="<?php echo esc_attr( $nombre_valor ); ?>" />
		</p>

		<?php // Opcional: los tunos se conocen por el mote, así la pareja los reconoce en Confirmaciones. ?>
		<div class="rsvp-boda-campo rsvp-boda-tuno">
			<label class="rsvp-boda-tuno__casilla"><input type="checkbox" id="rsvp-es-tuno" name="es_tuno" value="1" <?php checked( '' !== $mote_valor ); ?> /> Soy tuno/a</label>
			<p class="rsvp-boda-tuno__mote" id="rsvp-boda-bloque-mote" <?php echo '' !== $mote_valor ? '' : 'hidden'; ?>>
				<label for="rsvp-mote">Tu mote en la tuna</label>
				<input type="text" id="rsvp-mote" name="mote" maxlength="100" value="<?php echo esc_attr( $mote_valor ); ?>" />
			</p>
		</div>

		<fieldset class="rsvp-boda-campo">
			<legend>¿Asistes? <span class="rsvp-boda-obligatorio">*</span></legend>
			<label><input type="radio" name="asiste" value="si" required <?php checked( 'si', $asiste_valor ); ?> /> Sí, allí estaré</label>
			<label><input type="radio" name="asiste" value="no" <?php checked( 'no', $asiste_valor ); ?> /> No podré ir</label>
		</fieldset>

		<?php // Lo tuyo primero y después lo de cada acompañante, para que no se mezclen. ?>
		<div data-solo-si-asiste <?php echo 'no' === $asiste_valor ? 'hidden' : ''; ?>>
		<p class="rsvp-boda-campo">
			<label for="rsvp-alergias">Tus alergias, intolerancias o menú especial <span class="rsvp-boda-opcional">(si tienes)</span></label>
			<textarea id="rsvp-alergias" name="alergias" rows="2"><?php echo esc_textarea( $alergias_valor ); ?></textarea>
		</p>
		</div>

		<div id="rsvp-boda-bloque-acompanantes" class="rsvp-boda-campo" hidden>
			<label for="rsvp-num-acompanantes">¿Cuántas personas vienen contigo?</label>
			<select id="rsvp-num-acompanantes"></select>
			<div id="rsvp-boda-nombres-acompanantes"></div>
		</div>

		<?php // Solo para quien viene: con "No podré ir" se oculta (y el servidor no guarda nada de esto). ?>
		<div id="rsvp-boda-bloque-asistencia" data-solo-si-asiste <?php echo 'no' === $asiste_valor ? 'hidden' : ''; ?>>

		<?php if ( '1' === rsvp_boda_get_option( 'bus_activado', '0' ) ) : ?>
			<fieldset class="rsvp-boda-campo">
				<legend>¿Necesitas el autobús?</legend>
				<label><input type="radio" name="necesita_bus" value="si" <?php checked( 'si', $bus_valor ); ?> /> Sí</label>
				<label><input type="radio" name="necesita_bus" value="no" <?php checked( 'no', $bus_valor ); ?> /> No</label>
			</fieldset>
			<p class="rsvp-boda-campo" id="rsvp-boda-bloque-parada" <?php echo 'si' === $bus_valor ? '' : 'hidden'; ?>>
				<label for="rsvp-parada-bus">Parada</label>
				<select id="rsvp-parada-bus" name="parada_bus">
					<option value="">Elige tu parada</option>
					<?php foreach ( $paradas_bus as $parada ) : ?>
						<option value="<?php echo esc_attr( $parada ); ?>" <?php selected( $parada, $parada_valor ); ?>><?php echo esc_html( $parada ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endif; ?>

		<p class="rsvp-boda-campo">
			<label for="rsvp-cancion">¿Alguna canción que no puede faltar? <span class="rsvp-boda-opcional">(opcional)</span></label>
			<input type="text" id="rsvp-cancion" name="cancion" value="<?php echo esc_attr( $cancion_valor ); ?>" />
		</p>
		</div>

		<?php $telefono_obligatorio = 'no' !== $asiste_valor; // Quien no viene puede dejarlo en blanco. ?>
		<p class="rsvp-boda-campo">
			<label for="rsvp-telefono">Teléfono de contacto
				<span class="rsvp-boda-obligatorio" id="rsvp-telefono-obligatorio" <?php echo $telefono_obligatorio ? '' : 'hidden'; ?>>*</span>
				<span class="rsvp-boda-opcional" id="rsvp-telefono-opcional" <?php echo $telefono_obligatorio ? 'hidden' : ''; ?>>(opcional)</span>
			</label>
			<input type="tel" id="rsvp-telefono" name="telefono" <?php echo $telefono_obligatorio ? 'required' : ''; ?> maxlength="30" value="<?php echo esc_attr( $telefono_valor ); ?>" />
		</p>

		<p class="rsvp-boda-campo">
			<label for="rsvp-email">Email <span class="rsvp-boda-opcional">(opcional, para enviarte un resumen)</span></label>
			<input type="email" id="rsvp-email" name="email" maxlength="191" value="<?php echo esc_attr( $email_valor ); ?>" />
		</p>

		<div id="rsvp-boda-mensajes" role="alert" aria-live="assertive"></div>

		<button type="submit" class="rsvp-boda-boton-enviar">Enviar confirmación</button>
	</form>

	<script type="application/json" id="rsvp-boda-acompanantes-previos"><?php echo wp_json_encode( array_values( $acompanantes_previos ) ); ?></script>

	<?php endif; ?>
</div>

<?php
/**
 * Pantalla Boda → Añadir confirmación (y "Editar" desde Confirmaciones, con ?id=).
 * Formulario sencillo, sin AJAX: lo guarda RSVP_Boda_Manual::guardar().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$id        = absint( $_GET['id'] ?? 0 );
$respuesta = $id ? RSVP_Boda_DB::obtener_respuesta_por_id( $id ) : null;
if ( $id && ! $respuesta ) {
	echo '<div class="wrap"><h1>Editar confirmación</h1><p>Esa confirmación ya no existe.</p></div>';
	return;
}

$valor        = static fn( string $campo, string $defecto = '' ): string => (string) ( $respuesta[ $campo ] ?? $defecto );
$acompanantes = $respuesta ? array_values( rsvp_boda_decodificar_acompanantes( $respuesta['acompanantes'] ) ) : array();
$num_acomp    = count( $acompanantes );
$asiste       = $valor( 'asiste', 'si' );
$paradas      = RSVP_Boda_Manual::paradas();
$parada_valor = $valor( 'parada_bus' );
// Una parada antigua que ya no está en la lista se sigue ofreciendo, para no perderla al guardar.
if ( '' !== $parada_valor && ! in_array( $parada_valor, $paradas, true ) ) {
	$paradas[] = $parada_valor;
}
$hay_bus = '1' === rsvp_boda_get_option( 'bus_activado', '0' ) || 'si' === $valor( 'necesita_bus' );
?>
<div class="wrap rsvp-boda-wrap rsvp-boda-manual">
	<h1><?php echo $respuesta ? 'Editar confirmación' : 'Añadir confirmación'; ?></h1>

	<?php if ( ! $respuesta ) : ?>
		<div class="rsvp-boda-manual__ayuda">
			<p><strong>Para quien os confirma por teléfono, por WhatsApp o en persona</strong> (por ejemplo, la tía Rosalía).
			Rellenad lo que os diga y pulsad «Guardar confirmación»: quedará igual que si lo hubiera enviado desde la web,
			así que saldrá en Confirmaciones, en Mesas, en la lista de alergias y en el autobús.</p>
			<p>No se le manda ningún correo. Si luego os llama para cambiar algo, buscadla en <a href="<?php echo esc_url( admin_url( 'admin.php?page=rsvp-boda-confirmaciones' ) ); ?>">Confirmaciones</a> y pulsad «Editar».</p>
		</div>
	<?php else : ?>
		<p>
			<?php echo RSVP_Boda_Manual::es_a_mano( $respuesta ) ? 'Apuntada a mano' : 'Enviada desde la web'; ?>
			el <?php echo esc_html( mysql2date( 'j \d\e F \a \l\a\s H:i', $respuesta['creado_en'] ) ); ?>.
			Al guardar se cambia esta misma confirmación (no se crea otra) y no se manda ningún correo.
		</p>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsvp-boda-manual__form">
		<input type="hidden" name="action" value="<?php echo esc_attr( RSVP_Boda_Manual::ACCION ); ?>" />
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>" />
		<?php wp_nonce_field( RSVP_Boda_Manual::ACCION ); ?>

		<h2>1. ¿Quién es y si viene?</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="manual-nombre">Nombre y apellidos</label></th>
				<td><input type="text" id="manual-nombre" name="nombre_completo" class="regular-text" required maxlength="191" value="<?php echo esc_attr( $valor( 'nombre_completo' ) ); ?>" placeholder="Rosalía García Pérez" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="manual-mote">Mote de tuno/a (opcional)</label></th>
				<td><input type="text" id="manual-mote" name="mote" class="regular-text" maxlength="100" value="<?php echo esc_attr( $valor( 'mote' ) ); ?>" />
				<p class="description">Solo si es tuno/a. Déjalo vacío si no.</p></td>
			</tr>
			<tr>
				<th scope="row">¿Viene?</th>
				<td>
					<label><input type="radio" name="asiste" value="si" <?php checked( 'si', $asiste ); ?> /> Sí, viene</label>
					&nbsp;&nbsp;
					<label><input type="radio" name="asiste" value="no" <?php checked( 'no', $asiste ); ?> /> No puede venir</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="manual-telefono">Teléfono</label></th>
				<td><input type="tel" id="manual-telefono" name="telefono" class="regular-text" maxlength="30" value="<?php echo esc_attr( $valor( 'telefono' ) ); ?>" />
					<p class="description">Opcional aquí. Si es el de un familiar que lo gestiona, poned ese.</p></td>
			</tr>
		</table>

		<div data-manual-solo-si>
			<h2>2. Lo suyo</h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="manual-alergias">Alergias, intolerancias o menú especial</label></th>
					<td><textarea id="manual-alergias" name="alergias" rows="2" class="large-text"><?php echo esc_textarea( $valor( 'alergias' ) ); ?></textarea>
						<p class="description">Solo las suyas. Las de sus acompañantes van más abajo, en cada uno.</p></td>
				</tr>
				<?php if ( $hay_bus ) : ?>
					<tr>
						<th scope="row">¿Necesita el autobús?</th>
						<td>
							<label><input type="radio" name="necesita_bus" value="no" <?php checked( 'si' !== $valor( 'necesita_bus' ) ); ?> /> No</label>
							&nbsp;&nbsp;
							<label><input type="radio" name="necesita_bus" value="si" <?php checked( 'si', $valor( 'necesita_bus' ) ); ?> /> Sí, en la parada:</label>
							<select name="parada_bus">
								<option value="">Sin decidir</option>
								<?php foreach ( $paradas as $parada ) : ?>
									<option value="<?php echo esc_attr( $parada ); ?>" <?php selected( $parada, $parada_valor ); ?>><?php echo esc_html( $parada ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">Las plazas del autobús cuentan a ella y a sus acompañantes.</p>
						</td>
					</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><label for="manual-cancion">Canción (opcional)</label></th>
					<td><input type="text" id="manual-cancion" name="cancion" class="regular-text" value="<?php echo esc_attr( $valor( 'cancion' ) ); ?>" /></td>
				</tr>
			</table>

			<h2>3. ¿Viene con alguien?</h2>
			<p>
				<label for="manual-num">Personas que vienen con ella/él:</label>
				<select id="manual-num" name="num_acompanantes">
					<?php for ( $n = 0; $n <= RSVP_Boda_Manual::MAX_ACOMP; $n++ ) : ?>
						<option value="<?php echo esc_attr( (string) $n ); ?>" <?php selected( $n, $num_acomp ); ?>><?php echo 0 === $n ? 'Nadie, viene sola/o' : esc_html( (string) $n ); ?></option>
					<?php endfor; ?>
				</select>
			</p>

			<?php for ( $i = 0; $i < RSVP_Boda_Manual::MAX_ACOMP; $i++ ) : ?>
				<?php $a = $acompanantes[ $i ] ?? array( 'nombre' => '', 'relacion' => '', 'alergias' => '', 'menu_infantil' => false ); ?>
				<fieldset class="rsvp-boda-manual__acomp" data-manual-acomp="<?php echo esc_attr( (string) ( $i + 1 ) ); ?>">
					<legend><span class="rsvp-boda-acompanante-mas-uno">+1</span> Acompañante <?php echo esc_html( (string) ( $i + 1 ) ); ?></legend>
					<p>
						<label>Nombre y apellidos<br>
							<input type="text" name="acomp[<?php echo esc_attr( (string) $i ); ?>][nombre]" class="regular-text" maxlength="191" value="<?php echo esc_attr( $a['nombre'] ); ?>" /></label>
					</p>
					<p>
						<label>Es su…<br>
							<select name="acomp[<?php echo esc_attr( (string) $i ); ?>][relacion]">
								<option value="">(sin indicar)</option>
								<?php foreach ( rsvp_boda_relaciones_acompanante() as $clave => $texto ) : ?>
									<option value="<?php echo esc_attr( $clave ); ?>" <?php selected( $clave, $a['relacion'] ); ?>><?php echo esc_html( $texto ); ?></option>
								<?php endforeach; ?>
							</select></label>
					</p>
					<p>
						<label>Sus alergias o menú especial<br>
							<input type="text" name="acomp[<?php echo esc_attr( (string) $i ); ?>][alergias]" class="regular-text" maxlength="500" value="<?php echo esc_attr( $a['alergias'] ); ?>" /></label>
					</p>
					<p>
						<label><input type="checkbox" name="acomp[<?php echo esc_attr( (string) $i ); ?>][infantil]" value="1" <?php checked( ! empty( $a['menu_infantil'] ) ); ?> /> Menú infantil</label>
					</p>
				</fieldset>
			<?php endfor; ?>
		</div>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="manual-email">Email (opcional)</label></th>
				<td><input type="email" id="manual-email" name="email" class="regular-text" maxlength="191" value="<?php echo esc_attr( $valor( 'email' ) ); ?>" />
					<p class="description">Solo se guarda; no se le envía nada.</p></td>
			</tr>
		</table>

		<?php submit_button( $respuesta ? 'Guardar cambios' : 'Guardar confirmación' ); ?>
	</form>
</div>

<script>
( function () {
	// Enseña solo los acompañantes elegidos y oculta todo lo de "viene" si no viene.
	// Sin JavaScript se ve todo y se guarda igual (el servidor solo usa las filas hasta el número elegido).
	const form = document.querySelector( '.rsvp-boda-manual__form' );
	const num = document.getElementById( 'manual-num' );
	function actualizar() {
		const viene = form.querySelector( 'input[name="asiste"]:checked' )?.value !== 'no';
		form.querySelectorAll( '[data-manual-solo-si]' ).forEach( ( b ) => { b.hidden = ! viene; } );
		const n = parseInt( num.value, 10 ) || 0;
		form.querySelectorAll( '[data-manual-acomp]' ).forEach( ( f ) => { f.hidden = parseInt( f.dataset.manualAcomp, 10 ) > n; } );
	}
	form.addEventListener( 'change', actualizar );
	actualizar();
}() );
</script>

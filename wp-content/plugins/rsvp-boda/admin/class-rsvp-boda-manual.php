<?php
/**
 * Boda → Añadir confirmación: apuntar (o corregir) la respuesta de alguien que confirma por teléfono
 * o en persona, sin que tenga que usar la web. Se guarda como una confirmación normal en
 * wp_rsvp_boda, así que cuenta en Confirmaciones, Mesas, alergias, autobús y CSV.
 *
 * No manda correos. Las respuestas apuntadas aquí llevan ip_hash = 'a-mano' para distinguirlas en
 * el listado (no hace falta columna nueva).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RSVP_Boda_Manual {

	const MARCA        = 'a-mano';
	const MAX_ACOMP    = 6;
	const ACCION       = 'rsvp_boda_guardar_manual';
	const PAGINA       = 'rsvp-boda-anadir';

	public function __construct() {
		add_action( 'admin_post_' . self::ACCION, array( $this, 'guardar' ) );
	}

	/**
	 * Nombres de las paradas del autobús (lo que va antes del ";" en cada línea del ajuste).
	 */
	public static function paradas(): array {
		$paradas = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) rsvp_boda_get_option( 'bus_paradas', '' ) ) as $linea ) {
			$nombre = trim( explode( ';', trim( $linea ) )[0] );
			if ( '' !== $nombre ) {
				$paradas[] = $nombre;
			}
		}
		return $paradas;
	}

	public static function es_a_mano( array $respuesta ): bool {
		return self::MARCA === ( $respuesta['ip_hash'] ?? '' );
	}

	private function volver( string $tipo, string $mensaje, int $id = 0 ): void {
		$args = array(
			'page'            => $id ? self::PAGINA : 'rsvp-boda-confirmaciones',
			'rsvp_boda_aviso' => $tipo,
			'rsvp_boda_msg'   => rawurlencode( $mensaje ),
		);
		if ( $id ) {
			$args['id'] = $id;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function guardar(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No tienes permiso para hacer esto.' );
		}
		check_admin_referer( self::ACCION );

		$id        = absint( $_POST['id'] ?? 0 );
		$existente = $id ? RSVP_Boda_DB::obtener_respuesta_por_id( $id ) : null;
		if ( $id && ! $existente ) {
			$this->volver( 'error', 'Esa confirmación ya no existe (¿se eliminó?).' );
		}

		$nombre = rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['nombre_completo'] ?? '' ) ), 191 );
		$asiste = in_array( $_POST['asiste'] ?? '', array( 'si', 'no' ), true ) ? $_POST['asiste'] : '';
		if ( '' === $nombre || '' === $asiste ) {
			$this->volver( 'error', 'Faltan datos: pon el nombre y marca si viene o no.', $id );
		}
		$viene = 'si' === $asiste;

		// Acompañantes: solo las filas con nombre y hasta el número elegido.
		$num          = $viene ? min( self::MAX_ACOMP, absint( $_POST['num_acompanantes'] ?? 0 ) ) : 0;
		$filas        = is_array( $_POST['acomp'] ?? null ) ? wp_unslash( $_POST['acomp'] ) : array();
		$acompanantes = array();
		for ( $i = 0; $i < $num; $i++ ) {
			$fila   = is_array( $filas[ $i ] ?? null ) ? $filas[ $i ] : array();
			$nombre_acomp = rsvp_boda_recortar( sanitize_text_field( (string) ( $fila['nombre'] ?? '' ) ), 191 );
			if ( '' === $nombre_acomp ) {
				continue;
			}
			$relacion = sanitize_key( (string) ( $fila['relacion'] ?? '' ) );
			$acompanantes[] = array(
				'nombre'        => $nombre_acomp,
				'relacion'      => '' !== rsvp_boda_relacion_texto( $relacion ) ? $relacion : '',
				'alergias'      => rsvp_boda_recortar( sanitize_text_field( (string) ( $fila['alergias'] ?? '' ) ), 500 ),
				'menu_infantil' => ! empty( $fila['infantil'] ),
			);
		}

		$necesita_bus = $viene && 'si' === ( $_POST['necesita_bus'] ?? '' ) ? 'si' : 'no';
		$parada       = 'si' === $necesita_bus ? rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['parada_bus'] ?? '' ) ), 191 ) : '';
		$email        = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );

		$datos = array(
			'nombre_completo'    => $nombre,
			'nombre_normalizado' => rsvp_boda_recortar( rsvp_boda_normalizar_nombre( $nombre ), 191 ),
			'mote'               => rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['mote'] ?? '' ) ), 100 ),
			'asiste'             => $asiste,
			'num_acompanantes'   => count( $acompanantes ),
			'acompanantes'       => wp_json_encode( $acompanantes ),
			// Si trae acompañantes, que pueda conservarlos si algún día edita desde la web.
			'con_mas_uno'        => $acompanantes ? 1 : (int) ( $existente['con_mas_uno'] ?? 0 ),
			'alergias'           => $viene ? sanitize_textarea_field( wp_unslash( $_POST['alergias'] ?? '' ) ) : '',
			'menu_infantil'      => in_array( true, array_column( $acompanantes, 'menu_infantil' ), true ) ? 'si' : 'no',
			'necesita_bus'       => $necesita_bus,
			'parada_bus'         => $parada,
			'cancion'            => $viene ? rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['cancion'] ?? '' ) ), 500 ) : '',
			'telefono'           => rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['telefono'] ?? '' ) ), 30 ),
			'email'              => strlen( $email ) <= 191 ? $email : '',
		);

		if ( $existente ) {
			// Al corregir no se toca la marca: una respuesta que llegó por la web sigue siendo "de la web".
			$ok = RSVP_Boda_DB::actualizar_respuesta_por_id( $id, $datos );
		} else {
			$datos['ip_hash'] = self::MARCA;
			$id               = RSVP_Boda_DB::insertar_respuesta( $datos );
			$ok               = false !== $id;
		}

		if ( ! $ok ) {
			RSVP_Boda_Logger::error( 'guardar_manual', 'Fallo al guardar una confirmación a mano', array( 'nombre' => $nombre ) );
			$this->volver( 'error', 'No se ha podido guardar. Inténtalo otra vez; si sigue fallando, apúntalo en papel y avísanos.', $existente ? $id : 0 );
		}

		global $wpdb;
		$repetidos = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . rsvp_boda_tabla_respuestas() . ' WHERE nombre_normalizado = %s AND id != %d',
				$datos['nombre_normalizado'],
				$id
			)
		);

		$personas = $viene ? 1 + count( $acompanantes ) : 0;
		$mensaje  = ( $existente ? 'Cambios guardados: ' : 'Apuntada la confirmación de ' ) . $nombre
			. ( $viene ? ' (viene' . ( $personas > 1 ? ', ' . $personas . ' personas en total' : '' ) . ').' : ' (no viene).' );
		if ( $repetidos ) {
			$mensaje .= ' Ojo: ya había otra respuesta con este mismo nombre; mira si está repetida y elimina la que sobre.';
		}

		$this->volver( $repetidos ? 'error' : 'success', $mensaje );
	}
}

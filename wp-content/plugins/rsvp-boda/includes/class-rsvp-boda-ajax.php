<?php
/**
 * Recepción del formulario RSVP por AJAX: nonce, honeypot, saneado y validación
 * tanto de asistencia como del permiso de acompañante, upsert en base de datos y
 * disparo (best-effort) de los correos de aviso.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RSVP_Boda_Ajax {

	const NONCE_ACTION  = 'rsvp_boda_form';
	const COOKIE_EDICION = 'rsvp_boda_edicion';
	// Holgado a propósito: una familia en el mismo wifi puede enviar varias respuestas y corregirlas.
	const MAX_ENVIOS_POR_HORA = 15;

	public function __construct() {
		add_action( 'wp_ajax_rsvp_boda_enviar', array( $this, 'manejar_envio' ) );
		add_action( 'wp_ajax_nopriv_rsvp_boda_enviar', array( $this, 'manejar_envio' ) );
	}

	public function manejar_envio(): void {
		// Si alguna capa de caché (LiteSpeed, CDN de Hostinger, el propio navegador) llega a
		// servir la página con un nonce caducado, en vez de un "-1" que el JS solo puede mostrar
		// como "problema de conexión" se devuelve uno nuevo y el formulario reintenta solo.
		// Para visitantes anónimos el nonce no protege nada real; el antispam es el honeypot.
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'codigo'  => 'nonce_caducado',
					'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
					'mensaje' => 'La página llevaba mucho tiempo abierta. Recárgala y vuelve a enviar, por favor.',
				)
			);
		}

		if ( '1' !== rsvp_boda_get_option( 'formulario_activado', '1' ) ) {
			wp_send_json_error( array( 'mensaje' => 'El plazo para confirmar ya se ha cerrado.' ) );
		}

		// Honeypot: si el campo trampa viene relleno, es un bot. No delatamos la detección:
		// respondemos como si todo hubiera ido bien pero sin guardar nada.
		if ( ! empty( $_POST['rsvp_boda_web'] ) ) {
			wp_send_json_success( array( 'mensaje' => '¡Gracias por tu confirmación!' ) );
		}

		// Límite de envíos por visitante (huella de la IP): sin esto un script podía meter miles de
		// confirmaciones falsas y agotar el cupo diario de Brevo con los avisos a la pareja.
		$clave_limite = 'rsvp_boda_envios_' . substr( rsvp_boda_hash_ip( $this->obtener_ip() ), 0, 32 );
		$envios       = (int) get_transient( $clave_limite );
		if ( $envios >= self::MAX_ENVIOS_POR_HORA ) {
			$telefono_contacto = (string) rsvp_boda_get_option( 'telefono_contacto', '' );
			wp_send_json_error(
				array(
					'mensaje' => 'Has enviado el formulario muchas veces seguidas. Espera un rato y vuelve a intentarlo' .
						( '' !== $telefono_contacto ? ', o escríbenos al ' . $telefono_contacto : '' ) . ', por favor.',
				)
			);
		}
		set_transient( $clave_limite, $envios + 1, HOUR_IN_SECONDS );

		$slug = sanitize_title( wp_unslash( $_POST['guest_slug'] ?? '' ) );

		// Recortes a la longitud de cada columna VARCHAR: en MySQL estricto un valor más largo hace
		// fallar el guardado entero (el formulario ya lleva maxlength, esto es por si se salta).
		$nombre_completo = rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['nombre_completo'] ?? '' ) ), 191 );
		$asiste          = in_array( $_POST['asiste'] ?? '', array( 'si', 'no' ), true ) ? $_POST['asiste'] : '';
		$telefono        = rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['telefono'] ?? '' ) ), 30 );
		$email           = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
		// Un email recortado sería otra dirección: si no cabe, se descarta (es opcional).
		if ( strlen( $email ) > 191 ) {
			$email = '';
		}

		$errores = array();
		if ( '' === $nombre_completo ) {
			$errores['nombre_completo'] = 'Indica tu nombre y apellidos.';
		}
		if ( '' === $asiste ) {
			$errores['asiste'] = 'Indica si asistes o no.';
		}
		// El teléfono solo hace falta a quien viene (bus, alergias, mesas...).
		if ( '' === $telefono && 'no' !== $asiste ) {
			$errores['telefono'] = 'Indica un teléfono de contacto.';
		}

		if ( $errores ) {
			wp_send_json_error( array( 'mensaje' => 'Revisa los campos marcados.', 'errores' => $errores ) );
		}

		// Resuelve si este invitado concreto tiene permiso de traer acompañante,
		// SIEMPRE en servidor a partir del slug -- nunca a partir de lo que mande el formulario.
		$invitado = $slug ? RSVP_Boda_Invitados::obtener_por_slug( $slug ) : null;
		if ( $slug && ! $invitado ) {
			// Slug desconocido (enlace manipulado o caducado): se trata como acceso directo.
			$slug = '';
		}
		// Enlace general con +1: la clave se vuelve a comprobar aquí, nunca se fía del formulario.
		$clave_acceso = $slug ? '' : sanitize_key( wp_unslash( $_POST['acceso'] ?? '' ) );
		if ( ! rsvp_boda_es_clave_mas_uno( $clave_acceso ) ) {
			$clave_acceso = '';
		}

		// "¿No eres …? Enviar una respuesta nueva": otra persona en el mismo navegador. Se ignora
		// la respuesta de la cookie y se crea una fila nueva. Con enlace personal no aplica (upsert por slug).
		$nueva = ! $slug && '1' === ( $_POST['nueva'] ?? '' );

		// Respuesta que se va a editar por la cookie (sin enlace personal y sin "respuesta nueva").
		$respuesta_cookie = ( $slug || $nueva ) ? null : $this->respuesta_desde_cookie_edicion();

		// Con ?i=slug el permiso sale siempre de la fila del invitado. Sin él: clave ?c o ajuste
		// global, y además quien ya tenía acompañantes guardados los conserva al editar desde la
		// web a secas (mismo criterio que rsvp_boda_render_form()).
		$permite_acompanantes = $invitado
			? (bool) $invitado['permite_acompanantes']
			: ( rsvp_boda_permite_acompanantes_sin_slug( $clave_acceso ) || rsvp_boda_respuesta_conserva_acompanantes( $respuesta_cookie ) );

		// Respuesta que se está editando (por slug o por cookie): su número de acompañantes guardado
		// cuenta como límite mínimo, por si el ajuste se bajó después.
		$respuesta_editada      = $slug ? RSVP_Boda_DB::obtener_respuesta_por_slug( $slug ) : $respuesta_cookie;
		$resultado_acompanantes = $this->procesar_acompanantes( $asiste, $permite_acompanantes, rsvp_boda_limite_acompanantes( $respuesta_editada ) );
		if ( is_string( $resultado_acompanantes ) ) {
			// Nunca se descartan acompañantes en silencio: el invitado tiene que enterarse.
			wp_send_json_error( array( 'mensaje' => $resultado_acompanantes ) );
		}
		list( $num_acompanantes, $acompanantes ) = $resultado_acompanantes;

		// Quien no viene no necesita bus, alergias ni canción: se ignora lo que llegue (el formulario
		// los oculta, pero pueden venir rellenos de antes de cambiar a "No").
		$viene        = 'si' === $asiste;
		$necesita_bus = $viene && in_array( $_POST['necesita_bus'] ?? '', array( 'si', 'no' ), true ) ? $_POST['necesita_bus'] : 'no';
		$parada_bus   = 'si' === $necesita_bus ? rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['parada_bus'] ?? '' ) ), 191 ) : '';
		// El menú infantil solo se pide por acompañante (el titular es adulto); la columna de la
		// respuesta queda en "si" si algún acompañante lo lleva, para contadores y filtros.
		$menu_infantil = in_array( true, array_column( $acompanantes, 'menu_infantil' ), true ) ? 'si' : 'no';

		$datos = array(
			'nombre_completo'    => $nombre_completo,
			'nombre_normalizado' => rsvp_boda_recortar( rsvp_boda_normalizar_nombre( $nombre_completo ), 191 ),
			// Solo si marcó "Soy tuno/a"; si la desmarca al editar, el mote se borra.
			'mote'               => '1' === ( $_POST['es_tuno'] ?? '' ) ? rsvp_boda_recortar( sanitize_text_field( wp_unslash( $_POST['mote'] ?? '' ) ), 100 ) : '',
			'asiste'             => $asiste,
			'num_acompanantes'   => $num_acompanantes,
			'acompanantes'       => wp_json_encode( $acompanantes ),
			'con_mas_uno'        => $permite_acompanantes ? 1 : 0,
			'alergias'           => $viene ? sanitize_textarea_field( wp_unslash( $_POST['alergias'] ?? '' ) ) : '',
			'menu_infantil'      => $menu_infantil,
			'necesita_bus'       => $necesita_bus,
			'parada_bus'         => $parada_bus,
			'cancion'            => $viene ? sanitize_text_field( wp_unslash( $_POST['cancion'] ?? '' ) ) : '',
			'telefono'           => $telefono,
			'email'              => $email,
			'ip_hash'            => rsvp_boda_hash_ip( $this->obtener_ip() ),
		);

		// Se mira antes de guardar si ya había respuesta, para avisar de "cambio" y no de "nueva".
		$es_cambio = null !== $respuesta_editada;

		$id = $slug ? $this->guardar_con_slug( $slug, $datos ) : $this->guardar_sin_slug( $datos, $respuesta_cookie );

		if ( false === $id ) {
			RSVP_Boda_Logger::error( 'guardar_respuesta', 'Fallo al guardar en base de datos', array( 'nombre' => $nombre_completo ) );
			wp_send_json_error(
				array(
					'mensaje' => 'No hemos podido guardar tu confirmación por un problema técnico. Escríbenos o llámanos al ' .
						rsvp_boda_get_option( 'telefono_contacto', '' ) . ' para confirmar a mano, por favor.',
				)
			);
		}

		$respuesta_guardada = RSVP_Boda_DB::obtener_respuesta_por_id( $id );
		$this->enviar_correos( $id, $respuesta_guardada, $es_cambio, $this->url_para_volver( $slug, $clave_acceso ) );

		wp_send_json_success(
			array(
				// Sin esc_html(): el JS lo pinta con textContent, y escapar aquí mostraba
				// "O&#039;Donnell" literalmente en nombres con apóstrofo.
				'mensaje' => 'si' === $asiste
					? '¡Gracias, ' . $nombre_completo . '! Hemos registrado que vienes.'
					: 'Gracias por avisar, ' . $nombre_completo . '. ¡Te echaremos de menos!',
			)
		);
	}

	/**
	 * Recalcula el número de acompañantes a partir de los nombres realmente enviados,
	 * sin confiar nunca en un contador declarado por el cliente, y respetando el permiso
	 * de acompañante resuelto en servidor.
	 *
	 * Devuelve array( num, lista de array( nombre, relacion, alergias, menu_infantil ) ) o, si llegan acompañantes que no se pueden guardar (sin
	 * permiso o por encima del límite), un string con el error para el invitado: antes se
	 * descartaban en silencio y el invitado creía que venían.
	 *
	 * @return array|string
	 */
	private function procesar_acompanantes( string $asiste, bool $permite_acompanantes, int $limite ) {
		if ( 'si' !== $asiste ) {
			// Si no viene, no hay acompañantes que guardar (el JS ya quita esos campos al marcar "No").
			return array( 0, array() );
		}

		$nombres_recibidos  = $_POST['acompanantes'] ?? array();
		$alergias_recibidas = $_POST['acompanantes_alergias'] ?? array();
		$relaciones_recibidas = $_POST['acompanantes_relacion'] ?? array();
		if ( ! is_array( $relaciones_recibidas ) ) {
			$relaciones_recibidas = array();
		}
		// Casillas de menú infantil: solo llegan las marcadas, con la posición del acompañante como valor.
		$infantil_recibidos = $_POST['acompanantes_infantil'] ?? array();
		$posiciones_infantil = is_array( $infantil_recibidos ) ? array_map( 'intval', $infantil_recibidos ) : array();
		if ( ! is_array( $nombres_recibidos ) ) {
			return array( 0, array() );
		}
		if ( ! is_array( $alergias_recibidas ) ) {
			$alergias_recibidas = array();
		}

		// Nombres y alergias llegan en dos listas paralelas (misma posición = mismo acompañante).
		$limpios = array();
		foreach ( array_values( $nombres_recibidos ) as $i => $nombre_acompanante ) {
			$nombre_acompanante = rsvp_boda_recortar( sanitize_text_field( wp_unslash( (string) $nombre_acompanante ) ), 191 );
			if ( '' !== $nombre_acompanante ) {
				$alergias_acompanante = array_values( $alergias_recibidas )[ $i ] ?? '';
				$relacion_acompanante = sanitize_key( (string) ( array_values( $relaciones_recibidas )[ $i ] ?? '' ) );
				if ( '' === rsvp_boda_relacion_texto( $relacion_acompanante ) ) {
					$relacion_acompanante = '';
				}
				$limpios[] = array(
					'nombre'        => $nombre_acompanante,
					'relacion'      => $relacion_acompanante,
					'alergias'      => rsvp_boda_recortar( sanitize_text_field( wp_unslash( (string) $alergias_acompanante ) ), 500 ),
					'menu_infantil' => in_array( $i, $posiciones_infantil, true ),
				);
			}
		}

		if ( ! $limpios ) {
			return array( 0, array() );
		}

		$telefono_contacto = (string) rsvp_boda_get_option( 'telefono_contacto', '' );
		$contacto          = '' !== $telefono_contacto ? ' Escríbenos o llámanos al ' . $telefono_contacto . ', por favor.' : ' Escríbenos, por favor.';

		if ( ! $permite_acompanantes ) {
			return 'Con este enlace no se pueden añadir acompañantes, así que no hemos guardado tu respuesta. Si vienes con alguien más, avísanos.' . $contacto;
		}

		if ( count( $limpios ) > $limite ) {
			return 0 === $limite
				? 'Ahora mismo no se pueden añadir acompañantes, así que no hemos guardado tu respuesta.' . $contacto
				: 'Como máximo puedes añadir ' . ( 1 === $limite ? 'un acompañante' : $limite . ' acompañantes' ) . '. Revisa la lista y vuelve a enviar.';
		}

		return array( count( $limpios ), $limpios );
	}

	private function guardar_con_slug( string $slug, array $datos ) {
		return RSVP_Boda_DB::upsert_por_slug( $slug, $datos );
	}

	/**
	 * Invitados sin enlace personalizado: se identifican por una cookie firmada puesta tras
	 * su primer envío, para que puedan volver a editar su respuesta sin crear un duplicado.
	 * $existente es la respuesta de la cookie, o null si no hay o si se pidió una respuesta nueva
	 * (en ese caso se inserta otra fila y la cookie pasa a apuntar a ella).
	 */
	private function guardar_sin_slug( array $datos, ?array $existente ) {
		if ( $existente ) {
			$id_existente = (int) $existente['id'];
			$ok = RSVP_Boda_DB::actualizar_respuesta_por_id( $id_existente, $datos );
			return $ok ? $id_existente : false;
		}

		$nuevo_id = RSVP_Boda_DB::insertar_respuesta( $datos );

		if ( $nuevo_id ) {
			$this->fijar_cookie_edicion( $nuevo_id );
		}

		return $nuevo_id;
	}

	private function respuesta_desde_cookie_edicion(): ?array {
		$id = $this->id_desde_cookie_edicion();
		return $id ? RSVP_Boda_DB::obtener_respuesta_por_id( $id ) : null;
	}

	private function id_desde_cookie_edicion(): int {
		$cookie = $_COOKIE[ self::COOKIE_EDICION ] ?? '';
		if ( ! str_contains( $cookie, '.' ) ) {
			return 0;
		}

		list( $id, $firma ) = explode( '.', $cookie, 2 );
		$id = absint( $id );

		if ( $id && hash_equals( $this->firmar( $id ), $firma ) ) {
			return $id;
		}

		return 0;
	}

	private function fijar_cookie_edicion( int $id ): void {
		$valor = $id . '.' . $this->firmar( $id );
		setcookie( self::COOKIE_EDICION, $valor, time() + YEAR_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true );
	}

	private function firmar( int $id ): string {
		return hash_hmac( 'sha256', (string) $id, wp_salt( 'auth' ) );
	}

	/**
	 * Enlace que se pone en el correo al invitado para volver a editar: el personal si vino por
	 * ?i=slug, el general con +1 si vino por ?c, y si no la web a secas (la cookie hace el resto).
	 */
	private function url_para_volver( string $slug, string $clave_acceso ): string {
		$url = rsvp_boda_get_landing_url();
		if ( '' !== $slug ) {
			return add_query_arg( 'i', rawurlencode( $slug ), $url );
		}
		if ( '' !== $clave_acceso ) {
			return add_query_arg( 'c', rawurlencode( $clave_acceso ), $url );
		}
		return $url;
	}

	private function obtener_ip(): string {
		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}

	/**
	 * Dispara los correos de aviso. Nunca condiciona el resultado ya devuelto al usuario:
	 * el guardado en base de datos ya se ha completado antes de llegar aquí.
	 */
	private function enviar_correos( int $id, ?array $respuesta, bool $es_cambio, string $url_volver ): void {
		if ( ! $respuesta ) {
			return;
		}

		$actualizacion = array();

		// Sin email del invitado (es opcional) no hay nada que enviarle: eso no es un fallo,
		// antes se marcaba como "Fallo de envío" en el panel a todo el que no lo rellenaba.
		$tiene_email = ! empty( $respuesta['email'] ) && is_email( $respuesta['email'] );
		$ok_invitado = $tiene_email ? RSVP_Boda_Email::enviar_confirmacion_invitado( $respuesta, $es_cambio, $url_volver ) : true;
		$actualizacion['email_enviado'] = $tiene_email && $ok_invitado ? 1 : 0;

		$ok_admin = RSVP_Boda_Email::enviar_aviso_pareja( $respuesta, $es_cambio );
		$actualizacion['email_enviado_admin'] = $ok_admin ? 1 : 0;

		if ( ! $ok_invitado || ! $ok_admin ) {
			$fallidos = array();
			if ( ! $ok_invitado ) {
				$fallidos[] = 'al invitado';
			}
			if ( ! $ok_admin ) {
				$fallidos[] = 'aviso a la pareja';
			}
			$motivo = RSVP_Boda_Email::ultimo_error();

			$actualizacion['email_error'] = 'Fallo de envío (' . implode( ' y ', $fallidos ) . ') el ' . current_time( 'mysql' ) .
				( $motivo ? ': ' . $motivo : '' );
			RSVP_Boda_Logger::error(
				'enviar_correos',
				'Fallo al enviar el correo de la confirmación',
				array(
					'id_respuesta'  => $id,
					'email_invitado_ok' => $ok_invitado,
					'email_admin_ok'    => $ok_admin,
					'motivo'            => $motivo,
				)
			);
		} else {
			// Limpia un error de un intento anterior si esta vez el envío ha ido bien.
			$actualizacion['email_error'] = '';
		}

		RSVP_Boda_DB::actualizar_respuesta_por_id( $id, $actualizacion );
	}
}

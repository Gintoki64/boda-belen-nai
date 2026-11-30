<?php
/**
 * Funciones de ayuda compartidas por todo el plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nombre completo de la tabla de respuestas RSVP (con prefijo de WP).
 */
function rsvp_boda_tabla_respuestas(): string {
	global $wpdb;
	return $wpdb->prefix . 'rsvp_boda';
}

/**
 * Nombre completo de la tabla de invitados esperados (con prefijo de WP).
 */
function rsvp_boda_tabla_invitados(): string {
	global $wpdb;
	return $wpdb->prefix . 'rsvp_boda_invitados';
}

/**
 * Ajustes por defecto. Se usan tanto en la activación como de fallback si falta una clave.
 */
function rsvp_boda_ajustes_por_defecto(): array {
	return array(
		'nombre_1'                       => '',
		'nombre_2'                       => '',
		'fecha_boda'                     => '',
		'hora_ceremonia'                 => '',
		'fecha_limite_confirmar'         => '',
		'telefono_contacto'               => '',
		'telefono_contacto_2'            => '',
		'lugar_ceremonia'                => '',
		'direccion_ceremonia'            => '',
		'mapa_ceremonia_url'             => '',
		'hora_banquete'                  => '',
		'lugar_banquete'                 => '',
		'direccion_banquete'             => '',
		'mapa_banquete_url'              => '',
		'indicaciones_aparcamiento'      => '',
		'historia_texto'                 => '',
		'historia_imagenes'              => array(),
		'bus_activado'                   => '0',
		'bus_horario'                    => '',
		'bus_paradas'                    => '',
		'bus_vuelta'                     => '',
		'alojamiento_html'               => '',
		'vestimenta_html'                => '',
		'regalo_mostrar'                 => '0',
		'regalo_texto'                   => '',
		'regalo_iban'                    => '',
		'regalo_titular'                 => '',
		'formulario_activado'            => '1',
		'permite_acompanantes_sin_enlace' => '0',
		'limite_acompanantes'            => '6',
		'og_imagen_id'                   => 0,
		'og_titulo'                      => '',
		'og_descripcion'                 => '',
		'smtp_host'                      => 'smtp-relay.brevo.com',
		'smtp_puerto'                    => '587',
		'smtp_usuario'                   => '',
		'smtp_clave'                     => '',
		'smtp_remitente_nombre'          => '',
		'smtp_remitente_email'           => '',
		'email_aviso_pareja'             => get_option( 'admin_email' ),
		'email_asunto_invitado'          => 'Hemos recibido tu confirmación',
		'email_asunto_admin'             => 'Nueva confirmación de boda',
	);
}

/**
 * Lee un ajuste concreto del plugin, con valor por defecto si no existe.
 */
function rsvp_boda_get_option( string $clave, $default = '' ) {
	static $ajustes = null;

	if ( null === $ajustes ) {
		$ajustes = wp_parse_args( get_option( 'rsvp_boda_settings', array() ), rsvp_boda_ajustes_por_defecto() );
	}

	return $ajustes[ $clave ] ?? $default;
}

/**
 * Convierte una fecha guardada como "2027-02-13" (campo date de los ajustes) en "13 de febrero de 2027".
 * Los meses van a mano para no depender del idioma configurado en WordPress. Si la fecha no tiene
 * ese formato se devuelve tal cual, para no romper nada.
 */
function rsvp_boda_fecha_legible( string $fecha ): string {
	$fecha = trim( $fecha );
	if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m ) ) {
		return $fecha;
	}

	$meses = array( 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
	$mes   = (int) $m[2];

	// checkdate() descarta también días imposibles como "2027-02-31", no solo meses fuera de rango.
	if ( ! checkdate( $mes, (int) $m[3], (int) $m[1] ) ) {
		return $fecha;
	}

	return (int) $m[3] . ' de ' . $meses[ $mes - 1 ] . ' de ' . $m[1];
}

/**
 * Normaliza un nombre para comparación de duplicados: minúsculas, sin acentos, espacios colapsados.
 * Dos invitados "María López" y "maria   lopez " deben normalizar igual.
 */
function rsvp_boda_normalizar_nombre( string $nombre ): string {
	$nombre = remove_accents( $nombre );
	$nombre = mb_strtolower( trim( $nombre ) );
	$nombre = preg_replace( '/\s+/', ' ', $nombre );
	return $nombre ?? '';
}

/**
 * Genera un slug único para un invitado a partir de su nombre, evitando colisiones en wp_rsvp_boda_invitados.
 */
function rsvp_boda_generar_slug_unico( string $nombre, int $excluir_id = 0 ): string {
	global $wpdb;

	$tabla     = rsvp_boda_tabla_invitados();
	$base_slug = sanitize_title( $nombre );
	if ( '' === $base_slug ) {
		$base_slug = 'invitado';
	}
	// Parte aleatoria: con solo el nombre, cualquiera que conociera a un invitado podía abrir su
	// enlace (formulario precargado con teléfono, email y alergias) y cambiarle la respuesta.
	$base_slug .= '-' . strtolower( wp_generate_password( 6, false ) );

	$slug    = $base_slug;
	$sufijo  = 2;

	while ( true ) {
		$sql = "SELECT id FROM {$tabla} WHERE slug = %s";
		$params = array( $slug );
		if ( $excluir_id > 0 ) {
			$sql .= ' AND id != %d';
			$params[] = $excluir_id;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $tabla es un nombre de tabla fijo generado internamente.
		$existente = $wpdb->get_var( $wpdb->prepare( $sql, $params ) );

		if ( ! $existente ) {
			break;
		}

		$slug = $base_slug . '-' . $sufijo;
		++$sufijo;
	}

	return $slug;
}

/**
 * Genera un token de edición aleatorio no adivinable para una respuesta.
 */
function rsvp_boda_generar_token(): string {
	return wp_generate_password( 32, false );
}

/**
 * Clave secreta del enlace general "con acompañante" (?c=clave). Se genera la primera vez que se
 * pide y se guarda en su propia opción (fuera de rsvp_boda_settings, para que guardar los
 * ajustes no la borre). Es aleatoria para que nadie pueda fabricarse el enlace con +1 a mano.
 */
function rsvp_boda_clave_enlace_mas_uno(): string {
	$clave = (string) get_option( 'rsvp_boda_clave_mas_uno', '' );
	if ( '' === $clave ) {
		$clave = rsvp_boda_generar_clave_mas_uno();
		update_option( 'rsvp_boda_clave_mas_uno', $clave, false );
	}
	return $clave;
}

/**
 * Clave aleatoria nueva para el enlace con +1 (solo minúsculas y números, así sobrevive intacta
 * a sanitize_key()). La usan tanto la primera generación como el botón "Generar un enlace +1 nuevo".
 */
function rsvp_boda_generar_clave_mas_uno(): string {
	return strtolower( wp_generate_password( 10, false ) );
}

/**
 * Indica si la clave recibida (de la URL o del formulario) es la del enlace general con +1.
 * La recibida llega pasada por sanitize_key(), así que se compara contra la guardada saneada igual.
 */
function rsvp_boda_es_clave_mas_uno( string $clave ): bool {
	return '' !== $clave && hash_equals( sanitize_key( rsvp_boda_clave_enlace_mas_uno() ), $clave );
}

/**
 * Permiso de acompañante para quien entra SIN enlace personal: con el enlace general con +1
 * siempre puede; con la web a secas, según el ajuste global.
 */
function rsvp_boda_permite_acompanantes_sin_slug( string $clave ): bool {
	return rsvp_boda_es_clave_mas_uno( $clave ) || '1' === rsvp_boda_get_option( 'permite_acompanantes_sin_enlace', '0' );
}

/**
 * Quien ya respondió con permiso de +1 (p. ej. por el enlace ?c) y vuelve a editar desde la web
 * a secas (reconocido por la cookie de edición) conserva ese permiso: si no, al reenviar perdería
 * sus acompañantes sin enterarse. `con_mas_uno` cubre también a quien respondió "No" con el enlace
 * +1 y luego cambia a "Sí"; `num_acompanantes` cubre las filas guardadas antes de esa columna.
 * Mismo criterio al pintar el formulario y en el AJAX.
 */
function rsvp_boda_respuesta_conserva_acompanantes( ?array $respuesta ): bool {
	return $respuesta && ( (int) ( $respuesta['con_mas_uno'] ?? 0 ) === 1 || (int) ( $respuesta['num_acompanantes'] ?? 0 ) > 0 );
}

/**
 * Límite de acompañantes al editar una respuesta: si se bajó el ajuste después de que alguien
 * guardara más, se le deja mantener los que ya tenía (si no, al reenviar perdería alguno).
 */
function rsvp_boda_limite_acompanantes( ?array $respuesta = null ): int {
	$limite = max( 0, (int) rsvp_boda_get_option( 'limite_acompanantes', 6 ) );
	return $respuesta ? max( $limite, (int) ( $respuesta['num_acompanantes'] ?? 0 ) ) : $limite;
}

/**
 * Lee la columna `acompanantes` (JSON) como lista de
 * array( 'nombre' => …, 'relacion' => …, 'alergias' => …, 'menu_infantil' => bool|null ).
 * Las respuestas guardadas antes de pedir estos datos por acompañante tienen solo nombres (strings):
 * se devuelven con 'relacion' y 'alergias' vacíos y 'menu_infantil' null (el menú infantil iba por respuesta).
 */
function rsvp_boda_decodificar_acompanantes( ?string $json ): array {
	$lista = json_decode( (string) $json, true );
	if ( ! is_array( $lista ) ) {
		return array();
	}

	$acompanantes = array();
	foreach ( array_values( $lista ) as $item ) {
		if ( is_array( $item ) ) {
			$acompanantes[] = array(
				'nombre'        => trim( (string) ( $item['nombre'] ?? '' ) ),
				'relacion'      => trim( (string) ( $item['relacion'] ?? '' ) ),
				'alergias'      => trim( (string) ( $item['alergias'] ?? '' ) ),
				'menu_infantil' => array_key_exists( 'menu_infantil', $item ) ? (bool) $item['menu_infantil'] : null,
			);
		} elseif ( is_scalar( $item ) ) {
			$acompanantes[] = array( 'nombre' => trim( (string) $item ), 'relacion' => '', 'alergias' => '', 'menu_infantil' => null );
		}
	}
	return $acompanantes;
}

/**
 * Relación de un acompañante con quien rellena el formulario: valor guardado => texto. El formulario
 * (rsvp-boda-form.js) pinta las mismas opciones, y el servidor solo acepta estos valores.
 */
function rsvp_boda_relaciones_acompanante(): array {
	return array(
		'pareja'   => 'Pareja',
		'hijo'     => 'Hijo/a',
		'familiar' => 'Otro familiar',
		'amigo'    => 'Amigo/a',
		'otro'     => 'Otro',
	);
}

/**
 * Texto de la relación ("Hijo/a"), o '' si no se indicó (respuestas antiguas).
 */
function rsvp_boda_relacion_texto( string $relacion ): string {
	return rsvp_boda_relaciones_acompanante()[ $relacion ] ?? '';
}

/**
 * "Ana López (pareja; menú infantil; sin gluten), Luis Pérez": acompañantes en una línea, para el CSV y los correos.
 */
function rsvp_boda_acompanantes_texto( array $acompanantes ): string {
	$partes = array();
	foreach ( $acompanantes as $acompanante ) {
		$extras   = array_filter(
			array(
				mb_strtolower( rsvp_boda_relacion_texto( $acompanante['relacion'] ) ),
				$acompanante['menu_infantil'] ? 'menú infantil' : '',
				$acompanante['alergias'],
			)
		);
		$partes[] = $acompanante['nombre'] . ( $extras ? ' (' . implode( '; ', $extras ) . ')' : '' );
	}
	return implode( ', ', $partes );
}

/**
 * Menú infantil de una respuesta, para el panel, el CSV y el correo: los nombres de los
 * acompañantes que lo piden, o "Sí"/"No" en respuestas antiguas (antes se preguntaba por respuesta).
 */
function rsvp_boda_menu_infantil_texto( array $respuesta ): string {
	$nombres = array();
	foreach ( rsvp_boda_decodificar_acompanantes( $respuesta['acompanantes'] ?? '' ) as $acompanante ) {
		if ( $acompanante['menu_infantil'] ) {
			$nombres[] = $acompanante['nombre'];
		}
	}
	if ( $nombres ) {
		return implode( ', ', $nombres );
	}
	return 'si' === ( $respuesta['menu_infantil'] ?? '' ) ? 'Sí' : 'No';
}

/**
 * Recorta un texto a la longitud de su columna VARCHAR (contando caracteres, no bytes) para que
 * un valor larguísimo no haga fallar el INSERT en MySQL en modo estricto. WordPress trae su propio
 * mb_substr() (wp-includes/compat.php) si el servidor no tiene mbstring.
 */
function rsvp_boda_recortar( string $texto, int $max ): string {
	return mb_substr( $texto, 0, $max );
}

/**
 * Hash de la IP del visitante (nunca se guarda en claro), usando una sal fija del propio WordPress.
 */
function rsvp_boda_hash_ip( string $ip ): string {
	return hash( 'sha256', $ip . wp_salt( 'auth' ) );
}

/**
 * Devuelve la URL absoluta de la página de la boda (la que usa la plantilla page-boda.php),
 * o la home si por lo que sea no se encuentra ninguna página con esa plantilla.
 */
function rsvp_boda_get_landing_url(): string {
	static $url = null;

	if ( null !== $url ) {
		return $url;
	}

	$paginas = get_posts(
		array(
			'post_type'      => 'page',
			'posts_per_page' => 1,
			'meta_key'       => '_wp_page_template',
			'meta_value'     => 'page-boda.php',
			'fields'         => 'ids',
		)
	);

	$url = $paginas ? get_permalink( $paginas[0] ) : home_url( '/' );

	return $url;
}

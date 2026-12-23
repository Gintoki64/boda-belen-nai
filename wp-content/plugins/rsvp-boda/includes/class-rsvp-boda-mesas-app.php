<?php
/**
 * Conexión con la app de mesas, que vive en la Raspberry Pi (el plano del salón).
 *
 * La app no guarda nada propio: lee y escribe aquí, por la API REST, con una clave compartida. La
 * dirección y la clave están en `includes/conexion-mesas.php`, que no está en el repositorio (es
 * público); sin ese archivo la conexión no existe y la pantalla Mesas no enseña el botón.
 *
 *   <?php return array( 'url' => 'https://…', 'clave' => '…' );
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RSVP_Boda_Mesas_App {

	const ACCION          = 'rsvp_boda_mesas_app';
	const SEGUNDOS_PASE   = 120;
	const LARGO_MIN_CLAVE = 32;

	public function __construct() {
		if ( ! self::conexion() ) {
			return;
		}
		add_action( 'rest_api_init', array( $this, 'registrar_rutas' ) );
		add_action( 'admin_post_' . self::ACCION, array( $this, 'abrir' ) );
	}

	public static function conexion(): ?array {
		static $conexion = false;
		if ( false === $conexion ) {
			$archivo  = RSVP_BODA_PLUGIN_DIR . 'includes/conexion-mesas.php';
			$datos    = is_readable( $archivo ) ? include $archivo : null;
			$conexion = is_array( $datos ) && ! empty( $datos['url'] ) && strlen( (string) ( $datos['clave'] ?? '' ) ) >= self::LARGO_MIN_CLAVE ? $datos : null;
		}
		return $conexion;
	}

	/**
	 * Enlace del botón "Abrir el plano" ('' si no hay conexión).
	 */
	public static function enlace(): string {
		return self::conexion() ? wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACCION ), self::ACCION ) : '';
	}

	/**
	 * Lleva a la app con un pase firmado que caduca en dos minutos: quien ya ha entrado en
	 * WordPress no necesita otra contraseña.
	 */
	public function abrir(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No tienes permiso para hacer esto.' );
		}
		check_admin_referer( self::ACCION );

		$conexion = self::conexion();
		$caduca   = time() + self::SEGUNDOS_PASE;
		$pase     = $caduca . '.' . hash_hmac( 'sha256', 'pase.' . $caduca, $conexion['clave'] );

		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		wp_redirect( untrailingslashit( $conexion['url'] ) . '/?pase=' . $pase ); // phpcs:ignore WordPress.Security.SafeRedirect -- otro dominio a propósito.
		exit;
	}

	/**
	 * Solo POST, también para leer: LiteSpeed guarda en caché las respuestas GET de la API REST sin
	 * mirar la clave, y se las enseñaría a cualquiera que pidiese la misma dirección.
	 */
	public function registrar_rutas(): void {
		register_rest_route(
			'rsvp-boda/v1',
			'/mesas',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'atender' ),
				'permission_callback' => array( $this, 'comprobar_clave' ),
			)
		);
	}

	public function comprobar_clave( WP_REST_Request $peticion ): bool {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'rsvp-boda: datos de invitados' );
		return hash_equals( self::conexion()['clave'], (string) $peticion->get_header( 'x_mesas_clave' ) );
	}

	/**
	 * Con `operaciones`, las aplica y devuelve cómo queda todo. Sin ellas solo lee, y contesta
	 * "igual" si la `huella` recibida es la última.
	 */
	public function atender( WP_REST_Request $peticion ): WP_REST_Response {
		$datos       = (array) $peticion->get_json_params();
		$operaciones = $datos['operaciones'] ?? null;

		if ( null === $operaciones ) {
			$foto = RSVP_Boda_Mesas::foto();
			return $this->responder( ( $datos['huella'] ?? '' ) === $foto['huella'] ? array( 'igual' => true ) : $foto );
		}
		if ( ! is_array( $operaciones ) ) {
			return $this->responder( array( 'error' => 'datos' ), 400 );
		}
		if ( ! RSVP_Boda_Mesas::aplicar_operaciones( $operaciones ) ) {
			return $this->responder( array( 'error' => 'ocupado' ), 503 );
		}
		return $this->responder( RSVP_Boda_Mesas::foto() );
	}

	/**
	 * Nombres y alergias: ninguna caché de Hostinger puede quedarse con esto.
	 */
	private function responder( array $datos, int $codigo = 200 ): WP_REST_Response {
		$respuesta = new WP_REST_Response( $datos, $codigo );
		$respuesta->header( 'Cache-Control', 'private, no-store' );
		$respuesta->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		return $respuesta;
	}
}

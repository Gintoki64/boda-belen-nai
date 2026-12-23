<?php
/**
 * Reparto de invitados en mesas (pantalla Boda → Mesas).
 *
 * Todo el reparto vive en una sola opción `rsvp_boda_mesas` (autoload desactivado), sin tablas
 * nuevas. Las personas no se copian ahí: se calculan cada vez a partir de las confirmaciones
 * (titular + acompañantes de cada respuesta con asiste = 'si') más las añadidas a mano, y solo se
 * guarda qué persona va en qué mesa. Si una respuesta se borra o pierde acompañantes, su
 * asignación se descarta sola al leer.
 *
 * Claves de persona: titular `r{id}-0`; acompañante con nombre `r{id}-a{hash del nombre}` (así, si
 * el invitado quita a un acompañante, los demás no heredan su silla); acompañante sin nombre
 * `r{id}-{posición}`; a mano `m{id}`. Las claves antiguas por posición se traducen al leer.
 *
 * Los cambios llegan como operaciones sueltas ("sienta a X en la mesa Y"), nunca como el reparto
 * entero, y se aplican una a una sobre lo último guardado. Así esta pantalla y la app de mesas
 * (class-rsvp-boda-mesas-app.php) pueden usarse a la vez sin pisarse.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RSVP_Boda_Mesas {

	const OPCION = 'rsvp_boda_mesas';

	const MAX_MESAS          = 200;
	const MAX_MANUALES       = 500;
	const MAX_CAPACIDAD      = 50;
	const MAX_LARGO_NOMBRE   = 100;
	const MAX_LARGO_NOTA     = 200;
	const COMENSALES_DEFECTO = 10;
	const MAX_OPERACIONES    = 1500;
	const MAX_COORDENADA     = 20000;

	public function __construct() {
		add_action( 'wp_ajax_rsvp_boda_mesas_leer', array( $this, 'ajax_leer' ) );
		add_action( 'wp_ajax_rsvp_boda_mesas_operar', array( $this, 'ajax_operar' ) );
	}

	/**
	 * Estado vacío por defecto.
	 */
	public static function estado_vacio(): array {
		return array(
			'version'            => 0,
			'comensales_defecto' => self::COMENSALES_DEFECTO,
			'mesas'              => array(),
			'manuales'           => array(),
			'asignaciones'       => array(),
		);
	}

	/**
	 * Lee el estado guardado, saneado y sin asignaciones huérfanas
	 * (personas que ya no existen o mesas que ya no existen).
	 */
	public static function obtener(): array {
		$guardado = get_option( self::OPCION, '' );
		if ( ! is_array( $guardado ) ) {
			$guardado = array();
		}

		$estado            = self::sanear_estado( $guardado );
		$estado['version'] = isset( $guardado['version'] ) ? absint( $guardado['version'] ) : 0;

		$personas               = self::personas( $estado['manuales'] );
		$estado['asignaciones'] = self::filtrar_asignaciones( $estado['asignaciones'], $personas, $estado['mesas'] );

		return $estado;
	}

	/**
	 * Personas que hay que sentar: titular y acompañantes de cada confirmación con asiste = 'si',
	 * más las personas añadidas a mano.
	 *
	 * Cada persona: clave, nombre, tipo (titular|acompanante|manual), de (nombre del titular, solo
	 * acompañantes), grupo, nota, menu_infantil (bool), alergias.
	 *
	 * @param array $manuales Personas añadidas a mano (de la opción).
	 */
	public static function personas( array $manuales ): array {
		global $wpdb;

		$tabla_r = rsvp_boda_tabla_respuestas();
		$tabla_i = rsvp_boda_tabla_invitados();

		$filas = $wpdb->get_results(
			"SELECT r.id, r.nombre_completo, r.mote, r.num_acompanantes, r.acompanantes, r.alergias, r.menu_infantil, i.grupo
			FROM {$tabla_r} r
			LEFT JOIN {$tabla_i} i ON i.slug = r.guest_slug
			WHERE r.asiste = 'si'
			ORDER BY r.nombre_completo ASC",
			ARRAY_A
		);

		$personas = array();

		foreach ( (array) $filas as $fila ) {
			$id       = (int) $fila['id'];
			$titular  = (string) $fila['nombre_completo'];
			$grupo    = (string) ( $fila['grupo'] ?? '' );
			$alergias = trim( (string) ( $fila['alergias'] ?? '' ) );
			$acompanantes = rsvp_boda_decodificar_acompanantes( $fila['acompanantes'] );
			// Respuestas antiguas: el menú infantil iba por respuesta y se mostraba en el titular.
			// Las nuevas lo llevan en cada acompañante (null = formato antiguo).
			$infantil = 'si' === $fila['menu_infantil'] && ! array_filter( array_column( $acompanantes, 'menu_infantil' ), 'is_bool' );

			$personas[] = array(
				'clave'         => 'r' . $id . '-0',
				'respuesta'     => $id,
				'nombre'        => $titular,
				'tipo'          => 'titular',
				'mote'          => trim( (string) ( $fila['mote'] ?? '' ) ),
				'de'            => '',
				'grupo'         => $grupo,
				'nota'          => '',
				'menu_infantil' => $infantil,
				'alergias'      => $alergias,
			);

			$total         = max( count( $acompanantes ), (int) $fila['num_acompanantes'] );
			$indice_titular = count( $personas ) - 1;
			$usadas        = array();
			$nombres_mas_uno = array();

			for ( $n = 1; $n <= $total; $n++ ) {
				$nombre = trim( (string) ( $acompanantes[ $n - 1 ]['nombre'] ?? '' ) );
				$clave  = self::clave_acompanante( $id, $nombre, $n, $usadas );
				if ( '' === $nombre ) {
					$nombre = 'Acompañante ' . $n;
				}
				$nombres_mas_uno[] = $nombre;
				// Alergias y menú infantil de cada acompañante (vacíos en respuestas antiguas).
				$personas[] = array(
					'clave'         => $clave,
					'clave_antigua' => 'r' . $id . '-' . $n,
					'respuesta'     => $id,
					'nombre'        => $nombre,
					'tipo'          => 'acompanante',
					'de'            => $titular,
					'de_clave'      => 'r' . $id . '-0',
					'relacion'      => mb_strtolower( rsvp_boda_relacion_texto( $acompanantes[ $n - 1 ]['relacion'] ?? '' ) ),
					'grupo'         => $grupo,
					'nota'          => '',
					'menu_infantil' => (bool) ( $acompanantes[ $n - 1 ]['menu_infantil'] ?? false ),
					'alergias'      => $acompanantes[ $n - 1 ]['alergias'] ?? '',
				);
			}

			// El titular sabe a quién trae, para pintarlo en su tarjeta ("con su +1: …").
			$personas[ $indice_titular ]['mas_uno'] = $nombres_mas_uno;
		}

		foreach ( $manuales as $manual ) {
			$personas[] = array(
				'clave'         => 'm' . $manual['id'],
				'nombre'        => $manual['nombre'],
				'tipo'          => 'manual',
				'de'            => '',
				'grupo'         => '',
				'nota'          => $manual['nota'],
				'menu_infantil' => false,
				'alergias'      => '',
			);
		}

		return $personas;
	}

	/**
	 * Clave estable de un acompañante: por su nombre (normalizado) dentro de su respuesta, para que
	 * quitar o reordenar acompañantes no cambie a quién corresponde cada silla. Sin nombre, por
	 * posición. Dos acompañantes con el mismo nombre en la misma respuesta se distinguen por posición.
	 *
	 * @param array $usadas Claves ya dadas en esta respuesta (se actualiza).
	 */
	private static function clave_acompanante( int $id, string $nombre, int $posicion, array &$usadas ): string {
		if ( '' === $nombre ) {
			$clave = 'r' . $id . '-' . $posicion;
		} else {
			$clave = 'r' . $id . '-a' . substr( md5( rsvp_boda_normalizar_nombre( $nombre ) ), 0, 8 );
			if ( isset( $usadas[ $clave ] ) ) {
				$clave .= '-' . $posicion;
			}
		}
		$usadas[ $clave ] = true;
		return $clave;
	}

	/**
	 * Quita las asignaciones a personas o mesas que no existen. Las claves antiguas por posición
	 * (`r{id}-{n}`) de acompañantes que hoy tienen clave por nombre se traducen a la nueva.
	 */
	public static function filtrar_asignaciones( array $asignaciones, array $personas, array $mesas ): array {
		$claves_personas = array_flip( array_column( $personas, 'clave' ) );
		$ids_mesas       = array_flip( array_column( $mesas, 'id' ) );

		$traduccion = array();
		foreach ( $personas as $persona ) {
			if ( isset( $persona['clave_antigua'] ) && $persona['clave_antigua'] !== $persona['clave'] ) {
				$traduccion[ $persona['clave_antigua'] ] = $persona['clave'];
			}
		}

		$resultado = array();
		foreach ( $asignaciones as $clave => $mesa_id ) {
			$clave = (string) $clave;
			if ( ! isset( $claves_personas[ $clave ] ) && isset( $traduccion[ $clave ] ) && ! isset( $asignaciones[ $traduccion[ $clave ] ] ) ) {
				$clave = $traduccion[ $clave ];
			}
			if ( isset( $claves_personas[ $clave ], $ids_mesas[ $mesa_id ] ) ) {
				$resultado[ $clave ] = $mesa_id;
			}
		}
		return $resultado;
	}

	/**
	 * Personas confirmadas agrupadas por respuesta (titular primero y luego sus +1, en el orden del
	 * formulario), cada una con el nombre de su mesa ('' si no tiene). Es la misma lista que usa la
	 * pantalla Mesas, para que Confirmaciones y Mesas cuenten siempre lo mismo.
	 */
	public static function resumen_confirmadas(): array {
		$estado  = self::obtener();
		$nombres = array_column( $estado['mesas'], 'nombre', 'id' );
		$resumen = array(
			'por_respuesta' => array(),
			'personas'      => 0,
			'sin_mesa'      => 0,
			'con_alergias'  => 0,
		);

		foreach ( self::personas( array() ) as $persona ) {
			$mesa_id         = $estado['asignaciones'][ $persona['clave'] ] ?? '';
			$persona['mesa'] = $nombres[ $mesa_id ] ?? '';

			$resumen['por_respuesta'][ $persona['respuesta'] ][] = $persona;
			++$resumen['personas'];
			$resumen['sin_mesa']     += '' === $persona['mesa'] ? 1 : 0;
			$resumen['con_alergias'] += '' !== trim( (string) $persona['alergias'] ) ? 1 : 0;
		}

		return $resumen;
	}

	/**
	 * Sanea un estado recibido (del navegador o de la opción). No toca la versión.
	 */
	public static function sanear_estado( array $entrada ): array {
		$estado = self::estado_vacio();

		$comensales = isset( $entrada['comensales_defecto'] ) ? absint( $entrada['comensales_defecto'] ) : self::COMENSALES_DEFECTO;
		$estado['comensales_defecto'] = max( 1, min( self::MAX_CAPACIDAD, $comensales ) );

		$vistos = array();
		foreach ( array_slice( (array) ( $entrada['mesas'] ?? array() ), 0, self::MAX_MESAS ) as $indice => $mesa ) {
			if ( ! is_array( $mesa ) ) {
				continue;
			}
			$id = self::sanear_id( $mesa['id'] ?? '' );
			if ( '' === $id || isset( $vistos[ $id ] ) ) {
				continue;
			}
			$vistos[ $id ] = true;

			$nombre = self::sanear_texto( $mesa['nombre'] ?? '', self::MAX_LARGO_NOMBRE );
			if ( '' === $nombre ) {
				$nombre = 'Mesa ' . ( count( $estado['mesas'] ) + 1 );
			}
			$capacidad = isset( $mesa['capacidad'] ) ? absint( $mesa['capacidad'] ) : $estado['comensales_defecto'];

			$estado['mesas'][] = array(
				'id'        => $id,
				'nombre'    => $nombre,
				'capacidad' => max( 1, min( self::MAX_CAPACIDAD, $capacidad ) ),
				// Dibujo de la mesa en el plano de la app (null = aún sin colocar).
				'x'         => self::sanear_coordenada( $mesa['x'] ?? null ),
				'y'         => self::sanear_coordenada( $mesa['y'] ?? null ),
				'forma'     => 'larga' === ( $mesa['forma'] ?? '' ) ? 'larga' : 'redonda',
				'giro'      => 90 === (int) ( is_scalar( $mesa['giro'] ?? 0 ) ? $mesa['giro'] ?? 0 : 0 ) ? 90 : 0,
			);
		}

		$vistos = array();
		foreach ( array_slice( (array) ( $entrada['manuales'] ?? array() ), 0, self::MAX_MANUALES ) as $manual ) {
			if ( ! is_array( $manual ) ) {
				continue;
			}
			$id     = self::sanear_id( $manual['id'] ?? '' );
			$nombre = self::sanear_texto( $manual['nombre'] ?? '', self::MAX_LARGO_NOMBRE );
			if ( '' === $id || '' === $nombre || isset( $vistos[ $id ] ) ) {
				continue;
			}
			$vistos[ $id ] = true;

			$estado['manuales'][] = array(
				'id'     => $id,
				'nombre' => $nombre,
				'nota'   => self::sanear_texto( $manual['nota'] ?? '', self::MAX_LARGO_NOTA ),
			);
		}

		$asignaciones = $entrada['asignaciones'] ?? array();
		if ( is_array( $asignaciones ) ) {
			foreach ( $asignaciones as $clave => $mesa_id ) {
				$clave   = (string) $clave;
				$mesa_id = is_scalar( $mesa_id ) ? self::sanear_id( $mesa_id ) : '';
				if ( '' !== $mesa_id && preg_match( '/^(r\d+-(\d+|a[0-9a-f]{8}(-\d+)?)|m[a-z0-9_-]{1,40})$/', $clave ) ) {
					$estado['asignaciones'][ $clave ] = $mesa_id;
				}
			}
		}

		return $estado;
	}

	private static function sanear_id( $valor ): string {
		$valor = is_scalar( $valor ) ? strtolower( (string) $valor ) : '';
		return preg_match( '/^[a-z0-9_-]{1,40}$/', $valor ) ? $valor : '';
	}

	private static function sanear_coordenada( $valor ): ?int {
		return is_numeric( $valor ) ? (int) max( -self::MAX_COORDENADA, min( self::MAX_COORDENADA, round( (float) $valor ) ) ) : null;
	}

	private static function sanear_texto( $valor, int $largo ): string {
		$valor = is_scalar( $valor ) ? sanitize_text_field( (string) $valor ) : '';
		return function_exists( 'mb_substr' ) ? mb_substr( $valor, 0, $largo ) : substr( $valor, 0, $largo );
	}

	/**
	 * Todo lo que necesita una pantalla de mesas: reparto y personas. La huella cambia cuando cambia
	 * cualquier dato, también si alguien confirma, así que sirve para saber si hay algo nuevo.
	 */
	public static function foto(): array {
		$estado   = self::obtener();
		$personas = array_map(
			static function ( array $persona ): array {
				unset( $persona['clave_antigua'] );
				return $persona;
			},
			self::personas( array() )
		);

		$foto = array(
			'comensales_defecto' => $estado['comensales_defecto'],
			'mesas'              => $estado['mesas'],
			'manuales'           => $estado['manuales'],
			// Objeto y no array: vacío tiene que llegar como {} y no como [].
			'asignaciones'       => (object) $estado['asignaciones'],
			'personas'           => $personas,
		);
		$foto['huella'] = md5( (string) wp_json_encode( $foto ) );
		return $foto;
	}

	/**
	 * Aplica una lista de operaciones sobre lo último guardado. Todas fijan un valor en vez de
	 * sumar o alternar, así que repetir un envío que se quedó a medias no estropea nada:
	 *
	 *   sentar        clave, mesa ('' = sin mesa), antes (clave de quien queda justo detrás; opcional)
	 *   mesa          id y los campos que cambian (nombre, capacidad, x, y, forma, giro); la crea si no existe
	 *   quitar_mesa   id
	 *   manual        id, nombre, nota
	 *   quitar_manual id
	 *   comensales    valor
	 *
	 * El candado de MySQL evita que dos envíos simultáneos lean lo mismo y el segundo borre al primero.
	 *
	 * @return bool False si no se ha podido conseguir el candado (no se ha guardado nada).
	 */
	public static function aplicar_operaciones( array $operaciones ): bool {
		global $wpdb;

		$candado = $wpdb->prefix . self::OPCION;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $candado ) ) ) {
			return false;
		}

		// La opción puede estar ya leída en esta petición: hay que volver a la base de datos.
		wp_cache_delete( self::OPCION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		$guardado = get_option( self::OPCION, false );
		$estado   = self::sanear_estado( is_array( $guardado ) ? $guardado : array() );

		foreach ( array_slice( $operaciones, 0, self::MAX_OPERACIONES ) as $operacion ) {
			if ( is_array( $operacion ) ) {
				$estado = self::aplicar_operacion( $estado, $operacion );
			}
		}

		$estado                 = self::sanear_estado( $estado );
		$estado['asignaciones'] = self::filtrar_asignaciones( $estado['asignaciones'], self::personas( $estado['manuales'] ), $estado['mesas'] );
		$estado['version']      = ( is_array( $guardado ) ? absint( $guardado['version'] ?? 0 ) : 0 ) + 1;

		if ( false === $guardado ) {
			add_option( self::OPCION, $estado, '', 'no' );
		} else {
			update_option( self::OPCION, $estado, false );
		}

		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $candado ) );
		return true;
	}

	private static function aplicar_operacion( array $estado, array $operacion ): array {
		$id = self::sanear_id( $operacion['id'] ?? '' );

		switch ( $operacion['op'] ?? '' ) {
			case 'sentar':
				$clave = is_scalar( $operacion['clave'] ?? null ) ? (string) $operacion['clave'] : '';
				$mesa  = self::sanear_id( $operacion['mesa'] ?? '' );
				$antes = is_scalar( $operacion['antes'] ?? null ) ? (string) $operacion['antes'] : '';
				if ( '' === $clave ) {
					break;
				}
				if ( '' === $mesa ) {
					unset( $estado['asignaciones'][ $clave ] );
				} elseif ( '' !== $antes && $antes !== $clave && ( $estado['asignaciones'][ $antes ] ?? '' ) === $mesa ) {
					// El orden de las asignaciones es el orden de las sillas.
					unset( $estado['asignaciones'][ $clave ] );
					$sitio                  = array_search( $antes, array_map( 'strval', array_keys( $estado['asignaciones'] ) ), true );
					$estado['asignaciones'] = array_slice( $estado['asignaciones'], 0, $sitio, true )
						+ array( $clave => $mesa )
						+ array_slice( $estado['asignaciones'], $sitio, null, true );
				} elseif ( ( $estado['asignaciones'][ $clave ] ?? '' ) !== $mesa || array_key_exists( 'antes', $operacion ) ) {
					unset( $estado['asignaciones'][ $clave ] );
					$estado['asignaciones'][ $clave ] = $mesa;
				}
				break;

			case 'mesa':
				if ( '' === $id ) {
					break;
				}
				$cambios = array_intersect_key( $operacion, array_flip( array( 'nombre', 'capacidad', 'x', 'y', 'forma', 'giro' ) ) );
				$indice  = array_search( $id, array_column( $estado['mesas'], 'id' ), true );
				if ( false === $indice ) {
					$estado['mesas'][] = array( 'id' => $id ) + $cambios + array( 'capacidad' => $estado['comensales_defecto'] );
				} else {
					$estado['mesas'][ $indice ] = array_merge( $estado['mesas'][ $indice ], $cambios );
				}
				break;

			case 'quitar_mesa':
				$estado['mesas']        = array_values( array_filter( $estado['mesas'], static fn( $mesa ) => $mesa['id'] !== $id ) );
				$estado['asignaciones'] = array_filter( $estado['asignaciones'], static fn( $mesa_id ) => $mesa_id !== $id );
				break;

			case 'manual':
				if ( '' === $id ) {
					break;
				}
				$manual = array(
					'id'     => $id,
					'nombre' => $operacion['nombre'] ?? '',
					'nota'   => $operacion['nota'] ?? '',
				);
				$indice = array_search( $id, array_column( $estado['manuales'], 'id' ), true );
				if ( false === $indice ) {
					$estado['manuales'][] = $manual;
				} else {
					$estado['manuales'][ $indice ] = $manual;
				}
				break;

			case 'quitar_manual':
				$estado['manuales'] = array_values( array_filter( $estado['manuales'], static fn( $manual ) => $manual['id'] !== $id ) );
				unset( $estado['asignaciones'][ 'm' . $id ] );
				break;

			case 'comensales':
				$estado['comensales_defecto'] = max( 1, min( self::MAX_CAPACIDAD, absint( is_scalar( $operacion['valor'] ?? 0 ) ? $operacion['valor'] ?? 0 : 0 ) ) );
				break;
		}

		return $estado;
	}

	/**
	 * AJAX: foto actual, o solo "igual" si el navegador ya tiene la última.
	 */
	public function ajax_leer(): void {
		$this->comprobar_acceso();
		$foto  = self::foto();
		$igual = isset( $_POST['huella'] ) && $foto['huella'] === sanitize_text_field( wp_unslash( $_POST['huella'] ) );
		wp_send_json_success( $igual ? array( 'igual' => true ) : $foto );
	}

	/**
	 * AJAX: aplica los cambios de esta pantalla y devuelve cómo queda todo.
	 */
	public function ajax_operar(): void {
		$this->comprobar_acceso();

		$operaciones = json_decode( wp_unslash( (string) ( $_POST['operaciones'] ?? '' ) ), true );
		if ( ! is_array( $operaciones ) ) {
			wp_send_json_error(
				array(
					'codigo'  => 'datos',
					'mensaje' => 'No se han recibido datos válidos. Inténtalo de nuevo.',
				),
				400
			);
		}
		if ( ! self::aplicar_operaciones( $operaciones ) ) {
			wp_send_json_error(
				array(
					'codigo'  => 'ocupado',
					'mensaje' => 'Las mesas se están guardando desde otro sitio.',
				),
				503
			);
		}
		wp_send_json_success( self::foto() );
	}

	private function comprobar_acceso(): void {
		if ( ! check_ajax_referer( 'rsvp_boda_mesas', 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'codigo'  => 'nonce',
					'mensaje' => 'La sesión ha caducado. Recarga la página.',
				),
				403
			);
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'codigo'  => 'permiso',
					'mensaje' => 'No tienes permiso para hacer esto.',
				),
				403
			);
		}
	}
}

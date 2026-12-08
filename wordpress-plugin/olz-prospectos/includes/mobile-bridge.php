<?php
/**
 * Puente con la app OLZ Scraper del teléfono.
 *
 * El teléfono pregunta cada pocos segundos (/mobile/control) si hay trabajo. El plugin le asigna
 * las búsquedas pendientes de las campañas que tienen la fuente «Teléfono», por tandas, y el
 * teléfono manda los negocios que encuentra a /mobile/import. La clave solo sirve para esto:
 * no da acceso al administrador ni envía correos.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'olzp/v1',
			'/mobile/import',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => 'olzp_mobile_receive',
			)
		);
		register_rest_route(
			'olzp/v1',
			'/mobile/enrich',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => 'olzp_mobile_enrich_receive',
			)
		);
		register_rest_route(
			'olzp/v1',
			'/mobile/whatsapp',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => 'olzp_mobile_whatsapp',
			)
		);
		register_rest_route(
			'olzp/v1',
			'/mobile/whatsapp_done',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => 'olzp_mobile_whatsapp_done',
			)
		);
		register_rest_route(
			'olzp/v1',
			'/mobile/control',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => 'olzp_mobile_control',
			)
		);
	}
);

if ( ! function_exists( 'olzp_mobile_is_https' ) ) {
	/**
	 * HTTPS directo o detrás de Cloudflare / un proxy que avisa con sus cabeceras.
	 */
	function olzp_mobile_is_https() {
		if ( is_ssl() ) {
			return true;
		}
		$proto = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? strtolower( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] ) : '';
		$cf    = isset( $_SERVER['HTTP_CF_VISITOR'] ) ? strtolower( (string) $_SERVER['HTTP_CF_VISITOR'] ) : '';
		return 'https' === trim( explode( ',', $proto )[0] ) || false !== strpos( $cf, '"https"' );
	}
}

if ( ! function_exists( 'olzp_mobile_permission' ) ) {
	function olzp_mobile_permission( $request ) {
		if ( ! olzp_mobile_is_https() ) {
			return new WP_Error( 'olzp_https', 'HTTPS requerido.', array( 'status' => 403 ) );
		}
		$key  = $request->get_header( 'x-olz-mobile-key' );
		$hash = get_option( 'olzp_mobile_key_hash', '' );
		if ( ! $hash || ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{64}$/D', $key ) || ! hash_equals( $hash, hash( 'sha256', $key ) ) ) {
			return new WP_Error( 'olzp_mobile_auth', 'Clave de dispositivo inválida.', array( 'status' => 401 ) );
		}
		if ( function_exists( 'olzp_owner_seen' ) ) {
			olzp_owner_seen(); // La IP de tu teléfono: sus visitas al diagnóstico no cuentan.
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_mobile_lock' ) ) {
	/**
	 * Ejecuta $fn con un candado de MySQL para que dos peticiones no se pisen.
	 */
	function olzp_mobile_lock( $name, $fn ) {
		global $wpdb;
		$lock = 'olzp_' . $name . '_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 32 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 3 ) ) ) {
			return new WP_Error( 'olzp_busy', 'Ocupado. Reintenta.', array( 'status' => 503 ) );
		}
		try {
			return $fn();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
}

if ( ! function_exists( 'olzp_mobile_receive' ) ) {
	function olzp_mobile_receive( $request ) {
		return olzp_mobile_lock(
			'mobile',
			function () use ( $request ) {
				return olzp_scraper_receive( $request );
			}
		);
	}
}

if ( ! function_exists( 'olzp_mobile_zoom' ) ) {
	/**
	 * Zoom de Google Maps según el tamaño de la zona a recorrer.
	 */
	function olzp_mobile_zoom( $c ) {
		if ( (int) $c['grid'] ) {
			$step = (float) $c['step_km'];
			return $step <= 1.5 ? 16 : ( $step <= 4 ? 15 : 14 );
		}
		$r = (float) $c['radius_km'];
		return $r <= 5 ? 14 : ( $r <= 15 ? 13 : 12 );
	}
}

if ( ! function_exists( 'olzp_mobile_next_job' ) ) {
	/**
	 * Siguiente trabajo para el teléfono: búsquedas en Maps intercaladas con búsquedas de correos.
	 */
	function olzp_mobile_next_job() {
		if ( get_option( 'olzp_mobile_paused' ) || (int) get_option( 'olzp_mobile_pause_until', 0 ) > time() ) {
			return null;
		}
		// Búsqueda de correos en Google solo cada 2 tandas de Maps: Google Search pide captcha más rápido.
		$streak = (int) get_option( 'olzp_mobile_search_streak', 0 );
		$order  = $streak >= 1 ? array( 'enrich', 'search' ) : array( 'search', 'enrich' ); // Una de Maps, una de correos.
		foreach ( $order as $kind ) {
			$job = 'search' === $kind ? olzp_mobile_next_search() : olzp_mobile_next_enrich();
			if ( $job ) {
				update_option( 'olzp_mobile_last_kind', $kind, false );
				update_option( 'olzp_mobile_search_streak', 'search' === $kind ? $streak + 1 : 0, false );
				return $job;
			}
		}
		return null;
	}
}

if ( ! function_exists( 'olzp_mobile_next_enrich' ) ) {
	/**
	 * Hasta 15 negocios sin correo para que el teléfono los busque en Google (solo si no hay Serper).
	 */
	function olzp_mobile_next_enrich() {
		global $wpdb;
		if ( ! olzp_setting( 'enrich_enabled' ) || '' !== trim( (string) olzp_setting( 'serper_key' ) ) || (int) get_option( 'olzp_mobile_enrich_pause_until', 0 ) > time() ) {
			return null;
		}
		$inbox = get_option( 'olzp_enrich_inbox', array() );
		$skip  = is_array( $inbox ) && $inbox ? ' AND id NOT IN (' . implode( ',', array_map( 'intval', array_keys( $inbox ) ) ) . ')' : '';
		$t     = olzp_table( 'prospects' );
		$rows  = $wpdb->get_results( "SELECT id, name, city, country, enrich_tries FROM $t WHERE " . olzp_enrich_where() . "$skip ORDER BY ( enriched_at IS NULL ) DESC, score DESC, reviews DESC LIMIT 15", ARRAY_A );
		if ( ! $rows ) {
			return null;
		}
		$items = array();
		foreach ( $rows as $r ) {
			$items[] = array(
				'pid' => (int) $r['id'],
				'q'   => olzp_enrich_query( $r, (int) $r['enrich_tries'] ),
				'gl'  => olzp_country_gl( $r['country'] ),
			);
		}
		return array(
			'job'    => array(
				'id'      => bin2hex( random_bytes( 16 ) ),
				'kind'    => 'enrich',
				'state'   => 'running',
				'pids'    => array_map( 'intval', wp_list_pluck( $rows, 'id' ) ),
				'name'    => 'Buscar correos de ' . count( $rows ) . ' negocios',
				'start'   => 0,
				'count'   => count( $rows ),
				'total'   => count( $rows ),
				'found'   => 0,
				'created' => time(),
			),
			'params' => array( 'items' => $items, 'engine' => 'bing' ),
		);
	}
}

if ( ! function_exists( 'olzp_mobile_enrich_receive' ) ) {
	/**
	 * Resultados de Google que trae el teléfono. Se guardan en un buzón y el ciclo los revisa.
	 */
	function olzp_mobile_enrich_receive( $request ) {
		if ( strlen( $request->get_body() ) > 262144 ) {
			return new WP_Error( 'olzp_size', 'Máximo 256 KB.', array( 'status' => 413 ) );
		}
		$b = $request->get_json_params();
		if ( ! is_array( $b ) || empty( $b['id'] ) || ! isset( $b['results'] ) || ! is_array( $b['results'] ) ) {
			return new WP_Error( 'olzp_enrich', 'Solicitud inválida.', array( 'status' => 400 ) );
		}
		return olzp_mobile_lock(
			'ctrl',
			function () use ( $b ) {
				$j = get_option( 'olzp_mobile_command', array() );
				if ( ! is_array( $j ) || empty( $j['id'] ) || $b['id'] !== $j['id'] || 'enrich' !== $j['kind'] ) {
					return new WP_Error( 'olzp_job', 'Ese trabajo ya no está activo.', array( 'status' => 409 ) );
				}
				$allowed = array_flip( array_map( 'intval', (array) $j['pids'] ) );
				$inbox   = get_option( 'olzp_enrich_inbox', array() );
				$inbox   = is_array( $inbox ) ? $inbox : array();
				$n       = 0;
				$cut     = function ( $v, $max ) {
					return is_scalar( $v ) ? substr( wp_strip_all_tags( (string) $v ), 0, $max ) : '';
				};
				foreach ( array_slice( $b['results'], 0, 20 ) as $r ) {
					$pid = isset( $r['pid'] ) ? (int) $r['pid'] : 0;
					if ( ! isset( $allowed[ $pid ] ) || count( $inbox ) >= 300 ) {
						continue;
					}
					$organic = array();
					foreach ( array_slice( isset( $r['organic'] ) && is_array( $r['organic'] ) ? $r['organic'] : array(), 0, 10 ) as $o ) {
						$link = isset( $o['link'] ) ? esc_url_raw( $cut( $o['link'], 500 ), array( 'http', 'https' ) ) : '';
						if ( $link ) {
							$organic[] = array(
								'title'   => $cut( isset( $o['title'] ) ? $o['title'] : '', 300 ),
								'link'    => $link,
								'snippet' => $cut( isset( $o['snippet'] ) ? $o['snippet'] : '', 600 ),
							);
						}
					}
					$json = array( 'organic' => $organic );
					$kg   = isset( $r['kg_website'] ) ? esc_url_raw( $cut( $r['kg_website'], 300 ), array( 'http', 'https' ) ) : '';
					if ( $kg ) {
						$json['knowledgeGraph'] = array( 'website' => $kg );
					}
					$inbox[ $pid ] = $json;
					$n++;
				}
				update_option( 'olzp_enrich_inbox', $inbox, false );
				return rest_ensure_response( array( 'recibidos' => $n ) );
			}
		);
	}
}

if ( ! function_exists( 'olzp_mobile_next_search' ) ) {
	/**
	 * Siguiente tanda de búsquedas en Maps, o null si no hay campañas pendientes.
	 */
	function olzp_mobile_next_search() {
		global $wpdb;
		$ct   = olzp_table( 'campaigns' );
		$rows = $wpdb->get_results( "SELECT * FROM $ct WHERE active = 1 AND sources LIKE '%movil%' ORDER BY id ASC LIMIT 100", ARRAY_A );
		if ( function_exists( 'olzp_focus_order' ) ) {
			$rows = olzp_focus_order( $rows ); // Primero las campañas que más responden.
		}
		foreach ( $rows as $c ) {
			if ( ! olzp_mobile_campaign_pending( $c ) ) {
				continue;
			}
			$mc = olzp_mobile_cursor( $c['id'] );
			if ( empty( $c['lat'] ) || empty( $c['lng'] ) ) {
				$geo = olzp_geocode( $c['location'] );
				if ( ! $geo ) {
					$mc['done'] = 1;
					olzp_mobile_cursor( $c['id'], $mc );
					olzp_log( 'Teléfono: no se encontró en el mapa la ubicación de «' . $c['name'] . '». Revisa la ciudad de la campaña.', 'error' );
					continue;
				}
				$wpdb->update( $ct, array( 'lat' => $geo['lat'], 'lng' => $geo['lng'] ), array( 'id' => $c['id'] ) );
				$c['lat'] = $geo['lat'];
				$c['lng'] = $geo['lng'];
			}
			$combos = olzp_campaign_combos( $c );
			$total  = count( $combos );
			$start  = (int) $mc['i'];
			if ( $start >= $total ) {
				$mc['done'] = 1;
				olzp_mobile_cursor( $c['id'], $mc );
				continue;
			}
			$zoom  = olzp_mobile_zoom( $c );
			$items = array();
			foreach ( array_slice( $combos, $start, 6, true ) as $i => $combo ) {
				$pt      = $combo['pt'] ? $combo['pt'] : array( (float) $c['lat'], (float) $c['lng'] );
				$items[] = array(
					'i'    => (int) $i,
					'q'    => (string) $combo['q'],
					'lat'  => round( (float) $pt[0], 6 ),
					'lng'  => round( (float) $pt[1], 6 ),
					'zoom' => $zoom,
				);
			}
			$parts = array_map( 'trim', explode( ',', (string) $c['location'] ) );
			$wpdb->update( $ct, array( 'last_run' => olzp_now() ), array( 'id' => $c['id'] ) );
			return array(
				'job'    => array(
					'id'          => bin2hex( random_bytes( 16 ) ),
					'kind'        => 'search',
					'state'       => 'running',
					'campaign_id' => (int) $c['id'],
					'name'        => (string) $c['name'],
					'start'       => $start,
					'count'       => count( $items ),
					'total'       => $total,
					'found'       => 0,
					'created'     => time(),
				),
				'params' => array(
					'campaign_id' => (int) $c['id'],
					'name'        => (string) $c['name'],
					'city'        => $parts[0],
					'country'     => count( $parts ) > 1 ? end( $parts ) : '',
					'per_query'   => max( 5, min( 120, (int) get_option( 'olzp_mobile_per_query', 120 ) ) ),
					'items'       => $items,
				),
			);
		}
		return null;
	}
}

if ( ! function_exists( 'olzp_mobile_finish' ) ) {
	/**
	 * Cierra el trabajo actual con el resultado que mandó el teléfono.
	 */
	function olzp_mobile_finish( $j, $result, $status ) {
		$cid = isset( $j['campaign_id'] ) ? (int) $j['campaign_id'] : 0;
		$c   = $cid ? olzp_get_campaign( $cid ) : null;
		if ( 'search' === $j['kind'] && $c ) {
			$mc = olzp_mobile_cursor( $cid );
			if ( 'done' === $result ) {
				$mc['i']     = max( (int) $mc['i'], (int) $j['start'] + (int) $j['count'] );
				$mc['tries'] = 0;
				if ( $mc['i'] >= (int) $j['total'] ) {
					$mc['done'] = 1;
					olzp_log( 'Teléfono terminó de buscar en «' . $c['name'] . '» (' . (int) $c['found'] . ' negocios encontrados en la campaña).' );
				}
			} elseif ( 'error' === $result ) {
				$mc['tries'] = (int) $mc['tries'] + 1;
				if ( $mc['tries'] >= 3 ) {
					$mc['i']     = max( (int) $mc['i'], (int) $j['start'] + (int) $j['count'] );
					$mc['tries'] = 0;
					$mc['done']  = $mc['i'] >= (int) $j['total'] ? 1 : 0;
					olzp_log( 'Teléfono: una tanda de «' . $c['name'] . '» falló 3 veces y se salta. ' . $status, 'error' );
				} else {
					olzp_log( 'Teléfono: error buscando en «' . $c['name'] . '», se reintenta. ' . $status, 'error' );
				}
			}
			olzp_mobile_cursor( $cid, $mc );
		}
		if ( 'blocked' === $result && 'enrich' === $j['kind'] ) {
			// Captcha en Google Search: solo se pausa la búsqueda de correos; Maps sigue.
			update_option( 'olzp_mobile_enrich_pause_until', time() + 6 * HOUR_IN_SECONDS, false );
			olzp_log( 'El buscador pidió verificación al buscar correos. La búsqueda de correos descansa 6 horas; las búsquedas en Maps siguen. Puedes resolverla en la app del teléfono para seguir ya.', 'error' );
			olzp_notify( 'test', 'Teléfono: el buscador pide verificación', array( 'Al buscar correos.', 'Resuélvela en la app y toca «Ya la resolví», o sigue sola en 6 horas. Maps sigue buscando.' ) );
		} elseif ( 'blocked' === $result ) {
			update_option( 'olzp_mobile_pause_until', time() + 2 * HOUR_IN_SECONDS, false );
			olzp_log( 'Google Maps le pidió verificación al teléfono (captcha). Descansa 2 horas y sigue solo, o resuélvela en la app para seguir ya.', 'error' );
			olzp_notify( 'test', 'Teléfono: Google Maps pide verificación', array( 'Resuélvela en la app y toca «Ya la resolví», o sigue sola en 2 horas.' ) );
		}
		$j['state'] = $result;
		return $j;
	}
}

if ( ! function_exists( 'olzp_mobile_control' ) ) {
	function olzp_mobile_control( $request ) {
		if ( strlen( $request->get_body() ) > 4096 ) {
			return new WP_Error( 'olzp_size', 'Solicitud demasiado grande.', array( 'status' => 413 ) );
		}
		$b = $request->get_json_params();
		if ( ! is_array( $b ) || ! isset( $b['ready'] ) || ! is_bool( $b['ready'] ) ) {
			return new WP_Error( 'olzp_control', 'Solicitud inválida.', array( 'status' => 400 ) );
		}
		return olzp_mobile_lock(
			'ctrl',
			function () use ( $b ) {
				$j        = get_option( 'olzp_mobile_command', array() );
				$j        = is_array( $j ) ? $j : array();
				$state    = isset( $j['state'] ) ? $j['state'] : '';
				$id       = isset( $b['id'] ) && is_string( $b['id'] ) ? $b['id'] : '';
				$result   = isset( $b['result'] ) && is_string( $b['result'] ) ? $b['result'] : '';
				$status   = isset( $b['status'] ) && is_string( $b['status'] ) ? substr( sanitize_text_field( $b['status'] ), 0, 200 ) : '';
				$is_cur   = '' !== $id && isset( $j['id'] ) && $id === $j['id'];
				$active   = in_array( $state, array( 'running', 'stopping' ), true );
				$command  = null;

				update_option( 'olzp_mobile_seen', time(), false );
				if ( ! empty( $b['unblocked'] ) ) {
					delete_option( 'olzp_mobile_pause_until' );
					delete_option( 'olzp_mobile_enrich_pause_until' );
					olzp_log( 'Resolviste la verificación de Google en el teléfono: sigue buscando.' );
				}
				update_option(
					'olzp_mobile_state',
					array(
						'status' => $status,
						'found'  => isset( $b['found'] ) ? max( 0, (int) $b['found'] ) : 0,
						'app'    => isset( $b['app'] ) && is_string( $b['app'] ) ? substr( sanitize_text_field( $b['app'] ), 0, 40 ) : '',
						'ready'  => $b['ready'],
						'at'     => olzp_now(),
					),
					false
				);

				// Avance dentro de la tanda: si el teléfono se apaga, se sigue desde aquí.
				if ( $is_cur && $active && 'search' === $j['kind'] && isset( $b['progress'] ) ) {
					$done = max( 0, min( (int) $b['progress'], (int) $j['count'] ) );
					$mc   = olzp_mobile_cursor( $j['campaign_id'] );
					if ( (int) $j['start'] + $done > (int) $mc['i'] ) {
						$mc['i'] = (int) $j['start'] + $done;
						olzp_mobile_cursor( $j['campaign_id'], $mc );
					}
					$j['progress'] = $done;
				}
				if ( $is_cur && isset( $b['found'] ) ) {
					$j['found'] = max( 0, (int) $b['found'] );
				}

				if ( $is_cur && $active && in_array( $result, array( 'done', 'error', 'stopped', 'blocked' ), true ) ) {
					$j = olzp_mobile_finish( $j, $result, $status );
				} elseif ( $b['ready'] && $active ) {
					// El teléfono está libre pero aquí figuraba trabajando: se reinició o se cerró la app.
					$j['state'] = 'interrumpido';
				}
				$state = isset( $j['state'] ) ? $j['state'] : '';

				if ( $b['ready'] && 'queued' === $state ) {
					$j['state'] = 'running';
					$command    = array( 'id' => $j['id'], 'kind' => $j['kind'] );
				} elseif ( $b['ready'] && ! in_array( $state, array( 'running', 'stopping', 'queued' ), true ) ) {
					$next = olzp_mobile_next_job();
					if ( $next ) {
						$j       = $next['job'];
						$command = array( 'id' => $j['id'], 'kind' => $j['kind'], 'params' => $next['params'] );
					}
				}
				update_option( 'olzp_mobile_command', $j, false );
				return rest_ensure_response(
					array(
						'command' => $command,
						'stop'    => isset( $j['state'] ) && 'stopping' === $j['state'] ? $j['id'] : null,
						'poll'    => $command || in_array( isset( $j['state'] ) ? $j['state'] : '', array( 'running', 'stopping' ), true ) ? 20 : 30,
						'today'   => function_exists( 'olzp_today_count' ) ? olzp_today_count() : 0,
						'alerts'  => function_exists( 'olzp_phone_alerts_since' ) ? olzp_phone_alerts_since( isset( $b['alert_seq'] ) ? (int) $b['alert_seq'] : -1 ) : array(),
						'alert_seq' => (int) get_option( 'olzp_phone_alert_seq', 0 ),
						'unread'  => function_exists( 'olzp_inbox_unread' ) ? olzp_inbox_unread() : 0,
					)
				);
			}
		);
	}
}

if ( ! function_exists( 'olzp_mobile_admin_command' ) ) {
	function olzp_mobile_admin_command( $action ) {
		if ( 'pause' === $action || 'resume' === $action ) {
			update_option( 'olzp_mobile_paused', 'pause' === $action ? 1 : 0, false );
			if ( 'resume' === $action ) {
				delete_option( 'olzp_mobile_pause_until' );
				delete_option( 'olzp_mobile_enrich_pause_until' );
			}
			if ( 'resume' === $action ) {
				return true;
			}
			$action = 'stop';
		}
		return olzp_mobile_lock(
			'ctrl',
			function () use ( $action ) {
				$j     = get_option( 'olzp_mobile_command', array() );
				$j     = is_array( $j ) ? $j : array();
				$state = isset( $j['state'] ) ? $j['state'] : '';
				if ( 'sync' === $action ) {
					if ( ! get_option( 'olzp_mobile_key_hash' ) ) {
						return new WP_Error( 'olzp_key', 'Genera una clave primero.' );
					}
					if ( in_array( $state, array( 'queued', 'running', 'stopping' ), true ) ) {
						return new WP_Error( 'olzp_active', 'El teléfono está trabajando; manda lo pendiente solo al terminar.' );
					}
					$j = array( 'id' => bin2hex( random_bytes( 16 ) ), 'kind' => 'sync', 'state' => 'queued' );
				} elseif ( 'stop' === $action ) {
					if ( 'queued' === $state ) {
						$j['state'] = 'stopped';
					} elseif ( 'running' === $state ) {
						$j['state'] = 'stopping';
					} else {
						return true;
					}
				} elseif ( 'reset' === $action ) {
					$j = array();
				} else {
					return new WP_Error( 'olzp_action', 'Acción inválida.' );
				}
				update_option( 'olzp_mobile_command', $j, false );
				return true;
			}
		);
	}
}

if ( ! function_exists( 'olzp_mobile_ago' ) ) {
	function olzp_mobile_ago( $ts ) {
		$d = max( 0, time() - (int) $ts );
		if ( $d < 60 ) {
			return 'hace ' . $d . ' s';
		}
		if ( $d < 3600 ) {
			return 'hace ' . (int) floor( $d / 60 ) . ' min';
		}
		if ( $d < 86400 ) {
			return 'hace ' . (int) floor( $d / 3600 ) . ' h';
		}
		return 'hace ' . (int) floor( $d / 86400 ) . ' días';
	}
}

if ( ! function_exists( 'olzp_mobile_summary' ) ) {
	/**
	 * Una línea para el panel en vivo. Vacía si no hay teléfono configurado.
	 */
	function olzp_mobile_summary() {
		if ( ! get_option( 'olzp_mobile_key_hash' ) ) {
			return '';
		}
		$seen = (int) get_option( 'olzp_mobile_seen', 0 );
		if ( ! $seen ) {
			return 'Teléfono: aún no se ha conectado';
		}
		if ( time() - $seen > 120 ) {
			return 'Teléfono: sin señal (' . olzp_mobile_ago( $seen ) . ')';
		}
		if ( get_option( 'olzp_mobile_paused' ) ) {
			return 'Teléfono: en pausa';
		}
		$until = (int) get_option( 'olzp_mobile_pause_until', 0 );
		if ( $until > time() ) {
			return 'Teléfono: descansando por captcha hasta las ' . wp_date( 'H:i', $until );
		}
		$st = get_option( 'olzp_mobile_state', array() );
		$tx = is_array( $st ) && ! empty( $st['status'] ) ? $st['status'] : 'conectado';
		return 'Teléfono: ' . $tx;
	}
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'olzp', 'Teléfono', 'Teléfono', 'manage_options', 'olzp-mobile', 'olzp_mobile_page' );
	},
	30
);

if ( ! function_exists( 'olzp_mobile_page' ) ) {
	function olzp_mobile_page() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$new = '';
		$msg = '';
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['olzp_mobile_action'] ) ) {
			check_admin_referer( 'olzp_mobile_manage' );
			$action = sanitize_key( wp_unslash( $_POST['olzp_mobile_action'] ) );
			if ( 'rotate' === $action ) {
				$new = bin2hex( random_bytes( 32 ) );
				update_option( 'olzp_mobile_key_hash', hash( 'sha256', $new ), false );
				$msg = 'Clave nueva creada. Cópiala en la app del teléfono.';
			} elseif ( 'revoke' === $action ) {
				delete_option( 'olzp_mobile_key_hash' );
				$msg = 'Clave revocada: el teléfono ya no puede conectarse.';
			} elseif ( 'options' === $action ) {
				update_option( 'olzp_mobile_per_query', max( 5, min( 120, (int) ( isset( $_POST['per_query'] ) ? $_POST['per_query'] : 120 ) ) ), false );
				update_option( 'olzp_mobile_review', empty( $_POST['review'] ) ? 0 : 1, false );
				$msg = 'Opciones guardadas.';
			} else {
				$r   = olzp_mobile_admin_command( $action );
				$msg = is_wp_error( $r ) ? $r->get_error_message() : 'Listo. El teléfono lo recibe en su próxima consulta (unos segundos).';
			}
		}

		$hash    = get_option( 'olzp_mobile_key_hash' );
		$j       = get_option( 'olzp_mobile_command', array() );
		$j       = is_array( $j ) ? $j : array();
		$st      = get_option( 'olzp_mobile_state', array() );
		$seen    = (int) get_option( 'olzp_mobile_seen', 0 );
		$online  = $seen && time() - $seen <= 120;
		$paused  = (bool) get_option( 'olzp_mobile_paused' );
		$until   = (int) get_option( 'olzp_mobile_pause_until', 0 );
		$apk     = 'https://github.com/Olzmedia/Scraper/releases/download/android-latest/OLZ-Scraper.apk';
		$ct      = olzp_table( 'campaigns' );
		$camps   = $wpdb->get_results( "SELECT * FROM $ct WHERE sources LIKE '%movil%' ORDER BY id DESC LIMIT 50", ARRAY_A );
		$states  = array(
			'running'      => 'Buscando',
			'stopping'     => 'Deteniéndose',
			'queued'       => 'En espera de que el teléfono lo tome',
			'done'         => 'Tanda terminada',
			'error'        => 'Error en la última tanda',
			'blocked'      => 'Google pidió verificación',
			'stopped'      => 'Detenido',
			'interrumpido' => 'Interrumpido (el teléfono se reinició); sigue solo',
		);
		$state_t = isset( $j['state'], $states[ $j['state'] ] ) ? $states[ $j['state'] ] : 'Sin trabajo';

		olzp_header( 'Teléfono (scraper)', 'Tu teléfono Android busca negocios en Google Maps, sin costo, y los manda aquí. El plugin los revisa y les escribe solo.' );
		if ( $msg ) {
			echo '<div class="olzp-notice olzp-notice-success">' . esc_html( $msg ) . '</div>';
		}
		?>
		<div class="olzp-grid2">
			<div class="olzp-box">
				<h2>Estado</h2>
				<p><strong><?php echo esc_html( $online ? 'Conectado' : ( $seen ? 'Sin señal' : 'Nunca se ha conectado' ) ); ?></strong><?php echo $seen ? ' · última señal ' . esc_html( olzp_mobile_ago( $seen ) ) : ''; ?><?php echo is_array( $st ) && ! empty( $st['app'] ) ? ' · app ' . esc_html( $st['app'] ) : ''; ?></p>
				<?php if ( is_array( $st ) && ! empty( $st['status'] ) ) : ?>
					<p><?php echo esc_html( $st['status'] ); ?></p>
				<?php endif; ?>
				<p>Trabajo: <strong><?php echo esc_html( $state_t ); ?></strong>
				<?php if ( ! empty( $j['name'] ) ) : ?>
					· <?php echo esc_html( $j['name'] ); ?> · búsquedas <?php echo (int) $j['start'] + ( isset( $j['progress'] ) ? (int) $j['progress'] : 0 ); ?>/<?php echo (int) $j['total']; ?>
				<?php endif; ?>
				</p>
				<?php if ( $paused ) : ?>
					<p class="olzp-notice olzp-notice-warning">En pausa: el teléfono no recibe búsquedas nuevas.</p>
				<?php elseif ( $until > time() ) : ?>
					<p class="olzp-notice olzp-notice-warning">Google Maps pidió verificación. El teléfono descansa hasta las <?php echo esc_html( wp_date( 'H:i', $until ) ); ?> y sigue solo.</p>
				<?php endif; ?>
				<form method="post">
					<?php wp_nonce_field( 'olzp_mobile_manage' ); ?>
					<?php if ( $paused || $until > time() ) : ?>
						<button class="button button-primary" name="olzp_mobile_action" value="resume">Reanudar</button>
					<?php else : ?>
						<button class="button" name="olzp_mobile_action" value="pause">Pausar el teléfono</button>
					<?php endif; ?>
					<button class="button" name="olzp_mobile_action" value="sync">Mandar lo pendiente</button>
					<button class="button" name="olzp_mobile_action" value="reset" onclick="return confirm('¿Liberar el trabajo actual? Úsalo si el teléfono quedó trabado.')">Liberar trabajo trabado</button>
				</form>
				<p class="description">Actualiza la página para ver el estado. El teléfono pregunta cada 20–30 segundos.</p>
			</div>

			<div class="olzp-box">
				<h2>Conectar el teléfono</h2>
				<ol>
					<li>Descarga e instala la app en el teléfono: <a href="<?php echo esc_url( $apk ); ?>"><?php echo esc_html( 'OLZ-Scraper.apk' ); ?></a> (Android 7 o más nuevo).</li>
					<li>Genera la clave y pégala en la app junto con la dirección de tu web: <code><?php echo esc_html( home_url() ); ?></code></li>
					<li>En Campañas, marca la fuente <strong>Teléfono Android</strong>. El teléfono las toma solo.</li>
				</ol>
				<p>Clave: <strong><?php echo esc_html( $hash ? 'activa' : 'sin clave' ); ?></strong></p>
				<?php if ( $new ) : ?>
					<p><strong>Copia esta clave ahora. No se vuelve a mostrar:</strong></p>
					<p><code style="word-break:break-all"><?php echo esc_html( $new ); ?></code></p>
				<?php endif; ?>
				<form method="post">
					<?php wp_nonce_field( 'olzp_mobile_manage' ); ?>
					<button class="button button-primary" name="olzp_mobile_action" value="rotate" <?php echo $hash ? 'onclick="return confirm(\'La clave actual deja de funcionar. ¿Crear otra?\')"' : ''; ?>><?php echo esc_html( $hash ? 'Crear clave nueva' : 'Generar clave' ); ?></button>
					<?php if ( $hash ) : ?>
						<button class="button" name="olzp_mobile_action" value="revoke" onclick="return confirm('¿Desconectar el teléfono?')">Revocar clave</button>
					<?php endif; ?>
				</form>
				<p class="description">La clave solo permite mandar negocios y recibir búsquedas. No da acceso al administrador ni envía correos.</p>
			</div>
		</div>

		<div class="olzp-box">
			<h2>Opciones</h2>
			<form method="post" class="olzp-form">
				<?php wp_nonce_field( 'olzp_mobile_manage' ); ?>
				<input type="hidden" name="olzp_mobile_action" value="options">
				<label>Negocios por búsqueda (5–120)<input type="number" name="per_query" min="5" max="120" value="<?php echo (int) get_option( 'olzp_mobile_per_query', 120 ); ?>"></label>
				<label class="olzp-check"><input type="checkbox" name="review" value="1" <?php checked( (bool) get_option( 'olzp_mobile_review', 0 ) ); ?>> Revisar yo antes: lo que llega del teléfono queda en «Revisión scraper» y no se contacta hasta que lo diagnostiques</label>
				<p><button class="button button-primary">Guardar</button></p>
			</form>
		</div>

		<div class="olzp-box">
			<h2>Campañas para el teléfono</h2>
			<?php if ( ! $camps ) : ?>
				<p>Ninguna campaña tiene la fuente «Teléfono Android». <a href="<?php echo esc_url( olzp_admin_url( 'olzp-campanas' ) ); ?>">Crea una en Campañas</a>.</p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th>Campaña</th><th>Avance</th><th>Encontrados</th><th>Estado</th></tr></thead>
					<tbody>
					<?php
					foreach ( $camps as $c ) :
						$mc    = olzp_mobile_cursor( $c['id'] );
						$total = count( olzp_campaign_combos( $c ) );
						?>
						<tr>
							<td><?php echo esc_html( $c['name'] ); ?></td>
							<td><?php echo (int) min( $mc['i'], $total ); ?>/<?php echo (int) $total; ?> búsquedas</td>
							<td><a href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos', array( 'campaign' => $c['id'] ) ) ); ?>"><?php echo (int) $c['found']; ?></a></td>
							<td><?php echo esc_html( ! (int) $c['active'] ? 'Pausada' : ( $mc['done'] ? 'Terminada' : 'Pendiente' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'olzp_wa_sent_today' ) ) {
	function olzp_wa_sent_today() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . olzp_table( 'events' ) . " WHERE type = 'whatsapp' AND created_at >= %s", current_time( 'Y-m-d' ) . ' 00:00:00' ) );
	}
}

if ( ! function_exists( 'olzp_wa_candidates' ) ) {
	/**
	 * Negocios para escribir hoy por WhatsApp: sin correo (ya buscado), con teléfono y sin WhatsApp previo.
	 */
	function olzp_wa_candidates( $limit = 30 ) {
		global $wpdb;
		$t  = olzp_table( 'prospects' );
		$ev = olzp_table( 'events' );
		$skip_since = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 7 * DAY_IN_SECONDS );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.* FROM $t p WHERE p.status IN ('sin_contacto','correo_invalido') AND p.phone <> ''
				AND ( p.enriched_at IS NOT NULL OR p.created_at < %s )
				AND NOT EXISTS ( SELECT 1 FROM $ev e WHERE e.prospect_id = p.id AND ( e.type IN ('whatsapp','whatsapp_no') OR ( e.type = 'whatsapp_saltado' AND e.created_at >= %s ) ) )
				ORDER BY p.score DESC, p.reviews DESC, p.id ASC LIMIT %d",
				gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - DAY_IN_SECONDS ),
				$skip_since,
				(int) $limit
			),
			ARRAY_A
		);
	}
}

if ( ! function_exists( 'olzp_mobile_whatsapp' ) ) {
	/**
	 * Lista de WhatsApp de hoy para la app, con el mensaje y el enlace a su diagnóstico ya armados.
	 */
	function olzp_mobile_whatsapp( $request ) {
		$cap   = max( 0, (int) olzp_setting( 'wa_daily' ) );
		$done  = olzp_wa_sent_today();
		$left  = max( 0, $cap - $done );
		$items = array();
		foreach ( $left ? olzp_wa_candidates( $left ) : array() as $p ) {
			if ( empty( $p['audit_slug'] ) || empty( $p['audit_at'] ) ) {
				// Diagnóstico sin PageSpeed para tener el enlace ya (sale completo igual).
				olzp_update_prospect(
					(int) $p['id'],
					array(
						'audit_slug' => olzp_audit_slug( $p ),
						'audit_at'   => olzp_now(),
						'audit'      => $p['audit'] ? $p['audit'] : wp_json_encode( array( 'psi_skipped' => 1 ) ),
					)
				);
				$p = olzp_get_prospect( (int) $p['id'] );
			}
			$text = trim( olzp_render_template( (string) olzp_setting( 'wa_template' ), olzp_message_vars( $p ) ) );
			$link = olzp_wa_link( $p['phone'], $text, $p['country'] );
			if ( ! $link ) {
				continue;
			}
			$items[] = array(
				'id'       => (int) $p['id'],
				'name'     => (string) $p['name'],
				'place'    => trim( $p['category'] . ' · ' . $p['city'], ' ·' ),
				'phone'    => (string) $p['phone'],
				'link'     => $link,
				'text'     => $text,
				'audit'    => olzp_audit_url( $p ),
				'rating'   => null !== $p['rating'] ? (float) $p['rating'] : null,
				'reviews'  => (int) $p['reviews'],
			);
		}
		return rest_ensure_response( array( 'items' => $items, 'done_today' => $done, 'cap' => $cap ) );
	}
}

if ( ! function_exists( 'olzp_mobile_whatsapp_done' ) ) {
	/**
	 * Resultado de un WhatsApp: enviado · saltar (vuelve en 7 días) · no_wa (ese número no tiene WhatsApp).
	 */
	function olzp_mobile_whatsapp_done( $request ) {
		$b   = $request->get_json_params();
		$id  = is_array( $b ) && isset( $b['id'] ) ? (int) $b['id'] : 0;
		$res = is_array( $b ) && isset( $b['result'] ) ? (string) $b['result'] : '';
		$p   = $id ? olzp_get_prospect( $id ) : null;
		if ( ! $p || ! in_array( $res, array( 'enviado', 'saltar', 'no_wa' ), true ) ) {
			return new WP_Error( 'olzp_wa', 'Solicitud inválida.', array( 'status' => 400 ) );
		}
		if ( 'enviado' === $res ) {
			olzp_event( $id, 'whatsapp', 'Le escribiste por WhatsApp desde el teléfono' );
			if ( in_array( $p['status'], array( 'sin_contacto', 'correo_invalido' ), true ) ) {
				olzp_update_prospect( $id, array( 'status' => 'contactado', 'contacted_at' => olzp_now() ) );
			}
			olzp_log( 'WhatsApp enviado a ' . $p['name'] . '.' );
		} elseif ( 'no_wa' === $res ) {
			olzp_event( $id, 'whatsapp_no', 'Ese número no tiene WhatsApp' );
		} else {
			olzp_event( $id, 'whatsapp_saltado', 'Lo saltaste en la lista de WhatsApp' );
		}
		return rest_ensure_response( array( 'ok' => true, 'done_today' => olzp_wa_sent_today() ) );
	}
}

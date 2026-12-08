<?php
/**
 * Revisión antes de dejarlo trabajando solo (fin de semana): qué está bien y qué hay que arreglar.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_ago' ) ) {
	function olzp_ago( $when ) {
		if ( ! $when ) {
			return 'nunca';
		}
		$m = max( 0, (int) floor( ( strtotime( olzp_now() ) - strtotime( $when ) ) / 60 ) );
		if ( $m < 60 ) {
			return 'hace ' . $m . ' min';
		}
		if ( $m < 48 * 60 ) {
			return 'hace ' . floor( $m / 60 ) . ' h';
		}
		return 'hace ' . floor( $m / 1440 ) . ' días';
	}
}

if ( ! function_exists( 'olzp_health_checks' ) ) {
	/**
	 * Lista de revisiones: [ level ok|warn|bad, título, cómo arreglarlo ].
	 */
	function olzp_health_checks() {
		global $wpdb;
		$s   = olzp_get_settings();
		$now = strtotime( olzp_now() );
		$out = array();
		$add = function ( $level, $title, $fix = '' ) use ( &$out ) {
			$out[] = array( 'level' => $level, 'title' => $title, 'fix' => $fix );
		};
		$age = function ( $opt ) use ( $now ) {
			$v = get_option( $opt );
			return $v ? ( $now - strtotime( $v ) ) / 60 : null;
		};

		// 1. El ciclo automático (envíos, diagnósticos, respuestas…)
		$tick = $age( 'olzp_last_tick' );
		$ext  = $age( 'olzp_last_ext_cron' );
		if ( null === $tick || $tick > 20 ) {
			$add( 'bad', 'El ciclo automático no corre (' . olzp_ago( get_option( 'olzp_last_tick' ) ) . ')', 'Configura el cron externo: en cron-job.org crea una tarea cada 5 minutos con tu enlace de Panel → «Cron externo».' );
		} else {
			$add( 'ok', 'Ciclo automático funcionando (' . olzp_ago( get_option( 'olzp_last_tick' ) ) . ')' );
		}
		if ( null === $ext || $ext > 30 ) {
			$add( 'warn', 'Sin cron externo' . ( null === $ext ? '' : ' (último: ' . olzp_ago( get_option( 'olzp_last_ext_cron' ) ) . ')' ), 'Sin él, WordPress solo trabaja cuando alguien visita tu web. Para correr todo el fin de semana, crea en cron-job.org una tarea cada 5 minutos con el enlace de Panel → «Cron externo».' );
		}

		// 2. Teléfono
		$st = get_option( 'olzp_mobile_state', array() );
		$ph = is_array( $st ) && ! empty( $st['at'] ) ? ( $now - strtotime( $st['at'] ) ) / 60 : null;
		if ( null === $ph || $ph > 15 ) {
			$add( 'warn', 'El teléfono no se conecta (' . ( is_array( $st ) && ! empty( $st['at'] ) ? olzp_ago( $st['at'] ) : 'sin datos aún' ) . ')', 'Abre la app, toca «Activar», déjalo cargando y con WiFi. En Configuración toca «Quitar el ahorro de batería».' );
		} else {
			$add( 'ok', 'Teléfono conectado (' . olzp_ago( $st['at'] ) . ')' );
		}
		foreach ( array( 'olzp_mobile_pause_until' => 'Búsqueda en Maps', 'olzp_mobile_enrich_pause_until' => 'Búsqueda de correos' ) as $opt => $label ) {
			$until = (int) get_option( $opt );
			if ( $until > time() ) {
				$add( 'warn', $label . ' en pausa por verificación (captcha) hasta las ' . wp_date( 'H:i', $until ), 'Abre la app y resuélvela («Ya la resolví, seguir»), o espera: se reanuda sola. En la app puedes cambiar el buscador (Automático usa DuckDuckGo).' );
			}
		}

		// 3. Hay qué buscar
		$camps = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . olzp_table( 'campaigns' ) . " WHERE active = 1 AND sources LIKE '%movil%'" );
		if ( ! $camps ) {
			$add( 'warn', 'No hay campañas activas para el teléfono', 'Crea o activa una campaña con la fuente «Teléfono» en Campañas.' );
		} else {
			$add( 'ok', $camps . ( 1 === $camps ? ' campaña activa' : ' campañas activas' ) . ' para el teléfono' );
		}

		// 4. Envíos
		if ( '' === (string) get_option( 'timezone_string' ) && 0.0 === (float) get_option( 'gmt_offset' ) ) {
			$add( 'bad', 'La zona horaria de WordPress está en UTC', 'Ajustes → Generales → Zona horaria: Bogotá. Si no, los correos salen fuera de horario.' );
		}
		if ( ! is_email( $s['from_email'] ) ) {
			$add( 'bad', 'Falta el correo remitente', 'Ajustes → Envío → Correo remitente.' );
		}
		if ( get_option( 'olzp_send_paused' ) ) {
			$add( 'bad', 'Los envíos están en pausa', 'Reanúdalos en la app (Envíos) o en el Panel.' );
		} elseif ( function_exists( 'olzp_daily_limit' ) && olzp_daily_limit() < 1 ) {
			$add( 'bad', 'El límite de envíos de hoy es 0', 'Todos los buzones están en pausa o el límite diario está en 0 (Ajustes → Envío).' );
		} else {
			$add( 'ok', 'Envíos activos: hasta ' . olzp_daily_limit() . ' hoy, de ' . (int) $s['window_start'] . ':00 a ' . (int) $s['window_end'] . ':00' );
		}
		if ( ! empty( $s['skip_holidays'] ) && function_exists( 'olzp_holiday_name' ) ) {
			$hol = olzp_holiday_name( current_time( 'Y-m-d' ) );
			if ( '' !== $hol ) {
				$add( 'warn', 'Hoy es festivo (' . $hol . ')', 'Por la Ley 2300 no salen correos hoy; la búsqueda y los diagnósticos siguen trabajando.' );
			} elseif ( ( $nh = olzp_next_holiday() ) ) {
				$add( 'ok', 'Festivos respetados (Ley 2300). Próximo: ' . $nh['name'] . ', ' . $nh['date'] );
			}
		}
		if ( function_exists( 'olzp_mailbox_status' ) ) {
			foreach ( olzp_mailbox_status() as $mb ) {
				if ( $mb['paused'] ) {
					$add( 'warn', 'Buzón en pausa: ' . $mb['email'], $mb['reason'] . ' Reanúdalo en Ajustes → Envío o en la app.' );
				}
			}
		}
		$pend = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . olzp_table( 'queue' ) . " WHERE status = 'pendiente'" );
		if ( $pend ) {
			$add( 'warn', $pend . ' correos esperan tu aprobación', 'En Correos apruébalos, o activa el envío automático en Ajustes → Envío para que no esperen.' );
		}
		if ( function_exists( 'olzp_domain_health' ) ) {
			$dh = olzp_domain_health();
			foreach ( (array) $dh['checks'] as $c ) {
				if ( 'ok' !== $c[0] ) {
					$add( $c[0], $c[1], $c[2] );
				}
			}
		}

		// 5. Respuestas
		if ( '' === trim( (string) $s['imap_host'] ) || '' === trim( (string) $s['imap_user'] ) || '' === (string) $s['imap_pass'] ) {
			$add( 'warn', 'No se leen las respuestas (IMAP sin configurar)', ( '' !== trim( (string) $s['imap_host'] ) && '' !== trim( (string) $s['imap_user'] ) ? 'Ajustes → Respuestas: solo falta la contraseña de ' . $s['imap_user'] . ' (o ponla en Ajustes → Envío → Clave SMTP con «Tu hosting»).' : 'Ajustes → Respuestas: pon el servidor, usuario y contraseña de info@.' ) . ' Sin eso no llegan a la bandeja ni se detectan rebotes.' );
		} elseif ( ! function_exists( 'imap_open' ) ) {
			$add( 'bad', 'Tu hosting no tiene la extensión IMAP de PHP', 'Pídele a tu hosting que active «php-imap». Sin eso no se leen respuestas ni rebotes.' );
		} else {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT message, created_at FROM ' . olzp_table( 'log' ) . " WHERE level = 'error' AND message LIKE %s AND created_at >= %s ORDER BY id DESC LIMIT 1", 'IMAP%', gmdate( 'Y-m-d H:i:s', $now - 3 * HOUR_IN_SECONDS ) ), ARRAY_A );
			$okat = (string) get_option( 'olzp_imap_ok_at', '' );
			if ( $row && ( '' === $okat || $okat < $row['created_at'] ) ) {
				$add( 'bad', 'No se pudo leer el correo de respuestas', $row['message'] . ' Corrígelo en Ajustes → Respuestas (servidor, puerto 993, usuario y contraseña). Si usas «Tu hosting» en Envío, la contraseña de la Clave SMTP sirve para las dos.' );
			} else {
				$add( 'ok', 'Lectura de respuestas configurada' );
			}
		}

		// 6. Errores recientes
		$errs = $wpdb->get_results( $wpdb->prepare( 'SELECT message, created_at FROM ' . olzp_table( 'log' ) . " WHERE level = 'error' AND created_at >= %s ORDER BY id DESC LIMIT 50", gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS ) ), ARRAY_A );
		if ( $errs ) {
			$groups = array();
			foreach ( $errs as $e ) {
				$k = preg_replace( '/[\w.+-]+@[\w.-]+|\d+/', '#', (string) $e['message'] );
				if ( ! isset( $groups[ $k ] ) ) {
					$groups[ $k ] = array( (string) $e['message'], 0, $e['created_at'] );
				}
				$groups[ $k ][1]++;
			}
			$lines = array();
			foreach ( array_slice( $groups, 0, 4 ) as $g ) {
				$lines[] = ( $g[1] > 1 ? $g[1] . '× ' : '' ) . $g[0] . ' (' . olzp_ago( $g[2] ) . ')';
			}
			$add( count( $errs ) >= 10 ? 'bad' : 'warn', count( $errs ) . ' errores en las últimas 24 horas', implode( "\n", $lines ) );
		} else {
			$add( 'ok', 'Sin errores en las últimas 24 horas' );
		}

		usort(
			$out,
			function ( $a, $b ) {
				$o = array( 'bad' => 0, 'warn' => 1, 'ok' => 2 );
				return $o[ $a['level'] ] - $o[ $b['level'] ];
			}
		);
		return $out;
	}
}

if ( ! function_exists( 'olzp_health_box' ) ) {
	/** Recuadro del Panel. */
	function olzp_health_box() {
		$c    = olzp_health_checks();
		$bad  = count( array_filter( $c, function ( $x ) { return 'bad' === $x['level']; } ) );
		$warn = count( array_filter( $c, function ( $x ) { return 'warn' === $x['level']; } ) );
		echo '<div class="olzp-box olzp-health"><h2>' . ( $bad ? '⛔ ' : ( $warn ? '⚠️ ' : '✅ ' ) ) . 'Revisión para dejarlo trabajando solo</h2>';
		echo '<p class="description">' . ( $bad || $warn ? 'Arregla lo rojo antes de dejarlo correr el fin de semana.' : 'Todo listo para trabajar sin parar.' ) . '</p><ul>';
		foreach ( $c as $x ) {
			$ic = 'ok' === $x['level'] ? '✅' : ( 'warn' === $x['level'] ? '⚠️' : '⛔' );
			echo '<li class="is-' . esc_attr( $x['level'] ) . '"><b>' . $ic . ' ' . esc_html( $x['title'] ) . '</b>' . ( '' !== $x['fix'] && 'ok' !== $x['level'] ? '<br><span>' . nl2br( esc_html( $x['fix'] ) ) . '</span>' : '' ) . '</li>';
		}
		echo '</ul></div>';
	}
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'olzp/v1',
			'/mobile/health',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => function () {
					return rest_ensure_response( array( 'checks' => olzp_health_checks() ) );
				},
			)
		);
	}
);

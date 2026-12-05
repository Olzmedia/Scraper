<?php
/**
 * Datos para las pantallas de la app: Resumen, Correos, Negocios y la ficha de cada negocio.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_app_send_status' ) ) {
	/** Estado del envío de correos de hoy, en palabras. */
	function olzp_app_send_status() {
		global $wpdb;
		$s      = olzp_get_settings();
		$q      = olzp_table( 'queue' );
		$sent   = olzp_sent_today();
		$limit  = olzp_daily_limit();
		$paused = (bool) get_option( 'olzp_send_paused' );
		$window = olzp_in_send_window();
		$ready  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $q WHERE status = 'aprobado' AND send_after <= %s", olzp_now() ) );
		$later  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status = 'aprobado'" ) - $ready;
		$pend   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status = 'pendiente'" );
		if ( $paused ) {
			$text = 'En pausa: no sale ningún correo hasta que los reanudes.';
		} elseif ( $sent >= $limit ) {
			$text = 'Límite de hoy alcanzado. Siguen mañana.';
		} elseif ( ! $window ) {
			$text = olzp_window_note();
		} elseif ( ! $ready ) {
			$text = 'Enviando en horario. No hay correos listos ahora mismo.';
		} else {
			$text = 'Enviando en horario, repartidos durante el día.';
		}
		return array(
			'sent'     => $sent,
			'limit'    => $limit,
			'paused'   => $paused,
			'window'   => $window,
			'hours'    => (int) $s['window_start'] . ':00–' . (int) $s['window_end'] . ':00',
			'ready'    => $ready,
			'later'    => max( 0, $later ),
			'approval' => $pend,
			'text'     => $text,
			'boxes'    => function_exists( 'olzp_mailbox_status' ) ? olzp_mailbox_status() : array(),
		);
	}
}

if ( ! function_exists( 'olzp_app_summary' ) ) {
	/** Números de hoy y de los últimos 7 días, campañas y qué nichos responden más. */
	function olzp_app_summary() {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$ev    = olzp_table( 'events' );
		$today = current_time( 'Y-m-d' ) . ' 00:00:00';
		$week  = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 7 * DAY_IN_SECONDS );
		$count = function ( $since ) use ( $wpdb, $t, $ev ) {
			$c   = function ( $type, $distinct = true ) use ( $wpdb, $ev, $since ) {
				return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(' . ( $distinct ? 'DISTINCT prospect_id' : '*' ) . ") FROM $ev WHERE type = %s AND created_at >= %s", $type, $since ) );
			};
			return array(
				'encontrados' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE created_at >= %s", $since ) ),
				'enviados'    => $c( 'enviado', false ),
				'abiertos'    => $c( 'abierto' ),
				'diagnostico' => $c( 'diagnostico' ),
				'respondieron' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT prospect_id) FROM $ev WHERE type IN ('respondio','formulario') AND created_at >= %s", $since ) ),
				'whatsapp'    => $c( 'whatsapp' ),
				'propuestas'  => $c( 'propuesta' ),
				'aceptadas'   => $c( 'acepto' ),
				'ganados'     => $c( 'cliente' ),
			);
		};
		$pipeline = (float) $wpdb->get_var( "SELECT COALESCE(SUM(deal_value),0) FROM $t WHERE status IN ('propuesta','negociando')" );
		$won      = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(p.deal_value),0) FROM $t p WHERE p.status = 'cliente' AND EXISTS ( SELECT 1 FROM $ev e WHERE e.prospect_id = p.id AND e.type = 'cliente' AND e.created_at >= %s )", gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 30 * DAY_IN_SECONDS ) ) );

		$camps = array();
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . olzp_table( 'campaigns' ) . ' WHERE active = 1 ORDER BY id DESC LIMIT 6', ARRAY_A ) as $c ) {
			$pg      = function_exists( 'olzp_campaign_progress' ) ? olzp_campaign_progress( $c ) : array( 0, 0 );
			$camps[] = array(
				'name'  => (string) $c['name'],
				'found' => (int) $c['found'],
				'done'  => (int) $pg[0],
				'total' => (int) $pg[1],
			);
		}

		// Qué responde más (últimos 60 días, con al menos 10 contactados).
		$since60 = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 60 * DAY_IN_SECONDS );
		$best    = array();
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(NULLIF(c.niche,''), NULLIF(p.category,''), 'Otros') AS niche, p.city AS city, COUNT(*) AS n,
					SUM(CASE WHEN p.replied_at IS NOT NULL OR p.status IN ('respondio','propuesta','negociando','cliente') THEN 1 ELSE 0 END) AS r
				FROM $t p LEFT JOIN " . olzp_table( 'campaigns' ) . " c ON c.id = p.campaign_id
				WHERE p.contacted_at IS NOT NULL AND p.contacted_at >= %s GROUP BY niche, city HAVING n >= 10 ORDER BY r * 1.0 / n DESC, n DESC LIMIT 3",
				$since60
			),
			ARRAY_A
		);
		$niches = function_exists( 'olzp_niches' ) ? olzp_niches() : array();
		foreach ( $rows as $r ) {
			$label  = isset( $niches[ $r['niche'] ][1] ) ? $niches[ $r['niche'] ][1] : ucfirst( str_replace( '_', ' ', (string) $r['niche'] ) );
			$best[] = array(
				'label' => trim( $label . ( $r['city'] ? ' · ' . $r['city'] : '' ) ),
				'sent'  => (int) $r['n'],
				'replies' => (int) $r['r'],
				'rate'  => (int) round( 100 * $r['r'] / max( 1, $r['n'] ) ),
			);
		}

		return array(
			'today'     => $count( $today ),
			'week'      => $count( $week ),
			'pipeline'  => $pipeline,
			'won30'     => $won,
			'money'     => array( 'pipeline' => olzp_money( $pipeline ), 'won30' => olzp_money( $won ) ),
			'send'      => olzp_app_send_status(),
			'campaigns' => $camps,
			'best'      => $best,
			'contact'   => function_exists( 'olzp_today_count' ) ? olzp_today_count() : 0,
			'unread'    => function_exists( 'olzp_inbox_unread' ) ? olzp_inbox_unread() : 0,
			'calls'     => function_exists( 'olzp_book_upcoming' ) ? olzp_book_upcoming( 5 ) : array(),
			'report'    => function_exists( 'olzp_report_latest' ) ? (bool) olzp_report_latest() : false,
		);
	}
}

if ( ! function_exists( 'olzp_app_mail' ) ) {
	/**
	 * Pantalla «Correos». $op: '' | send_now | pause | resume.
	 */
	function olzp_app_mail( $op = '' ) {
		global $wpdb;
		$msg = '';
		if ( 'pause' === $op ) {
			update_option( 'olzp_send_paused', 1, false );
			olzp_log( 'Pausaste los envíos desde el teléfono.' );
			$msg = 'Envíos en pausa.';
		} elseif ( 'resume' === $op ) {
			delete_option( 'olzp_send_paused' );
			olzp_log( 'Reanudaste los envíos desde el teléfono.' );
			$msg = 'Envíos reanudados.';
		} elseif ( 0 === strpos( (string) $op, 'resume_box:' ) && function_exists( 'olzp_mbox_resume' ) ) {
			olzp_mbox_resume( substr( (string) $op, 11 ) );
			$msg = 'Buzón reanudado.';
		} elseif ( 'send_now' === $op ) {
			if ( olzp_sent_today() >= olzp_daily_limit() ) {
				$msg = 'Ya llegaste al límite de hoy (' . olzp_daily_limit() . '). Siguen mañana, para cuidar tu dominio.';
			} else {
				$n   = olzp_send_due( true );
				$msg = $n ? 'Enviados ' . $n . ' correo(s).' : 'No hay correos listos para enviar ahora.';
			}
		}
		$q    = olzp_table( 'queue' );
		$t    = olzp_table( 'prospects' );
		$row  = function ( $r, $when ) {
			return array(
				'id'      => (int) $r['prospect_id'],
				'name'    => (string) $r['name'],
				'subject' => (string) $r['subject'],
				'when'    => $when,
				'opens'   => (int) $r['open_count'],
				'step'    => (int) $r['step'],
			);
		};
		$day  = function ( $d ) {
			if ( ! $d ) {
				return '';
			}
			$ts = strtotime( $d );
			return gmdate( 'Y-m-d', $ts ) === current_time( 'Y-m-d' ) ? 'Hoy ' . gmdate( 'H:i', $ts ) : gmdate( 'd/m H:i', $ts );
		};
		$sent = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT q.*, p.name FROM $q q JOIN $t p ON p.id = q.prospect_id WHERE q.status = 'enviado' AND q.sent_at >= %s ORDER BY q.sent_at DESC LIMIT 40", current_time( 'Y-m-d' ) . ' 00:00:00' ), ARRAY_A ) as $r ) {
			$sent[] = $row( $r, $day( $r['sent_at'] ) );
		}
		$next = array();
		foreach ( $wpdb->get_results( "SELECT q.*, p.name FROM $q q JOIN $t p ON p.id = q.prospect_id WHERE q.status IN ('aprobado','pendiente') ORDER BY q.status = 'pendiente', q.send_after ASC LIMIT 30", ARRAY_A ) as $r ) {
			$next[] = $row( $r, 'pendiente' === $r['status'] ? 'Por aprobar' : $day( $r['send_after'] ) );
		}
		$opens = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT q.*, p.name FROM $q q JOIN $t p ON p.id = q.prospect_id WHERE q.status = 'enviado' AND q.open_count > 0 AND COALESCE(q.last_open_at, q.opened_at) >= %s ORDER BY COALESCE(q.last_open_at, q.opened_at) DESC LIMIT 30", gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 3 * DAY_IN_SECONDS ) ), ARRAY_A ) as $r ) {
			$opens[] = $row( $r, $day( $r['last_open_at'] ? $r['last_open_at'] : $r['opened_at'] ) );
		}
		return array(
			'msg'   => $msg,
			'send'  => olzp_app_send_status(),
			'sent'  => $sent,
			'next'  => $next,
			'opens' => $opens,
		);
	}
}

if ( ! function_exists( 'olzp_app_metrics' ) ) {
	/** Qué hay detrás de cada número del Resumen: clave => [título, tipos de evento]. */
	function olzp_app_metrics() {
		return array(
			'encontrados'  => array( 'Negocios nuevos', array() ),
			'enviados'     => array( 'Correos enviados', array( 'enviado' ) ),
			'abiertos'     => array( 'Abrieron el correo', array( 'abierto' ) ),
			'diagnostico'  => array( 'Vieron su diagnóstico', array( 'diagnostico' ) ),
			'respondieron' => array( 'Respondieron', array( 'respondio', 'formulario' ) ),
			'whatsapp'     => array( 'WhatsApp enviados', array( 'whatsapp' ) ),
			'propuestas'   => array( 'Propuestas', array( 'propuesta' ) ),
			'aceptadas'    => array( 'Aceptaron la propuesta', array( 'acepto' ) ),
			'ganados'      => array( 'Nuevos clientes', array( 'cliente' ) ),
		);
	}
}

if ( ! function_exists( 'olzp_app_period' ) ) {
	/** [desde, hasta, etiqueta] para today | yesterday | week. */
	function olzp_app_period( $period ) {
		$today = current_time( 'Y-m-d' );
		if ( 'yesterday' === $period ) {
			$d = gmdate( 'Y-m-d', strtotime( $today ) - DAY_IN_SECONDS );
			return array( $d . ' 00:00:00', $today . ' 00:00:00', 'Ayer' );
		}
		if ( 'week' === $period ) {
			return array( gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 7 * DAY_IN_SECONDS ), '9999-12-31 00:00:00', 'Últimos 7 días' );
		}
		return array( $today . ' 00:00:00', '9999-12-31 00:00:00', 'Hoy' );
	}
}

if ( ! function_exists( 'olzp_app_metric' ) ) {
	/** Lista de negocios detrás de un número (quién abrió, quién respondió, a quién le escribiste…). */
	function olzp_app_metric( $metric, $period = 'today' ) {
		global $wpdb;
		$all = olzp_app_metrics();
		if ( ! isset( $all[ $metric ] ) ) {
			return 'Lista inválida.';
		}
		list( $from, $to, $plabel ) = olzp_app_period( $period );
		$t      = olzp_table( 'prospects' );
		$ev     = olzp_table( 'events' );
		$labels = olzp_status_labels();
		$types  = $all[ $metric ][1];
		if ( ! $types ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.*, p.created_at AS at, '' AS info, 1 AS n FROM $t p WHERE p.created_at >= %s AND p.created_at < %s ORDER BY p.created_at DESC LIMIT 150", $from, $to ), ARRAY_A );
		} else {
			$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.*, x.at, x.n, ( SELECT e2.info FROM $ev e2 WHERE e2.prospect_id = p.id AND e2.type IN ($in) AND e2.created_at = x.at ORDER BY e2.id DESC LIMIT 1 ) AS info
					FROM ( SELECT prospect_id, MAX(created_at) AS at, COUNT(*) AS n FROM $ev WHERE type IN ($in) AND created_at >= %s AND created_at < %s GROUP BY prospect_id ) x
					JOIN $t p ON p.id = x.prospect_id ORDER BY x.at DESC LIMIT 150",
					array_merge( $types, $types, array( $from, $to ) )
				),
				ARRAY_A
			);
		}
		$items = array();
		foreach ( $rows as $r ) {
			$ts      = strtotime( $r['at'] );
			$when    = gmdate( 'Y-m-d', $ts ) === current_time( 'Y-m-d' ) ? gmdate( 'H:i', $ts ) : gmdate( 'd/m H:i', $ts );
			$items[] = array(
				'id'     => (int) $r['id'],
				'name'   => (string) $r['name'],
				'place'  => trim( $r['category'] . ' · ' . $r['city'], ' ·' ),
				'when'   => $when,
				'times'  => (int) $r['n'],
				'info'   => (string) $r['info'],
				'status' => isset( $labels[ $r['status'] ] ) ? $labels[ $r['status'] ] : $r['status'],
				'key'    => (string) $r['status'],
				'undo'   => 'whatsapp' === $metric,
			);
		}
		return array(
			'title'  => $all[ $metric ][0],
			'period' => $plabel,
			'count'  => count( $items ),
			'items'  => $items,
		);
	}
}

if ( ! function_exists( 'olzp_app_filters' ) ) {
	/** Filtros de la pantalla «Negocios»: clave => [etiqueta, condición SQL]. */
	function olzp_app_filters() {
		return array(
			''           => array( 'Todos', "p.status NOT IN ('baja','descartado')" ),
			'llamar'     => array( '🔥 Por llamar', '' ),
			'respondio'  => array( 'Interesados', "p.status = 'respondio'" ),
			'propuesta'  => array( 'Propuesta', "p.status = 'propuesta'" ),
			'negociando' => array( 'Negociando', "p.status = 'negociando'" ),
			'cliente'    => array( 'Clientes', "p.status = 'cliente'" ),
			'contactado' => array( 'Contactados', "p.status = 'contactado'" ),
			'sin_correo' => array( 'Sin correo', "p.status IN ('sin_contacto','correo_invalido')" ),
			'perdido'    => array( 'Perdidos', "p.status IN ('perdido','descartado')" ),
		);
	}
}

if ( ! function_exists( 'olzp_app_prospects' ) ) {
	/** Pantalla «Negocios»: buscar y filtrar por etapa. */
	function olzp_app_prospects( $search = '', $filter = '' ) {
		global $wpdb;
		$t       = olzp_table( 'prospects' );
		$filters = olzp_app_filters();
		$filter  = isset( $filters[ $filter ] ) ? $filter : '';
		$labels  = olzp_status_labels();
		$search  = trim( (string) $search );
		$where   = array();
		$args    = array();
		if ( 'llamar' === $filter ) {
			$ids     = array_map( 'intval', wp_list_pluck( function_exists( 'olzp_hot_leads' ) ? olzp_hot_leads( 14, 100 ) : array(), 'id' ) );
			$where[] = $ids ? 'p.id IN (' . implode( ',', $ids ) . ')' : '1 = 0';
		} else {
			$where[] = $filters[ $filter ][1];
		}
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(p.name LIKE %s OR p.email LIKE %s OR p.phone LIKE %s OR p.domain LIKE %s OR p.city LIKE %s OR p.category LIKE %s)';
			array_push( $args, $like, $like, $like, $like, $like, $like );
		}
		$sql  = "SELECT p.* FROM $t p WHERE " . implode( ' AND ', $where ) . ' ORDER BY p.updated_at DESC LIMIT 80';
		$rows = $wpdb->get_results( $args ? $wpdb->prepare( $sql, $args ) : $sql, ARRAY_A );
		$out  = array();
		foreach ( $rows as $p ) {
			$out[] = array(
				'id'     => (int) $p['id'],
				'name'   => (string) $p['name'],
				'place'  => trim( $p['category'] . ' · ' . $p['city'], ' ·' ),
				'status' => isset( $labels[ $p['status'] ] ) ? $labels[ $p['status'] ] : $p['status'],
				'key'    => (string) $p['status'],
				'value'  => (float) $p['deal_value'] ? olzp_money( $p['deal_value'] ) : '',
			);
		}
		$chips = array();
		foreach ( $filters as $k => $f ) {
			if ( 'llamar' === $k ) {
				$n = function_exists( 'olzp_hot_leads' ) ? count( olzp_hot_leads( 14, 100 ) ) : 0;
			} else {
				$n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t p WHERE " . $f[1] );
			}
			$chips[] = array( 'key' => $k, 'label' => $f[0], 'n' => $n );
		}
		return array(
			'items'    => $out,
			'filters'  => $chips,
			'filter'   => $filter,
			'pipeline' => olzp_money( (float) $wpdb->get_var( "SELECT COALESCE(SUM(deal_value),0) FROM $t WHERE status IN ('propuesta','negociando')" ) ),
		);
	}
}

if ( ! function_exists( 'olzp_app_prospect' ) ) {
	/**
	 * Ficha de un negocio. $op: '' | move (stage, value) | note (text).
	 * Devuelve la ficha o un texto de error.
	 */
	function olzp_app_prospect( $id, $op = '', $args = array() ) {
		global $wpdb;
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		$labels = olzp_status_labels();
		$stages = array(
			'respondio'  => 'Interesado',
			'propuesta'  => 'Propuesta',
			'negociando' => 'Negociando',
			'cliente'    => 'Cliente',
			'perdido'    => 'Perdido',
		);
		$msg = '';
		if ( 'move' === $op ) {
			$stage = isset( $args['stage'] ) ? (string) $args['stage'] : '';
			if ( ! isset( $stages[ $stage ] ) ) {
				return 'Etapa inválida.';
			}
			$value = isset( $args['value'] ) && '' !== trim( (string) $args['value'] ) ? (string) $args['value'] : null;
			olzp_sales_move( $p['id'], $stage, $value );
			olzp_event( $p['id'], 'atendido', 'Lo moviste a «' . $stages[ $stage ] . '» desde el teléfono' );
			delete_transient( 'olzp_today_count' );
			$msg = 'Movido a «' . $stages[ $stage ] . '».';
		} elseif ( 'note' === $op ) {
			$text = isset( $args['text'] ) ? trim( sanitize_textarea_field( (string) $args['text'] ) ) : '';
			if ( '' === $text ) {
				return 'Escribe la nota.';
			}
			$notes = trim( gmdate( 'd/m', strtotime( olzp_now() ) ) . ': ' . $text . "\n" . (string) $p['notes'] );
			olzp_update_prospect( $p['id'], array( 'notes' => function_exists( 'mb_substr' ) ? mb_substr( $notes, 0, 4000 ) : substr( $notes, 0, 4000 ) ) );
			olzp_event( $p['id'], 'nota', 'Nota: ' . $text );
			$msg = 'Nota guardada.';
		} elseif ( 'remind' === $op ) {
			$r = olzp_remind_set( $p['id'], isset( $args['when'] ) ? (string) $args['when'] : '', isset( $args['note'] ) ? (string) $args['note'] : '' );
			if ( true !== $r ) {
				return $r;
			}
			$msg = 'Te lo recuerdo ' . olzp_remind_label( olzp_get_prospect( $p['id'] )['remind_at'] ) . '.';
		} elseif ( 'reset_views' === $op ) {
			olzp_reset_views( $p['id'] );
			$msg = 'Vistas en cero. Tus próximas visitas ya no cuentan.';
		} elseif ( 'unremind' === $op ) {
			olzp_remind_clear( $p['id'] );
			$msg = 'Recordatorio quitado.';
		} elseif ( '' !== $op ) {
			return 'Acción inválida.';
		}
		$p    = olzp_get_prospect( $p['id'] );
		$kind = in_array( $p['status'], array( 'propuesta', 'negociando' ), true ) ? 'seguimiento' : ( in_array( $p['status'], array( 'respondio', 'cliente' ), true ) ? 'respondio' : 'llamar' );
		$it   = olzp_today_item( $p, $kind, '' );
		$ev   = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT type, info, created_at FROM ' . olzp_table( 'events' ) . ' WHERE prospect_id = %d ORDER BY id DESC LIMIT 40', $p['id'] ), ARRAY_A ) as $e ) {
			$ts   = strtotime( $e['created_at'] );
			$ev[] = array(
				'icon' => function_exists( 'olzp_event_icon' ) ? olzp_event_icon( $e['type'] ) : '•',
				'text' => (string) $e['info'],
				'when' => gmdate( 'd/m H:i', $ts ),
			);
		}
		$mails = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT subject, status, sent_at, send_after, open_count FROM ' . olzp_table( 'queue' ) . ' WHERE prospect_id = %d ORDER BY id DESC LIMIT 10', $p['id'] ), ARRAY_A ) as $m ) {
			$mails[] = array(
				'subject' => (string) $m['subject'],
				'status'  => 'enviado' === $m['status'] ? ( (int) $m['open_count'] ? 'Abierto ' . (int) $m['open_count'] . ( 1 === (int) $m['open_count'] ? ' vez' : ' veces' ) : 'Enviado, sin abrir' ) : ucfirst( (string) $m['status'] ),
				'when'    => $m['sent_at'] ? gmdate( 'd/m H:i', strtotime( $m['sent_at'] ) ) : ( $m['send_after'] ? 'Sale ' . gmdate( 'd/m H:i', strtotime( $m['send_after'] ) ) : '' ),
			);
		}
		$d = function_exists( 'olzp_proposal' ) ? olzp_proposal( $p ) : null;
		return array(
			'msg'      => $msg,
			'id'       => (int) $p['id'],
			'name'     => (string) $p['name'],
			'place'    => trim( $p['category'] . ' · ' . $p['city'], ' ·' ),
			'address'  => (string) $p['address'],
			'status'   => isset( $labels[ $p['status'] ] ) ? $labels[ $p['status'] ] : $p['status'],
			'key'      => (string) $p['status'],
			'phone'    => (string) $p['phone'],
			'email'    => (string) $p['email'],
			'website'  => (string) $p['website'],
			'rating'   => null !== $p['rating'] && (float) $p['rating'] > 0 ? number_format( (float) $p['rating'], 1, ',', '' ) . ' ★ (' . (int) $p['reviews'] . ')' : '',
			'value'    => (float) $p['deal_value'] ? olzp_money( $p['deal_value'] ) : '',
			'notes'    => (string) $p['notes'],
			'wa'       => $it['wa'],
			'tel'      => $it['tel'],
			'mailto'   => $it['mailto'],
			'audit'    => $it['audit'],
			'views'    => (int) $p['audit_views'],
			'proposal' => $d ? array( 'url' => olzp_owner_url( olzp_proposal_url( $p ) ), 'package' => $d['package'], 'price' => olzp_money( $d['price'] ), 'views' => (int) $p['proposal_views'], 'accepted' => ! empty( $d['accepted'] ) ) : null,
			'propose'  => ! in_array( $p['status'], array( 'cliente', 'baja' ), true ),
			'stages'   => array_map(
				function ( $k, $l ) use ( $p ) {
					return array( 'key' => $k, 'label' => $l, 'on' => $k === $p['status'] );
				},
				array_keys( $stages ),
				$stages
			),
			'mails'    => $mails,
			'thread'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . olzp_table( 'messages' ) . " WHERE prospect_id = %d AND dir = 'in'", $p['id'] ) ),
			'call'     => ! empty( $p['call_at'] ) && $p['call_at'] >= gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - HOUR_IN_SECONDS ) && function_exists( 'olzp_book_day_label' ) ? array( 'when' => ucfirst( olzp_book_day_label( strtotime( $p['call_at'] ), true ) ), 'note' => (string) $p['call_note'], 'gcal' => olzp_book_gcal( $p, $p['call_at'] ) ) : null,
			'book'     => function_exists( 'olzp_book_url' ) && olzp_setting( 'book_enabled' ) ? olzp_book_url( $p ) : '',
			'remind'   => ! empty( $p['remind_at'] ) ? array( 'when' => olzp_remind_label( $p['remind_at'] ), 'note' => (string) $p['remind_note'], 'due' => $p['remind_at'] <= olzp_now() ) : null,
			'events'   => $ev,
			'packages' => function_exists( 'olzp_packages' ) ? olzp_packages() : array(),
		);
	}
}

add_action(
	'rest_api_init',
	function () {
		$routes = array(
			'summary'   => function () {
				return olzp_app_summary();
			},
			'mail'      => function ( $b ) {
				return olzp_app_mail( isset( $b['op'] ) ? (string) $b['op'] : '' );
			},
			'prospects' => function ( $b ) {
				return olzp_app_prospects( isset( $b['q'] ) ? (string) $b['q'] : '', isset( $b['filter'] ) ? (string) $b['filter'] : '' );
			},
			'metric'    => function ( $b ) {
				return olzp_app_metric( isset( $b['metric'] ) ? (string) $b['metric'] : '', isset( $b['period'] ) ? (string) $b['period'] : 'today' );
			},
			'prospect'  => function ( $b ) {
				return olzp_app_prospect( isset( $b['id'] ) ? (int) $b['id'] : 0, isset( $b['op'] ) ? (string) $b['op'] : '', $b );
			},
		);
		foreach ( $routes as $path => $fn ) {
			register_rest_route(
				'olzp/v1',
				'/mobile/' . $path,
				array(
					'methods'             => 'POST',
					'permission_callback' => 'olzp_mobile_permission',
					'callback'            => function ( $request ) use ( $fn ) {
						$r = $fn( (array) $request->get_json_params() );
						return is_array( $r ) ? rest_ensure_response( $r ) : new WP_Error( 'olzp_app', (string) $r, array( 'status' => 400 ) );
					},
				)
			);
		}
	}
);

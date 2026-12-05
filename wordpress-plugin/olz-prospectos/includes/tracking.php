<?php
/**
 * Seguimiento de correos enviados: filtros, resumen e historial de cada prospecto.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_tracking_states' ) ) {
	function olzp_tracking_states() {
		return array(
			'abierto'    => 'Abrieron el correo',
			'no_abierto' => 'No lo han abierto',
			'vio'        => 'Vieron su diagnóstico',
			'respondio'  => 'Respondieron',
			'cliente'    => 'Clientes',
			'rebote'     => 'Rebotaron',
			'baja'       => 'Pidieron no contactar',
		);
	}
}

if ( ! function_exists( 'olzp_tracking_filters' ) ) {
	function olzp_tracking_filters( $src = null ) {
		$src = null === $src ? $_GET : $src; // phpcs:ignore
		$get = function ( $k ) use ( $src ) {
			return isset( $src[ $k ] ) ? sanitize_text_field( wp_unslash( (string) $src[ $k ] ) ) : '';
		};
		$f = array(
			's'        => $get( 's' ),
			'niche'    => sanitize_key( $get( 'niche' ) ),
			'campaign' => (int) $get( 'campaign' ),
			'city'     => $get( 'city' ),
			'estado'   => sanitize_key( $get( 'estado' ) ),
			'paso'     => (int) $get( 'paso' ),
			'desde'    => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'desde' ) ) ? $get( 'desde' ) : '',
			'hasta'    => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'hasta' ) ) ? $get( 'hasta' ) : '',
		);
		if ( ! isset( olzp_tracking_states()[ $f['estado'] ] ) ) {
			$f['estado'] = '';
		}
		return $f;
	}
}

if ( ! function_exists( 'olzp_tracking_where' ) ) {
	/**
	 * Condiciones SQL (ya preparadas) para q = cola, p = prospecto, c = campaña.
	 */
	function olzp_tracking_where( $f ) {
		global $wpdb;
		$w = array( "q.status = 'enviado'" );
		$a = array();
		if ( '' !== $f['s'] ) {
			$like = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$w[]  = '(p.name LIKE %s OR p.email LIKE %s OR q.subject LIKE %s OR p.domain LIKE %s)';
			array_push( $a, $like, $like, $like, $like );
		}
		if ( '' !== $f['niche'] ) {
			$w[] = 'c.niche = %s';
			$a[] = $f['niche'];
		}
		if ( $f['campaign'] ) {
			$w[] = 'p.campaign_id = %d';
			$a[] = $f['campaign'];
		}
		if ( '' !== $f['city'] ) {
			$w[] = 'p.city = %s';
			$a[] = $f['city'];
		}
		if ( $f['paso'] ) {
			$w[] = 'q.step = %d';
			$a[] = $f['paso'];
		}
		if ( $f['desde'] ) {
			$w[] = 'q.sent_at >= %s';
			$a[] = $f['desde'] . ' 00:00:00';
		}
		if ( $f['hasta'] ) {
			$w[] = 'q.sent_at <= %s';
			$a[] = $f['hasta'] . ' 23:59:59';
		}
		$map = array(
			'abierto'    => 'q.opened_at IS NOT NULL',
			'no_abierto' => 'q.opened_at IS NULL',
			'vio'        => 'p.audit_views > 0',
			'respondio'  => "p.status IN ('respondio','cliente')",
			'cliente'    => "p.status = 'cliente'",
			'rebote'     => "p.status = 'rebote'",
			'baja'       => "p.status = 'baja'",
		);
		if ( isset( $map[ $f['estado'] ] ) ) {
			$w[] = $map[ $f['estado'] ];
		}
		$sql = implode( ' AND ', $w );
		return $a ? $wpdb->prepare( $sql, $a ) : $sql;
	}
}

if ( ! function_exists( 'olzp_tracking_from' ) ) {
	function olzp_tracking_from() {
		return olzp_table( 'queue' ) . ' q INNER JOIN ' . olzp_table( 'prospects' ) . ' p ON p.id = q.prospect_id LEFT JOIN ' . olzp_table( 'campaigns' ) . ' c ON c.id = p.campaign_id';
	}
}

if ( ! function_exists( 'olzp_tracking_rows' ) ) {
	function olzp_tracking_rows( $f, $page = 1, $per = 50 ) {
		global $wpdb;
		$where = olzp_tracking_where( $f );
		$from  = olzp_tracking_from();
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $from WHERE $where" );
		$rows  = $wpdb->get_results(
			"SELECT q.id, q.step, q.subject, q.body, q.sent_at, q.opened_at, q.open_count, q.last_open_at,
				p.id AS pid, p.name, p.email, p.phone, p.category, p.city, p.status AS pstatus, p.audit_views, p.audit_viewed_at, p.audit_slug, p.audit_at, p.issues, p.reviews, p.token, p.website, p.domain,
				c.name AS cname, c.niche
			FROM $from WHERE $where ORDER BY q.sent_at DESC, q.id DESC LIMIT " . (int) $per . ' OFFSET ' . (int) ( max( 1, $page ) - 1 ) * (int) $per,
			ARRAY_A
		);
		return array( $rows, $total );
	}
}

if ( ! function_exists( 'olzp_tracking_kpis' ) ) {
	function olzp_tracking_kpis( $f ) {
		global $wpdb;
		$where = olzp_tracking_where( $f );
		$from  = olzp_tracking_from();
		$r     = $wpdb->get_row(
			"SELECT COUNT(*) AS enviados,
				SUM(CASE WHEN q.opened_at IS NOT NULL THEN 1 ELSE 0 END) AS abiertos,
				COUNT(DISTINCT p.id) AS negocios,
				COUNT(DISTINCT CASE WHEN p.audit_views > 0 THEN p.id END) AS vieron,
				COUNT(DISTINCT CASE WHEN p.status IN ('respondio','cliente') THEN p.id END) AS respondieron,
				COUNT(DISTINCT CASE WHEN p.status = 'cliente' THEN p.id END) AS clientes,
				COUNT(DISTINCT CASE WHEN p.status = 'rebote' THEN p.id END) AS rebotes,
				COUNT(DISTINCT CASE WHEN p.status = 'baja' THEN p.id END) AS bajas
			FROM $from WHERE $where",
			ARRAY_A
		);
		$r = array_map( 'intval', is_array( $r ) ? $r : array() );
		$r = array_merge( array( 'enviados' => 0, 'abiertos' => 0, 'negocios' => 0, 'vieron' => 0, 'respondieron' => 0, 'clientes' => 0, 'rebotes' => 0, 'bajas' => 0 ), $r );
		$pct = function ( $a, $b ) {
			return $b ? (int) round( 100 * $a / $b ) : 0;
		};
		$r['pct_abiertos']     = $pct( $r['abiertos'], $r['enviados'] );
		$r['pct_vieron']       = $pct( $r['vieron'], $r['negocios'] );
		$r['pct_respondieron'] = $pct( $r['respondieron'], $r['negocios'] );
		return $r;
	}
}

if ( ! function_exists( 'olzp_when' ) ) {
	/**
	 * Fecha y hora cortas en español: «3 dic, 10:42».
	 */
	function olzp_when( $mysql ) {
		if ( ! $mysql ) {
			return '';
		}
		$ts    = strtotime( $mysql );
		$meses = array( 1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic' );
		$hoy   = substr( olzp_now(), 0, 10 );
		$dia   = gmdate( 'Y-m-d', $ts );
		if ( $dia === $hoy ) {
			return 'hoy, ' . gmdate( 'H:i', $ts );
		}
		if ( gmdate( 'Y-m-d', strtotime( $hoy ) - DAY_IN_SECONDS ) === $dia ) {
			return 'ayer, ' . gmdate( 'H:i', $ts );
		}
		return (int) gmdate( 'j', $ts ) . ' ' . $meses[ (int) gmdate( 'n', $ts ) ] . ', ' . gmdate( 'H:i', $ts );
	}
}

if ( ! function_exists( 'olzp_prospect_timeline' ) ) {
	/**
	 * Historial del prospecto (lo más nuevo primero).
	 */
	function olzp_prospect_timeline( $pid ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'events' ) . ' WHERE prospect_id = %d ORDER BY created_at DESC, id DESC LIMIT 200', $pid ), ARRAY_A );
	}
}

if ( ! function_exists( 'olzp_event_icon' ) ) {
	function olzp_event_icon( $type ) {
		$icons = array(
			'encontrado'      => '🔎',
			'revisado'        => '🩺',
			'enviado'         => '✉️',
			'abierto'         => '📬',
			'diagnostico'     => '👀',
			'respondio'       => '💬',
			'cliente'         => '🏆',
			'baja'            => '🚫',
			'rebote'          => '↩️',
			'descartado'      => '🗑️',
			'autorespuesta'   => '🤖',
			'caliente'        => '🔥',
			'whatsapp'        => '🟢',
			'whatsapp_no'     => '📵',
			'whatsapp_saltado' => '⏭️',
			'correo_invalido' => '⚠️',
			'nota'            => '📝',
			'formulario'      => '📩',
			'propuesta'       => '📄',
			'propuesta_vista' => '👀',
			'acepto'          => '🎉',
			'atendido'        => '✅',
			'respuesta'       => '💬',
			'pospuesto'       => '⏰',
			'seguimiento'     => '🔁',
			'recordatorio'    => '⏰',
			'correo_adivinado' => '🔎',
			'adivinado_rebote' => '↩️',
		);
		return isset( $icons[ $type ] ) ? $icons[ $type ] : '•';
	}
}

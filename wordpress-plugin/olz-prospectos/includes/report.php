<?php
/**
 * Informe semanal (qué trajo respuestas y ventas) y búsqueda que se ajusta sola.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_campaign_scores' ) ) {
	/**
	 * Cómo responde cada campaña (últimos 60 días): id => [contactados, respondieron, tasa %].
	 * Cuenta como respuesta: respondió, escribió en el diagnóstico, agendó, propuesta o cliente.
	 */
	function olzp_campaign_scores( $days = 60 ) {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$since = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - (int) $days * DAY_IN_SECONDS );
		$out   = array();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT campaign_id, COUNT(*) AS n,
					SUM(CASE WHEN replied_at IS NOT NULL OR status IN ('respondio','propuesta','negociando','cliente') THEN 1 ELSE 0 END) AS r
				FROM $t WHERE campaign_id > 0 AND contacted_at IS NOT NULL AND contacted_at >= %s GROUP BY campaign_id",
				$since
			),
			ARRAY_A
		);
		foreach ( $rows as $r ) {
			$out[ (int) $r['campaign_id'] ] = array( (int) $r['n'], (int) $r['r'], $r['n'] ? (int) round( 100 * $r['r'] / $r['n'] ) : 0 );
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_campaign_email_yield' ) ) {
	/** Por campaña: [negocios encontrados, cuántos con correo, % con correo] (últimos N días). */
	function olzp_campaign_email_yield( $days = 60 ) {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$since = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - (int) $days * DAY_IN_SECONDS );
		$out   = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT campaign_id, COUNT(*) AS n, SUM(CASE WHEN email <> '' THEN 1 ELSE 0 END) AS e FROM $t WHERE campaign_id > 0 AND created_at >= %s GROUP BY campaign_id", $since ), ARRAY_A ) as $r ) {
			$out[ (int) $r['campaign_id'] ] = array( (int) $r['n'], (int) $r['e'], $r['n'] ? (int) round( 100 * $r['e'] / $r['n'] ) : 0 );
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_focus_order' ) ) {
	/**
	 * Ordena las campañas para el teléfono: primero las que más responden; las nuevas (sin datos) en medio;
	 * al final las que ya tienen 40+ contactados y nadie respondió.
	 */
	function olzp_focus_order( $rows ) {
		if ( ! olzp_setting( 'auto_focus' ) || count( $rows ) < 2 ) {
			return $rows;
		}
		$sc  = olzp_campaign_scores();
		$ey  = olzp_campaign_email_yield();
		$val = function ( $c ) use ( $sc, $ey ) {
			$id = (int) $c['id'];
			if ( ! isset( $sc[ $id ] ) || $sc[ $id ][0] < 15 ) {
				// Aún sin respuestas que medir: manda cuántos negocios traen correo (sin correo no hay a quién escribir).
				if ( isset( $ey[ $id ] ) && $ey[ $id ][0] >= 40 ) {
					if ( $ey[ $id ][0] >= 80 && $ey[ $id ][2] < 3 ) {
						return -0.5;
					}
					return 0.03 + min( 0.05, $ey[ $id ][2] / 400 );
				}
				return 0.05; // Sin datos suficientes: le damos una oportunidad.
			}
			if ( $sc[ $id ][0] >= 40 && 0 === $sc[ $id ][1] ) {
				return -1.0;
			}
			return ( $sc[ $id ][1] + 1 ) / ( $sc[ $id ][0] + 10 );
		};
		$i = 0;
		foreach ( $rows as &$c ) {
			$c['_focus'] = $val( $c );
			$c['_pos']   = $i++;
		}
		unset( $c );
		usort(
			$rows,
			function ( $a, $b ) {
				if ( $a['_focus'] === $b['_focus'] ) {
					return $a['_pos'] - $b['_pos'];
				}
				return $a['_focus'] < $b['_focus'] ? 1 : -1;
			}
		);
		return $rows;
	}
}

if ( ! function_exists( 'olzp_weekly_report' ) ) {
	/** Informe de los últimos 7 días, con qué funciona (60 días) y una recomendación. */
	function olzp_weekly_report() {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$ev    = olzp_table( 'events' );
		$since = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 7 * DAY_IN_SECONDS );
		$c     = function ( $types, $distinct = true ) use ( $wpdb, $ev, $since ) {
			$types = (array) $types;
			$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(' . ( $distinct ? 'DISTINCT prospect_id' : '*' ) . ") FROM $ev WHERE type IN ($in) AND created_at >= %s", array_merge( $types, array( $since ) ) ) );
		};
		$totals = array(
			'encontrados' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE created_at >= %s", $since ) ),
			'enviados'    => $c( 'enviado', false ),
			'abiertos'    => $c( 'abierto' ),
			'whatsapp'    => $c( 'whatsapp' ),
			'respuestas'  => $c( array( 'respondio', 'formulario' ) ),
			'llamadas'    => $c( 'agenda' ),
			'propuestas'  => $c( 'propuesta' ),
			'aceptadas'   => $c( 'acepto' ),
			'clientes'    => $c( 'cliente' ),
		);
		$won = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(p.deal_value),0) FROM $t p WHERE p.status = 'cliente' AND EXISTS ( SELECT 1 FROM $ev e WHERE e.prospect_id = p.id AND e.type = 'cliente' AND e.created_at >= %s )", $since ) );

		$scores = olzp_campaign_scores();
		$camps  = array();
		foreach ( $wpdb->get_results( 'SELECT id, name FROM ' . olzp_table( 'campaigns' ), ARRAY_A ) as $cp ) {
			if ( isset( $scores[ (int) $cp['id'] ] ) && $scores[ (int) $cp['id'] ][0] >= 10 ) {
				list( $n, $r, $rate ) = $scores[ (int) $cp['id'] ];
				$camps[]              = array( 'name' => (string) $cp['name'], 'sent' => $n, 'replies' => $r, 'rate' => $rate );
			}
		}
		usort(
			$camps,
			function ( $a, $b ) {
				return $b['rate'] === $a['rate'] ? $b['sent'] - $a['sent'] : $b['rate'] - $a['rate'];
			}
		);
		$best = function_exists( 'olzp_app_summary' ) ? olzp_app_summary()['best'] : array();

		$ab = array();
		foreach ( array( 'sin_web' => 'Sin web', 'problemas' => 'Con problemas', 'caida' => 'Web caída' ) as $k => $l ) {
			if ( function_exists( 'olzp_ab_stats_type' ) ) {
				$st = olzp_ab_stats_type( $k );
				if ( $st['a']['sent'] + $st['b']['sent'] >= 20 ) {
					$ab[] = array( 'label' => $l, 'a' => $st['a']['rate'], 'b' => $st['b']['rate'], 'sent' => $st['a']['sent'] + $st['b']['sent'] );
				}
			}
		}

		$tips = array();
		if ( $camps ) {
			$top = $camps[0];
			if ( $top['replies'] > 0 ) {
				$tips[] = 'Lo que más responde: «' . $top['name'] . '» (' . $top['rate'] . ' %). Crea más campañas parecidas (mismo rubro en otras ciudades).';
			}
			foreach ( $camps as $cp ) {
				if ( $cp['sent'] >= 40 && 0 === $cp['replies'] ) {
					$tips[] = '«' . $cp['name'] . '»: ' . $cp['sent'] . ' contactados y nadie respondió. El teléfono la deja de último; considera pausarla.';
				}
			}
		}
		$ey    = olzp_campaign_email_yield( 30 );
		$names = array();
		foreach ( $wpdb->get_results( 'SELECT id, name FROM ' . olzp_table( 'campaigns' ), ARRAY_A ) as $cp ) {
			$names[ (int) $cp['id'] ] = (string) $cp['name'];
		}
		$good = array();
		foreach ( $ey as $cid => $y ) {
			if ( ! isset( $names[ $cid ] ) || $y[0] < 80 ) {
				continue;
			}
			if ( $y[2] < 3 ) {
				$tips[] = '«' . $names[ $cid ] . '»: de ' . $y[0] . ' negocios solo ' . $y[1] . ' tienen correo (' . $y[2] . ' %). El teléfono la deja para después; sirve más para WhatsApp.';
			} elseif ( $y[2] >= 15 ) {
				$good[] = '«' . $names[ $cid ] . '» (' . $y[2] . ' %)';
			}
		}
		if ( $good ) {
			$tips[] = 'Los nichos que más correos dan: ' . implode( ', ', array_slice( $good, 0, 3 ) ) . '. Repítelos en otras ciudades.';
		}
		if ( $totals['enviados'] >= 50 && $totals['abiertos'] < $totals['enviados'] * 0.15 ) {
			$tips[] = 'Pocos abren los correos (' . (int) round( 100 * $totals['abiertos'] / max( 1, $totals['enviados'] ) ) . ' %): puede que estén llegando a spam. Revisa los buzones y el dominio en Ajustes → Envío.';
		}
		if ( $totals['respuestas'] > 0 && 0 === $totals['propuestas'] ) {
			$tips[] = 'Tuviste ' . $totals['respuestas'] . ' respuestas y ninguna propuesta: usa «Crear propuesta» en «Contactar hoy» el mismo día que te responden.';
		}
		foreach ( $ab as $x ) {
			if ( abs( $x['a'] - $x['b'] ) >= 8 ) {
				$tips[] = $x['label'] . ': el asunto ' . ( $x['a'] > $x['b'] ? 'A' : 'B' ) . ' se abre más (' . max( $x['a'], $x['b'] ) . ' % contra ' . min( $x['a'], $x['b'] ) . ' %). Ya se usa más ese.';
			}
		}
		if ( ! $tips ) {
			$tips[] = 'Todavía hay pocos datos. En 2–3 semanas verás aquí qué nichos y ciudades responden más.';
		}

		return array(
			'from'      => gmdate( 'd/m', strtotime( $since ) ),
			'to'        => gmdate( 'd/m', strtotime( olzp_now() ) ),
			'totals'    => $totals,
			'won'       => olzp_money( $won ),
			'campaigns' => array_slice( $camps, 0, 8 ),
			'best'      => $best,
			'ab'        => $ab,
			'tips'      => $tips,
		);
	}
}

if ( ! function_exists( 'olzp_report_text' ) ) {
	function olzp_report_text( $r ) {
		$t     = $r['totals'];
		$lines = array(
			'Semana del ' . $r['from'] . ' al ' . $r['to'],
			'',
			'Correos enviados: ' . $t['enviados'] . ' · los abrieron: ' . $t['abiertos'],
			'WhatsApp enviados: ' . $t['whatsapp'],
			'Respuestas: ' . $t['respuestas'] . ' · llamadas agendadas: ' . $t['llamadas'],
			'Propuestas: ' . $t['propuestas'] . ' · aceptadas: ' . $t['aceptadas'] . ' · clientes nuevos: ' . $t['clientes'] . ' (' . $r['won'] . ')',
			'Negocios nuevos encontrados: ' . $t['encontrados'],
		);
		if ( $r['campaigns'] ) {
			$lines[] = '';
			$lines[] = 'Campañas (últimos 60 días):';
			foreach ( $r['campaigns'] as $c ) {
				$lines[] = '• ' . $c['name'] . ': ' . $c['rate'] . ' % (' . $c['replies'] . ' de ' . $c['sent'] . ')';
			}
		}
		$lines[] = '';
		$lines[] = 'Qué hacer:';
		foreach ( $r['tips'] as $tip ) {
			$lines[] = '→ ' . $tip;
		}
		return $lines;
	}
}

if ( ! function_exists( 'olzp_report_latest' ) ) {
	function olzp_report_latest() {
		$r = get_option( 'olzp_weekly_last' );
		return is_array( $r ) ? $r : null;
	}
}

if ( ! function_exists( 'olzp_weekly_send' ) ) {
	/** Los lunes, a la hora del resumen: guarda el informe, lo manda a tu correo y avisa al teléfono (una vez por semana). */
	function olzp_weekly_send( $force = false ) {
		$s    = olzp_get_settings();
		$week = current_time( 'o-W' );
		if ( ! $force && ( empty( $s['weekly_report'] ) || 1 !== (int) current_time( 'N' ) || (int) current_time( 'G' ) < (int) $s['summary_hour'] || get_option( 'olzp_weekly_sent' ) === $week ) ) {
			return false;
		}
		update_option( 'olzp_weekly_sent', $week, false );
		$r       = olzp_weekly_report();
		$r['at'] = olzp_now();
		update_option( 'olzp_weekly_last', $r, false );
		$title = '📊 Informe semanal · ' . olzp_brand( 'product' );
		$lines = olzp_report_text( $r );
		$ok    = olzp_notify( 'test', $title, $lines, admin_url( 'admin.php?page=olzp' ) );
		if ( ! $ok && ! is_email( $s['notify_email'] ) ) {
			$to = is_email( $s['reply_to'] ) ? $s['reply_to'] : get_option( 'admin_email' );
			wp_mail( $to, '[' . olzp_brand( 'product' ) . '] ' . $title, implode( "\n", $lines ) );
		}
		if ( function_exists( 'olzp_phone_notice' ) ) {
			olzp_phone_notice( '📊 Tu informe semanal', $r['totals']['respuestas'] . ' respuestas · ' . $r['totals']['propuestas'] . ' propuestas · ' . $r['totals']['clientes'] . ' clientes. Toca para ver qué funciona.', 'report' );
		}
		return true;
	}
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'olzp/v1',
			'/mobile/report',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => function () {
					$r = olzp_weekly_report(); // Siempre al día: los últimos 7 días hasta ahora.
					$r['text'] = olzp_report_text( $r );
					return rest_ensure_response( $r );
				},
			)
		);
	}
);

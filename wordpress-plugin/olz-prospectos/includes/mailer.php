<?php
/**
 * Redacción, cola, envío, seguimientos, bajas, aperturas y respuestas (IMAP).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_unsub_url' ) ) {
	function olzp_unsub_url( $p ) {
		return add_query_arg( array( 'olzp_baja' => $p['token'] ), home_url( '/' ) );
	}
}

if ( ! function_exists( 'olzp_message_vars' ) ) {
	function olzp_message_vars( $p, $extra = array() ) {
		$issues = olzp_decode_issues( $p['issues'] );
		$lines  = array();
		foreach ( $issues as $i ) {
			if ( in_array( $i['code'], array( 'sin_web', 'solo_redes' ), true ) ) {
				continue;
			}
			$lines[] = '• ' . olzp_issue_text( $i );
		}
		$lines = array_slice( $lines, 0, 6 );
		$s     = olzp_get_settings();
		$type  = olzp_message_type( $issues );
		if ( 'sin_web' === $type ) {
			$resumen = 'Vi que su negocio no tiene página web propia.';
		} elseif ( $lines ) {
			$resumen = 'Revisé su web y encontré: ' . ltrim( $lines[0], '• ' ) . '.';
		} else {
			$resumen = '';
		}
		$offer = function_exists( 'olzp_brand_offer' ) ? olzp_brand_offer( $p ) : array( 'name' => '', 'url' => '', 'subject' => '', 'que' => '', 'line' => '' );
		return array_merge(
			array(
				'producto'      => $offer['name'],
				'enlace'        => $offer['url'],
				'beneficio'     => $offer['line'],
				'asunto_oferta' => $offer['subject'],
				'que_recibe'    => $offer['que'],
				'nombre'        => $p['name'],
				'ciudad'        => $p['city'] ? $p['city'] : 'su ciudad',
				'rubro'         => $p['category'],
				'web'           => $p['domain'] ? $p['domain'] : $p['website'],
				'resenas'       => (int) $p['reviews'],
				'problemas'     => implode( "\n", $lines ),
				'num_problemas' => count( $lines ),
				'resumen_wa'    => $resumen,
				'firma'         => ! empty( $s['sig_card'] ) ? '' : $s['firma'],
				'remitente'     => trim( (string) $s['sig_name'] ) ? trim( (string) $s['sig_name'] ) : trim( strtok( (string) $s['firma'], "\n" ) ),
				'rubro_lc'      => $p['category'] ? ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $p['category'] ) : strtolower( $p['category'] ) ) : 'negocios',
				'con_resenas'   => (int) $p['reviews'] > 0 ? ' (con ' . ( isset( $p['rating'] ) && (float) $p['rating'] >= 4 ? str_replace( '.', ',', rtrim( rtrim( number_format( (float) $p['rating'], 1, '.', '' ), '0' ), '.' ) ) . ' estrellas y ' : '' ) . (int) $p['reviews'] . ' reseñas)' : '',
				'parrafo_rubro' => olzp_sector_line( $p, $type ),
				'baja'          => olzp_unsub_url( $p ),
				'auditoria'     => ! empty( $p['id'] ) || ! empty( $p['audit_slug'] ) ? olzp_audit_url( $p ) : home_url( '/' ),
				'agendar'       => function_exists( 'olzp_book_url' ) && ( ! empty( $p['id'] ) || ! empty( $p['audit_slug'] ) ) ? olzp_book_url( $p ) : '',
			),
			$extra
		);
	}
}

if ( ! function_exists( 'olzp_compose' ) ) {
	/**
	 * Asunto y cuerpo para el paso 1, 2 o 3. Devuelve [subject, body] o null.
	 */
	function olzp_compose( $p, $step = 1, $first_subject = '' ) {
		$s = olzp_get_settings();
		if ( function_exists( 'olzp_brand_offer' ) && 'none' === olzp_brand_offer( $p )['key'] ) {
			return null; // Esta marca no tiene nada que ofrecerle a este rubro.
		}
		if ( 1 === (int) $step ) {
			$type = olzp_message_type( olzp_decode_issues( $p['issues'] ) );
			if ( '' === $type ) {
				return null;
			}
			$st = $s[ $type . '_subject' ];
			$bt = $s[ $type . '_body' ];
		} else {
			$k  = 2 === (int) $step ? 'seg1' : 'seg2';
			$st = $s[ $k . '_subject' ];
			$bt = $s[ $k . '_body' ];
		}
		$variant = '';
		if ( 1 === (int) $step && ! empty( $s[ $type . '_subject_b' ] ) && '' !== trim( (string) $s[ $type . '_subject_b' ] ) ) {
			$v = olzp_ab_pick( $type );
			if ( 'b' === $v ) {
				$st = $s[ $type . '_subject_b' ];
			}
			$variant = $type . ':' . $v;
		}
		$vars = olzp_message_vars( $p, array( 'asunto' => $first_subject ) );
		$body = trim( olzp_render_template( $bt, $vars ) );
		$body = preg_replace( '/[ \t]+\n/', "\n", preg_replace( "/\n{3,}/", "\n\n", $body ) );
		return array(
			trim( olzp_render_template( $st, $vars ) ),
			$body,
			$variant,
		);
	}
}

if ( ! function_exists( 'olzp_sector_line' ) ) {
	/**
	 * Un párrafo pensado para el rubro del negocio ({parrafo_rubro}).
	 */
	function olzp_sector_line( $p, $type = '' ) {
		$sector = '';
		if ( function_exists( 'olzp_sector_palette' ) ) {
			$niche = olzp_sector_palette( $p )['niche'];
			$all   = olzp_niches();
			$sector = isset( $all[ $niche ] ) ? $all[ $niche ][0] : '';
		}
		$lines = array(
			'Salud'               => 'En salud, los pacientes comparan antes de elegir: una web con sus servicios, horarios y un botón para pedir cita por WhatsApp genera confianza y llena la agenda.',
			'Comida'              => 'En comida, casi todos deciden desde el celular: ver el menú, las fotos y la ubicación, y pedir por WhatsApp en un toque, marca la diferencia.',
			'Belleza y bienestar' => 'En belleza, los clientes eligen por las fotos y por lo fácil que es reservar: una web con su trabajo y reservas por WhatsApp trae citas nuevas cada semana.',
			'Servicios'           => 'Quien necesita un servicio lo busca en Google y llama al primero que le inspira confianza: una web clara con sus servicios y su WhatsApp hace que ese primero sea usted.',
			'Profesionales'       => 'En servicios profesionales, la primera impresión es su web: ahí el cliente decide si le escribe o sigue buscando.',
			'Turismo y educación' => 'Viajeros y familias comparan opciones en internet antes de decidir: fotos, precios claros y una forma fácil de reservar o inscribirse son clave.',
			'Comercio'            => 'Hoy los clientes revisan productos y precios en internet antes de ir a la tienda o escribir: una web con su catálogo vende incluso cuando está cerrado.',
		);
		if ( isset( $lines[ $sector ] ) ) {
			return $lines[ $sector ];
		}
		return 'sin_web' === $type ? 'Hoy casi todos buscan en el celular antes de llamar o visitar un negocio. Sin una web, esa búsqueda termina muchas veces en la competencia.' : '';
	}
}

if ( ! function_exists( 'olzp_ab_pick' ) ) {
	/**
	 * Qué asunto usar: se alternan hasta tener 30 envíos de cada uno; después el que más se abre
	 * sale 8 de cada 10 veces (el otro sigue probándose).
	 */
	function olzp_ab_pick( $type ) {
		$st = olzp_ab_stats_type( $type );
		if ( $st['a']['sent'] < 30 || $st['b']['sent'] < 30 ) {
			return $st['a']['sent'] <= $st['b']['sent'] ? 'a' : 'b';
		}
		$best = $st['b']['rate'] > $st['a']['rate'] ? 'b' : 'a';
		return wp_rand( 1, 10 ) <= 8 ? $best : ( 'a' === $best ? 'b' : 'a' );
	}
}

if ( ! function_exists( 'olzp_ab_stats_type' ) ) {
	function olzp_ab_stats_type( $type ) {
		global $wpdb;
		$q     = olzp_table( 'queue' );
		$since = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 60 * DAY_IN_SECONDS );
		$out   = array( 'a' => array( 'sent' => 0, 'opened' => 0, 'rate' => 0 ), 'b' => array( 'sent' => 0, 'opened' => 0, 'rate' => 0 ) );
		foreach ( array( 'a', 'b' ) as $v ) {
			$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS sent, SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) AS opened FROM $q WHERE step = 1 AND variant = %s AND sent_at IS NOT NULL AND created_at >= %s", $type . ':' . $v, $since ), ARRAY_A );
			$out[ $v ]['sent']   = (int) $r['sent'];
			$out[ $v ]['opened'] = (int) $r['opened'];
			$out[ $v ]['rate']   = $r['sent'] ? (int) round( 100 * $r['opened'] / $r['sent'] ) : 0;
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_campaign_allows' ) ) {
	function olzp_campaign_allows( $p ) {
		if ( empty( $p['campaign_id'] ) ) {
			return true;
		}
		$c = olzp_get_campaign( $p['campaign_id'] );
		if ( ! $c ) {
			return true;
		}
		if ( (int) $p['reviews'] < (int) $c['min_reviews'] ) {
			return false;
		}
		$type = olzp_message_type( olzp_decode_issues( $p['issues'] ) );
		if ( 'sin_web' === $c['target'] && 'sin_web' !== $type ) {
			return false;
		}
		if ( 'con_problemas' === $c['target'] && ! in_array( $type, array( 'problemas', 'caida' ), true ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_already_emailed' ) ) {
	/**
	 * ¿Ya le escribimos a este negocio, aunque haya vuelto a salir en otra búsqueda como otro registro?
	 * Mira los correos enviados o en cola: mismo correo, mismo dominio de correo propio (info@ y ventas@ de la
	 * misma empresa), misma web o mismo teléfono. Devuelve el id del prospecto que ya recibió correo, o 0.
	 * Escribirle dos veces a la misma empresa es lo que más rápido lleva a spam.
	 */
	function olzp_already_emailed( $p ) {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$q     = olzp_table( 'queue' );
		$email = strtolower( trim( (string) $p['email'] ) );
		$id    = (int) $p['id'];
		$sent  = "EXISTS ( SELECT 1 FROM $q qq WHERE qq.prospect_id = p.id AND qq.channel = 'email' AND qq.status IN ('pendiente','aprobado','enviado') )";
		// El mismo registro ya recibió el primer correo (por ejemplo, si se reinició su estado).
		if ( $id && $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $q WHERE prospect_id = %d AND step = 1 AND status = 'enviado'", $id ) ) ) {
			return $id;
		}
		if ( '' !== $email ) {
			$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.id FROM $t p WHERE LOWER(p.email) = %s AND p.id <> %d AND $sent LIMIT 1", $email, $id ) );
			if ( $other ) {
				return $other;
			}
			$edom = substr( strrchr( $email, '@' ), 1 );
			if ( $edom && ! olzp_free_mail_domain( $edom ) ) {
				$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.id FROM $t p WHERE LOWER(p.email) LIKE %s AND p.id <> %d AND $sent LIMIT 1", '%@' . $wpdb->esc_like( $edom ), $id ) );
				if ( $other ) {
					return $other;
				}
			}
		}
		$dom = (string) $p['domain'];
		if ( '' !== $dom && ! olzp_is_social_domain( $dom ) ) {
			$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.id FROM $t p WHERE p.domain = %s AND p.id <> %d AND $sent LIMIT 1", $dom, $id ) );
			if ( $other ) {
				return $other;
			}
		}
		$digits = olzp_normalize_phone( (string) $p['phone'] );
		if ( strlen( $digits ) >= 7 ) {
			$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.id FROM $t p WHERE p.id <> %d AND REPLACE(REPLACE(REPLACE(REPLACE(p.phone,' ',''),'-',''),'+',''),'(','') LIKE %s AND $sent LIMIT 1", $id, '%' . $wpdb->esc_like( substr( $digits, -9 ) ) ) );
			if ( $other ) {
				return $other;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'olzp_already_emailed_sent' ) ) {
	/** Como olzp_already_emailed, pero solo cuenta correos ya enviados a OTRO registro (para revisar justo antes de enviar). */
	function olzp_already_emailed_sent( $p, $item_id ) {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$q     = olzp_table( 'queue' );
		$id    = (int) $p['id'];
		$email = strtolower( trim( (string) $p['email'] ) );
		$sent  = "EXISTS ( SELECT 1 FROM $q qq WHERE qq.prospect_id = p.id AND qq.channel = 'email' AND qq.status = 'enviado' )";
		$where = array();
		$args  = array();
		if ( '' !== $email ) {
			$where[] = 'LOWER(p.email) = %s';
			$args[]  = $email;
			$edom    = substr( strrchr( $email, '@' ), 1 );
			if ( $edom && ! olzp_free_mail_domain( $edom ) ) {
				$where[] = 'LOWER(p.email) LIKE %s';
				$args[]  = '%@' . $wpdb->esc_like( $edom );
			}
		}
		if ( '' !== (string) $p['domain'] && ! olzp_is_social_domain( (string) $p['domain'] ) ) {
			$where[] = 'p.domain = %s';
			$args[]  = (string) $p['domain'];
		}
		$digits = olzp_normalize_phone( (string) $p['phone'] );
		if ( strlen( $digits ) >= 7 ) {
			$where[] = "REPLACE(REPLACE(REPLACE(REPLACE(p.phone,' ',''),'-',''),'+',''),'(','') LIKE %s";
			$args[]  = '%' . $wpdb->esc_like( substr( $digits, -9 ) );
		}
		if ( ! $where ) {
			return 0;
		}
		$args[] = $id;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.id FROM $t p WHERE ( " . implode( ' OR ', $where ) . " ) AND p.id <> %d AND $sent LIMIT 1", $args ) );
	}
}

if ( ! function_exists( 'olzp_enqueue_prospect' ) ) {
	/**
	 * Mete el primer correo en la cola. $force ignora la puntuación mínima y la campaña.
	 */
	function olzp_enqueue_prospect( $id, $force = false ) {
		global $wpdb;
		$p = olzp_get_prospect( $id );
		if ( ! $p || ! is_email( $p['email'] ) ) {
			return new WP_Error( 'olzp_no_email', 'El prospecto no tiene un correo válido.' );
		}
		if ( in_array( $p['status'], array( 'revision_scraper', 'en_cola', 'contactado', 'respondio', 'cliente', 'baja', 'rebote', 'descartado' ), true ) ) {
			return new WP_Error( 'olzp_state', 'El prospecto ya fue contactado o está excluido.' );
		}
		if ( olzp_is_suppressed( $p['email'] ) ) {
			return new WP_Error( 'olzp_suppressed', 'Ese correo pidió no ser contactado.' );
		}
		if ( ! olzp_email_domain_ok( $p['email'] ) ) {
			olzp_update_prospect( $id, array( 'status' => 'correo_invalido' ) );
			return new WP_Error( 'olzp_bad_email', 'El dominio del correo no recibe mensajes (sin registro MX).' );
		}
		$q = olzp_table( 'queue' );
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $q WHERE prospect_id = %d AND status IN ('pendiente','aprobado','enviado')", $id ) ) ) {
			return new WP_Error( 'olzp_dup', 'Ya tiene un correo en cola.' );
		}
		$taken = olzp_already_emailed( $p );
		if ( $taken ) {
			olzp_update_prospect( $id, array( 'status' => 'descartado' ) );
			olzp_event( $id, 'nota', 'No se le escribe: ya recibió correo como «' . (string) $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . olzp_table( 'prospects' ) . ' WHERE id = %d', $taken ) ) . '» (#' . $taken . ')' );
			return new WP_Error( 'olzp_dup_email', 'Ya se le escribió a este negocio (mismo correo, web o teléfono).' );
		}
		if ( ! $force && ( ! olzp_campaign_allows( $p ) || (int) $p['score'] < (int) olzp_setting( 'min_score' ) ) ) {
			return new WP_Error( 'olzp_filter', 'No cumple los filtros de la campaña.' );
		}
		$msg = olzp_compose( $p, 1 );
		if ( ! $msg ) {
			return new WP_Error( 'olzp_nothing', 'La web está en buen estado: no hay nada que ofrecer.' );
		}
		$wpdb->insert(
			$q,
			array(
				'prospect_id' => $id,
				'channel'     => 'email',
				'step'        => 1,
				'subject'     => $msg[0],
				'body'        => $msg[1],
				'variant'     => isset( $msg[2] ) ? (string) $msg[2] : '',
				'status'      => 'auto' === olzp_setting( 'mode' ) ? 'aprobado' : 'pendiente',
				'send_after'  => olzp_now(),
				'created_at'  => olzp_now(),
			)
		);
		olzp_update_prospect( $id, array( 'status' => 'en_cola' ) );
		return (int) $wpdb->insert_id;
	}
}

if ( ! function_exists( 'olzp_auto_enqueue' ) ) {
	function olzp_auto_enqueue( $limit = 20 ) {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$audit = olzp_setting( 'audit_enabled' ) ? ' AND audit_at IS NOT NULL' : '';
		if ( $audit ) {
			// Si el diagnóstico lleva más de 3 horas esperando turno, sale sin las notas de PageSpeed.
			$stale = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status = 'escaneado' AND email <> '' AND audit_at IS NULL AND scanned_at < %s ORDER BY score DESC LIMIT %d", gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 3 * HOUR_IN_SECONDS ), (int) $limit ), ARRAY_A );
			foreach ( $stale as $sp ) {
				olzp_update_prospect(
					(int) $sp['id'],
					array(
						'audit_at'   => olzp_now(),
						'audit_slug' => olzp_audit_slug( $sp ),
						'audit'      => wp_json_encode( array( 'psi_skipped' => 1 ) ),
					)
				);
			}
		}
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE status = 'escaneado' AND email <> '' AND score >= %d$audit ORDER BY score DESC, reviews DESC LIMIT %d", (int) olzp_setting( 'min_score' ), (int) $limit ) );
		$n     = 0;
		foreach ( $ids as $id ) {
			$r = olzp_enqueue_prospect( (int) $id );
			if ( is_wp_error( $r ) ) {
				// Cada error deja al prospecto en un estado final para no reintentarlo en cada ciclo.
				if ( 'olzp_suppressed' === $r->get_error_code() ) {
					olzp_update_prospect( $id, array( 'status' => 'baja' ) );
				} elseif ( 'olzp_no_email' === $r->get_error_code() ) {
					olzp_update_prospect( $id, array( 'status' => 'correo_invalido' ) );
				} elseif ( 'olzp_dup' === $r->get_error_code() ) {
					olzp_update_prospect( $id, array( 'status' => 'en_cola' ) );
				} elseif ( in_array( $r->get_error_code(), array( 'olzp_filter', 'olzp_nothing' ), true ) ) {
					olzp_update_prospect( $id, array( 'status' => 'sin_oportunidad' ) );
				}
			} else {
				$n++;
			}
		}
		return $n;
	}
}

if ( ! function_exists( 'olzp_in_send_window' ) ) {
	function olzp_in_send_window( $hour = null, $dow = null, $date = null ) {
		$s    = olzp_get_settings();
		if ( null === $date && null === $dow ) {
			$date = current_time( 'Y-m-d' );
		}
		$hour = null === $hour ? (int) current_time( 'G' ) : (int) $hour;
		$dow  = null === $dow ? ( $date ? (int) gmdate( 'N', strtotime( $date . ' UTC' ) ) : (int) current_time( 'N' ) ) : (int) $dow;
		$days = array_map( 'intval', (array) $s['days'] );
		if ( ! in_array( $dow, $days, true ) ) {
			return false;
		}
		$start = (int) $s['window_start'];
		$end   = (int) $s['window_end'];
		// Ley 2300 de 2023: nunca domingos ni festivos; lunes a viernes 7–19, sábado 8–15.
		if ( ! empty( $s['skip_holidays'] ) && function_exists( 'olzp_law_hours' ) ) {
			if ( $date && olzp_is_holiday( $date ) ) {
				return false;
			}
			$law = olzp_law_hours( $dow );
			if ( ! $law ) {
				return false;
			}
			$start = max( $start, $law[0] );
			$end   = min( $end, $law[1] );
		}
		return $hour >= $start && $hour < $end;
	}
}

if ( ! function_exists( 'olzp_daily_limit' ) ) {
	/**
	 * Límite de hoy sumando todos los buzones: el principal (con calentamiento) más los buzones extra.
	 */
	function olzp_daily_limit() {
		$main = function_exists( 'olzp_mbox_paused' ) && olzp_mbox_paused( 'main' ) ? 0 : olzp_daily_limit_main();
		return $main + ( function_exists( 'olzp_mailbox_extra_capacity' ) ? olzp_mailbox_extra_capacity() : 0 );
	}
}

if ( ! function_exists( 'olzp_daily_limit_main' ) ) {
	/**
	 * Límite real de hoy del buzón principal. Con «calentamiento» sube de a 20 por día desde 40 hasta tu meta,
	 * y si rebotan más del 5 % de los correos, vuelve a empezar desde 40.
	 */
	function olzp_daily_limit_main() {
		global $wpdb;
		$target = max( 0, (int) olzp_setting( 'daily_limit' ) );
		if ( ! olzp_setting( 'warmup' ) || $target <= 40 ) {
			return $target;
		}
		$today = current_time( 'Y-m-d' );
		$w     = get_option( 'olzp_warmup', array() );
		if ( ! is_array( $w ) || empty( $w['start'] ) ) {
			$w = array( 'start' => $today, 'checked' => '' );
		}
		// Salud del envío (una vez al día): rebotes de los últimos 7 días.
		if ( $w['checked'] !== $today ) {
			$w['checked'] = $today;
			$since        = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 7 * DAY_IN_SECONDS );
			$ev           = olzp_table( 'events' );
			$sent         = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $ev WHERE type = 'enviado' AND created_at >= %s", $since ) );
			$bounced      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $ev WHERE type = 'rebote' AND created_at >= %s", $since ) );
			if ( $sent >= 30 && $bounced / $sent > 0.05 ) {
				$w['start'] = $today;
				olzp_log( 'Rebotaron ' . $bounced . ' de ' . $sent . ' correos esta semana (más del 5 %). El envío vuelve a 40 por día y sube de nuevo poco a poco, para cuidar tu dominio.', 'error' );
			}
		}
		update_option( 'olzp_warmup', $w, false );
		$days = max( 0, (int) floor( ( strtotime( $today ) - strtotime( $w['start'] ) ) / DAY_IN_SECONDS ) );
		return min( $target, 40 + 20 * $days );
	}
}

if ( ! function_exists( 'olzp_sent_today' ) ) {
	function olzp_sent_today() {
		global $wpdb;
		$q = olzp_table( 'queue' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $q WHERE status = 'enviado' AND sent_at >= %s", current_time( 'Y-m-d' ) . ' 00:00:00' ) );
	}
}

if ( ! function_exists( 'olzp_email_html' ) ) {
	function olzp_email_html( $body, $item, $p ) {
		$pixel = '';
		if ( olzp_setting( 'track_opens' ) && ! empty( $item['id'] ) ) {
			$pixel = add_query_arg(
				array(
					'olzp_open' => (int) $item['id'],
					'k'         => olzp_hash( 'open' . $item['id'] ),
				),
				home_url( '/' )
			);
		}
		$s          = function_exists( 'olzp_settings_for' ) ? olzp_settings_for( $p ) : olzp_get_settings();
		$s['_diag'] = ! empty( $s['mail_diag'] ) && ( empty( $item['step'] ) || 1 === (int) $item['step'] );
		return olzp_render_email( $body, $p, $s, $pixel );
	}
}

if ( ! function_exists( 'olzp_send_item' ) ) {
	function olzp_send_item( $item ) {
		global $wpdb;
		$q = olzp_table( 'queue' );
		$p = olzp_get_prospect( $item['prospect_id'] );
		if ( ! $p || in_array( $p['status'], array( 'respondio', 'cliente', 'baja', 'rebote', 'descartado' ), true ) || olzp_is_suppressed( $p['email'] ) ) {
			$wpdb->update( $q, array( 'status' => 'cancelado', 'error' => 'Prospecto excluido antes del envío' ), array( 'id' => $item['id'] ) );
			return false;
		}
		if ( 1 === (int) $item['step'] ) {
			// Última revisión antes de enviar: si otro registro del mismo negocio ya recibió correo, no se repite.
			$q_self = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $q WHERE prospect_id = %d AND step = 1 AND status = 'enviado' AND id <> %d", $p['id'], $item['id'] ) );
			$p_chk  = $p;
			$other  = 0;
			if ( ! $q_self ) {
				$p_chk['id'] = $p['id'];
				$other       = olzp_already_emailed_sent( $p_chk, (int) $item['id'] );
			}
			if ( $q_self || $other ) {
				$wpdb->update( $q, array( 'status' => 'cancelado', 'error' => 'Duplicado: a este negocio ya se le escribió' ), array( 'id' => $item['id'] ) );
				$wpdb->query( $wpdb->prepare( "UPDATE $q SET status = 'cancelado', error = 'Duplicado' WHERE prospect_id = %d AND status IN ('pendiente','aprobado')", $p['id'] ) );
				if ( ! $q_self ) {
					olzp_update_prospect( $p['id'], array( 'status' => 'descartado' ) );
				}
				olzp_log( 'No se envió a ' . $p['name'] . ' (' . $p['email'] . '): ya se le había escrito.' );
				return false;
			}
		}
		if ( ! olzp_email_domain_ok( $p['email'] ) ) {
			olzp_stop_prospect( $p['id'], 'correo_invalido' );
			$wpdb->update( $q, array( 'error' => 'El dominio del correo no recibe mensajes' ), array( 'id' => $item['id'] ) );
			return false;
		}
		$s       = function_exists( 'olzp_settings_for' ) ? olzp_settings_for( $p ) : olzp_get_settings();
		$from    = is_email( $s['from_email'] ) ? $s['from_email'] : get_option( 'admin_email' );
		$reply   = is_email( $s['reply_to'] ) ? $s['reply_to'] : $from;
		$mbox    = function_exists( 'olzp_mailbox_pick' ) ? olzp_mailbox_pick( $item ) : null;
		if ( $mbox ) {
			$from = $mbox['email']; // Las respuestas igual llegan a tu correo de respuestas (Reply-To).
		}
		$GLOBALS['olzp_mbox'] = $mbox;
		$unsub   = olzp_unsub_url( $p );
		// Hilo real: los seguimientos responden al primer correo (Gmail y Outlook los agrupan, como una conversación).
		$mdom    = substr( strrchr( $from, '@' ), 1 );
		$msg_id  = '<olzp-' . (int) $item['id'] . '.' . substr( md5( $item['id'] . $p['id'] ), 0, 8 ) . '@' . $mdom . '>';
		$first_q = (int) $item['step'] > 1 ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $q WHERE prospect_id = %d AND step = 1 AND status = 'enviado' ORDER BY id ASC LIMIT 1", $p['id'] ) ) : 0;
		$first_s = $first_q ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT sender FROM $q WHERE id = %d", $first_q ) ) : '';
		$parent  = $first_q ? '<olzp-' . $first_q . '.' . substr( md5( $first_q . $p['id'] ), 0, 8 ) . '@' . ( $first_s ? substr( strrchr( $first_s, '@' ), 1 ) : $mdom ) . '>' : '';
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . wp_specialchars_decode( $s['from_name'] ) . ' <' . $from . '>',
			'Reply-To: ' . $reply,
			'List-Unsubscribe: <' . $unsub . '>',
			'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		);
		if ( $parent ) {
			$headers[] = 'In-Reply-To: ' . $parent;
			$headers[] = 'References: ' . $parent;
		}

		$error = '';
		$fail  = function ( $wp_error ) use ( &$error ) {
			$error = $wp_error->get_error_message();
		};
		$plain = olzp_email_plain( $item['body'], $p, array_merge( $s, array( '_diag' => ! empty( $s['mail_diag'] ) && 1 === (int) $item['step'] ) ) );
		$alt   = function ( $phpmailer ) use ( $plain, $msg_id ) {
			$phpmailer->AltBody   = $plain;
			$phpmailer->MessageID = $msg_id;
			olzp_smtp_apply( $phpmailer );
		};
		olzp_live( 'enviando', 'Enviando correo ' . ( 1 === (int) $item['step'] ? 'inicial' : 'de seguimiento ' . ( (int) $item['step'] - 1 ) ) . ' a ' . $p['name'] . ' <' . $p['email'] . '>' );
		add_action( 'wp_mail_failed', $fail );
		add_action( 'phpmailer_init', $alt );
		$ok = wp_mail( $p['email'], $item['subject'], olzp_email_html( $item['body'], $item, $p ), $headers );
		remove_action( 'phpmailer_init', $alt );
		if ( isset( $GLOBALS['phpmailer'] ) && is_object( $GLOBALS['phpmailer'] ) ) {
			$GLOBALS['phpmailer']->MessageID = ''; // WordPress reutiliza el objeto: que el siguiente correo tenga su propio ID.
		}
		remove_action( 'wp_mail_failed', $fail );
		unset( $GLOBALS['olzp_mbox'] );

		if ( ! $ok ) {
			$wpdb->update( $q, array( 'status' => 'fallido', 'error' => ( $mbox ? '[' . $mbox['email'] . '] ' : '' ) . ( $error ? $error : 'wp_mail devolvió false' ) ), array( 'id' => $item['id'] ) );
			olzp_log( 'Falló el envío a ' . $p['email'] . ( $mbox ? ' desde ' . $mbox['email'] : '' ) . ': ' . $error, 'error' );
			if ( function_exists( 'olzp_mbox_result' ) ) {
				olzp_mbox_result( $mbox ? $mbox['email'] : 'main', false, $error );
			}
			return false;
		}

		$now = olzp_now();
		$wpdb->update( $q, array( 'status' => 'enviado', 'sent_at' => $now, 'error' => null, 'sender' => $mbox ? $mbox['email'] : '' ), array( 'id' => $item['id'] ) );
		if ( function_exists( 'olzp_mailbox_counts' ) ) {
			olzp_mailbox_counts( $mbox ? $mbox['email'] : 'main' );
			olzp_mbox_result( $mbox ? $mbox['email'] : 'main', true );
		}
		olzp_log( 'Correo enviado a ' . $p['name'] . ' (' . $p['email'] . ')' . ( (int) $item['step'] > 1 ? ' · seguimiento ' . ( (int) $item['step'] - 1 ) : '' ), 'envio' );
		olzp_event( $p['id'], 'enviado', ( 1 === (int) $item['step'] ? 'Correo inicial' : 'Seguimiento ' . ( (int) $item['step'] - 1 ) ) . ': ' . $item['subject'], (int) $item['id'] );
		$upd = array( 'status' => 'contactado' );
		if ( empty( $p['contacted_at'] ) ) {
			$upd['contacted_at'] = $now;
		}
		olzp_update_prospect( $p['id'], $upd );

		$step = (int) $item['step'];
		if ( $step < 3 ) {
			$days = 1 === $step ? (int) $s['seg1_days'] : (int) $s['seg2_days'];
			if ( $days > 0 ) {
				$first = 1 === $step ? $item['subject'] : (string) $wpdb->get_var( $wpdb->prepare( "SELECT subject FROM $q WHERE prospect_id = %d AND step = 1 ORDER BY id ASC LIMIT 1", $p['id'] ) );
				$first = preg_replace( '/^(re:\s*)+/i', '', $first );
				$msg   = olzp_compose( $p, $step + 1, $first );
				$wpdb->insert(
					$q,
					array(
						'prospect_id' => $p['id'],
						'channel'     => 'email',
						'step'        => $step + 1,
						'subject'     => $msg[0],
						'body'        => $msg[1],
						'status'      => 'auto' === $s['mode'] ? 'aprobado' : 'pendiente',
						'send_after'  => gmdate( 'Y-m-d H:i:s', strtotime( $now ) + $days * DAY_IN_SECONDS ),
						'created_at'  => $now,
					)
				);
			}
		}
		do_action( 'olzp_email_sent', $p['id'], $item );
		return true;
	}
}

if ( ! function_exists( 'olzp_send_due' ) ) {
	function olzp_send_due( $ignore_window = false ) {
		global $wpdb;
		if ( ! $ignore_window && ( ! olzp_in_send_window() || get_option( 'olzp_send_paused' ) ) ) {
			return 0;
		}
		$left = olzp_daily_limit() - olzp_sent_today();
		if ( $left <= 0 ) {
			return 0;
		}
		// Repartir lo que falta en los ciclos que quedan del horario (no todo a las 8 de la mañana).
		$end   = (int) olzp_setting( 'window_end' );
		if ( olzp_setting( 'skip_holidays' ) && function_exists( 'olzp_law_hours' ) && ( $law = olzp_law_hours( (int) current_time( 'N' ) ) ) ) {
			$end = min( $end, $law[1] ); // Sábado hasta las 15:00: se reparte en ese horario.
		}
		$mins  = ( $end * 60 ) - ( (int) current_time( 'G' ) * 60 + (int) current_time( 'i' ) );
		$ticks = max( 1, (int) floor( $mins / 5 ) );
		$even  = (int) ceil( $left / $ticks * 1.25 );
		$n     = min( $left, max( 1, (int) olzp_setting( 'per_tick' ) ) );
		if ( ! $ignore_window && olzp_daily_limit() > 60 ) {
			$n = min( $n, max( 1, $even ) );
		}
		$q     = olzp_table( 'queue' );
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $q WHERE status = 'aprobado' AND send_after <= %s ORDER BY step DESC, send_after ASC LIMIT %d", olzp_now(), $n ), ARRAY_A );
		$sent  = 0;
		foreach ( $items as $i => $item ) {
			if ( olzp_send_item( $item ) ) {
				$sent++;
			}
			if ( $i < count( $items ) - 1 ) {
				sleep( wp_rand( 3, 8 ) );
			}
		}
		return $sent;
	}
}

if ( ! function_exists( 'olzp_stop_prospect' ) ) {
	/**
	 * Cambia el estado y cancela los correos pendientes del prospecto.
	 */
	function olzp_stop_prospect( $id, $status, $info = '' ) {
		global $wpdb;
		if ( 'rebote' === $status && function_exists( 'olzp_guess_next' ) && olzp_guess_next( $id ) ) {
			return; // Era un correo adivinado: se prueba el siguiente (contacto@, ventas@).
		}
		if ( 'rebote' === $status && function_exists( 'olzp_mbox_bounce' ) ) {
			olzp_mbox_bounce( $id ); // Se le anota al buzón que lo envió (freno automático).
		}
		$q   = olzp_table( 'queue' );
		$upd = array( 'status' => $status );
		if ( 'respondio' === $status ) {
			$upd['replied_at'] = olzp_now();
		}
		olzp_update_prospect( $id, $upd );
		$wpdb->query( $wpdb->prepare( "UPDATE $q SET status = 'cancelado' WHERE prospect_id = %d AND status IN ('pendiente','aprobado')", $id ) );
		$texts = array(
			'respondio'       => 'Respondió',
			'cliente'         => 'Marcado como cliente',
			'descartado'      => 'Descartado',
			'baja'            => 'Pidió no recibir más correos',
			'rebote'          => 'El correo rebotó',
			'correo_invalido' => 'Correo inválido',
		);
		olzp_event( $id, $status, trim( ( isset( $texts[ $status ] ) ? $texts[ $status ] : $status ) . ( '' !== $info ? ': ' . $info : '' ) ) );
		if ( 'respondio' === $status ) {
			do_action( 'olzp_prospect_replied', $id );
		}
	}
}

add_action( 'init', 'olzp_public_endpoints', 1 );
if ( ! function_exists( 'olzp_public_endpoints' ) ) {
	function olzp_public_endpoints() {
		global $wpdb;

		if ( isset( $_GET['olzp_open'], $_GET['k'] ) ) {
			$id = (int) $_GET['olzp_open'];
			if ( hash_equals( olzp_hash( 'open' . $id ), (string) wp_unslash( $_GET['k'] ) ) ) {
				olzp_register_open( $id );
			}
			nocache_headers();
			header( 'Content-Type: image/gif' );
			echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ); // phpcs:ignore
			exit;
		}

		if ( isset( $_GET['olzp_audit_contact'], $_GET['k'] ) && isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$r = olzp_audit_contact( wp_unslash( $_GET['olzp_audit_contact'] ), wp_unslash( $_GET['k'] ), wp_unslash( $_POST ) );
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( true === $r ? array( 'ok' => true ) : array( 'ok' => false, 'error' => (string) $r ) );
			exit;
		}

		if ( isset( $_GET['olzp_audit_view'], $_GET['k'] ) ) {
			olzp_audit_register_view( wp_unslash( $_GET['olzp_audit_view'] ), wp_unslash( $_GET['k'] ) );
			nocache_headers();
			status_header( 204 );
			exit;
		}

		if ( isset( $_GET['olzp_baja'] ) ) {
			$token = sanitize_text_field( wp_unslash( $_GET['olzp_baja'] ) );
			$ok    = false;
			if ( strlen( $token ) >= 20 ) {
				$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE token = %s', $token ), ARRAY_A );
				if ( $p ) {
					olzp_stop_prospect( $p['id'], 'baja' );
					olzp_log( 'Baja: ' . $p['name'] . ' (' . $p['email'] . ')' );
					$ok = true;
				}
			}
			if ( 'POST' === strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) {
				status_header( 200 );
				exit;
			}
			wp_die(
				$ok ? 'Listo. No volverá a recibir mensajes nuestros. Disculpe la molestia.' : 'El enlace no es válido o ya fue usado.',
				'Darse de baja',
				array( 'response' => 200 )
			);
		}

		if ( isset( $_GET['olzp_cron'] ) ) {
			$key = (string) get_option( 'olzp_cron_key' );
			if ( $key && hash_equals( $key, (string) wp_unslash( $_GET['olzp_cron'] ) ) ) {
				ignore_user_abort( true );
				update_option( 'olzp_last_ext_cron', olzp_now(), false );
				olzp_tick();
				wp_die( 'OK', olzp_brand( 'product' ), array( 'response' => 200 ) );
			}
			wp_die( 'Clave inválida', olzp_brand( 'product' ), array( 'response' => 403 ) );
		}
	}
}

if ( ! function_exists( 'olzp_register_open' ) ) {
	/**
	 * Cuenta una apertura del correo. Las que llegan en menos de 10 minutos se toman como la misma
	 * (Gmail y Outlook cargan la imagen varias veces al abrir).
	 */
	function olzp_register_open( $queue_id ) {
		global $wpdb;
		$qt   = olzp_table( 'queue' );
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $qt WHERE id = %d AND status = 'enviado'", $queue_id ), ARRAY_A );
		if ( ! $item ) {
			return false;
		}
		$now  = olzp_now();
		$last = $item['last_open_at'] ? strtotime( $item['last_open_at'] ) : 0;
		if ( $last && strtotime( $now ) - $last < 10 * MINUTE_IN_SECONDS ) {
			return false;
		}
		$first = empty( $item['opened_at'] );
		$data  = array(
			'open_count'   => (int) $item['open_count'] + 1,
			'last_open_at' => $now,
		);
		if ( $first ) {
			$data['opened_at'] = $now;
		}
		$wpdb->update( $qt, $data, array( 'id' => $item['id'] ) );
		$p = olzp_get_prospect( $item['prospect_id'] );
		if ( $p ) {
			olzp_event( $p['id'], 'abierto', ( $first ? 'Abrió el correo' : 'Volvió a abrir el correo (' . $data['open_count'] . '.ª vez)' ) . ': ' . $item['subject'], (int) $item['id'] );
			if ( $first ) {
				olzp_notify( 'open', '📬 Abrió tu correo: ' . $p['name'], array( $p['email'] ) );
			}
			$opens = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(open_count) FROM $qt WHERE prospect_id = %d", $p['id'] ) );
			if ( $opens >= 3 ) {
				olzp_hot_lead( (int) $p['id'], 'Abrió tus correos ' . $opens . ' veces' );
			}
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_imap_decode' ) ) {
	function olzp_imap_decode( $str ) {
		if ( function_exists( 'iconv_mime_decode' ) ) {
			$d = @iconv_mime_decode( (string) $str, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' );
			if ( false !== $d ) {
				return $d;
			}
		}
		return function_exists( 'imap_utf8' ) ? imap_utf8( (string) $str ) : (string) $str;
	}
}

if ( ! function_exists( 'olzp_imap_decode_part' ) ) {
	function olzp_imap_decode_part( $raw, $encoding, $charset = '' ) {
		if ( 3 === (int) $encoding ) {
			$raw = base64_decode( $raw );
		} elseif ( 4 === (int) $encoding ) {
			$raw = quoted_printable_decode( $raw );
		}
		if ( $charset && 'utf-8' !== strtolower( $charset ) && function_exists( 'mb_convert_encoding' ) ) {
			$conv = @mb_convert_encoding( $raw, 'UTF-8', $charset );
			if ( false !== $conv ) {
				$raw = $conv;
			}
		}
		return $raw;
	}
}

if ( ! function_exists( 'olzp_imap_text' ) ) {
	/**
	 * Texto plano de un mensaje (busca la parte text/plain; si solo hay HTML, lo limpia).
	 */
	function olzp_imap_text( $imap, $uid ) {
		$st = @imap_fetchstructure( $imap, $uid, FT_UID );
		if ( ! $st ) {
			return '';
		}
		$charset = function ( $part ) {
			if ( ! empty( $part->parameters ) ) {
				foreach ( $part->parameters as $prm ) {
					if ( 'charset' === strtolower( $prm->attribute ) ) {
						return $prm->value;
					}
				}
			}
			return '';
		};
		if ( empty( $st->parts ) ) {
			$raw  = imap_body( $imap, $uid, FT_UID | FT_PEEK );
			$text = olzp_imap_decode_part( $raw, $st->encoding, $charset( $st ) );
			return isset( $st->subtype ) && 'HTML' === strtoupper( $st->subtype ) ? wp_strip_all_tags( $text ) : $text;
		}
		$plain = null;
		$html  = null;
		$walk  = function ( $parts, $prefix ) use ( &$walk, &$plain, &$html ) {
			foreach ( $parts as $i => $part ) {
				$num = $prefix . ( $i + 1 );
				if ( ! empty( $part->parts ) ) {
					$walk( $part->parts, $num . '.' );
					continue;
				}
				$sub = isset( $part->subtype ) ? strtoupper( $part->subtype ) : '';
				if ( 0 === (int) $part->type && 'PLAIN' === $sub && null === $plain ) {
					$plain = array( $num, $part, 'plain' );
				} elseif ( 0 === (int) $part->type && 'HTML' === $sub && null === $html ) {
					$html = array( $num, $part, 'html' );
				}
			}
		};
		$walk( $st->parts, '' );
		$found = $plain ? $plain : $html;
		if ( ! $found ) {
			return '';
		}
		$raw  = imap_fetchbody( $imap, $uid, $found[0], FT_UID | FT_PEEK );
		$text = olzp_imap_decode_part( $raw, $found[1]->encoding, $charset( $found[1] ) );
		return 'html' === $found[2] ? wp_strip_all_tags( $text ) : $text;
	}
}

if ( ! function_exists( 'olzp_imap_connect' ) ) {
	/**
	 * Abre el buzón probando lo que suele fallar en hostings compartidos: certificado a nombre de otro
	 * servidor (se reintenta sin validarlo) y el servidor mail.su-dominio. Deja el error en español.
	 */
	function olzp_imap_connect( $s ) {
		$host   = trim( (string) $s['imap_host'] );
		$port   = (int) $s['imap_port'] ? (int) $s['imap_port'] : 993;
		$folder = trim( (string) $s['imap_folder'] ) ? trim( (string) $s['imap_folder'] ) : 'INBOX';
		$dom    = substr( strrchr( (string) $s['imap_user'], '@' ), 1 );
		$tries  = array( array( $host, '/imap/ssl' ), array( $host, '/imap/ssl/novalidate-cert' ) );
		if ( $dom && 'mail.' . $dom !== $host ) {
			$tries[] = array( 'mail.' . $dom, '/imap/ssl/novalidate-cert' );
		}
		$errs = array();
		if ( function_exists( 'imap_timeout' ) && defined( 'IMAP_OPENTIMEOUT' ) ) {
			imap_timeout( IMAP_OPENTIMEOUT, 15 ); // Que un servidor caído no se coma el ciclo.
			imap_timeout( IMAP_READTIMEOUT, 20 );
		}
		foreach ( $tries as $t ) {
			$imap = @imap_open( '{' . $t[0] . ':' . $port . $t[1] . '}' . $folder, $s['imap_user'], $s['imap_pass'], OP_READONLY, 0 );
			if ( $imap ) {
				@imap_errors();
				update_option( 'olzp_imap_ok_at', olzp_now(), false );
				return $imap;
			}
			$e      = (string) imap_last_error();
			$errs[] = $e;
			@imap_errors();
			if ( preg_match( '/AUTHENTICATIONFAILED|authentication failed|Invalid credentials|LOGIN failed|Login failure/i', $e ) ) {
				break; // Usuario o clave: no tiene sentido probar otros servidores.
			}
		}
		$last = end( $errs );
		if ( preg_match( '/AUTHENTICATIONFAILED|authentication failed|Invalid credentials|LOGIN failed|Login failure/i', $last ) ) {
			$why = 'el usuario o la contraseña de ' . $s['imap_user'] . ' no son correctos';
		} elseif ( preg_match( '/certificate/i', implode( ' ', $errs ) ) ) {
			$why = 'el certificado del servidor no es válido';
		} elseif ( preg_match( '/connect|timed out|resolve|refused/i', $last ) ) {
			$why = 'no se pudo conectar con ' . $host . ':' . $port . ' (revisa el servidor y que el puerto sea 993)';
		} else {
			$why = $last;
		}
		olzp_log( 'IMAP: no se pudo leer el buzón: ' . $why . '. [' . substr( $last, 0, 120 ) . ']', 'error' );
		return false;
	}
}

if ( ! function_exists( 'olzp_imap_check' ) ) {
	/**
	 * Lee el buzón: respuestas detienen los seguimientos y rebotes excluyen el correo.
	 */
	function olzp_imap_check() {
		global $wpdb;
		$s = olzp_get_settings();
		if ( empty( $s['imap_host'] ) || empty( $s['imap_user'] ) || '' === (string) $s['imap_pass'] || ! function_exists( 'imap_open' ) ) {
			return 0;
		}
		olzp_live( 'respuestas', 'Revisando el buzón por respuestas y rebotes' );
		$imap = olzp_imap_connect( $s );
		if ( ! $imap ) {
			return 0;
		}
		$since = gmdate( 'j-M-Y', time() - 3 * DAY_IN_SECONDS );
		$ids   = imap_search( $imap, 'SINCE "' . $since . '"', SE_UID );
		$t     = olzp_table( 'prospects' );
		$n     = 0;
		if ( $ids ) {
			$active = $wpdb->get_results( "SELECT id, email FROM $t WHERE status IN ('en_cola','contactado') AND email <> ''", ARRAY_A );
			$map    = array();
			foreach ( $active as $row ) {
				$map[ strtolower( $row['email'] ) ] = (int) $row['id'];
			}
			// Clientes que ya están en conversación (respondieron, propuesta, cliente…): sus correos van a la bandeja.
			$talking = array();
			foreach ( $wpdb->get_results( "SELECT id, email FROM $t WHERE status IN ('respondio','propuesta','negociando','cliente') AND email <> ''", ARRAY_A ) as $row ) {
				$talking[ strtolower( $row['email'] ) ] = (int) $row['id'];
			}
			$seen = get_option( 'olzp_imap_seen', array() );
			$seen = is_array( $seen ) ? $seen : array();
			foreach ( array_slice( $ids, -300 ) as $uid ) {
				$raw = imap_fetchheader( $imap, $uid, FT_UID );
				$h   = imap_rfc822_parse_headers( $raw );
				if ( empty( $h->from[0] ) ) {
					continue;
				}
				$from = strtolower( $h->from[0]->mailbox . '@' . $h->from[0]->host );
				if ( isset( $map[ $from ] ) ) {
					$mid = md5( isset( $h->message_id ) ? $h->message_id : $from . '|' . ( isset( $h->date ) ? $h->date : $uid ) );
					if ( isset( $seen[ $mid ] ) ) {
						continue;
					}
					$seen[ $mid ] = time();
					$pid     = $map[ $from ];
					$subject = isset( $h->subject ) ? olzp_imap_decode( $h->subject ) : '';
					$text    = olzp_imap_text( $imap, $uid );
					$snippet = olzp_clean_reply( $text );
					$full    = function_exists( 'olzp_reply_body' ) ? olzp_reply_body( $text ) : $snippet;
					$n      += olzp_handle_reply( $pid, $from, $subject, $snippet, $raw, $full, $mid ) ? 1 : 0;
					unset( $map[ $from ] );
					continue;
				}
				if ( isset( $talking[ $from ] ) && function_exists( 'olzp_inbox_incoming' ) ) {
					$mid = md5( isset( $h->message_id ) ? $h->message_id : $from . '|' . ( isset( $h->date ) ? $h->date : $uid ) );
					if ( ! isset( $seen[ $mid ] ) ) {
						$seen[ $mid ] = time();
						$text         = olzp_imap_text( $imap, $uid );
						$n           += olzp_inbox_incoming( $talking[ $from ], isset( $h->subject ) ? olzp_imap_decode( $h->subject ) : '', olzp_reply_body( $text ), $mid ) ? 1 : 0;
					}
					continue;
				}
				if ( preg_match( '/mailer-daemon|postmaster/i', $from ) ) {
					$body = strtolower( (string) imap_body( $imap, $uid, FT_UID | FT_PEEK ) );
					foreach ( $map as $email => $pid ) {
						if ( false !== strpos( $body, $email ) ) {
							olzp_stop_prospect( $pid, 'rebote' );
							olzp_log( 'Rebote: ' . $email, 'error' );
							unset( $map[ $email ] );
						}
					}
				}
			}
		}
		if ( isset( $seen ) ) {
			arsort( $seen );
			update_option( 'olzp_imap_seen', array_slice( $seen, 0, 2000, true ), false );
		}
		imap_close( $imap );
		return $n;
	}
}

if ( ! function_exists( 'olzp_classify_reply' ) ) {
	/**
	 * auto = respuesta automática (no cuenta) · no = no le interesa o pide no escribir · reply = respuesta real.
	 */
	function olzp_classify_reply( $raw_headers, $subject, $text ) {
		$hdr = strtolower( (string) $raw_headers );
		if ( preg_match( '/^auto-submitted:\s*auto-(replied|generated)/m', $hdr ) || preg_match( '/^(x-autoreply|x-autorespond|x-autoresponder):/m', $hdr ) || preg_match( '/^precedence:\s*(auto_reply|bulk|junk)/m', $hdr ) ) {
			return 'auto';
		}
		$sub = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $subject ) : strtolower( (string) $subject );
		$txt = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text ) : strtolower( (string) $text );
		if ( preg_match( '/respuesta autom[aá]tica|automatic reply|auto(matic)?[- ]?reply|autorespuesta|out of (the )?office|fuera de (la )?oficina|^auto:|de vacaciones|on vacation|ausente/u', $sub ) ) {
			return 'auto';
		}
		if ( preg_match( '/no (me|nos) interesa|no estamos interesad|no estoy interesad|no,? gracias|no necesitamos|no requerimos|ya tenemos (web|p[aá]gina|proveedor|quien)|no (me|nos) (vuelvan a )?(escriba|contacte|env[ií]e)|dejen de (escribir|enviar)|qu[ií]tenme|b[oó]rrenme|dar(me)? de baja|darnos de baja|eliminar(me)? de (su|la) lista|unsubscribe|remove me|not interested|stop (emailing|sending)/u', $txt ) ) {
			return 'no';
		}
		if ( strlen( $txt ) < 400 && preg_match( '/(hemos|he) recibido (su|tu) (mensaje|correo|solicitud)|gracias por (su|tu) (mensaje|correo|comunicaci[oó]n|contactarnos|escribirnos)[^?]{0,80}(responderemos|contactaremos|en breve|a la brevedad|pronto)|este (es un )?(mensaje|correo) (es )?autom[aá]tico|no responda a este (correo|mensaje)|this is an automated/u', $txt ) ) {
			return 'auto';
		}
		return 'reply';
	}
}

if ( ! function_exists( 'olzp_handle_reply' ) ) {
	/**
	 * Aplica un correo recibido de un prospecto. Devuelve true si fue una respuesta real.
	 */
	function olzp_handle_reply( $pid, $from, $subject, $snippet, $raw_headers = '', $full = '', $msg_id = '' ) {
		$p    = olzp_get_prospect( $pid );
		$kind = olzp_classify_reply( $raw_headers, $subject, $snippet );
		if ( 'auto' !== $kind && function_exists( 'olzp_message_add' ) ) {
			olzp_message_add( $pid, 'in', 'email', $subject, '' !== trim( (string) $full ) ? $full : $snippet, $msg_id );
		}
		if ( 'auto' === $kind ) {
			olzp_event( $pid, 'autorespuesta', $snippet ? '«' . $snippet . '»' : $subject );
			olzp_log( 'Respuesta automática de ' . $from . ' (no cuenta como respuesta; los seguimientos siguen).' );
			return false;
		}
		if ( 'no' === $kind ) {
			$baja = (bool) preg_match( '/no (me|nos) (vuelvan a )?(escriba|contacte|env[ií]e)|dejen de|qu[ií]tenme|b[oó]rrenme|baja|eliminar|unsubscribe|remove me|stop/iu', (string) $snippet );
			olzp_stop_prospect( $pid, $baja ? 'baja' : 'descartado', 'Respondió que no: ' . ( $snippet ? '«' . $snippet . '»' : $subject ) );
			olzp_log( ( $p ? $p['name'] : $from ) . ' respondió que no le interesa' . ( $baja ? ' y pidió no recibir más correos' : '' ) . '.' );
			return false;
		}
		olzp_stop_prospect( $pid, 'respondio', $snippet ? '«' . $snippet . '»' : $subject );
		olzp_log( 'Respondió: ' . $from );
		if ( $p && function_exists( 'olzp_phone_alert' ) ) {
			olzp_phone_alert( $pid, '✉️ Te respondió: ' . $p['name'], $snippet ? '«' . $snippet . '»' : $subject, 'respondio', array( 'thread' => true ) );
		}
		olzp_notify(
			'reply',
			'✉️ Respondió: ' . ( $p ? $p['name'] : $from ),
			array( $from, $subject ? 'Asunto: ' . $subject : '', $snippet ? '«' . $snippet . '»' : '', $p && $p['phone'] ? 'Teléfono: ' . $p['phone'] : '' ),
			$p && $p['phone'] ? olzp_wa_link( $p['phone'], 'Hola, ' . $p['name'] . '. Gracias por responder, le escribo de ' . olzp_brand( 'name' ) . '.' ) : ''
		);
		return true;
	}
}

if ( ! function_exists( 'olzp_funnel' ) ) {
	/**
	 * Dónde está detenido cada prospecto que todavía no recibió el primer correo, y qué hacer.
	 * Cada fila: [clave, etiqueta, cantidad, explicación, enlace de acción o ''].
	 */
	function olzp_funnel() {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$q     = olzp_table( 'queue' );
		$s     = olzp_get_settings();
		$c     = function ( $where ) use ( $wpdb, $t ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" );
		};
		$sent  = olzp_sent_today();
		$limit = olzp_daily_limit();
		$rows  = array();
		$link  = function ( $page, $args = array() ) {
			return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
		};

		$n = $c( "status = 'nuevo'" );
		$rows[] = array( 'nuevo', 'Esperan revisión de su web', $n, 'Se revisan ' . (int) $s['scan_batch'] . ' por ciclo de 5 minutos (los que no tienen web, al instante). Si se acumulan, sube «Webs a revisar por ciclo» en Ajustes → Fuentes.', $link( 'olzp-ajustes' ) . '#t-fuentes' );

		$n = $c( "status = 'revision_scraper'" );
		if ( $n ) {
			$rows[] = array( 'revision', 'Del teléfono, esperando que los apruebes', $n, 'Activaste «Revisar yo antes» en Teléfono. Márcalos en Prospectos y pulsa Diagnosticar, o desactiva esa opción.', $link( 'olzp-prospectos', array( 'status' => 'revision_scraper' ) ) );
		}

		$n = $c( "status = 'escaneado' AND email <> '' AND audit_at IS NULL" );
		$rows[] = array( 'diagnostico', 'Tienen correo, esperan su diagnóstico', $n, 'Se preparan ' . (int) $s['audits_per_tick'] . ' por ciclo. Si alguno espera más de 3 horas, se le escribe igual. Puedes subir «Diagnósticos por ciclo» en Ajustes → Auditoría.', $link( 'olzp-ajustes' ) . '#t-auditoria' );

		$n = $c( "status = 'escaneado' AND email <> '' AND audit_at IS NOT NULL" );
		$rows[] = array( 'listos', 'Listos para redactar el correo', $n, 'Se redactan en el próximo ciclo.', '' );

		$pend = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status = 'pendiente' AND step = 1" );
		if ( $pend || 'auto' !== $s['mode'] ) {
			$rows[] = array( 'aprobar', 'Correos esperando tu aprobación', $pend, 'Estás en modo «Con aprobación». Apruébalos en Correos o cambia a modo automático en Ajustes → Envío.', $link( 'olzp-cola', array( 'tab' => 'pendiente' ) ) );
		}

		$ready = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $q WHERE status = 'aprobado' AND step = 1 AND send_after <= %s", olzp_now() ) );
		if ( $sent >= $limit ) {
			$why = 'Hoy ya salieron ' . $sent . ' de ' . $limit . '. Siguen mañana.' . ( $limit < (int) $s['daily_limit'] ? ' El calentamiento sube 20 por día hasta tu meta de ' . (int) $s['daily_limit'] . '.' : '' );
		} elseif ( ! olzp_in_send_window() ) {
			$why = olzp_window_note();
		} else {
			$why = 'Salen repartidos en el horario, hasta ' . $limit . ' hoy (van ' . $sent . ').' . ( $limit < (int) $s['daily_limit'] ? ' Calentamiento: sube 20 por día hasta ' . (int) $s['daily_limit'] . '.' : '' );
		}
		$rows[] = array( 'cola', 'Correos en cola para salir', $ready, $why, $link( 'olzp-ajustes' ) . '#t-envio' );

		$mobile_on = (bool) get_option( 'olzp_mobile_key_hash' );
		$serper    = '' !== trim( (string) $s['serper_key'] );
		$n         = $c( function_exists( 'olzp_enrich_where' ) ? olzp_enrich_where() : "status IN ('sin_contacto','correo_invalido') AND enriched_at IS NULL" );
		if ( $s['enrich_enabled'] && ( $serper || $mobile_on ) ) {
			$why = 'Se busca su correo en Google ' . ( $serper ? 'con Serper' : 'desde el teléfono, intercalado con las búsquedas de Maps' ) . '. Hasta 3 intentos por negocio, cada uno distinto: correo y contacto, correos de Gmail/Hotmail con su nombre, y sus redes.';
		} else {
			$why = 'Nadie está buscando su correo: conecta el teléfono o agrega una clave de Serper en Ajustes → Fuentes.';
		}
		$rows[] = array( 'buscar_correo', 'Sin correo, buscándolo en Google', $n, $why, '' );

		$done = "status IN ('sin_contacto','correo_invalido') AND enriched_at IS NOT NULL" . ( function_exists( 'olzp_enrich_where' ) ? ' AND NOT ( ' . olzp_enrich_where() . ' )' : '' );
		$n    = $c( $done );
		$wa   = $c( $done . " AND phone <> ''" );
		$rows[] = array( 'whatsapp', 'Sin correo (ya se buscó): solo WhatsApp', $n, $wa . ' tienen teléfono. Escríbeles desde la app del teléfono: botón «WhatsApp de hoy» (' . (int) $s['wa_daily'] . ' por día, ya con el mensaje y su diagnóstico).', $link( 'olzp-prospectos', array( 'status' => 'sin_contacto' ) ) );

		$n = $c( "status = 'sin_oportunidad'" );
		$rows[] = array( 'omitidos', 'Omitidos: su web está bien', $n, 'Su puntaje quedó por debajo de ' . (int) $s['min_score'] . '. Si quieres escribirles igual, baja el «Puntaje mínimo» en Ajustes → Envío.', '' );

		return $rows;
	}
}

if ( ! function_exists( 'olzp_hot_lead' ) ) {
	/**
	 * «Llámalo hoy»: avisa una sola vez cuando un prospecto muestra interés (vio el diagnóstico 2+ veces
	 * o abrió los correos 3+ veces) y todavía no respondió.
	 */
	function olzp_hot_lead( $pid, $reason ) {
		global $wpdb;
		$p = olzp_get_prospect( $pid );
		if ( ! $p || in_array( $p['status'], array( 'respondio', 'cliente', 'baja', 'rebote', 'descartado' ), true ) ) {
			return false;
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . olzp_table( 'events' ) . " WHERE prospect_id = %d AND type = 'caliente'", $pid ) ) ) {
			return false;
		}
		olzp_event( $pid, 'caliente', $reason . ': buen momento para llamarlo' );
		if ( function_exists( 'olzp_phone_alert' ) ) {
			olzp_phone_alert( $pid, '🔥 Llámalo hoy: ' . $p['name'], $reason . '.', 'llamar' );
		}
		olzp_log( '🔥 ' . $p['name'] . ': ' . $reason . '. Llámalo hoy.' );
		olzp_notify(
			'view',
			'🔥 Llámalo hoy: ' . $p['name'],
			array(
				$reason . '.',
				trim( $p['category'] . ' · ' . $p['city'], ' ·' ),
				$p['phone'] ? 'Teléfono: ' . $p['phone'] : '',
				$p['email'] ? 'Correo: ' . $p['email'] : '',
			),
			$p['phone'] ? olzp_wa_link( $p['phone'], 'Hola, ' . $p['name'] . '. Le escribo de ' . olzp_brand( 'name' ) . ' ' . olzp_brand( 'about' ) . '. ¿Tiene 10 minutos para conversarlo?' ) : olzp_audit_url( $p )
		);
		return true;
	}
}

if ( ! function_exists( 'olzp_hot_leads' ) ) {
	/**
	 * Interesados de los últimos días que aún no respondieron (para «A quién llamar hoy»).
	 */
	function olzp_hot_leads( $days = 5, $limit = 10 ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - $days * DAY_IN_SECONDS );
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.*, MAX(e.created_at) AS hot_at FROM ' . olzp_table( 'events' ) . ' e JOIN ' . olzp_table( 'prospects' ) . " p ON p.id = e.prospect_id WHERE e.type = 'caliente' AND e.created_at >= %s AND p.status NOT IN ('respondio','cliente','baja','rebote','descartado') GROUP BY p.id ORDER BY hot_at DESC LIMIT %d",
				$since,
				$limit
			),
			ARRAY_A
		);
	}
}

if ( ! function_exists( 'olzp_daily_summary' ) ) {
	/**
	 * Resumen del día por Telegram o correo, una vez al día a la hora elegida.
	 */
	function olzp_daily_summary( $force = false ) {
		global $wpdb;
		$s     = olzp_get_settings();
		$today = current_time( 'Y-m-d' );
		if ( ! $force && ( ! $s['daily_summary'] || (int) current_time( 'G' ) < (int) $s['summary_hour'] || get_option( 'olzp_summary_sent' ) === $today ) ) {
			return false;
		}
		update_option( 'olzp_summary_sent', $today, false );
		$from  = $today . ' 00:00:00';
		$ev    = olzp_table( 'events' );
		$pt    = olzp_table( 'prospects' );
		$count = function ( $type ) use ( $wpdb, $ev, $from ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT prospect_id) FROM $ev WHERE type = %s AND created_at >= %s", $type, $from ) );
		};
		$found   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $pt WHERE created_at >= %s", $from ) );
		$sent    = olzp_sent_today();
		$lines   = array(
			'Negocios encontrados: ' . $found,
			'Correos enviados: ' . $sent . ' de ' . olzp_daily_limit(),
			'Abrieron el correo: ' . $count( 'abierto' ),
			'Vieron su diagnóstico: ' . $count( 'diagnostico' ),
			'Respondieron: ' . $count( 'respondio' ) . ' · escribieron en el diagnóstico: ' . $count( 'formulario' ),
		);
		$hot = olzp_hot_leads( 2, 8 );
		if ( $hot ) {
			$lines[] = '';
			$lines[] = '🔥 Para llamar mañana:';
			foreach ( $hot as $h ) {
				$lines[] = '• ' . $h['name'] . ( $h['phone'] ? ' — ' . $h['phone'] : '' );
			}
		}
		$ready   = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . olzp_table( 'queue' ) . " WHERE status = 'aprobado' AND step = 1" );
		$lines[] = '';
		$lines[] = 'En cola para mañana: ' . $ready . ' correos.';
		$title   = '📊 Resumen de hoy · ' . olzp_brand( 'product' );
		$ok      = olzp_notify( 'test', $title, $lines, admin_url( 'admin.php?page=olzp' ) );
		if ( ! $ok && ! is_email( $s['notify_email'] ) ) {
			$to = is_email( $s['reply_to'] ) ? $s['reply_to'] : get_option( 'admin_email' );
			$ok = wp_mail( $to, '[' . olzp_brand( 'product' ) . '] ' . $title, implode( "\n", $lines ) );
		}
		return (bool) $ok;
	}
}

if ( ! function_exists( 'olzp_smtp_presets' ) ) {
	function olzp_smtp_presets() {
		return array(
			'hosting' => array( 'Tu hosting (premium345.web-hosting.com)', 'premium345.web-hosting.com', 465, 'ssl', 'include:spf.web-hosting.com' ),
			'brevo' => array( 'Brevo (300 gratis al día)', 'smtp-relay.brevo.com', 587, 'tls', 'include:spf.brevo.com' ),
			'ses'   => array( 'Amazon SES', 'email-smtp.us-east-1.amazonaws.com', 587, 'tls', 'include:amazonses.com' ),
			'gmail' => array( 'Google Workspace', 'smtp.gmail.com', 587, 'tls', 'include:_spf.google.com' ),
			'otro'  => array( 'Otro SMTP (el de tu hosting, Zoho…)', '', 587, 'tls', '' ),
		);
	}
}

if ( ! function_exists( 'olzp_smtp_apply' ) ) {
	/**
	 * Envía por el SMTP configurado (Brevo, SES…) en vez del correo del hosting. Solo correos del plugin.
	 */
	function olzp_smtp_apply( $phpmailer ) {
		if ( ! empty( $GLOBALS['olzp_mbox'] ) && function_exists( 'olzp_mailbox_smtp' ) && olzp_mailbox_smtp( $phpmailer, $GLOBALS['olzp_mbox'] ) ) {
			return;
		}
		$s = olzp_get_settings();
		if ( empty( $s['smtp_enabled'] ) || '' === trim( (string) $s['smtp_host'] ) ) {
			return;
		}
		$phpmailer->isSMTP();
		$phpmailer->Host       = trim( (string) $s['smtp_host'] );
		$phpmailer->Port       = (int) $s['smtp_port'] ? (int) $s['smtp_port'] : 587;
		$phpmailer->SMTPAuth   = '' !== trim( (string) $s['smtp_user'] );
		$phpmailer->Username   = trim( (string) $s['smtp_user'] );
		$phpmailer->Password   = (string) $s['smtp_pass'];
		$phpmailer->SMTPSecure = in_array( $s['smtp_secure'], array( 'tls', 'ssl' ), true ) ? $s['smtp_secure'] : '';
		$phpmailer->Timeout    = 20;
	}
}

if ( ! function_exists( 'olzp_dns_txt' ) ) {
	/**
	 * Registros TXT de un nombre (o [] si no hay). Se puede reemplazar en pruebas.
	 */
	function olzp_dns_txt( $host ) {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return array();
		}
		$r   = @dns_get_record( $host, DNS_TXT );
		$out = array();
		foreach ( is_array( $r ) ? $r : array() as $row ) {
			$out[] = isset( $row['txt'] ) ? (string) $row['txt'] : ( isset( $row['entries'] ) ? implode( '', (array) $row['entries'] ) : '' );
		}
		if ( ! $out ) {
			// DKIM de Brevo y otros va como CNAME: si existe, cuenta.
			$c = @dns_get_record( $host, DNS_CNAME );
			foreach ( is_array( $c ) ? $c : array() as $row ) {
				if ( ! empty( $row['target'] ) ) {
					$out[] = 'cname:' . $row['target'];
				}
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_domain_health' ) ) {
	/**
	 * Semáforo de SPF, DKIM y DMARC del dominio remitente. Cada uno: [estado ok|warn|bad, texto, cómo arreglarlo].
	 */
	function olzp_domain_health( $force = false ) {
		$s      = olzp_get_settings();
		$from   = is_email( $s['from_email'] ) ? $s['from_email'] : '';
		$domain = $from ? strtolower( substr( strrchr( $from, '@' ), 1 ) ) : '';
		if ( ! $domain ) {
			return array( 'domain' => '', 'checks' => array() );
		}
		$key = 'olzp_dns_' . md5( $domain . '|' . $s['smtp_enabled'] . '|' . $s['smtp_host'] );
		$hit = $force ? false : get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$checks = array();
		// SPF
		$spf = '';
		foreach ( olzp_dns_txt( $domain ) as $t ) {
			if ( 0 === stripos( trim( $t ), 'v=spf1' ) ) {
				$spf = $t;
			}
		}
		$need = '';
		if ( ! empty( $s['smtp_enabled'] ) ) {
			foreach ( olzp_smtp_presets() as $pr ) {
				if ( $pr[1] && $pr[4] && false !== stripos( (string) $s['smtp_host'], $pr[1] ) ) {
					$need = $pr[4];
				}
			}
		}
		if ( ! $spf ) {
			$checks['spf'] = array( 'bad', 'SPF: no tiene', 'En cPanel → Correo → Entregabilidad del correo, pulsa «Reparar» en SPF' . ( $need ? ' y agrega «' . $need . '»' : '' ) . '.' );
		} elseif ( $need && false === stripos( $spf, str_replace( 'include:', '', $need ) ) ) {
			$checks['spf'] = array( 'warn', 'SPF: existe, pero no autoriza a tu servicio de envío', 'Agrega «' . $need . '» a tu registro SPF: ' . $spf );
		} else {
			$checks['spf'] = array( 'ok', 'SPF: correcto', $spf );
		}
		// DKIM: selectores comunes (cPanel, Brevo, Google, Microsoft, Zoho, SES vía CNAME).
		$dkim = '';
		foreach ( array( 'default', 'mail', 'brevo1', 'brevo2', 'google', 'selector1', 'selector2', 'zoho', 'zmail', 'k1', 's1', 'dkim' ) as $sel ) {
			foreach ( olzp_dns_txt( $sel . '._domainkey.' . $domain ) as $t ) {
				if ( false !== stripos( $t, 'v=DKIM1' ) || false !== stripos( $t, 'p=' ) || 0 === strpos( $t, 'cname:' ) ) {
					$dkim = $sel;
					break 2;
				}
			}
		}
		$checks['dkim'] = $dkim ? array( 'ok', 'DKIM: correcto (' . $dkim . ')', 'Tus correos van firmados.' ) : array( 'bad', 'DKIM: no lo encontramos', 'En cPanel → Correo → Entregabilidad del correo, pulsa «Reparar» en DKIM' . ( ! empty( $s['smtp_enabled'] ) ? ', y en tu servicio de envío (Brevo/SES) copia los registros DKIM que te da' : '' ) . '.' );
		// DMARC
		$dmarc = '';
		foreach ( olzp_dns_txt( '_dmarc.' . $domain ) as $t ) {
			if ( 0 === stripos( trim( $t ), 'v=DMARC1' ) ) {
				$dmarc = $t;
			}
		}
		$checks['dmarc'] = $dmarc ? array( 'ok', 'DMARC: correcto', $dmarc ) : array( 'warn', 'DMARC: no tiene', 'Crea en tu DNS un registro TXT con nombre «_dmarc» y valor «v=DMARC1; p=none; rua=mailto:' . $from . '». Gmail y Yahoo lo exigen para envíos en cantidad.' );
		$out = array( 'domain' => $domain, 'checks' => $checks );
		set_transient( $key, $out, 12 * HOUR_IN_SECONDS );
		return $out;
	}
}

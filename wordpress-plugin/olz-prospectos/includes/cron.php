<?php
/**
 * Motor automático: cada 5 minutos busca, diagnostica, encola y envía.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'cron_schedules', 'olzp_cron_schedules' );
if ( ! function_exists( 'olzp_cron_schedules' ) ) {
	function olzp_cron_schedules( $schedules ) {
		$schedules['olzp_5min'] = array(
			'interval' => 300,
			'display'  => 'Cada 5 minutos (OLZ Prospectos)',
		);
		return $schedules;
	}
}

if ( ! function_exists( 'olzp_schedule_cron' ) ) {
	function olzp_schedule_cron() {
		if ( ! wp_next_scheduled( 'olzp_tick' ) ) {
			wp_schedule_event( time() + 60, 'olzp_5min', 'olzp_tick' );
		}
	}
}
add_action( 'init', 'olzp_schedule_cron' );
add_action( 'olzp_tick', 'olzp_tick' );

if ( ! function_exists( 'olzp_tick' ) ) {
	function olzp_tick() {
		global $wpdb;
		if ( get_transient( 'olzp_tick_lock' ) ) {
			return;
		}
		set_transient( 'olzp_tick_lock', time(), 4 * MINUTE_IN_SECONDS );
		olzp_live( 'inicio', 'Empezando un ciclo' );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 240 );
		}
		$start = time();

		try {
			// 0. Enviar primero: es lo que trae clientes. Antes iba al final y, con muchos diagnósticos
			// pendientes, el ciclo se quedaba sin tiempo y no salía ningún correo.
			olzp_send_due();

			// 1. Buscar: un paso por campaña activa con trabajo pendiente (máx. 3 por vuelta).
			$campaigns = $wpdb->get_results( 'SELECT * FROM ' . olzp_table( 'campaigns' ) . ' WHERE active = 1 ORDER BY last_run IS NULL DESC, last_run ASC LIMIT 20', ARRAY_A );
			$ran       = 0;
			foreach ( $campaigns as $c ) {
				if ( $ran >= 3 || time() - $start > 90 ) {
					break;
				}
				if ( olzp_campaign_pending( $c ) ) {
					olzp_run_campaign( (int) $c['id'] );
					$ran++;
				}
			}

			// 2. Diagnosticar webs nuevas.
			$batch = max( 1, (int) olzp_setting( 'scan_batch' ) );
			$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . olzp_table( 'prospects' ) . " WHERE status = 'nuevo' ORDER BY reviews DESC, id ASC LIMIT %d", $batch ) );
			foreach ( $ids as $id ) {
				if ( time() - $start > 110 ) {
					break;
				}
				olzp_scan_prospect( (int) $id );
			}

			// 3. Preparar auditorías visuales (PageSpeed + captura).
			if ( time() - $start < 150 ) {
				olzp_audit_due( max( 1, (int) olzp_setting( 'audits_per_tick' ) ), $start + 180 );
			}

			// 3a. Capturas de los trabajos de muestra que faltan (una vez; luego no gasta nada).
			if ( time() - $start < 160 && olzp_setting( 'audit_enabled' ) ) {
				olzp_portfolio_capture( 2 );
			}

			// 3b. Buscar en Google el correo, la web o las redes de los que no tienen correo.
			if ( time() - $start < 170 ) {
				olzp_enrich_due( max( 1, (int) olzp_setting( 'enrich_per_tick' ) ), $start + 190 );
			}

			// 3b. Correos probables (info@su-dominio) para negocios con web propia sin correo.
			if ( function_exists( 'olzp_guess_due' ) && time() - $start < 195 ) {
				olzp_guess_due( 10 );
			}

			// 4. Encolar los que tienen correo, oportunidad y auditoría lista.
			if ( olzp_setting( 'auto_enqueue' ) ) {
				olzp_live( 'encolando', 'Redactando correos para los prospectos listos' );
				$queued = olzp_auto_enqueue( 20 );
				if ( $queued ) {
					olzp_log( $queued . ' correo(s) nuevos en la cola.' );
				}
			}

			// 5. (Los envíos van al principio del ciclo.)

			// 5b. Recordatorios que vencieron: aviso al teléfono.
			if ( function_exists( 'olzp_reminders_due' ) ) {
				olzp_reminders_due();
			}

			// 6. Revisar respuestas y rebotes cada 10 min (avisa al instante).
			if ( ! get_transient( 'olzp_imap_recent' ) ) {
				set_transient( 'olzp_imap_recent', 1, 10 * MINUTE_IN_SECONDS );
				olzp_imap_check();
			}

			// 6b. Resumen del día (una vez, a la hora elegida).
			olzp_daily_summary();
			if ( function_exists( 'olzp_weekly_send' ) ) {
				olzp_weekly_send();
			}

			// 7. Mantener el registro corto.
			$log = olzp_table( 'log' );
			$max = (int) $wpdb->get_var( "SELECT MAX(id) FROM $log" );
			if ( $max > 1000 ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM $log WHERE id < %d", $max - 1000 ) );
			}
			update_option( 'olzp_last_tick', olzp_now(), false );
			olzp_live( 'espera', 'Ciclo terminado' );
		} catch ( \Throwable $e ) {
			olzp_log( 'Error en el ciclo automático: ' . $e->getMessage(), 'error' );
		}

		delete_transient( 'olzp_tick_lock' );
	}
}

if ( ! function_exists( 'olzp_live_labels' ) ) {
	function olzp_live_labels() {
		return array(
			'inicio'         => 'Arrancando un ciclo',
			'buscando'       => 'Buscando negocios',
			'diagnosticando' => 'Revisando webs',
			'auditando'      => 'Preparando diagnósticos',
			'enriqueciendo'  => 'Buscando correos en Google',
			'encolando'      => 'Redactando correos',
			'enviando'       => 'Enviando correos',
			'respuestas'     => 'Revisando respuestas',
		);
	}
}

if ( ! function_exists( 'olzp_live_payload' ) ) {
	/**
	 * Estado en vivo para el panel: qué hace ahora, contadores de hoy y actividad nueva.
	 */
	function olzp_live_payload( $after_id = 0 ) {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$q     = olzp_table( 'queue' );
		$lt    = olzp_table( 'log' );
		$s     = olzp_get_settings();
		$live  = get_transient( 'olzp_live' );
		$live  = is_array( $live ) ? $live : array( 'stage' => 'espera', 'text' => '', 'at' => 0 );
		$lock  = get_transient( 'olzp_tick_lock' );
		$today = current_time( 'Y-m-d' ) . ' 00:00:00';
		$now   = time();

		$sent   = olzp_sent_today();
		$limit  = olzp_daily_limit();
		$ready  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status = 'aprobado'" );
		$pend   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status = 'pendiente'" );
		$window = olzp_in_send_window();
		$next   = function_exists( 'wp_next_scheduled' ) ? (int) wp_next_scheduled( 'olzp_tick' ) : 0;
		$last   = (string) get_option( 'olzp_last_tick' );
		$labels = olzp_live_labels();

		$running = $lock && isset( $labels[ $live['stage'] ] ) && ( $now - (int) $live['at'] ) < 300;
		if ( $running ) {
			$state = 'trabajando';
			$label = $labels[ $live['stage'] ];
			$text  = $live['text'];
		} else {
			$state = 'espera';
			$label = 'En espera';
			$mins  = $next ? max( 0, (int) ceil( ( $next - $now ) / 60 ) ) : 0;
			$text  = $next ? ( $mins ? 'Próximo ciclo en ' . $mins . ' min.' : 'El próximo ciclo arranca en segundos.' ) : '';
			if ( $last && ( strtotime( current_time( 'mysql' ) ) - strtotime( $last ) ) > 20 * MINUTE_IN_SECONDS ) {
				$state = 'detenido';
				$label = 'El motor no ha corrido hace rato';
				$text  = 'Último ciclo: ' . $last . '. Configura el cron del servidor o toca «Ejecutar un ciclo ahora».';
			}
		}

		if ( get_option( 'olzp_send_paused' ) ) {
			$send_note = 'Envíos en pausa (desde el teléfono): ningún correo sale hasta que los reanudes.';
		} elseif ( $sent >= $limit ) {
			$send_note = 'Límite diario alcanzado (' . $sent . '/' . $limit . '): los correos siguen mañana.';
		} elseif ( ! $window ) {
			$send_note = olzp_window_note();
		} else {
			$send_note = 'Enviando en horario: ' . $sent . ' de ' . $limit . ' hoy.';
		}
		if ( $pend ) {
			$send_note .= ' ' . $pend . ' esperan tu aprobación.';
		}
		$g_used = olzp_google_count_today();
		$g_max  = olzp_google_daily_max();
		$usage  = 'Google: ' . $g_used . '/' . $g_max . ' consultas hoy' . ( get_transient( 'olzp_google_quota_' . current_time( 'Ymd' ) ) ? ' (tope de Google Cloud alcanzado, sigue mañana)' : '' );
		$usage .= ' (mes: ' . olzp_google_count_month() . '/' . olzp_google_month_max() . ')';
		if ( trim( (string) $s['serper_key'] ) ) {
			$usage .= ' · Serper: ' . olzp_serper_count_today() . '/' . (int) $s['serper_daily_max'];
		}
		$phone = function_exists( 'olzp_mobile_summary' ) ? olzp_mobile_summary() : '';
		if ( $phone ) {
			$usage .= ' · ' . $phone;
		}

		$where = $after_id > 0 ? $wpdb->prepare( 'WHERE id > %d', $after_id ) : '';
		$rows  = $wpdb->get_results( "SELECT id, level, message, created_at FROM $lt $where ORDER BY id DESC LIMIT 25", ARRAY_A );
		$logs  = array();
		foreach ( $rows as $r ) {
			$logs[] = array(
				'id'      => (int) $r['id'],
				'level'   => $r['level'],
				'message' => $r['message'],
				'time'    => substr( $r['created_at'], 11, 5 ),
			);
		}
		$max_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM $lt" );

		return array(
			'state'         => $state,
			'stage'         => $running ? $live['stage'] : 'espera',
			'label'         => $label,
			'text'          => $text,
			'meta'          => $send_note . ' · ' . $usage . ( $last ? ' · Último ciclo: ' . substr( $last, 11, 5 ) : '' ),
			'google_full'   => trim( (string) $s['google_key'] ) && ( $g_used >= $g_max || olzp_google_count_month() >= olzp_google_month_max() ),
			'found_today'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE created_at >= %s", $today ) ),
			'scanned_today' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE scanned_at >= %s", $today ) ),
			'sent_today'    => $sent . ' / ' . $limit,
			'queue_ready'   => $ready,
			'logs'          => $logs,
			'last_id'       => $max_id,
		);
	}
}

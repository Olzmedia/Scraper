<?php
/**
 * «Hoy»: a quién contactar, en orden, con todo listo para hacerlo en un toque.
 * La misma lista la usan la página de WordPress y la app del teléfono.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_today_kinds' ) ) {
	/**
	 * Tipos de contacto, en orden de prioridad: [etiqueta, color, botones de resultado].
	 */
	function olzp_today_kinds() {
		return array(
			'acepto'      => array(
				'label'   => '¡Aceptó tu propuesta!',
				'color'   => '#D99A00',
				'actions' => array(
					array( 'ganado', 'Ya empezamos', 'main' ),
					array( 'atendido', 'Ya le escribí', '' ),
					array( 'perdido', 'Se cayó', 'bad' ),
				),
			),
			'respondio'   => array(
				'label'   => 'Te respondió',
				'color'   => '#22A06B',
				'actions' => array(
					array( 'propuesta', 'Le envié propuesta', 'main' ),
					array( 'atendido', 'Ya lo atendí', '' ),
					array( 'no_interesa', 'No le interesa', 'bad' ),
				),
			),
			'recordatorio' => array(
				'label'   => 'Recordatorio',
				'color'   => '#7B61FF',
				'actions' => array(
					array( 'hecho', 'Hecho', 'main' ),
					array( 'manana', 'Recordar mañana', '' ),
					array( 'no_interesa', 'No le interesa', 'bad' ),
				),
			),
			'llamar'      => array(
				'label'   => 'Llámalo hoy',
				'color'   => '#F07820',
				'actions' => array(
					array( 'interesado', 'Le interesa', 'main' ),
					array( 'no_contesta', 'No contestó', '' ),
					array( 'no_interesa', 'No le interesa', 'bad' ),
				),
			),
			'seguimiento' => array(
				'label'   => 'Seguimiento de propuesta',
				'color'   => '#2B59C3',
				'actions' => array(
					array( 'ganado', 'Ganado', 'main' ),
					array( 'seguimiento', 'Le hice seguimiento', '' ),
					array( 'perdido', 'Perdido', 'bad' ),
				),
			),
			'whatsapp'    => array(
				'label'   => 'Primer mensaje por WhatsApp',
				'color'   => '#25D366',
				'actions' => array(
					array( 'wa_enviado', 'Enviado', 'main' ),
					array( 'saltar', 'Saltar', '' ),
					array( 'no_wa', 'No tiene WhatsApp', 'bad' ),
				),
			),
		);
	}
}

if ( ! function_exists( 'olzp_today_postponed' ) ) {
	/**
	 * Prospectos que se pospusieron hoy («No contestó», «Saltar»): no salen hasta mañana.
	 */
	function olzp_today_postponed() {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 20 * HOUR_IN_SECONDS );
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT prospect_id FROM ' . olzp_table( 'events' ) . " WHERE type = 'pospuesto' AND created_at >= %s", $since ) ) );
	}
}

if ( ! function_exists( 'olzp_today_item' ) ) {
	function olzp_today_item( $p, $kind, $reason ) {
		$kinds = olzp_today_kinds();
		$name  = $p['name'];
		$texts = array(
			'acepto'      => 'Hola, ' . $name . '. ¡Gracias por aceptar la propuesta! Le escribo para coordinar el inicio. ¿Cuándo le queda bien una llamada corta?',
			'recordatorio' => 'Hola, ' . $name . '. Le escribo de ' . olzp_brand( 'name' ) . ', como quedamos. ¿Tiene un momento para conversar?',
			'respondio'   => 'Hola, ' . $name . '. Gracias por responder, le escribo de ' . olzp_brand( 'name' ) . ' ' . olzp_brand( 'about' ) . '. ¿Le parece si lo conversamos?',
			'llamar'      => 'Hola, ' . $name . '. Le escribo de ' . olzp_brand( 'name' ) . ' ' . olzp_brand( 'about' ) . '. ¿Tiene 10 minutos para conversarlo?',
			'seguimiento' => 'Hola, ' . $name . '. ¿Pudo revisar la propuesta que le envié? Quedo atento a cualquier duda.',
			'whatsapp'    => '',
		);
		$text = 'whatsapp' === $kind ? trim( olzp_render_template( (string) olzp_setting( 'wa_template' ), olzp_message_vars( $p ) ) ) : $texts[ $kind ];
		$tel  = preg_replace( '/[^\d+]/', '', (string) $p['phone'] );
		return array(
			'id'      => (int) $p['id'],
			'kind'    => $kind,
			'label'   => $kinds[ $kind ]['label'],
			'color'   => $kinds[ $kind ]['color'],
			'name'    => (string) $name,
			'place'   => trim( $p['category'] . ' · ' . $p['city'], ' ·' ),
			'reason'  => (string) $reason,
			'phone'   => (string) $p['phone'],
			'email'   => (string) $p['email'],
			'wa'      => $p['phone'] ? olzp_wa_link( $p['phone'], $text, $p['country'] ) : '',
			'tel'     => $tel ? 'tel:' . ( 0 === strpos( $tel, '+' ) ? $tel : '+' . olzp_wa_digits( $p['phone'], $p['country'] ) ) : '',
			'mailto'  => $p['email'] ? 'mailto:' . $p['email'] . '?subject=' . rawurlencode( 'Re: ' . ( olzp_is_web_brand() ? 'diagnóstico de ' : olzp_brand_offer( $p )['name'] . ' para ' ) . $name ) : '',
			// Molivoco e ilpedido no mandan diagnóstico de web: no se muestra ese enlace.
			'audit'   => ! empty( $p['audit_slug'] ) && olzp_is_web_brand() ? ( function_exists( 'olzp_owner_url' ) ? olzp_owner_url( olzp_audit_url( $p ) ) : olzp_audit_url( $p ) ) : '',
			'value'   => (float) ( isset( $p['deal_value'] ) ? $p['deal_value'] : 0 ),
			'replies' => 'respondio' === $kind && function_exists( 'olzp_quick_replies' ) ? olzp_quick_replies( $p ) : array(),
			'propose' => in_array( $kind, array( 'respondio', 'llamar', 'seguimiento' ), true ),
			'proposal' => function_exists( 'olzp_proposal' ) && olzp_proposal( $p ) ? ( function_exists( 'olzp_owner_url' ) ? olzp_owner_url( olzp_proposal_url( $p ) ) : olzp_proposal_url( $p ) ) : '',
			'actions' => array_map(
				function ( $a ) {
					return array( 'key' => $a[0], 'label' => $a[1], 'style' => $a[2] );
				},
				$kinds[ $kind ]['actions']
			),
		);
	}
}

if ( ! function_exists( 'olzp_today_items' ) ) {
	/**
	 * La lista de hoy, en orden de prioridad.
	 */
	function olzp_today_items() {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$ev    = olzp_table( 'events' );
		$skip  = olzp_today_postponed();
		$seen  = array();
		$items = array();
		$last  = function ( $pid, $types ) use ( $wpdb, $ev ) {
			$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			return $wpdb->get_row( $wpdb->prepare( "SELECT type, info, created_at FROM $ev WHERE prospect_id = %d AND type IN ($in) ORDER BY id DESC LIMIT 1", array_merge( array( (int) $pid ), $types ) ), ARRAY_A );
		};

		// 0. Aceptaron la propuesta y aún no les escribes.
		$rows = $wpdb->get_results( "SELECT * FROM $t WHERE status IN ('negociando','propuesta') AND proposal LIKE '%\"accepted\":\"2%' ORDER BY updated_at DESC LIMIT 30", ARRAY_A );
		foreach ( $rows as $p ) {
			$acc  = $last( $p['id'], array( 'acepto' ) );
			$done = $last( $p['id'], array( 'atendido' ) );
			if ( ! $acc || ( $done && $done['created_at'] >= $acc['created_at'] ) || in_array( (int) $p['id'], $skip, true ) ) {
				continue;
			}
			$items[] = olzp_today_item( $p, 'acepto', $acc['info'] );
			$seen[ (int) $p['id'] ] = 1;
		}

		// 1. Te respondieron y aún no los atiendes.
		$rows = $wpdb->get_results( "SELECT * FROM $t WHERE status = 'respondio' ORDER BY replied_at DESC, updated_at DESC LIMIT 50", ARRAY_A );
		foreach ( $rows as $p ) {
			$done = $last( $p['id'], array( 'atendido' ) );
			$resp = $last( $p['id'], array( 'respondio', 'formulario' ) );
			if ( $done && ( ! $resp || $done['created_at'] >= $resp['created_at'] ) ) {
				continue;
			}
			if ( in_array( (int) $p['id'], $skip, true ) ) {
				continue;
			}
			$why = $resp ? $resp['info'] : 'Respondió tu correo';
			$items[] = olzp_today_item( $p, 'respondio', $why );
			$seen[ (int) $p['id'] ] = 1;
		}

		// 1b. Recordatorios que ya vencieron.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE remind_at IS NOT NULL AND remind_at <= %s AND status NOT IN ('baja','descartado','perdido') ORDER BY remind_at ASC LIMIT 30", olzp_now() ), ARRAY_A );
		foreach ( $rows as $p ) {
			if ( isset( $seen[ (int) $p['id'] ] ) ) {
				continue;
			}
			$why     = '⏰ ' . ( function_exists( 'olzp_remind_label' ) ? ucfirst( olzp_remind_label( $p['remind_at'] ) ) : $p['remind_at'] ) . ( '' !== (string) $p['remind_note'] ? ' · ' . $p['remind_note'] : '' );
			$items[] = olzp_today_item( $p, 'recordatorio', $why );
			$seen[ (int) $p['id'] ] = 1;
		}

		// 2. Mostraron interés (🔥) y no han respondido.
		foreach ( function_exists( 'olzp_hot_leads' ) ? olzp_hot_leads( 7, 30 ) : array() as $p ) {
			if ( isset( $seen[ (int) $p['id'] ] ) || in_array( (int) $p['id'], $skip, true ) ) {
				continue;
			}
			$tries = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $ev WHERE prospect_id = %d AND type = 'pospuesto' AND info LIKE %s", $p['id'], 'No contestó%' ) );
			if ( $tries >= 3 ) {
				continue;
			}
			$hot = $last( $p['id'], array( 'caliente' ) );
			$items[] = olzp_today_item( $p, 'llamar', $hot ? preg_replace( '/: buen momento para llamarlo$/', '', $hot['info'] ) : 'Mostró interés' );
			$seen[ (int) $p['id'] ] = 1;
		}

		// 3. Propuestas sin movimiento hace 3 días o más.
		$old  = gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 3 * DAY_IN_SECONDS );
		// Si abrió la propuesta después de tu último movimiento, sale de una vez (los que la vieron, primero).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status IN ('propuesta','negociando') AND ( updated_at < %s OR ( proposal_views > 0 AND proposal_viewed_at > updated_at ) ) ORDER BY ( proposal_views > 0 AND proposal_viewed_at > updated_at ) DESC, deal_value DESC, updated_at ASC LIMIT 30", $old ), ARRAY_A );
		foreach ( $rows as $p ) {
			if ( isset( $seen[ (int) $p['id'] ] ) || in_array( (int) $p['id'], $skip, true ) ) {
				continue;
			}
			$money = (float) $p['deal_value'] ? ' · ' . olzp_money( $p['deal_value'] ) : '';
			if ( (int) $p['proposal_views'] > 0 && $p['proposal_viewed_at'] > $p['updated_at'] ) {
				$why = ( (int) $p['proposal_views'] > 1 ? 'Vio tu propuesta ' . (int) $p['proposal_views'] . ' veces' : 'Abrió tu propuesta' ) . $money;
			} else {
				$days = max( 3, (int) floor( ( strtotime( olzp_now() ) - strtotime( $p['updated_at'] ) ) / DAY_IN_SECONDS ) );
				$why  = ( 'propuesta' === $p['status'] ? 'Le enviaste la propuesta' : 'En negociación' ) . ' hace ' . $days . ' días' . $money;
			}
			$items[] = olzp_today_item( $p, 'seguimiento', $why );
		}

		// 4. Negocios sin correo: primer mensaje por WhatsApp (hasta el máximo del día).
		$left = max( 0, (int) olzp_setting( 'wa_daily' ) - ( function_exists( 'olzp_wa_sent_today' ) ? olzp_wa_sent_today() : 0 ) );
		foreach ( $left && function_exists( 'olzp_wa_candidates' ) ? olzp_wa_candidates( $left ) : array() as $p ) {
			if ( function_exists( 'olzp_brand_offer' ) && 'none' === olzp_brand_offer( $p )['key'] ) {
				continue; // Nada que ofrecerle a ese rubro en esta marca.
			}
			if ( empty( $p['audit_slug'] ) || empty( $p['audit_at'] ) ) {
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
			$issues  = olzp_decode_issues( $p['issues'] );
			$why     = 'sin_web' === olzp_message_type( $issues ) ? 'No tiene web' : 'No encontramos su correo';
			$why    .= (int) $p['reviews'] ? ' · ★ ' . number_format( (float) $p['rating'], 1, ',', '' ) . ' (' . (int) $p['reviews'] . ' reseñas)' : '';
			$item    = olzp_today_item( $p, 'whatsapp', $why );
			if ( $item['wa'] ) {
				$items[] = $item;
			}
		}
		return $items;
	}
}

if ( ! function_exists( 'olzp_today_count' ) ) {
	/**
	 * Cuántos hay para hoy (guardado 2 minutos: se muestra en el menú y en la app).
	 */
	function olzp_today_count( $fresh = false ) {
		$c = $fresh ? false : get_transient( 'olzp_today_count' );
		if ( false === $c ) {
			$c = count( olzp_today_items() );
			set_transient( 'olzp_today_count', $c, 2 * MINUTE_IN_SECONDS );
		}
		return (int) $c;
	}
}

if ( ! function_exists( 'olzp_wa_log' ) ) {
	/** Tocaste WhatsApp para un negocio: queda en «WhatsApp enviados». Una vez por día y negocio. */
	function olzp_wa_log( $id, $why = '' ) {
		global $wpdb;
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		$done = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . olzp_table( 'events' ) . " WHERE prospect_id = %d AND type = 'whatsapp' AND created_at >= %s", $p['id'], current_time( 'Y-m-d' ) . ' 00:00:00' ) );
		if ( ! $done ) {
			olzp_event( $p['id'], 'whatsapp', 'Le escribiste por WhatsApp' . ( '' !== trim( (string) $why ) ? ' (' . trim( (string) $why ) . ')' : '' ) );
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_wa_undo' ) ) {
	/** «Lo marqué por error»: quita el último WhatsApp y, si era su primer contacto, lo devuelve a la lista. */
	function olzp_wa_undo( $id ) {
		global $wpdb;
		$p  = olzp_get_prospect( (int) $id );
		$ev = olzp_table( 'events' );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		$eid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $ev WHERE prospect_id = %d AND type = 'whatsapp' ORDER BY id DESC LIMIT 1", $p['id'] ) );
		if ( ! $eid ) {
			return 'No hay un WhatsApp para deshacer.';
		}
		$wpdb->delete( $ev, array( 'id' => $eid ) );
		$emails = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . olzp_table( 'queue' ) . " WHERE prospect_id = %d AND status = 'enviado'", $p['id'] ) );
		$more   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $ev WHERE prospect_id = %d AND type = 'whatsapp'", $p['id'] ) );
		if ( 'contactado' === $p['status'] && ! $emails && ! $more ) {
			olzp_update_prospect( $p['id'], array( 'status' => 'sin_contacto', 'contacted_at' => null ) );
		}
		olzp_event( $p['id'], 'nota', 'Deshiciste el WhatsApp (marcado por error)' );
		delete_transient( 'olzp_today_count' );
		return true;
	}
}

if ( ! function_exists( 'olzp_today_action' ) ) {
	/**
	 * Resultado de un contacto, en un toque. Devuelve true o un texto de error.
	 */
	function olzp_today_action( $id, $action ) {
		$p = olzp_get_prospect( (int) $id );
		if ( ! $p ) {
			return 'No existe ese negocio.';
		}
		delete_transient( 'olzp_today_count' );
		switch ( $action ) {
			case 'propuesta':
				olzp_sales_move( $id, 'propuesta' );
				olzp_event( $id, 'atendido', 'Le enviaste la propuesta' );
				return true;
			case 'atendido':
				olzp_event( $id, 'atendido', 'Lo atendiste' );
				return true;
			case 'hecho':
				olzp_remind_clear( $id );
				olzp_event( $id, 'atendido', 'Hiciste lo del recordatorio' );
				return true;
			case 'manana':
				return olzp_remind_set( $id, 'manana', $p['remind_note'] );
			case 'interesado':
				olzp_sales_move( $id, 'respondio' );
				olzp_event( $id, 'atendido', 'Hablaste con él: le interesa' );
				return true;
			case 'no_contesta':
				olzp_event( $id, 'pospuesto', 'No contestó: vuelve mañana' );
				return true;
			case 'no_interesa':
			case 'perdido':
				olzp_sales_move( $id, 'perdido' );
				return true;
			case 'ganado':
				olzp_sales_move( $id, 'cliente' );
				olzp_log( '🎉 Ganaste a ' . $p['name'] . '.' );
				return true;
			case 'seguimiento':
				olzp_event( $id, 'seguimiento', 'Le hiciste seguimiento a la propuesta' );
				olzp_update_prospect( $id, array() );
				return true;
			case 'wa_enviado':
				olzp_wa_log( $id, 'primer mensaje' );
				if ( in_array( $p['status'], array( 'sin_contacto', 'correo_invalido' ), true ) ) {
					olzp_update_prospect( $id, array( 'status' => 'contactado', 'contacted_at' => olzp_now() ) );
				}
				return true;
			case 'saltar':
				olzp_event( $id, 'whatsapp_saltado', 'Lo saltaste' );
				return true;
			case 'no_wa':
				olzp_event( $id, 'whatsapp_no', 'Ese número no tiene WhatsApp' );
				return true;
		}
		return 'Acción inválida.';
	}
}

/* ── Para la app del teléfono ── */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'olzp/v1',
			'/mobile/today',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => function () {
					$items = olzp_today_items();
					set_transient( 'olzp_today_count', count( $items ), 2 * MINUTE_IN_SECONDS );
					return rest_ensure_response( array( 'items' => $items, 'packages' => function_exists( 'olzp_packages' ) ? olzp_packages() : array() ) );
				},
			)
		);
		register_rest_route(
			'olzp/v1',
			'/mobile/today_action',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'olzp_mobile_permission',
				'callback'            => function ( $request ) {
					$b = $request->get_json_params();
					$r = olzp_today_action( isset( $b['id'] ) ? (int) $b['id'] : 0, isset( $b['action'] ) ? (string) $b['action'] : '' );
					return true === $r ? rest_ensure_response( array( 'ok' => true, 'left' => olzp_today_count( true ) ) ) : new WP_Error( 'olzp_today', $r, array( 'status' => 400 ) );
				},
			)
		);
	}
);

/* ── Para la página de WordPress ── */
add_action(
	'wp_ajax_olzp_today',
	function () {
		check_ajax_referer( 'olzp_today', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Sin permiso.' );
		}
		$r = olzp_today_action( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0, isset( $_POST['act'] ) ? sanitize_key( wp_unslash( $_POST['act'] ) ) : '' );
		if ( true === $r ) {
			wp_send_json_success( array( 'left' => olzp_today_count( true ) ) );
		}
		wp_send_json_error( $r );
	}
);

if ( ! function_exists( 'olzp_page_today' ) ) {
	function olzp_page_today() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$items = olzp_today_items();
		set_transient( 'olzp_today_count', count( $items ), 2 * MINUTE_IN_SECONDS );
		$packs = function_exists( 'olzp_packages' ) ? olzp_packages() : array();
		$by    = array();
		foreach ( $items as $it ) {
			$by[ $it['kind'] ] = isset( $by[ $it['kind'] ] ) ? $by[ $it['kind'] ] + 1 : 1;
		}
		olzp_header( 'Hoy', 'A quién contactar, en orden. Toca el botón, habla con él y marca cómo te fue.' );
		?>
		<div class="olzp-today" data-olzp-today data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'olzp_today' ) ); ?>">
			<div class="olzp-today-sum">
				<b data-olzp-today-left><?php echo count( $items ); ?></b> <span>para hoy</span>
				<?php foreach ( olzp_today_kinds() as $k => $kd ) : ?>
					<?php if ( ! empty( $by[ $k ] ) ) : ?><em style="--c:<?php echo esc_attr( $kd['color'] ); ?>"><?php echo esc_html( $kd['label'] . ': ' . $by[ $k ] ); ?></em><?php endif; ?>
				<?php endforeach; ?>
			</div>
			<?php if ( ! $items ) : ?>
				<div class="olzp-box olzp-today-empty"><h2>¡Todo al día! 🎉</h2><p>Cuando alguien responda, vea su diagnóstico o haya negocios para escribir por WhatsApp, aparecen aquí.</p></div>
			<?php endif; ?>
			<?php foreach ( $items as $it ) : ?>
				<article class="olzp-tcard" data-id="<?php echo (int) $it['id']; ?>" data-kind="<?php echo esc_attr( $it['kind'] ); ?>" style="--c:<?php echo esc_attr( $it['color'] ); ?>">
					<div class="tc-main">
						<span class="tc-kind"><?php echo esc_html( $it['label'] ); ?></span>
						<h3><a href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos', array( 'ver' => $it['id'] ) ) ); ?>"><?php echo esc_html( $it['name'] ); ?></a></h3>
						<p class="tc-place"><?php echo esc_html( $it['place'] ); ?><?php echo $it['phone'] ? ' · ' . esc_html( $it['phone'] ) : ''; ?></p>
						<p class="tc-why"><?php echo esc_html( $it['reason'] ); ?></p>
					</div>
					<div class="tc-go">
						<?php if ( $it['wa'] ) : ?><a class="tc-btn tc-wa" href="<?php echo esc_url( $it['wa'] ); ?>" target="_blank" rel="noopener" data-olzp-contact>WhatsApp</a><?php endif; ?>
						<?php if ( $it['tel'] && 'whatsapp' !== $it['kind'] ) : ?><a class="tc-btn" href="<?php echo esc_attr( $it['tel'] ); ?>" data-olzp-contact>Llamar</a><?php endif; ?>
						<?php if ( $it['mailto'] && 'whatsapp' !== $it['kind'] ) : ?><a class="tc-btn" href="<?php echo esc_attr( $it['mailto'] ); ?>" data-olzp-contact>Correo</a><?php endif; ?>
						<?php if ( $it['propose'] && $packs ) : ?><button type="button" class="tc-btn tc-prop" data-olzp-open="pform"><?php echo $it['proposal'] ? 'Nueva propuesta' : 'Crear propuesta'; ?></button><?php endif; ?>
						<?php if ( $it['proposal'] ) : ?><a class="tc-link" href="<?php echo esc_url( $it['proposal'] ); ?>" target="_blank" rel="noopener">Ver su propuesta</a><?php endif; ?>
						<?php if ( $it['audit'] ) : ?><a class="tc-link" href="<?php echo esc_url( $it['audit'] ); ?>" target="_blank" rel="noopener">Ver su diagnóstico</a><?php endif; ?>
					</div>
					<?php if ( $it['replies'] ) : ?>
						<div class="tc-quick">
							<span>Responder rápido:</span>
							<?php foreach ( $it['replies'] as $r ) : ?><button type="button" class="tc-q" data-olzp-open="q<?php echo (int) $r['key']; ?>"><?php echo esc_html( $r['label'] ); ?></button><?php endforeach; ?>
						</div>
						<?php foreach ( $it['replies'] as $r ) : ?>
							<div class="tc-panel" data-panel="q<?php echo (int) $r['key']; ?>" hidden>
								<p class="tc-text"><?php echo esc_html( $r['text'] ); ?></p>
								<div class="tc-acts">
									<?php if ( $r['wa'] ) : ?><a class="tc-btn tc-wa" href="<?php echo esc_url( $r['wa'] ); ?>" target="_blank" rel="noopener" data-olzp-contact>Enviar por WhatsApp</a><?php endif; ?>
									<?php if ( $it['email'] ) : ?><button type="button" class="tc-btn" data-op="reply" data-reply="<?php echo (int) $r['key']; ?>">Enviar por correo</button><?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
					<?php if ( $it['propose'] && $packs ) : ?>
						<div class="tc-panel tc-pform" data-panel="pform" hidden>
							<div class="tc-fields">
								<label>Paquete
									<select name="package">
										<?php foreach ( $packs as $i => $pk ) : ?><option value="<?php echo (int) $i; ?>" data-price="<?php echo esc_attr( $pk['price'] > 0 ? olzp_money( $pk['price'] ) : '' ); ?>"><?php echo esc_html( $pk['name'] . ( $pk['price'] > 0 ? ' · ' . olzp_money( $pk['price'] ) : '' ) ); ?></option><?php endforeach; ?>
									</select>
								</label>
								<label>Precio<input type="text" name="price" inputmode="numeric" value="<?php echo esc_attr( $packs[0]['price'] > 0 ? olzp_money( $packs[0]['price'] ) : '' ); ?>"></label>
							</div>
							<label class="tc-note">Nota para el cliente (opcional)<textarea name="note" rows="2" placeholder="Ej.: incluye el dominio por un año"></textarea></label>
							<div class="tc-acts"><button type="button" class="tc-btn tc-main" data-op="proposal">Crear propuesta</button></div>
							<div class="tc-pdone" hidden>
								<p><b>✓ Propuesta lista.</b> <a class="tc-purl" href="#" target="_blank" rel="noopener">Verla</a></p>
								<div class="tc-acts">
									<a class="tc-btn tc-wa tc-pwa" href="#" target="_blank" rel="noopener" data-olzp-contact data-done>Enviar por WhatsApp</a>
									<button type="button" class="tc-btn tc-pmail" data-op="proposal_mail">Enviar por correo</button>
								</div>
							</div>
						</div>
					<?php endif; ?>
					<div class="tc-res">
						<span>¿Cómo te fue?</span>
						<?php foreach ( $it['actions'] as $a ) : ?>
							<button type="button" class="tc-r tc-r-<?php echo esc_attr( $a['style'] ? $a['style'] : 'n' ); ?>" data-act="<?php echo esc_attr( $a['key'] ); ?>"><?php echo esc_html( $a['label'] ); ?></button>
						<?php endforeach; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		</div>
		<?php
	}
}

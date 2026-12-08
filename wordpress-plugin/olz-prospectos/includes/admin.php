<?php
/**
 * Panel de administración.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'olzp_admin_menu' );
if ( ! function_exists( 'olzp_admin_menu' ) ) {
	function olzp_admin_menu() {
		add_menu_page( olzp_brand( 'product' ), olzp_brand( 'product' ), 'manage_options', 'olzp', 'olzp_page_dashboard', 'dashicons-search', 56 );
		$today = function_exists( 'olzp_today_count' ) ? olzp_today_count() : 0;
		add_submenu_page( 'olzp', 'Panel', 'Panel', 'manage_options', 'olzp', 'olzp_page_dashboard' );
		add_submenu_page( 'olzp', 'Hoy', 'Contactar hoy' . ( $today ? ' <span class="awaiting-mod">' . (int) $today . '</span>' : '' ), 'manage_options', 'olzp-hoy', 'olzp_page_today' );
		add_submenu_page( 'olzp', 'Ventas', 'Ventas', 'manage_options', 'olzp-ventas', 'olzp_page_sales' );
		add_submenu_page( 'olzp', 'Campañas', 'Campañas', 'manage_options', 'olzp-campanas', 'olzp_page_campaigns' );
		add_submenu_page( 'olzp', 'Prospectos', 'Prospectos', 'manage_options', 'olzp-prospectos', 'olzp_page_prospects' );
		add_submenu_page( 'olzp', 'Correos', 'Correos', 'manage_options', 'olzp-cola', 'olzp_page_queue' );
		add_submenu_page( 'olzp', 'Importar / Exportar', 'Excel', 'manage_options', 'olzp-excel', 'olzp_page_excel' );
		add_submenu_page( 'olzp', 'Ajustes', 'Ajustes', 'manage_options', 'olzp-ajustes', 'olzp_page_settings' );
	}
}

add_action( 'admin_enqueue_scripts', 'olzp_admin_assets' );
if ( ! function_exists( 'olzp_admin_assets' ) ) {
	function olzp_admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'olzp' ) ) {
			return;
		}
		wp_enqueue_style( 'olzp-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@500;700;800&display=swap', array(), null );
		wp_enqueue_style( 'olzp-admin', OLZP_URL . 'assets/admin.css', array( 'olzp-fonts' ), OLZP_VERSION );
		wp_enqueue_script( 'olzp-admin', OLZP_URL . 'assets/admin.js', array(), OLZP_VERSION, true );
		wp_localize_script(
			'olzp-admin',
			'olzpLive',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'olzp_live' ),
			)
		);
	}
}

if ( ! function_exists( 'olzp_admin_url' ) ) {
	function olzp_admin_url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}
}

if ( ! function_exists( 'olzp_action_url' ) ) {
	function olzp_action_url( $do, $args = array() ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'olzp_action', 'do' => $do ), $args ), admin_url( 'admin-post.php' ) ), 'olzp_action' );
	}
}

if ( ! function_exists( 'olzp_flash' ) ) {
	function olzp_flash( $msg = null, $type = 'success' ) {
		$key = 'olzp_flash_' . get_current_user_id();
		if ( null === $msg ) {
			$f = get_transient( $key );
			delete_transient( $key );
			return $f;
		}
		set_transient( $key, array( 'msg' => $msg, 'type' => $type ), 120 );
		return null;
	}
}

if ( ! function_exists( 'olzp_header' ) ) {
	function olzp_header( $title, $subtitle = '' ) {
		echo '<div class="wrap olzp"><div class="olzp-head"><div><div class="olzp-eyebrow">olz prospectos</div><h1>' . esc_html( $title ) . '</h1>';
		if ( $subtitle ) {
			echo '<p>' . esc_html( $subtitle ) . '</p>';
		}
		echo '</div><div class="olzp-head-r"><span class="olzp-live-pill" data-olzp-live-pill title="Estado del motor"><i></i><span>Conectando…</span></span><span class="olzp-logo" aria-label="OLZ Media"><span class="olzp-dots"><i></i><i></i><i></i><i></i><i></i></span><span class="olzp-word"><b>olz</b><em>media</em></span></span></div></div>';
		$f = olzp_flash();
		if ( $f ) {
			echo '<div class="olzp-notice olzp-notice-' . esc_attr( $f['type'] ) . '">' . esc_html( $f['msg'] ) . '</div>';
		}
	}
}

if ( ! function_exists( 'olzp_issue_chips' ) ) {
	function olzp_issue_chips( $issues_json, $max = 4 ) {
		$issues = olzp_decode_issues( $issues_json );
		$cat    = olzp_issue_catalog();
		$out    = '';
		foreach ( array_slice( $issues, 0, $max ) as $i ) {
			$crit = isset( $cat[ $i['code'] ] ) && $cat[ $i['code'] ][2];
			$out .= '<span class="olzp-chip' . ( $crit ? ' olzp-chip-crit' : '' ) . '" title="' . esc_attr( olzp_issue_text( $i ) ) . '">' . esc_html( olzp_issue_label( $i['code'] ) ) . '</span>';
		}
		if ( count( $issues ) > $max ) {
			$out .= '<span class="olzp-chip">+' . ( count( $issues ) - $max ) . '</span>';
		}
		return $out;
	}
}

/* ───────────────────────── Panel ───────────────────────── */

if ( ! function_exists( 'olzp_page_dashboard' ) ) {
	function olzp_page_dashboard() {
		global $wpdb;
		$t      = olzp_table( 'prospects' );
		$q      = olzp_table( 'queue' );
		$counts = $wpdb->get_results( "SELECT status, COUNT(*) n FROM $t GROUP BY status", OBJECT_K );
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
		$sent   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status = 'enviado'" );
		$opened = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status = 'enviado' AND opened_at IS NOT NULL" );
		$pend   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $q WHERE status = 'pendiente'" );
		$s      = olzp_get_settings();
		$get    = function ( $k ) use ( $counts ) {
			return isset( $counts[ $k ] ) ? (int) $counts[ $k ]->n : 0;
		};

		olzp_header( olzp_brand( 'product' ), 'Busca, diagnostica y contacta negocios de forma automática.' );
		?>
		<div class="olzp-topbar">
			<button type="button" class="button olzp-danger-btn" data-olzp-open="olzp-reset">Eliminar / resetear</button>
		</div>
		<dialog id="olzp-reset" class="olzp-dialog">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="olzp-form">
				<?php wp_nonce_field( 'olzp_action' ); ?>
				<input type="hidden" name="action" value="olzp_action"><input type="hidden" name="do" value="reset_all">
				<h2>Eliminar y empezar de cero</h2>
				<p>Esto <b>no se puede deshacer</b>. Si quieres guardar una copia, primero <a href="<?php echo esc_url( olzp_action_url( 'export', array( 'format' => olzp_xlsx_available() ? 'xlsx' : 'csv' ) ) ); ?>">exporta todo a Excel</a>.</p>
				<p><strong>¿Qué quieres borrar?</strong></p>
				<label class="olzp-check"><input type="checkbox" name="r_data" value="1" checked> Prospectos, correos, aperturas, historial y actividad</label><br>
				<label class="olzp-check"><input type="checkbox" name="r_campaigns" value="1" checked> Campañas</label><br>
				<label class="olzp-check"><input type="checkbox" name="r_settings" value="1"> Ajustes (claves de API, remitente, plantillas y diseño)</label>
				<p class="olzp-keep"><label class="olzp-check"><input type="checkbox" name="r_keep" value="1" checked> Conservar la lista de quienes pidieron no recibir correos (recomendado: así nunca se les vuelve a escribir)</label></p>
				<label>Para confirmar, escribe <b>BORRAR</b><input type="text" name="confirm" autocomplete="off" data-olzp-confirm-word="BORRAR"></label>
				<p class="olzp-dialog-actions">
					<button type="button" class="button" data-olzp-close>Cancelar</button>
					<button class="button olzp-danger-solid" data-olzp-confirm-btn disabled>Eliminar definitivamente</button>
				</p>
			</form>
		</dialog>
		<?php

		$warn = array();
		if ( '' === trim( $s['google_key'] ) ) {
			$warn[] = 'Sin API key de Google Places: solo se buscará en OpenStreetMap.';
		}
		if ( ! is_email( $s['from_email'] ) ) {
			$warn[] = 'Configura el correo remitente en Ajustes antes de enviar.';
		}
		$dh_w = olzp_domain_health();
		$bad  = array();
		foreach ( $dh_w['checks'] as $ck => $c ) {
			if ( 'bad' === $c[0] ) {
				$bad[] = strtoupper( $ck );
			}
		}
		if ( $bad ) {
			$warn[] = 'A tu dominio ' . $dh_w['domain'] . ' le falta ' . implode( ' y ', $bad ) . ': así muchos correos llegan a spam. Míralo en Ajustes → Envío → «¿Llegan a la bandeja de entrada?».';
		}
		if ( '' === trim( (string) $s['cta_whatsapp'] ) ) {
			$warn[] = 'Tu diagnóstico y tus correos no muestran tu WhatsApp. Ponlo en Ajustes → Diseño → «Tu número de WhatsApp» (con código de país). Mientras tanto, el diagnóstico solo tiene el formulario.';
		}
		if ( '' === (string) get_option( 'timezone_string' ) && 0.0 === (float) get_option( 'gmt_offset' ) ) {
			$warn[] = 'Tu WordPress está en hora UTC: el horario de envío quedaría corrido. Cámbialo en Ajustes → Generales → Zona horaria (por ejemplo, Bogotá).';
		}
		if ( get_transient( 'olzp_google_quota_' . current_time( 'Ymd' ) ) ) {
			$warn[] = 'Tu proyecto de Google Cloud llegó a su tope diario de búsquedas (no es el límite del plugin). Súbelo en Google Cloud → APIs y servicios → Places API (New) → Cuotas y límites del sistema → «SearchTextRequest per day» → Editar. Hasta mañana el plugin sigue con OpenStreetMap y Serper.';
		} elseif ( trim( (string) $s['google_key'] ) && olzp_google_month_max() <= 0 ) {
			$warn[] = 'Google Places está apagado: el presupuesto mensual está en 0. Para usarlo pon hasta 900 en Ajustes → Fuentes (unas 1.000 consultas al mes son gratis). El teléfono y OpenStreetMap buscan sin costo.';
		} elseif ( trim( (string) $s['google_key'] ) && olzp_google_count_month() >= olzp_google_month_max() ) {
			$warn[] = 'Google Places se detuvo: se usó el presupuesto del mes (' . olzp_google_month_max() . ' consultas). Sigue el mes que viene; el teléfono y OpenStreetMap siguen buscando.';
		} elseif ( trim( (string) $s['google_key'] ) && olzp_google_count_today() >= olzp_google_daily_max() ) {
			$warn[] = 'Hoy ya se usaron las ' . olzp_google_daily_max() . ' consultas a Google Places: sigue mañana. El teléfono y OpenStreetMap siguen buscando.';
		}
		if ( ! $s['tg_token'] && ! is_email( $s['notify_email'] ) ) {
			$warn[] = 'Configura los avisos (Telegram o correo) para enterarte al instante cuando alguien responde.';
		}
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			$warn[] = 'WP-Cron está desactivado: configura el cron del servidor con la URL de abajo.';
		}
		foreach ( $warn as $w ) {
			echo '<div class="olzp-notice olzp-notice-warning">' . esc_html( $w ) . '</div>';
		}
		if ( ! (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . olzp_table( 'campaigns' ) ) ) {
			echo '<div class="olzp-notice olzp-start"><strong>Paso que falta: crea una campaña.</strong> El plugin no busca negocios hasta que le dices qué buscar y dónde (por ejemplo "veterinaria" en "Bogotá, Colombia"). <a class="button button-primary" href="' . esc_url( olzp_admin_url( 'olzp-campanas' ) ) . '">Crear mi primera campaña</a></div>';
		}

		$fun   = olzp_funnel();
		$fun_n = array_sum( wp_list_pluck( $fun, 2 ) );
		if ( $fun_n ) :
			$fun_max = max( 1, max( wp_list_pluck( $fun, 2 ) ) );
			?>
			<details class="olzp-box olzp-funnel" open>
				<summary><h2>¿Por qué no se les ha escrito todavía? <small><?php echo esc_html( number_format_i18n( $fun_n ) ); ?> prospectos</small></h2></summary>
				<table class="olzp-funnel-t">
					<?php foreach ( $fun as $row ) : ?>
						<tr class="<?php echo $row[2] ? '' : 'is-zero'; ?>">
							<th><?php echo esc_html( $row[1] ); ?></th>
							<td class="n"><?php echo esc_html( number_format_i18n( $row[2] ) ); ?></td>
							<td class="bar"><span style="width:<?php echo (int) max( $row[2] ? 2 : 0, round( 100 * $row[2] / $fun_max ) ); ?>%"></span></td>
							<td class="why"><?php echo esc_html( $row[3] ); ?><?php echo $row[4] && $row[2] ? ' <a href="' . esc_url( $row[4] ) . '">Ver →</a>' : ''; ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			</details>
			<?php
		endif;

		$today_n = function_exists( 'olzp_today_count' ) ? olzp_today_count( true ) : 0;
		?>
		<?php if ( get_option( 'olzp_send_paused' ) ) : ?>
			<div class="notice notice-warning inline"><p><b>Los envíos de correo están en pausa</b> (los pausaste desde el teléfono). <a class="button button-primary" href="<?php echo esc_url( olzp_action_url( 'send_resume' ) ); ?>">Reanudar envíos</a></p></div>
		<?php endif; ?>
		<a class="olzp-today-banner<?php echo $today_n ? '' : ' is-zero'; ?>" href="<?php echo esc_url( olzp_admin_url( 'olzp-hoy' ) ); ?>">
			<b><?php echo (int) $today_n; ?></b>
			<span><?php echo esc_html( $today_n ? ( 1 === $today_n ? 'contacto para hoy' : 'contactos para hoy' ) : 'Todo al día: no hay a quién contactar ahora' ); ?></span>
			<em><?php echo $today_n ? 'Contactar ahora →' : 'Ver la lista →'; ?></em>
		</a>
		<?php if ( function_exists( 'olzp_health_box' ) ) { olzp_health_box(); } ?>
		<?php

		$cards = array(
			array( 'Prospectos', $total, '' ),
			array( 'Con oportunidad y correo', $get( 'escaneado' ) + $get( 'en_cola' ), '' ),
			array( 'Contactados', $get( 'contactado' ), '' ),
			array( 'Respondieron', $get( 'respondio' ), 'olzp-good' ),
			array( 'Clientes', $get( 'cliente' ), 'olzp-good' ),
			array( 'Enviados hoy', olzp_sent_today() . ' / ' . olzp_daily_limit(), (int) $s['daily_limit'] > olzp_daily_limit_main() ? 'calentando: meta ' . (int) $s['daily_limit'] . ( olzp_daily_limit() > olzp_daily_limit_main() ? ' · con buzones extra' : '' ) : ( olzp_daily_limit() > olzp_daily_limit_main() ? 'con buzones extra' : '' ) ),
			array( 'Tasa de apertura', $sent ? round( 100 * $opened / $sent ) . '%' : '—', '' ),
			array( 'Vieron su diagnóstico', (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE audit_views > 0" ), 'olzp-good' ),
			array( 'Por aprobar', $pend, $pend ? 'olzp-warn' : '' ),
		);
		echo '<div class="olzp-cards">';
		foreach ( $cards as $c ) {
			echo '<div class="olzp-card ' . esc_attr( $c[2] ) . '"><span>' . esc_html( $c[0] ) . '</span><strong>' . esc_html( (string) $c[1] ) . '</strong></div>';
		}
		echo '</div>';

		$live = olzp_live_payload();
		?>
		<div class="olzp-live" data-olzp-live>
			<div class="olzp-live-main">
				<div class="olzp-live-state is-<?php echo esc_attr( $live['state'] ); ?>" data-live-state>
					<span class="olzp-pulse"></span>
					<div>
						<strong data-live-label><?php echo esc_html( $live['label'] ); ?></strong>
						<p data-live-text><?php echo esc_html( $live['text'] ); ?></p>
					</div>
				</div>
				<div class="olzp-live-kpis">
					<?php
					$kpis = array(
						'found_today'   => 'Negocios encontrados hoy',
						'scanned_today' => 'Webs revisadas hoy',
						'sent_today'    => 'Correos enviados hoy',
						'queue_ready'   => 'Correos listos para salir',
					);
					foreach ( $kpis as $k => $l ) :
						?>
						<div><b data-live-k="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( (string) $live[ $k ] ); ?></b><span><?php echo esc_html( $l ); ?></span></div>
					<?php endforeach; ?>
				</div>
				<p class="olzp-live-meta" data-live-meta><?php echo esc_html( $live['meta'] ); ?></p>
				<p><button type="button" class="button button-primary" data-olzp-run>Ejecutar un ciclo ahora</button>
				<noscript><a class="button" href="<?php echo esc_url( olzp_action_url( 'run_now' ) ); ?>">Ejecutar (sin JavaScript)</a></noscript></p>
				<details class="olzp-cron"><summary>Cron del servidor (para que trabaje aunque nadie visite la web)</summary>
					<p>Agrégalo en cPanel → Trabajos de cron, cada 5 minutos:</p>
					<?php $cron_url = add_query_arg( 'olzp_cron', get_option( 'olzp_cron_key' ), home_url( '/' ) ); ?>
					<code class="olzp-code">*/5 * * * * curl -s "<?php echo esc_html( $cron_url ); ?>" &gt;/dev/null 2&gt;&amp;1</code>
				</details>
			</div>
			<div class="olzp-live-feed">
				<h2>Actividad en vivo <small data-live-updated></small></h2>
				<ul class="olzp-log" data-live-feed data-last-id="<?php echo (int) $live['last_id']; ?>">
					<?php if ( ! $live['logs'] ) : ?><li class="olzp-log-empty">Sin actividad todavía. Crea tu primera campaña.</li><?php endif; ?>
					<?php foreach ( $live['logs'] as $l ) : ?>
						<li class="olzp-log-<?php echo esc_attr( $l['level'] ); ?>"><time><?php echo esc_html( $l['time'] ); ?></time> <?php echo esc_html( $l['message'] ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div></div>
		<?php
	}
}

/* ───────────────────────── Campañas ───────────────────────── */

if ( ! function_exists( 'olzp_page_campaigns' ) ) {
	function olzp_page_campaigns() {
		global $wpdb;
		olzp_header( 'Campañas', 'Cada campaña busca un tipo de negocio en una ubicación y avanza sola.' );
		$rows = $wpdb->get_results( 'SELECT * FROM ' . olzp_table( 'campaigns' ) . ' ORDER BY id DESC', ARRAY_A );
		$t    = olzp_table( 'prospects' );
		$edit = isset( $_GET['edit'] ) ? olzp_get_campaign( (int) $_GET['edit'] ) : null;
		if ( $edit ) {
			olzp_campaign_edit_form( $edit );
		}
		?>
		<div class="olzp-box">
			<h2>Nueva campaña</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="olzp-form">
				<?php wp_nonce_field( 'olzp_action' ); ?>
				<input type="hidden" name="action" value="olzp_action"><input type="hidden" name="do" value="save_campaign">
				<div class="olzp-locpick olzp-nichepick" data-olzp-nichepick>
					<div class="olzp-row">
						<strong>Nichos</strong>
						<div class="olzp-loc-tools">
							<button type="button" class="button" data-olzp-niche-all>Marcar todos</button>
							<button type="button" class="button" data-olzp-niche-none>Desmarcar todo</button>
						</div>
					</div>
					<div class="olzp-loc-country">
						<?php
						$groups = array();
						foreach ( olzp_niches() as $nk => $nv ) {
							$groups[ $nv[0] ][ $nk ] = $nv;
						}
						foreach ( $groups as $gname => $items ) :
							?>
							<fieldset class="olzp-loc-state">
								<legend><label><input type="checkbox" data-olzp-niche-group> <?php echo esc_html( $gname ); ?> <small>(<?php echo count( $items ); ?>)</small></label></legend>
								<?php foreach ( $items as $nk => $nv ) : ?>
									<label class="olzp-check" title="<?php echo esc_attr( 'Buscará: ' . $nv[2] ); ?>"><input type="checkbox" name="niches[]" value="<?php echo esc_attr( $nk ); ?>" data-searches="<?php echo esc_attr( $nv[2] ); ?>"> <?php echo esc_html( $nv[1] ); ?></label>
								<?php endforeach; ?>
							</fieldset>
						<?php endforeach; ?>
						<fieldset class="olzp-loc-state">
							<legend>Otro</legend>
							<label class="olzp-check"><input type="checkbox" name="niches[]" value="otro" data-olzp-niche-otro> Lo escribo yo</label>
						</fieldset>
					</div>
					<label data-olzp-niche-other hidden>Tipo de negocio (separa con comas varias formas de buscarlo)<input type="text" name="keyword" placeholder="cerrajería, cerrajero, llaves"></label>
					<p class="olzp-loc-count" data-olzp-niche-info>Ningún nicho marcado. Cada nicho ya trae varias formas de buscar.</p>
				</div>
				<div class="olzp-row">
					<label>Radio (km)<input type="number" name="radius_km" value="10" min="1" max="50" data-olzp-est></label>
				</div>
				<div class="olzp-locpick" data-olzp-locpick>
					<div class="olzp-row">
						<label>País
							<select data-olzp-country>
								<option value="">Elige un país…</option>
								<?php foreach ( olzp_locations() as $country => $cdata ) : ?><option value="<?php echo esc_attr( sanitize_title( remove_accents( $country ) ) ); ?>"><?php echo esc_html( $country ); ?></option><?php endforeach; ?>
							</select>
						</label>
						<div class="olzp-loc-tools">
							<button type="button" class="button" data-olzp-loc="capitales">Marcar todas las capitales</button>
							<button type="button" class="button" data-olzp-loc="ninguna">Desmarcar todo</button>
							<label class="olzp-check"><input type="checkbox" data-olzp-loc-more> Mostrar otras ciudades grandes</label>
						</div>
					</div>
					<?php foreach ( olzp_locations() as $country => $cdata ) : ?>
						<div class="olzp-loc-country" data-country="<?php echo esc_attr( sanitize_title( remove_accents( $country ) ) ); ?>" hidden>
							<?php
							foreach ( $cdata['states'] as $state => $cities ) :
								$capital = olzp_location_capital( $country, $state );
								?>
								<fieldset class="olzp-loc-state">
									<legend><?php echo esc_html( $state ); ?></legend>
									<?php foreach ( $cities as $ci => $city ) : ?>
										<?php
										$is_cap  = $capital ? $city === $capital : 0 === $ci;
										$badge   = $capital && $city === $capital;
										?>
										<label class="olzp-check<?php echo $is_cap ? ' is-capital' : ' is-more'; ?>"><input type="checkbox" name="locs[]" value="<?php echo esc_attr( olzp_location_value( $city, $state, $country ) ); ?>"<?php echo $is_cap ? ' data-capital="1"' : ''; ?>> <?php echo esc_html( $city ); ?><?php echo $badge ? ' <small>capital</small>' : ''; ?></label>
									<?php endforeach; ?>
								</fieldset>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
					<p class="olzp-loc-count" data-olzp-loc-count>Ninguna ciudad marcada.</p>
					<p class="olzp-loc-count is-on" data-olzp-estimate hidden></p>
				</div>
				<details><summary>Escribir otras ubicaciones a mano</summary>
					<label><textarea name="locations" rows="3" placeholder="Barquisimeto, Lara, Venezuela&#10;Miami, Florida, Estados Unidos"></textarea></label>
					<p class="description">Una por línea: ciudad, estado, país.</p>
				</details>
				<p class="description">Se crea una campaña por cada ciudad.</p>
				<div class="olzp-row">
					<label>Objetivo
						<select name="target">
							<option value="todos">Sin web o con problemas</option>
							<option value="sin_web">Solo negocios sin web</option>
							<option value="con_problemas">Solo webs con problemas</option>
						</select>
					</label>
					<label>Mínimo de reseñas en Google<input type="number" name="min_reviews" value="0" min="0"></label>
				</div>
				<p><strong>Fuentes</strong><br>
					<label class="olzp-check"><input type="checkbox" name="src_google" value="1" checked> Google Places (API oficial)</label>
					<label class="olzp-check"><input type="checkbox" name="src_gmaps" value="1" <?php checked( '' !== trim( (string) olzp_setting( 'serper_key' ) ) ); ?>> Google Maps vía Serper</label>
					<label class="olzp-check"><input type="checkbox" name="src_osm" value="1" checked> OpenStreetMap</label>
					<label class="olzp-check"><input type="checkbox" name="src_movil" value="1" <?php checked( (bool) get_option( 'olzp_mobile_key_hash' ) ); ?>> Teléfono Android (Google Maps, sin costo)</label>
				</p>
				<div class="olzp-row">
					<label class="olzp-check"><input type="checkbox" name="grid" value="1" checked data-olzp-est> Cobertura máxima: dividir la zona en celdas</label>
					<label>Tamaño de celda (km)<input type="number" name="step_km" value="3" min="1" max="20" step="0.5" data-olzp-est></label>
				</div>
				<p class="description">Google devuelve como máximo 60 negocios por búsqueda. Con celdas busca barrio por barrio y encuentra muchos más (usa más consultas).</p>
				<details><summary>Etiquetas de OpenStreetMap (opcional)</summary>
					<label><textarea name="osm_tags" rows="2" placeholder="amenity=veterinary&#10;shop=pet"></textarea></label>
					<p class="description">Más preciso que buscar por nombre. Ejemplos: amenity=restaurant, amenity=dentist, shop=hairdresser, shop=car_repair.</p>
				</details>
				<p><button class="button button-primary">Crear y empezar</button></p>
			</form>
		</div>
		<div class="olzp-box">
			<h2>Campañas</h2>
			<?php if ( ! $rows ) : ?>
				<p>Aún no hay campañas.</p>
			<?php else : ?>
			<table class="widefat striped olzp-table">
				<thead><tr><th>Campaña</th><th>Fuentes</th><th>Encontrados</th><th>Avance</th><th>Estado</th><th>Acciones</th></tr></thead>
				<tbody>
				<?php
				foreach ( $rows as $c ) :
					$n_total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE campaign_id = %d", $c['id'] ) );
					$n_cont  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE campaign_id = %d AND status IN ('contactado','respondio','cliente')", $c['id'] ) );
					$n_mail  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE campaign_id = %d AND email <> ''", $c['id'] ) );
					$state   = ! (int) $c['active'] ? 'Pausada' : ( olzp_campaign_pending( $c ) ? 'Buscando' : ( olzp_mobile_campaign_pending( $c ) ? 'Buscando en el teléfono' : 'Búsqueda completa' ) );
					?>
					<tr>
						<td><strong><?php echo esc_html( $c['name'] ); ?></strong><br><small><?php echo esc_html( $c['radius_km'] . ' km · ' . count( olzp_campaign_variants( $c['keyword'] ) ) . ' búsqueda(s)' ); ?></small></td>
						<td>
							<?php
							$src_names = array(
								'google' => 'Google Places',
								'gmaps'  => 'Google Maps',
								'osm'    => 'OpenStreetMap',
								'movil'  => 'Teléfono',
							);
							echo esc_html( implode( ', ', array_map( function ( $s ) use ( $src_names ) { return isset( $src_names[ $s ] ) ? $src_names[ $s ] : $s; }, olzp_campaign_sources( $c ) ) ) );
							?>
						</td>
						<td><a href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos', array( 'campaign' => $c['id'] ) ) ); ?>"><?php echo (int) $n_total; ?></a> · <?php echo (int) $n_cont; ?> contactados<br><small<?php echo $n_total >= 80 && $n_mail * 100 < $n_total * 3 ? ' style="color:#b32d2e"' : ''; ?>><?php echo (int) $n_mail; ?> con correo (<?php echo $n_total ? (int) round( 100 * $n_mail / $n_total ) : 0; ?> %)</small></td>
						<td>
							<?php
							list( $pd, $pt ) = olzp_campaign_progress( $c );
							$pct            = $pt ? (int) round( 100 * $pd / $pt ) : 100;
							?>
							<div class="olzp-bar" title="<?php echo esc_attr( $pd . ' de ' . $pt . ' búsquedas' ); ?>"><span style="width:<?php echo (int) $pct; ?>%"></span></div>
							<small><?php echo (int) $pd; ?>/<?php echo (int) $pt; ?> búsquedas<?php echo (int) $c['grid'] ? ' · celdas de ' . esc_html( (float) $c['step_km'] ) . ' km' : ''; ?></small>
						</td>
						<td><?php echo esc_html( $state ); ?></td>
						<td class="olzp-actions">
							<a href="<?php echo esc_url( olzp_action_url( 'campaign_run', array( 'id' => $c['id'] ) ) ); ?>">Buscar ahora</a>
							<a href="<?php echo esc_url( olzp_admin_url( 'olzp-campanas', array( 'edit' => $c['id'] ) ) ); ?>">Editar</a>
							<a href="<?php echo esc_url( olzp_action_url( 'campaign_toggle', array( 'id' => $c['id'] ) ) ); ?>"><?php echo (int) $c['active'] ? 'Pausar' : 'Activar'; ?></a>
							<a href="<?php echo esc_url( olzp_action_url( 'campaign_reset', array( 'id' => $c['id'] ) ) ); ?>">Volver a buscar</a>
							<a class="olzp-danger" data-olzp-confirm="¿Borrar la campaña? Los prospectos se conservan." href="<?php echo esc_url( olzp_action_url( 'campaign_delete', array( 'id' => $c['id'] ) ) ); ?>">Borrar</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div></div>
		<?php
	}
}

if ( ! function_exists( 'olzp_campaign_edit_form' ) ) {
	function olzp_campaign_edit_form( $c ) {
		$src = olzp_campaign_sources( $c );
		?>
		<div class="olzp-box olzp-edit">
			<h2>Editar campaña: <?php echo esc_html( $c['name'] ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="olzp-form">
				<?php wp_nonce_field( 'olzp_action' ); ?>
				<input type="hidden" name="action" value="olzp_action"><input type="hidden" name="do" value="update_campaign"><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
				<div class="olzp-row">
					<label>Tipo de negocio<input type="text" name="keyword" required value="<?php echo esc_attr( $c['keyword'] ); ?>"></label>
					<label>Ubicación (ciudad, país)<input type="text" name="location" required value="<?php echo esc_attr( $c['location'] ); ?>"></label>
				</div>
				<div class="olzp-row">
					<label>Radio (km)<input type="number" name="radius_km" value="<?php echo (int) $c['radius_km']; ?>" min="1" max="50"></label>
					<label>Tamaño de celda (km)<input type="number" name="step_km" value="<?php echo esc_attr( (float) $c['step_km'] ); ?>" min="1" max="20" step="0.5"></label>
				</div>
				<div class="olzp-row">
					<label>Objetivo
						<select name="target">
							<option value="todos" <?php selected( $c['target'], 'todos' ); ?>>Sin web o con problemas</option>
							<option value="sin_web" <?php selected( $c['target'], 'sin_web' ); ?>>Solo negocios sin web</option>
							<option value="con_problemas" <?php selected( $c['target'], 'con_problemas' ); ?>>Solo webs con problemas</option>
						</select>
					</label>
					<label>Mínimo de reseñas en Google<input type="number" name="min_reviews" value="<?php echo (int) $c['min_reviews']; ?>" min="0"></label>
				</div>
				<p><strong>Fuentes</strong><br>
					<label class="olzp-check"><input type="checkbox" name="src_google" value="1" <?php checked( in_array( 'google', $src, true ) ); ?>> Google Places</label>
					<label class="olzp-check"><input type="checkbox" name="src_gmaps" value="1" <?php checked( in_array( 'gmaps', $src, true ) ); ?>> Google Maps vía Serper</label>
					<label class="olzp-check"><input type="checkbox" name="src_osm" value="1" <?php checked( in_array( 'osm', $src, true ) ); ?>> OpenStreetMap</label>
					<label class="olzp-check"><input type="checkbox" name="src_movil" value="1" <?php checked( in_array( 'movil', $src, true ) ); ?>> Teléfono Android</label>
					<label class="olzp-check"><input type="checkbox" name="grid" value="1" <?php checked( (int) $c['grid'] ); ?>> Cobertura máxima por celdas</label>
				</p>
				<label>Etiquetas de OpenStreetMap<textarea name="osm_tags" rows="2"><?php echo esc_textarea( (string) $c['osm_tags'] ); ?></textarea></label>
				<p class="description">Si cambias el tipo de negocio, la ubicación, el radio, las celdas o las fuentes, la búsqueda vuelve a empezar. Los negocios ya encontrados se conservan y no se duplican.</p>
				<p><button class="button button-primary">Guardar cambios</button> <a class="button" href="<?php echo esc_url( olzp_admin_url( 'olzp-campanas' ) ); ?>">Cancelar</a></p>
			</form>
		</div>
		<?php
	}
}

/* ───────────────────────── Prospectos ───────────────────────── */

if ( ! function_exists( 'olzp_prospect_filters' ) ) {
	function olzp_prospect_filters() {
		$f = array();
		foreach ( array( 's', 'status', 'city', 'issue' ) as $k ) {
			$f[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		}
		$f['campaign']  = isset( $_GET['campaign'] ) ? (int) $_GET['campaign'] : 0;
		$f['niche']     = isset( $_GET['niche'] ) ? sanitize_key( $_GET['niche'] ) : '';
		$f['has_email'] = ! empty( $_GET['has_email'] ) ? 1 : 0;
		$f['has_phone'] = ! empty( $_GET['has_phone'] ) ? 1 : 0;
		$f['min_score'] = isset( $_GET['min_score'] ) ? (int) $_GET['min_score'] : 0;
		return $f;
	}
}

if ( ! function_exists( 'olzp_prospect_where' ) ) {
	function olzp_prospect_where( $f ) {
		global $wpdb;
		$w = array( '1=1' );
		$a = array();
		if ( $f['s'] ) {
			$w[] = '(name LIKE %s OR email LIKE %s OR domain LIKE %s OR phone LIKE %s)';
			$like = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			array_push( $a, $like, $like, $like, $like );
		}
		if ( $f['status'] ) {
			$w[] = 'status = %s';
			$a[] = $f['status'];
		}
		if ( $f['city'] ) {
			$w[] = 'city = %s';
			$a[] = $f['city'];
		}
		if ( $f['campaign'] ) {
			$w[] = 'campaign_id = %d';
			$a[] = $f['campaign'];
		}
		if ( ! empty( $f['niche'] ) ) {
			$w[] = 'campaign_id IN (SELECT id FROM ' . olzp_table( 'campaigns' ) . ' WHERE niche = %s)';
			$a[] = $f['niche'];
		}
		if ( $f['issue'] ) {
			$w[] = 'issues LIKE %s';
			$a[] = '%' . $wpdb->esc_like( '"code":"' . $f['issue'] . '"' ) . '%';
		}
		if ( $f['has_email'] ) {
			$w[] = "email <> ''";
		}
		if ( $f['has_phone'] ) {
			$w[] = "phone <> ''";
		}
		if ( $f['min_score'] ) {
			$w[] = 'score >= %d';
			$a[] = $f['min_score'];
		}
		$sql = implode( ' AND ', $w );
		return $a ? $wpdb->prepare( $sql, $a ) : $sql;
	}
}

if ( ! function_exists( 'olzp_page_prospects' ) ) {
	function olzp_page_prospects() {
		global $wpdb;
		if ( ! empty( $_GET['ver'] ) ) {
			olzp_page_prospect_detail( (int) $_GET['ver'] );
			return;
		}
		$t      = olzp_table( 'prospects' );
		$f      = olzp_prospect_filters();
		$where  = olzp_prospect_where( $f );
		$paged  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		$per    = 50;
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" );
		$offset = ( $paged - 1 ) * $per;
		$rows   = $wpdb->get_results( "SELECT * FROM $t WHERE $where ORDER BY score DESC, reviews DESC, id DESC LIMIT " . (int) $per . ' OFFSET ' . (int) $offset, ARRAY_A );
		$cities = $wpdb->get_col( "SELECT DISTINCT city FROM $t WHERE city <> '' ORDER BY city LIMIT 300" );
		$labels = olzp_status_labels();
		$wa_tpl = olzp_setting( 'wa_template' );

		olzp_header( 'Prospectos', number_format_i18n( $total ) . ' resultados' );
		?>
		<form method="get" class="olzp-filters">
			<input type="hidden" name="page" value="olzp-prospectos">
			<input type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="Buscar nombre, correo, web…">
			<?php olzp_niche_select( 'niche', $f['niche'] ); ?>
			<select name="campaign"><option value="0">Todas las campañas</option>
				<?php foreach ( $wpdb->get_results( 'SELECT id, name FROM ' . olzp_table( 'campaigns' ) . ' ORDER BY name LIMIT 300', ARRAY_A ) as $cc ) : ?><option value="<?php echo (int) $cc['id']; ?>" <?php selected( $f['campaign'], (int) $cc['id'] ); ?>><?php echo esc_html( $cc['name'] ); ?></option><?php endforeach; ?>
			</select>
			<select name="status"><option value="">Todos los estados</option>
				<?php foreach ( $labels as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['status'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?>
			</select>
			<select name="city"><option value="">Todas las ciudades</option>
				<?php foreach ( $cities as $c ) : ?><option <?php selected( $f['city'], $c ); ?>><?php echo esc_html( $c ); ?></option><?php endforeach; ?>
			</select>
			<select name="issue"><option value="">Cualquier problema</option>
				<?php foreach ( olzp_issue_catalog() as $k => $v ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['issue'], $k ); ?>><?php echo esc_html( $v[3] ); ?></option><?php endforeach; ?>
			</select>
			<input type="number" name="min_score" value="<?php echo $f['min_score'] ? (int) $f['min_score'] : ''; ?>" placeholder="Puntaje mín." min="0" max="100">
			<label class="olzp-check"><input type="checkbox" name="has_email" value="1" <?php checked( $f['has_email'] ); ?>> Con correo</label>
			<label class="olzp-check"><input type="checkbox" name="has_phone" value="1" <?php checked( $f['has_phone'] ); ?>> Con teléfono</label>
			<button class="button button-primary">Buscar</button>
			<a class="button" href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos' ) ); ?>">Limpiar</a>
			<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $f, array( 'action' => 'olzp_action', 'do' => 'export', 'format' => 'xlsx', '_wpnonce' => wp_create_nonce( 'olzp_action' ) ) ), admin_url( 'admin-post.php' ) ) ); ?>">Exportar Excel</a>
			<a class="button" href="<?php echo esc_url( olzp_admin_url( 'olzp-excel' ) ); ?>">Importar</a>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'olzp_action' ); ?>
			<input type="hidden" name="action" value="olzp_action"><input type="hidden" name="do" value="prospect_bulk">
			<div class="olzp-bulk">
				<select name="bulk">
					<option value="">Acción con seleccionados…</option>
					<option value="scan">Volver a diagnosticar</option>
					<option value="enqueue">Enviar correo (ignora filtros)</option>
					<option value="replied">Marcar: respondió</option>
					<option value="client">Marcar: cliente</option>
					<option value="discard">Descartar</option>
					<option value="delete">Borrar</option>
				</select>
				<button class="button" data-olzp-confirm="¿Aplicar la acción a los seleccionados?">Aplicar</button>
			</div>
			<table class="widefat striped olzp-table">
				<thead><tr>
					<th class="check-column"><input type="checkbox" data-olzp-check-all="ids[]"></th>
					<th>Negocio</th><th>Contacto</th><th>Puntaje</th><th>Problemas</th><th>Estado</th><th>Acciones</th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="7">No hay prospectos con estos filtros.</td></tr>
				<?php endif; ?>
				<?php
				foreach ( $rows as $p ) :
					$wa = $p['phone'] ? olzp_wa_link( $p['phone'], olzp_render_template( $wa_tpl, olzp_message_vars( $p ) ) ) : '';
					?>
					<tr>
						<th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $p['id']; ?>"></th>
						<td><a class="olzp-strong" href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos', array( 'ver' => $p['id'] ) ) ); ?>"><?php echo esc_html( $p['name'] ); ?></a><br><small><?php echo esc_html( trim( $p['category'] . ' · ' . $p['city'], ' ·' ) ); ?><?php echo $p['reviews'] ? ' · ' . (int) $p['reviews'] . ' reseñas' : ''; ?></small></td>
						<td class="olzp-contact">
							<?php if ( $p['email'] ) : ?><span><?php echo esc_html( $p['email'] ); ?></span><?php endif; ?>
							<?php if ( $p['phone'] ) : ?><span><?php echo esc_html( $p['phone'] ); ?></span><?php endif; ?>
							<?php if ( $p['website'] ) : ?><a href="<?php echo esc_url( $p['website'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $p['domain'] ? $p['domain'] : $p['website'] ); ?></a><?php endif; ?>
							<?php
							$plinks = json_decode( (string) $p['links'], true );
							if ( is_array( $plinks ) && $plinks ) :
								echo '<span class="olzp-socials">';
								foreach ( $plinks as $pl ) {
									$host = olzp_normalize_domain( $pl );
									$name = false !== strpos( $host, 'facebook' ) ? 'Facebook' : ( false !== strpos( $host, 'instagram' ) ? 'Instagram' : ( false !== strpos( $host, 'tiktok' ) ? 'TikTok' : ( false !== strpos( $host, 'linkedin' ) ? 'LinkedIn' : $host ) ) );
									echo '<a href="' . esc_url( $pl ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $name ) . '</a> ';
								}
								echo '</span>';
							endif;
							?>
						</td>
						<td><span class="olzp-score" data-score="<?php echo (int) $p['score']; ?>"><?php echo (int) $p['score']; ?></span></td>
						<td><?php echo $p['scanned_at'] ? olzp_issue_chips( $p['issues'] ) : '<em>pendiente</em>'; // phpcs:ignore ?></td>
						<td><?php echo esc_html( isset( $labels[ $p['status'] ] ) ? $labels[ $p['status'] ] : $p['status'] ); ?>
							<?php if ( (int) $p['audit_views'] ) : ?><br><span class="olzp-views" title="Veces que abrió su diagnóstico">👀 <?php echo (int) $p['audit_views']; ?></span><?php endif; ?>
						</td>
						<td class="olzp-actions">
							<?php if ( $p['audit_at'] ) : ?><a target="_blank" rel="noopener" href="<?php echo esc_url( olzp_audit_url( $p ) ); ?>">Auditoría</a><?php endif; ?>
							<?php if ( $wa ) : ?><a class="olzp-wa" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $wa ); ?>">WhatsApp</a><?php endif; ?>
							<?php if ( $p['contact_form'] ) : ?><a target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $p['contact_form'] ); ?>">Formulario</a><?php endif; ?>
							<?php if ( $p['email'] && in_array( $p['status'], array( 'escaneado', 'sin_oportunidad', 'nuevo' ), true ) ) : ?><a href="<?php echo esc_url( olzp_action_url( 'prospect_one', array( 'id' => $p['id'], 'op' => 'enqueue' ) ) ); ?>">Enviar correo</a><?php endif; ?>
							<a href="<?php echo esc_url( olzp_action_url( 'prospect_one', array( 'id' => $p['id'], 'op' => 'scan' ) ) ); ?>">Diagnosticar</a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</form>
		<?php
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<div class="olzp-pages">' . paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $paged,
					'total'   => $pages,
				)
			) . '</div>'; // phpcs:ignore
		}
		echo '</div>';
	}
}

/* ───────────────────────── Cola ───────────────────────── */

if ( ! function_exists( 'olzp_page_queue' ) ) {
	function olzp_page_queue() {
		global $wpdb;
		$q    = olzp_table( 'queue' );
		$t    = olzp_table( 'prospects' );
		$tabs = array(
			'enviado'   => 'Enviados y aperturas',
			'pendiente' => 'Por aprobar',
			'aprobado'  => 'Programados',
			'fallido'   => 'Fallidos',
			'cancelado' => 'Cancelados',
		);
		$tab  = isset( $_GET['tab'], $tabs[ $_GET['tab'] ] ) ? sanitize_key( $_GET['tab'] ) : 'enviado';
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT q.*, p.name, p.email FROM $q q LEFT JOIN $t p ON p.id = q.prospect_id WHERE q.status = %s ORDER BY " . ( 'enviado' === $tab ? 'q.sent_at DESC' : 'q.send_after ASC' ) . ' LIMIT 200', $tab ),
			ARRAY_A
		);
		olzp_header( 'Correos', 'A quién se le escribió, quién lo abrió y a qué hora. Modo: ' . ( 'auto' === olzp_setting( 'mode' ) ? 'automático' : 'con aprobación' ) . '.' );
		echo '<nav class="olzp-tabs">';
		foreach ( $tabs as $k => $l ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $q WHERE status = %s", $k ) );
			echo '<a class="' . ( $k === $tab ? 'is-active' : '' ) . '" href="' . esc_url( olzp_admin_url( 'olzp-cola', array( 'tab' => $k ) ) ) . '">' . esc_html( $l ) . ' <b>' . (int) $n . '</b></a>';
		}
		echo '</nav>';
		if ( 'enviado' === $tab ) {
			olzp_render_tracking();
			echo '</div>';
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'olzp_action' ); ?>
			<input type="hidden" name="action" value="olzp_action"><input type="hidden" name="do" value="queue_bulk">
			<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php if ( in_array( $tab, array( 'pendiente', 'aprobado', 'fallido' ), true ) ) : ?>
			<div class="olzp-bulk">
				<?php if ( 'aprobado' !== $tab ) : ?><button class="button button-primary" name="op" value="approve">Aprobar seleccionados</button><?php endif; ?>
				<button class="button" name="op" value="send_now" data-olzp-confirm="¿Enviar ahora, fuera del horario?">Enviar ya</button>
				<button class="button" name="op" value="cancel">Cancelar</button>
				<?php if ( 'pendiente' === $tab && $rows ) : ?><a class="button" href="<?php echo esc_url( olzp_action_url( 'queue_approve_all' ) ); ?>" data-olzp-confirm="¿Aprobar todos los pendientes?">Aprobar todos</a><?php endif; ?>
			</div>
			<?php endif; ?>
			<table class="widefat striped olzp-table">
				<thead><tr><th class="check-column"><input type="checkbox" data-olzp-check-all="ids[]"></th><th>Para</th><th>Mensaje</th><th>Paso</th><th><?php echo 'enviado' === $tab ? 'Enviado' : 'Programado'; ?></th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?><tr><td colspan="5">Nada por aquí.</td></tr><?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<th class="check-column"><input type="checkbox" name="ids[]" value="<?php echo (int) $r['id']; ?>"></th>
						<td><strong><?php echo esc_html( $r['name'] ); ?></strong><br><small><?php echo esc_html( $r['email'] ); ?></small></td>
						<td>
							<button type="button" class="olzp-link" data-olzp-toggle="olzp-msg-<?php echo (int) $r['id']; ?>"><?php echo esc_html( $r['subject'] ); ?></button>
							<div id="olzp-msg-<?php echo (int) $r['id']; ?>" class="olzp-msg" hidden><?php echo nl2br( esc_html( $r['body'] ) ); ?></div>
							<?php if ( $r['error'] ) : ?><small class="olzp-err"><?php echo esc_html( $r['error'] ); ?></small><?php endif; ?>
							<?php if ( $r['opened_at'] ) : ?><small class="olzp-ok">Abierto <?php echo esc_html( substr( $r['opened_at'], 5, 11 ) ); ?></small><?php endif; ?>
						</td>
						<td><?php echo 1 === (int) $r['step'] ? 'Inicial' : 'Seguimiento ' . ( (int) $r['step'] - 1 ); ?></td>
						<td><?php echo esc_html( substr( 'enviado' === $tab ? (string) $r['sent_at'] : (string) $r['send_after'], 0, 16 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</form></div>
		<?php
	}
}

/* ───────────────────────── Seguimiento de correos ───────────────────────── */

if ( ! function_exists( 'olzp_niche_label' ) ) {
	function olzp_niche_label( $key ) {
		$n = olzp_niches();
		return isset( $n[ $key ] ) ? $n[ $key ][1] : ( 'otro' === $key ? 'Otro' : '' );
	}
}

if ( ! function_exists( 'olzp_niche_select' ) ) {
	function olzp_niche_select( $name, $current, $placeholder = 'Todos los nichos' ) {
		$groups = array();
		foreach ( olzp_niches() as $k => $v ) {
			$groups[ $v[0] ][ $k ] = $v[1];
		}
		echo '<select name="' . esc_attr( $name ) . '"><option value="">' . esc_html( $placeholder ) . '</option>';
		foreach ( $groups as $g => $items ) {
			echo '<optgroup label="' . esc_attr( $g ) . '">';
			foreach ( $items as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $current, $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '<option value="otro"' . selected( $current, 'otro', false ) . '>Otro</option></select>';
	}
}

if ( ! function_exists( 'olzp_render_tracking' ) ) {
	function olzp_render_tracking() {
		global $wpdb;
		$f     = olzp_tracking_filters();
		$paged = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 );
		list( $rows, $total ) = olzp_tracking_rows( $f, $paged, 50 );
		$k       = olzp_tracking_kpis( $f );
		$labels  = olzp_status_labels();
		$camps   = $wpdb->get_results( 'SELECT id, name FROM ' . olzp_table( 'campaigns' ) . ' ORDER BY name LIMIT 300', ARRAY_A );
		$cities  = $wpdb->get_col( 'SELECT DISTINCT p.city FROM ' . olzp_tracking_from() . " WHERE q.status = 'enviado' AND p.city <> '' ORDER BY p.city LIMIT 300" );
		$wa_tpl  = olzp_setting( 'wa_template' );
		$filters = array_filter( $f );
		$base    = olzp_admin_url( 'olzp-cola', array( 'tab' => 'enviado' ) );
		?>
		<div class="olzp-cards olzp-track-kpis">
			<div class="olzp-card"><span>Correos enviados</span><strong><?php echo (int) $k['enviados']; ?></strong><small><?php echo (int) $k['negocios']; ?> negocios</small></div>
			<div class="olzp-card olzp-good"><span>Los abrieron</span><strong><?php echo (int) $k['pct_abiertos']; ?>%</strong><small><?php echo (int) $k['abiertos']; ?> correos abiertos</small></div>
			<div class="olzp-card olzp-good"><span>Vieron su diagnóstico</span><strong><?php echo (int) $k['pct_vieron']; ?>%</strong><small><?php echo (int) $k['vieron']; ?> negocios</small></div>
			<div class="olzp-card olzp-good"><span>Respondieron</span><strong><?php echo (int) $k['pct_respondieron']; ?>%</strong><small><?php echo (int) $k['respondieron']; ?> · <?php echo (int) $k['clientes']; ?> clientes</small></div>
			<div class="olzp-card"><span>Rebotes / bajas</span><strong><?php echo (int) $k['rebotes']; ?> / <?php echo (int) $k['bajas']; ?></strong><small>correos malos / no contactar</small></div>
		</div>

		<form method="get" class="olzp-box olzp-filterbox">
			<input type="hidden" name="page" value="olzp-cola"><input type="hidden" name="tab" value="enviado">
			<div class="olzp-quick">
				<?php
				$quick = array( '' => 'Todos' ) + olzp_tracking_states();
				foreach ( $quick as $qk => $ql ) {
					$url = add_query_arg( array_merge( $f, array( 'estado' => $qk, 'paged' => false ) ), $base );
					echo '<a class="olzp-chipbtn' . ( $f['estado'] === $qk ? ' is-on' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $ql ) . '</a>';
				}
				?>
			</div>
			<div class="olzp-filters">
				<input type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="Buscar negocio, correo o asunto…">
				<?php olzp_niche_select( 'niche', $f['niche'] ); ?>
				<select name="campaign"><option value="0">Todas las campañas</option>
					<?php foreach ( $camps as $c ) : ?><option value="<?php echo (int) $c['id']; ?>" <?php selected( $f['campaign'], (int) $c['id'] ); ?>><?php echo esc_html( $c['name'] ); ?></option><?php endforeach; ?>
				</select>
				<select name="city"><option value="">Todas las ciudades</option>
					<?php foreach ( $cities as $c ) : ?><option <?php selected( $f['city'], $c ); ?>><?php echo esc_html( $c ); ?></option><?php endforeach; ?>
				</select>
				<select name="paso"><option value="0">Todos los correos</option><option value="1" <?php selected( $f['paso'], 1 ); ?>>Solo el inicial</option><option value="2" <?php selected( $f['paso'], 2 ); ?>>Seguimiento 1</option><option value="3" <?php selected( $f['paso'], 3 ); ?>>Seguimiento 2</option></select>
				<label class="olzp-date">Desde <input type="date" name="desde" value="<?php echo esc_attr( $f['desde'] ); ?>"></label>
				<label class="olzp-date">Hasta <input type="date" name="hasta" value="<?php echo esc_attr( $f['hasta'] ); ?>"></label>
				<?php if ( $f['estado'] ) : ?><input type="hidden" name="estado" value="<?php echo esc_attr( $f['estado'] ); ?>"><?php endif; ?>
				<button class="button button-primary">Buscar</button>
				<?php if ( $filters ) : ?><a class="button" href="<?php echo esc_url( $base ); ?>">Limpiar</a><?php endif; ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $f, array( 'action' => 'olzp_action', 'do' => 'export_tracking', '_wpnonce' => wp_create_nonce( 'olzp_action' ) ) ), admin_url( 'admin-post.php' ) ) ); ?>">Exportar a Excel</a>
			</div>
		</form>

		<div class="olzp-box">
			<p class="olzp-count"><?php echo esc_html( number_format_i18n( $total ) ); ?> correo(s)<?php echo $filters ? ' con estos filtros' : ''; ?></p>
			<table class="widefat striped olzp-table olzp-track">
				<thead><tr><th>Enviado</th><th>Negocio</th><th>Correo</th><th>Apertura</th><th>Diagnóstico</th><th>Estado</th><th>Acciones</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?><tr><td colspan="7">Todavía no hay correos enviados con estos filtros.</td></tr><?php endif; ?>
				<?php
				foreach ( $rows as $r ) :
					$p  = array_merge( $r, array( 'id' => $r['pid'], 'status' => $r['pstatus'] ) );
					$wa = $r['phone'] ? olzp_wa_link( $r['phone'], olzp_render_template( $wa_tpl, olzp_message_vars( $p ) ) ) : '';
					$st = $r['pstatus'];
					?>
					<tr>
						<td class="olzp-nowrap"><b><?php echo esc_html( olzp_when( $r['sent_at'] ) ); ?></b><br><small><?php echo 1 === (int) $r['step'] ? 'Correo inicial' : 'Seguimiento ' . ( (int) $r['step'] - 1 ); ?></small></td>
						<td>
							<a class="olzp-strong" href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos', array( 'ver' => $r['pid'] ) ) ); ?>"><?php echo esc_html( $r['name'] ); ?></a><br>
							<small><?php echo esc_html( trim( implode( ' · ', array_filter( array( $r['niche'] ? olzp_niche_label( $r['niche'] ) : $r['category'], $r['city'] ) ) ) ) ); ?></small>
						</td>
						<td>
							<span class="olzp-mail"><?php echo esc_html( $r['email'] ); ?></span>
							<button type="button" class="olzp-link" data-olzp-toggle="olzp-tb-<?php echo (int) $r['id']; ?>"><?php echo esc_html( $r['subject'] ); ?></button>
							<div id="olzp-tb-<?php echo (int) $r['id']; ?>" class="olzp-msg" hidden><?php echo nl2br( esc_html( $r['body'] ) ); ?></div>
						</td>
						<td class="olzp-nowrap">
							<?php if ( $r['opened_at'] ) : ?>
								<span class="olzp-badge is-ok">Abierto<?php echo (int) $r['open_count'] > 1 ? ' ' . (int) $r['open_count'] . ' veces' : ''; ?></span><br>
								<small>1.ª vez: <?php echo esc_html( olzp_when( $r['opened_at'] ) ); ?></small>
								<?php if ( (int) $r['open_count'] > 1 && $r['last_open_at'] ) : ?><br><small>Última: <?php echo esc_html( olzp_when( $r['last_open_at'] ) ); ?></small><?php endif; ?>
							<?php else : ?>
								<span class="olzp-badge">No abierto</span>
							<?php endif; ?>
						</td>
						<td class="olzp-nowrap">
							<?php if ( (int) $r['audit_views'] ) : ?>
								<span class="olzp-badge is-hot">👀 <?php echo (int) $r['audit_views']; ?> <?php echo 1 === (int) $r['audit_views'] ? 'vez' : 'veces'; ?></span><br><small><?php echo esc_html( olzp_when( $r['audit_viewed_at'] ) ); ?></small>
							<?php else : ?>
								<span class="olzp-muted">—</span>
							<?php endif; ?>
						</td>
						<td><span class="olzp-status is-<?php echo esc_attr( $st ); ?>"><?php echo esc_html( isset( $labels[ $st ] ) ? $labels[ $st ] : $st ); ?></span></td>
						<td class="olzp-actions">
							<a href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos', array( 'ver' => $r['pid'] ) ) ); ?>">Ver ficha</a>
							<?php if ( $wa ) : ?><a class="olzp-wa" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $wa ); ?>">WhatsApp</a><?php endif; ?>
							<?php if ( $r['audit_at'] ) : ?><a target="_blank" rel="noopener" href="<?php echo esc_url( olzp_audit_url( $p ) ); ?>">Diagnóstico</a><?php endif; ?>
							<?php if ( ! in_array( $st, array( 'respondio', 'cliente' ), true ) ) : ?><a href="<?php echo esc_url( olzp_action_url( 'prospect_one', array( 'id' => $r['pid'], 'op' => 'replied' ) ) ); ?>">Respondió</a><?php endif; ?>
							<?php if ( 'cliente' !== $st ) : ?><a href="<?php echo esc_url( olzp_action_url( 'prospect_one', array( 'id' => $r['pid'], 'op' => 'client' ) ) ); ?>">Cliente</a><?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$pages = (int) ceil( $total / 50 );
			if ( $pages > 1 ) {
				echo '<div class="olzp-pages">' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) . '</div>'; // phpcs:ignore
			}
			?>
			<p class="description">Las aperturas se registran cuando el cliente ve las imágenes del correo. Algunos programas (como el correo de Apple) las abren solos y otros las bloquean, así que tómalas como una guía. Lo más confiable es "Vieron su diagnóstico" y "Respondieron".</p>
		</div>
		<?php
	}
}

/* ───────────────────────── Ficha del negocio ───────────────────────── */

if ( ! function_exists( 'olzp_page_prospect_detail' ) ) {
	function olzp_page_prospect_detail( $id ) {
		global $wpdb;
		$p = olzp_get_prospect( $id );
		olzp_header( $p ? $p['name'] : 'Prospecto', $p ? trim( implode( ' · ', array_filter( array( $p['category'], $p['city'], $p['country'] ) ) ) ) : '' );
		if ( ! $p ) {
			echo '<div class="olzp-notice olzp-notice-error">Ese prospecto no existe.</div></div>';
			return;
		}
		$labels = olzp_status_labels();
		$c      = $p['campaign_id'] ? olzp_get_campaign( $p['campaign_id'] ) : null;
		$issues = olzp_decode_issues( $p['issues'] );
		$audit  = olzp_decode_issues( $p['audit'] );
		$links  = json_decode( (string) $p['links'], true );
		$emails = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'queue' ) . ' WHERE prospect_id = %d ORDER BY step ASC, id ASC', $id ), ARRAY_A );
		$events = olzp_prospect_timeline( $id );
		$wa     = $p['phone'] ? olzp_wa_link( $p['phone'], olzp_render_template( olzp_setting( 'wa_template' ), olzp_message_vars( $p ) ) ) : '';
		$src    = array( 'google' => 'Google Places', 'gmaps' => 'Google Maps', 'osm' => 'OpenStreetMap', 'import' => 'Importación de Excel', 'movil' => 'Teléfono (Google Maps)', 'scraper' => 'Scraper' );
		?>
		<p><a href="<?php echo esc_url( wp_get_referer() ? wp_get_referer() : olzp_admin_url( 'olzp-prospectos' ) ); ?>">← Volver</a></p>
		<div class="olzp-detail-top olzp-box">
			<div>
				<span class="olzp-status is-<?php echo esc_attr( $p['status'] ); ?>"><?php echo esc_html( isset( $labels[ $p['status'] ] ) ? $labels[ $p['status'] ] : $p['status'] ); ?></span>
				<span class="olzp-score" data-score="<?php echo (int) $p['score']; ?>"><?php echo (int) $p['score']; ?></span> <small>puntaje de oportunidad</small>
			</div>
			<div class="olzp-actions">
				<?php if ( $wa ) : ?><a class="button olzp-wa-btn" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $wa ); ?>">WhatsApp</a><?php endif; ?>
				<?php if ( $p['audit_at'] ) : ?><a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( olzp_audit_url( $p ) ); ?>">Ver su diagnóstico</a><?php endif; ?>
				<?php if ( $p['email'] && in_array( $p['status'], array( 'escaneado', 'sin_oportunidad', 'nuevo' ), true ) ) : ?><a class="button button-primary" href="<?php echo esc_url( olzp_action_url( 'prospect_one', array( 'id' => $id, 'op' => 'enqueue' ) ) ); ?>">Enviar correo</a><?php endif; ?>
				<a class="button" href="<?php echo esc_url( olzp_action_url( 'prospect_one', array( 'id' => $id, 'op' => 'scan' ) ) ); ?>">Volver a revisar su web</a>
			</div>
		</div>

		<div class="olzp-grid2">
			<div class="olzp-box">
				<h2>Contacto</h2>
				<dl class="olzp-dl">
					<dt>Correo</dt><dd><?php echo $p['email'] ? esc_html( $p['email'] ) : '<span class="olzp-muted">Sin correo</span>'; ?></dd>
					<dt>Teléfono</dt><dd><?php echo $p['phone'] ? esc_html( $p['phone'] ) : '<span class="olzp-muted">—</span>'; ?></dd>
					<dt>Web</dt><dd><?php echo $p['website'] ? '<a href="' . esc_url( $p['website'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $p['domain'] ? $p['domain'] : $p['website'] ) . '</a>' : '<span class="olzp-muted">No tiene</span>'; ?></dd>
					<?php if ( is_array( $links ) && $links ) : ?><dt>Redes</dt><dd><?php foreach ( $links as $l ) { echo '<a href="' . esc_url( $l ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( olzp_normalize_domain( $l ) ) . '</a> '; } ?></dd><?php endif; ?>
					<?php if ( $p['contact_form'] ) : ?><dt>Formulario</dt><dd><a href="<?php echo esc_url( $p['contact_form'] ); ?>" target="_blank" rel="noopener noreferrer">Abrir su formulario de contacto</a></dd><?php endif; ?>
					<dt>Dirección</dt><dd><?php echo esc_html( (string) $p['address'] ? $p['address'] : '—' ); ?></dd>
					<dt>Reseñas</dt><dd><?php echo (int) $p['reviews']; ?><?php echo $p['rating'] ? ' · ' . esc_html( $p['rating'] ) . ' ★' : ''; ?></dd>
					<dt>Encontrado</dt><dd><?php echo esc_html( olzp_when( $p['created_at'] ) . ' · ' . ( isset( $src[ $p['source'] ] ) ? $src[ $p['source'] ] : $p['source'] ) ); ?></dd>
					<?php if ( $c ) : ?><dt>Campaña</dt><dd><a href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos', array( 'campaign' => $c['id'] ) ) ); ?>"><?php echo esc_html( $c['name'] ); ?></a></dd><?php endif; ?>
				</dl>
			</div>
			<div class="olzp-box">
				<h2>Lo que encontramos en su web</h2>
				<?php if ( ! $p['scanned_at'] ) : ?>
					<p class="olzp-muted">Todavía no se ha revisado.</p>
				<?php elseif ( ! $issues ) : ?>
					<p>Su web está en buen estado.</p>
				<?php else : ?>
					<ul class="olzp-issues">
						<?php foreach ( $issues as $i ) : ?><li><?php echo olzp_issue_chips( wp_json_encode( array( $i ) ), 1 ); // phpcs:ignore ?> <?php echo esc_html( olzp_issue_text( $i ) ); ?></li><?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( isset( $audit['perf'] ) ) : ?>
					<p class="olzp-psi">Google PageSpeed (celular): velocidad <b><?php echo (int) $audit['perf']; ?></b> · SEO <b><?php echo null === $audit['seo'] ? '—' : (int) $audit['seo']; ?></b> · accesibilidad <b><?php echo null === $audit['a11y'] ? '—' : (int) $audit['a11y']; ?></b></p>
				<?php endif; ?>
				<p>Diagnóstico visto: <b><?php echo (int) $p['audit_views']; ?></b> <?php echo 1 === (int) $p['audit_views'] ? 'vez' : 'veces'; ?><?php echo $p['audit_viewed_at'] ? ' · último: ' . esc_html( olzp_when( $p['audit_viewed_at'] ) ) : ''; ?><?php if ( (int) $p['audit_views'] || ( isset( $p['proposal_views'] ) && (int) $p['proposal_views'] ) ) : ?> · <a href="<?php echo esc_url( olzp_action_url( 'reset_views', array( 'id' => (int) $p['id'] ) ) ); ?>">Fueron mías: poner en cero</a><?php endif; ?></p>
			</div>
		</div>

		<div class="olzp-box">
			<h2>Correos</h2>
			<?php if ( ! $emails ) : ?>
				<p class="olzp-muted">Todavía no se le ha escrito.</p>
			<?php else : ?>
				<table class="widefat striped olzp-table">
					<thead><tr><th>Correo</th><th>Asunto</th><th>Estado</th><th>Enviado</th><th>Apertura</th></tr></thead>
					<tbody>
					<?php
					$qlabels = array( 'pendiente' => 'Por aprobar', 'aprobado' => 'Programado', 'enviado' => 'Enviado', 'fallido' => 'Falló', 'cancelado' => 'Cancelado' );
					foreach ( $emails as $e ) :
						?>
						<tr>
							<td><?php echo 1 === (int) $e['step'] ? 'Inicial' : 'Seguimiento ' . ( (int) $e['step'] - 1 ); ?></td>
							<td><button type="button" class="olzp-link" data-olzp-toggle="olzp-pb-<?php echo (int) $e['id']; ?>"><?php echo esc_html( $e['subject'] ); ?></button><div id="olzp-pb-<?php echo (int) $e['id']; ?>" class="olzp-msg" hidden><?php echo nl2br( esc_html( $e['body'] ) ); ?></div></td>
							<td><?php echo esc_html( isset( $qlabels[ $e['status'] ] ) ? $qlabels[ $e['status'] ] : $e['status'] ); ?><?php echo $e['error'] ? '<br><small class="olzp-err">' . esc_html( $e['error'] ) . '</small>' : ''; ?></td>
							<td class="olzp-nowrap"><?php echo $e['sent_at'] ? esc_html( olzp_when( $e['sent_at'] ) ) : ( 'aprobado' === $e['status'] ? 'Sale ' . esc_html( olzp_when( $e['send_after'] ) ) : '—' ); ?></td>
							<td class="olzp-nowrap"><?php echo $e['opened_at'] ? '<span class="olzp-badge is-ok">Abierto' . ( (int) $e['open_count'] > 1 ? ' ' . (int) $e['open_count'] . ' veces' : '' ) . '</span><br><small>' . esc_html( olzp_when( $e['opened_at'] ) ) . ( $e['last_open_at'] && (int) $e['open_count'] > 1 ? ' → ' . esc_html( olzp_when( $e['last_open_at'] ) ) : '' ) . '</small>' : ( 'enviado' === $e['status'] ? '<span class="olzp-badge">No abierto</span>' : '—' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<div class="olzp-grid2">
			<div class="olzp-box">
				<h2>Historial</h2>
				<?php if ( ! $events ) : ?>
					<p class="olzp-muted">Sin movimientos registrados.</p>
				<?php else : ?>
					<ol class="olzp-timeline">
						<?php foreach ( $events as $ev ) : ?>
							<li class="is-<?php echo esc_attr( $ev['type'] ); ?>"><span class="olzp-ti"><?php echo esc_html( olzp_event_icon( $ev['type'] ) ); ?></span><div><b><?php echo esc_html( $ev['info'] ); ?></b><time><?php echo esc_html( olzp_when( $ev['created_at'] ) ); ?></time></div></li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</div>
			<div class="olzp-box">
				<h2>Notas y estado</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="olzp-form">
					<?php wp_nonce_field( 'olzp_action' ); ?>
					<input type="hidden" name="action" value="olzp_action"><input type="hidden" name="do" value="save_prospect"><input type="hidden" name="id" value="<?php echo (int) $id; ?>">
					<label>Estado
						<select name="status">
							<option value="">— Dejar como está (<?php echo esc_html( isset( $labels[ $p['status'] ] ) ? $labels[ $p['status'] ] : $p['status'] ); ?>) —</option>
							<option value="respondio">Respondió</option>
							<option value="cliente">Cliente</option>
							<option value="descartado">Descartado</option>
							<option value="baja">Pidió no contactar</option>
						</select>
					</label>
					<label>Correo<input type="email" name="email" value="<?php echo esc_attr( $p['email'] ); ?>"></label>
					<label>Notas<textarea name="notes" rows="6" placeholder="Llamé el martes, quiere cotización para tienda en línea…"><?php echo esc_textarea( (string) $p['notes'] ); ?></textarea></label>
					<div class="olzp-row">
						<label>Recordarme el<input type="datetime-local" name="remind_at" value="<?php echo ! empty( $p['remind_at'] ) ? esc_attr( str_replace( ' ', 'T', substr( $p['remind_at'], 0, 16 ) ) ) : ''; ?>"></label>
						<label>Qué hacer<input type="text" name="remind_note" maxlength="200" value="<?php echo esc_attr( isset( $p['remind_note'] ) ? $p['remind_note'] : '' ); ?>" placeholder="Llamar para cerrar la propuesta"></label>
					</div>
					<p class="description">Ese día sale en «Contactar hoy» y te suena en el teléfono. Déjalo vacío para quitarlo.</p>
					<p><button class="button button-primary">Guardar</button></p>
				</form>
			</div>
		</div></div>
		<?php
	}
}

/* ───────────────────────── Importar / Exportar ───────────────────────── */

if ( ! function_exists( 'olzp_page_excel' ) ) {
	function olzp_page_excel() {
		global $wpdb;
		olzp_header( 'Importar / Exportar', 'Trabaja tus prospectos en Excel y vuelve a subirlos.' );
		$campaigns = $wpdb->get_results( 'SELECT id, name FROM ' . olzp_table( 'campaigns' ) . ' ORDER BY id DESC LIMIT 100', ARRAY_A );
		$last      = get_transient( 'olzp_import_last_' . get_current_user_id() );
		$xlsx      = olzp_xlsx_available();
		if ( is_array( $last ) ) {
			echo '<div class="olzp-box olzp-result"><h2>Resultado de la última importación</h2><div class="olzp-cards">';
			foreach ( array( 'nuevos' => 'Nuevos', 'actualizados' => 'Actualizados', 'duplicados' => 'Ya existían', 'omitidos' => 'Omitidos' ) as $k => $l ) {
				echo '<div class="olzp-card"><span>' . esc_html( $l ) . '</span><strong>' . (int) $last[ $k ] . '</strong></div>';
			}
			echo '</div>';
			if ( ! empty( $last['columnas'] ) ) {
				$names = array( 'id' => 'ID', 'name' => 'Negocio', 'category' => 'Categoría', 'email' => 'Correo', 'phone' => 'Teléfono', 'website' => 'Web', 'city' => 'Ciudad', 'country' => 'País', 'address' => 'Dirección', 'status' => 'Estado', 'notes' => 'Notas', 'reviews' => 'Reseñas', 'rating' => 'Calificación' );
				$parts = array();
				foreach ( $last['columnas'] as $f => $col ) {
					$parts[] = '"' . $col . '" → ' . ( isset( $names[ $f ] ) ? $names[ $f ] : $f );
				}
				echo '<p class="description">Columnas detectadas: ' . esc_html( implode( ' · ', $parts ) ) . '</p>';
			}
			if ( ! empty( $last['error'] ) ) {
				echo '<div class="olzp-notice olzp-notice-error">' . esc_html( $last['error'] ) . '</div>';
			}
			echo '</div>';
		}
		?>
		<div class="olzp-grid2">
			<div class="olzp-box">
				<h2>Importar</h2>
				<p>Sube un Excel o CSV con tus negocios: listas compradas, clientes actuales o un Excel que exportaste y editaste. Reconoce columnas como Negocio, Correo, Teléfono, Web, Ciudad, Estado y Notas.</p>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="olzp-form">
					<?php wp_nonce_field( 'olzp_action' ); ?>
					<input type="hidden" name="action" value="olzp_action"><input type="hidden" name="do" value="import">
					<label>Archivo (<?php echo $xlsx ? '.xlsx o .csv' : '.csv'; ?>, máx. 10 MB)<input type="file" name="olzp_file" accept="<?php echo $xlsx ? '.xlsx,.csv,.txt' : '.csv,.txt'; ?>" required></label>
					<label>Importar como
						<select name="as">
							<option value="">Prospectos (se diagnostican y contactan solos)</option>
							<option value="cliente">Clientes actuales (nunca se les escribe)</option>
							<option value="descartado">Lista de exclusión (no contactar)</option>
						</select>
					</label>
					<label>Asignar a campaña (opcional)
						<select name="campaign_id"><option value="0">— Ninguna —</option>
							<?php foreach ( $campaigns as $c ) : ?><option value="<?php echo (int) $c['id']; ?>"><?php echo esc_html( $c['name'] ); ?></option><?php endforeach; ?>
						</select>
					</label>
					<label class="olzp-check"><input type="checkbox" name="update" value="1" checked> Si una fila trae ID, actualizar ese prospecto (estado, correo, teléfono, notas)</label>
					<p><button class="button button-primary">Importar</button> <a class="button" href="<?php echo esc_url( olzp_action_url( 'template' ) ); ?>">Descargar plantilla</a></p>
				</form>
				<?php if ( ! $xlsx ) : ?><div class="olzp-notice olzp-notice-warning">Tu servidor no tiene ZipArchive: usa CSV (en Excel: Archivo → Guardar como → CSV UTF-8).</div><?php endif; ?>
			</div>
			<div class="olzp-box">
				<h2>Exportar</h2>
				<p>Descarga todos tus prospectos con sus datos, problemas, enlace de auditoría y estado. Puedes filtrar primero en <a href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos' ) ); ?>">Prospectos</a> y exportar solo esos.</p>
				<p>
					<?php if ( $xlsx ) : ?><a class="button button-primary" href="<?php echo esc_url( olzp_action_url( 'export', array( 'format' => 'xlsx' ) ) ); ?>">Exportar todo a Excel</a><?php endif; ?>
					<a class="button" href="<?php echo esc_url( olzp_action_url( 'export', array( 'format' => 'csv' ) ) ); ?>">Exportar a CSV</a>
				</p>
				<h3>Ida y vuelta</h3>
				<ol class="olzp-steps">
					<li>Exporta a Excel.</li>
					<li>Revisa la lista y cambia la columna <b>Estado</b> (por ejemplo "Cliente" o "Descartado"), corrige correos o agrega notas. No borres la columna <b>ID</b>.</li>
					<li>Vuelve a importar el mismo archivo: se actualizan esos prospectos y los marcados como cliente o descartado dejan de recibir correos.</li>
				</ol>
			</div>
		</div></div>
		<?php
	}
}

/* ───────────────────────── Ajustes ───────────────────────── */

if ( ! function_exists( 'olzp_page_settings' ) ) {
	function olzp_page_settings() {
		$s = olzp_get_settings();
		olzp_header( 'Ajustes' );
		$field = function ( $label, $name, $type = 'text', $help = '' ) use ( $s ) {
			echo '<label>' . esc_html( $label );
			if ( 'textarea' === $type ) {
				$tv = 'mailboxes' === $name && function_exists( 'olzp_mailboxes_masked' ) ? olzp_mailboxes_masked( (string) $s[ $name ] ) : (string) $s[ $name ];
				echo '<textarea name="s[' . esc_attr( $name ) . ']" rows="4">' . esc_textarea( $tv ) . '</textarea>';
			} else {
				// «new-password»: que el navegador no meta aquí tu clave de WordPress (con «off» Chrome igual la rellena).
				echo '<input type="' . esc_attr( $type ) . '" name="s[' . esc_attr( $name ) . ']" value="' . esc_attr( (string) $s[ $name ] ) . '" autocomplete="' . ( 'password' === $type ? 'new-password' : 'off' ) . '" data-lpignore="true">';
			}
			echo '</label>';
			if ( $help ) {
				echo '<p class="description">' . esc_html( $help ) . '</p>';
			}
		};
		$tpls = array(
			'sin_web'   => 'Negocio sin web',
			'problemas' => 'Web con problemas',
			'caida'     => 'Web caída o dominio vencido',
			'seg1'      => 'Seguimiento 1',
			'seg2'      => 'Seguimiento 2 (último)',
		);
		$days_names = array( 1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="olzp-form">
			<?php wp_nonce_field( 'olzp_action' ); ?>
			<input type="hidden" name="action" value="olzp_action"><input type="hidden" name="do" value="save_settings">
			<button type="submit" class="olzp-default-submit" tabindex="-1" aria-hidden="true">Guardar</button>
			<nav class="olzp-tabs" data-olzp-tabs>
				<a href="#" class="is-active" data-olzp-tab="t-fuentes">Fuentes</a>
				<a href="#" data-olzp-tab="t-envio">Envío</a>
				<a href="#" data-olzp-tab="t-auditoria">Auditoría</a>
				<a href="#" data-olzp-tab="t-diseno">Diseño</a>
				<a href="#" data-olzp-tab="t-plantillas">Plantillas</a>
				<a href="#" data-olzp-tab="t-buzon">Respuestas</a>
				<a href="#" data-olzp-tab="t-contacto">Contacto</a>
				<a href="#" data-olzp-tab="t-avisos">Avisos</a>
			</nav>

			<section class="olzp-box" id="t-fuentes">
				<?php $field( 'API key de Google Places (New)', 'google_key', 'password', 'Google Cloud → habilita "Places API (New)" → Credenciales → crea una clave y restríngela a esa API.' ); ?>
				<?php $field( 'Máximo de consultas a Google por día (hasta 30)', 'google_daily_max', 'number', 'Cada consulta trae hasta 20 negocios. 30 al día × 30 días ≈ 900, dentro de las ~1.000 gratis al mes.' ); ?>
				<?php $field( 'Presupuesto mensual de consultas a Google (0–900)', 'google_monthly_max', 'number', '0 = Google Places apagado. Revisa que otros proyectos de tu cuenta de facturación no usen la misma capa gratis.' ); ?>
				<p>Usadas este mes (hora del Pacífico): <?php echo (int) olzp_google_count_month(); ?> / <?php echo (int) olzp_google_month_max(); ?> · hoy: <?php echo (int) olzp_google_count_today(); ?> / <?php echo (int) olzp_google_daily_max(); ?>. Incluye intentos fallidos.</p>
				<p><a class="button" href="<?php echo esc_url( olzp_action_url( 'test_google' ) ); ?>">Probar la clave de Google</a> <span class="description">Guarda primero. Hace una búsqueda de prueba y te dice exactamente qué falta si falla.</span></p>
				<hr>
				<?php $field( 'API key de Serper.dev (Google Maps y búsqueda web)', 'serper_key', 'password', 'Crea una cuenta en serper.dev: trae créditos de prueba gratis. Sirve para buscar en Google Maps y para encontrar el correo, la web o las redes de los negocios que no los tienen.' ); ?>
				<?php $field( 'Máximo de consultas a Serper por día', 'serper_daily_max', 'number' ); ?>
				<p><a class="button" href="<?php echo esc_url( olzp_action_url( 'test_serper' ) ); ?>">Probar la clave de Serper</a></p>
				<label class="olzp-check"><input type="checkbox" name="s[enrich_enabled]" value="1" <?php checked( $s['enrich_enabled'] ); ?>> Buscar en Google el correo, la web y las redes de los prospectos sin correo</label>
				<div class="olzp-row">
					<?php $field( 'Prospectos a enriquecer por ciclo', 'enrich_per_tick', 'number' ); ?>
					<?php $field( 'Consultas de búsqueda por campaña y ciclo', 'search_steps', 'number', 'Más alto = la campaña avanza más rápido.' ); ?>
				</div>
				<?php $field( 'País por defecto para Google (código de 2 letras)', 'default_gl', 'text', 'co = Colombia, ve = Venezuela, mx = México, es = España…' ); ?>
				<hr>
				<?php $field( 'Puntaje mínimo para contactar (0–100)', 'min_score', 'number', 'Más alto = solo negocios con problemas más graves o sin web.' ); ?>
				<?php $field( 'Webs a revisar por ciclo', 'scan_batch', 'number', 'Se detiene sola a los 2 minutos de cada ciclo. Las fichas sin web se revisan al instante.' ); ?>
			</section>

			<section class="olzp-box" id="t-envio" hidden>
				<label>Modo
					<select name="s[mode]">
						<option value="auto" <?php selected( $s['mode'], 'auto' ); ?>>Automático: redacta y envía solo</option>
						<option value="aprobacion" <?php selected( $s['mode'], 'aprobacion' ); ?>>Con aprobación: espera tu visto bueno</option>
					</select>
				</label>
				<label class="olzp-check"><input type="checkbox" name="s[auto_enqueue]" value="1" <?php checked( $s['auto_enqueue'] ); ?>> Poner en cola automáticamente a los prospectos con oportunidad</label>
				<div class="olzp-row">
					<?php $field( 'Nombre del remitente', 'from_name' ); ?>
					<?php $field( 'Correo remitente', 'from_email', 'email', 'Usa un buzón de tu dominio (p. ej. contacto@olzmedia.com) con SPF y DKIM configurados.' ); ?>
				</div>
				<?php $field( 'Responder a (opcional)', 'reply_to', 'email' ); ?>
				<?php $dh = olzp_domain_health(); ?>
				<div class="olzp-deliver">
					<h3>¿Llegan a la bandeja de entrada? <?php echo $dh['domain'] ? '<small>' . esc_html( $dh['domain'] ) . '</small>' : ''; ?></h3>
					<?php if ( ! $dh['domain'] ) : ?>
						<p class="description">Pon tu «Correo remitente» (por ejemplo info@olzmedia.com) y guarda para revisar tu dominio.</p>
					<?php else : ?>
						<ul class="olzp-dh">
							<?php foreach ( $dh['checks'] as $c ) : ?>
								<li class="is-<?php echo esc_attr( $c[0] ); ?>"><b><?php echo esc_html( $c[1] ); ?></b><span><?php echo esc_html( $c[2] ); ?></span></li>
							<?php endforeach; ?>
						</ul>
						<p><a class="button" href="<?php echo esc_url( olzp_action_url( 'dns_recheck' ) ); ?>">Revisar de nuevo</a> <span class="description">Los cambios de DNS pueden tardar hasta unas horas en verse.</span></p>
					<?php endif; ?>
					<h3>Servicio de envío</h3>
					<label class="olzp-check"><input type="checkbox" name="s[smtp_enabled]" value="1" <?php checked( $s['smtp_enabled'] ); ?>> Enviar por un servicio de correo (recomendado para 100+ al día) en vez del correo del hosting</label>
					<div class="olzp-row">
						<label>Servicio
							<select name="s[smtp_preset]">
								<?php foreach ( olzp_smtp_presets() as $pk => $pv ) : ?>
									<option value="<?php echo esc_attr( $pk ); ?>" <?php selected( $s['smtp_preset'], $pk ); ?>><?php echo esc_html( $pv[0] ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<?php $field( 'Servidor SMTP', 'smtp_host', 'text', 'Se llena solo con Brevo, SES o Google. Con SES puedes cambiar la región.' ); ?>
					</div>
					<div class="olzp-row">
						<?php $field( 'Puerto', 'smtp_port', 'number' ); ?>
						<label>Cifrado
							<select name="s[smtp_secure]">
								<option value="tls" <?php selected( $s['smtp_secure'], 'tls' ); ?>>TLS (587)</option>
								<option value="ssl" <?php selected( $s['smtp_secure'], 'ssl' ); ?>>SSL (465)</option>
								<option value="" <?php selected( $s['smtp_secure'], '' ); ?>>Ninguno</option>
							</select>
						</label>
					</div>
					<div class="olzp-row">
						<?php $field( 'Usuario SMTP', 'smtp_user', 'text', 'Brevo: tu «login SMTP» (en Brevo → SMTP y API).' ); ?>
						<?php $field( 'Clave SMTP', 'smtp_pass', 'password', 'Brevo: crea una «clave SMTP». No es la contraseña de tu cuenta.' ); ?>
					</div>
					<p class="description">Brevo: crea la cuenta gratis, valida olzmedia.com en «Remitentes y dominios» (te da los registros DKIM y SPF para tu DNS), copia el login y la clave SMTP aquí y toca «Enviarme un correo de prueba».</p>
					<h3>Buzones que se turnan</h3>
					<p class="description">Crea 2 a 5 correos en tu hosting (por ejemplo claudio@, hola@, equipo@ en olzmedia.com o mejor en un dominio aparte como olzmedia.co) y ponlos aquí. Los correos se reparten entre todos, cada buzón calienta solo (20 el primer día y +10 cada día hasta su límite) y los seguimientos salen del mismo buzón que el primero. Las respuestas igual te llegan a tu «correo de respuestas».</p>
					<?php $field( 'Uno por línea: correo | contraseña | límite por día | servidor | puerto', 'mailboxes', 'textarea', 'Ej.: hola@olzmedia.co | MiClave123 | 50 | smtp.hostinger.com | 465. Si no pones servidor se usa ' . ( '' !== trim( (string) $s['mail_host'] ) ? esc_html( $s['mail_host'] ) . ' con el puerto ' . (int) $s['mail_port'] : 'mail.su-dominio con el puerto 587' ) . '. Sin contraseña se envía por Brevo o SES cambiando solo el remitente. Las contraseñas guardadas se muestran como ********: déjalas así y no cambian.' ); ?>
					<?php if ( function_exists( 'olzp_mailbox_status' ) ) : ?>
						<table class="widefat striped olzp-mbox"><thead><tr><th>Buzón</th><th>Hoy</th><th>Rebotes 7 días</th><th>Estado</th></tr></thead><tbody>
							<?php foreach ( olzp_mailbox_status() as $mbs ) : ?><tr><td><?php echo esc_html( $mbs['email'] ); ?></td><td><?php echo (int) $mbs['sent'] . ' / ' . (int) $mbs['cap']; ?></td><td><?php echo esc_html( $mbs['bounces'] . ' %' ); ?></td><td><?php if ( $mbs['paused'] ) : ?><b style="color:#B42318">⛔ En pausa</b><br><small><?php echo esc_html( $mbs['reason'] ); ?></small><br><a href="<?php echo esc_url( olzp_action_url( 'mbox_resume', array( 'box' => $mbs['key'] ) ) ); ?>">Reanudar</a><?php else : ?><span style="color:#16A34A">● Enviando</span><?php endif; ?></td></tr><?php endforeach; ?>
						</tbody></table>
						<p class="description">Freno automático: si un buzón pasa del 3 % de rebotes (con 20 o más enviados en 7 días) o falla 3 veces seguidas, se pausa solo y te avisa. Los demás siguen enviando.</p>
						<?php if ( olzp_mailboxes() ) : ?><p><a class="button" href="<?php echo esc_url( olzp_action_url( 'mailbox_test' ) ); ?>">Probar los buzones</a> <span class="description">Envía un correo de prueba desde cada uno a tu correo de respuestas. Guarda antes los cambios.</span></p><?php endif; ?>
					<?php endif; ?>
					<label class="olzp-check"><input type="checkbox" name="s[guess_emails]" value="1" <?php checked( $s['guess_emails'] ); ?>> Adivinar el correo de negocios con web propia que no lo publican (prueba info@, si rebota contacto@ y luego ventas@; se detiene solo si rebotan más del 15 %)</label>
				</div>
				<?php $field( 'Firma', 'firma', 'textarea' ); ?>
				<div class="olzp-row">
					<?php $field( 'Meta de correos por día (hasta 300)', 'daily_limit', 'number', 'Con el calentamiento activo, empieza en 40 y sube 20 cada día hasta esta meta. Hoy: ' . olzp_daily_limit_main() . ' desde el principal' . ( olzp_daily_limit() > olzp_daily_limit_main() ? ' + ' . ( olzp_daily_limit() - olzp_daily_limit_main() ) . ' de los buzones extra' : '' ) . '.' ); ?>
					<?php $field( 'Máximo por ciclo de 5 min', 'per_tick', 'number', 'Los correos se reparten solos en el horario; esto es solo el tope.' ); ?>
				</div>
				<?php $field( 'WhatsApp por día (lista «WhatsApp de hoy» en la app del teléfono)', 'wa_daily', 'number', 'Los mandas tú desde el teléfono, con el mensaje y el enlace a su diagnóstico ya escritos. 20–40 al día es seguro para que WhatsApp no marque tu número.' ); ?>
				<label class="olzp-check"><input type="checkbox" name="s[warmup]" value="1" <?php checked( $s['warmup'] ); ?>> Calentamiento automático: subir de a poco y frenar si rebotan más del 5 % (recomendado para no caer en spam)</label>
				<div class="olzp-row">
					<?php $field( 'Hora de inicio (0–23)', 'window_start', 'number' ); ?>
					<?php $field( 'Hora de fin (0–23)', 'window_end', 'number' ); ?>
				</div>
				<?php if ( 'ilpedido' === olzp_brand_key() ) : ?>
				<label class="olzp-check"><input type="checkbox" name="s[offer_agenmarka]" value="1" <?php checked( $s['offer_agenmarka'] ); ?>> Ofrecer Agenmarka (citas) a salud, belleza y servicios. Apágalo si Agenmarka tiene su propia web con su plugin, para no escribirle dos veces al mismo negocio.</label>
				<?php endif; ?>
				<label class="olzp-check"><input type="checkbox" name="s[skip_holidays]" value="1" <?php checked( $s['skip_holidays'] ); ?>> Respetar la Ley 2300: no enviar domingos ni festivos de Colombia, y solo de 7:00 a 19:00 (sábado 8:00 a 15:00)</label>
				<p>Días de envío:
				<?php foreach ( $days_names as $n => $l ) : ?>
					<label class="olzp-check"><input type="checkbox" name="s[days][]" value="<?php echo (int) $n; ?>" <?php checked( in_array( $n, array_map( 'intval', (array) $s['days'] ), true ) ); ?>> <?php echo esc_html( $l ); ?></label>
				<?php endforeach; ?>
				</p>
				<div class="olzp-row">
					<?php $field( 'Seguimiento 1: días después', 'seg1_days', 'number', '0 = sin seguimiento.' ); ?>
					<?php $field( 'Seguimiento 2: días después del 1', 'seg2_days', 'number' ); ?>
				</div>
				<label class="olzp-check"><input type="checkbox" name="s[track_opens]" value="1" <?php checked( $s['track_opens'] ); ?>> Registrar aperturas</label>
				<label class="olzp-check"><input type="checkbox" name="s[verify_email]" value="1" <?php checked( $s['verify_email'] ); ?>> Verificar que el dominio del correo reciba mensajes (MX) antes de enviar</label>
				<p><a class="button" href="<?php echo esc_url( olzp_action_url( 'send_test' ) ); ?>">Enviarme un correo de prueba</a></p>
			</section>

			<section class="olzp-box" id="t-auditoria" hidden>
				<p>Cada prospecto recibe una página privada con su diagnóstico (captura en celular, notas de Google y problemas explicados). El enlace va en el correo con la variable <code>{auditoria}</code> y te avisamos cuando la abre.</p>
				<label class="olzp-check"><input type="checkbox" name="s[audit_enabled]" value="1" <?php checked( $s['audit_enabled'] ); ?>> Analizar las webs con Google PageSpeed (captura y notas)</label>
				<?php $field( 'API key de PageSpeed Insights (opcional)', 'psi_key', 'password', 'Si la dejas vacía se usa la de Google Places. Habilita "PageSpeed Insights API" en el mismo proyecto de Google Cloud; es gratis.' ); ?>
				<p><a class="button" href="<?php echo esc_url( olzp_action_url( 'test_psi' ) ); ?>">Probar PageSpeed</a> <span class="description">Analiza tu propia web como prueba.</span></p>
				<?php $field( 'Diagnósticos por ciclo de 5 min (hasta 12)', 'audits_per_tick', 'number', 'Se hacen de a 3 a la vez (celular y computador). Cada tanda tarda entre 20 y 60 segundos.' ); ?>
				<p class="description">Tu número de WhatsApp se configura en <b>Diseño → Firma</b>.</p>
				<?php $field( 'Mensaje que te llega por WhatsApp', 'cta_text', 'text', 'Variable: {nombre}' ); ?>
			</section>

			<section class="olzp-box" id="t-diseno" hidden>
				<p>Así se ven tus correos. Los cambios aparecen en la vista previa de abajo al instante; se aplican a los correos reales cuando tocas <b>Guardar ajustes</b>.</p>
				<div class="olzp-row">
					<?php $field( 'Nombre de la marca', 'brand_name', 'text', 'Con "OLZ Media" se usa el logo de cinco cuadros de tu web.' ); ?>
					<label>Cabecera
						<select name="s[mail_theme]">
							<option value="oscuro" <?php selected( $s['mail_theme'], 'oscuro' ); ?>>Oscura (como olzmedia.com)</option>
							<option value="claro" <?php selected( $s['mail_theme'], 'claro' ); ?>>Clara</option>
							<option value="color" <?php selected( $s['mail_theme'], 'color' ); ?>>Del color principal</option>
						</select>
					</label>
				</div>
				<div class="olzp-row">
					<label>Color del botón<span class="olzp-color"><input type="color" value="<?php echo esc_attr( olzp_hex( $s['brand_color'], '#F6C200' ) ); ?>" data-olzp-color="s[brand_color]"><input type="text" name="s[brand_color]" value="<?php echo esc_attr( $s['brand_color'] ); ?>" maxlength="7"></span></label>
					<label>Color de acento<span class="olzp-color"><input type="color" value="<?php echo esc_attr( olzp_hex( $s['accent_color'], '#00D4D4' ) ); ?>" data-olzp-color="s[accent_color]"><input type="text" name="s[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>" maxlength="7"></span></label>
				</div>
				<?php $field( 'Logo en imagen (opcional)', 'logo_url', 'url', 'URL de un PNG con fondo transparente. Vacío = logo de OLZ Media hecho en código, que se ve aunque el correo bloquee las imágenes.' ); ?>
				<?php $field( 'Texto del botón al diagnóstico', 'cta_label' ); ?>
				<h3>Firma</h3>
				<label class="olzp-check"><input type="checkbox" name="s[sig_card]" value="1" <?php checked( $s['sig_card'] ); ?>> Firma OLZ Media: logo, contacto y redes (reemplaza la firma de texto)</label>
				<div class="olzp-row">
					<?php $field( 'Tu nombre', 'sig_name' ); ?>
					<?php $field( 'Cargo', 'sig_role' ); ?>
				</div>
				<?php $field( 'Tu número de WhatsApp', 'cta_whatsapp', 'text', 'Con código de país, ej.: +57 300 183 0541. Sale visible en la firma y en la página de diagnóstico.' ); ?>
				<?php $field( 'Tu foto (URL, solo para la página de diagnóstico)', 'sig_photo', 'url', 'Sale en "Quién preparó este diagnóstico". La firma del correo usa tu logo.' ); ?>
				<p><strong>Redes sociales</strong> <span class="description">(pega la dirección completa de tu perfil; las vacías no salen)</span></p>
				<div class="olzp-row">
					<?php $field( 'Instagram', 'social_instagram', 'url' ); ?>
					<?php $field( 'Facebook', 'social_facebook', 'url' ); ?>
				</div>
				<div class="olzp-row">
					<?php $field( 'LinkedIn', 'social_linkedin', 'url' ); ?>
					<?php $field( 'TikTok', 'social_tiktok', 'url' ); ?>
				</div>
				<div class="olzp-row">
					<?php $field( 'YouTube', 'social_youtube', 'url' ); ?>
					<?php $field( 'X (Twitter)', 'social_x', 'url' ); ?>
				</div>
				<?php $field( 'Sitio web', 'site_url', 'url' ); ?>
				<label class="olzp-check"><input type="checkbox" name="s[mail_shot]" value="1" <?php checked( $s['mail_shot'] ); ?>> Mostrar en el correo una miniatura de su web (la captura del diagnóstico) que lleva al diagnóstico</label>
				<label class="olzp-check"><input type="checkbox" name="s[mail_diag]" value="1" <?php checked( $s['mail_diag'] ); ?>> Poner el diagnóstico dentro del primer correo (notas de velocidad y Google, y cada problema con su solución), para quien no entra al enlace</label>
				<h3>Trabajos de muestra (página de diagnóstico)</h3>
				<?php $field( 'Uno por línea: Nombre | https://web | nichos (opcional) | imagen (opcional)', 'portfolio', 'textarea', 'Se muestran 3 en cada diagnóstico, primero los del mismo nicho. Si no pones imagen, el plugin toma una captura de la web con Google PageSpeed. Nichos: ' . implode( ', ', array_keys( olzp_niches() ) ) . '.' ); ?>
				<?php
				$shots_ok = 0;
				$shots    = get_option( 'olzp_portfolio_shots', array() );
				foreach ( preg_split( '/\r\n|\r|\n/', (string) $s['portfolio'] ) as $pl ) {
					$pp = array_map( 'trim', explode( '|', $pl ) );
					if ( isset( $pp[1] ) && ( ! empty( $pp[3] ) || ! empty( $shots[ esc_url_raw( $pp[1] ) ] ) ) ) {
						$shots_ok++;
					}
				}
				?>
				<p><a class="button" href="<?php echo esc_url( olzp_action_url( 'portfolio_shots' ) ); ?>">Tomar capturas ahora</a> <span class="description"><?php echo (int) $shots_ok; ?> trabajo(s) con imagen. Si no, se toman solas de a 2 por ciclo.</span></p>
				<h3>Pie del correo</h3>
				<?php $field( 'Datos de la empresa', 'legal_footer', 'text', 'Nombre, actividad y país. Si tienes NIT o dirección, agrégalos: los filtros de spam y los clientes confían más en correos con datos reales.' ); ?>
				<?php $field( 'Por qué le escribes', 'reason_line', 'text', 'Explicar el motivo del correo baja las denuncias de spam.' ); ?>
			</section>

			<section class="olzp-box" id="t-plantillas" hidden>
				<p class="description">Variables: <?php echo olzp_is_web_brand() ? '' : '{producto} (lo que se le ofrece: ' . ( 'ilpedido' === olzp_brand_key() ? 'ilpedido o Agenmarka según el rubro' : olzp_brand( 'name' ) ) . ') {enlace} (su página, con seguimiento) {beneficio} (un párrafo según el rubro) {asunto_oferta} {que_recibe} '; ?>{nombre} {ciudad} {rubro} {rubro_lc} {web} {resenas} {con_resenas} {problemas} {num_problemas} {auditoria} {remitente} {firma} {asunto} {agendar} (enlace para agendar una llamada) {parrafo_rubro} (un párrafo pensado para el rubro del negocio).</p>
				<p class="description">Truco de diseño: deja <b>{auditoria}</b> solo en su párrafo para que se vea como botón, y {problemas} solo en su párrafo para que salga en un recuadro. El pie con tus datos y el enlace de baja se agregan solos.</p>
				<p><a class="button" data-olzp-confirm="¿Volver a los textos recomendados? Se perderán tus cambios en las plantillas." href="<?php echo esc_url( olzp_action_url( 'restore_templates' ) ); ?>">Restaurar textos recomendados</a></p>
				<?php foreach ( $tpls as $k => $l ) : ?>
					<fieldset class="olzp-tpl" data-olzp-preview>
						<legend><?php echo esc_html( $l ); ?></legend>
						<?php $field( 'Asunto', $k . '_subject' ); ?>
						<?php if ( isset( $s[ $k . '_subject_b' ] ) ) : ?>
							<?php
							$ab = olzp_ab_stats_type( $k );
							$ab_txt = $ab['a']['sent'] + $ab['b']['sent'] ? sprintf( 'Últimos 60 días: A %d enviados, %d%% abiertos · B %d enviados, %d%% abiertos.', $ab['a']['sent'], $ab['a']['rate'], $ab['b']['sent'], $ab['b']['rate'] ) : 'Aún sin envíos para comparar.';
							if ( $ab['a']['sent'] >= 30 && $ab['b']['sent'] >= 30 ) {
								$ab_txt .= ' Gana ' . ( $ab['b']['rate'] > $ab['a']['rate'] ? 'B' : 'A' ) . ': sale 8 de cada 10 veces.';
							}
							?>
							<?php $field( 'Asunto B (prueba A/B, opcional)', $k . '_subject_b', 'text', 'Se alternan hasta 30 envíos de cada uno; después sale más el que más se abre. ' . $ab_txt ); ?>
						<?php endif; ?>
						<?php $field( 'Mensaje', $k . '_body', 'textarea' ); ?>
						<div class="olzp-preview" data-olzp-preview-out></div>
					</fieldset>
				<?php endforeach; ?>
				<fieldset class="olzp-tpl">
					<legend>Mensaje de WhatsApp</legend>
					<?php $field( 'Texto', 'wa_template', 'textarea', 'Variables extra: {resumen_wa} (resume el problema principal).' ); ?>
				</fieldset>
			</section>

			<section class="olzp-box" id="t-buzon" hidden>
				<p>Con estos datos el plugin lee tu buzón cada 30 minutos: si alguien responde, detiene sus seguimientos y lo marca como "Respondió"; si un correo rebota, lo excluye.</p>
				<?php if ( ! function_exists( 'imap_open' ) ) : ?>
					<div class="olzp-notice olzp-notice-warning">Tu servidor no tiene la extensión PHP IMAP activa. Actívala en cPanel (Seleccionar versión de PHP → imap) o marca las respuestas a mano.</div>
				<?php endif; ?>
				<div class="olzp-row">
					<?php $field( 'Servidor IMAP', 'imap_host', 'text', 'Ej.: mail.olzmedia.com o imap.gmail.com' ); ?>
					<?php $field( 'Puerto (SSL)', 'imap_port', 'number' ); ?>
				</div>
				<div class="olzp-row">
					<?php $field( 'Usuario', 'imap_user' ); ?>
					<?php $field( 'Contraseña', 'imap_pass', 'password' ); ?>
				</div>
				<?php $field( 'Carpeta', 'imap_folder' ); ?>
				<p><a class="button" href="<?php echo esc_url( olzp_action_url( 'imap_test' ) ); ?>">Probar conexión</a> <span class="description">Guarda primero. Con «Tu hosting» en Envío, si dejas la contraseña vacía se usa la Clave SMTP.</span></p>
			</section>

			<section class="olzp-box" id="t-contacto" hidden>
				<p>Lo que usas en <b>Contactar hoy</b> (WordPress y la app) para responder y cerrar más rápido.</p>
				<h3>Paquetes para la propuesta</h3>
				<?php $field( 'Uno por línea: Nombre | precio | lo que incluye, separado por punto y coma', 'packages', 'textarea', 'Al crear una propuesta eliges el paquete y puedes cambiar el precio. El cliente la ve en una página propia, con botón «Acepto». Te avisamos cuando la abre y cuando la acepta.' ); ?>
				<h3>Agenda de llamadas</h3>
				<label class="olzp-check"><input type="checkbox" name="s[book_enabled]" value="1" <?php checked( $s['book_enabled'] ); ?>> Dejar que los clientes agenden una llamada de 15 minutos (enlace en el correo, el diagnóstico y la propuesta)</label>
				<p><b>Días:</b>
					<?php
					$bdays = array_map( 'intval', explode( ',', (string) $s['book_days'] ) );
					foreach ( array( 1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom' ) as $dn => $dl ) :
						?>
						<label style="margin-right:10px"><input type="checkbox" name="s[book_days][]" value="<?php echo (int) $dn; ?>" <?php checked( in_array( $dn, $bdays, true ) ); ?>> <?php echo esc_html( $dl ); ?></label>
					<?php endforeach; ?>
				</p>
				<?php $field( 'Horas (24 h, separadas por coma)', 'book_hours', 'text', 'Ej.: 9-12, 14-17. Es la hora de tu WordPress (Ajustes → Generales → Zona horaria).' ); ?>
				<?php $field( 'Cada cuánto (minutos)', 'book_slot', 'number', 'Llamadas de 15 minutos con margen: 30 es lo recomendado.' ); ?>
				<?php $field( 'Días hacia adelante', 'book_ahead', 'number' ); ?>
				<?php $field( 'Aviso mínimo (horas)', 'book_notice', 'number', 'No deja agendar con menos de este tiempo.' ); ?>
				<h3>Respuestas rápidas</h3>
				<?php $field( 'Cada respuesta empieza con «## Título» y debajo va el texto', 'quick_replies', 'textarea', 'Salen en «Te respondió»: un toque y se envía por WhatsApp o por correo. Variables: {nombre} {precio_desde} {portafolio} {diagnostico} {remitente}.' ); ?>
			</section>

			<section class="olzp-box" id="t-avisos" hidden>
				<p>Te avisamos al instante en tu celular. Telegram es gratis y llega como una notificación normal.</p>
				<ol class="olzp-steps">
					<li>En Telegram abre <b>@BotFather</b>, escribe <code>/newbot</code> y copia el token que te da.</li>
					<li>Pégalo abajo, guarda y escríbele cualquier mensaje a tu bot nuevo.</li>
					<li>Toca <b>Detectar mi chat</b> y luego <b>Enviar aviso de prueba</b>.</li>
				</ol>
				<div class="olzp-row">
					<?php $field( 'Token del bot de Telegram', 'tg_token', 'password' ); ?>
					<?php $field( 'Chat ID', 'tg_chat' ); ?>
				</div>
				<p>
					<a class="button" href="<?php echo esc_url( olzp_action_url( 'tg_detect' ) ); ?>">Detectar mi chat</a>
					<a class="button" href="<?php echo esc_url( olzp_action_url( 'notify_test' ) ); ?>">Enviar aviso de prueba</a>
				</p>
				<?php $field( 'También avisarme por correo a', 'notify_email', 'email', 'Opcional.' ); ?>
				<p>Avisarme cuando:</p>
				<label class="olzp-check"><input type="checkbox" name="s[notify_reply]" value="1" <?php checked( $s['notify_reply'] ); ?>> Alguien responde (con un extracto de su mensaje)</label><br>
				<label class="olzp-check"><input type="checkbox" name="s[notify_view]" value="1" <?php checked( $s['notify_view'] ); ?>> Alguien abre su diagnóstico, y 🔥 «Llámalo hoy» cuando lo ve 2 veces o abre tus correos 3 veces</label><br>
				<label class="olzp-check"><input type="checkbox" name="s[notify_open]" value="1" <?php checked( $s['notify_open'] ); ?>> Alguien abre el correo (puede ser mucho)</label>
				<h3>Resumen del día</h3>
				<label class="olzp-check"><input type="checkbox" name="s[daily_summary]" value="1" <?php checked( $s['daily_summary'] ); ?>> Mandarme un resumen cada día: encontrados, enviados, abiertos, respuestas y a quién llamar</label>
				<?php $field( 'Hora del resumen (0–23)', 'summary_hour', 'number' ); ?>
				<label class="olzp-check"><input type="checkbox" name="s[weekly_report]" value="1" <?php checked( $s['weekly_report'] ); ?>> Informe semanal los lunes (a tu correo y en la app): qué nichos, ciudades y asuntos trajeron respuestas y ventas</label>
				<label class="olzp-check"><input type="checkbox" name="s[auto_focus]" value="1" <?php checked( $s['auto_focus'] ); ?>> Búsqueda que se ajusta sola: el teléfono busca primero en las campañas que más responden y deja de último las que nadie responde</label>
				<p><a class="button" href="<?php echo esc_url( olzp_action_url( 'test_summary' ) ); ?>">Mandarme el resumen ahora</a></p>
			</section>

			<section class="olzp-box olzp-preview-box" data-olzp-preview-for="t-diseno t-plantillas" hidden>
				<div class="olzp-preview-bar">
					<strong>Vista previa del correo</strong>
					<select name="preview_type" data-olzp-preview-type>
						<option value="problemas">Web con problemas</option>
						<option value="sin_web">Negocio sin web</option>
						<option value="caida">Web caída</option>
						<option value="seg1">Seguimiento 1</option>
						<option value="seg2">Seguimiento 2</option>
					</select>
					<button type="submit" class="button" name="olzp_preview" value="1" formtarget="olzp-preview-frame" data-olzp-preview-btn>Actualizar</button>
					<label class="olzp-check"><input type="checkbox" data-olzp-preview-mobile> Ver como celular</label>
				</div>
				<div class="olzp-frame-wrap"><iframe name="olzp-preview-frame" id="olzp-preview-frame" title="Vista previa del correo" class="olzp-frame"></iframe></div>
			</section>

			<p><button class="button button-primary">Guardar ajustes</button></p>
		</form></div>
		<?php
	}
}

/* ───────────────────────── Acciones ───────────────────────── */

if ( ! function_exists( 'olzp_sanitize_settings' ) ) {
	/**
	 * Limpia los ajustes enviados desde el formulario (se usa al guardar y en la vista previa).
	 */
	function olzp_sanitize_settings( $in ) {
		$def = olzp_default_settings();
		$out = olzp_get_settings();
		foreach ( $def as $k => $v ) {
			if ( 'days' === $k ) {
				$out[ $k ] = isset( $in['days'] ) ? array_values( array_filter( array_map( 'intval', (array) $in['days'] ) ) ) : array();
			} elseif ( in_array( $k, array( 'auto_enqueue', 'track_opens', 'verify_email', 'audit_enabled', 'notify_reply', 'notify_view', 'notify_open', 'enrich_enabled', 'sig_card', 'warmup', 'daily_summary', 'mail_shot', 'mail_diag', 'smtp_enabled', 'guess_emails', 'book_enabled', 'auto_focus', 'weekly_report', 'skip_holidays', 'offer_agenmarka' ), true ) ) {
				$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
			} elseif ( 'book_days' === $k ) {
				$out[ $k ] = isset( $in['book_days'] ) ? implode( ',', array_values( array_intersect( array_map( 'intval', (array) $in['book_days'] ), range( 1, 7 ) ) ) ) : '';
						} elseif ( ! array_key_exists( $k, $in ) ) {
				continue;
			} elseif ( is_int( $v ) ) {
				$out[ $k ] = max( 0, (int) $in[ $k ] );
			} elseif ( substr( $k, -5 ) === '_body' || in_array( $k, array( 'firma', 'wa_template', 'trust_clients', 'portfolio', 'packages', 'quick_replies' ), true ) ) {
				$out[ $k ] = sanitize_textarea_field( $in[ $k ] );
			} elseif ( in_array( $k, array( 'from_email', 'reply_to', 'notify_email' ), true ) ) {
				$out[ $k ] = sanitize_email( $in[ $k ] );
			} elseif ( in_array( $k, array( 'brand_color', 'accent_color' ), true ) ) {
			$out[ $k ] = olzp_hex( $in[ $k ], $v );
		} elseif ( in_array( $k, array( 'logo_url', 'sig_photo', 'site_url' ), true ) ) {
			$out[ $k ] = esc_url_raw( trim( (string) $in[ $k ] ) );
		} elseif ( in_array( $k, array( 'imap_pass', 'smtp_pass', 'mailboxes' ), true ) ) {
				$out[ $k ] = trim( (string) $in[ $k ] );
				if ( 'mailboxes' === $k && function_exists( 'olzp_mailboxes_unmask' ) ) {
					$out[ $k ] = olzp_mailboxes_unmask( $out[ $k ], (string) olzp_setting( 'mailboxes' ) );
				}
			} else {
				$out[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		$out['google_monthly_max'] = min( 900, (int) $out['google_monthly_max'] );
		$out['google_daily_max']   = min( 30, (int) $out['google_daily_max'] );
		$out['window_start'] = min( 23, $out['window_start'] );
		$out['window_end']   = min( 24, max( $out['window_start'] + 1, $out['window_end'] ) );
		$out['min_score']    = min( 100, $out['min_score'] );
		$out['per_tick']     = max( 1, min( 10, $out['per_tick'] ) );
		$out['daily_limit']  = min( 300, (int) $out['daily_limit'] );
		$out['summary_hour'] = max( 0, min( 23, (int) $out['summary_hour'] ) );
		$out['wa_daily']     = max( 0, min( 200, (int) $out['wa_daily'] ) );
		$out['book_slot']    = max( 15, min( 120, (int) $out['book_slot'] ) );
		$out['book_ahead']   = max( 1, min( 30, (int) $out['book_ahead'] ) );
		$out['book_notice']  = max( 0, min( 72, (int) $out['book_notice'] ) );
		$presets             = olzp_smtp_presets();
		$out['smtp_preset']  = isset( $presets[ $out['smtp_preset'] ] ) ? $out['smtp_preset'] : 'otro';
		$pr                  = $presets[ $out['smtp_preset'] ];
		if ( $pr[1] && ( '' === trim( (string) $out['smtp_host'] ) || 'ses' !== $out['smtp_preset'] || false === strpos( (string) $out['smtp_host'], 'amazonaws.com' ) ) ) {
			$out['smtp_host']   = $pr[1];
			$out['smtp_port']   = $pr[2];
			$out['smtp_secure'] = $pr[3];
		}
		$out['smtp_port']   = max( 1, min( 65535, (int) $out['smtp_port'] ) );
		$out['smtp_secure'] = in_array( $out['smtp_secure'], array( 'tls', 'ssl', '' ), true ) ? $out['smtp_secure'] : 'tls';
		$out['mode']         = 'aprobacion' === $out['mode'] ? 'aprobacion' : 'auto';
		$out['audits_per_tick'] = max( 1, min( 12, $out['audits_per_tick'] ) );
		$out['enrich_per_tick'] = max( 1, min( 10, $out['enrich_per_tick'] ) );
		$out['search_steps']    = max( 1, min( 30, $out['search_steps'] ) );
		$out['default_gl']      = strtolower( substr( preg_replace( '/[^a-z]/i', '', $out['default_gl'] ), 0, 2 ) );
		$out['default_gl']      = $out['default_gl'] ? $out['default_gl'] : 'co';
		$out['tg_token']     = preg_replace( '/[^A-Za-z0-9:_\-]/', '', $out['tg_token'] );
		$out['tg_chat']      = preg_replace( '/[^0-9\-@A-Za-z_]/', '', $out['tg_chat'] );
		$out['mail_theme']   = in_array( $out['mail_theme'], array( 'oscuro', 'claro', 'color' ), true ) ? $out['mail_theme'] : 'oscuro';
		return $out;
	}
}

if ( ! function_exists( 'olzp_google_error_hint' ) ) {
	/**
	 * Traduce el error de Google a lo que hay que hacer en Google Cloud.
	 */
	function olzp_google_error_hint( $msg ) {
		$m = strtolower( (string) $msg );
		if ( false !== strpos( $m, 'falta la api key' ) ) {
			return 'Pega la clave en este campo y toca Guardar ajustes antes de probar.';
		}
		if ( false !== strpos( $m, 'api key not valid' ) || false !== strpos( $m, 'api_key_invalid' ) ) {
			return 'La clave está mal copiada o fue borrada. Cópiala de nuevo desde Google Cloud → Credenciales.';
		}
		if ( false !== strpos( $m, 'referer' ) || false !== strpos( $m, 'referrer' ) ) {
			return 'La clave tiene restricción de "sitios web (HTTP referrers)", que bloquea al servidor. En Google Cloud → Credenciales → tu clave: pon "Restricciones de aplicaciones: Ninguna" o "Direcciones IP" (la IP de tu hosting) y deja la restricción de API en Places API (New).';
		}
		if ( false !== strpos( $m, 'ip address' ) || false !== strpos( $m, 'not authorized to use this api key' ) ) {
			return 'La clave está restringida a otras IP. Agrega la IP de tu hosting en Google Cloud → Credenciales → tu clave.';
		}
		if ( false !== strpos( $m, 'billing' ) ) {
			return 'Falta activar la facturación del proyecto: Google Cloud → Facturación → vincula una tarjeta. Google da crédito mensual gratis, pero exige la cuenta de facturación.';
		}
		if ( false !== strpos( $m, 'has not been used' ) || false !== strpos( $m, 'is disabled' ) || false !== strpos( $m, 'service_disabled' ) || false !== strpos( $m, 'blocked' ) ) {
			return 'La API no está habilitada. En Google Cloud → APIs y servicios → Biblioteca, busca "Places API (New)" (no la antigua "Places API") y toca Habilitar. Si la clave tiene restricción de API, agrega también Places API (New). Espera 2–5 minutos y prueba de nuevo.';
		}
		if ( false !== strpos( $m, 'quota' ) || false !== strpos( $m, 'tope diario' ) ) {
			return 'Tu proyecto de Google Cloud llegó a su tope diario. Súbelo en Google Cloud → APIs y servicios → Places API (New) → Cuotas y límites del sistema → «SearchTextRequest per day» → Editar.';
		}
		if ( false !== strpos( $m, 'límite diario' ) ) {
			return 'Sube el máximo de consultas por día en este mismo formulario.';
		}
		if ( false !== strpos( $m, 'curl' ) || false !== strpos( $m, 'timed out' ) || false !== strpos( $m, 'resolve' ) ) {
			return 'Tu hosting no pudo conectarse con Google. Pregunta a tu proveedor si bloquea conexiones salientes a places.googleapis.com.';
		}
		return 'Revisa en Google Cloud que la API "Places API (New)" esté habilitada, que el proyecto tenga facturación y que la clave no tenga restricción de sitios web.';
	}
}

if ( ! function_exists( 'olzp_send_table' ) ) {
	/**
	 * Descarga una tabla como .xlsx o .csv (UTF-8 con BOM, protegido contra fórmulas).
	 */
	function olzp_send_table( $filename, $headers, $rows, $format = 'xlsx' ) {
		nocache_headers();
		if ( 'xlsx' === $format ) {
			if ( ! function_exists( 'wp_tempnam' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$tmp = wp_tempnam( $filename . '.xlsx' );
			if ( $tmp && olzp_xlsx_write( $tmp, $headers, $rows ) ) {
				header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
				header( 'Content-Disposition: attachment; filename=' . $filename . '.xlsx' );
				header( 'Content-Length: ' . filesize( $tmp ) );
				readfile( $tmp );
				@unlink( $tmp );
				return;
			}
		}
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, $headers );
		foreach ( $rows as $r ) {
			fputcsv( $out, array_map( 'olzp_csv_safe', $r ) );
		}
		fclose( $out );
	}
}

add_action( 'wp_ajax_olzp_live', 'olzp_ajax_live' );
if ( ! function_exists( 'olzp_ajax_live' ) ) {
	function olzp_ajax_live() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Sin permiso.', 403 );
		}
		check_ajax_referer( 'olzp_live', 'nonce' );
		wp_send_json_success( olzp_live_payload( isset( $_REQUEST['after'] ) ? (int) $_REQUEST['after'] : 0 ) );
	}
}

add_action( 'wp_ajax_olzp_run_tick', 'olzp_ajax_run_tick' );
if ( ! function_exists( 'olzp_ajax_run_tick' ) ) {
	function olzp_ajax_run_tick() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Sin permiso.', 403 );
		}
		check_ajax_referer( 'olzp_live', 'nonce' );
		if ( get_transient( 'olzp_tick_lock' ) ) {
			wp_send_json_success( array( 'busy' => true ) );
		}
		ignore_user_abort( true );
		olzp_tick();
		wp_send_json_success( array( 'done' => true ) );
	}
}

add_action( 'admin_post_olzp_action', 'olzp_handle_action' );
if ( ! function_exists( 'olzp_handle_action' ) ) {
	function olzp_handle_action() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( 'olzp_action' );
		if ( ! empty( $_POST['olzp_preview'] ) ) {
			$preview = olzp_sanitize_settings( isset( $_POST['s'] ) ? wp_unslash( (array) $_POST['s'] ) : array() );
			nocache_headers();
			header( 'Content-Type: text/html; charset=UTF-8' );
			echo olzp_email_preview( $preview, isset( $_POST['preview_type'] ) ? sanitize_key( $_POST['preview_type'] ) : 'problemas' ); // phpcs:ignore
			exit;
		}
		$do   = isset( $_REQUEST['do'] ) ? sanitize_key( $_REQUEST['do'] ) : '';
		$id   = isset( $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0;
		$ids  = isset( $_POST['ids'] ) ? array_map( 'intval', (array) $_POST['ids'] ) : array();
		$back = wp_get_referer() ? wp_get_referer() : olzp_admin_url( 'olzp' );
		$ct   = olzp_table( 'campaigns' );
		$qt   = olzp_table( 'queue' );

		switch ( $do ) {
			case 'save_settings':
				$out = olzp_sanitize_settings( isset( $_POST['s'] ) ? wp_unslash( (array) $_POST['s'] ) : array() );
				update_option( 'olzp_settings', $out, false );
				olzp_flash( 'Ajustes guardados.' );
				break;

			case 'save_campaign':
				$niches = olzp_niches();
				$picked_n = isset( $_POST['niches'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['niches'] ) ) : array();
				if ( isset( $_POST['niche'] ) ) {
					$picked_n[] = sanitize_key( $_POST['niche'] );
				}
				$picked_n = array_values( array_unique( array_filter( $picked_n ) ) );
				$custom   = sanitize_text_field( wp_unslash( isset( $_POST['keyword'] ) ? $_POST['keyword'] : '' ) );
				$jobs     = array(); // nicho => [etiqueta, búsquedas, etiquetas OSM]
				foreach ( $picked_n as $nk ) {
					if ( isset( $niches[ $nk ] ) ) {
						$jobs[ $nk ] = array( $niches[ $nk ][1], $niches[ $nk ][2], $niches[ $nk ][3] );
					} elseif ( 'otro' === $nk && '' !== $custom ) {
						$cv          = olzp_campaign_variants( $custom );
						$jobs['otro'] = array( $cv ? ucfirst( $cv[0] ) . ( count( $cv ) > 1 ? ' (+' . ( count( $cv ) - 1 ) . ')' : '' ) : $custom, $custom, '' );
					}
				}
				$locs    = preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( wp_unslash( isset( $_POST['locations'] ) ? $_POST['locations'] : '' ) ) );
				$picked  = isset( $_POST['locs'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['locs'] ) ) : array();
				$picked  = array_values( array_filter( $picked, 'olzp_location_is_known' ) );
				$locs    = array_values( array_unique( array_filter( array_map( 'trim', array_merge( $picked, $locs ) ), 'strlen' ) ) );
				$sources = array();
				if ( ! empty( $_POST['src_google'] ) ) {
					$sources[] = 'google';
				}
				if ( ! empty( $_POST['src_gmaps'] ) ) {
					$sources[] = 'gmaps';
				}
				if ( ! empty( $_POST['src_osm'] ) ) {
					$sources[] = 'osm';
				}
				if ( ! empty( $_POST['src_movil'] ) ) {
					$sources[] = 'movil';
				}
				if ( ! $sources ) {
					$sources = array( 'osm' );
				}
				$target = isset( $_POST['target'] ) ? sanitize_key( $_POST['target'] ) : 'todos';
				$n      = 0;
				$osm_in = trim( (string) ( isset( $_POST['osm_tags'] ) ? $_POST['osm_tags'] : '' ) );
				foreach ( $jobs as $nk => $job ) {
					list( $label, $keyword, $n_tags ) = $job;
					foreach ( $locs as $loc ) {
						$loc = trim( $loc );
						if ( '' === $loc || '' === $keyword || $n >= 5000 ) {
							continue;
						}
						$wpdb->insert(
							$ct,
							array(
								'name'        => $label . ' — ' . $loc,
								'niche'       => $nk,
								'grid'        => empty( $_POST['grid'] ) ? 0 : 1,
								'step_km'     => max( 1, min( 20, (float) ( isset( $_POST['step_km'] ) ? $_POST['step_km'] : 3 ) ) ),
								'keyword'     => $keyword,
								'location'    => $loc,
								'radius_km'   => max( 1, min( 50, (int) ( isset( $_POST['radius_km'] ) ? $_POST['radius_km'] : 10 ) ) ),
								'sources'     => implode( ',', $sources ),
								'osm_tags'    => '' !== $osm_in ? sanitize_textarea_field( wp_unslash( $_POST['osm_tags'] ) ) : $n_tags,
								'target'      => in_array( $target, array( 'todos', 'sin_web', 'con_problemas' ), true ) ? $target : 'todos',
								'min_reviews' => max( 0, (int) ( isset( $_POST['min_reviews'] ) ? $_POST['min_reviews'] : 0 ) ),
								'active'      => 1,
								'created_at'  => olzp_now(),
							)
						);
						$n++;
					}
				}
				olzp_flash( $n ? $n . ' campaña(s) creada(s). Toca «Buscar ahora» o espera el próximo ciclo; en el Panel verás en vivo cómo avanza.' : 'Marca al menos un nicho (o escribe el tipo de negocio en «Otro») y al menos una ciudad.', $n ? 'success' : 'error' );
				break;

			case 'update_campaign':
				$old = olzp_get_campaign( $id );
				if ( ! $old ) {
					olzp_flash( 'La campaña no existe.', 'error' );
					break;
				}
				$sources = array();
				foreach ( array( 'google', 'gmaps', 'osm', 'movil' ) as $sname ) {
					if ( ! empty( $_POST[ 'src_' . $sname ] ) ) {
						$sources[] = $sname;
					}
				}
				$target = isset( $_POST['target'] ) ? sanitize_key( $_POST['target'] ) : 'todos';
				$new    = array(
					'keyword'     => sanitize_text_field( wp_unslash( isset( $_POST['keyword'] ) ? $_POST['keyword'] : '' ) ),
					'location'    => sanitize_text_field( wp_unslash( isset( $_POST['location'] ) ? $_POST['location'] : '' ) ),
					'radius_km'   => max( 1, min( 50, (int) ( isset( $_POST['radius_km'] ) ? $_POST['radius_km'] : 10 ) ) ),
					'step_km'     => max( 1, min( 20, (float) ( isset( $_POST['step_km'] ) ? $_POST['step_km'] : 3 ) ) ),
					'grid'        => empty( $_POST['grid'] ) ? 0 : 1,
					'sources'     => implode( ',', $sources ? $sources : array( 'osm' ) ),
					'osm_tags'    => sanitize_textarea_field( wp_unslash( isset( $_POST['osm_tags'] ) ? $_POST['osm_tags'] : '' ) ),
					'target'      => in_array( $target, array( 'todos', 'sin_web', 'con_problemas' ), true ) ? $target : 'todos',
					'min_reviews' => max( 0, (int) ( isset( $_POST['min_reviews'] ) ? $_POST['min_reviews'] : 0 ) ),
				);
				if ( '' === $new['keyword'] || '' === $new['location'] ) {
					olzp_flash( 'Completa el tipo de negocio y la ubicación.', 'error' );
					break;
				}
				$variants    = olzp_campaign_variants( $new['keyword'] );
				$new['name'] = ucfirst( $variants[0] ) . ( count( $variants ) > 1 ? ' (+' . ( count( $variants ) - 1 ) . ')' : '' ) . ' — ' . $new['location'];
				$restart     = false;
				foreach ( array( 'keyword', 'location', 'radius_km', 'step_km', 'grid', 'sources', 'osm_tags' ) as $k ) {
					if ( (string) $old[ $k ] !== (string) $new[ $k ] && ! ( is_numeric( $old[ $k ] ) && (float) $old[ $k ] === (float) $new[ $k ] ) ) {
						$restart = true;
					}
				}
				if ( $restart ) {
					$new = array_merge( $new, array( 'google_done' => 0, 'osm_done' => 0, 'google_token' => '', 'search_cursor' => '', 'active' => 1 ) );
					delete_option( 'olzp_mcur_' . $id );
				}
				if ( $old['location'] !== $new['location'] ) {
					$new['lat'] = null;
					$new['lng'] = null;
				}
				$wpdb->update( $ct, $new, array( 'id' => $id ) );
				olzp_flash( $restart ? 'Campaña actualizada. La búsqueda vuelve a empezar con los nuevos datos (sin duplicar lo ya encontrado).' : 'Campaña actualizada.' );
				$back = olzp_admin_url( 'olzp-campanas' );
				break;

			case 'test_psi':
				delete_transient( 'olzp_psi_paused' );
				$r = olzp_psi_run( home_url( '/' ) );
				if ( is_wp_error( $r ) ) {
					olzp_flash( $r->get_error_message() . ' → ' . olzp_psi_error_hint( $r->get_error_message() ), 'error' );
				} else {
					olzp_flash( '✔ PageSpeed funciona: tu web tiene ' . (int) $r['perf'] . '/100 en velocidad desde celular.' );
				}
				break;

			case 'campaign_run':
				$found = olzp_run_campaign( $id, max( 6, (int) olzp_setting( 'search_steps' ) ) );
				olzp_flash( 'Búsqueda ejecutada: ' . $found . ' negocios nuevos. Revisa la actividad si esperabas más.' );
				break;

			case 'campaign_toggle':
				$wpdb->query( $wpdb->prepare( "UPDATE $ct SET active = 1 - active WHERE id = %d", $id ) );
				olzp_flash( 'Campaña actualizada.' );
				break;

			case 'campaign_reset':
				$wpdb->update( $ct, array( 'google_done' => 0, 'osm_done' => 0, 'google_token' => '', 'search_cursor' => '', 'active' => 1 ), array( 'id' => $id ) );
				delete_option( 'olzp_mcur_' . $id );
				olzp_flash( 'La campaña volverá a buscar (los duplicados se ignoran).' );
				break;

			case 'campaign_delete':
				$wpdb->delete( $ct, array( 'id' => $id ) );
				delete_option( 'olzp_mcur_' . $id );
				olzp_flash( 'Campaña borrada.' );
				break;

			case 'reset_all':
				if ( 'BORRAR' !== trim( (string) ( isset( $_POST['confirm'] ) ? wp_unslash( $_POST['confirm'] ) : '' ) ) ) {
					olzp_flash( 'No se borró nada: escribe BORRAR para confirmar.', 'error' );
					break;
				}
				$o = array(
					'data'            => ! empty( $_POST['r_data'] ),
					'campaigns'       => ! empty( $_POST['r_campaigns'] ),
					'settings'        => ! empty( $_POST['r_settings'] ),
					'keep_suppressed' => ! empty( $_POST['r_keep'] ),
				);
				if ( ! $o['data'] && ! $o['campaigns'] && ! $o['settings'] ) {
					olzp_flash( 'No se borró nada: no elegiste qué borrar.', 'error' );
					break;
				}
				$r = olzp_reset_all( $o );
				olzp_flash( 'Listo, empezamos de cero: ' . $r['prospects'] . ' prospectos y ' . $r['campaigns'] . ' campañas borrados' . ( $r['kept'] ? '. Se conservaron ' . $r['kept'] . ' contactos que no quieren correos' : '' ) . ( $o['settings'] ? '. Los ajustes volvieron a los de fábrica' : '' ) . '.' );
				$back = olzp_admin_url( 'olzp' );
				break;

			case 'save_prospect':
				$pp = olzp_get_prospect( $id );
				if ( $pp ) {
					$upd   = array( 'notes' => sanitize_textarea_field( wp_unslash( isset( $_POST['notes'] ) ? $_POST['notes'] : '' ) ) );
					$email = sanitize_email( wp_unslash( isset( $_POST['email'] ) ? $_POST['email'] : '' ) );
					if ( $email !== $pp['email'] ) {
						$upd['email'] = $email;
						if ( $email && in_array( $pp['status'], array( 'sin_contacto', 'correo_invalido', 'rebote' ), true ) ) {
							$upd['status'] = 'escaneado';
						}
					}
					if ( (string) $pp['notes'] !== $upd['notes'] && '' !== trim( $upd['notes'] ) ) {
						olzp_event( $id, 'nota', 'Nota: ' . $upd['notes'] );
					}
					olzp_update_prospect( $id, $upd );
					if ( function_exists( 'olzp_remind_set' ) ) {
						$ra = isset( $_POST['remind_at'] ) ? sanitize_text_field( wp_unslash( $_POST['remind_at'] ) ) : '';
						$rn = isset( $_POST['remind_note'] ) ? sanitize_text_field( wp_unslash( $_POST['remind_note'] ) ) : '';
						if ( '' === $ra && ! empty( $pp['remind_at'] ) ) {
							olzp_remind_clear( $id );
						} elseif ( '' !== $ra && ( olzp_remind_when( $ra ) !== (string) $pp['remind_at'] || $rn !== (string) $pp['remind_note'] ) ) {
							olzp_remind_set( $id, $ra, $rn );
						}
					}
					$new_status = isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : '';
					if ( in_array( $new_status, array( 'respondio', 'cliente', 'descartado', 'baja' ), true ) ) {
						olzp_stop_prospect( $id, $new_status );
					}
					olzp_flash( 'Ficha guardada.' );
				}
				break;

			case 'export_tracking':
				$tf   = olzp_tracking_filters();
				list( $trows ) = olzp_tracking_rows( $tf, 1, 20000 );
				$labs = olzp_status_labels();
				$head = array( 'Enviado', 'Correo', 'Negocio', 'Nicho', 'Ciudad', 'Email', 'Teléfono', 'Asunto', 'Abierto', 'Veces abierto', 'Primera apertura', 'Última apertura', 'Vio diagnóstico (veces)', 'Última vista diagnóstico', 'Estado' );
				$data = array();
				foreach ( $trows as $r ) {
					$data[] = array( $r['sent_at'], 1 === (int) $r['step'] ? 'Inicial' : 'Seguimiento ' . ( (int) $r['step'] - 1 ), $r['name'], $r['niche'] ? olzp_niche_label( $r['niche'] ) : $r['category'], $r['city'], $r['email'], $r['phone'], $r['subject'], $r['opened_at'] ? 'Sí' : 'No', (int) $r['open_count'], (string) $r['opened_at'], (string) $r['last_open_at'], (int) $r['audit_views'], (string) $r['audit_viewed_at'], isset( $labs[ $r['pstatus'] ] ) ? $labs[ $r['pstatus'] ] : $r['pstatus'] );
				}
				olzp_send_table( 'seguimiento-correos-' . gmdate( 'Y-m-d' ), $head, $data, olzp_xlsx_available() ? 'xlsx' : 'csv' );
				exit;

			case 'prospect_one':
				$op = isset( $_GET['op'] ) ? sanitize_key( $_GET['op'] ) : '';
				if ( 'replied' === $op || 'client' === $op ) {
					olzp_stop_prospect( $id, 'replied' === $op ? 'respondio' : 'cliente' );
					olzp_flash( 'replied' === $op ? 'Marcado como «Respondió».' : 'Marcado como cliente. ¡Bien!' );
				} elseif ( 'scan' === $op ) {
					olzp_scan_prospect( $id );
					olzp_flash( 'Diagnóstico actualizado.' );
				} elseif ( 'audit' === $op ) {
					olzp_update_prospect( $id, array( 'audit_at' => null, 'audit' => null ) );
					$ok = olzp_audit_prospect( $id );
					olzp_flash( $ok ? 'Auditoría actualizada.' : 'PageSpeed no respondió; se reintentará en el próximo ciclo.', $ok ? 'success' : 'warning' );
				} elseif ( 'enqueue' === $op ) {
					$r = olzp_enqueue_prospect( $id, true );
					olzp_flash( is_wp_error( $r ) ? $r->get_error_message() : 'Correo en cola.', is_wp_error( $r ) ? 'error' : 'success' );
				}
				break;

			case 'prospect_bulk':
				$bulk = isset( $_POST['bulk'] ) ? sanitize_key( $_POST['bulk'] ) : '';
				$ok   = 0;
				foreach ( $ids as $pid ) {
					if ( 'scan' === $bulk ) {
						$ok += olzp_scan_prospect( $pid ) ? 1 : 0;
					} elseif ( 'enqueue' === $bulk ) {
						$ok += is_wp_error( olzp_enqueue_prospect( $pid, true ) ) ? 0 : 1;
					} elseif ( 'replied' === $bulk ) {
						olzp_stop_prospect( $pid, 'respondio' );
						$ok++;
					} elseif ( 'client' === $bulk ) {
						olzp_stop_prospect( $pid, 'cliente' );
						$ok++;
					} elseif ( 'discard' === $bulk ) {
						olzp_stop_prospect( $pid, 'descartado' );
						$ok++;
					} elseif ( 'delete' === $bulk ) {
						$wpdb->delete( olzp_table( 'prospects' ), array( 'id' => $pid ) );
						$wpdb->delete( $qt, array( 'prospect_id' => $pid ) );
						$ok++;
					}
				}
				olzp_flash( $ok . ' de ' . count( $ids ) . ' prospectos procesados.' );
				break;

			case 'queue_bulk':
				$op = isset( $_POST['op'] ) ? sanitize_key( $_POST['op'] ) : '';
				$ok = 0;
				foreach ( $ids as $qid ) {
					if ( 'approve' === $op ) {
						$ok += (int) $wpdb->update( $qt, array( 'status' => 'aprobado', 'error' => null ), array( 'id' => $qid ) );
					} elseif ( 'cancel' === $op ) {
						$ok += (int) $wpdb->update( $qt, array( 'status' => 'cancelado' ), array( 'id' => $qid ) );
					} elseif ( 'send_now' === $op ) {
						$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $qt WHERE id = %d", $qid ), ARRAY_A );
						if ( $item && in_array( $item['status'], array( 'pendiente', 'aprobado', 'fallido' ), true ) ) {
							$ok += olzp_send_item( $item ) ? 1 : 0;
						}
					}
				}
				olzp_flash( $ok . ' correo(s) procesado(s).' );
				break;

			case 'queue_approve_all':
				$n = $wpdb->query( "UPDATE $qt SET status = 'aprobado' WHERE status = 'pendiente'" );
				olzp_flash( (int) $n . ' correos aprobados.' );
				break;

			case 'portfolio_shots':
				$got = olzp_portfolio_capture( 10, true );
				olzp_flash( $got ? $got . ' captura(s) lista(s).' : 'No se pudo tomar ninguna captura. Revisa que PageSpeed funcione en Ajustes → Auditoría.', $got ? 'success' : 'error' );
				$back = olzp_admin_url( 'olzp-ajustes' ) . '#t-diseno';
				break;

			case 'test_google':
				delete_transient( 'olzp_google_quota_' . current_time( 'Ymd' ) );
				$r = olzp_google_search_page(
					array( 'keyword' => 'restaurante', 'location' => 'Bogotá, Colombia', 'radius_km' => 0, 'lat' => null, 'lng' => null, 'step_km' => 3 ),
					array( 'q' => 'restaurante', 'token' => '' )
				);
				if ( is_wp_error( $r ) ) {
					olzp_log( 'Prueba de Google: ' . $r->get_error_message(), 'error' );
					olzp_flash( $r->get_error_message() . ' → ' . olzp_google_error_hint( $r->get_error_message() ), 'error' );
				} else {
					olzp_flash( '✔ La clave de Google funciona: la búsqueda de prueba trajo ' . count( $r['items'] ) . ' negocios. Ahora crea una campaña en Campañas.' );
				}
				break;

			case 'test_serper':
				$r = olzp_serper_request( 'search', array( 'q' => 'restaurantes en Bogotá', 'gl' => 'co', 'hl' => 'es', 'num' => 10 ) );
				if ( is_wp_error( $r ) ) {
					olzp_flash( $r->get_error_message() . ( 'olzp_serper_http' === $r->get_error_code() ? ' → Revisa que la clave esté bien copiada desde serper.dev → API Key, y que te queden créditos.' : '' ), 'error' );
				} else {
					olzp_flash( '✔ La clave de Serper funciona (' . count( isset( $r['organic'] ) ? $r['organic'] : array() ) . ' resultados de prueba).' );
				}
				break;

			case 'restore_templates':
				$all = get_option( 'olzp_settings', array() );
				$all = is_array( $all ) ? $all : array();
				$all = array_merge( $all, olzp_default_templates() );
				update_option( 'olzp_settings', $all, false );
				olzp_flash( 'Plantillas restauradas a los textos recomendados.' );
				break;

			case 'deal_update':
				$did = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
				olzp_sales_move( $did, isset( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '', isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : null );
				olzp_flash( 'Guardado.' );
				$back = olzp_admin_url( 'olzp-ventas' );
				break;

			case 'imap_test':
				$s0 = olzp_get_settings();
				if ( '' === trim( (string) $s0['imap_host'] ) || '' === trim( (string) $s0['imap_user'] ) || '' === (string) $s0['imap_pass'] ) {
					olzp_flash( 'Falta el servidor, el usuario o la contraseña.', 'error' );
				} elseif ( ! function_exists( 'imap_open' ) ) {
					olzp_flash( 'Tu hosting no tiene la extensión IMAP de PHP: pídele que active «php-imap».', 'error' );
				} else {
					$im = olzp_imap_connect( $s0 );
					if ( $im ) {
						$cnt = (int) imap_num_msg( $im );
						imap_close( $im );
						olzp_flash( 'Conectado al buzón ' . $s0['imap_user'] . ' (' . $cnt . ' correos). Las respuestas se leen cada 10 minutos.', 'success' );
					} else {
						global $wpdb;
						olzp_flash( (string) $wpdb->get_var( 'SELECT message FROM ' . olzp_table( 'log' ) . " WHERE message LIKE 'IMAP%' ORDER BY id DESC LIMIT 1" ), 'error' );
					}
				}
				$back = olzp_admin_url( 'olzp-ajustes' ) . '#t-buzon';
				break;

			case 'mailbox_test':
				$res = olzp_mailbox_test();
				$bad = array_filter( $res, 'is_string' );
				olzp_flash( $res ? ( $bad ? 'Fallaron: ' . implode( ' · ', array_map( function ( $k, $v ) { return $k . ' (' . $v . ')'; }, array_keys( $bad ), $bad ) ) . '. ' . ( count( $res ) - count( $bad ) ) . ' de ' . count( $res ) . ' funcionan.' : 'Los ' . count( $res ) . ' buzones enviaron la prueba. Revisa tu correo de respuestas.' ) : 'No hay buzones extra configurados.', $bad ? 'error' : 'success' );
				$back = olzp_admin_url( 'olzp-ajustes' ) . '#t-envio';
				break;

			case 'reset_views':
				olzp_reset_views( isset( $_GET['id'] ) ? (int) $_GET['id'] : 0 );
				olzp_flash( 'Vistas en cero. Tus visitas ya no cuentan.' );
				break;

			case 'mbox_resume':
				olzp_mbox_resume( isset( $_GET['box'] ) ? sanitize_text_field( wp_unslash( $_GET['box'] ) ) : '' );
				olzp_flash( 'Buzón reanudado.' );
				$back = olzp_admin_url( 'olzp-ajustes' ) . '#t-envio';
				break;

			case 'send_resume':
				delete_option( 'olzp_send_paused' );
				olzp_flash( 'Envíos reanudados.' );
				break;

			case 'dns_recheck':
				olzp_domain_health( true );
				olzp_flash( 'Dominio revisado.' );
				$back = olzp_admin_url( 'olzp-ajustes' ) . '#t-envio';
				break;

			case 'test_summary':
				$ok = olzp_daily_summary( true );
				olzp_flash( $ok ? 'Resumen enviado.' : 'No se pudo enviar: configura Telegram o un correo de avisos.', $ok ? 'success' : 'error' );
				$back = olzp_admin_url( 'olzp-ajustes' ) . '#t-avisos';
				break;

			case 'tg_detect':
				$token = trim( (string) olzp_setting( 'tg_token' ) );
				if ( '' === $token ) {
					olzp_flash( 'Primero guarda el token del bot.', 'error' );
					break;
				}
				$res  = wp_remote_get( 'https://api.telegram.org/bot' . rawurlencode( $token ) . '/getUpdates', array( 'timeout' => 15 ) );
				$json = is_wp_error( $res ) ? array() : json_decode( wp_remote_retrieve_body( $res ), true );
				$chat = '';
				if ( ! empty( $json['result'] ) ) {
					foreach ( array_reverse( $json['result'] ) as $upd ) {
						if ( isset( $upd['message']['chat']['id'] ) ) {
							$chat = (string) $upd['message']['chat']['id'];
							break;
						}
					}
				}
				if ( '' === $chat ) {
					olzp_flash( 'No encontré mensajes. Escríbele algo a tu bot en Telegram y vuelve a intentarlo.', 'error' );
					break;
				}
				$all            = olzp_get_settings();
				$all['tg_chat'] = $chat;
				update_option( 'olzp_settings', $all, false );
				olzp_flash( 'Chat detectado (' . $chat . '). Ya puedes enviar el aviso de prueba.' );
				break;

			case 'notify_test':
				$ok = olzp_notify( 'test', '✅ Avisos de ' . olzp_brand( 'product' ) . ' funcionando', array( 'Aquí te llegarán las respuestas y quién mira su diagnóstico.' ), admin_url( 'admin.php?page=olzp' ) );
				olzp_flash( $ok ? 'Aviso de prueba enviado.' : 'No se pudo enviar. Revisa el token, el chat ID o el correo de avisos (detalles en la actividad del Panel).', $ok ? 'success' : 'error' );
				break;

			case 'run_now':
				delete_transient( 'olzp_tick_lock' );
				olzp_tick();
				olzp_flash( 'Ciclo ejecutado. Revisa la actividad.' );
				break;

			case 'send_test':
				$s    = olzp_get_settings();
				$to   = wp_get_current_user()->user_email;
				$fake = array(
					'id'       => 0,
					'name'     => 'Veterinaria Ejemplo',
					'city'     => 'Bogotá',
					'category' => 'Veterinaria',
					'domain'   => 'ejemplo.com',
					'website'  => 'https://ejemplo.com',
					'reviews'  => 42,
					'token'    => 'prueba',
					'issues'   => wp_json_encode(
						array(
							array( 'code' => 'ssl_vencido', 'data' => array() ),
							array( 'code' => 'no_movil', 'data' => array() ),
							array( 'code' => 'muy_lenta', 'data' => array( 'seg' => 9 ) ),
						)
					),
				);
				$msg  = olzp_compose( $fake, 1 );
				$from = is_email( $s['from_email'] ) ? $s['from_email'] : get_option( 'admin_email' );
				$terr = '';
				$tf   = function ( $e ) use ( &$terr ) {
					$terr = $e->get_error_message();
				};
				add_action( 'wp_mail_failed', $tf );
				add_action( 'phpmailer_init', 'olzp_smtp_apply' );
				$ok = wp_mail( $to, '[Prueba] ' . $msg[0], olzp_email_html( $msg[1], array( 'id' => 0 ), $fake ), array( 'Content-Type: text/html; charset=UTF-8', 'From: ' . $s['from_name'] . ' <' . $from . '>' ) );
				remove_action( 'phpmailer_init', 'olzp_smtp_apply' );
				remove_action( 'wp_mail_failed', $tf );
				olzp_flash( $ok ? 'Correo de prueba enviado a ' . $to . ( $s['smtp_enabled'] ? ' por ' . $s['smtp_host'] : '' ) . '.' : 'No se pudo enviar' . ( $terr ? ': ' . $terr : '' ) . '. Revisa el servicio de envío.', $ok ? 'success' : 'error' );
				break;

			case 'export':
			case 'export_csv':
				$where  = olzp_prospect_where( olzp_prospect_filters() );
				$rows   = $wpdb->get_results( 'SELECT * FROM ' . olzp_table( 'prospects' ) . " WHERE $where ORDER BY score DESC, id DESC LIMIT 20000", ARRAY_A );
				$format = isset( $_GET['format'] ) && 'xlsx' === $_GET['format'] && olzp_xlsx_available() ? 'xlsx' : 'csv';
				$data   = array_map( 'olzp_export_row', $rows );
				$fname  = 'prospectos-olz-' . gmdate( 'Y-m-d' );
				olzp_send_table( $fname, olzp_export_headers(), $data, $format );
				exit;

			case 'template':
				$head = array( 'Negocio', 'Categoría', 'Ciudad', 'País', 'Teléfono', 'Correo', 'Web', 'Estado', 'Notas' );
				$ex   = array( array( 'Veterinaria Patitas', 'Veterinaria', 'Bogotá', 'Colombia', '+57 300 123 4567', 'info@patitas.com', 'patitas.com', '', 'Lo conocí en la feria' ) );
				olzp_send_table( 'plantilla-prospectos-olz', $head, $ex, olzp_xlsx_available() ? 'xlsx' : 'csv' );
				exit;

			case 'import':
				$f = isset( $_FILES['olzp_file'] ) ? $_FILES['olzp_file'] : null;
				if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
					olzp_flash( 'No llegó el archivo. Revisa el tamaño (máx. 10 MB).', 'error' );
					break;
				}
				if ( $f['size'] > 10 * 1048576 ) {
					olzp_flash( 'El archivo pesa más de 10 MB. Divídelo en partes.', 'error' );
					break;
				}
				$table = olzp_read_table( $f['tmp_name'], sanitize_file_name( $f['name'] ) );
				if ( is_wp_error( $table ) ) {
					olzp_flash( $table->get_error_message(), 'error' );
					break;
				}
				$as    = isset( $_POST['as'] ) ? sanitize_key( $_POST['as'] ) : '';
				$stats = olzp_import_rows(
					$table,
					array(
						'campaign_id' => isset( $_POST['campaign_id'] ) ? (int) $_POST['campaign_id'] : 0,
						'update'      => ! empty( $_POST['update'] ),
						'as'          => in_array( $as, array( 'cliente', 'descartado' ), true ) ? $as : '',
					)
				);
				set_transient( 'olzp_import_last_' . get_current_user_id(), $stats, HOUR_IN_SECONDS );
				if ( ! empty( $stats['error'] ) ) {
					olzp_flash( $stats['error'], 'error' );
				} else {
					olzp_flash( sprintf( 'Listo: %d nuevos, %d actualizados, %d ya existían, %d omitidos. Los nuevos se diagnostican solos en los próximos ciclos.', $stats['nuevos'], $stats['actualizados'], $stats['duplicados'], $stats['omitidos'] ) );
				}
				$back = olzp_admin_url( 'olzp-excel' );
				break;
		}

		wp_safe_redirect( $back );
		exit;
	}
}

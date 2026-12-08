<?php
/**
 * Tablero de ventas: de «Por llamar» a «Cliente», con el valor de cada negocio.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_sales_stages' ) ) {
	function olzp_sales_stages() {
		return array(
			'llamar'     => '🔥 Por llamar',
			'respondio'  => 'Interesados',
			'propuesta'  => 'Propuesta enviada',
			'negociando' => 'Negociando',
			'cliente'    => 'Clientes',
		);
	}
}

if ( ! function_exists( 'olzp_sales_board' ) ) {
	/**
	 * Tarjetas por etapa. «Por llamar» son los interesados (🔥) que aún no respondieron.
	 */
	function olzp_sales_board() {
		global $wpdb;
		$t     = olzp_table( 'prospects' );
		$board = array();
		foreach ( olzp_sales_stages() as $k => $label ) {
			if ( 'llamar' === $k ) {
				$rows = function_exists( 'olzp_hot_leads' ) ? olzp_hot_leads( 14, 50 ) : array();
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status = %s ORDER BY updated_at DESC LIMIT 100", $k ), ARRAY_A );
			}
			$sum = 0;
			foreach ( $rows as $r ) {
				$sum += (float) ( isset( $r['deal_value'] ) ? $r['deal_value'] : 0 );
			}
			$board[ $k ] = array( 'label' => $label, 'rows' => $rows, 'sum' => $sum );
		}
		return $board;
	}
}

if ( ! function_exists( 'olzp_sales_move' ) ) {
	/**
	 * Cambia la etapa (y el valor) de un prospecto. Mover a cualquier etapa detiene sus correos automáticos.
	 */
	function olzp_sales_move( $id, $stage, $value = null ) {
		$p = olzp_get_prospect( $id );
		if ( ! $p ) {
			return false;
		}
		$labels = olzp_status_labels();
		if ( $stage && isset( $labels[ $stage ] ) && $stage !== $p['status'] ) {
			olzp_stop_prospect( $id, $stage, 'Ventas: pasó a «' . $labels[ $stage ] . '»' );
		}
		if ( null !== $value ) {
			$raw = preg_replace( '/[^\d.,]/', '', (string) $value );
			if ( preg_match( '/^\d+([.,]\d{1,2})?$/', $raw ) ) {
				$v = (float) str_replace( ',', '.', $raw );
			} else {
				$v = (float) preg_replace( '/[.,]/', '', $raw ); // 1.500.000 o 1,500,000
			}
			olzp_update_prospect( $id, array( 'deal_value' => max( 0, round( $v, 2 ) ) ) );
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_money' ) ) {
	function olzp_money( $v ) {
		return '$' . number_format( (float) $v, 0, ',', '.' );
	}
}

if ( ! function_exists( 'olzp_page_sales' ) ) {
	function olzp_page_sales() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$board  = olzp_sales_board();
		$stages = olzp_sales_stages();
		$keys   = array_keys( $stages );
		$won_m  = (float) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(deal_value) FROM ' . olzp_table( 'prospects' ) . " WHERE status = 'cliente' AND updated_at >= %s", current_time( 'Y-m-01' ) . ' 00:00:00' ) );
		$open   = $board['respondio']['sum'] + $board['propuesta']['sum'] + $board['negociando']['sum'];
		olzp_header( 'Ventas', 'De «Por llamar» a «Cliente». Mover a un negocio detiene sus correos automáticos.' );
		?>
		<div class="olzp-cards">
			<div class="olzp-card"><span>En negociación</span><strong><?php echo esc_html( olzp_money( $open ) ); ?></strong><small>interesados + propuestas</small></div>
			<div class="olzp-card"><span>Ganado este mes</span><strong><?php echo esc_html( olzp_money( $won_m ) ); ?></strong><small>clientes nuevos</small></div>
			<div class="olzp-card"><span>Por llamar</span><strong><?php echo count( $board['llamar']['rows'] ); ?></strong><small>mostraron interés</small></div>
			<div class="olzp-card"><span>Clientes</span><strong><?php echo count( $board['cliente']['rows'] ); ?></strong><small>en total</small></div>
		</div>
		<div class="olzp-kanban">
			<?php foreach ( $board as $k => $col ) : ?>
				<section class="olzp-col olzp-col-<?php echo esc_attr( $k ); ?>">
					<header><strong><?php echo esc_html( $col['label'] ); ?></strong><span><?php echo count( $col['rows'] ); ?><?php echo $col['sum'] ? ' · ' . esc_html( olzp_money( $col['sum'] ) ) : ''; ?></span></header>
					<?php if ( ! $col['rows'] ) : ?>
						<p class="olzp-empty"><?php echo 'llamar' === $k ? 'Aquí aparecen quienes vieron su diagnóstico 2 veces o abrieron tus correos 3 veces.' : 'Nada por ahora.'; ?></p>
					<?php endif; ?>
					<?php
					foreach ( $col['rows'] as $r ) :
						$i    = array_search( $k, $keys, true );
						$next = isset( $keys[ $i + 1 ] ) ? $keys[ $i + 1 ] : '';
						if ( 'llamar' === $k ) {
							$next = 'respondio';
						}
						?>
						<form class="olzp-deal" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="olzp_action">
							<input type="hidden" name="do" value="deal_update">
							<input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
							<?php wp_nonce_field( 'olzp_action' ); ?>
							<a class="nm" href="<?php echo esc_url( olzp_admin_url( 'olzp-prospectos', array( 'ver' => $r['id'] ) ) ); ?>"><?php echo esc_html( $r['name'] ); ?></a>
							<small><?php echo esc_html( trim( $r['category'] . ' · ' . $r['city'], ' ·' ) ); ?></small>
							<div class="ln">
								<?php if ( $r['phone'] ) : ?><a href="<?php echo esc_url( olzp_wa_link( $r['phone'], 'Hola, ' . $r['name'] . '. Le escribo de ' . olzp_brand( 'name' ) . '.' ) ); ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
								<?php if ( $r['email'] ) : ?><a href="<?php echo esc_url( 'mailto:' . $r['email'] ); ?>">Correo</a><?php endif; ?>
							</div>
							<label class="val">Valor <input type="text" name="value" inputmode="decimal" value="<?php echo (float) $r['deal_value'] ? esc_attr( (float) $r['deal_value'] ) : ''; ?>" placeholder="0"></label>
							<div class="acts">
								<?php if ( $next ) : ?><button class="button button-primary" name="stage" value="<?php echo esc_attr( $next ); ?>"><?php echo esc_html( 'cliente' === $next ? '✓ Ganado' : '→ ' . $stages[ $next ] ); ?></button><?php endif; ?>
								<button class="button" name="stage" value="">Guardar</button>
								<?php if ( 'cliente' !== $k ) : ?><button class="button olzp-lost" name="stage" value="perdido" title="Marcar como perdido">✕</button><?php endif; ?>
							</div>
						</form>
					<?php endforeach; ?>
				</section>
			<?php endforeach; ?>
		</div>
		</div>
		<?php
	}
}

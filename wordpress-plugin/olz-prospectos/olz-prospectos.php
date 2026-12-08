<?php
/**
 * Plugin Name: OLZ Prospectos
 * Plugin URI:  https://olzmedia.com
 * Description: Busca negocios por ciudad o país (Google Places, OpenStreetMap y tu teléfono Android con Google Maps), diagnostica sus webs, les prepara una auditoría visual y los contacta automáticamente por correo con seguimientos. Avisa por Telegram cuando alguien responde o mira su diagnóstico.
 * Version:     1.15.4
 * Author:      OLZ Media
 * Author URI:  https://olzmedia.com
 * Requires PHP: 7.4
 * Requires at least: 5.6
 * Text Domain: olz-prospectos
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OLZP_VERSION', '1.15.4' );
define( 'OLZP_DB_VERSION', '11' );
define( 'OLZP_FILE', __FILE__ );
define( 'OLZP_DIR', plugin_dir_path( __FILE__ ) );
define( 'OLZP_URL', plugin_dir_url( __FILE__ ) );

require_once OLZP_DIR . 'includes/brand.php';
require_once OLZP_DIR . 'includes/helpers.php';
require_once OLZP_DIR . 'includes/db.php';
require_once OLZP_DIR . 'includes/locations.php';
require_once OLZP_DIR . 'includes/sources.php';
require_once OLZP_DIR . 'includes/scanner.php';
require_once OLZP_DIR . 'includes/audit.php';
require_once OLZP_DIR . 'includes/design.php';
require_once OLZP_DIR . 'includes/serper.php';
require_once OLZP_DIR . 'includes/excel.php';
require_once OLZP_DIR . 'includes/tracking.php';
require_once OLZP_DIR . 'includes/mailer.php';
require_once OLZP_DIR . 'includes/cron.php';
require_once OLZP_DIR . 'includes/scraper-bridge.php';
require_once OLZP_DIR . 'includes/mobile-bridge.php';
require_once OLZP_DIR . 'includes/sales.php';
require_once OLZP_DIR . 'includes/today.php';
require_once OLZP_DIR . 'includes/contact.php';
require_once OLZP_DIR . 'includes/mobile-app.php';
require_once OLZP_DIR . 'includes/mailboxes.php';
require_once OLZP_DIR . 'includes/reminders.php';
require_once OLZP_DIR . 'includes/owner.php';
require_once OLZP_DIR . 'includes/inbox.php';
require_once OLZP_DIR . 'includes/booking.php';
require_once OLZP_DIR . 'includes/report.php';
require_once OLZP_DIR . 'includes/holidays.php';
require_once OLZP_DIR . 'includes/health.php';

if ( is_admin() ) {
	require_once OLZP_DIR . 'includes/admin.php';
}

register_activation_hook( __FILE__, 'olzp_activate' );
register_deactivation_hook( __FILE__, 'olzp_deactivate' );

if ( ! function_exists( 'olzp_activate' ) ) {
	function olzp_activate() {
		olzp_install_tables();
		if ( ! get_option( 'olzp_cron_key' ) ) {
			update_option( 'olzp_cron_key', wp_generate_password( 32, false, false ), false );
		}
		if ( ! get_option( 'olzp_secret' ) ) {
			update_option( 'olzp_secret', wp_generate_password( 48, false, false ), false );
		}
		olzp_schedule_cron();
		olzp_audit_rewrite();
		flush_rewrite_rules();
		update_option( 'olzp_rewrite_version', OLZP_VERSION, false );
	}
}

if ( ! function_exists( 'olzp_deactivate' ) ) {
	function olzp_deactivate() {
		wp_clear_scheduled_hook( 'olzp_tick' );
		delete_transient( 'olzp_tick_lock' );
		flush_rewrite_rules();
	}
}

add_action( 'plugins_loaded', 'olzp_maybe_upgrade' );
if ( ! function_exists( 'olzp_maybe_upgrade' ) ) {
	function olzp_maybe_upgrade() {
		if ( get_option( 'olzp_db_version' ) !== OLZP_DB_VERSION ) {
			olzp_install_tables();
		}
		// 1.13.2: el teléfono saca todos los resultados de cada búsqueda (hasta 120, el máximo de Maps).
		if ( ! get_option( 'olzp_1132_upgrade' ) ) {
			if ( (int) get_option( 'olzp_mobile_per_query', 40 ) <= 40 ) {
				update_option( 'olzp_mobile_per_query', 120, false );
			}
			update_option( 'olzp_1132_upgrade', 1, false );
		}
		// 1.9.5: hasta 6 por ciclo, repartidos en el día (el calentamiento controla el total).
		if ( is_array( get_option( 'olzp_settings' ) ) && ! get_option( 'olzp_195_upgrade' ) ) {
			$st195 = get_option( 'olzp_settings' );
			if ( isset( $st195['per_tick'] ) && (int) $st195['per_tick'] <= 3 ) {
				$st195['per_tick'] = 6;
				update_option( 'olzp_settings', $st195 );
			}
			update_option( 'olzp_195_upgrade', 1, false );
		}
		// 1.9.4: los diagnósticos van en paralelo; 2 por ciclo se quedaba corto.
		if ( is_array( get_option( 'olzp_settings' ) ) && ! get_option( 'olzp_194_upgrade' ) ) {
			$st194 = get_option( 'olzp_settings' );
			if ( isset( $st194['audits_per_tick'] ) && (int) $st194['audits_per_tick'] <= 2 ) {
				$st194['audits_per_tick'] = 6;
			}
			if ( isset( $st194['scan_batch'] ) && (int) $st194['scan_batch'] <= 8 ) {
				$st194['scan_batch'] = 15;
			}

			update_option( 'olzp_settings', $st194 );
			update_option( 'olzp_194_upgrade', 1, false );
		}
		// 1.9.3: el máximo diario de Google quedó en 30; se ajusta el valor guardado para que Ajustes muestre el real.
		$st = get_option( 'olzp_settings' );
		if ( is_array( $st ) && isset( $st['google_daily_max'] ) && (int) $st['google_daily_max'] > 30 ) {
			$st['google_daily_max'] = 30;
			update_option( 'olzp_settings', $st );
		}
		$tv = (int) get_option( 'olzp_tpl_version' );
		if ( $tv < 2 ) {
			olzp_upgrade_templates();
		}
		if ( $tv < 3 ) {
			olzp_upgrade_templates_v3();
		}
		if ( $tv < 4 ) {
			olzp_upgrade_templates_v4(); // 1.11: el diagnóstico va dentro del correo.
		}
		if ( $tv < 5 ) {
			olzp_upgrade_templates_v5(); // 1.14: sin «gratis» ni «sin costo».
			update_option( 'olzp_tpl_version', '5', false );
		}
	}
}

add_action( 'init', 'olzp_maybe_flush_rewrite', 99 );
if ( ! function_exists( 'olzp_maybe_flush_rewrite' ) ) {
	function olzp_maybe_flush_rewrite() {
		if ( get_option( 'olzp_rewrite_version' ) !== OLZP_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'olzp_rewrite_version', OLZP_VERSION, false );
		}
	}
}

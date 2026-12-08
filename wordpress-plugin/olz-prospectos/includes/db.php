<?php
/**
 * Tablas y acceso a datos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_table' ) ) {
	function olzp_table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'olzp_' . $name;
	}
}

if ( ! function_exists( 'olzp_install_tables' ) ) {
	function olzp_install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta(
			'CREATE TABLE ' . olzp_table( 'prospects' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
			dedupe_key varchar(191) NOT NULL DEFAULT '',
			source varchar(20) NOT NULL DEFAULT '',
			name varchar(255) NOT NULL DEFAULT '',
			category varchar(190) NOT NULL DEFAULT '',
			address text NULL,
			city varchar(120) NOT NULL DEFAULT '',
			country varchar(120) NOT NULL DEFAULT '',
			lat decimal(10,7) NULL,
			lng decimal(10,7) NULL,
			phone varchar(60) NOT NULL DEFAULT '',
			website varchar(255) NOT NULL DEFAULT '',
			domain varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			contact_form varchar(255) NOT NULL DEFAULT '',
			rating decimal(3,2) NULL,
			reviews int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'nuevo',
			score int(11) NOT NULL DEFAULT 0,
			issues longtext NULL,
			token varchar(40) NOT NULL DEFAULT '',
			notes text NULL,
			audit longtext NULL,
			audit_slug varchar(100) NOT NULL DEFAULT '',
			audit_at datetime NULL,
			audit_views int(11) NOT NULL DEFAULT 0,
			audit_viewed_at datetime NULL,
			links text NULL,
			checks text NULL,
			deal_value decimal(12,2) NOT NULL DEFAULT 0,
			proposal text NULL,
			proposal_views int(11) NOT NULL DEFAULT 0,
			proposal_viewed_at datetime NULL,
			remind_at datetime NULL,
			remind_note varchar(200) NOT NULL DEFAULT '',
			remind_alerted tinyint(1) NOT NULL DEFAULT 0,
			call_at datetime NULL,
			call_note varchar(255) NOT NULL DEFAULT '',
			enriched_at datetime NULL,
			enrich_tries tinyint(3) unsigned NOT NULL DEFAULT 0,
			scanned_at datetime NULL,
			contacted_at datetime NULL,
			replied_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY dedupe_key (dedupe_key),
			KEY status (status),
			KEY campaign_id (campaign_id),
			KEY city (city),
			KEY email (email),
			KEY domain (domain),
			KEY audit_slug (audit_slug)
		) $c;"
		);

		dbDelta(
			'CREATE TABLE ' . olzp_table( 'campaigns' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			keyword varchar(190) NOT NULL DEFAULT '',
			location varchar(190) NOT NULL DEFAULT '',
			radius_km int(11) NOT NULL DEFAULT 10,
			sources varchar(40) NOT NULL DEFAULT 'google,osm',
			osm_tags text NULL,
			target varchar(20) NOT NULL DEFAULT 'todos',
			min_reviews int(11) NOT NULL DEFAULT 0,
			active tinyint(1) NOT NULL DEFAULT 1,
			lat decimal(10,7) NULL,
			lng decimal(10,7) NULL,
			google_token text NULL,
			google_done tinyint(1) NOT NULL DEFAULT 0,
			osm_done tinyint(1) NOT NULL DEFAULT 0,
			niche varchar(40) NOT NULL DEFAULT '',
			grid tinyint(1) NOT NULL DEFAULT 0,
			step_km decimal(5,2) NOT NULL DEFAULT 3.00,
			search_cursor longtext NULL,
			found int(11) NOT NULL DEFAULT 0,
			last_run datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY active (active)
		) $c;"
		);

		dbDelta(
			'CREATE TABLE ' . olzp_table( 'queue' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			prospect_id bigint(20) unsigned NOT NULL,
			channel varchar(20) NOT NULL DEFAULT 'email',
			step tinyint(3) NOT NULL DEFAULT 1,
			subject varchar(255) NOT NULL DEFAULT '',
			body longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'pendiente',
			send_after datetime NOT NULL,
			sent_at datetime NULL,
			opened_at datetime NULL,
			open_count int(11) NOT NULL DEFAULT 0,
			variant varchar(20) NOT NULL DEFAULT '',
			sender varchar(120) NOT NULL DEFAULT '',
			last_open_at datetime NULL,
			error text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY prospect_id (prospect_id),
			KEY send_after (send_after)
		) $c;"
		);

		dbDelta(
			'CREATE TABLE ' . olzp_table( 'events' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			prospect_id bigint(20) unsigned NOT NULL,
			queue_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(20) NOT NULL DEFAULT '',
			info varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY prospect_id (prospect_id),
			KEY type (type),
			KEY created_at (created_at)
		) $c;"
		);

		dbDelta(
			'CREATE TABLE ' . olzp_table( 'log' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			level varchar(10) NOT NULL DEFAULT 'info',
			message text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
		) $c;"
		);

		dbDelta(
			'CREATE TABLE ' . olzp_table( 'messages' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			prospect_id bigint(20) unsigned NOT NULL,
			dir varchar(3) NOT NULL DEFAULT 'in',
			channel varchar(12) NOT NULL DEFAULT 'email',
			subject varchar(255) NOT NULL DEFAULT '',
			body text NULL,
			msg_id varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			read_at datetime NULL,
			PRIMARY KEY  (id),
			KEY prospect_id (prospect_id),
			KEY msg_id (msg_id),
			KEY created_at (created_at)
		) $c;"
		);

		update_option( 'olzp_db_version', OLZP_DB_VERSION, false );
	}
}

if ( ! function_exists( 'olzp_event' ) ) {
	/**
	 * Guarda algo que le pasó a un prospecto (para su historial y el seguimiento).
	 * Tipos: encontrado, revisado, enviado, abierto, diagnostico, respondio, cliente, baja, rebote, descartado, correo_invalido.
	 */
	function olzp_event( $prospect_id, $type, $info = '', $queue_id = 0 ) {
		global $wpdb;
		if ( ! $prospect_id ) {
			return;
		}
		$wpdb->insert(
			olzp_table( 'events' ),
			array(
				'prospect_id' => (int) $prospect_id,
				'queue_id'    => (int) $queue_id,
				'type'        => substr( (string) $type, 0, 20 ),
				'info'        => function_exists( 'mb_substr' ) ? mb_substr( (string) $info, 0, 250 ) : substr( (string) $info, 0, 250 ),
				'created_at'  => olzp_now(),
			)
		);
	}
}

if ( ! function_exists( 'olzp_get_prospect' ) ) {
	function olzp_get_prospect( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE id = %d', $id ), ARRAY_A );
	}
}

if ( ! function_exists( 'olzp_get_campaign' ) ) {
	function olzp_get_campaign( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'campaigns' ) . ' WHERE id = %d', $id ), ARRAY_A );
	}
}

if ( ! function_exists( 'olzp_update_prospect' ) ) {
	function olzp_update_prospect( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = olzp_now();
		return $wpdb->update( olzp_table( 'prospects' ), $data, array( 'id' => (int) $id ) );
	}
}

if ( ! function_exists( 'olzp_find_duplicate' ) ) {
	function olzp_find_duplicate( $data ) {
		global $wpdb;
		$t = olzp_table( 'prospects' );
		if ( ! empty( $data['dedupe_key'] ) ) {
			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE dedupe_key = %s", $data['dedupe_key'] ) );
			if ( $id ) {
				return (int) $id;
			}
		}
		if ( ! empty( $data['domain'] ) && ! olzp_is_social_domain( $data['domain'] ) ) {
			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE domain = %s LIMIT 1", $data['domain'] ) );
			if ( $id ) {
				return (int) $id;
			}
		}
		$digits = olzp_normalize_phone( isset( $data['phone'] ) ? $data['phone'] : '' );
		if ( strlen( $digits ) >= 7 ) {
			$tail = substr( $digits, -9 );
			$id   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE REPLACE(REPLACE(REPLACE(REPLACE(phone,' ',''),'-',''),'+',''),'(','') LIKE %s LIMIT 1", '%' . $wpdb->esc_like( $tail ) ) );
			if ( $id ) {
				return (int) $id;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'olzp_upsert_prospect' ) ) {
	/**
	 * Inserta o completa un prospecto. Devuelve [id, ¿nuevo?].
	 */
	function olzp_upsert_prospect( $data, $campaign_id ) {
		global $wpdb;
		$data['domain'] = olzp_normalize_domain( isset( $data['website'] ) ? $data['website'] : '' );
		$existing_id    = olzp_find_duplicate( $data );
		$fields         = array( 'name', 'category', 'address', 'city', 'country', 'lat', 'lng', 'phone', 'website', 'domain', 'email', 'rating', 'reviews' );

		if ( $existing_id ) {
			if ( isset( $data['initial_status'] ) && 'revision_scraper' === $data['initial_status'] ) {
				return array( $existing_id, false );
			}
			$row    = olzp_get_prospect( $existing_id );
			$update = array();
			foreach ( $fields as $f ) {
				if ( isset( $data[ $f ] ) && '' !== $data[ $f ] && null !== $data[ $f ] && ( empty( $row[ $f ] ) || '0' === (string) $row[ $f ] ) ) {
					$update[ $f ] = $data[ $f ];
				}
			}
			if ( $update ) {
				olzp_update_prospect( $existing_id, $update );
			}
			return array( $existing_id, false );
		}

		$insert = array(
			'campaign_id' => (int) $campaign_id,
			'dedupe_key'  => substr( (string) $data['dedupe_key'], 0, 191 ),
			'source'      => isset( $data['source'] ) ? $data['source'] : '',
			'status'      => isset( $data['initial_status'] ) && 'revision_scraper' === $data['initial_status'] ? 'revision_scraper' : 'nuevo',
			'token'       => wp_generate_password( 24, false, false ),
			'issues'      => '[]',
			'created_at'  => olzp_now(),
			'updated_at'  => olzp_now(),
		);
		if ( ! empty( $data['initial_notes'] ) ) {
			$insert['notes'] = (string) $data['initial_notes'];
		}
		foreach ( $fields as $f ) {
			if ( isset( $data[ $f ] ) && null !== $data[ $f ] ) {
				$insert[ $f ] = is_string( $data[ $f ] ) ? substr( $data[ $f ], 0, 250 ) : $data[ $f ];
			}
		}
		$wpdb->insert( olzp_table( 'prospects' ), $insert );
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			$src_names = array( 'google' => 'Google Places', 'gmaps' => 'Google Maps', 'osm' => 'OpenStreetMap', 'import' => 'importación de Excel' );
			olzp_event( $id, 'encontrado', 'Encontrado en ' . ( isset( $src_names[ $insert['source'] ] ) ? $src_names[ $insert['source'] ] : $insert['source'] ) );
			do_action( 'olzp_prospect_created', $id, $insert );
		}
		return array( $id, (bool) $id );
	}
}

if ( ! function_exists( 'olzp_is_suppressed' ) ) {
	/**
	 * ¿Este correo o dominio pidió la baja o rebotó en cualquier prospecto?
	 */
	function olzp_is_suppressed( $email ) {
		global $wpdb;
		$email = strtolower( trim( (string) $email ) );
		if ( '' === $email ) {
			return true;
		}
		$t = olzp_table( 'prospects' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE email = %s AND status IN ('baja','rebote')", $email ) );
	}
}

if ( ! function_exists( 'olzp_reset_all' ) ) {
	/**
	 * Borra lo elegido para empezar de cero. $o: data, campaigns, settings, keep_suppressed (bool).
	 * Devuelve cuántos prospectos y campañas se borraron.
	 */
	function olzp_reset_all( $o ) {
		global $wpdb;
		$o   = array_merge( array( 'data' => true, 'campaigns' => true, 'settings' => false, 'keep_suppressed' => true ), $o );
		$t   = olzp_table( 'prospects' );
		$out = array( 'prospects' => 0, 'campaigns' => 0, 'kept' => 0 );
		delete_transient( 'olzp_tick_lock' );

		if ( $o['data'] ) {
			if ( $o['keep_suppressed'] ) {
				$out['prospects'] = (int) $wpdb->query( "DELETE FROM $t WHERE status NOT IN ('baja','rebote')" );
				$out['kept']      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
				$wpdb->query( "UPDATE $t SET campaign_id = 0, audit = NULL, audit_at = NULL, audit_views = 0, audit_viewed_at = NULL, notes = NULL" );
			} else {
				$out['prospects'] = (int) $wpdb->query( "DELETE FROM $t" );
			}
			foreach ( array( 'queue', 'events', 'log', 'messages' ) as $tb ) {
				$wpdb->query( 'DELETE FROM ' . olzp_table( $tb ) );
			}
			foreach ( array( 'olzp_live', 'olzp_psi_paused', 'olzp_overpass_next', 'olzp_imap_recent' ) as $tr ) {
				delete_transient( $tr );
			}
			delete_option( 'olzp_last_tick' );
			// Empezar de cero también para el teléfono: sin pausa por captcha, sin buzón pendiente.
			delete_option( 'olzp_enrich_inbox' );
			delete_option( 'olzp_phone_alerts' );
			delete_option( 'olzp_mbox_sent' );
			delete_option( 'olzp_mobile_pause_until' );
			delete_option( 'olzp_mobile_enrich_pause_until' );
			delete_option( 'olzp_warmup' );
			$up = wp_upload_dir();
			if ( ! empty( $up['basedir'] ) ) {
				foreach ( (array) glob( trailingslashit( $up['basedir'] ) . 'olzp-auditorias/*' ) as $f ) {
					if ( is_file( $f ) ) {
						@unlink( $f );
					}
				}
			}
		}
		if ( $o['campaigns'] ) {
			foreach ( $wpdb->get_col( 'SELECT id FROM ' . olzp_table( 'campaigns' ) ) as $old_cid ) {
				delete_option( 'olzp_mcur_' . (int) $old_cid );
			}
			$out['campaigns'] = (int) $wpdb->query( 'DELETE FROM ' . olzp_table( 'campaigns' ) );
			delete_option( 'olzp_mobile_command' );
			delete_option( 'olzp_mobile_pause_until' );
			delete_option( 'olzp_mobile_last_kind' );
		}
		if ( $o['settings'] ) {
			delete_option( 'olzp_settings' );
			update_option( 'olzp_tpl_version', '5', false );
		}
		olzp_log( 'Se reinició el plugin: ' . $out['prospects'] . ' prospectos y ' . $out['campaigns'] . ' campañas borrados' . ( $out['kept'] ? ', se conservó la lista de ' . $out['kept'] . ' que no quieren correos' : '' ) . ( $o['settings'] ? ', ajustes de fábrica' : '' ) . '.' );
		return $out;
	}
}

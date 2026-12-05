<?php
/**
 * Recepción de negocios encontrados fuera del servidor (app OLZ Scraper del teléfono).
 * No es un proxy de Google: solo recibe filas y las guarda como prospectos.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Ruta con sesión de administrador (cookie + nonce). El teléfono usa /mobile/import con su clave.
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'olzp/v1',
			'/scraper/import',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'callback'            => 'olzp_scraper_receive',
			)
		);
	}
);

if ( ! function_exists( 'olzp_scraper_clean' ) ) {
	/**
	 * Convierte una fila del teléfono al formato de prospecto. Devuelve null si no sirve.
	 */
	function olzp_scraper_clean( $r ) {
		if ( ! is_array( $r ) ) {
			return null;
		}
		$get  = function ( $k, $max = 190 ) use ( $r ) {
			return isset( $r[ $k ] ) && is_scalar( $r[ $k ] ) ? substr( sanitize_text_field( (string) $r[ $k ] ), 0, $max ) : '';
		};
		$name = $get( 'nombre' );
		if ( '' === $name ) {
			return null;
		}
		$url   = esc_url_raw( $get( 'sitio_web', 250 ), array( 'http', 'https' ) );
		$phone = $get( 'telefono', 60 );
		if ( '' === $phone ) {
			$phone = $get( 'whatsapp', 60 );
		}
		// Edificios, centros comerciales, parqueaderos… sin web propia no son un negocio al que escribirle.
		if ( '' === $url && preg_match( '/centro comercial|edificio|torre de oficinas|complejo de oficinas|plaza comercial|condominio|conjunto residencial|urbanizaci[oó]n|parqueadero|estacionamiento|cajero autom|parada de (autob|bus)|estaci[oó]n de (bus|metro|tren)|parque$|monumento|shopping mall|office building|parking/iu', $get( 'categoria' ) ) ) {
			return null;
		}
		$email  = sanitize_email( $get( 'email' ) );
		$rating = str_replace( ',', '.', $get( 'calificacion' ) );
		$review = (bool) get_option( 'olzp_mobile_review', 0 );
		$item   = array(
			'source'         => $get( 'fuente', 40 ) === 'google_maps_app' ? 'movil' : 'scraper',
			'initial_status' => $review ? 'revision_scraper' : 'nuevo',
			'name'           => $name,
			'category'       => $get( 'categoria' ),
			'city'           => $get( 'ciudad', 120 ),
			'country'        => $get( 'pais', 120 ),
			'address'        => $get( 'direccion', 250 ),
			'phone'          => $phone,
			'website'        => $url,
			'email'          => is_email( $email ) ? $email : '',
			'rating'         => is_numeric( $rating ) && $rating >= 0 && $rating <= 5 ? (float) $rating : null,
			'reviews'        => min( 2147483647, max( 0, (int) preg_replace( '/\D/', '', $get( 'resenas' ) ) ) ),
		);
		$map               = $get( 'url_maps', 1000 );
		// El id del lugar (!1s0x…:0x…) no cambia aunque el enlace traiga otro zoom o coordenadas.
		$place_id          = preg_match( '/!1s(0x[0-9a-f]+:0x[0-9a-f]+)/i', $map, $pm ) ? strtolower( $pm[1] ) : '';
		$identity          = $place_id ? 'gm:' . $place_id : ( $map ? preg_replace( '/[?#].*$/', '', $map ) : implode( '|', array( $name, $item['address'], $item['city'], $item['country'], $get( 'zona', 200 ), $phone, $url ) ) );
		$item['dedupe_key'] = 'scraper:' . hash( 'sha256', strtolower( $identity ) );
		$coords            = explode( ',', $get( 'coordenadas' ) );
		if ( 2 === count( $coords ) && is_numeric( trim( $coords[0] ) ) && is_numeric( trim( $coords[1] ) ) && abs( (float) $coords[0] ) <= 90 && abs( (float) $coords[1] ) <= 180 ) {
			$item['lat'] = (float) $coords[0];
			$item['lng'] = (float) $coords[1];
		}
		$notes = array();
		foreach ( array( 'url_maps', 'zona', 'whatsapp', 'whatsapp_estado', 'email_estado', 'instagram', 'facebook', 'horario', 'actividad', 'web_activa', 'score', 'oportunidad', 'servicio_sugerido', 'problemas_web', 'web_cms', 'web_https', 'web_movil', 'web_seg', 'web_anio', 'senales', 'plus_code', 'descripcion', 'precio', 'menu', 'reservas', 'servicios', 'fotos', 'fuente' ) as $field ) {
			$v = $get( $field, 400 );
			if ( '' !== $v ) {
				$notes[] = $field . ': ' . $v;
			}
		}
		$item['initial_notes'] = implode( "\n", $notes );
		return $item;
	}
}

if ( ! function_exists( 'olzp_scraper_receive' ) ) {
	/**
	 * Guarda un lote (1–100 filas). Si trae campaign_id, los negocios quedan en esa campaña.
	 */
	function olzp_scraper_receive( $request ) {
		global $wpdb;
		if ( strlen( $request->get_body() ) > 1048576 ) {
			return new WP_Error( 'olzp_size', 'Máximo 1 MB por lote', array( 'status' => 413 ) );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || empty( $body['authorized'] ) || ! isset( $body['rows'] ) || ! is_array( $body['rows'] ) || count( $body['rows'] ) < 1 || count( $body['rows'] ) > 100 ) {
			return new WP_Error( 'olzp_batch', 'Confirma uso autorizado y envía 1–100 filas.', array( 'status' => 400 ) );
		}
		$cid = isset( $body['campaign_id'] ) ? (int) $body['campaign_id'] : 0;
		if ( $cid && ! olzp_get_campaign( $cid ) ) {
			$cid = 0;
		}
		$stats = array( 'nuevos' => 0, 'duplicados' => 0, 'omitidos' => 0, 'errores' => 0 );
		foreach ( $body['rows'] as $row ) {
			$item = olzp_scraper_clean( $row );
			if ( ! $item ) {
				$stats['omitidos']++;
				continue;
			}
			// Los contactos que ya existen no se tocan (bajas, clientes y estado comercial incluidos).
			$item['domain'] = olzp_normalize_domain( $item['website'] );
			if ( olzp_find_duplicate( $item ) ) {
				$stats['duplicados']++;
				continue;
			}
			list( $id, $new ) = olzp_upsert_prospect( $item, $cid );
			if ( ! $id ) {
				$stats['errores']++;
				continue;
			}
			$stats[ $new ? 'nuevos' : 'duplicados' ]++;
		}
		if ( $cid && $stats['nuevos'] ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . olzp_table( 'campaigns' ) . ' SET found = found + %d WHERE id = %d', $stats['nuevos'], $cid ) );
		}
		if ( $stats['nuevos'] ) {
			$c = $cid ? olzp_get_campaign( $cid ) : null;
			olzp_log( 'Teléfono: ' . $stats['nuevos'] . ' negocio(s) nuevo(s)' . ( $c ? ' en «' . $c['name'] . '»' : '' ) . ( $stats['duplicados'] ? ' · ' . $stats['duplicados'] . ' ya estaban' : '' ) . '.' );
		}
		return rest_ensure_response( $stats );
	}
}

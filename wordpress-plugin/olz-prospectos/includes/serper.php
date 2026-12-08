<?php
/**
 * Google Maps y búsqueda web de Google vía Serper.dev, y enriquecimiento de prospectos sin correo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_serper_count_today' ) ) {
	function olzp_serper_count_today( $increment = false ) {
		$key   = 'olzp_serper_' . current_time( 'Ymd' );
		$count = (int) get_transient( $key );
		if ( $increment ) {
			$count++;
			set_transient( $key, $count, DAY_IN_SECONDS + HOUR_IN_SECONDS );
		}
		return $count;
	}
}

if ( ! function_exists( 'olzp_serper_request' ) ) {
	function olzp_serper_request( $endpoint, $body ) {
		$key = trim( (string) olzp_setting( 'serper_key' ) );
		if ( '' === $key ) {
			return new WP_Error( 'olzp_no_serper', 'Falta la API key de Serper en Ajustes.' );
		}
		if ( olzp_serper_count_today() >= (int) olzp_setting( 'serper_daily_max' ) ) {
			return new WP_Error( 'olzp_serper_limit', 'Se usaron las ' . (int) olzp_setting( 'serper_daily_max' ) . ' consultas a Serper de hoy. Sigue mañana, o sube el límite en Ajustes → Fuentes.' );
		}
		$res = wp_remote_post(
			'https://google.serper.dev/' . $endpoint,
			array(
				'timeout' => 25,
				'headers' => array(
					'X-API-KEY'    => $key,
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		olzp_serper_count_today( true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $json ) ) {
			$msg = isset( $json['message'] ) ? $json['message'] : 'HTTP ' . $code;
			return new WP_Error( 'olzp_serper_http', 'Serper: ' . $msg );
		}
		return $json;
	}
}

if ( ! function_exists( 'olzp_country_gl' ) ) {
	function olzp_country_gl( $country ) {
		$map = array(
			'colombia' => 'co', 'venezuela' => 've', 'mexico' => 'mx', 'espana' => 'es', 'spain' => 'es', 'peru' => 'pe',
			'chile' => 'cl', 'argentina' => 'ar', 'ecuador' => 'ec', 'panama' => 'pa', 'republica dominicana' => 'do',
			'dominican republic' => 'do', 'estados unidos' => 'us', 'united states' => 'us', 'usa' => 'us', 'costa rica' => 'cr',
			'guatemala' => 'gt', 'bolivia' => 'bo', 'uruguay' => 'uy', 'paraguay' => 'py', 'honduras' => 'hn', 'el salvador' => 'sv',
			'nicaragua' => 'ni', 'puerto rico' => 'pr', 'cuba' => 'cu', 'canada' => 'ca', 'brasil' => 'br', 'brazil' => 'br',
		);
		$k = trim( olzp_norm_text( $country ) );
		return isset( $map[ $k ] ) ? $map[ $k ] : (string) olzp_setting( 'default_gl' );
	}
}

if ( ! function_exists( 'olzp_serper_zoom' ) ) {
	function olzp_serper_zoom( $km ) {
		$km = (float) $km;
		if ( $km <= 1.5 ) {
			return 15;
		}
		if ( $km <= 3 ) {
			return 14;
		}
		if ( $km <= 6 ) {
			return 13;
		}
		if ( $km <= 12 ) {
			return 12;
		}
		return $km <= 25 ? 11 : 10;
	}
}

if ( ! function_exists( 'olzp_map_serper_place' ) ) {
	function olzp_map_serper_place( $p, $city = '', $country = '', $keyword = '' ) {
		$id = ! empty( $p['placeId'] ) ? 'google:' . $p['placeId'] : ( ! empty( $p['cid'] ) ? 'gmaps:' . $p['cid'] : '' );
		if ( '' === $id || empty( $p['title'] ) ) {
			return null;
		}
		$cat = '';
		if ( ! empty( $p['type'] ) ) {
			$cat = $p['type'];
		} elseif ( ! empty( $p['category'] ) ) {
			$cat = $p['category'];
		} elseif ( ! empty( $p['types'][0] ) ) {
			$cat = $p['types'][0];
		}
		return array(
			'dedupe_key' => $id,
			'source'     => 'gmaps',
			'name'       => (string) $p['title'],
			'category'   => $cat ? $cat : $keyword,
			'address'    => isset( $p['address'] ) ? (string) $p['address'] : '',
			'city'       => $city,
			'country'    => $country,
			'lat'        => isset( $p['latitude'] ) ? (float) $p['latitude'] : null,
			'lng'        => isset( $p['longitude'] ) ? (float) $p['longitude'] : null,
			'phone'      => isset( $p['phoneNumber'] ) ? (string) $p['phoneNumber'] : '',
			'website'    => isset( $p['website'] ) ? (string) $p['website'] : '',
			'rating'     => isset( $p['rating'] ) ? (float) $p['rating'] : null,
			'reviews'    => isset( $p['ratingCount'] ) ? (int) $p['ratingCount'] : ( isset( $p['reviews'] ) ? (int) $p['reviews'] : 0 ),
		);
	}
}

if ( ! function_exists( 'olzp_serper_maps' ) ) {
	/**
	 * Una página de resultados de Google Maps para la búsqueda y celda dadas.
	 */
	function olzp_serper_maps( $c, $q, $pt, $page = 1 ) {
		list( $city, $country ) = olzp_split_location( $c['location'] );
		$body = array(
			'q'    => $q,
			'gl'   => olzp_country_gl( $country ),
			'hl'   => 'es',
			'page' => max( 1, (int) $page ),
		);
		if ( $pt ) {
			$body['ll'] = sprintf( '@%F,%F,%dz', $pt[0], $pt[1], olzp_serper_zoom( $c['step_km'] ) );
		} elseif ( ! empty( $c['lat'] ) && ! empty( $c['lng'] ) ) {
			$body['ll'] = sprintf( '@%F,%F,%dz', $c['lat'], $c['lng'], olzp_serper_zoom( $c['radius_km'] ) );
		} else {
			$body['q'] = $q . ' en ' . $c['location'];
		}
		$json = olzp_serper_request( 'maps', $body );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$items = array();
		foreach ( isset( $json['places'] ) ? (array) $json['places'] : array() as $p ) {
			$item = olzp_map_serper_place( $p, $city, $country, $q );
			if ( $item ) {
				$items[] = $item;
			}
		}
		return $items;
	}
}

/* ───────────── Coincidencia de nombres ───────────── */

if ( ! function_exists( 'olzp_norm_text' ) ) {
	function olzp_norm_text( $text ) {
		$t = remove_accents( (string) $text );
		$t = strtolower( $t );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', $t ) );
	}
}

if ( ! function_exists( 'olzp_name_tokens' ) ) {
	/**
	 * Palabras distintivas del nombre (sin artículos ni rubros genéricos).
	 */
	function olzp_name_tokens( $name ) {
		$generic = array( 'el', 'la', 'los', 'las', 'de', 'del', 'y', 'e', 'en', 'the', 'and', 'of', 'sas', 's', 'a', 'ltda', 'sa', 'cia', 'restaurante', 'restaurant', 'veterinaria', 'veterinario', 'clinica', 'centro', 'tienda', 'odontologia', 'odontologico', 'dental', 'peluqueria', 'salon', 'taller', 'panaderia', 'cafe', 'hotel', 'spa', 'gimnasio', 'gym', 'bar', 'pizzeria', 'farmacia', 'drogueria', 'consultorio', 'estudio', 'almacen', 'distribuidora', 'servicios', 'grupo', 'colombia', 'venezuela', 'sede', 'shop', 'store', 'pet', 'barberia', 'belleza', 'medico', 'medica', 'hospital', 'colegio', 'academia' );
		$out     = array();
		foreach ( explode( ' ', olzp_norm_text( $name ) ) as $w ) {
			if ( strlen( $w ) >= 3 && ! in_array( $w, $generic, true ) ) {
				$out[] = $w;
			}
		}
		return array_values( array_unique( $out ) );
	}
}

if ( ! function_exists( 'olzp_name_in_text' ) ) {
	function olzp_name_in_text( $name, $text ) {
		$hay    = ' ' . olzp_norm_text( $text ) . ' ';
		$tokens = olzp_name_tokens( $name );
		if ( ! $tokens ) {
			$full = olzp_norm_text( $name );
			return '' !== $full && false !== strpos( $hay, ' ' . $full . ' ' );
		}
		$hits = 0;
		foreach ( $tokens as $tk ) {
			if ( false !== strpos( $hay, ' ' . $tk . ' ' ) ) {
				$hits++;
			}
		}
		return $hits >= max( 1, (int) ceil( count( $tokens ) * 0.6 ) );
	}
}

if ( ! function_exists( 'olzp_is_directory_domain' ) ) {
	function olzp_is_directory_domain( $domain ) {
		$dirs = array( 'paginasamarillas', 'yelp.', 'tripadvisor', 'cylex', 'infoisinfo', 'guiaempresa', 'doctoralia', 'rappi', 'ubereats', 'didi', 'google.', 'waze', 'empresite', 'einforma', 'dateas', 'locanto', 'ofertia', 'foursquare', 'hotfrog', 'bing.', 'apple.com', 'wikipedia', 'mercadolibre', 'olx', 'computrabajo', 'elempleo', 'linkedin', 'domicilios.com', 'ifood', 'pedidosya', 'restaurantguru', 'sluurpy', 'top-rated', 'yably', 'nicelocal', 'cybo', 'informacion-empresas', 'emis', 'dnb.com', 'opencorporates', 'guialocal', 'tuugo', 'brownbook', 'wheree', 'tupalo', 'kompass', 'zoominfo', 'yellowpages', 'bbb.org' );
		foreach ( $dirs as $d ) {
			if ( false !== strpos( $domain, $d ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'olzp_domain_matches_name' ) ) {
	/**
	 * ¿El dominio parece ser la web propia del negocio? (contiene una palabra distintiva del nombre).
	 */
	function olzp_domain_matches_name( $domain, $name ) {
		if ( '' === $domain || olzp_is_social_domain( $domain ) || olzp_is_directory_domain( $domain ) ) {
			return false;
		}
		$label  = preg_replace( '/[^a-z0-9]/', '', strtolower( explode( '.', $domain )[0] ) );
		$tokens = olzp_name_tokens( $name );
		$joined = preg_replace( '/[^a-z0-9]/', '', olzp_norm_text( $name ) );
		if ( strlen( $joined ) >= 5 && false !== strpos( $label, $joined ) ) {
			return true;
		}
		foreach ( $tokens as $tk ) {
			if ( strlen( $tk ) >= 4 && false !== strpos( $label, $tk ) ) {
				return true;
			}
		}
		return false;
	}
}

/* ───────────── Enriquecimiento ───────────── */

if ( ! function_exists( 'olzp_enrich_from_results' ) ) {
	/**
	 * Analiza resultados de Google: devuelve correos, web propia, redes y páginas a revisar.
	 */
	function olzp_enrich_from_results( $json, $p ) {
		$out  = array(
			'emails'  => array(),
			'website' => '',
			'links'   => array(),
			'pages'   => array(),
		);
		$name = $p['name'];
		if ( ! empty( $json['knowledgeGraph']['website'] ) ) {
			$d = olzp_normalize_domain( $json['knowledgeGraph']['website'] );
			if ( $d && ! olzp_is_social_domain( $d ) && ! olzp_is_directory_domain( $d ) ) {
				$out['website'] = $json['knowledgeGraph']['website'];
			}
		}
		$organic = isset( $json['organic'] ) ? array_slice( (array) $json['organic'], 0, 10 ) : array();
		foreach ( $organic as $r ) {
			$link    = isset( $r['link'] ) ? (string) $r['link'] : '';
			$title   = isset( $r['title'] ) ? (string) $r['title'] : '';
			$snippet = isset( $r['snippet'] ) ? (string) $r['snippet'] : '';
			$domain  = olzp_normalize_domain( $link );
			if ( '' === $domain ) {
				continue;
			}
			$mentions = olzp_name_in_text( $name, $title . ' ' . $snippet );
			if ( olzp_is_social_domain( $domain ) ) {
				if ( $mentions && preg_match( '/(facebook|instagram|tiktok|linkedin)\.com/', $domain ) ) {
					$out['links'][] = strtok( $link, '?' );
					// El correo que el negocio puso en su perfil suele salir en el fragmento de Google.
					$out['emails'] = array_merge( $out['emails'], olzp_extract_emails( $snippet ) );
				}
				continue;
			}
			if ( $mentions ) {
				$out['emails'] = array_merge( $out['emails'], olzp_extract_emails( $snippet . ' ' . $title ) );
			}
			if ( '' === $out['website'] && olzp_domain_matches_name( $domain, $name ) ) {
				$out['website'] = 'https://' . ( 0 === strpos( (string) parse_url( $link, PHP_URL_HOST ), 'www.' ) ? 'www.' : '' ) . $domain . '/';
			} elseif ( $mentions && count( $out['pages'] ) < 3 ) {
				$out['pages'][] = $link;
			}
		}
		$out['emails'] = array_values( array_unique( $out['emails'] ) );
		$out['links']  = array_values( array_unique( $out['links'] ) );
		return $out;
	}
}

if ( ! function_exists( 'olzp_emails_from_page' ) ) {
	/**
	 * Correos de una página de directorio que menciona al negocio (descarta los del propio directorio).
	 */
	function olzp_emails_from_page( $html, $page_url, $name ) {
		$text = wp_strip_all_tags( preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $html ) );
		if ( ! olzp_name_in_text( $name, $text ) ) {
			return array();
		}
		$page_domain = olzp_normalize_domain( $page_url );
		$own_site    = olzp_domain_matches_name( $page_domain, $name );
		$out         = array();
		foreach ( olzp_extract_emails( $html ) as $e ) {
			$ed = substr( strrchr( $e, '@' ), 1 );
			if ( ! $own_site && ( $ed === $page_domain || substr( $page_domain, -strlen( '.' . $ed ) ) === '.' . $ed ) ) {
				continue;
			}
			$out[] = $e;
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_pick_email' ) ) {
	function olzp_pick_email( $emails, $p, $website = '' ) {
		$domain = olzp_normalize_domain( $website ? $website : $p['website'] );
		$best   = '';
		$score  = -1;
		foreach ( array_unique( $emails ) as $e ) {
			if ( ! olzp_email_domain_ok( $e ) || olzp_is_suppressed_soft( $e ) ) {
				continue;
			}
			$s  = $domain ? olzp_email_rank( $e, $domain ) : 0;
			$s += olzp_name_in_text( $p['name'], str_replace( array( '.', '_', '-' ), ' ', strtok( $e, '@' ) ) ) ? 3 : 0;
			if ( $s > $score ) {
				$score = $s;
				$best  = $e;
			}
		}
		return $best;
	}
}

if ( ! function_exists( 'olzp_is_suppressed_soft' ) ) {
	function olzp_is_suppressed_soft( $email ) {
		return function_exists( 'olzp_is_suppressed' ) && '' !== $email && olzp_is_suppressed( $email );
	}
}

if ( ! function_exists( 'olzp_enrich_query' ) ) {
	/**
	 * Búsqueda para hallar el correo. Cada intento prueba otra cosa: 1) correo y contacto,
	 * 2) correos de Gmail, Hotmail u Outlook que aparezcan con su nombre, 3) sus redes (Facebook, Instagram).
	 */
	function olzp_enrich_query( $p, $try = 0 ) {
		$base = trim( '"' . trim( (string) $p['name'] ) . '" ' . trim( (string) $p['city'] ) );
		switch ( (int) $try ) {
			case 1:
				return $base . ' "@gmail.com" OR "@hotmail.com" OR "@outlook.com" OR "@yahoo.com"';
			case 2:
				return $base . ' facebook OR instagram correo';
			default:
				return $base . ' correo contacto';
		}
	}
}

if ( ! function_exists( 'olzp_enrich_where' ) ) {
	/** Negocios sin correo que toca buscar: los nuevos primero; los que ya se buscaron, otra vez a los 3 días (hasta 3 intentos). */
	function olzp_enrich_where() {
		global $wpdb;
		return $wpdb->prepare(
			"status IN ('sin_contacto','correo_invalido') AND ( enriched_at IS NULL OR ( enrich_tries BETWEEN 1 AND 2 AND enriched_at < %s ) )",
			gmdate( 'Y-m-d H:i:s', strtotime( olzp_now() ) - 3 * DAY_IN_SECONDS )
		);
	}
}

if ( ! function_exists( 'olzp_enrich_prospect' ) ) {
	/**
	 * Busca al negocio en Google para hallar correo, web propia y redes sociales.
	 */
	function olzp_enrich_prospect( $id ) {
		$p = olzp_get_prospect( $id );
		if ( ! $p ) {
			return false;
		}
		$country = $p['country'];
		$q       = olzp_enrich_query( $p, isset( $p['enrich_tries'] ) ? (int) $p['enrich_tries'] : 0 );
		olzp_live( 'enriqueciendo', 'Buscando en Google el correo de ' . $p['name'] );
		$json = olzp_serper_request(
			'search',
			array(
				'q'   => trim( $q ),
				'gl'  => olzp_country_gl( $country ),
				'hl'  => 'es',
				'num' => 10,
			)
		);
		if ( is_wp_error( $json ) ) {
			if ( 'olzp_serper_http' === $json->get_error_code() ) {
				olzp_update_prospect( $id, array( 'enriched_at' => olzp_now(), 'enrich_tries' => ( isset( $p['enrich_tries'] ) ? (int) $p['enrich_tries'] : 0 ) + 1 ) );
			}
			olzp_log_once_daily( $json->get_error_code(), 'Enriquecimiento de ' . $p['name'] . ': ' . $json->get_error_message() );
			return false;
		}
		return olzp_enrich_apply( $id, $json );
	}
}

if ( ! function_exists( 'olzp_enrich_apply' ) ) {
	/**
	 * Aplica resultados de Google (de Serper o del teléfono, mismo formato) a un prospecto.
	 */
	function olzp_enrich_apply( $id, $json ) {
		$p = olzp_get_prospect( $id );
		if ( ! $p ) {
			return false;
		}
		$found  = olzp_enrich_from_results( $json, $p );
		$emails = $found['emails'];
		foreach ( $found['pages'] as $url ) {
			list( $res ) = olzp_fetch( $url, false );
			if ( ! is_wp_error( $res ) && (int) wp_remote_retrieve_response_code( $res ) < 400 ) {
				$emails = array_merge( $emails, olzp_emails_from_page( wp_remote_retrieve_body( $res ), $url, $p['name'] ) );
			}
		}

		$links = json_decode( (string) $p['links'], true );
		$links = array_values( array_unique( array_merge( is_array( $links ) ? $links : array(), $found['links'] ) ) );
		$upd   = array(
			'enriched_at'  => olzp_now(),
			'enrich_tries' => min( 9, ( isset( $p['enrich_tries'] ) ? (int) $p['enrich_tries'] : 0 ) + 1 ),
			'links'       => wp_json_encode( array_slice( $links, 0, 6 ) ),
		);
		$email = olzp_pick_email( $emails, $p, $found['website'] );

		if ( '' === trim( $p['website'] ) && $found['website'] ) {
			$upd['website']  = $found['website'];
			$upd['domain']   = olzp_normalize_domain( $found['website'] );
			$upd['status']   = 'nuevo';
			$upd['audit_at'] = null;
			$upd['audit']    = null;
			olzp_log( 'Encontré la web de ' . $p['name'] . ': ' . $upd['domain'] );
		}
		if ( $email && ( '' === $p['email'] || 'correo_invalido' === $p['status'] ) ) {
			$upd['email'] = $email;
			if ( ! isset( $upd['status'] ) && in_array( $p['status'], array( 'sin_contacto', 'correo_invalido' ), true ) ) {
				$upd['status'] = 'escaneado';
			}
			olzp_log( 'Encontré el correo de ' . $p['name'] . ': ' . $email );
		}
		olzp_update_prospect( $id, $upd );
		do_action( 'olzp_prospect_enriched', $id, $upd );
		return true;
	}
}

if ( ! function_exists( 'olzp_enrich_due' ) ) {
	function olzp_enrich_due( $limit, $deadline = 0 ) {
		global $wpdb;
		if ( ! olzp_setting( 'enrich_enabled' ) ) {
			return 0;
		}
		// Primero lo que buscó el teléfono (no gasta Serper).
		$n     = 0;
		$inbox = get_option( 'olzp_enrich_inbox', array() );
		if ( is_array( $inbox ) && $inbox ) {
			olzp_live( 'enriqueciendo', 'Revisando lo que el teléfono encontró en Google' );
			foreach ( $inbox as $pid => $json ) {
				if ( $deadline && time() > $deadline ) {
					break;
				}
				unset( $inbox[ $pid ] );
				update_option( 'olzp_enrich_inbox', $inbox, false );
				$n += olzp_enrich_apply( (int) $pid, is_array( $json ) ? $json : array() ) ? 1 : 0;
			}
		}
		if ( '' === trim( (string) olzp_setting( 'serper_key' ) ) ) {
			return $n;
		}
		$t   = olzp_table( 'prospects' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE " . olzp_enrich_where() . ' ORDER BY ( enriched_at IS NULL ) DESC, score DESC, reviews DESC LIMIT %d', (int) $limit ) );
		foreach ( $ids as $id ) {
			if ( $deadline && time() > $deadline ) {
				break;
			}
			$n += olzp_enrich_prospect( (int) $id ) ? 1 : 0;
		}
		return $n;
	}
}

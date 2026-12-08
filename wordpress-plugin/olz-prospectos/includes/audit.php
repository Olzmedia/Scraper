<?php
/**
 * Auditoría visual pública por prospecto: PageSpeed + captura + página /auditoria/slug.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'olzp_audit_rewrite' );
if ( ! function_exists( 'olzp_audit_rewrite' ) ) {
	function olzp_audit_rewrite() {
		add_rewrite_rule( '^auditoria/([a-z0-9\-]+)/?$', 'index.php?olzp_auditoria=$matches[1]', 'top' );
	}
}

add_filter( 'query_vars', 'olzp_audit_query_vars' );
if ( ! function_exists( 'olzp_audit_query_vars' ) ) {
	function olzp_audit_query_vars( $vars ) {
		$vars[] = 'olzp_auditoria';
		return $vars;
	}
}

if ( ! function_exists( 'olzp_audit_slug' ) ) {
	function olzp_audit_slug( $p ) {
		if ( ! empty( $p['audit_slug'] ) ) {
			return $p['audit_slug'];
		}
		$base = sanitize_title( remove_accents( (string) $p['name'] ) );
		$base = trim( substr( $base, 0, 50 ), '-' );
		$slug = ( '' !== $base ? $base . '-' : 'negocio-' ) . substr( olzp_hash( 'audit' . $p['id'] ), 0, 6 );
		if ( ! empty( $p['id'] ) ) {
			olzp_update_prospect( $p['id'], array( 'audit_slug' => $slug ) );
		}
		return $slug;
	}
}

if ( ! function_exists( 'olzp_audit_url' ) ) {
	function olzp_audit_url( $p ) {
		$slug = olzp_audit_slug( $p );
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/auditoria/' . $slug . '/' );
		}
		return add_query_arg( 'olzp_auditoria', $slug, home_url( '/' ) );
	}
}

if ( ! function_exists( 'olzp_parse_psi' ) ) {
	/**
	 * Extrae notas, métricas y captura de la respuesta de PageSpeed Insights.
	 */
	function olzp_parse_psi( $json ) {
		$lh = isset( $json['lighthouseResult'] ) ? $json['lighthouseResult'] : array();
		if ( empty( $lh['categories'] ) ) {
			return null;
		}
		$cat = function ( $k ) use ( $lh ) {
			return isset( $lh['categories'][ $k ]['score'] ) && null !== $lh['categories'][ $k ]['score'] ? (int) round( $lh['categories'][ $k ]['score'] * 100 ) : null;
		};
		$labels  = array(
			'first-contentful-paint'   => 'Primer contenido visible',
			'largest-contentful-paint' => 'Contenido principal visible',
			'speed-index'              => 'Índice de velocidad',
			'total-blocking-time'      => 'Tiempo bloqueado',
			'cumulative-layout-shift'  => 'Saltos de diseño',
		);
		$metrics = array();
		foreach ( $labels as $k => $l ) {
			if ( ! empty( $lh['audits'][ $k ]['displayValue'] ) ) {
				$metrics[ $l ] = str_replace( "\xc2\xa0", ' ', (string) $lh['audits'][ $k ]['displayValue'] );
			}
		}
		$shot = '';
		if ( ! empty( $lh['audits']['final-screenshot']['details']['data'] ) && 0 === strpos( $lh['audits']['final-screenshot']['details']['data'], 'data:image/' ) ) {
			$shot = $lh['audits']['final-screenshot']['details']['data'];
		}
		return array(
			'perf'    => $cat( 'performance' ),
			'seo'     => $cat( 'seo' ),
			'a11y'    => $cat( 'accessibility' ),
			'bp'      => $cat( 'best-practices' ),
			'metrics' => $metrics,
			'shot'    => $shot,
		);
	}
}

if ( ! function_exists( 'olzp_psi_run' ) ) {
	function olzp_psi_run( $url ) {
		$s    = olzp_get_settings();
		$key  = trim( $s['psi_key'] ? $s['psi_key'] : $s['google_key'] );
		$base = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=' . rawurlencode( $url ) . '&strategy=mobile&locale=es&category=performance&category=seo&category=accessibility&category=best-practices';
		$try  = $key ? array( $base . '&key=' . rawurlencode( $key ), $base ) : array( $base );
		$last  = new WP_Error( 'olzp_psi', 'PageSpeed no respondió.' );
		$first = null;
		foreach ( $try as $n => $endpoint ) {
			$res = wp_remote_get( $endpoint, array( 'timeout' => 70 ) );
			if ( is_wp_error( $res ) ) {
				$last = $res;
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$json = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( 200 === $code ) {
				$parsed = olzp_parse_psi( $json );
				return $parsed ? $parsed : new WP_Error( 'olzp_psi_parse', 'PageSpeed no pudo analizar la web.' );
			}
			$last = new WP_Error( $code >= 500 ? 'olzp_psi_site' : 'olzp_psi_http', 'PageSpeed: ' . ( isset( $json['error']['message'] ) ? $json['error']['message'] : 'HTTP ' . $code ) );
			if ( 0 === $n && $key ) {
				$first = $last;
			}
			if ( $code < 400 || $code >= 500 ) {
				break;
			}
		}
		// El error útil es el de tu clave, no el de la cuota compartida sin clave.
		return ( $first && 'olzp_psi_http' === $last->get_error_code() ) ? $first : $last;
	}
}

if ( ! function_exists( 'olzp_psi_endpoint' ) ) {
	function olzp_psi_endpoint( $url, $strategy = 'mobile' ) {
		$s    = olzp_get_settings();
		$key  = trim( $s['psi_key'] ? $s['psi_key'] : $s['google_key'] );
		$base = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=' . rawurlencode( $url ) . '&strategy=' . ( 'desktop' === $strategy ? 'desktop' : 'mobile' ) . '&locale=es&category=performance&category=seo&category=accessibility&category=best-practices';
		return $key ? $base . '&key=' . rawurlencode( $key ) : $base;
	}
}

if ( ! function_exists( 'olzp_psi_from_response' ) ) {
	/**
	 * Convierte la respuesta de PageSpeed en datos o en el mismo error que daría olzp_psi_run().
	 */
	function olzp_psi_from_response( $r ) {
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$json = json_decode( (string) $r['body'], true );
		if ( 200 === (int) $r['code'] ) {
			$parsed = olzp_parse_psi( $json );
			return $parsed ? $parsed : new WP_Error( 'olzp_psi_parse', 'PageSpeed no pudo analizar la web.' );
		}
		return new WP_Error( (int) $r['code'] >= 500 ? 'olzp_psi_site' : 'olzp_psi_http', 'PageSpeed: ' . ( isset( $json['error']['message'] ) ? $json['error']['message'] : 'HTTP ' . (int) $r['code'] ) );
	}
}

if ( ! function_exists( 'olzp_http_multi' ) ) {
	/**
	 * Varias peticiones GET a la vez. Devuelve [clave => ['code' => int, 'body' => string] | WP_Error].
	 * Usa la librería Requests que trae WordPress; si no está, las hace una por una.
	 */
	function olzp_http_multi( $urls, $timeout = 70 ) {
		$out   = array();
		$class = class_exists( '\\WpOrg\\Requests\\Requests' ) ? '\\WpOrg\\Requests\\Requests' : ( class_exists( 'Requests' ) ? 'Requests' : '' );
		if ( $class && count( $urls ) > 1 ) {
			$reqs = array();
			$ca   = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
			foreach ( $urls as $k => $u ) {
				$reqs[ $k ] = array(
					'url'     => $u,
					'type'    => 'GET',
					'headers' => array(),
					'data'    => array(),
					'options' => array_merge( array( 'timeout' => $timeout, 'connect_timeout' => 15 ), file_exists( $ca ) ? array( 'verify' => $ca ) : array() ),
				);
			}
			try {
				$res = call_user_func( array( $class, 'request_multiple' ), $reqs );
				foreach ( $urls as $k => $u ) {
					$r         = isset( $res[ $k ] ) ? $res[ $k ] : null;
					$out[ $k ] = ( is_object( $r ) && isset( $r->status_code ) ) ? array( 'code' => (int) $r->status_code, 'body' => (string) $r->body ) : new WP_Error( 'http_request_failed', is_object( $r ) && method_exists( $r, 'getMessage' ) ? $r->getMessage() : 'Sin respuesta' );
				}
				return $out;
			} catch ( \Throwable $e ) {
				$out = array();
			}
		}
		foreach ( $urls as $k => $u ) {
			$r         = wp_remote_get( $u, array( 'timeout' => $timeout ) );
			$out[ $k ] = is_wp_error( $r ) ? $r : array( 'code' => (int) wp_remote_retrieve_response_code( $r ), 'body' => (string) wp_remote_retrieve_body( $r ) );
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_audit_needs_psi' ) ) {
	function olzp_audit_needs_psi( $p ) {
		$type = olzp_message_type( olzp_decode_issues( $p['issues'] ) );
		return olzp_setting( 'audit_enabled' ) && 'sin_web' !== $type && 'caida' !== $type && '' !== trim( (string) $p['website'] ) && ! get_transient( 'olzp_psi_paused' );
	}
}

if ( ! function_exists( 'olzp_psi_error_hint' ) ) {
	function olzp_psi_error_hint( $msg ) {
		$m = strtolower( (string) $msg );
		if ( false !== strpos( $m, 'quota' ) && false !== strpos( $m, '583797351490' ) ) {
			return 'Ese es el cupo compartido de Google para consultas sin clave: tu clave no está autorizada para PageSpeed. En Google Cloud → APIs y servicios → Biblioteca, habilita "PageSpeed Insights API" en el mismo proyecto, y si la clave tiene restricción de API, agrégala a la lista.';
		}
		if ( false !== strpos( $m, 'quota' ) ) {
			return 'Se acabó el cupo diario de PageSpeed de tu proyecto. Se reanuda solo mañana; puedes bajar "Auditorías por ciclo".';
		}
		if ( false !== strpos( $m, 'has not been used' ) || false !== strpos( $m, 'disabled' ) || false !== strpos( $m, 'blocked' ) ) {
			return 'Habilita "PageSpeed Insights API" en Google Cloud → APIs y servicios → Biblioteca (mismo proyecto de la clave) y agrégala a las restricciones de la clave.';
		}
		if ( false !== strpos( $m, 'referer' ) || false !== strpos( $m, 'api key not valid' ) ) {
			return 'La clave no sirve desde el servidor: quita la restricción de "sitios web" o pon una clave aparte en el campo de PageSpeed.';
		}
		return 'Revisa que "PageSpeed Insights API" esté habilitada en tu proyecto de Google Cloud.';
	}
}

if ( ! function_exists( 'olzp_save_screenshot' ) ) {
	function olzp_save_screenshot( $data_uri, $slug ) {
		if ( ! preg_match( '#^data:image/(jpeg|png|webp);base64,(.+)$#s', (string) $data_uri, $m ) ) {
			return '';
		}
		$bin = base64_decode( $m[2], true );
		if ( false === $bin || strlen( $bin ) > 2 * 1048576 ) {
			return '';
		}
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'olzp-auditorias';
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$ext  = 'jpeg' === $m[1] ? 'jpg' : $m[1];
		$file = sanitize_file_name( $slug ) . '.' . $ext;
		if ( false === file_put_contents( trailingslashit( $dir ) . $file, $bin ) ) {
			return '';
		}
		return trailingslashit( $up['baseurl'] ) . 'olzp-auditorias/' . $file;
	}
}

if ( ! function_exists( 'olzp_audit_prospect' ) ) {
	/**
	 * Prepara la auditoría. Las webs que cargan pasan por PageSpeed; el resto se marca lista de inmediato.
	 */
	function olzp_audit_prospect( $id, $pre = null ) {
		$p = olzp_get_prospect( $id );
		if ( ! $p ) {
			return false;
		}
		$slug   = olzp_audit_slug( $p );
		$issues = olzp_decode_issues( $p['issues'] );
		$type   = olzp_message_type( $issues );
		$audit  = olzp_decode_issues( $p['audit'] );
		$done   = array(
			'audit_at'   => olzp_now(),
			'audit_slug' => $slug,
		);

		if ( ! olzp_setting( 'audit_enabled' ) || 'sin_web' === $type || 'caida' === $type || '' === $p['website'] ) {
			olzp_update_prospect( $id, array_merge( $done, array( 'audit' => wp_json_encode( $audit ? $audit : new stdClass() ) ) ) );
			return true;
		}

		if ( get_transient( 'olzp_psi_paused' ) ) {
			olzp_update_prospect( $id, array_merge( $done, array( 'audit' => wp_json_encode( array( 'psi_skipped' => 1 ) ) ) ) );
			return true;
		}

		$url = preg_match( '#^https?://#i', $p['website'] ) ? $p['website'] : 'https://' . $p['website'];
		olzp_live( 'auditando', 'Midiendo con Google PageSpeed la web de ' . $p['name'] );
		$r   = is_array( $pre ) && array_key_exists( 'mobile', $pre ) ? $pre['mobile'] : olzp_psi_run( $url );
		$pc  = is_array( $pre ) && isset( $pre['desktop'] ) && ! is_wp_error( $pre['desktop'] ) ? $pre['desktop'] : null;
		if ( is_wp_error( $r ) && 'olzp_psi_http' === $r->get_error_code() ) {
			// Problema de clave o cuota: no es culpa de esta web. Pausa PageSpeed unas horas y sigue sin él.
			set_transient( 'olzp_psi_paused', $r->get_error_message(), 6 * HOUR_IN_SECONDS );
			olzp_log( $r->get_error_message() . ' → ' . olzp_psi_error_hint( $r->get_error_message() ) . ' Mientras tanto las auditorías salen sin captura.', 'error' );
			olzp_update_prospect( $id, array_merge( $done, array( 'audit' => wp_json_encode( array( 'psi_skipped' => 1 ) ) ) ) );
			return true;
		}
		if ( is_wp_error( $r ) ) {
			$tries = isset( $audit['tries'] ) ? (int) $audit['tries'] + 1 : 1;
			$data  = array(
				'audit' => wp_json_encode(
					array(
						'error' => $r->get_error_message(),
						'tries' => $tries,
					)
				),
			);
			if ( $tries >= 2 ) {
				$data = array_merge( $data, $done );
				olzp_log( 'Auditoría sin PageSpeed para ' . $p['name'] . ': ' . $r->get_error_message(), 'error' );
			}
			olzp_update_prospect( $id, $data );
			return false;
		}

		$r['shot_url'] = $r['shot'] ? olzp_save_screenshot( $r['shot'], $slug ) : '';
		unset( $r['shot'] );
		if ( $pc ) {
			$r['shot_pc_url'] = $pc['shot'] ? olzp_save_screenshot( $pc['shot'], $slug . '-pc' ) : '';
			$r['perf_pc']     = $pc['perf'];
		}
		$r['date'] = olzp_now();

		$issues = array_values(
			array_filter(
				$issues,
				function ( $i ) {
					return ! in_array( $i['code'], array( 'rendimiento_bajo', 'seo_bajo' ), true );
				}
			)
		);
		if ( null !== $r['perf'] && $r['perf'] < 50 ) {
			$issues[] = array( 'code' => 'rendimiento_bajo', 'data' => array( 'score' => $r['perf'] ) );
		}
		if ( null !== $r['seo'] && $r['seo'] < 70 ) {
			$issues[] = array( 'code' => 'seo_bajo', 'data' => array( 'score' => $r['seo'] ) );
		}
		olzp_update_prospect(
			$id,
			array_merge(
				$done,
				array(
					'audit'  => wp_json_encode( $r ),
					'issues' => wp_json_encode( $issues ),
					'score'  => olzp_score_issues( $issues, $p['reviews'] ),
				)
			)
		);
		return true;
	}
}

if ( ! function_exists( 'olzp_audit_due' ) ) {
	function olzp_audit_due( $limit, $deadline = 0 ) {
		global $wpdb;
		$t   = olzp_table( 'prospects' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE audit_at IS NULL AND scanned_at IS NOT NULL AND status IN ('escaneado','sin_contacto') ORDER BY (email <> '') DESC, score DESC LIMIT %d", (int) $limit ) );
		if ( count( $ids ) < $limit && ! get_transient( 'olzp_psi_paused' ) && olzp_setting( 'audit_enabled' ) ) {
			// Completar con PageSpeed las auditorías que salieron sin él, si aún no se les escribió.
			$more = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE audit LIKE %s AND status IN ('escaneado','sin_contacto') ORDER BY score DESC LIMIT %d", '%"psi_skipped"%', (int) $limit - count( $ids ) ) );
			foreach ( $more as $mid ) {
				olzp_update_prospect( (int) $mid, array( 'audit' => null ) );
			}
			$ids = array_merge( $ids, $more );
		}
		$n   = 0;
		$psi = array();
		foreach ( $ids as $id ) {
			$p = olzp_get_prospect( (int) $id );
			if ( $p && olzp_audit_needs_psi( $p ) ) {
				$psi[] = $p;
			} elseif ( $p ) {
				$n += olzp_audit_prospect( (int) $id ) ? 1 : 0;
			}
		}
		// PageSpeed de a 3 webs a la vez, celular y computador (6 consultas en paralelo).
		foreach ( array_chunk( $psi, 3 ) as $chunk ) {
			if ( $deadline && time() > $deadline ) {
				break;
			}
			$urls = array();
			foreach ( $chunk as $p ) {
				$u                         = preg_match( '#^https?://#i', $p['website'] ) ? $p['website'] : 'https://' . $p['website'];
				$urls[ $p['id'] . ':m' ] = olzp_psi_endpoint( $u, 'mobile' );
				$urls[ $p['id'] . ':d' ] = olzp_psi_endpoint( $u, 'desktop' );
			}
			olzp_live( 'auditando', 'Midiendo con Google PageSpeed ' . count( $chunk ) . ' web(s) a la vez' );
			$res = olzp_http_multi( $urls, 70 );
			foreach ( $chunk as $p ) {
				$pre = array(
					'mobile'  => olzp_psi_from_response( $res[ $p['id'] . ':m' ] ),
					'desktop' => olzp_psi_from_response( $res[ $p['id'] . ':d' ] ),
				);
				$n  += olzp_audit_prospect( (int) $p['id'], $pre ) ? 1 : 0;
			}
		}
		return $n;
	}
}

/* ───────────── Contenido extra del diagnóstico ───────────── */

if ( ! function_exists( 'olzp_issue_fixes' ) ) {
	/**
	 * Cómo lo resolvemos, por problema (se muestra debajo de cada punto del diagnóstico).
	 */
	function olzp_issue_fixes() {
		return array(
			'sin_web'            => 'Le hacemos una web rápida, pensada para celular, con su WhatsApp, horarios, ubicación y servicios. Lista en 7 a 10 días.',
			'solo_redes'         => 'Creamos su web propia y la conectamos con sus redes, para que Google lo muestre y usted no dependa de un algoritmo.',
			'dns_fallo'          => 'Revisamos dónde está registrado el dominio, lo recuperamos o renovamos y dejamos la web y los correos funcionando.',
			'dominio_vencido'    => 'Renovamos el dominio antes de que lo pierda y volvemos a publicar la web y los correos.',
			'dominio_por_vencer' => 'Dejamos la renovación automática activa para que nunca se le caiga la web.',
			'sin_respuesta'      => 'Encontramos por qué no carga (hosting, DNS o error del sitio) y la dejamos en línea.',
			'error_servidor'     => 'Revisamos el servidor y el código, corregimos el error y dejamos una copia de seguridad diaria.',
			'error_404'          => 'Recuperamos la página principal y revisamos que todos los enlaces funcionen.',
			'error_http'         => 'Corregimos la configuración para que la web cargue bien para todos los visitantes.',
			'dominio_parqueado'  => 'Conectamos el dominio a una web real de su negocio.',
			'en_construccion'    => 'Terminamos la web con su contenido real para que empiece a traer clientes.',
			'ssl_vencido'        => 'Instalamos un certificado de seguridad que se renueva solo y quitamos el aviso de "No seguro".',
			'ssl_invalido'       => 'Instalamos un certificado válido que se renueva solo.',
			'ssl_por_vencer'     => 'Dejamos el certificado con renovación automática.',
			'sin_https'          => 'Activamos https en todo el sitio y redirigimos las visitas a la versión segura.',
			'muy_lenta'          => 'Optimizamos imágenes, caché y servidor para que cargue en menos de 3 segundos.',
			'lenta'              => 'Optimizamos imágenes y caché para que cargue más rápido en celular.',
			'rendimiento_bajo'   => 'Mejoramos la velocidad hasta pasar la prueba de Google en celular.',
			'seo_bajo'           => 'Agregamos títulos, descripciones y datos de su negocio para que Google lo entienda y lo muestre.',
			'pesada'             => 'Reducimos el peso de la página para que abra rápido con datos móviles.',
			'no_movil'           => 'Adaptamos la web a celulares, que es desde donde lo buscan la mayoría de sus clientes.',
			'errores_php'        => 'Corregimos los errores y actualizamos lo necesario para que no vuelvan a aparecer.',
			'wp_desactualizado'  => 'Actualizamos WordPress y los plugins con una copia de seguridad previa, sin perder nada.',
			'contenido_viejo'    => 'Actualizamos textos, fotos y fechas para que se vea un negocio activo.',
			'sin_titulo'         => 'Le ponemos un título claro con su nombre y lo que ofrece.',
			'sin_descripcion'    => 'Escribimos la descripción que Google muestra, pensada para que le den clic.',
			'contenido_mixto'    => 'Pasamos todos los elementos a conexión segura para que el candado no desaparezca.',
			'tecnologia_vieja'   => 'Reemplazamos la tecnología vieja por una actual y compatible.',
		);
	}
}

if ( ! function_exists( 'olzp_audit_checks' ) ) {
	/**
	 * Filas de la «Revisión técnica»: [texto, estado ok|bad|warn, detalle].
	 */
	function olzp_audit_checks( $p ) {
		$c = json_decode( (string) ( isset( $p['checks'] ) ? $p['checks'] : '' ), true );
		if ( ! is_array( $c ) || ! $c ) {
			return array();
		}
		$rows = array();
		$add  = function ( $label, $state, $detail = '' ) use ( &$rows ) {
			$rows[] = array( $label, $state, $detail );
		};
		if ( isset( $c['https'] ) ) {
			$add( 'Conexión segura (https)', $c['https'] && ! empty( $c['ssl_ok'] ) ? 'ok' : 'bad', $c['https'] ? ( isset( $c['ssl_days'] ) && null !== $c['ssl_days'] ? 'Certificado vigente ' . (int) $c['ssl_days'] . ' días más' : 'Activa' ) : 'El navegador la marca "No seguro"' );
		}
		if ( isset( $c['domain_days'] ) && null !== $c['domain_days'] ) {
			$d = (int) $c['domain_days'];
			$add( 'Dominio al día', $d > 45 ? 'ok' : ( $d >= 0 ? 'warn' : 'bad' ), $d >= 0 ? 'Vence en ' . $d . ' días' : 'Vencido' );
		}
		if ( isset( $c['secs'] ) ) {
			$sec = (float) $c['secs'];
			$add( 'Tiempo de respuesta', $sec <= 2.5 ? 'ok' : ( $sec <= 5 ? 'warn' : 'bad' ), str_replace( '.', ',', (string) $sec ) . ' s desde nuestro servidor' );
		}
		if ( isset( $c['viewport'] ) ) {
			$add( 'Preparada para celular', $c['viewport'] ? 'ok' : 'bad', $c['viewport'] ? 'Se adapta a la pantalla' : 'Se ve como en computador, con letra diminuta' );
		}
		if ( isset( $c['title'] ) ) {
			$add( 'Título para Google', '' !== $c['title'] ? 'ok' : 'bad', '' !== $c['title'] ? '«' . $c['title'] . '»' : 'No tiene' );
		}
		if ( isset( $c['description'] ) ) {
			$add( 'Descripción para Google', $c['description'] ? 'ok' : 'bad', $c['description'] ? 'Tiene' : 'Google inventa el texto que muestra' );
		}
		if ( isset( $c['h1'] ) ) {
			$add( 'Encabezado principal', $c['h1'] ? 'ok' : 'warn', $c['h1'] ? 'Tiene' : 'Falta: a Google le cuesta saber de qué trata' );
		}
		if ( isset( $c['og'] ) ) {
			$add( 'Vista previa al compartir', $c['og'] ? 'ok' : 'warn', $c['og'] ? 'Se ve bien en WhatsApp y redes' : 'En WhatsApp se comparte sin foto ni título' );
		}
		if ( isset( $c['whatsapp'] ) ) {
			$add( 'Botón de WhatsApp', $c['whatsapp'] ? 'ok' : 'warn', $c['whatsapp'] ? 'Tiene' : 'El cliente tiene que copiar el número a mano' );
		}
		if ( isset( $c['tel'] ) ) {
			$add( 'Llamar con un toque', $c['tel'] ? 'ok' : 'warn', $c['tel'] ? 'Tiene' : 'El teléfono no se puede tocar para llamar' );
		}
		if ( isset( $c['form'] ) ) {
			$add( 'Formulario de contacto', $c['form'] ? 'ok' : 'warn', $c['form'] ? 'Tiene' : 'No encontramos uno' );
		}
		if ( isset( $c['map'] ) ) {
			$add( 'Mapa o cómo llegar', $c['map'] ? 'ok' : 'warn', $c['map'] ? 'Tiene' : 'No hay mapa ni enlace a Google Maps' );
		}
		if ( isset( $c['social'] ) ) {
			$add( 'Enlaces a redes sociales', $c['social'] ? 'ok' : 'warn', $c['social'] ? implode( ', ', array_map( 'ucfirst', (array) $c['social'] ) ) : 'No enlaza sus redes' );
		}
		if ( isset( $c['analytics'] ) ) {
			$add( 'Medición de visitas', $c['analytics'] ? 'ok' : 'warn', $c['analytics'] ? 'Mide sus visitas' : 'No sabe cuántas personas entran ni de dónde vienen' );
		}
		if ( ! empty( $c['imgs'] ) ) {
			$na = (int) $c['imgs_no_alt'];
			$add( 'Imágenes descritas para Google', 0 === $na ? 'ok' : 'warn', 0 === $na ? 'Todas (' . (int) $c['imgs'] . ')' : $na . ' de ' . (int) $c['imgs'] . ' sin descripción' );
		}
		if ( ! empty( $c['year'] ) ) {
			$y = (int) $c['year'];
			$add( 'Contenido al día', $y >= (int) current_time( 'Y' ) - 1 ? 'ok' : 'warn', 'Última fecha visible: ' . $y );
		}
		if ( ! empty( $c['cms'] ) ) {
			$add( 'Hecha con', 'info', $c['cms'] );
		}
		return $rows;
	}
}

if ( ! function_exists( 'olzp_audit_benchmark' ) ) {
	/**
	 * Cómo está frente a negocios del mismo rubro en su ciudad (solo cifras, sin nombrar a nadie).
	 */
	function olzp_audit_benchmark( $p ) {
		global $wpdb;
		if ( '' === trim( (string) $p['city'] ) ) {
			return null;
		}
		$t     = olzp_table( 'prospects' );
		$niche = '';
		if ( ! empty( $p['campaign_id'] ) ) {
			$niche = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT niche FROM ' . olzp_table( 'campaigns' ) . ' WHERE id = %d', $p['campaign_id'] ) );
		}
		if ( $niche && 'otro' !== $niche ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT p.website, p.domain, p.rating, p.reviews FROM $t p JOIN " . olzp_table( 'campaigns' ) . " c ON c.id = p.campaign_id WHERE c.niche = %s AND p.city = %s AND p.id <> %d LIMIT 1000", $niche, $p['city'], $p['id'] ), ARRAY_A );
			$niches = olzp_niches();
			$label  = isset( $niches[ $niche ] ) ? ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $niches[ $niche ][1] ) : strtolower( $niches[ $niche ][1] ) ) : '';
		} elseif ( '' !== trim( (string) $p['category'] ) ) {
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT website, domain, rating, reviews FROM $t WHERE category = %s AND city = %s AND id <> %d LIMIT 1000", $p['category'], $p['city'], $p['id'] ), ARRAY_A );
			$label = 'negocios de ' . ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $p['category'] ) : strtolower( $p['category'] ) );
		} else {
			return null;
		}
		if ( count( $rows ) < 5 || '' === $label ) {
			return null;
		}
		$web = 0;
		$sum = 0;
		$nr  = 0;
		foreach ( $rows as $r ) {
			$d = $r['domain'] ? $r['domain'] : olzp_normalize_domain( $r['website'] );
			if ( $d && ! olzp_is_social_domain( $d ) ) {
				$web++;
			}
			if ( null !== $r['rating'] && (float) $r['rating'] > 0 ) {
				$sum += (float) $r['rating'];
				$nr++;
			}
		}
		return array(
			'label'  => $label,
			'city'   => $p['city'],
			'total'  => count( $rows ),
			'web'    => $web,
			'pct'    => (int) round( 100 * $web / count( $rows ) ),
			'rating' => $nr ? round( $sum / $nr, 1 ) : null,
		);
	}
}

if ( ! function_exists( 'olzp_portfolio_items' ) ) {
	/**
	 * Trabajos de muestra de Ajustes → Diseño: «Nombre | https://web | nichos | imagen (opcional)».
	 * Primero los del mismo nicho del prospecto.
	 */
	function olzp_portfolio_items( $niche = '', $max = 3 ) {
		$shots = get_option( 'olzp_portfolio_shots', array() );
		$items = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) olzp_setting( 'portfolio' ) ) as $i => $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 2 || '' === $parts[0] || ! preg_match( '#^https?://#i', $parts[1] ) ) {
				continue;
			}
			$url   = esc_url_raw( $parts[1] );
			$img   = isset( $parts[3] ) && preg_match( '#^https?://#i', $parts[3] ) ? esc_url_raw( $parts[3] ) : ( isset( $shots[ $url ] ) ? $shots[ $url ] : '' );
			$tags  = isset( $parts[2] ) ? array_filter( array_map( 'trim', explode( ',', strtolower( $parts[2] ) ) ) ) : array();
			$items[] = array(
				'name'  => $parts[0],
				'url'   => $url,
				'tags'  => $tags,
				'img'   => $img,
				'match' => $niche && in_array( $niche, $tags, true ) ? 1 : 0,
				'order' => $i,
			);
		}
		usort(
			$items,
			function ( $a, $b ) {
				return $b['match'] - $a['match'] ?: ( (int) ! $b['img'] ) - ( (int) ! $a['img'] ) ?: $a['order'] - $b['order'];
			}
		);
		return array_slice( $items, 0, $max );
	}
}

if ( ! function_exists( 'olzp_portfolio_capture' ) ) {
	/**
	 * Toma con PageSpeed (vista de computador) la captura de los trabajos de muestra que no la tienen.
	 */
	function olzp_portfolio_capture( $limit = 2, $force = false ) {
		$shots = get_option( 'olzp_portfolio_shots', array() );
		$shots = is_array( $shots ) ? $shots : array();
		$fail  = get_option( 'olzp_portfolio_fail', array() );
		$fail  = is_array( $fail ) ? $fail : array();
		$urls  = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) olzp_setting( 'portfolio' ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( count( $parts ) < 2 || ! preg_match( '#^https?://#i', $parts[1] ) || ( isset( $parts[3] ) && '' !== $parts[3] ) ) {
				continue;
			}
			$u = esc_url_raw( $parts[1] );
			if ( ( $force || empty( $shots[ $u ] ) ) && ( $force || empty( $fail[ $u ] ) || $fail[ $u ] < time() - DAY_IN_SECONDS ) ) {
				$urls[ md5( $u ) ] = $u;
			}
			if ( count( $urls ) >= $limit ) {
				break;
			}
		}
		if ( ! $urls || get_transient( 'olzp_psi_paused' ) ) {
			return 0;
		}
		$req = array();
		foreach ( $urls as $k => $u ) {
			$req[ $k ] = olzp_psi_endpoint( $u, 'desktop' );
		}
		$n = 0;
		foreach ( olzp_http_multi( $req, 70 ) as $k => $r ) {
			$u   = $urls[ $k ];
			$psi = olzp_psi_from_response( $r );
			$img = ! is_wp_error( $psi ) && $psi['shot'] ? olzp_save_screenshot( $psi['shot'], 'muestra-' . substr( $k, 0, 10 ) ) : '';
			if ( $img ) {
				$shots[ $u ] = $img;
				unset( $fail[ $u ] );
				$n++;
			} else {
				$fail[ $u ] = time();
			}
		}
		update_option( 'olzp_portfolio_shots', $shots, false );
		update_option( 'olzp_portfolio_fail', $fail, false );
		return $n;
	}
}

if ( ! function_exists( 'olzp_note_value' ) ) {
	/**
	 * Lee un dato de las notas («horario: …») que trae el teléfono.
	 */
	function olzp_note_value( $notes, $key ) {
		return preg_match( '/^' . preg_quote( $key, '/' ) . ':\s*(.+)$/mi', (string) $notes, $m ) ? trim( $m[1] ) : '';
	}
}

if ( ! function_exists( 'olzp_sector_palette' ) ) {
	/**
	 * Colores para la maqueta «así se vería su web», según el sector del nicho.
	 */
	function olzp_sector_palette( $p ) {
		global $wpdb;
		$niche = ! empty( $p['campaign_id'] ) ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT niche FROM ' . olzp_table( 'campaigns' ) . ' WHERE id = %d', $p['campaign_id'] ) ) : '';
		$all   = olzp_niches();
		if ( ! isset( $all[ $niche ] ) && ! empty( $p['category'] ) ) {
			// Sin campaña: se deduce el rubro por la categoría de Google Maps («Restaurante» → Comida).
			$cat = strtolower( remove_accents( (string) $p['category'] ) );
			foreach ( $all as $k => $n ) {
				$lab = strtolower( remove_accents( (string) $n[1] ) );
				$key = strtolower( remove_accents( str_replace( '_', ' ', (string) $k ) ) );
				$hit = ( '' !== $lab && ( false !== strpos( $cat, $lab ) || false !== strpos( $lab, $cat ) ) ) || false !== strpos( $cat, rtrim( $key, 's' ) );
				foreach ( array_filter( array_map( 'trim', explode( ',', strtolower( remove_accents( (string) $n[2] ) ) ) ) ) as $kw ) {
					$hit = $hit || false !== strpos( $cat, $kw ) || false !== strpos( $kw, $cat );
				}
				if ( $hit ) {
					$niche = $k;
					break;
				}
			}
		}
		$sec   = isset( $all[ $niche ] ) ? $all[ $niche ][0] : '';
		$map   = array(
			'Salud'               => array( '#0E7C7B', '#E6F4F3' ),
			'Comida'              => array( '#C2410C', '#FFF1E6' ),
			'Belleza y bienestar' => array( '#9D174D', '#FCE7F3' ),
			'Servicios'           => array( '#1D4ED8', '#E8EEFF' ),
			'Profesionales'       => array( '#1F2937', '#F1F3F6' ),
			'Turismo y educación' => array( '#047857', '#E7F7EF' ),
			'Comercio'            => array( '#B45309', '#FEF3C7' ),
		);
		$pal   = isset( $map[ $sec ] ) ? $map[ $sec ] : array( '#2B59C3', '#E8EEFF' );
		$words = isset( $all[ $niche ] ) ? array_slice( array_map( 'trim', explode( ',', $all[ $niche ][2] ) ), 0, 3 ) : array();
		return array( 'main' => $pal[0], 'soft' => $pal[1], 'services' => $words, 'niche' => $niche );
	}
}

if ( ! function_exists( 'olzp_mock_domain' ) ) {
	function olzp_mock_domain( $name ) {
		$d = preg_replace( '/[^a-z0-9]/', '', strtolower( remove_accents( (string) $name ) ) );
		return ( $d ? substr( $d, 0, 24 ) : 'sunegocio' ) . '.com';
	}
}

/* ───────────── Página pública ───────────── */

add_action( 'template_redirect', 'olzp_audit_template', 1 );
if ( ! function_exists( 'olzp_audit_template' ) ) {
	function olzp_audit_template() {
		$slug = get_query_var( 'olzp_auditoria' );
		if ( ! $slug && isset( $_GET['olzp_auditoria'] ) ) {
			$slug = wp_unslash( $_GET['olzp_auditoria'] );
		}
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return;
		}
		global $wpdb;
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE audit_slug = %s', $slug ), ARRAY_A );
		if ( ! $p || 'baja' === $p['status'] ) {
			status_header( 404 );
			nocache_headers();
			wp_die( 'Este diagnóstico no está disponible.', 'Diagnóstico', array( 'response' => 404 ) );
		}
		status_header( 200 );
		nocache_headers();
		if ( function_exists( 'olzp_owner_cookie' ) ) {
			olzp_owner_cookie();
		}
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=UTF-8' );
		echo olzp_render_audit_page( $p ); // phpcs:ignore
		exit;
	}
}

if ( ! function_exists( 'olzp_audit_register_view' ) ) {
	/**
	 * Cuenta una visita real (se llama desde JS, así los escáneres de enlaces no cuentan).
	 */
	function olzp_audit_register_view( $slug, $key ) {
		global $wpdb;
		$slug = sanitize_title( (string) $slug );
		if ( ! hash_equals( olzp_hash( 'view' . $slug ), (string) $key ) ) {
			return false;
		}
		if ( function_exists( 'olzp_is_owner_visit' ) ? olzp_is_owner_visit() : ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) ) {
			return false; // Eres tú: no cuenta.
		}
		$t = olzp_table( 'prospects' );
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE audit_slug = %s", $slug ), ARRAY_A );
		if ( ! $p ) {
			return false;
		}
		$last = $p['audit_viewed_at'] ? strtotime( $p['audit_viewed_at'] ) : 0;
		if ( $last && strtotime( olzp_now() ) - $last < 10 * MINUTE_IN_SECONDS ) {
			return true;
		}
		$views = (int) $p['audit_views'] + 1;
		$wpdb->update( $t, array( 'audit_views' => $views, 'audit_viewed_at' => olzp_now() ), array( 'id' => $p['id'] ) );
		olzp_event( $p['id'], 'diagnostico', 1 === $views ? 'Abrió su diagnóstico' : 'Volvió a ver su diagnóstico (' . $views . '.ª vez)' );
		if ( $views >= 2 ) {
			olzp_hot_lead( (int) $p['id'], 'Vio su diagnóstico ' . $views . ' veces' );
		}
		if ( 1 === $views ) {
			olzp_notify(
				'view',
				'👀 Abrió su diagnóstico: ' . $p['name'],
				array(
					trim( $p['category'] . ' · ' . $p['city'], ' ·' ),
					$p['email'] ? 'Correo: ' . $p['email'] : '',
					$p['phone'] ? 'Teléfono: ' . $p['phone'] : '',
					'Buen momento para escribirle.',
				),
				$p['phone'] ? olzp_wa_link( $p['phone'], 'Hola, ' . $p['name'] . '. Le escribo de ' . olzp_brand( 'name' ) . ' ' . olzp_brand( 'about' ) . '.' ) : olzp_audit_url( $p )
			);
		}
		do_action( 'olzp_audit_viewed', (int) $p['id'], $views );
		return true;
	}
}

if ( ! function_exists( 'olzp_audit_contact' ) ) {
	/**
	 * Formulario «Escríbanos» del diagnóstico. Devuelve true o un texto de error para el visitante.
	 */
	function olzp_audit_contact( $slug, $key, $data ) {
		global $wpdb;
		$slug = sanitize_title( (string) $slug );
		if ( ! hash_equals( olzp_hash( 'contact' . $slug ), (string) $key ) ) {
			return 'El enlace no es válido. Recargue la página.';
		}
		if ( ! empty( $data['web'] ) ) {
			return true; // Campo trampa para robots: se ignora sin avisar.
		}
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
		$rate = 'olzp_ac_' . md5( $ip . $slug );
		if ( (int) get_transient( $rate ) >= 3 ) {
			return 'Ya recibimos su mensaje. Le escribimos pronto.';
		}
		$cut     = function ( $k, $max ) use ( $data ) {
			return isset( $data[ $k ] ) && is_scalar( $data[ $k ] ) ? substr( trim( wp_strip_all_tags( (string) $data[ $k ] ) ), 0, $max ) : '';
		};
		$name    = $cut( 'nombre', 100 );
		$company = $cut( 'empresa', 120 );
		$email   = $cut( 'correo', 120 );
		$tel     = $cut( 'telefono', 40 );
		$service = $cut( 'servicio', 60 );
		$msg     = $cut( 'mensaje', 1000 );
		$canal   = 'whatsapp' === $cut( 'canal', 20 ) ? 'whatsapp' : 'correo';
		$contact = $cut( 'contacto', 120 ); // formulario anterior
		if ( '' === $contact ) {
			$contact = is_email( $email ) ? $email : $tel;
		}
		$valid = '' !== $contact && ( is_email( $contact ) || strlen( preg_replace( '/\D/', '', $contact ) ) >= 7 );
		if ( ! $valid && 'whatsapp' !== $canal ) {
			return 'Déjenos su correo o su teléfono para responderle.';
		}
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . olzp_table( 'prospects' ) . ' WHERE audit_slug = %s', $slug ), ARRAY_A );
		if ( ! $p ) {
			return 'No encontramos este diagnóstico.';
		}
		set_transient( $rate, (int) get_transient( $rate ) + 1, HOUR_IN_SECONDS );
		$parts = array_filter( array( $name, $company && $company !== $p['name'] ? $company : '', $email, $tel, $contact !== $email && $contact !== $tel ? $contact : '', $service, $msg ? '«' . $msg . '»' : '' ) );
		$info  = ( 'whatsapp' === $canal ? 'Tocó WhatsApp en el diagnóstico' : 'Pidió que le escriban por correo' ) . ( $parts ? ': ' . implode( ' · ', $parts ) : '' );
		olzp_event( (int) $p['id'], 'formulario', $info );
		if ( function_exists( 'olzp_message_add' ) ) {
			$mlines = array_filter( array( $msg, $name ? 'Nombre: ' . $name : '', $company && $company !== $p['name'] ? 'Empresa: ' . $company : '', $contact ? 'Contacto: ' . $contact : '', $email && $email !== $contact ? 'Correo: ' . $email : '', $tel && $tel !== $contact ? 'Teléfono: ' . $tel : '', $service ? 'Servicio: ' . $service : '' ) );
			olzp_message_add( (int) $p['id'], 'in', 'form', 'whatsapp' === $canal ? 'Desde el diagnóstico: quiere hablar por WhatsApp' : 'Desde el diagnóstico: pide que le escribas', implode( "\n", $mlines ) );
		}
		if ( 'cliente' !== $p['status'] && ( $valid || $msg ) ) {
			olzp_stop_prospect( (int) $p['id'], 'respondio', $info );
		}
		olzp_log( 'Diagnóstico de ' . $p['name'] . ': ' . $info );
		if ( function_exists( 'olzp_phone_alert' ) ) {
			olzp_phone_alert( (int) $p['id'], ( 'whatsapp' === $canal ? '🟢 Te va a escribir por WhatsApp: ' : '📩 Te escribió desde el diagnóstico: ' ) . $p['name'], $msg ? '«' . $msg . '»' : $info, 'respondio' );
		}
		$phone  = $tel ? $tel : ( is_email( $contact ) ? $p['phone'] : $contact );
		$link   = $phone ? olzp_wa_link( $phone, 'Hola' . ( $name ? ' ' . $name : '' ) . ', le escribo de ' . olzp_brand( 'name' ) . ' por ' . $p['name'] . '.' ) : ( is_email( $contact ) ? 'mailto:' . $contact : olzp_audit_url( $p ) );
		$lines  = array( $name ? 'Nombre: ' . $name : '', $company ? 'Empresa: ' . $company : '', $email ? 'Correo: ' . $email : '', $tel ? 'Teléfono: ' . $tel : ( $contact && ! is_email( $contact ) ? 'Contacto: ' . $contact : '' ), $service ? 'Servicio: ' . $service : '', $msg ? 'Mensaje: ' . $msg : '', 'whatsapp' === $canal ? 'Eligió WhatsApp: revisa tu WhatsApp, te va a escribir.' : 'Pidió respuesta por correo.', 'Diagnóstico: ' . olzp_audit_url( $p ) );
		$title  = 'whatsapp' === $canal ? '🟢 Tocó WhatsApp en el diagnóstico: ' : '📩 Le escribieron desde el diagnóstico: ';
		$sent   = olzp_notify( 'test', $title . $p['name'], $lines, $link );
		$s      = olzp_get_settings();
		if ( ! is_email( $s['notify_email'] ) ) {
			// Sin correo de avisos configurado: igual te llega al correo del administrador.
			$to = is_email( $s['reply_to'] ) ? $s['reply_to'] : get_option( 'admin_email' );
			wp_mail( $to, '[' . olzp_brand( 'product' ) . '] ' . $title . $p['name'], implode( "\n", array_filter( $lines ) ) . "\n\n" . $link );
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_audit_color' ) ) {
	function olzp_audit_color( $score ) {
		if ( null === $score ) {
			return 'rgba(232,236,239,.4)';
		}
		return $score >= 90 ? '#3FD48F' : ( $score >= 50 ? '#F6C200' : '#E84040' );
	}
}

if ( ! function_exists( 'olzp_render_audit_page' ) ) {
	function olzp_render_audit_page( $p ) {
		$s       = olzp_get_settings();
		$issues  = olzp_decode_issues( $p['issues'] );
		$audit   = olzp_decode_issues( $p['audit'] );
		$cat     = olzp_issue_catalog();
		$type    = olzp_message_type( $issues );
		$health  = max( 5, 100 - (int) $p['score'] );
		$slug    = olzp_audit_slug( $p );
		$e       = function ( $t ) {
			return htmlspecialchars( (string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};
		$vars    = array( 'nombre' => $p['name'] );
		$cta_wa  = $s['cta_whatsapp'] ? olzp_wa_link( $s['cta_whatsapp'], olzp_render_template( $s['cta_text'], $vars ) ) : '';
		$cta_em  = is_email( $s['reply_to'] ) ? $s['reply_to'] : ( is_email( $s['from_email'] ) ? $s['from_email'] : '' );
		$beacon  = add_query_arg(
			array(
				'olzp_audit_view' => $slug,
				'k'               => olzp_hash( 'view' . $slug ),
			),
			home_url( '/' )
		);
		$contact_url = add_query_arg(
			array(
				'olzp_audit_contact' => $slug,
				'k'                  => olzp_hash( 'contact' . $slug ),
			),
			home_url( '/' )
		);
		$wa_num    = preg_replace( '/\D/', '', (string) $s['cta_whatsapp'] );
		$place   = trim( $p['category'] . ' · ' . $p['city'], ' ·' );
		$rating  = isset( $p['rating'] ) && (float) $p['rating'] > 0 ? (float) $p['rating'] : 0;
		$bench   = olzp_audit_benchmark( $p );
		$pal     = olzp_sector_palette( $p );
		$fixes   = olzp_issue_fixes();
		$checks  = olzp_audit_checks( $p );
		$chk_n   = count( array_filter( $checks, function ( $c ) { return 'info' !== $c[1]; } ) );
		$ok_n    = count( array_filter( $checks, function ( $c ) { return 'ok' === $c[1]; } ) );
		$cj      = json_decode( (string) ( isset( $p['checks'] ) ? $p['checks'] : '' ), true );
		$site_name = is_array( $cj ) && ! empty( $cj['site_name'] ) ? $cj['site_name'] : '';
		$works   = olzp_portfolio_items( $pal['niche'], 3 );
		$hours   = olzp_note_value( isset( $p['notes'] ) ? $p['notes'] : '', 'horario' );
		$address = trim( (string) ( isset( $p['address'] ) ? $p['address'] : '' ) );
		$circ    = 2 * M_PI * 52;
		$dash    = round( $circ * $health / 100, 1 );
		$hcolor  = $health >= 70 ? '#3FD48F' : ( $health >= 40 ? '#F6C200' : '#E84040' );
		$verdict = $health >= 70 ? 'Bien, con detalles por mejorar' : ( $health >= 40 ? 'Necesita mejoras importantes' : 'Está perdiendo clientes' );
		$date    = isset( $audit['date'] ) ? $audit['date'] : ( $p['scanned_at'] ? $p['scanned_at'] : olzp_now() );
		$date    = date_i18n( 'j \d\e F \d\e Y', strtotime( $date ) );

		usort(
			$issues,
			function ( $a, $b ) use ( $cat ) {
				$wa = isset( $cat[ $a['code'] ] ) ? $cat[ $a['code'] ][1] : 0;
				$wb = isset( $cat[ $b['code'] ] ) ? $cat[ $b['code'] ][1] : 0;
				return $wb - $wa;
			}
		);

		ob_start();
		?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Diagnóstico web · <?php echo $e( $p['name'] ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@500;700;800&display=swap" rel="stylesheet">
<style>
:root{--bg:#0A0B0F;--card:#11131A;--card2:#15171F;--line:rgba(255,255,255,.08);--ink:#E8ECEF;--muted:rgba(232,236,239,.6);--muted2:rgba(232,236,239,.32);--yellow:#F6C200;--cyan:#00D4D4;--mono:'JetBrains Mono',Consolas,'Courier New',monospace;--sans:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 var(--sans);-webkit-font-smoothing:antialiased}
body::before{content:'';position:fixed;inset:0;pointer-events:none;background-image:linear-gradient(rgba(255,255,255,.025) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.025) 1px,transparent 1px);background-size:56px 56px;-webkit-mask-image:radial-gradient(ellipse 90% 60% at 50% 0%,#000 0%,transparent 75%);mask-image:radial-gradient(ellipse 90% 60% at 50% 0%,#000 0%,transparent 75%)}
.strip{height:4px;background:linear-gradient(90deg,#F6C200 0%,#F07820 30%,#E84040 55%,#2B59C3 78%,#00D4D4 100%)}
.wrap{position:relative;max-width:760px;margin:0 auto;padding:0 16px 40px}
.hero{position:relative;padding:22px 16px 64px}.hero .wrap{padding-bottom:0}
.top{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:26px}
.logo{display:inline-flex;align-items:center;gap:9px;font-family:var(--mono);font-weight:800;font-size:17px;letter-spacing:-.02em;color:#fff;text-decoration:none}
.dots{display:inline-flex;gap:1px}.dots i{width:7px;height:7px;border-radius:2px;display:block}
.dots i:nth-child(1){background:#F6C200}.dots i:nth-child(2){background:#F07820}.dots i:nth-child(3){background:#E84040}.dots i:nth-child(4){background:#2B59C3}.dots i:nth-child(5){background:#00D4D4}
.logo em{font-style:normal;color:var(--muted2)}.logo em::before{content:'.';color:var(--cyan)}
.badge{font-family:var(--mono);font-size:11px;color:var(--muted);border:1px solid var(--line);border-radius:99px;padding:4px 10px;white-space:nowrap}
.eyebrow{font-family:var(--mono);font-size:12px;color:var(--cyan)}.eyebrow::before{content:'// ';color:var(--muted2)}
h1{font-family:var(--mono);font-size:30px;line-height:1.15;letter-spacing:-.02em;margin:8px 0 6px}.sub{color:var(--muted);margin:0}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:22px;margin-top:16px}
.score{display:flex;gap:22px;align-items:center;margin-top:-44px}
.score svg{flex:none}.score h2{font-family:var(--mono);margin:0 0 4px;font-size:19px;letter-spacing:-.01em}.score p{margin:0;color:var(--muted)}
h3{font-family:var(--mono);margin:0 0 14px;font-size:17px;letter-spacing:-.01em}
.grid4{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
.mini{text-align:center;background:var(--card2);border:1px solid var(--line);border-radius:10px;padding:14px 6px}
.mini b{display:block;font-family:var(--mono);font-size:26px}.mini span{font-size:12px;color:var(--muted)}
.metrics{margin:14px 0 0;padding:0;list-style:none;font-size:14px}.metrics li{display:flex;justify-content:space-between;padding:7px 0;border-top:1px solid var(--line);color:var(--muted)}.metrics b{color:var(--ink);font-family:var(--mono)}
.issue{display:flex;gap:12px;padding:14px 0;border-top:1px solid var(--line)}.issue:first-of-type{border-top:0;padding-top:0}
.dot{flex:none;width:10px;height:10px;border-radius:50%;margin-top:8px;box-shadow:0 0 0 4px rgba(255,255,255,.04)}
.issue strong{display:block;font-weight:600}.issue p{margin:3px 0 0;color:var(--muted);font-size:14px}
.phone{width:240px;margin:6px auto 0;border:10px solid #1B1E27;border-radius:32px;overflow:hidden;background:#fff;box-shadow:0 24px 60px rgba(0,0,0,.5),0 0 0 1px var(--line)}
.phone img{display:block;width:100%;height:auto}
.mock-h{background:#0A0B0F;color:#fff;padding:26px 14px 18px;text-align:center;border-bottom:3px solid var(--yellow)}
.mock-h b{display:block;font-family:var(--mono);font-size:16px;line-height:1.25}.mock-h small{color:var(--muted)}
.mock-b{padding:14px;background:#fff}.mock-btn{display:block;text-align:center;border-radius:8px;padding:9px;font-size:13px;font-weight:600;margin-bottom:8px;background:#F1F3F6;color:#0A0B0F}
.mock-btn.wa{background:#25D366;color:#fff}.mock-line{height:8px;border-radius:4px;background:#E6E9EE;margin:10px 0}
.who{display:flex;gap:14px;align-items:center}
.who img,.who .ini{width:58px;height:58px;border-radius:50%;object-fit:cover;border:2px solid var(--yellow);flex:none}
.who .ini{display:flex;align-items:center;justify-content:center;background:#0A0B0F;color:var(--yellow);font-family:var(--mono);font-weight:800;font-size:22px}
.who b{display:block;font-size:16px}.who span{display:block;color:var(--muted);font-size:14px}
.wa-num{display:inline-block;margin-top:6px;color:#25D366;font-weight:600;font-size:14px;text-decoration:none}.wa-num i{display:inline-block;width:8px;height:8px;border-radius:50%;background:#25D366;margin-right:7px}
.nets{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}.nets a{font-family:var(--mono);font-size:12px;color:var(--cyan);text-decoration:none;border:1px solid var(--line);border-radius:6px;padding:5px 10px}
.clients{margin-top:14px;padding-top:14px;border-top:1px solid var(--line);font-size:14px;color:var(--ink)}.clients small{display:block;font-family:var(--mono);font-size:11px;color:var(--cyan);margin-bottom:4px}
.cta{text-align:center;border-color:rgba(246,194,0,.35);background:linear-gradient(180deg,#15171F,#11131A)}.cta p{color:var(--muted)}
.btn{display:inline-block;margin:6px;padding:14px 24px;border-radius:8px;font-family:var(--mono);font-weight:700;font-size:15px;text-decoration:none}
.btn-wa{background:var(--yellow);color:#07080C}.btn-wa::before{content:'$ ';opacity:.5}
.btn-mail{background:transparent;color:var(--ink);border:1px solid rgba(255,255,255,.2)}
.cform{max-width:460px;margin:10px auto 0;text-align:left}.cform .or{text-align:center;margin:0 0 14px}
.cgrid{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}.cform label{display:block;margin:0 0 14px}.cform label span,.cform .lbl{display:block;font-family:var(--mono);font-size:13px;font-weight:700;color:var(--muted);margin-bottom:7px}
.cform label span::before,.cform .lbl::before{content:'> ';opacity:.6}
.cform input,.cform textarea,.cform select{margin:0 0 10px;display:block;width:100%;box-sizing:border-box;padding:12px 14px;border-radius:8px;border:1px solid rgba(255,255,255,.12);background:#0A0B0F;color:var(--ink);font:inherit;font-size:15px}
.cform select{font-family:var(--mono)}.cform textarea::placeholder,.cform input::placeholder{color:#6B7385}
.cform input:focus,.cform textarea:focus,.cform select:focus{outline:2px solid var(--yellow);border-color:transparent}
.canal{display:grid;grid-template-columns:1fr 1fr;gap:12px}.canal button{display:flex;flex-direction:column;align-items:center;gap:4px;padding:18px 10px;border-radius:10px;border:1px solid rgba(255,255,255,.14);background:#11131A;color:var(--ink);cursor:pointer;font:inherit}
.canal button:hover{border-color:var(--yellow)}.canal button[data-canal=whatsapp]{border-color:rgba(37,211,102,.55)}.canal button[data-canal=whatsapp] svg{color:#25D366}.canal b{font-family:var(--mono);font-size:15px}.canal small{font-family:var(--mono);font-size:11px;color:var(--muted)}
.canal button:only-child{grid-column:1/-1}.cform .hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}.cmsg{min-height:1em;font-size:14px;text-align:center;margin:12px 0 0}.cmsg.err{color:#FF8A8A}.cmsg.ok{color:#3FD48F;font-weight:600}
@media (max-width:620px){.cgrid{grid-template-columns:1fr}}
.wa-float{position:fixed;right:18px;bottom:18px;width:56px;height:56px;border-radius:50%;background:#25D366;display:flex;align-items:center;justify-content:center;box-shadow:0 8px 24px rgba(0,0,0,.4);z-index:9}
.foot{text-align:center;color:var(--muted2);font-size:13px;margin-top:26px}.foot a{color:var(--muted)}
.note{font-size:13px;color:var(--muted);margin-top:12px}
.rep{display:flex;gap:18px;align-items:flex-start}.rep-box{flex:none;text-align:center;background:var(--card2);border:1px solid var(--line);border-radius:12px;padding:14px 18px;min-width:130px}
.rep-box b{display:block;font-family:var(--mono);font-size:34px;line-height:1}.rep-box small{display:block;color:var(--muted);font-size:12px;margin-top:6px}
.stars{display:inline-block;font-size:16px;letter-spacing:2px;background:linear-gradient(90deg,#F6C200 calc(var(--r)/5*100%),#3A3F4D 0);-webkit-background-clip:text;background-clip:text;color:transparent;margin-top:6px}
.rep-txt p{margin:0 0 10px;color:var(--muted)}.rep-txt strong{color:var(--ink)}
.bench{background:var(--card2);border:1px solid var(--line);border-radius:10px;padding:12px 14px;margin-top:6px}.bench p{margin:0 0 8px}.bench b{color:var(--ink)}
.bar{height:8px;border-radius:4px;background:#232734;overflow:hidden}.bar span{display:block;height:100%;background:linear-gradient(90deg,#F6C200,#00D4D4)}
.fix{color:var(--cyan)!important;margin-top:6px!important}.fix::before{content:'→ ';opacity:.7}
.checks{list-style:none;margin:0;padding:0;font-size:14px}.checks li{display:grid;grid-template-columns:18px 1fr auto;gap:10px;align-items:start;padding:9px 0;border-top:1px solid var(--line)}
.checks li:first-child{border-top:0}.checks i{width:10px;height:10px;border-radius:50%;margin-top:6px;background:#5B6474}.checks .ok i{background:#3FD48F}.checks .bad i{background:#E84040}.checks .warn i{background:#F6C200}
.checks b{font-weight:500;color:var(--muted);text-align:right;max-width:300px;font-size:13px}
.laptop{background:#1B1E27;border-radius:10px;padding:0 0 8px;box-shadow:0 20px 50px rgba(0,0,0,.45),0 0 0 1px var(--line);overflow:hidden}
.laptop img{display:block;width:100%;height:auto;max-height:420px;object-fit:cover;object-position:top}
.bar3{display:flex;align-items:center;gap:5px;padding:8px 10px}.bar3 i{width:8px;height:8px;border-radius:50%;background:#3A3F4D}.bar3 span{margin-left:8px;font-family:var(--mono);font-size:11px;color:var(--muted);background:#11131A;border-radius:5px;padding:2px 10px}
.shots{position:relative;padding-bottom:10px}.shots .phone.over{position:absolute;right:-6px;bottom:-14px;width:150px;border-width:7px;border-radius:22px}
.mock{position:relative;padding-bottom:20px}.mock .site{background:#fff;color:#111;margin:0 8px;border-radius:4px;overflow:hidden;font-size:12px}
.mock .nav{display:flex;justify-content:space-between;align-items:center;padding:10px 14px;border-bottom:1px solid #eee}.mock .nav b{font-family:var(--mono);color:var(--m)}.mock .nav span{color:#888;font-size:11px}
.heroM{display:grid;grid-template-columns:1.3fr 1fr;gap:12px;padding:18px 14px;background:var(--s)}.heroM small{color:var(--m);font-weight:600;text-transform:uppercase;font-size:10px;letter-spacing:.06em}
.heroM strong{display:block;font-family:var(--mono);font-size:19px;line-height:1.15;margin:4px 0}.heroM em{font-style:normal;color:#555;font-size:11px}
.heroM .btns{margin-top:10px;display:flex;gap:6px;flex-wrap:wrap}.heroM .btns span{padding:6px 10px;border-radius:6px;background:#fff;border:1px solid #ddd;font-weight:600;font-size:11px}.heroM .btns .wa{background:#25D366;border-color:#25D366;color:#fff}
.heroM .ph{border-radius:8px;background:linear-gradient(135deg,var(--m),#fff 160%);min-height:90px;opacity:.85}
.srv{display:flex;gap:6px;flex-wrap:wrap;padding:12px 14px}.srv span,.chip{display:inline-block;background:var(--s);color:var(--m);border-radius:99px;padding:4px 10px;font-weight:600;font-size:11px}
.info{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;padding:0 14px 14px}.info div{background:#F6F7F9;border-radius:6px;padding:8px;font-size:11px;color:#333}.info small{display:block;color:#888;font-size:10px}
.mockphone{position:absolute;right:-6px;bottom:0;width:150px;border-width:7px;border-radius:22px}.mockphone .mh{background:var(--m);color:#fff;padding:16px 10px 12px;text-align:center}.mockphone .mh b{display:block;font-family:var(--mono);font-size:12px;line-height:1.2}.mockphone .mh small{font-size:10px;opacity:.85}
.mockphone .mb{padding:10px;background:#fff}.mockphone .mock-btn{font-size:10px;padding:6px;margin-bottom:6px}.mockphone .chip{margin:0 4px 6px 0;font-size:9px}
.gains{margin:14px 0 0;padding-left:18px;color:var(--muted);font-size:14px}.gains li{margin:4px 0}
.works{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.work{text-decoration:none;color:var(--ink)}.work b{display:block;margin-top:8px;font-size:14px}.work span{font-family:var(--mono);font-size:11px;color:var(--cyan)}
.laptop.sm img{max-height:150px}.noimg{height:120px;display:flex;align-items:center;justify-content:center;font-family:var(--mono);color:var(--muted);margin:0 6px;background:#11131A;border-radius:4px;font-size:12px;text-align:center;padding:6px}
.steps{list-style:none;counter-reset:st;margin:0;padding:0}.steps li{counter-increment:st;position:relative;padding:0 0 14px 44px}.steps li::before{content:counter(st);position:absolute;left:0;top:0;width:30px;height:30px;border-radius:8px;background:#0A0B0F;border:1px solid var(--yellow);color:var(--yellow);font-family:var(--mono);font-weight:800;display:flex;align-items:center;justify-content:center}
.steps b{display:block}.steps span{color:var(--muted);font-size:14px}
@media (max-width:620px){.rep{flex-direction:column}.rep-box{width:100%}.works{grid-template-columns:1fr}.heroM{grid-template-columns:1fr}.heroM .ph{display:none}.info{grid-template-columns:1fr}.mockphone,.shots .phone.over{position:relative;right:auto;bottom:auto;margin:16px auto 0;width:200px}.checks li{grid-template-columns:18px 1fr}.checks b{grid-column:2;text-align:left;max-width:none}}
@media (max-width:520px){.grid4{grid-template-columns:repeat(2,1fr)}.score{flex-direction:column;text-align:center}h1{font-size:25px}.badge{display:none}}
.book{display:block;text-align:center;margin-top:14px;padding:13px;border-radius:10px;border:1px solid rgba(255,255,255,.16);color:var(--ink,#E8ECEF);text-decoration:none;font-weight:600}.book:hover{border-color:#F6C200}
</style>
</head>
<body>
<div class="strip"></div>
<header class="hero"><div class="wrap">
	<div class="top">
		<a class="logo" href="<?php echo $e( $s['site_url'] ); ?>" target="_blank" rel="noopener"><span class="dots"><i></i><i></i><i></i><i></i><i></i></span><span>olz<em>media</em></span></a>
		<span class="badge">Diagnóstico gratuito</span>
	</div>
	<div class="eyebrow">diagnóstico web</div>
	<h1><?php echo $e( $p['name'] ); ?></h1>
	<p class="sub"><?php echo $e( $place ); ?><?php echo $place ? ' · ' : ''; ?><?php echo $e( $date ); ?></p>
</div></header>
<main class="wrap">
	<section class="card score">
		<svg width="128" height="128" viewBox="0 0 128 128" role="img" aria-label="Salud digital <?php echo (int) $health; ?> de 100">
			<circle cx="64" cy="64" r="52" fill="none" stroke="#1E2230" stroke-width="12"/>
			<circle cx="64" cy="64" r="52" fill="none" stroke="<?php echo $e( $hcolor ); ?>" stroke-width="12" stroke-linecap="round" stroke-dasharray="<?php echo $e( $dash . ' ' . round( $circ, 1 ) ); ?>" transform="rotate(-90 64 64)"/>
			<text x="64" y="72" text-anchor="middle" font-size="30" font-weight="800" font-family="JetBrains Mono,Consolas,monospace" fill="#E8ECEF"><?php echo (int) $health; ?></text>
		</svg>
		<div>
			<h2>Salud digital: <?php echo $e( $verdict ); ?></h2>
			<p><?php echo count( $issues ); ?> <?php echo 1 === count( $issues ) ? 'punto encontrado' : 'puntos encontrados'; ?> que hoy le pueden estar costando clientes.</p>
		</div>
	</section>

	<?php if ( $rating || $bench ) : ?>
	<section class="card">
		<h3>Su negocio en Google</h3>
		<div class="rep">
			<?php if ( $rating ) : ?>
			<div class="rep-box">
				<b><?php echo $e( number_format( $rating, 1, ',', '' ) ); ?></b>
				<span class="stars" style="--r:<?php echo $e( $rating ); ?>">★★★★★</span>
				<small><?php echo (int) $p['reviews']; ?> reseñas en Google Maps</small>
			</div>
			<?php endif; ?>
			<div class="rep-txt">
				<?php if ( $rating >= 4.3 && 'sin_web' === $type ) : ?>
					<p><strong>Sus clientes lo recomiendan.</strong> Pero quien lo busca en Google no encuentra una web con sus servicios, horarios y un botón para escribirle. Ese cliente termina en el primero que sí la tiene.</p>
				<?php elseif ( $rating >= 4.3 ) : ?>
					<p><strong>Tiene muy buena reputación.</strong> Su web debería estar a la altura: hoy tiene <?php echo count( $issues ); ?> punto(s) que le pueden estar costando esas visitas.</p>
				<?php elseif ( $rating ) : ?>
					<p>Su calificación se puede mejorar. Una web clara, con fotos reales y forma fácil de contacto, ayuda a que los nuevos clientes confíen antes de llegar.</p>
				<?php endif; ?>
				<?php if ( $bench ) : ?>
					<div class="bench">
						<p>De <b><?php echo (int) $bench['total']; ?></b> <?php echo $e( $bench['label'] ); ?> que revisamos en <?php echo $e( $bench['city'] ); ?>, <b><?php echo (int) $bench['web']; ?> (<?php echo (int) $bench['pct']; ?>%)</b> ya tienen web propia.</p>
						<div class="bar"><span style="width:<?php echo (int) $bench['pct']; ?>%"></span></div>
						<?php if ( $bench['rating'] && $rating ) : ?>
							<p class="note">Calificación promedio en su ciudad: <?php echo $e( number_format( $bench['rating'], 1, ',', '' ) ); ?> ★ · la suya: <?php echo $e( number_format( $rating, 1, ',', '' ) ); ?> ★</p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( 'sin_web' === $type ) : ?>
	<section class="card">
		<h3>Así podría verse su web</h3>
		<p class="sub" style="margin-bottom:16px">Una idea con los datos que ya tiene en Google. La versión final lleva sus fotos, colores y textos.</p>
		<div class="mock" style="--m:<?php echo $e( $pal['main'] ); ?>;--s:<?php echo $e( $pal['soft'] ); ?>">
			<div class="laptop">
				<div class="bar3"><i></i><i></i><i></i><span><?php echo $e( olzp_mock_domain( $p['name'] ) ); ?></span></div>
				<div class="site">
					<div class="nav"><b><?php echo $e( $p['name'] ); ?></b><span>Inicio · Servicios · Opiniones · Contacto</span></div>
					<div class="heroM">
						<div>
							<small><?php echo $e( trim( $p['category'] . ' en ' . $p['city'], ' en' ) ); ?></small>
							<strong><?php echo $e( $p['name'] ); ?></strong>
							<?php if ( $rating ) : ?><em>★ <?php echo $e( number_format( $rating, 1, ',', '' ) ); ?> · <?php echo (int) $p['reviews']; ?> opiniones en Google</em><?php endif; ?>
							<div class="btns"><span class="wa">Escríbanos por WhatsApp</span><span>Cómo llegar</span></div>
						</div>
						<div class="ph"></div>
					</div>
					<?php if ( $pal['services'] ) : ?>
					<div class="srv"><?php foreach ( $pal['services'] as $sv ) : ?><span><?php echo $e( ucfirst( $sv ) ); ?></span><?php endforeach; ?></div>
					<?php endif; ?>
					<div class="info">
						<?php if ( $address ) : ?><div><small>Dirección</small><?php echo $e( $address ); ?></div><?php endif; ?>
						<?php if ( $hours ) : ?><div><small>Horario</small><?php echo $e( $hours ); ?></div><?php endif; ?>
						<?php if ( $p['phone'] ) : ?><div><small>Teléfono</small><?php echo $e( $p['phone'] ); ?></div><?php endif; ?>
					</div>
				</div>
			</div>
			<div class="phone mockphone">
				<div class="mh"><b><?php echo $e( $p['name'] ); ?></b><?php if ( $rating ) : ?><small>★ <?php echo $e( number_format( $rating, 1, ',', '' ) ); ?> (<?php echo (int) $p['reviews']; ?>)</small><?php endif; ?></div>
				<div class="mb"><span class="mock-btn wa">WhatsApp</span><span class="mock-btn">Llamar</span><span class="mock-btn">Cómo llegar</span><?php foreach ( array_slice( $pal['services'], 0, 2 ) as $sv ) : ?><span class="chip"><?php echo $e( ucfirst( $sv ) ); ?></span><?php endforeach; ?><div class="mock-line"></div><div class="mock-line" style="width:70%"></div></div>
			</div>
		</div>
		<ul class="gains">
			<li>Aparece en Google con su nombre, servicios y horario.</li>
			<li>Un toque para escribirle por WhatsApp o llamarlo.</li>
			<li>Rápida en el celular, con su dominio y correo profesional.</li>
		</ul>
	</section>
	<?php elseif ( ! empty( $audit['shot_url'] ) || ! empty( $audit['shot_pc_url'] ) || isset( $audit['perf'] ) ) : ?>
	<section class="card">
		<h3>Así se ve hoy su web</h3>
		<?php if ( ! empty( $audit['shot_url'] ) || ! empty( $audit['shot_pc_url'] ) ) : ?>
		<div class="shots">
			<?php if ( ! empty( $audit['shot_pc_url'] ) ) : ?>
				<div class="laptop"><div class="bar3"><i></i><i></i><i></i><span><?php echo $e( $p['domain'] ); ?></span></div><img src="<?php echo $e( $audit['shot_pc_url'] ); ?>" alt="Captura de <?php echo $e( $p['domain'] ); ?> en computador" loading="lazy"></div>
			<?php endif; ?>
			<?php if ( ! empty( $audit['shot_url'] ) ) : ?>
				<div class="phone<?php echo ! empty( $audit['shot_pc_url'] ) ? ' over' : ''; ?>"><img src="<?php echo $e( $audit['shot_url'] ); ?>" alt="Captura de <?php echo $e( $p['domain'] ); ?> en celular" loading="lazy"></div>
			<?php endif; ?>
		</div>
		<?php endif; ?>
		<?php if ( isset( $audit['perf'] ) ) : ?>
		<div class="grid4" style="margin-top:18px">
			<?php
			$minis = array(
				'perf' => 'Velocidad en celular',
				'seo'  => 'Posicionamiento',
				'a11y' => 'Accesibilidad',
				'bp'   => 'Buenas prácticas',
			);
			foreach ( $minis as $k => $l ) :
				$v = isset( $audit[ $k ] ) ? $audit[ $k ] : null;
				?>
				<div class="mini"><b style="color:<?php echo $e( olzp_audit_color( $v ) ); ?>"><?php echo null === $v ? '—' : (int) $v; ?></b><span><?php echo $e( $l ); ?></span></div>
			<?php endforeach; ?>
		</div>
		<?php if ( isset( $audit['perf_pc'] ) && null !== $audit['perf_pc'] ) : ?>
			<p class="note">Velocidad en computador: <b style="color:<?php echo $e( olzp_audit_color( $audit['perf_pc'] ) ); ?>"><?php echo (int) $audit['perf_pc']; ?>/100</b>. La mayoría de sus clientes lo busca desde el celular.</p>
		<?php endif; ?>
		<?php if ( ! empty( $audit['metrics'] ) ) : ?>
		<ul class="metrics">
			<?php foreach ( (array) $audit['metrics'] as $l => $v ) : ?><li><span><?php echo $e( $l ); ?></span><b><?php echo $e( $v ); ?></b></li><?php endforeach; ?>
		</ul>
		<?php endif; ?>
		<p class="note">Datos de Google PageSpeed Insights. Notas de 0 a 100: verde es bueno, rojo es urgente.</p>
		<?php endif; ?>
	</section>
	<?php endif; ?>
	<?php if ( 'sin_web' !== $type ) : ?>
	<section class="card">
		<h3>Así se vería renovada</h3>
		<p class="sub" style="margin-bottom:16px">Una idea con sus datos de Google y los colores de su rubro. La versión final lleva sus fotos y textos.</p>
		<div class="mock" style="--m:<?php echo $e( $pal['main'] ); ?>;--s:<?php echo $e( $pal['soft'] ); ?>">
			<div class="laptop">
				<div class="bar3"><i></i><i></i><i></i><span><?php echo $e( olzp_mock_domain( $p['name'] ) ); ?></span></div>
				<div class="site">
					<div class="nav"><b><?php echo $e( $p['name'] ); ?></b><span>Inicio · Servicios · Opiniones · Contacto</span></div>
					<div class="heroM">
						<div>
							<small><?php echo $e( trim( $p['category'] . ' en ' . $p['city'], ' en' ) ); ?></small>
							<strong><?php echo $e( $p['name'] ); ?></strong>
							<?php if ( $rating ) : ?><em>★ <?php echo $e( number_format( $rating, 1, ',', '' ) ); ?> · <?php echo (int) $p['reviews']; ?> opiniones en Google</em><?php endif; ?>
							<div class="btns"><span class="wa">Escríbanos por WhatsApp</span><span>Cómo llegar</span></div>
						</div>
						<div class="ph"></div>
					</div>
					<?php if ( $pal['services'] ) : ?>
					<div class="srv"><?php foreach ( $pal['services'] as $sv ) : ?><span><?php echo $e( ucfirst( $sv ) ); ?></span><?php endforeach; ?></div>
					<?php endif; ?>
					<div class="info">
						<?php if ( $address ) : ?><div><small>Dirección</small><?php echo $e( $address ); ?></div><?php endif; ?>
						<?php if ( $hours ) : ?><div><small>Horario</small><?php echo $e( $hours ); ?></div><?php endif; ?>
						<?php if ( $p['phone'] ) : ?><div><small>Teléfono</small><?php echo $e( $p['phone'] ); ?></div><?php endif; ?>
					</div>
				</div>
			</div>
			<div class="phone mockphone">
				<div class="mh"><b><?php echo $e( $p['name'] ); ?></b><?php if ( $rating ) : ?><small>★ <?php echo $e( number_format( $rating, 1, ',', '' ) ); ?> (<?php echo (int) $p['reviews']; ?>)</small><?php endif; ?></div>
				<div class="mb"><span class="mock-btn wa">WhatsApp</span><span class="mock-btn">Llamar</span><span class="mock-btn">Cómo llegar</span><?php foreach ( array_slice( $pal['services'], 0, 2 ) as $sv ) : ?><span class="chip"><?php echo $e( ucfirst( $sv ) ); ?></span><?php endforeach; ?><div class="mock-line"></div><div class="mock-line" style="width:70%"></div></div>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<?php if ( $issues ) : ?>
	<section class="card">
		<h3>Lo que encontramos y cómo lo resolvemos</h3>
		<?php
		foreach ( $issues as $i ) :
			$info = isset( $cat[ $i['code'] ] ) ? $cat[ $i['code'] ] : array( $i['code'], 0, false, $i['code'], '' );
			$col  = $info[2] ? '#E84040' : ( $info[1] >= 20 ? '#F6C200' : '#5B6474' );
			?>
			<div class="issue"><span class="dot" style="background:<?php echo $e( $col ); ?>"></span><div><strong><?php echo $e( olzp_issue_text( $i ) ); ?></strong><p><?php echo $e( $info[4] ); ?></p><?php if ( isset( $fixes[ $i['code'] ] ) ) : ?><p class="fix"><?php echo $e( $fixes[ $i['code'] ] ); ?></p><?php endif; ?></div></div>
		<?php endforeach; ?>
	</section>
	<?php endif; ?>

	<?php if ( $checks ) : ?>
	<section class="card">
		<h3>Revisión técnica, punto por punto</h3>
		<p class="sub" style="margin-bottom:12px"><?php echo (int) $ok_n; ?> de <?php echo (int) $chk_n; ?> en orden<?php echo $site_name && $site_name !== $p['name'] ? ' · web de ' . $e( $site_name ) : ''; ?></p>
		<ul class="checks">
			<?php foreach ( $checks as $ck ) : ?>
				<li class="<?php echo $e( $ck[1] ); ?>"><i></i><span><?php echo $e( $ck[0] ); ?></span><b><?php echo $e( $ck[2] ); ?></b></li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php endif; ?>

	<?php if ( $works ) : ?>
	<section class="card">
		<h3>Trabajos recientes de <?php echo $e( $s['brand_name'] ); ?></h3>
		<div class="works">
			<?php foreach ( $works as $w ) : ?>
				<a class="work" href="<?php echo $e( $w['url'] ); ?>" target="_blank" rel="noopener">
					<div class="laptop sm"><div class="bar3"><i></i><i></i><i></i></div><?php if ( $w['img'] ) : ?><img src="<?php echo $e( $w['img'] ); ?>" alt="<?php echo $e( $w['name'] ); ?>" loading="lazy"><?php else : ?><div class="noimg"><?php echo $e( $w['name'] ); ?></div><?php endif; ?></div>
					<b><?php echo $e( $w['name'] ); ?></b><span><?php echo $e( olzp_normalize_domain( $w['url'] ) ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
	</section>
	<?php endif; ?>

	<section class="card">
		<h3>Cómo trabajamos</h3>
		<ol class="steps">
			<li><b>Conversación de 15 minutos</b><span>Por WhatsApp o llamada. Entendemos su negocio y lo que necesita.</span></li>
			<li><b>Propuesta clara en 48 horas</b><span>Qué hacemos, en cuánto tiempo y cuánto cuesta. Sin letra pequeña.</span></li>
			<li><b>Lo dejamos funcionando</b><span>Usted revisa y aprueba. Le enseñamos a usarlo y quedamos de soporte.</span></li>
		</ol>
	</section>

	<?php if ( ! empty( $s['sig_name'] ) ) : ?>
	<section class="card">
		<h3>Quién preparó este diagnóstico</h3>
		<div class="who">
			<?php if ( ! empty( $s['sig_photo'] ) ) : ?><img src="<?php echo $e( $s['sig_photo'] ); ?>" alt="<?php echo $e( $s['sig_name'] ); ?>"><?php else : ?><span class="ini"><?php echo $e( function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $s['sig_name'], 0, 1 ) ) : strtoupper( substr( $s['sig_name'], 0, 1 ) ) ); ?></span><?php endif; ?>
			<div><b><?php echo $e( $s['sig_name'] ); ?></b><span><?php echo $e( trim( $s['sig_role'] . ' · ' . $s['brand_name'], ' ·' ) ); ?></span>
				<?php if ( $cta_wa ) : ?><a class="wa-num" href="<?php echo $e( $cta_wa ); ?>"><i></i>WhatsApp <?php echo $e( olzp_format_phone( $s['cta_whatsapp'] ) ); ?></a><?php endif; ?>
			</div>
		</div>
		<?php $nets = olzp_social_links( $s ); ?>
		<?php if ( $nets ) : ?><div class="nets"><?php foreach ( $nets as $n ) : ?><a href="<?php echo $e( $n[1] ); ?>" target="_blank" rel="noopener"><?php echo $e( $n[0] ); ?></a><?php endforeach; ?></div><?php endif; ?>
	</section>
	<?php endif; ?>

	<section class="card cta" id="contacto">
		<h3>¿Lo solucionamos?</h3>
		<p>En <?php echo $e( $s['brand_name'] ); ?> lo dejamos funcionando rápido y sin complicaciones. La primera asesoría es gratis.</p>
		<form class="cform" data-url="<?php echo $e( $contact_url ); ?>" data-wa="<?php echo $e( $wa_num ); ?>" data-negocio="<?php echo $e( $p['name'] ); ?>" novalidate>
			<p class="or">Déjenos sus datos y elija cómo prefiere que hablemos:</p>
			<input name="nombre" placeholder="Su nombre" maxlength="100" autocomplete="name">
			<input name="contacto" placeholder="WhatsApp o correo *" maxlength="120" autocomplete="tel">
			<textarea name="mensaje" rows="3" maxlength="1000" placeholder="¿Qué le gustaría mejorar? (opcional)"></textarea>
			<input name="web" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
			<div class="canal">
				<?php if ( $wa_num ) : ?>
				<button type="button" data-canal="whatsapp"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.6.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.8-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.3 2.2 2.2 0 0 0 .2-1.3c-.1-.1-.3-.2-.5-.3z"/></svg><b>WhatsApp</b><small>respuesta inmediata</small></button>
				<?php endif; ?>
				<button type="button" data-canal="correo"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true"><path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4-8 5-8-5V6l8 5 8-5z"/></svg><b>Correo</b><small>&lt; 24 horas</small></button>
			</div>
			<p class="cmsg" role="status"></p>
		</form>
		<?php if ( olzp_setting( 'book_enabled' ) && function_exists( 'olzp_book_url' ) ) : ?>
			<a class="book" href="<?php echo $e( olzp_book_url( $p ) ); ?>">📅 Prefiero agendar una llamada de 15 minutos</a>
		<?php endif; ?>
	</section>
	<p class="foot">Diagnóstico preparado por <a href="<?php echo $e( $s['site_url'] ); ?>"><?php echo $e( $s['brand_name'] ); ?></a> con datos públicos de su web y de Google.<?php echo $s['legal_footer'] ? '<br>' . $e( $s['legal_footer'] ) : ''; ?></p>
</main>
<?php if ( $cta_wa ) : ?><a class="wa-float" href="<?php echo $e( $cta_wa ); ?>" aria-label="Escribir por WhatsApp"><svg viewBox="0 0 24 24" width="26" height="26" fill="#fff" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.1l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.6.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.8-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.3 2.2 2.2 0 0 0 .2-1.3c-.1-.1-.3-.2-.5-.3z"/></svg></a><?php endif; ?>
<script>
(function(){var f=document.querySelector('.cform');if(!f){return;}var q=function(n){var x=f.querySelector('[name='+n+']');return x?x.value.trim():'';};var m=f.querySelector('.cmsg');
function send(canal){var d=new FormData(f);d.append('canal',canal);return fetch(f.getAttribute('data-url'),{method:'POST',body:d,keepalive:true}).then(function(r){return r.json();});}
f.addEventListener('click',function(ev){var b=ev.target.closest?ev.target.closest('[data-canal]'):null;if(!b){return;}var canal=b.getAttribute('data-canal');
if(canal==='whatsapp'){var t='Hola <?php echo esc_js( $s['brand_name'] ); ?> 👋 Vi el diagnóstico de '+f.getAttribute('data-negocio')+'.';if(q('mensaje')){t+=' '+q('mensaje');}if(q('nombre')){t+=' — '+q('nombre');}
window.open('https://wa.me/'+f.getAttribute('data-wa')+'?text='+encodeURIComponent(t),'_blank');send('whatsapp').catch(function(){});m.className='cmsg ok';m.textContent='Abriendo WhatsApp… Si no se abrió, escríbanos al +'+f.getAttribute('data-wa')+'.';return;}
var c=q('contacto');if(c.indexOf('@')<1&&c.replace(/\D/g,'').length<7){m.className='cmsg err';m.textContent='Déjenos su WhatsApp o su correo para responderle.';return;}
b.disabled=true;m.className='cmsg';m.textContent='Enviando…';send('correo').then(function(j){if(j&&j.ok){f.innerHTML='<p class="cmsg ok">¡Gracias! Recibimos sus datos y le respondemos en menos de 24 horas.</p>';}else{m.className='cmsg err';m.textContent=(j&&j.error)||'No se pudo enviar. Intente de nuevo.';b.disabled=false;}}).catch(function(){m.className='cmsg err';m.textContent='No se pudo enviar. Revise su conexión.';b.disabled=false;});});})();
setTimeout(function(){try{var u=<?php echo wp_json_encode( $beacon ); ?>;if(navigator.sendBeacon){navigator.sendBeacon(u);}else{fetch(u,{method:'POST',keepalive:true});}}catch(e){}},2500);
</script>
</body>
</html>
		<?php
		return ob_get_clean();
	}
}

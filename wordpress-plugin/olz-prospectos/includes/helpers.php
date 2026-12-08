<?php
/**
 * Ajustes, utilidades, textos, plantillas, avisos y verificación de correos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'olzp_default_templates' ) ) {
	function olzp_default_templates() {
		if ( function_exists( 'olzp_brand_key' ) && 'olzmedia' !== olzp_brand_key() ) {
			return olzp_brand_templates( olzp_brand_key() );
		}
		return array(
			'sin_web_subject'   => '{nombre}: una idea para que más clientes lo encuentren en {ciudad}',
			'sin_web_body'      => "Hola, equipo de {nombre}:\n\nSoy {remitente}, de OLZ Media, un estudio de desarrollo web. Buscando {rubro_lc} en {ciudad} encontré su negocio en Google Maps{con_resenas} y noté que todavía no tiene página web propia.\n\n{parrafo_rubro}\n\nLe preparé una muestra de cómo podría verse su web y lo que hoy está dejando pasar:\n\n{auditoria}\n\nSi le interesa, le respondo cualquier duda por aquí o por WhatsApp. Sin compromiso.\n\nSaludos,\n{firma}",
			'problemas_subject' => '{nombre}: revisé su web y encontré {num_problemas} puntos para mejorar',
			'problemas_body'    => "Hola, equipo de {nombre}:\n\nSoy {remitente}, de OLZ Media. Revisé {web} como lo haría un cliente desde el celular y encontré esto:\n\n{problemas}\n\nSon detalles que hacen que Google la muestre menos y que algunos visitantes se vayan antes de contactarlos. {parrafo_rubro} En el diagnóstico completo está todo el detalle, con capturas de su web y cómo está frente a su competencia:\n\n{auditoria}\n\nSi quiere, lo revisamos juntos en una llamada de 15 minutos. Sin compromiso.\n\nSaludos,\n{firma}",
			'caida_subject'     => '{nombre}: su web {web} no está funcionando bien',
			'sin_web_subject_b' => '¿Cómo lo encuentran sus clientes en Google, {nombre}?',
			'problemas_subject_b' => '{nombre}: revisé {web} desde el celular',
			'caida_subject_b'   => '{nombre}: hay un problema con {web}',
			'caida_body'        => "Hola, equipo de {nombre}:\n\nSoy {remitente}, de OLZ Media. Intenté entrar a {web} y encontré un problema que conviene resolver pronto:\n\n{problemas}\n\nMientras siga así, quienes lo buscan en Google no pueden ver su información. Le dejo el detalle aquí:\n\n{auditoria}\n\nSi me responde, le explico exactamente qué hay que hacer, aunque decida resolverlo con otra persona.\n\nSaludos,\n{firma}",
			'seg1_subject'      => 'Re: {asunto}',
			'seg1_body'         => "Hola de nuevo, equipo de {nombre}:\n\nLes escribí hace unos días con un diagnóstico de su presencia en internet. Por si se perdió entre otros correos, sigue disponible aquí:\n\n{auditoria}\n\nCon un \"sí\" les envío una propuesta concreta, y ustedes deciden.\n\nSaludos,\n{firma}",
			'seg2_subject'      => 'Re: {asunto}',
			'seg2_body'         => "Hola, equipo de {nombre}:\n\nNo quiero llenarles el correo, así que este es mi último mensaje. Si más adelante quieren mejorar su web o tener una nueva, pueden responder aquí cuando quieran.\n\nLes deseo muchos éxitos.\n\n{firma}",
			'wa_template'       => 'Hola, {nombre}. Soy {remitente}, de OLZ Media. {resumen_wa} Le preparé un diagnóstico gratis: {auditoria} ¿Le puedo enviar una propuesta sin compromiso?',
		);
	}
}

if ( ! function_exists( 'olzp_default_settings' ) ) {
	function olzp_default_settings() {
		return array_merge(
			array(
				'google_key'        => '',
				'google_daily_max'  => 30,
				'google_monthly_max' => 0,
				'serper_key'        => '',
				'serper_daily_max'  => 200,
				'search_steps'      => 6,
				'default_gl'        => 'co',
				'enrich_enabled'    => 1,
				'enrich_per_tick'   => 3,
				'from_name'         => 'OLZ Media',
				'from_email'        => '',
				'reply_to'          => '',
				'firma'             => "Claudio Useche\nOLZ Media · olzmedia.com",
				'mode'              => 'auto',
				'auto_enqueue'      => 1,
				'min_score'         => 30,
				'daily_limit'       => 40,
				'per_tick'          => 6,
				'warmup'            => 1,
				'window_start'      => 8,
				'window_end'        => 18,
				'days'              => array( 1, 2, 3, 4, 5 ),
				'seg1_days'         => 3,
				'seg2_days'         => 7,
				'scan_batch'        => 15,
				'track_opens'       => 1,
				'verify_email'      => 1,
				'imap_host'         => '',
				'imap_port'         => 993,
				'imap_user'         => '',
				'imap_pass'         => '',
				'imap_folder'       => 'INBOX',
				'audit_enabled'     => 1,
				'psi_key'           => '',
				'audits_per_tick'   => 6,
				'cta_whatsapp'      => '',
				'cta_text'          => 'Hola, vi el diagnóstico de {nombre} y me interesa.',
				'tg_token'          => '',
				'tg_chat'           => '',
				'notify_email'      => '',
				'notify_reply'      => 1,
				'notify_view'       => 1,
				'notify_open'       => 0,
				'daily_summary'     => 1,
				'mail_shot'         => 1,
				'mail_diag'         => 1,
				'skip_holidays'     => 1,
				'offer_agenmarka'   => 1,
				'wa_daily'          => 30,
				'mailboxes'         => '',
				'book_enabled'      => 1,
				'book_days'         => '1,2,3,4,5',
				'book_hours'        => '9-12, 14-17',
				'book_slot'         => 30,
				'book_ahead'        => 7,
				'book_notice'       => 3,
				'auto_focus'        => 1,
				'weekly_report'     => 1,
				'guess_emails'      => 1,
				'packages'          => "Web esencial | 1.200.000 | Página web de hasta 5 secciones; Diseño pensado para celular; Botón de WhatsApp y mapa de Google; Formulario de contacto; Aparece en Google (SEO básico); Lista en 2 semanas\nWeb profesional | 2.500.000 | Todo lo de Web esencial; Hasta 10 secciones y galería; Textos escritos para vender; Velocidad y seguridad optimizadas; Correos con su dominio; 1 mes de soporte\nTienda en línea | 4.500.000 | Todo lo de Web profesional; Catálogo con carrito de compras; Pagos en línea y por transferencia; Avisos de pedidos por WhatsApp; Capacitación para administrarla",
				'quick_replies'     => "## Precio\nHola, {nombre}. Gracias por responder. Una web como la que le mostré parte desde {precio_desde}, con diseño para celular, botón de WhatsApp y presencia en Google. Si me cuenta qué necesita, hoy mismo le envío una propuesta exacta.\n\n## Ejemplos\nHola, {nombre}. Claro, estos son algunos trabajos recientes:\n{portafolio}\n¿Le preparo algo parecido para su negocio?\n\n## Cómo trabajamos\nHola, {nombre}. Trabajamos así: una llamada corta para entender su negocio, en pocos días le mostramos el diseño, hacemos los ajustes que quiera y la publicamos. Usted aprueba cada paso. ¿Hablamos 10 minutos?\n\n## Llamada\nHola, {nombre}. Con gusto. ¿Le queda bien una llamada de 10 minutos hoy o mañana? Dígame la hora y le marco.",
				'smtp_enabled'      => 0,
				'smtp_preset'       => 'brevo',
				'mail_host'         => '',
				'mail_port'         => 465,
				'smtp_host'         => '',
				'smtp_port'         => 587,
				'smtp_secure'       => 'tls',
				'smtp_user'         => '',
				'smtp_pass'         => '',
				'summary_hour'      => 19,
				// Diseño de los correos (estilo OLZ Media por defecto).
				'brand_name'        => 'OLZ Media',
				'mail_theme'        => 'oscuro',
				'brand_color'       => '#F6C200',
				'accent_color'      => '#00D4D4',
				'logo_url'          => '',
				'cta_label'         => 'Ver mi diagnóstico gratis',
				'sig_card'          => 1,
				'sig_name'          => 'Claudio Useche',
				'sig_role'          => 'Fundador · Desarrollo web',
				'sig_photo'         => '',
				'social_instagram'  => '',
				'social_facebook'   => '',
				'social_linkedin'   => '',
				'social_tiktok'     => '',
				'social_youtube'    => '',
				'social_x'          => '',
				'site_url'          => '',
				'trust_clients'     => '',
				'trust_line'        => '',
				'legal_footer'      => 'OLZ Media · Estudio de desarrollo web · Colombia',
				'portfolio'         => "Colabella Pet Club | https://colabellapetclub.com | veterinarias, spa\nImportaciones Universo | https://universoimport.com | veterinarias, ropa, ferreterias, drogueria\nADM Property Plus | https://admpropertyplus.com | inmobiliarias, constructoras, abogados, contadores\nRogstar | https://therogstar.com | ropa, muebles, ferreterias\nAjisen Ramen Panamá | https://ajisenramenpanama.com | restaurantes, cafeterias, comida_rapida, hoteles",
				'reason_line'       => 'Le escribimos porque su negocio aparece públicamente en Google Maps. Si no le interesa, no volveremos a escribirle.',
			),
			olzp_default_templates(),
			function_exists( 'olzp_brand_key' ) ? olzp_brand_settings( olzp_brand_key() ) : array()
		);
	}
}

if ( ! function_exists( 'olzp_get_settings' ) ) {
	function olzp_get_settings() {
		$saved = isset( $GLOBALS['olzp_settings_override'] ) && is_array( $GLOBALS['olzp_settings_override'] ) ? $GLOBALS['olzp_settings_override'] : get_option( 'olzp_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$s = array_merge( olzp_default_settings(), $saved );
		// Lo que ya está configurado en olzmedia-site se reutiliza si aquí está vacío.
		$site = get_option( 'olz_site_settings', array() );
		if ( is_array( $site ) ) {
			$map = array(
				'cta_whatsapp' => 'whatsapp',
				'psi_key'      => 'psi_key',
				'tg_token'     => 'tg_token',
				'tg_chat'      => 'tg_chat',
				'reply_to'     => 'email',
			);
			foreach ( $map as $mine => $theirs ) {
				if ( '' === trim( (string) $s[ $mine ] ) && ! empty( $site[ $theirs ] ) ) {
					$s[ $mine ] = (string) $site[ $theirs ];
				}
			}
		}
		if ( '' === trim( (string) $s['site_url'] ) ) {
			$s['site_url'] = home_url( '/' );
		}
		// Contacto de OLZ Media por defecto (el mismo de olzmedia.com) si no hay otro configurado.
		if ( '' === trim( (string) $s['cta_whatsapp'] ) ) {
			$s['cta_whatsapp'] = '+57 300 183 0541';
		}
		if ( false !== strpos( (string) home_url( '/' ), 'olzmedia.com' ) ) {
			// Datos del correo de olzmedia.com (hosting premium345.web-hosting.com, SSL). Solo llenan lo que esté vacío.
			foreach ( array( 'reply_to' => 'info@olzmedia.com', 'from_email' => 'info@olzmedia.com', 'imap_user' => 'info@olzmedia.com' ) as $k => $v ) {
				if ( ! is_email( $s[ $k ] ) ) {
					$s[ $k ] = $v;
				}
			}
			if ( '' === trim( (string) $s['imap_host'] ) ) {
				$s['imap_host'] = 'premium345.web-hosting.com';
				$s['imap_port'] = 993;
			}
			if ( '' === trim( (string) $s['mail_host'] ) ) {
				$s['mail_host'] = 'premium345.web-hosting.com';
				$s['mail_port'] = 465;
			}
			// Brevo sin activar y con un usuario de olzmedia.com (Brevo usa …@smtp-brevo.com): pasa al SMTP del hosting.
			$su = strtolower( trim( (string) $s['smtp_user'] ) );
			if ( empty( $s['smtp_enabled'] ) && 'brevo' === $s['smtp_preset'] && ( '' === $su || '@olzmedia.com' === substr( $su, -13 ) ) ) {
				$s['smtp_preset'] = 'hosting';
				$s['smtp_host']   = 'premium345.web-hosting.com';
				$s['smtp_port']   = 465;
				$s['smtp_secure'] = 'ssl';
				$s['smtp_user']   = '' === $su ? 'info@olzmedia.com' : $su;
			}
			// Misma cuenta para enviar y leer: si falta la clave de IMAP, usa la del SMTP del hosting.
			if ( '' === (string) $s['imap_pass'] && 'hosting' === $s['smtp_preset'] && '' !== (string) $s['smtp_pass'] && strtolower( trim( (string) $s['imap_user'] ) ) === strtolower( trim( (string) $s['smtp_user'] ) ) ) {
				$s['imap_pass'] = $s['smtp_pass'];
			}
		}
		return $s;
	}
}

if ( ! function_exists( 'olzp_upgrade_templates_v3' ) ) {
	/**
	 * 1.9.6: párrafo según el rubro. Actualiza solo las plantillas que no editaste.
	 */
	function olzp_upgrade_templates_v3() {
		return olzp_upgrade_templates(
			array(
				'sin_web_body'   => '0e1f5e0b1d2dedf06a95bb001aada025',
				'problemas_body' => 'f00ca5f1521d7202627990d71d9529af',
			)
		);
	}
}

if ( ! function_exists( 'olzp_upgrade_templates_v4' ) ) {
	/** 1.11: el texto antes del botón ya no repite lo que se ve en el correo. */
	function olzp_upgrade_templates_v4() {
		return olzp_upgrade_templates( array( 'problemas_body' => 'e34d008bc8ded0c2429387a9cbcabc23' ) );
	}
}

if ( ! function_exists( 'olzp_upgrade_templates_v5' ) ) {
	/** 1.14: sin palabras que mandan a spam («gratis», «sin costo») en el primer correo y su asunto B. */
	function olzp_upgrade_templates_v5() {
		return olzp_upgrade_templates(
			array(
				'sin_web_body'        => '6eb4a94b180722c43c3567a1997bb900',
				'problemas_subject_b' => 'f5c0d60194489199d9508b6f88cf35f0',
			)
		);
	}
}

if ( ! function_exists( 'olzp_upgrade_templates' ) ) {
	/**
	 * Cambia a los textos nuevos solo las plantillas guardadas que nunca se editaron.
	 */
	function olzp_upgrade_templates( $old = null ) {
		$old = is_array( $old ) ? $old : array(
			'sin_web_subject'   => '8e56ab971dfced8c9420fd06d1d57bd8',
			'sin_web_body'      => '88037a41224f1030ed774a796e8470f5',
			'problemas_subject' => '6b02788194edfb4ec9884e77c6483cc5',
			'problemas_body'    => '308e4abde3d0ffdc4cf2803336015bf2',
			'caida_subject'     => '1b17c2c1f315a4498b12dbae90b93248',
			'caida_body'        => '91a68532e533b85d116e81b2f61c1825',
			'seg1_body'         => '3cf09672312398f659371da75d5b29f1',
			'seg2_body'         => 'ae4982d8e6f864c090e526fc08cc3523',
			'wa_template'       => '1482b395c5f77a3fd15c59e2ae516bd9',
		);
		$saved = get_option( 'olzp_settings', array() );
		if ( ! is_array( $saved ) ) {
			return 0;
		}
		$new = olzp_default_templates();
		$n   = 0;
		foreach ( $old as $k => $hash ) {
			if ( isset( $saved[ $k ] ) && md5( str_replace( "\r\n", "\n", (string) $saved[ $k ] ) ) === $hash ) {
				$saved[ $k ] = $new[ $k ];
				$n++;
			}
		}
		if ( $n ) {
			update_option( 'olzp_settings', $saved, false );
		}
		return $n;
	}
}

if ( ! function_exists( 'olzp_setting' ) ) {
	function olzp_setting( $key ) {
		$s = olzp_get_settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}
}

if ( ! function_exists( 'olzp_now' ) ) {
	function olzp_now() {
		return current_time( 'mysql' );
	}
}

if ( ! function_exists( 'olzp_log' ) ) {
	function olzp_log( $message, $level = 'info' ) {
		global $wpdb;
		$wpdb->insert(
			olzp_table( 'log' ),
			array(
				'level'      => substr( (string) $level, 0, 10 ),
				'message'    => substr( (string) $message, 0, 2000 ),
				'created_at' => olzp_now(),
			)
		);
	}
}

if ( ! function_exists( 'olzp_niches' ) ) {
	/**
	 * Nichos listos para buscar: clave => [sector, nombre, búsquedas, etiquetas OSM].
	 * Elegidos porque suelen tener poca presencia web y pagan por una web que les trae clientes.
	 */
	function olzp_niches() {
		return array(
			'veterinarias'  => array( 'Salud', 'Veterinarias y pet shops', 'veterinaria, clínica veterinaria, pet shop', "amenity=veterinary\nshop=pet" ),
			'odontologos'   => array( 'Salud', 'Odontólogos y clínicas dentales', 'odontólogo, clínica dental, ortodoncista', "amenity=dentist\nhealthcare=dentist" ),
			'medicos'       => array( 'Salud', 'Consultorios médicos y clínicas', 'consultorio médico, centro médico, clínica', "amenity=clinic\namenity=doctors" ),
			'terapias'      => array( 'Salud', 'Psicólogos y fisioterapeutas', 'psicólogo, fisioterapia, centro de terapias', "healthcare=psychotherapist\nhealthcare=physiotherapist" ),
			'opticas'       => array( 'Salud', 'Ópticas', 'óptica, optometría', 'shop=optician' ),
			'drogueria'     => array( 'Salud', 'Droguerías y farmacias', 'droguería, farmacia', 'amenity=pharmacy' ),
			'restaurantes'  => array( 'Comida', 'Restaurantes', 'restaurante, comida típica, asadero', 'amenity=restaurant' ),
			'cafeterias'    => array( 'Comida', 'Cafeterías y panaderías', 'cafetería, panadería, pastelería', "amenity=cafe\nshop=bakery\nshop=pastry" ),
			'comida_rapida' => array( 'Comida', 'Comida rápida y domicilios', 'comida rápida, pizzería, hamburguesas', 'amenity=fast_food' ),
			'peluquerias'   => array( 'Belleza y bienestar', 'Peluquerías y barberías', 'peluquería, barbería, salón de belleza', "shop=hairdresser\nshop=beauty" ),
			'spa'           => array( 'Belleza y bienestar', 'Spa, uñas y estética', 'spa, centro de estética, salón de uñas', "shop=beauty\nshop=massage" ),
			'gimnasios'     => array( 'Belleza y bienestar', 'Gimnasios y centros deportivos', 'gimnasio, crossfit, centro de entrenamiento', "leisure=fitness_centre\nleisure=sports_centre" ),
			'talleres'      => array( 'Servicios', 'Talleres mecánicos', 'taller mecánico, lubricentro, autoservicio', "shop=car_repair\nshop=tyres" ),
			'lavanderias'   => array( 'Servicios', 'Lavanderías', 'lavandería, tintorería', "shop=laundry\nshop=dry_cleaning" ),
			'floristerias'  => array( 'Servicios', 'Floristerías y eventos', 'floristería, decoración de eventos, salón de eventos', 'shop=florist' ),
			'inmobiliarias' => array( 'Profesionales', 'Inmobiliarias', 'inmobiliaria, bienes raíces, arriendos', 'office=estate_agent' ),
			'abogados'      => array( 'Profesionales', 'Abogados y notarías', 'abogado, bufete de abogados, notaría', "office=lawyer\noffice=notary" ),
			'contadores'    => array( 'Profesionales', 'Contadores', 'contador, firma contable, asesoría tributaria', "office=accountant\noffice=tax_advisor" ),
			'constructoras' => array( 'Profesionales', 'Constructoras y arquitectos', 'constructora, arquitecto, remodelaciones', "office=architect\ncraft=builder" ),
			'hoteles'       => array( 'Turismo y educación', 'Hoteles y hostales', 'hotel, hostal, posada', "tourism=hotel\ntourism=guest_house\ntourism=hostel" ),
			'academias'     => array( 'Turismo y educación', 'Colegios y academias', 'colegio, academia, instituto de idiomas', "amenity=school\namenity=language_school\namenity=college" ),
			'ferreterias'   => array( 'Comercio', 'Ferreterías', 'ferretería, materiales de construcción', "shop=hardware\nshop=doityourself" ),
			'ropa'          => array( 'Comercio', 'Tiendas de ropa y calzado', 'tienda de ropa, boutique, zapatería', "shop=clothes\nshop=shoes" ),
			'muebles'       => array( 'Comercio', 'Mueblerías y decoración', 'mueblería, decoración de interiores, colchones', "shop=furniture\nshop=interior_decoration" ),
			// 1.13.2: más nichos.
			'laboratorios'  => array( 'Salud', 'Laboratorios clínicos', 'laboratorio clínico, toma de muestras, laboratorio médico', 'healthcare=laboratory' ),
			'nutricion'     => array( 'Salud', 'Nutricionistas', 'nutricionista, consulta de nutrición', 'healthcare=dietitian' ),
			'dermatologia'  => array( 'Salud', 'Dermatología y medicina estética', 'dermatólogo, medicina estética, clínica estética', 'healthcare=clinic' ),
			'ortopedia'     => array( 'Salud', 'Ortopedias y equipos médicos', 'ortopedia, equipos médicos, tienda ortopédica', 'shop=medical_supply' ),
			'naturistas'    => array( 'Salud', 'Tiendas naturistas', 'tienda naturista, productos naturales', 'shop=herbalist' ),
			'bares'         => array( 'Comida', 'Bares y discotecas', 'bar, gastrobar, discoteca, cervecería', "amenity=bar\namenity=pub\namenity=nightclub" ),
			'heladerias'    => array( 'Comida', 'Heladerías y postres', 'heladería, postres, frozen yogurt', 'amenity=ice_cream' ),
			'carnicerias'   => array( 'Comida', 'Carnicerías y fruvers', 'carnicería, fruver, pescadería', "shop=butcher\nshop=greengrocer" ),
			'catering'      => array( 'Comida', 'Catering y banquetes', 'catering, banquetes, comida para eventos', 'craft=caterer' ),
			'tatuajes'      => array( 'Belleza y bienestar', 'Estudios de tatuajes', 'estudio de tatuajes, tatuajes, piercing', 'shop=tattoo' ),
			'yoga'          => array( 'Belleza y bienestar', 'Yoga, pilates y danza', 'yoga, pilates, academia de baile', "leisure=fitness_centre\namenity=dancing_school" ),
			'peluqueria_canina' => array( 'Belleza y bienestar', 'Peluquería y guardería canina', 'peluquería canina, guardería canina, spa para mascotas', 'shop=pet_grooming' ),
			'lavaderos'     => array( 'Servicios', 'Lavaderos de carros', 'lavadero de carros, autolavado, detailing', 'amenity=car_wash' ),
			'montallantas'  => array( 'Servicios', 'Llantas y montallantas', 'montallantas, llantas, alineación y balanceo', 'shop=tyres' ),
			'motos'         => array( 'Servicios', 'Talleres y repuestos de motos', 'taller de motos, repuestos de motos, motos', 'shop=motorcycle' ),
			'cerrajerias'   => array( 'Servicios', 'Cerrajerías', 'cerrajería, cerrajero, llaves', 'craft=locksmith' ),
			'hogar'         => array( 'Servicios', 'Electricistas y plomeros', 'electricista, plomero, mantenimiento de casas', "craft=electrician\ncraft=plumber" ),
			'fumigacion'    => array( 'Servicios', 'Fumigación y aseo', 'fumigación, control de plagas, empresa de aseo', 'craft=pest_control' ),
			'mudanzas'      => array( 'Servicios', 'Mudanzas y transporte', 'mudanzas, trasteos, transporte especial', 'office=moving_company' ),
			'fotografia'    => array( 'Servicios', 'Fotógrafos y video', 'fotógrafo, estudio fotográfico, video para eventos', 'craft=photographer' ),
			'imprentas'     => array( 'Servicios', 'Imprentas y publicidad', 'litografía, imprenta, publicidad, estampados', "craft=printer\nshop=copyshop" ),
			'eventos'       => array( 'Servicios', 'Salones de eventos', 'salón de eventos, recepciones, fincas para eventos', 'amenity=events_venue' ),
			'tecnicos'      => array( 'Servicios', 'Reparación de celulares y computadores', 'reparación de celulares, servicio técnico, reparación de computadores', 'craft=electronics_repair' ),
			'carpinterias'  => array( 'Servicios', 'Carpinterías, vidrios y aluminio', 'carpintería, vidriería, aluminio y vidrio', "craft=carpenter\ncraft=glaziery" ),
			'aire'          => array( 'Servicios', 'Aire acondicionado y refrigeración', 'aire acondicionado, refrigeración, mantenimiento de aires', 'craft=hvac' ),
			'funerarias'    => array( 'Servicios', 'Funerarias', 'funeraria, servicios funerarios', 'shop=funeral_directors' ),
			'seguridad'     => array( 'Servicios', 'Seguridad y cámaras', 'empresa de seguridad, cámaras de seguridad, alarmas', 'office=security' ),
			'seguros'       => array( 'Profesionales', 'Seguros', 'agencia de seguros, seguros, corredor de seguros', 'office=insurance' ),
			'consultorias'  => array( 'Profesionales', 'Consultoras y asesorías', 'consultoría empresarial, asesoría empresarial', 'office=consulting' ),
			'ingenieria'    => array( 'Profesionales', 'Ingeniería y topografía', 'ingeniería, topografía, diseño estructural', 'office=engineer' ),
			'veterinaria_agro' => array( 'Profesionales', 'Agropecuarias', 'agropecuaria, almacén agropecuario, insumos agrícolas', 'shop=agrarian' ),
			'agencias_viajes' => array( 'Turismo y educación', 'Agencias de viajes y tours', 'agencia de viajes, tours, turismo', 'shop=travel_agency' ),
			'fincas'        => array( 'Turismo y educación', 'Fincas turísticas y glamping', 'finca turística, glamping, cabañas', "tourism=chalet\ntourism=camp_site" ),
			'idiomas'       => array( 'Turismo y educación', 'Escuelas de idiomas', 'escuela de inglés, instituto de idiomas, clases de inglés', 'amenity=language_school' ),
			'conduccion'    => array( 'Turismo y educación', 'Escuelas de conducción', 'escuela de conducción, academia de conducción', 'amenity=driving_school' ),
			'jardines'      => array( 'Turismo y educación', 'Jardines infantiles', 'jardín infantil, guardería, preescolar', 'amenity=kindergarten' ),
			'musica'        => array( 'Turismo y educación', 'Escuelas de música y arte', 'escuela de música, academia de arte, clases de música', 'amenity=music_school' ),
			'celulares'     => array( 'Comercio', 'Tiendas de celulares y tecnología', 'tienda de celulares, tienda de tecnología, accesorios para celular', "shop=mobile_phone\nshop=electronics" ),
			'joyerias'      => array( 'Comercio', 'Joyerías y relojerías', 'joyería, relojería, bisutería', "shop=jewelry\nshop=watches" ),
			'papelerias'    => array( 'Comercio', 'Papelerías y librerías', 'papelería, librería, miscelánea', "shop=stationery\nshop=books" ),
			'deportes'      => array( 'Comercio', 'Tiendas deportivas y bicicletas', 'tienda deportiva, bicicletería, artículos deportivos', "shop=sports\nshop=bicycle" ),
			'electrodomesticos' => array( 'Comercio', 'Electrodomésticos y colchones', 'electrodomésticos, colchones, almacén de electrodomésticos', "shop=appliance\nshop=bed" ),
			'cosmeticos'    => array( 'Comercio', 'Cosméticos y belleza', 'tienda de cosméticos, distribuidora de belleza, perfumería', "shop=cosmetics\nshop=perfumery" ),
			'repuestos'     => array( 'Comercio', 'Repuestos de carros', 'repuestos automotrices, autopartes, accesorios para carros', 'shop=car_parts' ),
			'licoreras'     => array( 'Comercio', 'Licoreras y minimercados', 'licorera, minimercado, supermercado', "shop=alcohol\nshop=convenience\nshop=supermarket" ),
			'pinturas'      => array( 'Comercio', 'Pinturas y acabados', 'depósito de pinturas, pinturas, acabados para construcción', 'shop=paint' ),
			'jugueterias'   => array( 'Comercio', 'Jugueterías y regalos', 'juguetería, tienda de regalos, piñatería', "shop=toys\nshop=gift" ),
			'concesionarios' => array( 'Comercio', 'Concesionarios y compraventas', 'concesionario, compraventa de carros, venta de motos', 'shop=car' ),
		);
	}
}

if ( ! function_exists( 'olzp_live' ) ) {
	/**
	 * Lo que el motor está haciendo ahora mismo (lo lee el panel en vivo).
	 * $stage: buscando | diagnosticando | auditando | enriqueciendo | encolando | enviando | respuestas | espera.
	 */
	function olzp_live( $stage, $text = '' ) {
		set_transient(
			'olzp_live',
			array(
				'stage' => (string) $stage,
				'text'  => substr( (string) $text, 0, 300 ),
				'at'    => time(),
			),
			HOUR_IN_SECONDS
		);
	}
}

if ( ! function_exists( 'olzp_log_once_daily' ) ) {
	/**
	 * Los avisos de límite se anotan una vez al día, no en cada ciclo.
	 */
	function olzp_log_once_daily( $code, $message, $level = 'error' ) {
		if ( in_array( $code, array( 'olzp_google_limit', 'olzp_serper_limit', 'olzp_google_quota' ), true ) ) {
			$k = 'olzp_once_' . $code . '_' . current_time( 'Ymd' );
			if ( get_transient( $k ) ) {
				return false;
			}
			set_transient( $k, 1, DAY_IN_SECONDS );
		}
		olzp_log( $message, $level );
		return true;
	}
}

if ( ! function_exists( 'olzp_normalize_domain' ) ) {
	function olzp_normalize_domain( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'http://' . $url;
		}
		$host = parse_url( $url, PHP_URL_HOST );
		if ( ! $host ) {
			return '';
		}
		$host = strtolower( $host );
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		return $host;
	}
}

if ( ! function_exists( 'olzp_normalize_phone' ) ) {
	function olzp_normalize_phone( $phone ) {
		return preg_replace( '/\D+/', '', (string) $phone );
	}
}

if ( ! function_exists( 'olzp_is_social_domain' ) ) {
	function olzp_is_social_domain( $domain ) {
		$social = array( 'facebook.com', 'fb.com', 'm.facebook.com', 'instagram.com', 'linktr.ee', 'wa.me', 'whatsapp.com', 'api.whatsapp.com', 'tiktok.com', 'twitter.com', 'x.com', 'youtube.com', 'linkedin.com', 'business.site', 'sites.google.com', 'g.page', 'maps.google.com', 'goo.gl', 'linkin.bio', 'beacons.ai', 'taplink.cc' );
		foreach ( $social as $s ) {
			if ( $domain === $s || substr( $domain, -strlen( '.' . $s ) ) === '.' . $s ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'olzp_mx_lookup' ) ) {
	/**
	 * ¿El dominio puede recibir correo? (registro MX, o A como respaldo según RFC 5321).
	 */
	function olzp_mx_lookup( $domain ) {
		if ( function_exists( 'checkdnsrr' ) ) {
			return checkdnsrr( $domain, 'MX' ) || checkdnsrr( $domain, 'A' );
		}
		if ( function_exists( 'getmxrr' ) ) {
			$hosts = array();
			return getmxrr( $domain, $hosts );
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_email_domain_ok' ) ) {
	/**
	 * Verifica sintaxis y que el dominio reciba correo. Cacheado 7 días por dominio.
	 */
	function olzp_email_domain_ok( $email ) {
		$email = strtolower( trim( (string) $email ) );
		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			return false;
		}
		if ( ! olzp_setting( 'verify_email' ) ) {
			return true;
		}
		$domain = substr( strrchr( $email, '@' ), 1 );
		$common = array( 'gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'yahoo.es', 'icloud.com', 'live.com', 'msn.com', 'hotmail.es', 'outlook.es', 'protonmail.com', 'aol.com' );
		if ( in_array( $domain, $common, true ) ) {
			return true;
		}
		$ck     = 'olzp_mx_' . md5( $domain );
		$cached = get_transient( $ck );
		if ( false !== $cached ) {
			return 'si' === $cached;
		}
		$ok = (bool) olzp_mx_lookup( $domain );
		set_transient( $ck, $ok ? 'si' : 'no', 7 * DAY_IN_SECONDS );
		return $ok;
	}
}

if ( ! function_exists( 'olzp_cf_decode' ) ) {
	/** Decodifica la protección de correos de Cloudflare (data-cfemail / email-protection#…). */
	function olzp_cf_decode( $hex ) {
		$hex = strtolower( (string) $hex );
		if ( strlen( $hex ) < 4 || strlen( $hex ) % 2 || ! ctype_xdigit( $hex ) ) {
			return '';
		}
		$key = hexdec( substr( $hex, 0, 2 ) );
		$out = '';
		for ( $i = 2; $i < strlen( $hex ); $i += 2 ) {
			$out .= chr( hexdec( substr( $hex, $i, 2 ) ) ^ $key );
		}
		return false !== strpos( $out, '@' ) ? $out : '';
	}
}

if ( ! function_exists( 'olzp_email_fix_tld' ) ) {
	/**
	 * Arregla correos pegados al texto siguiente: «ventas@negocio.comTeléfono» → ventas@negocio.com.
	 */
	function olzp_email_fix_tld( $e ) {
		$at = strrpos( $e, '@' );
		if ( false === $at ) {
			return $e;
		}
		$labels = explode( '.', substr( $e, $at + 1 ) );
		$last   = end( $labels );
		$known  = array( 'com', 'net', 'org', 'edu', 'gov', 'info', 'biz', 'co', 'mx', 'es', 've', 'pe', 'cl', 'ar', 'ec', 'uy', 'py', 'bo', 'pa', 'cr', 'do', 'gt', 'hn', 'sv', 'ni', 'cu', 'pr', 'us', 'ca', 'br', 'it', 'fr', 'de', 'uk', 'io', 'app', 'online', 'store', 'shop', 'site', 'tech', 'pro', 'med', 'salud', 'travel', 'tv', 'me', 'ws', 'cc', 'mil', 'int' );
		if ( in_array( $last, $known, true ) || strlen( $last ) <= 2 ) {
			return $e;
		}
		usort(
			$known,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		foreach ( $known as $k ) {
			if ( 0 === strpos( $last, $k ) && strlen( $last ) > strlen( $k ) ) {
				$labels[ count( $labels ) - 1 ] = $k;
				return substr( $e, 0, $at + 1 ) . implode( '.', $labels );
			}
		}
		return $e;
	}
}

if ( ! function_exists( 'olzp_email_is_junk' ) ) {
	/** Correos que no sirven para prospectar: ejemplos, sistemas, judiciales, hojas de vida, facturación. */
	function olzp_email_is_junk( $e ) {
		$e = strtolower( (string) $e );
		if ( ! filter_var( $e, FILTER_VALIDATE_EMAIL ) || preg_match( '/\.(png|jpe?g|gif|webp|svg|css|js|ico|bmp|avif|woff2?|ttf|mp4|pdf)$/', $e ) ) {
			return true;
		}
		list( $local, $dom ) = explode( '@', $e, 2 );
		// Dominios de ejemplo (exactos) y de sistemas o proveedores (si aparecen en cualquier parte).
		if ( in_array( $dom, array( 'example.com', 'example.org', 'domain.com', 'tudominio.com', 'sudominio.com', 'midominio.com', 'dominio.com', 'yourdomain.com', 'ejemplo.com', 'empresa.com', 'tuempresa.com', 'suempresa.com', 'yourcompany.com', 'company.com', 'website.com', 'mysite.com', 'site.com', 'test.com', 'email.com', 'correo.com', 'mail.com', 'tunegocio.com' ), true ) ) {
			return true;
		}
		foreach ( array( 'sentry', 'wixpress', '@2x', 'godaddy', 'wordpress.org', 'wordpress.com', 'schema.org', 'w3.org', 'ingest.', 'mailchimp', 'sendgrid', 'hubspot', 'example.', 'tudominio', 'yourdomain' ) as $bp ) {
			if ( false !== strpos( $e, $bp ) ) {
				return true;
			}
		}
		if ( preg_match( '/^(no-?reply|do-?not-?reply|noresponder|mailer-daemon|postmaster|abuse|tuemail|tucorreo|tunombre|youremail|yourname|your\.?name|nombre|usuario|user|username|test|ejemplo|example|email|correo|xxx+|name)$/', $local ) ) {
			return true;
		}
		// Buzones que no son para ventas (y donde escribir publicidad cae mal).
		if ( preg_match( '/judicial|hojas?\.?de\.?vida|^hv$|empleo|trabaja|rrhh|recursoshumanos|talento\.?humano|seleccion|factura|facturacion|recepcion\.?fe|nomina|tesoreria|cartera|proveedores|licitaciones/', $local ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'olzp_extract_emails' ) ) {
	/**
	 * Extrae correos válidos de un HTML (también ofuscados o protegidos por Cloudflare). Prioriza los del mismo dominio.
	 */
	function olzp_extract_emails( $html, $domain = '' ) {
		$html  = (string) $html;
		$found = array();
		if ( preg_match_all( '/data-cfemail=["\']([0-9a-f]+)["\']|email-protection#([0-9a-f]+)/i', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $row ) {
				$dec = olzp_cf_decode( '' !== $row[1] ? $row[1] : ( isset( $row[2] ) ? $row[2] : '' ) );
				if ( $dec ) {
					$found[] = $dec;
				}
			}
		}
		$html = str_ireplace( array( '\\u0040', '\\x40', '%40', '&#64;', '&#x40;', '&commat;' ), '@', $html );
		$html = preg_replace( '/\\\\u00[0-9a-f]{2}|\\\\x[0-9a-f]{2}|\\\\[nrt\/]/i', ' ', $html );
		$html = html_entity_decode( $html, ENT_QUOTES, 'UTF-8' );
		$html = preg_replace( '/\s*[\[\(\{<]\s*(?:at|arroba|@)\s*[\]\)\}>]\s*/i', '@', $html );
		$html = preg_replace( '/\s+arroba\s+/i', '@', $html );
		$html = preg_replace( '/\s*[\[\(\{]\s*(?:dot|punto)\s*[\]\)\}]\s*/i', '.', $html );
		if ( preg_match_all( '/mailto:([^"\'?<>\s]+)/i', $html, $m ) ) {
			foreach ( $m[1] as $e ) {
				$found[] = rawurldecode( $e );
			}
		}
		if ( preg_match_all( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,24}/i', $html, $m ) ) {
			$found = array_merge( $found, $m[0] );
		}
		$clean = array();
		foreach ( $found as $e ) {
			$e = strtolower( trim( $e, " .;,:\t\n\r\"'" ) );
			$e = preg_replace( '/^(u00[0-9a-f]{2})+/', '', $e );
			$e = olzp_email_fix_tld( $e );
			if ( ! olzp_email_is_junk( $e ) ) {
				$clean[ $e ] = true;
			}
		}
		$emails = array_keys( $clean );
		if ( $domain ) {
			usort(
				$emails,
				function ( $a, $b ) use ( $domain ) {
					return olzp_email_rank( $b, $domain ) - olzp_email_rank( $a, $domain );
				}
			);
		}
		return $emails;
	}
}

if ( ! function_exists( 'olzp_free_mail_domain' ) ) {
	function olzp_free_mail_domain( $d ) {
		$d = strtolower( (string) $d );
		// Correos de proveedores de internet que usan muchos negocios distintos (UNE, ETB, Emcali, CANTV…).
		if ( preg_match( '/\.net\.(co|ve|pa|mx|pe|ec)$|(^|\.)cantv\.net$|(^|\.)une\.net\.co$/', $d ) ) {
			return true;
		}
		return in_array( $d, array( 'gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'yahoo.es', 'icloud.com', 'live.com', 'msn.com', 'hotmail.es', 'outlook.es', 'protonmail.com', 'aol.com', 'yahoo.com.co', 'yahoo.com.mx', 'live.com.mx', 'hotmail.com.co' ), true );
	}
}

if ( ! function_exists( 'olzp_email_rank' ) ) {
	function olzp_email_rank( $email, $domain ) {
		$rank  = 0;
		$parts = explode( '@', $email );
		$host  = isset( $parts[1] ) ? $parts[1] : '';
		$user  = $parts[0];
		if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
			$rank += 10;
		} elseif ( olzp_free_mail_domain( $host ) ) {
			$rank += 2; // Muchos negocios atienden desde Gmail o Hotmail.
		} else {
			$rank -= 4; // Otro dominio: puede ser de la agencia que hizo la web o de un aliado.
		}
		if ( preg_match( '/^(info|contacto|contact|hola|ventas|gerencia|gerente|admin|citas|reservas|comercial|servicioalcliente|atencion|recepcion|director)/', $user ) ) {
			$rank += 5;
		} elseif ( preg_match( '/privacidad|datos|habeas|pqr|soporte|webmaster|sistemas|marketing|prensa|compras/', $user ) ) {
			$rank -= 3;
		}
		return $rank;
	}
}

if ( ! function_exists( 'olzp_email_is_credit' ) ) {
	/** ¿El correo es de quien hizo la web («Diseñado por…»)? Ese no es el del negocio. */
	function olzp_email_is_credit( $html, $email ) {
		$dom = substr( strrchr( (string) $email, '@' ), 1 );
		if ( '' === $dom || olzp_free_mail_domain( $dom ) ) {
			return false;
		}
		$text = strtolower( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $html ) ) );
		$q    = preg_quote( strtolower( $email ), '/' );
		return (bool) preg_match( '/(desarrollad[oa]|diseñad[oa]|disenad[oa]|powered|hecho por|creado por|design(ed)? by|developed by|desarrollo web|diseño web|agencia)[^.]{0,80}' . $q . '|' . $q . '[^.]{0,30}(diseño web|desarrollo web|agencia)/u', $text );
	}
}

if ( ! function_exists( 'olzp_issue_catalog' ) ) {
	/**
	 * Código => [texto para el cliente, peso, ¿crítico?, etiqueta corta, explicación del impacto].
	 */
	function olzp_issue_catalog() {
		return array(
			'sin_web'            => array( 'No tiene página web propia', 60, false, 'Sin web', 'Quien lo busca en Google no encuentra horarios, servicios ni una forma fácil de contactarlo, y termina eligiendo a la competencia.' ),
			'solo_redes'         => array( 'Solo aparece en redes sociales, sin una web propia', 55, false, 'Solo redes', 'Las redes no aparecen bien en Google y dependen de reglas ajenas. Una web propia le da control y confianza.' ),
			'dns_fallo'          => array( 'El dominio {dominio} no responde (puede estar vencido o mal configurado)', 70, true, 'Dominio no responde', 'Nadie puede entrar a la web ni enviarle correos a ese dominio. Si venció, otra persona podría registrarlo.' ),
			'dominio_vencido'    => array( 'El dominio {dominio} está vencido', 75, true, 'Dominio vencido', 'La web y los correos dejan de funcionar, y el dominio puede quedar libre para que otro lo compre.' ),
			'dominio_por_vencer' => array( 'El dominio {dominio} vence en {dias} días', 25, false, 'Dominio por vencer', 'Si no se renueva a tiempo, la web y los correos se caen.' ),
			'sin_respuesta'      => array( 'La web no carga', 65, true, 'No carga', 'Los clientes ven una página en blanco o un error y se van.' ),
			'error_servidor'     => array( 'La web muestra un error del servidor (código {code})', 60, true, 'Error del servidor', 'El servidor está fallando: los visitantes ven un error en lugar de su negocio.' ),
			'error_404'          => array( 'La página principal aparece como "no encontrada" (error 404)', 55, true, 'Página no encontrada', 'Google y los clientes ven que la página no existe.' ),
			'error_http'         => array( 'La web responde con un error (código {code})', 45, true, 'Error al cargar', 'La web no se muestra correctamente a los visitantes.' ),
			'dominio_parqueado'  => array( 'El dominio muestra una página de parqueo o de venta', 65, true, 'Dominio en venta', 'Quien entra ve publicidad o un aviso de venta en lugar de su negocio.' ),
			'en_construccion'    => array( 'La web está "en construcción"', 50, true, 'En construcción', 'Una web sin terminar transmite descuido y no genera clientes.' ),
			'ssl_vencido'        => array( 'El certificado de seguridad (SSL) venció: el navegador avisa que el sitio no es seguro', 45, true, 'SSL vencido', 'Chrome muestra una advertencia roja antes de entrar. La mayoría de visitantes se devuelve.' ),
			'ssl_invalido'       => array( 'El certificado de seguridad no es válido: el navegador muestra "No seguro"', 40, false, 'SSL inválido', 'El navegador marca la web como "No seguro", lo que espanta clientes.' ),
			'ssl_por_vencer'     => array( 'El certificado de seguridad vence en {dias} días', 15, false, 'SSL por vencer', 'Al vencer, el navegador mostrará una advertencia de seguridad.' ),
			'sin_https'          => array( 'La web no usa conexión segura (https)', 25, false, 'Sin https', 'Chrome la marca como "No seguro" y Google la posiciona peor.' ),
			'muy_lenta'          => array( 'Tarda {seg} segundos en cargar (los clientes abandonan después de 3)', 30, false, 'Muy lenta', 'Más de la mitad de las visitas desde celular se pierden si la web tarda más de 3 segundos.' ),
			'lenta'              => array( 'Tarda {seg} segundos en cargar', 15, false, 'Lenta', 'Cada segundo de espera reduce las visitas que terminan en contacto.' ),
			'rendimiento_bajo'   => array( 'Google le da {score}/100 en velocidad desde celular', 20, false, 'Velocidad baja en Google', 'Google usa esta nota para decidir a quién mostrar primero en los resultados.' ),
			'seo_bajo'           => array( 'Google le da {score}/100 en posicionamiento (SEO)', 15, false, 'SEO bajo', 'Falta información básica para que Google entienda y recomiende su web.' ),
			'pesada'             => array( 'La página pesa {mb} MB y carga lento en celulares', 10, false, 'Muy pesada', 'Consume datos y tarda en abrir con señal móvil.' ),
			'no_movil'           => array( 'No está adaptada a celulares', 30, false, 'No apta para celular', 'Casi todas las búsquedas locales se hacen desde el celular; si se ve mal, el cliente se va.' ),
			'errores_php'        => array( 'Muestra errores de programación visibles a los clientes', 35, false, 'Errores visibles', 'Los mensajes de error dan mala imagen y pueden revelar datos del servidor.' ),
			'wp_desactualizado'  => array( 'Usa WordPress {ver}, desactualizado (riesgo de seguridad)', 20, false, 'WordPress viejo', 'Las versiones viejas tienen fallas conocidas que se usan para hackear sitios.' ),
			'contenido_viejo'    => array( 'El contenido parece sin actualizar desde {anio}', 15, false, 'Contenido viejo', 'Una web desactualizada hace pensar que el negocio cerró.' ),
			'sin_titulo'         => array( 'No tiene título para Google', 10, false, 'Sin título', 'Google no sabe cómo mostrar la web en los resultados.' ),
			'sin_descripcion'    => array( 'No tiene descripción para aparecer bien en Google', 8, false, 'Sin descripción', 'Google muestra un texto al azar en lugar de un mensaje que invite a entrar.' ),
			'contenido_mixto'    => array( 'Carga elementos sin conexión segura (contenido mixto)', 8, false, 'Contenido mixto', 'Algunas partes se bloquean o el candado de seguridad desaparece.' ),
			'tecnologia_vieja'   => array( 'Usa tecnología antigua que ya no recibe soporte', 10, false, 'Tecnología vieja', 'Partes de la web pueden dejar de funcionar en navegadores actuales.' ),
		);
	}
}

if ( ! function_exists( 'olzp_issue_label' ) ) {
	function olzp_issue_label( $code ) {
		$cat = olzp_issue_catalog();
		return isset( $cat[ $code ][3] ) ? $cat[ $code ][3] : ucfirst( str_replace( '_', ' ', (string) $code ) );
	}
}

if ( ! function_exists( 'olzp_issue_text' ) ) {
	function olzp_issue_text( $issue ) {
		$cat  = olzp_issue_catalog();
		$code = isset( $issue['code'] ) ? $issue['code'] : '';
		if ( ! isset( $cat[ $code ] ) ) {
			return $code;
		}
		$text = $cat[ $code ][0];
		$data = isset( $issue['data'] ) && is_array( $issue['data'] ) ? $issue['data'] : array();
		foreach ( $data as $k => $v ) {
			$text = str_replace( '{' . $k . '}', (string) $v, $text );
		}
		return preg_replace( '/\s*\{[a-z_]+\}/', '', $text );
	}
}

if ( ! function_exists( 'olzp_score_issues' ) ) {
	function olzp_score_issues( $issues, $reviews = 0 ) {
		$cat   = olzp_issue_catalog();
		$score = 0;
		foreach ( $issues as $i ) {
			if ( isset( $cat[ $i['code'] ] ) ) {
				$score += $cat[ $i['code'] ][1];
			}
		}
		$score   = min( 90, $score );
		$reviews = (int) $reviews;
		if ( $score > 0 ) {
			if ( $reviews >= 50 ) {
				$score += 10;
			} elseif ( $reviews >= 10 ) {
				$score += 5;
			}
		}
		return (int) min( 100, $score );
	}
}

if ( ! function_exists( 'olzp_message_type' ) ) {
	/**
	 * Qué plantilla corresponde: sin_web, caida, problemas o '' (sin oportunidad).
	 */
	function olzp_message_type( $issues ) {
		$cat   = olzp_issue_catalog();
		$codes = wp_list_pluck( $issues, 'code' );
		if ( in_array( 'sin_web', $codes, true ) || in_array( 'solo_redes', $codes, true ) ) {
			return 'sin_web';
		}
		foreach ( $codes as $c ) {
			if ( isset( $cat[ $c ] ) && $cat[ $c ][2] ) {
				return 'caida';
			}
		}
		if ( empty( $codes ) ) {
			// Molivoco e ilpedido no venden webs: un negocio con buena web también es un cliente.
			return function_exists( 'olzp_is_web_brand' ) && ! olzp_is_web_brand() ? 'problemas' : '';
		}
		return 'problemas';
	}
}

if ( ! function_exists( 'olzp_render_template' ) ) {
	function olzp_render_template( $tpl, $vars ) {
		$out = (string) $tpl;
		foreach ( $vars as $k => $v ) {
			$out = str_replace( '{' . $k . '}', (string) $v, $out );
		}
		return $out;
	}
}

if ( ! function_exists( 'olzp_status_labels' ) ) {
	function olzp_status_labels() {
		return array(
			'nuevo'           => 'Nuevo',
			'revision_scraper' => 'Revisión scraper',
			'escaneado'       => 'Diagnosticado',
			'sin_contacto'    => 'Sin correo',
			'correo_invalido' => 'Correo inválido',
			'sin_oportunidad' => 'Web en buen estado',
			'en_cola'         => 'En cola',
			'contactado'      => 'Contactado',
			'respondio'       => 'Respondió',
			'propuesta'       => 'Propuesta enviada',
			'negociando'      => 'Negociando',
			'cliente'         => 'Cliente',
			'perdido'         => 'Perdido',
			'descartado'      => 'Descartado',
			'baja'            => 'Pidió no contactar',
			'rebote'          => 'Correo rebotado',
		);
	}
}

if ( ! function_exists( 'olzp_wa_digits' ) ) {
	/**
	 * Número para WhatsApp con código de país. Si viene sin «+», lo agrega según el país del negocio.
	 */
	function olzp_wa_digits( $phone, $country = '' ) {
		$raw    = trim( (string) $phone );
		$digits = olzp_normalize_phone( $raw );
		if ( '' === $digits || 0 === strpos( $raw, '+' ) || 0 === strpos( $digits, '00' ) ) {
			return ltrim( $digits, '0' ) === $digits ? $digits : preg_replace( '/^00/', '', $digits );
		}
		$c     = strtolower( remove_accents( (string) $country ) );
		$codes = array( 'colombia' => array( '57', 10 ), 'venezuela' => array( '58', 10 ), 'panama' => array( '507', 7, 8 ), 'espana' => array( '34', 9 ), 'spain' => array( '34', 9 ), 'mexico' => array( '52', 10 ), 'peru' => array( '51', 9 ), 'ecuador' => array( '593', 9 ), 'chile' => array( '56', 9 ), 'argentina' => array( '54', 10 ), 'republica dominicana' => array( '1', 10 ), 'estados unidos' => array( '1', 10 ), 'costa rica' => array( '506', 8, 8 ) );
		foreach ( $codes as $name => $cc ) {
			if ( false !== strpos( $c, $name ) ) {
				$national = ltrim( $digits, '0' );
				$max      = isset( $cc[2] ) ? $cc[2] : $cc[1];
				if ( strlen( $national ) >= $cc[1] && strlen( $national ) <= $max ) {
					return $cc[0] . $national;
				}
				return $digits;
			}
		}
		return $digits;
	}
}

if ( ! function_exists( 'olzp_wa_link' ) ) {
	function olzp_wa_link( $phone, $text, $country = '' ) {
		$digits = olzp_wa_digits( $phone, $country );
		if ( strlen( $digits ) < 7 ) {
			return '';
		}
		return 'https://wa.me/' . $digits . '?text=' . rawurlencode( $text );
	}
}

if ( ! function_exists( 'olzp_hash' ) ) {
	function olzp_hash( $value ) {
		return substr( hash_hmac( 'sha256', (string) $value, (string) get_option( 'olzp_secret', 'olzp' ) ), 0, 20 );
	}
}

if ( ! function_exists( 'olzp_decode_issues' ) ) {
	function olzp_decode_issues( $json ) {
		$arr = json_decode( (string) $json, true );
		return is_array( $arr ) ? $arr : array();
	}
}

/* ───────────── Avisos (Telegram + correo) ───────────── */

if ( ! function_exists( 'olzp_telegram_send' ) ) {
	function olzp_telegram_send( $text, $token = null, $chat = null ) {
		$token = null === $token ? trim( (string) olzp_setting( 'tg_token' ) ) : $token;
		$chat  = null === $chat ? trim( (string) olzp_setting( 'tg_chat' ) ) : $chat;
		if ( '' === $token || '' === $chat ) {
			return new WP_Error( 'olzp_tg_config', 'Falta el token del bot o el chat ID de Telegram.' );
		}
		$res = wp_remote_post(
			'https://api.telegram.org/bot' . rawurlencode( $token ) . '/sendMessage',
			array(
				'timeout' => 15,
				'body'    => array(
					'chat_id'                  => $chat,
					'text'                     => $text,
					'parse_mode'               => 'HTML',
					'disable_web_page_preview' => 'true',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $json['ok'] ) ) {
			return new WP_Error( 'olzp_tg_api', 'Telegram: ' . ( isset( $json['description'] ) ? $json['description'] : 'error desconocido' ) );
		}
		return true;
	}
}

if ( ! function_exists( 'olzp_notify' ) ) {
	/**
	 * Aviso inmediato. $event: reply | view | open | test.
	 */
	function olzp_notify( $event, $title, $lines = array(), $link = '' ) {
		$s = olzp_get_settings();
		if ( 'test' !== $event && empty( $s[ 'notify_' . $event ] ) ) {
			return false;
		}
		$esc  = function ( $t ) {
			return htmlspecialchars( (string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		};
		$text = '<b>' . $esc( $title ) . '</b>';
		foreach ( $lines as $l ) {
			if ( '' !== trim( (string) $l ) ) {
				$text .= "\n" . $esc( $l );
			}
		}
		if ( $link ) {
			$text .= "\n" . $esc( $link );
		}
		$sent = false;
		if ( $s['tg_token'] && $s['tg_chat'] ) {
			$r = olzp_telegram_send( $text );
			if ( is_wp_error( $r ) ) {
				olzp_log( 'Aviso Telegram falló: ' . $r->get_error_message(), 'error' );
			} else {
				$sent = true;
			}
		}
		if ( is_email( $s['notify_email'] ) ) {
			$body  = implode( "\n", array_filter( array_map( 'strval', $lines ) ) );
			$body .= $link ? "\n\n" . $link : '';
			$sent  = wp_mail( $s['notify_email'], '[' . olzp_brand( 'product' ) . '] ' . $title, $body ) || $sent;
		}
		return $sent;
	}
}

if ( ! function_exists( 'olzp_clean_reply' ) ) {
	/**
	 * Quita citas y firma del texto de una respuesta para mostrar un extracto.
	 */
	function olzp_clean_reply( $text, $max = 400 ) {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$out   = array();
		foreach ( explode( "\n", $text ) as $line ) {
			$t = trim( $line );
			if ( preg_match( '/^(El|On|Le|Am)\s.+(escribió|wrote|a écrit|schrieb)\s*:?$/iu', $t ) || preg_match( '/^-{2,}\s*(Original Message|Mensaje original)/i', $t ) || preg_match( '/^(De|From):\s/i', $t ) ) {
				break;
			}
			if ( '' === $t || 0 === strpos( $t, '>' ) ) {
				continue;
			}
			$out[] = $t;
		}
		$clean = trim( preg_replace( '/\s+/u', ' ', implode( ' ', $out ) ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $clean ) > $max ) {
			$clean = rtrim( mb_substr( $clean, 0, $max ) ) . '…';
		}
		return $clean;
	}
}

<?php
/**
 * Plugin Name: OneBerlin Prospekte
 * Description: Prospekte-Bereich wie bei Prospektportalen – auf legalem Weg: (1) Händler-Kacheln, die direkt auf die offiziellen Prospektseiten der Händler verlinken (optional mit Affiliate-Tracking), (2) optionaler Einbettungscode eines Partners, (3) lokale Geschäfte aus ganz Deutschland laden ihre Prospekte (PDF) selbst hoch – mit Prüfung vor Veröffentlichung und automatischem Ablauf. Shortcodes: [ob_prospekte] und [ob_prospekt_einreichen].
 * Version:     1.3.0
 * Author:      MB Verlag & Media Sounds – OneBerlin
 * Text Domain: ob-prospekte
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OB_Prospekte {

	const OPT  = 'ob_prospekte_settings';
	const CPT  = 'ob_prospekt';
	const CRON = 'ob_prospekte_expire';
	const ALL  = 'Deutschlandweit';

	public static function bezirke() {
		return [ 'Baden-Württemberg', 'Bayern', 'Berlin', 'Brandenburg', 'Bremen', 'Hamburg', 'Hessen', 'Mecklenburg-Vorpommern', 'Niedersachsen', 'Nordrhein-Westfalen', 'Rheinland-Pfalz', 'Saarland', 'Sachsen', 'Sachsen-Anhalt', 'Schleswig-Holstein', 'Thüringen', 'Österreich', 'Schweiz', self::ALL ];
	}

	public static function kategorien() {
		return [ 'Lebensmittel', 'Drogerie', 'Elektronik', 'Möbel & Wohnen', 'Baumarkt & Garten', 'Mode', 'Gastronomie', 'Sonstiges' ];
	}

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register' ] );
		add_action( 'add_meta_boxes', [ __CLASS__, 'metabox' ] );
		add_action( 'save_post_' . self::CPT, [ __CLASS__, 'save_meta' ] );
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_post_ob_prospekte_save', [ __CLASS__, 'save_settings' ] );
		add_action( 'admin_post_ob_prospekt_submit', [ __CLASS__, 'handle_submit' ] );
		add_action( 'admin_post_nopriv_ob_prospekt_submit', [ __CLASS__, 'handle_submit' ] );
		add_action( self::CRON, [ __CLASS__, 'expire' ] );
		add_shortcode( 'ob_prospekte', [ __CLASS__, 'sc_overview' ] );
		add_shortcode( 'ob_prospekt_einreichen', [ __CLASS__, 'sc_submit' ] );
		add_filter( 'the_content', [ __CLASS__, 'single_viewer' ] );
		add_filter( 'manage_' . self::CPT . '_posts_columns', [ __CLASS__, 'cols' ] );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', [ __CLASS__, 'col' ], 10, 2 );
	}

	/* ================= Einstellungen ================= */

	public static function opts() {
		return wp_parse_args( get_option( self::OPT, [] ), [
			'awin_affid'   => '',
			'widget_code'  => '',
			'widget_title' => 'Aktuelle Prospekte deutschlandweit',
			'haendler'     => self::default_haendler(),
			'notify'       => get_option( 'admin_email' ),
			'max_mb'       => 15,
		] );
	}

	/** Offizielle Prospektseiten (geprüft 12/2026). Nur Links – keine fremden Inhalte. */
	public static function default_haendler() {
		return implode( "\n", [
			'Lidl | | https://www.lidl.de/c/online-prospekte/s10005610 | | Lebensmittel',
			'ALDI Nord | | https://www.aldi-nord.de/prospekte.html | | Lebensmittel',
			'Kaufland | | https://filiale.kaufland.de/prospekte.html | | Lebensmittel',
			'PENNY | | https://www.penny.de/angebote | | Lebensmittel',
			'Netto Marken-Discount | | https://www.netto-online.de/filialangebote | | Lebensmittel',
			'REWE | | https://www.rewe.de/angebote/ | | Lebensmittel',
			'EDEKA | | https://www.edeka.de/eh/angebote.jsp | | Lebensmittel',
			'Rossmann | | https://www.rossmann.de/de/angebote/prospekt | | Drogerie',
			'HORNBACH | | https://www.hornbach.de/aktionen/ | | Baumarkt & Garten',
		] );
	}

	public static function activate() {
		self::register();
		flush_rewrite_rules();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( strtotime( 'tomorrow 00:15' ), 'daily', self::CRON );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		flush_rewrite_rules();
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . self::CPT, 'Prospekte – Einstellungen', 'Einstellungen', 'manage_options', 'ob-prospekte', [ __CLASS__, 'settings_page' ] );
	}

	public static function settings_page() {
		$o = self::opts();
		?>
		<div class="wrap">
			<h1>Prospekte – Einstellungen</h1>
			<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success"><p>Gespeichert.</p></div><?php endif; ?>
			<p>Seite einrichten: Shortcode <code>[ob_prospekte]</code> für die Übersicht, <code>[ob_prospekt_einreichen]</code> für das Upload-Formular der Händler.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'ob_prospekte_save' ); ?>
				<input type="hidden" name="action" value="ob_prospekte_save">

				<h2>Partner-Einbettung (optional)</h2>
				<p class="description">Nur ausfüllen, wenn dir ein Anbieter einen Einbettungscode für Prospekte offiziell zur Verfügung stellt. Er wird unverändert unten auf der Prospekte-Seite ausgegeben. Leer lassen = Bereich wird nicht angezeigt.</p>
				<table class="form-table">
					<tr><th>Überschrift</th><td><input name="widget_title" class="regular-text" value="<?php echo esc_attr( $o['widget_title'] ); ?>"></td></tr>
					<tr><th>Widget-Code</th><td><textarea name="widget_code" rows="6" class="large-text code"><?php echo esc_textarea( $o['widget_code'] ); ?></textarea></td></tr>
				</table>

				<h2>Händler-Prospekte (Links zu den offiziellen Prospektseiten)</h2>
				<table class="form-table">
					<tr><th>Awin-Publisher-ID <small>(optional)</small></th><td><input name="awin_affid" class="regular-text" value="<?php echo esc_attr( $o['awin_affid'] ); ?>">
						<p class="description">Nur falls du später ein Awin-Konto hast. Ohne ID wird ganz normal auf die Händlerseite verlinkt.</p></td></tr>
					<tr><th>Händler<br><small>eine Zeile pro Händler</small></th><td>
						<textarea name="haendler" rows="12" class="large-text code" placeholder="Name | Awin-Händler-ID | Prospekt-URL | Logo-URL | Kategorie"><?php echo esc_textarea( $o['haendler'] ); ?></textarea>
						<p class="description">Format: <code>Name | Awin-Händler-ID | Prospekt-URL | Logo-URL | Kategorie</code><br>
						Händler-ID und Logo dürfen leer bleiben. Ohne Logo wird eine Kachel mit dem Händlernamen angezeigt. Logos nur verwenden, wenn der Händler sie freigibt.</p></td></tr>
				</table>

				<h2>Lokale Prospekte (Upload durch Geschäfte)</h2>
				<table class="form-table">
					<tr><th>Benachrichtigung an</th><td><input type="email" name="notify" class="regular-text" value="<?php echo esc_attr( $o['notify'] ); ?>">
						<p class="description">Bei jeder Einreichung kommt hier eine E-Mail. Eingereichte Prospekte bleiben „Ausstehend“, bis du sie veröffentlichst.</p></td></tr>
					<tr><th>Max. PDF-Größe (MB)</th><td><input type="number" min="1" max="50" name="max_mb" value="<?php echo esc_attr( $o['max_mb'] ); ?>"></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Keine Berechtigung' );
		check_admin_referer( 'ob_prospekte_save' );
		$p = wp_unslash( $_POST );
		update_option( self::OPT, [
			'awin_affid'   => preg_replace( '/\D/', '', $p['awin_affid'] ?? '' ),
			// Nur Administratoren erreichen diese Seite; Widget-Code muss Script-Tags enthalten dürfen.
			'widget_code'  => current_user_can( 'unfiltered_html' ) ? ( $p['widget_code'] ?? '' ) : wp_kses_post( $p['widget_code'] ?? '' ),
			'widget_title' => sanitize_text_field( $p['widget_title'] ?? '' ),
			'haendler'     => sanitize_textarea_field( $p['haendler'] ?? '' ),
			'notify'       => sanitize_email( $p['notify'] ?? '' ),
			'max_mb'       => max( 1, min( 50, (int) ( $p['max_mb'] ?? 15 ) ) ),
		] );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::CPT . '&page=ob-prospekte&saved=1' ) );
		exit;
	}

	/* ================= Lokale Prospekte (CPT) ================= */

	public static function register() {
		register_post_type( self::CPT, [
			'label'        => 'Prospekte',
			'labels'       => [ 'name' => 'Prospekte', 'singular_name' => 'Prospekt', 'add_new_item' => 'Neuen Prospekt anlegen', 'edit_item' => 'Prospekt bearbeiten' ],
			'public'       => true,
			'has_archive'  => false,
			'menu_icon'    => 'dashicons-media-document',
			'supports'     => [ 'title', 'editor', 'thumbnail' ],
			'rewrite'      => [ 'slug' => 'prospekt' ],
			'show_in_rest' => true,
		] );
	}

	private static $fields = [
		'_ob_haendler' => 'Händler / Geschäft',
		'_ob_adresse'  => 'Adresse / Ort',
		'_ob_bezirk'   => 'Region / Bundesland',
		'_ob_kat'      => 'Kategorie',
		'_ob_von'      => 'Gültig ab',
		'_ob_bis'      => 'Gültig bis',
		'_ob_pdf'      => 'PDF (Anhang-ID)',
		'_ob_kontakt'  => 'Kontakt-E-Mail (intern)',
	];

	public static function metabox() {
		add_meta_box( 'ob_prospekt_meta', 'Prospekt-Daten', [ __CLASS__, 'metabox_html' ], self::CPT, 'normal', 'high' );
	}

	public static function metabox_html( $post ) {
		wp_nonce_field( 'ob_prospekt_meta', 'ob_prospekt_meta_nonce' );
		wp_enqueue_media();
		echo '<table class="form-table">';
		foreach ( self::$fields as $k => $label ) {
			$v = get_post_meta( $post->ID, $k, true );
			echo '<tr><th><label for="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( $k === '_ob_bezirk' || $k === '_ob_kat' ) {
				$list = $k === '_ob_bezirk' ? self::bezirke() : self::kategorien();
				echo '<select name="' . esc_attr( $k ) . '" id="' . esc_attr( $k ) . '"><option value="">–</option>';
				foreach ( $list as $b ) echo '<option ' . selected( $v, $b, false ) . '>' . esc_html( $b ) . '</option>';
				echo '</select>';
			} elseif ( $k === '_ob_von' || $k === '_ob_bis' ) {
				echo '<input type="date" name="' . esc_attr( $k ) . '" id="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
			} elseif ( $k === '_ob_pdf' ) {
				$url = $v ? wp_get_attachment_url( $v ) : '';
				echo '<input type="number" name="_ob_pdf" id="_ob_pdf" value="' . esc_attr( $v ) . '" style="width:110px"> ';
				echo '<button type="button" class="button" id="ob_pdf_btn">PDF wählen</button> ';
				echo $url ? '<a href="' . esc_url( $url ) . '" target="_blank">ansehen</a>' : '';
				echo '<script>jQuery(function($){ $("#ob_pdf_btn").on("click",function(e){e.preventDefault();var f=wp.media({title:"PDF wählen",library:{type:"application/pdf"},multiple:false});f.on("select",function(){$("#_ob_pdf").val(f.state().get("selection").first().id);});f.open();});});</script>';
			} else {
				echo '<input type="text" class="regular-text" name="' . esc_attr( $k ) . '" id="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
			}
			echo '</td></tr>';
		}
		echo '</table><p class="description">Das Beitragsbild wird als Vorschau (Titelseite) angezeigt. Nach „Gültig bis“ wird der Prospekt automatisch ausgeblendet.</p>';
	}

	public static function save_meta( $post_id ) {
		if ( ! isset( $_POST['ob_prospekt_meta_nonce'] ) || ! wp_verify_nonce( $_POST['ob_prospekt_meta_nonce'], 'ob_prospekt_meta' ) ) return;
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) ) return;
		foreach ( array_keys( self::$fields ) as $k ) {
			if ( isset( $_POST[ $k ] ) ) update_post_meta( $post_id, $k, sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) );
		}
	}

	public static function cols( $c ) {
		$c['ob_haendler'] = 'Händler';
		$c['ob_bezirk']   = 'Region';
		$c['ob_gueltig']  = 'Gültig';
		return $c;
	}

	public static function col( $c, $id ) {
		if ( $c === 'ob_haendler' ) echo esc_html( get_post_meta( $id, '_ob_haendler', true ) );
		if ( $c === 'ob_bezirk' ) echo esc_html( get_post_meta( $id, '_ob_bezirk', true ) );
		if ( $c === 'ob_gueltig' ) echo esc_html( self::range( $id ) );
	}

	private static function dfmt( $d ) {
		return $d ? date_i18n( 'd.m.Y', strtotime( $d ) ) : '';
	}

	private static function range( $id ) {
		$von = self::dfmt( get_post_meta( $id, '_ob_von', true ) );
		$bis = self::dfmt( get_post_meta( $id, '_ob_bis', true ) );
		if ( $von && $bis ) return "$von – $bis";
		if ( $bis ) return "bis $bis";
		return $von ? "ab $von" : '';
	}

	/** Täglich: abgelaufene Prospekte auf Entwurf setzen. */
	public static function expire() {
		$ids = get_posts( [
			'post_type' => self::CPT, 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1,
			'meta_query' => [ [ 'key' => '_ob_bis', 'value' => current_time( 'Y-m-d' ), 'compare' => '<', 'type' => 'DATE' ] ],
		] );
		foreach ( $ids as $id ) {
			wp_update_post( [ 'ID' => $id, 'post_status' => 'draft' ] );
		}
	}

	/* ================= Einreichen (Frontend) ================= */

	public static function sc_submit() {
		$o = self::opts();
		ob_start();
		echo self::css();
		if ( isset( $_GET['obp'] ) ) {
			$ok = $_GET['obp'] === 'ok';
			echo '<div class="obp-msg ' . ( $ok ? 'ok' : 'err' ) . '">' . ( $ok
				? 'Danke! Ihr Prospekt wurde eingereicht und wird nach kurzer Prüfung veröffentlicht.'
				: 'Das hat leider nicht geklappt: ' . esc_html( wp_unslash( $_GET['obm'] ?? 'Bitte Angaben prüfen.' ) ) ) . '</div>';
		}
		?>
		<form class="obp-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'ob_prospekt_submit', 'obp_nonce' ); ?>
			<input type="hidden" name="action" value="ob_prospekt_submit">
			<input type="hidden" name="back" value="<?php echo esc_url( get_permalink() ); ?>">
			<div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website <input name="obp_url" tabindex="-1" autocomplete="off"></label></div>
			<label>Name des Geschäfts *<input name="haendler" required maxlength="120"></label>
			<label>Titel des Prospekts *<input name="titel" required maxlength="160" placeholder="z. B. Wochenangebote KW 51"></label>
			<label>Adresse (Straße, PLZ, Ort)<input name="adresse" maxlength="200"></label>
			<div class="obp-row">
				<label>Bundesland / Region *<select name="bezirk" required><option value="">Bitte wählen</option><?php foreach ( self::bezirke() as $b ) echo '<option>' . esc_html( $b ) . '</option>'; ?></select></label>
				<label>Kategorie<select name="kat"><?php foreach ( self::kategorien() as $k ) echo '<option>' . esc_html( $k ) . '</option>'; ?></select></label>
			</div>
			<div class="obp-row">
				<label>Gültig ab *<input type="date" name="von" required></label>
				<label>Gültig bis *<input type="date" name="bis" required></label>
			</div>
			<label>Kurzbeschreibung<textarea name="text" rows="3" maxlength="1000"></textarea></label>
			<label>Prospekt als PDF * <small>(max. <?php echo (int) $o['max_mb']; ?> MB)</small><input type="file" name="pdf" accept="application/pdf" required></label>
			<label>Titelbild (JPG/PNG, optional)<input type="file" name="cover" accept="image/jpeg,image/png,image/webp"></label>
			<label>E-Mail für Rückfragen * <small>(wird nicht veröffentlicht)</small><input type="email" name="email" required></label>
			<label class="obp-check"><input type="checkbox" name="rechte" value="1" required> Ich bestätige, dass ich berechtigt bin, diesen Prospekt zu veröffentlichen, und dass er keine Rechte Dritter verletzt.</label>
			<button type="submit" class="obp-btn">Prospekt einreichen</button>
		</form>
		<?php
		return ob_get_clean();
	}

	public static function handle_submit() {
		$back = esc_url_raw( wp_unslash( $_POST['back'] ?? home_url( '/' ) ) );
		$fail = function ( $m ) use ( $back ) {
			wp_safe_redirect( add_query_arg( [ 'obp' => 'err', 'obm' => rawurlencode( $m ) ], $back ) );
			exit;
		};
		if ( ! isset( $_POST['obp_nonce'] ) || ! wp_verify_nonce( $_POST['obp_nonce'], 'ob_prospekt_submit' ) ) $fail( 'Sitzung abgelaufen, bitte neu laden.' );
		if ( ! empty( $_POST['obp_url'] ) ) $fail( 'Spam erkannt.' );
		if ( empty( $_POST['rechte'] ) ) $fail( 'Bitte die Rechte-Bestätigung ankreuzen.' );

		// einfache Drossel: max. 5 Einreichungen pro IP und Stunde
		$ipkey = 'obp_rl_' . md5( $_SERVER['REMOTE_ADDR'] ?? '' );
		$cnt   = (int) get_transient( $ipkey );
		if ( $cnt >= 5 ) $fail( 'Zu viele Einreichungen. Bitte später erneut versuchen.' );
		set_transient( $ipkey, $cnt + 1, HOUR_IN_SECONDS );

		$p     = wp_unslash( $_POST );
		$email = sanitize_email( $p['email'] ?? '' );
		$von   = sanitize_text_field( $p['von'] ?? '' );
		$bis   = sanitize_text_field( $p['bis'] ?? '' );
		if ( ! is_email( $email ) ) $fail( 'Bitte gültige E-Mail angeben.' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $bis ) || $bis < current_time( 'Y-m-d' ) ) $fail( 'Das Enddatum liegt in der Vergangenheit.' );
		if ( ! in_array( $p['bezirk'] ?? '', self::bezirke(), true ) ) $fail( 'Bitte Bundesland bzw. Region wählen.' );

		$o   = self::opts();
		$pdf = $_FILES['pdf'] ?? null;
		if ( ! $pdf || $pdf['error'] !== UPLOAD_ERR_OK ) $fail( 'PDF fehlt oder Upload fehlgeschlagen.' );
		if ( $pdf['size'] > $o['max_mb'] * MB_IN_BYTES ) $fail( 'Die PDF ist zu groß.' );
		$ft = wp_check_filetype_and_ext( $pdf['tmp_name'], $pdf['name'], [ 'pdf' => 'application/pdf' ] );
		if ( $ft['type'] !== 'application/pdf' ) $fail( 'Bitte eine PDF-Datei hochladen.' );

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$post_id = wp_insert_post( [
			'post_type'    => self::CPT,
			'post_status'  => 'pending',
			'post_title'   => sanitize_text_field( $p['titel'] ?? '' ),
			'post_content' => sanitize_textarea_field( $p['text'] ?? '' ),
		], true );
		if ( is_wp_error( $post_id ) ) $fail( 'Speichern fehlgeschlagen.' );

		$pdf_id = media_handle_upload( 'pdf', $post_id, [], [ 'test_form' => false, 'mimes' => [ 'pdf' => 'application/pdf' ] ] );
		if ( is_wp_error( $pdf_id ) ) {
			wp_delete_post( $post_id, true );
			$fail( 'PDF konnte nicht gespeichert werden.' );
		}
		if ( ! empty( $_FILES['cover']['name'] ) && $_FILES['cover']['error'] === UPLOAD_ERR_OK && $_FILES['cover']['size'] < 5 * MB_IN_BYTES ) {
			$img = media_handle_upload( 'cover', $post_id, [], [ 'test_form' => false, 'mimes' => [ 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ] ] );
			if ( ! is_wp_error( $img ) ) set_post_thumbnail( $post_id, $img );
		}

		$meta = [
			'_ob_haendler' => sanitize_text_field( $p['haendler'] ?? '' ),
			'_ob_adresse'  => sanitize_text_field( $p['adresse'] ?? '' ),
			'_ob_bezirk'   => $p['bezirk'],
			'_ob_kat'      => in_array( $p['kat'] ?? '', self::kategorien(), true ) ? $p['kat'] : 'Sonstiges',
			'_ob_von'      => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $von ) ? $von : '',
			'_ob_bis'      => $bis,
			'_ob_pdf'      => $pdf_id,
			'_ob_kontakt'  => $email,
		];
		foreach ( $meta as $k => $v ) update_post_meta( $post_id, $k, $v );

		if ( $o['notify'] ) {
			wp_mail( $o['notify'], 'Neuer Prospekt eingereicht: ' . $meta['_ob_haendler'],
				"Händler: {$meta['_ob_haendler']}\nRegion: {$meta['_ob_bezirk']}\nGültig: $von – $bis\nKontakt: $email\n\nPrüfen & veröffentlichen:\n" . admin_url( 'post.php?post=' . $post_id . '&action=edit' ) );
		}
		wp_safe_redirect( add_query_arg( 'obp', 'ok', $back ) );
		exit;
	}

	/* ================= Ausgabe ================= */

	private static function haendler_list() {
		$o   = self::opts();
		$out = [];
		foreach ( preg_split( '/\R/', $o['haendler'] ) as $line ) {
			$f = array_map( 'trim', explode( '|', $line ) );
			if ( count( $f ) < 3 || $f[0] === '' || ! preg_match( '#^https?://#', $f[2] ) ) continue;
			$url = $f[2];
			if ( $f[1] !== '' && ctype_digit( $f[1] ) && $o['awin_affid'] ) {
				$url = 'https://www.awin1.com/cread.php?awinmid=' . $f[1] . '&awinaffid=' . $o['awin_affid'] . '&ued=' . rawurlencode( $f[2] );
			}
			$out[] = [ 'name' => $f[0], 'url' => $url, 'logo' => $f[3] ?? '', 'kat' => $f[4] ?? '', 'aff' => $url !== $f[2] ];
		}
		return $out;
	}

	public static function sc_overview( $atts ) {
		$a = shortcode_atts( [ 'einreichen' => '' ], $atts );
		$o = self::opts();
		$bez = sanitize_text_field( wp_unslash( $_GET['bezirk'] ?? '' ) );
		$kat = sanitize_text_field( wp_unslash( $_GET['kat'] ?? '' ) );

		ob_start();
		echo self::css();
		echo '<div class="obp">';

		// --- 2: Händler-Kacheln ---
		$hl = self::haendler_list();
		if ( $hl ) {
			echo '<section class="obp-sec"><h2>Wochenprospekte der großen Händler</h2><p class="obp-lead">Ein Klick führt direkt zum aktuellen Prospekt auf der offiziellen Seite des Händlers.</p><div class="obp-logos">';
			foreach ( $hl as $h ) {
				echo '<a class="obp-logo" href="' . esc_url( $h['url'] ) . '" target="_blank" rel="' . ( $h['aff'] ? 'sponsored ' : '' ) . 'noopener nofollow">';
				echo $h['logo'] ? '<img src="' . esc_url( $h['logo'] ) . '" alt="' . esc_attr( $h['name'] ) . '" loading="lazy">' : '<b class="obp-ini">' . esc_html( mb_strtoupper( mb_substr( $h['name'], 0, 1 ) ) ) . '</b><strong>' . esc_html( $h['name'] ) . '</strong>';
				echo '<span>' . esc_html( $h['kat'] ) . '</span><em>Zum Prospekt ↗</em></a>';
			}
			echo '</div><p class="obp-note">Die Prospekte öffnen sich auf der offiziellen Website des jeweiligen Händlers.</p>';
			if ( array_filter( wp_list_pluck( $hl, 'aff' ) ) ) {
				echo '<p class="obp-note">* Einige Links sind Affiliate-Links. Wenn du darüber einkaufst, erhalten wir eine Provision – für dich ändert sich am Preis nichts.</p>';
			}
			echo '</section>';
		}

		// --- 3: Lokale Prospekte ---
		$mq = [ 'relation' => 'AND', [ 'relation' => 'OR',
			[ 'key' => '_ob_bis', 'value' => current_time( 'Y-m-d' ), 'compare' => '>=', 'type' => 'DATE' ],
			[ 'key' => '_ob_bis', 'compare' => 'NOT EXISTS' ] ] ];
		if ( $bez && in_array( $bez, self::bezirke(), true ) ) $mq[] = [ 'key' => '_ob_bezirk', 'value' => [ $bez, self::ALL ], 'compare' => 'IN' ];
		if ( $kat && in_array( $kat, self::kategorien(), true ) ) $mq[] = [ 'key' => '_ob_kat', 'value' => $kat ];
		$q = new WP_Query( [ 'post_type' => self::CPT, 'post_status' => 'publish', 'posts_per_page' => 48, 'meta_query' => $mq, 'orderby' => 'date', 'order' => 'DESC' ] );

		echo '<section class="obp-sec" id="kiez"><h2>Prospekte aus deiner Region</h2><p class="obp-lead">Angebote von Geschäften und Händlern aus ganz Deutschland – nach Bundesland filtern und direkt hier durchblättern.</p>';
		echo '<form class="obp-filter" method="get"><select name="bezirk"><option value="">Alle Regionen</option>';
		foreach ( self::bezirke() as $b ) echo '<option ' . selected( $bez, $b, false ) . '>' . esc_html( $b ) . '</option>';
		echo '</select><select name="kat"><option value="">Alle Kategorien</option>';
		foreach ( self::kategorien() as $k ) echo '<option ' . selected( $kat, $k, false ) . '>' . esc_html( $k ) . '</option>';
		echo '</select><button class="obp-btn sm">Filtern</button></form>';

		if ( $q->have_posts() ) {
			echo '<div class="obp-grid">';
			while ( $q->have_posts() ) {
				$q->the_post();
				$id  = get_the_ID();
				$img = get_the_post_thumbnail_url( $id, 'medium_large' );
				echo '<a class="obp-card" href="' . esc_url( get_permalink() ) . '">';
				echo '<div class="obp-thumb">' . ( $img ? '<img src="' . esc_url( $img ) . '" alt="" loading="lazy">' : '<span>PDF</span>' ) . '</div>';
				echo '<div class="obp-body"><div class="obp-h">' . esc_html( get_post_meta( $id, '_ob_haendler', true ) ) . '</div>';
				echo '<div class="obp-t">' . esc_html( get_the_title() ) . '</div>';
				echo '<div class="obp-m">' . esc_html( trim( get_post_meta( $id, '_ob_bezirk', true ) . ' · ' . self::range( $id ), ' ·' ) ) . '</div></div></a>';
			}
			echo '</div>';
			wp_reset_postdata();
		} else {
			echo '<div class="obp-emptybox"><strong>' . ( $bez || $kat ? 'Für diese Auswahl gibt es gerade keine Prospekte.' : 'Hier erscheinen bald die Prospekte lokaler Geschäfte.' ) . '</strong>';
			echo '<p>Bäckerei, Späti, Modeladen, Restaurant oder Handwerksbetrieb: Zeigen Sie Ihre Angebote kostenlos den Menschen in Ihrer Region.</p>';
			if ( $a['einreichen'] ) echo '<a class="obp-btn" href="' . esc_url( $a['einreichen'] ) . '">Prospekt kostenlos einreichen</a>';
			echo '</div>';
		}
		if ( $a['einreichen'] && $q->post_count ) {
			echo '<p class="obp-cta">Sie haben ein Geschäft? <a href="' . esc_url( $a['einreichen'] ) . '">Prospekt kostenlos einreichen →</a></p>';
		}
		echo '</section>';

		// --- 1: Partner-Widget ---
		if ( trim( $o['widget_code'] ) ) {
			echo '<section class="obp-sec"><h2>' . esc_html( $o['widget_title'] ) . '</h2><div class="obp-widget">' . $o['widget_code'] . '</div></section>'; // phpcs:ignore -- Admin-Code
		}

		echo '</div>';
		return ob_get_clean();
	}

	/** Einzelansicht: PDF-Viewer + Infos unter dem Inhalt. */
	public static function single_viewer( $content ) {
		if ( ! is_singular( self::CPT ) || ! in_the_loop() || ! is_main_query() ) return $content;
		$id  = get_the_ID();
		$pdf = (int) get_post_meta( $id, '_ob_pdf', true );
		$url = $pdf ? wp_get_attachment_url( $pdf ) : '';
		$h   = self::css() . '<div class="obp-single">';
		$h  .= '<p class="obp-m"><strong>' . esc_html( get_post_meta( $id, '_ob_haendler', true ) ) . '</strong>';
		foreach ( [ get_post_meta( $id, '_ob_adresse', true ), get_post_meta( $id, '_ob_bezirk', true ), self::range( $id ) ] as $x ) {
			if ( $x ) $h .= ' · ' . esc_html( $x );
		}
		$h .= '</p>';
		if ( $url ) {
			$h .= '<div class="obp-viewer"><iframe src="' . esc_url( $url ) . '#view=FitH" title="Prospekt" loading="lazy"></iframe></div>';
			$h .= '<p><a class="obp-btn" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Prospekt als PDF öffnen</a></p>';
		}
		return $h . wpautop( esc_html( wp_strip_all_tags( $content ) ) ) . '</div>';
	}

	private static function css() {
		static $done = false;
		if ( $done ) return '';
		$done = true;
		return '<style>
.obp-sec{margin:0 0 48px}.obp-sec h2{font-size:clamp(22px,2.6vw,28px);font-weight:800;color:#0B1F44;margin:0 0 16px}
.obp-filter{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 20px}.obp-filter select{padding:9px 12px;border:1px solid #CBD5E1;border-radius:10px;background:#fff}
.obp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:18px}
.obp-card{display:block;background:#fff;border:1px solid #E1E8F2;border-radius:14px;overflow:hidden;text-decoration:none!important;color:#0B1F44;transition:transform .15s,box-shadow .15s}
.obp-card:hover{transform:translateY(-3px);box-shadow:0 10px 26px rgba(11,31,68,.14)}
.obp-thumb{aspect-ratio:3/4;background:#EEF3FA;display:flex;align-items:center;justify-content:center;overflow:hidden}.obp-thumb img{width:100%;height:100%;object-fit:cover}.obp-thumb span{font-weight:800;color:#94A3B8;font-size:22px}
.obp-body{padding:12px 14px}.obp-h{font-weight:800;font-size:15px}.obp-t{font-size:14px;color:#334155;margin:2px 0 6px}.obp-m{font-size:13px;color:#5B6678}
.obp-logos{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:14px}
.obp-logo{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;min-height:130px;padding:16px;background:#fff;border:1px solid #E1E8F2;border-radius:14px;text-align:center;text-decoration:none!important;color:#0B1F44}
.obp-logo img{max-height:52px;max-width:120px;object-fit:contain}.obp-logo span{font-size:13px;color:#5B6678}.obp-logo em{font-style:normal;font-weight:700;font-size:13px;color:#1565D8}
.obp-logo:hover{border-color:#1565D8}.obp-ini{display:flex;align-items:center;justify-content:center;width:46px;height:46px;border-radius:50%;background:#0B1F44;color:#D4AF37;font-size:20px}
.obp-lead{margin:-8px 0 18px;color:#5B6678;font-size:15px}
.obp-emptybox{background:linear-gradient(135deg,#0B1F44,#12295A);color:#fff;border-radius:16px;padding:28px}.obp-emptybox strong{font-size:19px;display:block;margin-bottom:6px}.obp-emptybox p{color:#D3E0F5;margin:0 0 16px;max-width:620px}
.obp-note,.obp-empty{font-size:13px;color:#5B6678}.obp-cta{margin-top:16px;font-weight:700}
.obp-btn{display:inline-block;padding:12px 22px;border:0;border-radius:999px;background:#1565D8;color:#fff!important;font-weight:700;text-decoration:none!important;cursor:pointer}.obp-btn.sm{padding:9px 18px}
.obp-form{display:grid;gap:14px;max-width:640px}.obp-form label{display:grid;gap:6px;font-weight:600;font-size:14px;color:#0B1F44}
.obp-form input:not([type=checkbox]),.obp-form select,.obp-form textarea{padding:10px 12px;border:1px solid #CBD5E1;border-radius:10px;font:inherit;background:#fff}
.obp-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}.obp-check{display:flex!important;grid-template-columns:none;gap:10px!important;align-items:flex-start;font-weight:400!important}
.obp-msg{padding:14px 16px;border-radius:10px;margin:0 0 18px}.obp-msg.ok{background:#E7F6EC;color:#14532D}.obp-msg.err{background:#FDECEC;color:#7F1D1D}
.obp-viewer{border:1px solid #E1E8F2;border-radius:12px;overflow:hidden;margin:16px 0}.obp-viewer iframe{width:100%;height:80vh;border:0;display:block}
@media(max-width:600px){.obp-row{grid-template-columns:1fr}.obp-grid{grid-template-columns:repeat(2,1fr)}}
</style>';
	}
}

OB_Prospekte::init();
register_activation_hook( __FILE__, [ 'OB_Prospekte', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'OB_Prospekte', 'deactivate' ] );

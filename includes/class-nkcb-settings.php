<?php
/**
 * Settings page: threshold, texts and appearance of the chat window.
 */

defined( 'ABSPATH' ) || exit;

class NKCB_Settings {

	const OPTION = 'nkcb_settings';
	const PAGE   = 'nkcb-settings';

	private static $defaults = array(
		'threshold' => 60, // Percent, 1 - 100.
		'title'     => 'Pitajte nas',
		'welcome'   => 'Dobro došli! Kako vam možemo pomoći?',
		'placeholder' => 'Vaše pitanje…',
		'fallback'  => 'Nažalost, to ne mogu sa sigurnošću da odgovorim. Molimo, pošaljite nam upit putem kontakt-forme ili nas pozovite — rado ćemo pomoći.',
		'color'     => '#15212c',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function defaults() {
		return self::$defaults;
	}

	/**
	 * The settings, with the defaults filled in.
	 *
	 * @return array<string, mixed>
	 */
	public static function get() {
		return wp_parse_args( (array) get_option( self::OPTION ), self::$defaults );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . NKCB_FAQ::POST_TYPE,
			'Chatbot-Einstellungen',
			'Einstellungen',
			'edit_nkcb_faqs',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	public static function register_setting() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * @param mixed $value Submitted value.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $value ) {
		$value = is_array( $value ) ? $value : array();

		$clean = self::$defaults;

		$clean['threshold'] = isset( $value['threshold'] ) ? max( 1, min( 100, (int) $value['threshold'] ) ) : self::$defaults['threshold'];
		$clean['title']     = isset( $value['title'] ) && '' !== trim( (string) $value['title'] ) ? sanitize_text_field( $value['title'] ) : self::$defaults['title'];
		$clean['fallback']  = isset( $value['fallback'] ) && '' !== trim( (string) $value['fallback'] ) ? wp_kses_post( $value['fallback'] ) : self::$defaults['fallback'];
		$clean['welcome']   = isset( $value['welcome'] ) ? wp_kses_post( $value['welcome'] ) : self::$defaults['welcome'];
		$clean['placeholder'] = isset( $value['placeholder'] ) ? sanitize_text_field( $value['placeholder'] ) : self::$defaults['placeholder'];
		$clean['color']     = isset( $value['color'] ) && preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $value['color'] ) ? strtolower( (string) $value['color'] ) : self::$defaults['color'];

		return $clean;
	}

	public static function page() {
		if ( ! current_user_can( 'edit_nkcb_faqs' ) ) {
			return;
		}

		$settings = self::get();
		$count    = NKCB_FAQ::count();
		?>
		<div class="wrap">
			<h1>Chatbot-Einstellungen</h1>

			<?php if ( ! $count ) : ?>
				<div class="notice notice-warning"><p>Es sind noch keine <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . NKCB_FAQ::POST_TYPE ) ); ?>">Fragen</a> angelegt. Der Chatbot wird auf der Website erst angezeigt, sobald mindestens eine Frage veröffentlicht ist.</p></div>
			<?php endif; ?>

			<form method="post" action="options.php" id="nkcb-settings-form">
				<?php settings_fields( self::PAGE ); ?>

				<h2>Antwortverhalten</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="nkcb-threshold">Ähnlichkeitsfaktor</label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[threshold]" type="number" id="nkcb-threshold" value="<?php echo esc_attr( $settings['threshold'] ); ?>" min="1" max="100" class="small-text"> %
							<p class="description">Wie ähnlich eine Kundenfrage einer gespeicherten Frage sein muss, damit der Chatbot antwortet. Höhere Werte sind strenger. Mit „Frage testen“ unten lässt sich der Wert prüfen.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nkcb-fallback">Antwort ohne Treffer</label></th>
						<td>
							<?php wp_editor( $settings['fallback'], 'nkcb-fallback', array( 'textarea_name' => self::OPTION . '[fallback]', 'textarea_rows' => 4, 'media_buttons' => false, 'teeny' => true ) ); ?>
							<p class="description">Diese Antwort erscheint, wenn keine Frage den Ähnlichkeitsfaktor erreicht.</p>
						</td>
					</tr>
				</table>

				<h2>Chatfenster</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="nkcb-title">Überschrift</label></th>
						<td><input name="<?php echo esc_attr( self::OPTION ); ?>[title]" type="text" id="nkcb-title" value="<?php echo esc_attr( $settings['title'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="nkcb-welcome">Begrüßung</label></th>
						<td>
							<textarea name="<?php echo esc_attr( self::OPTION ); ?>[welcome]" id="nkcb-welcome" rows="2" class="large-text"><?php echo esc_textarea( $settings['welcome'] ); ?></textarea>
							<p class="description">Die erste Nachricht beim Öffnen des Chatfensters.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nkcb-placeholder">Eingabefeld-Text</label></th>
						<td><input name="<?php echo esc_attr( self::OPTION ); ?>[placeholder]" type="text" id="nkcb-placeholder" value="<?php echo esc_attr( $settings['placeholder'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="nkcb-color">Farbe</label></th>
						<td><input name="<?php echo esc_attr( self::OPTION ); ?>[color]" type="color" id="nkcb-color" value="<?php echo esc_attr( $settings['color'] ); ?>"></td>
					</tr>
				</table>

				<?php submit_button( 'Änderungen speichern' ); ?>
			</form>

			<h2>Frage testen</h2>
			<p>Eine Kundenfrage wie in einem Chat eingeben. Der Chatbot zeigt, welche gespeicherte Frage wie gut passt — anhand des aktuell eingetragenen Ähnlichkeitsfaktors.</p>
			<p>
				<input type="text" id="nkcb-test-question" class="regular-text" placeholder="z.&nbsp;B. Koliko košta dostava?">
				<button type="button" class="button button-primary" id="nkcb-test-run">Testen</button>
			</p>
			<div id="nkcb-test-result"></div>
		</div>
		<?php
	}

	public static function assets( $hook ) {
		if ( NKCB_FAQ::POST_TYPE . '_page_' . self::PAGE !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'nkcb-admin',
			NKCB_URL . 'assets/admin.js',
			array(),
			NKCB_VERSION,
			true
		);
		wp_localize_script(
			'nkcb-admin',
			'nkcbAdmin',
			array(
				'endpoint'   => esc_url_raw( rest_url( 'nkcb/v1/test' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'threshold'  => (int) self::get()['threshold'],
				'title'      => __( 'Ähnlichkeit', 'namakom-chatbot' ),
				'question'   => __( 'Gespeicherte Frage', 'namakom-chatbot' ),
				'match'      => __( 'Diese Antwort wird gegeben.', 'namakom-chatbot' ),
				'noMatch'    => __( 'Kein Treffer — der Chatbot zeigt die Antwort ohne Treffer.', 'namakom-chatbot' ),
				'error'      => __( 'Test fehlgeschlagen. Bitte erneut versuchen.', 'namakom-chatbot' ),
				'empty'      => __( 'Bitte eine Frage eingeben.', 'namakom-chatbot' ),
			)
		);
	}
}

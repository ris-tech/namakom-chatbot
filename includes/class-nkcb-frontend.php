<?php
/**
 * Loads the chat window on the public pages.
 */

defined( 'ABSPATH' ) || exit;

class NKCB_Frontend {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue() {
		// The chat window is only useful once there is something to answer.
		if ( ! NKCB_FAQ::count() ) {
			return;
		}

		$settings = self::settings();

		wp_enqueue_script(
			'nkcb-chatbot',
			NKCB_URL . 'assets/chatbot.js',
			array(),
			NKCB_VERSION,
			true
		);

		wp_localize_script(
			'nkcb-chatbot',
			'nkcbChat',
			array(
				'endpoint'    => esc_url_raw( rest_url( 'nkcb/v1/ask' ) ),
				'css'         => esc_url_raw( NKCB_URL . 'assets/chatbot.css?ver=' . NKCB_VERSION ),
				'color'       => $settings['color'],
				'text'        => self::contrast_text( $settings['color'] ),
				'title'       => $settings['title'],
				'welcome'     => $settings['welcome'],
				'placeholder' => $settings['placeholder'],
				'openLabel'    => __( 'Otvori chat', 'namakom-chatbot' ),
				'closeLabel'   => __( 'Zatvori chat', 'namakom-chatbot' ),
				'sendLabel'    => __( 'Pošalji', 'namakom-chatbot' ),
				'suggestLabel' => __( 'Možda vam neko od ovih pitanja može pomoći:', 'namakom-chatbot' ),
				'error'        => __( 'Izvinite, došlo je do greške. Pokušajte ponovo.', 'namakom-chatbot' ),
			)
		);
	}

	private static function settings() {
		$settings            = NKCB_Settings::get();
		$settings['welcome'] = nkcb_format_text( $settings['welcome'] );
		$settings['title']   = wp_strip_all_tags( $settings['title'] );
		return $settings;
	}

	/**
	 * White or black text depending on the brightness of the chosen color.
	 *
	 * @param string $hex A #rrggbb color.
	 * @return string
	 */
	private static function contrast_text( $hex ) {
		$hex = ltrim( $hex, '#' );
		$r   = hexdec( substr( $hex, 0, 2 ) );
		$g   = hexdec( substr( $hex, 2, 2 ) );
		$b   = hexdec( substr( $hex, 4, 2 ) );
		$luma = ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255;

		return $luma > 0.6 ? '#1a1a1a' : '#ffffff';
	}
}

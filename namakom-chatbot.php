<?php
/**
 * Plugin Name:       Namakom Chatbot
 * Description:       FAQ-Chatbot: Fragen und Antworten werden im Backend gepflegt, Kundenfragen über einen Ähnlichkeitsfaktor der passenden Antwort zugeordnet.
 * Version:           1.4.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Text Domain:       namakom-chatbot
 */

defined( 'ABSPATH' ) || exit;

define( 'NKCB_VERSION', '1.4.0' );
define( 'NKCB_DIR', plugin_dir_path( __FILE__ ) );
define( 'NKCB_URL', plugin_dir_url( __FILE__ ) );

require_once NKCB_DIR . 'includes/class-nkcb-matcher.php';
require_once NKCB_DIR . 'includes/class-nkcb-faq.php';
require_once NKCB_DIR . 'includes/class-nkcb-settings.php';
require_once NKCB_DIR . 'includes/class-nkcb-rest.php';
require_once NKCB_DIR . 'includes/class-nkcb-frontend.php';

NKCB_FAQ::init();
NKCB_Settings::init();
NKCB_REST::init();
NKCB_Frontend::init();

/**
 * Automatic updates from the GitHub repository.
 *
 * Load the update checker only once (another plugin might already include it),
 * then point it at the repository. New versions are published as GitHub
 * releases/tags that match the version in this file's header.
 */
if ( ! class_exists( 'YahnisElsts\\PluginUpdateChecker\\v6\\PucFactory' ) ) {
	require_once NKCB_DIR . 'includes/lib/plugin-update-checker/plugin-update-checker.php';
}

\YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
	'https://github.com/ris-tech/namakom-chatbot',
	__FILE__,
	'namakom-chatbot'
);

/**
 * Grants the FAQ capabilities to administrators on activation.
 *
 * Custom post types do not receive their capabilities automatically, so
 * without this the menu would be hidden even for administrators.
 */
register_activation_hook(
	__FILE__,
	static function () {
		$role = get_role( 'administrator' );

		if ( ! $role ) {
			return;
		}

		$caps = get_post_type_capabilities(
			(object) array(
				'capability_type' => array( 'nkcb_faq', 'nkcb_faqs' ),
				'map_meta_cap'    => true,
				'capabilities'    => array(),
			)
		);

		foreach ( $caps as $cap ) {
			$role->add_cap( $cap );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		$role = get_role( 'administrator' );

		if ( ! $role ) {
			return;
		}

		$caps = get_post_type_capabilities(
			(object) array(
				'capability_type' => array( 'nkcb_faq', 'nkcb_faqs' ),
				'map_meta_cap'    => true,
				'capabilities'    => array(),
			)
		);

		foreach ( $caps as $cap ) {
			$role->remove_cap( $cap );
		}
	}
);

/**
 * Turns stored text (an answer or a chat message from the settings) into safe HTML.
 *
 * @param string $text Text as entered in the backend.
 * @return string
 */
function nkcb_format_text( $text ) {
	return make_clickable( wpautop( wp_kses_post( $text ) ) );
}

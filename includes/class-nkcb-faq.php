<?php
/**
 * Custom post type for the chatbot questions and answers.
 */

defined( 'ABSPATH' ) || exit;

class NKCB_FAQ {

	const POST_TYPE = 'nkcb_faq';
	const VARIANTS  = '_nkcb_variants';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ) );
		add_action( 'edit_form_after_title', array( __CLASS__, 'answer_hint' ) );
		add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
	}

	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'               => 'Chatbot-Fragen',
					'singular_name'      => 'Frage',
					'menu_name'          => 'Chatbot',
					'add_new'            => 'Neue Frage',
					'add_new_item'       => 'Neue Frage erstellen',
					'edit_item'          => 'Frage bearbeiten',
					'new_item'           => 'Neue Frage',
					'view_item'          => 'Frage ansehen',
					'search_items'       => 'Fragen durchsuchen',
					'not_found'          => 'Keine Fragen gefunden.',
					'not_found_in_trash' => 'Keine Fragen im Papierkorb.',
					'all_items'          => 'Alle Fragen',
				),
				'description'  => 'Fragen und Antworten des Chatbots',
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => false, // The menu is added in menu().
				'show_in_rest' => false,
				'has_archive'  => false,
				'rewrite'      => false,
				'query_var'    => false,
				'menu_icon'    => 'dashicons-format-chat',
				'capability_type' => array( 'nkcb_faq', 'nkcb_faqs' ),
				'map_meta_cap' => true,
				'supports'     => array( 'title', 'editor' ),
			)
		);
	}

	public static function menu() {
		add_menu_page(
			'Chatbot',
			'Chatbot',
			'edit_nkcb_faqs',
			'edit.php?post_type=' . self::POST_TYPE,
			'',
			'dashicons-format-chat',
			26
		);
		add_submenu_page(
			'edit.php?post_type=' . self::POST_TYPE,
			'Alle Fragen',
			'Alle Fragen',
			'edit_nkcb_faqs',
			'edit.php?post_type=' . self::POST_TYPE
		);
		add_submenu_page(
			'edit.php?post_type=' . self::POST_TYPE,
			'Neue Frage',
			'Neue Frage',
			'edit_nkcb_faqs',
			'post-new.php?post_type=' . self::POST_TYPE
		);
	}

	public static function add_meta_boxes() {
		add_meta_box(
			'nkcb_variants',
			'Weitere Formulierungen (optional)',
			array( __CLASS__, 'variants_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function variants_box( $post ) {
		wp_nonce_field( 'nkcb_variants', 'nkcb_variants_nonce' );
		$value = get_post_meta( $post->ID, self::VARIANTS, true );

		echo '<p class="description">Eine Formulierung pro Zeile. Der Chatbot vergleicht jede mit der Kundenfrage. Synonyme und andere Schreibweisen (z.&nbsp;B. "Koja je vaša adresa?" / "Gde se nalazite?") verbessern das Ergebnis.</p>';
		echo '<textarea name="nkcb_variants" rows="5" class="large-text" style="max-width:100%;">' . esc_textarea( $value ) . '</textarea>';
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['nkcb_variants_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nkcb_variants_nonce'] ), 'nkcb_variants' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_nkcb_faq', $post_id ) ) {
			return;
		}

		$lines  = isset( $_POST['nkcb_variants'] ) ? sanitize_textarea_field( wp_unslash( $_POST['nkcb_variants'] ) ) : '';
		$variants = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $lines ) as $line ) {
			$line = trim( $line );

			if ( '' !== $line ) {
				$variants[] = $line;
			}
		}

		if ( $variants ) {
			update_post_meta( $post_id, self::VARIANTS, implode( "\n", $variants ) );
		} else {
			delete_post_meta( $post_id, self::VARIANTS );
		}
	}

	public static function title_placeholder( $title ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen instanceof WP_Screen && self::POST_TYPE === $screen->post_type ) {
			return 'Frage eingeben';
		}

		return $title;
	}

	public static function answer_hint( $post ) {
		if ( self::POST_TYPE === $post->post_type ) {
			echo '<p style="margin-top:-0.5em;color:#646970;">Antwort, die der Chatbot gibt. Links werden automatisch verlinkt.</p>';
		}
	}

	public static function updated_messages( $messages ) {
		global $post_ID;

		$messages[ self::POST_TYPE ] = array(
			1  => 'Frage gespeichert.',
			4  => 'Frage gespeichert.',
			6  => 'Frage veröffentlicht.',
			7  => 'Frage gespeichert.',
			8  => 'Frage übermittelt.',
			10 => 'Frage-Entwurf aktualisiert.',
		);

		return $messages;
	}

	public static function columns( $columns ) {
		return array(
			'cb'      => isset( $columns['cb'] ) ? $columns['cb'] : '<input type="checkbox" />',
			'title'   => 'Frage',
			'answer'  => 'Antwort',
			'date'    => 'Datum',
		);
	}

	public static function column_content( $column, $post_id ) {
		if ( 'answer' === $column ) {
			$content = get_post_field( 'post_content', $post_id );
			echo wp_trim_words( wp_strip_all_tags( $content ), 20, '…' );
		}
	}

	/**
	 * Every published entry: ID => question plus its variants.
	 *
	 * @return array<int, string[]>
	 */
	public static function entries() {
		$posts   = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'numberposts'    => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$entries = array();

		foreach ( $posts as $post ) {
			$texts = array( $post->post_title );

			$variants = get_post_meta( $post->ID, self::VARIANTS, true );

			foreach ( preg_split( '/\r\n|\r|\n/', $variants ) as $line ) {
				$line = trim( $line );

				if ( '' !== $line ) {
					$texts[] = $line;
				}
			}

			$entries[ $post->ID ] = $texts;
		}

		return $entries;
	}

	/**
	 * Answer of one entry, as safe HTML.
	 *
	 * @param int $id Entry ID.
	 * @return string
	 */
	public static function answer( $id ) {
		return nkcb_format_text( get_post_field( 'post_content', $id ) );
	}

	/**
	 * Number of published entries.
	 *
	 * @return int
	 */
	public static function count() {
		$counts = wp_count_posts( self::POST_TYPE );

		return (int) ( $counts->publish ?? 0 );
	}
}

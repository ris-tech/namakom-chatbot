<?php
/**
 * REST endpoints: the public /ask used by the chat window, and the /test used
 * by the settings page to preview the matching.
 */

defined( 'ABSPATH' ) || exit;

class NKCB_REST {

	const NS = 'nkcb/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/ask',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ask' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'question' => array(
						'required'          => true,
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => array( __CLASS__, 'sanitize_question' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_nkcb_faqs' );
				},
				'args'                => array(
					'question' => array(
						'required'          => true,
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => array( __CLASS__, 'sanitize_question' ),
					),
				),
			)
		);
	}

	/**
	 * @param mixed           $value   Submitted value.
	 * @param WP_REST_Request $request Request.
	 * @param string          $param   Parameter name.
	 * @return string
	 */
	public static function sanitize_question( $value, $request, $param ) {
		return wp_strip_all_tags( (string) $value );
	}

	/**
	 * Below this similarity no questions are suggested at all, to avoid
	 * offering completely unrelated entries.
	 */
	const SUGGEST_MIN = 0.3;

	/**
	 * How many similar questions are offered when nothing matches.
	 */
	const SUGGEST_LIMIT = 3;

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ask( $request ) {
		$question = trim( $request->get_param( 'question' ) );

		if ( '' === $question ) {
			return new WP_Error( 'nkcb_empty', 'Empty question.', array( 'status' => 400 ) );
		}

		$question = mb_substr( $question, 0, 500 );
		$settings = NKCB_Settings::get();
		$matcher  = new NKCB_Matcher( NKCB_FAQ::entries() );
		$matches  = $matcher->rank( $question, self::SUGGEST_LIMIT + 1 );

		if ( $matches ) {
			$top    = $matches[0];
			$passed = round( $top['score'] * 100 ) >= (int) $settings['threshold'];

			if ( $passed ) {
				return rest_ensure_response(
					array(
						'found'       => true,
						'score'       => (int) round( $top['score'] * 100 ),
						'answer'      => NKCB_FAQ::answer( $top['id'] ),
						'suggestions' => array(),
					)
				);
			}

			$suggestions = array();

			foreach ( $matches as $match ) {
				if ( count( $suggestions ) >= self::SUGGEST_LIMIT || $match['score'] < self::SUGGEST_MIN ) {
					break;
				}

				$suggestions[] = array(
					'id'    => (int) $match['id'],
					'text'  => get_the_title( $match['id'] ),
					'score' => (int) round( $match['score'] * 100 ),
				);
			}

			return rest_ensure_response(
				array(
					'found'       => false,
					'score'       => (int) round( $top['score'] * 100 ),
					'answer'      => nkcb_format_text( $settings['fallback'] ),
					'suggestions' => $suggestions,
				)
			);
		}

		return rest_ensure_response(
			array(
				'found'       => false,
				'score'       => 0,
				'answer'      => nkcb_format_text( $settings['fallback'] ),
				'suggestions' => array(),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function test( $request ) {
		$question = trim( $request->get_param( 'question' ) );

		if ( '' === $question ) {
			return new WP_Error( 'nkcb_empty', 'Empty question.', array( 'status' => 400 ) );
		}

		$matcher = new NKCB_Matcher( NKCB_FAQ::entries() );
		$results = array();

		foreach ( $matcher->rank( mb_substr( $question, 0, 500 ), 8 ) as $match ) {
			$results[] = array(
				'title' => get_the_title( $match['id'] ),
				'phrase' => $match['phrase'],
				'score' => (int) round( $match['score'] * 100 ),
			);
		}

		return rest_ensure_response( $results );
	}
}

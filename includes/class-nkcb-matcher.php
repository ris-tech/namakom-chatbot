<?php
/**
 * Compares a customer's question with the stored questions.
 *
 * Both sides are reduced to plain lower-case Latin words: Cyrillic is transliterated,
 * diacritics are removed and ijekavian forms are folded into ekavian ones. That makes
 * "Колико кошта?", "Koliko košta?" and "koliko kosta" the same question. The words are
 * then matched individually, tolerating different endings and typing errors.
 */

defined( 'ABSPATH' ) || exit;

class NKCB_Matcher {

	/**
	 * Function words, greetings and courtesy phrases in their folded (ASCII) form.
	 * They say nothing about the topic of a question and are left out of the comparison.
	 */
	const STOPWORDS = 'a ali bez bi bih bila bili bilo bio bismo biste biti bude cao ce cemo ces cete cu da dal dan do dobar dobro ga hocu hteo htela hvala i ih ili im interesuje iz ja je jel jer jeste jesu joj ju jutro k ka kod kroz l li me mene mi mogu moguce molim moze mozemo mozete mu na nam nama nas nasa nase nasem nasi nasih nasim nasoj nasu o od on ona one oni ono ova ovaj ovo pa po postovani postovanje pozdrav preko prema pri s sa sam se si smo ste su ta taj te tebe ti to u vam vama vas vasa vase vasem vasi vasih vasim vasoj vasu vece vi za zanima zdravo zeleo zelela zelim';

	/**
	 * Serbian Cyrillic letters and Latin letters with diacritics => ASCII.
	 */
	const LETTERS = array(
		'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'ђ' => 'dj', 'е' => 'e', 'ж' => 'z', 'з' => 'z', 'и' => 'i',
		'ј' => 'j', 'к' => 'k', 'л' => 'l', 'љ' => 'lj', 'м' => 'm', 'н' => 'n', 'њ' => 'nj', 'о' => 'o', 'п' => 'p', 'р' => 'r',
		'с' => 's', 'т' => 't', 'ћ' => 'c', 'у' => 'u', 'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'c', 'џ' => 'dz', 'ш' => 's',
		'А' => 'a', 'Б' => 'b', 'В' => 'v', 'Г' => 'g', 'Д' => 'd', 'Ђ' => 'dj', 'Е' => 'e', 'Ж' => 'z', 'З' => 'z', 'И' => 'i',
		'Ј' => 'j', 'К' => 'k', 'Л' => 'l', 'Љ' => 'lj', 'М' => 'm', 'Н' => 'n', 'Њ' => 'nj', 'О' => 'o', 'П' => 'p', 'Р' => 'r',
		'С' => 's', 'Т' => 't', 'Ћ' => 'c', 'У' => 'u', 'Ф' => 'f', 'Х' => 'h', 'Ц' => 'c', 'Ч' => 'c', 'Џ' => 'dz', 'Ш' => 's',
		'č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'dj',
		'Č' => 'c', 'Ć' => 'c', 'Š' => 's', 'Ž' => 'z', 'Đ' => 'dj',
	);

	/**
	 * Words of every stored phrasing, grouped by entry.
	 *
	 * @var array<int, array<int, string[]>>
	 */
	private $phrases = array();

	/**
	 * Original text of every stored phrasing, parallel to $phrases.
	 *
	 * @var array<int, string[]>
	 */
	private $labels = array();

	/**
	 * Weight of every stored word: the fewer entries use a word, the more it says about a question.
	 *
	 * @var array<string, float>
	 */
	private $weights = array();

	/**
	 * Weight of a word that occurs in no stored question.
	 *
	 * @var float
	 */
	private $unknown_weight;

	/**
	 * @param array<int, string[]> $entries Entry ID => phrasings of the question.
	 */
	public function __construct( array $entries ) {
		$usage = array();

		foreach ( $entries as $id => $texts ) {
			$used = array();

			foreach ( $texts as $text ) {
				$words = self::tokenize( $text );

				if ( $words ) {
					$this->phrases[ $id ][] = $words;
					$this->labels[ $id ][]  = $text;
					$used                  += array_flip( $words );
				}
			}

			foreach ( $used as $word => $unused ) {
				$usage[ $word ] = ( $usage[ $word ] ?? 0 ) + 1;
			}
		}

		$total = count( $this->phrases );

		foreach ( $usage as $word => $count ) {
			$this->weights[ $word ] = log( ( $total + 1 ) / ( $count + 1 ) ) + 1;
		}

		$this->unknown_weight = log( $total + 1 ) + 1;
	}

	/**
	 * Returns the entries most similar to a question, best first.
	 *
	 * @param string $question The customer's question.
	 * @param int    $limit    Maximum number of entries.
	 * @return array<int, array{id: int, score: float, phrase: string}> Score between 0 and 1.
	 */
	public function rank( $question, $limit = 5 ) {
		$query = self::tokenize( $question );

		if ( ! $query || ! $this->phrases ) {
			return array();
		}

		$similarities  = array(); // Query word => stored word => similarity.
		$query_weights = array();
		$covered       = array(); // Stored word => similarity to the closest query word.

		foreach ( $query as $word ) {
			$similarities[ $word ]  = array();
			$query_weights[ $word ] = $this->unknown_weight;
			$closest                = 0.0;

			foreach ( $this->weights as $stored => $weight ) {
				$similarity = self::word_similarity( $word, (string) $stored );

				if ( $similarity <= 0 ) {
					continue;
				}

				$similarities[ $word ][ $stored ] = $similarity;
				$covered[ $stored ]               = max( $covered[ $stored ] ?? 0.0, $similarity );

				// A word counts as much as the stored word it resembles most.
				if ( $similarity > $closest ) {
					$closest                = $similarity;
					$query_weights[ $word ] = $weight;
				}
			}
		}

		$results = array();

		foreach ( $this->phrases as $id => $phrases ) {
			$best = array( 'id' => $id, 'score' => 0.0, 'phrase' => '' );

			foreach ( $phrases as $index => $words ) {
				$score = $this->score( $words, $similarities, $query_weights, $covered );

				if ( $score > $best['score'] ) {
					$best['score']  = $score;
					$best['phrase'] = $this->labels[ $id ][ $index ];
				}
			}

			if ( $best['score'] > 0 ) {
				$results[] = $best;
			}
		}

		usort(
			$results,
			static function ( $a, $b ) {
				return array( $b['score'], $a['id'] ) <=> array( $a['score'], $b['id'] );
			}
		);

		return array_slice( $results, 0, $limit );
	}

	/**
	 * Similarity between the query and one stored phrasing.
	 *
	 * Two shares are measured: how much of the customer's question is found in the stored
	 * one, and how much of the stored question is found in the customer's. Customers both
	 * write long messages around a stored question and type just a keyword or two of it,
	 * so the larger share counts four times as much as the smaller one (weighted harmonic
	 * mean). The smaller share still has to be there: one common word is not a match.
	 *
	 * @param string[] $words         Words of the stored phrasing.
	 * @param array    $similarities  Query word => stored word => similarity.
	 * @param array    $query_weights Query word => weight.
	 * @param array    $covered       Stored word => similarity to the closest query word.
	 * @return float
	 */
	private function score( array $words, array $similarities, array $query_weights, array $covered ) {
		$query_found = 0.0;

		foreach ( $query_weights as $query_word => $weight ) {
			$closest = 0.0;

			foreach ( $words as $word ) {
				$closest = max( $closest, $similarities[ $query_word ][ $word ] ?? 0.0 );
			}

			$query_found += $weight * $closest;
		}

		$phrase_found = 0.0;
		$phrase_total = 0.0;

		foreach ( $words as $word ) {
			$phrase_found += $this->weights[ $word ] * ( $covered[ $word ] ?? 0.0 );
			$phrase_total += $this->weights[ $word ];
		}

		$query_share  = $query_found / array_sum( $query_weights );
		$phrase_share = $phrase_found / $phrase_total;
		$larger       = max( $query_share, $phrase_share );
		$smaller      = min( $query_share, $phrase_share );

		return $smaller > 0 ? 5 * $larger * $smaller / ( $larger + 4 * $smaller ) : 0.0;
	}

	/**
	 * Splits a text into the distinct words that are compared.
	 *
	 * @param string $text Any text.
	 * @return string[]
	 */
	public static function tokenize( $text ) {
		static $stopwords = null;

		if ( null === $stopwords ) {
			$stopwords = array_flip( explode( ' ', self::STOPWORDS ) );
		}

		$words   = preg_split( '/[^a-z0-9]+/', self::fold( $text ), -1, PREG_SPLIT_NO_EMPTY );
		$content = array();

		foreach ( $words as $word ) {
			if ( ! isset( $stopwords[ $word ] ) ) {
				$content[] = $word;
			}
		}

		// A greeting such as "Dobar dan" consists of nothing else, so it is kept as it is.
		if ( ! $content ) {
			$content = $words;
		}

		$tokens = array();

		foreach ( $content as $word ) {
			// Ijekavian => ekavian: cijena => cena, gdje => gde, vrijeme => vreme.
			$tokens[ preg_replace( '/i?je/', 'e', $word ) ] = true;
		}

		return array_map( 'strval', array_keys( $tokens ) );
	}

	/**
	 * Lower-cases a text and reduces it to ASCII letters.
	 *
	 * @param string $text Any text.
	 * @return string
	 */
	public static function fold( $text ) {
		return strtolower( remove_accents( strtr( (string) $text, self::LETTERS ) ) );
	}

	/**
	 * Similarity of two folded words, between 0 (different) and 1 (identical).
	 *
	 * @param string $a First word.
	 * @param string $b Second word.
	 * @return float
	 */
	public static function word_similarity( $a, $b ) {
		if ( $a === $b ) {
			return 1.0;
		}

		// Numbers and codes such as "a4" or "2xl" only match exactly.
		if ( $a[0] !== $b[0] || false !== strpbrk( $a . $b, '0123456789' ) ) {
			return 0.0;
		}

		$short = min( strlen( $a ), strlen( $b ) );
		$long  = max( strlen( $a ), strlen( $b ) );
		$stem  = 0;

		while ( $stem < $short && $a[ $stem ] === $b[ $stem ] ) {
			++$stem;
		}

		$similarity = 0.0;

		// The same word with another ending: cena / cenama, isporuka / isporucujete.
		// A short common stem only allows short endings.
		if ( $stem >= 3 && $long - $stem <= ( $stem >= 5 ? $stem : 3 ) ) {
			$similarity = 0.6 + 0.4 * $stem / $long;
		}

		// Typing errors: one wrong letter, two in longer words.
		if ( $short >= 4 && $long - $short <= 2 ) {
			$errors = levenshtein( $a, $b );

			if ( $errors <= ( $long >= 7 ? 2 : 1 ) ) {
				$similarity = max( $similarity, 1 - $errors / $long );
			}
		}

		return $similarity;
	}
}

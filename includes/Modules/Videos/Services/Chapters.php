<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Videos\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads chapters from `00:00 Title` lines in a video's description, so there is nothing else to fill in.
 */
final class Chapters {

	/**
	 * Fewer lines than this are a time mentioned in passing, not chapters.
	 */
	private const MINIMUM = 2;

	private const MAX_TITLE = 100;

	/**
	 * @param string $description The description, plain text or HTML.
	 * @param int    $duration    Video length in seconds, 0 when unknown. Later lines are dropped.
	 * @return list<array{start:int, title:string}> Empty when the description holds no chapters.
	 */
	public static function parse( string $description, int $duration = 0 ): array {
		$text = (string) preg_replace( '~<br\s*/?>|</(?:p|div|li|h[1-6])>~i', "\n", $description );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		$chapters = array();
		$last     = -1;

		foreach ( preg_split( '/\R/u', $text ) ?: array() as $line ) {
			if ( 1 !== preg_match( '/^[\s\-–—•*]*[(\[]?(?:(\d{1,2}):)?(\d{1,2}):(\d{2})[)\]]?[\s\-–—:.|]+(\S.*)$/u', $line, $m ) ) {
				continue;
			}

			$hours   = (int) $m[1];
			$minutes = (int) $m[2];
			$seconds = (int) $m[3];
			if ( $seconds > 59 || ( '' !== $m[1] && $minutes > 59 ) ) {
				continue;
			}

			$start = $hours * 3600 + $minutes * 60 + $seconds;
			if ( $start <= $last || ( $duration > 0 && $start >= $duration ) ) {
				continue;
			}

			$last       = $start;
			$chapters[] = array(
				'start' => $start,
				'title' => mb_substr( trim( $m[4] ), 0, self::MAX_TITLE ),
			);
		}

		return count( $chapters ) >= self::MINIMUM ? $chapters : array();
	}
}

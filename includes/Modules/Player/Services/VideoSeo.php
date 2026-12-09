<?php
/**
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

namespace PlugixaVideo\Modules\Player\Services;

use PlugixaVideo\Modules\Videos\PostType;
use PlugixaVideo\Modules\Videos\Services\Chapters;
use PlugixaVideo\Modules\Videos\Services\VideoService;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What search engines read: `VideoObject` data on each video page, and a video sitemap.
 *
 * NO FILE ADDRESS IS GIVEN OUT, only the embed page. A local video's playlist link is signed and
 * expires, and a restricted video's address is what the access check protects. The one exception is a free
 * video linked from elsewhere as a plain MP4, whose address is public already.
 *
 * Google requires a thumbnail: a video without a poster is left out rather than sent incomplete.
 */
final class VideoSeo {

	/** Sitemap tags whose value is an address (escaped with esc_url(), the rest with esc_xml()). */
	private const URL_TAGS = array( 'thumbnail_loc', 'player_loc', 'content_loc' );

	private const QUERY_VAR = 'plvx_video_sitemap';

	private const PER_FILE = 1000;

	/** The limits of Google's video sitemap. */
	private const MAX_DESCRIPTION = 2048;

	private const MAX_DURATION = 28800;

	public function __construct( private readonly VideoService $videos ) {}

	public function register(): void {
		add_action( 'init', array( $this, 'add_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'wp_head', array( $this, 'print_schema' ) );
		add_action( 'template_redirect', array( $this, 'serve_sitemap' ), 0 );
		add_filter( 'robots_txt', array( $this, 'robots' ), 10, 2 );
	}

	public function add_rules(): void {
		add_rewrite_rule( '^video-sitemap\.xml$', 'index.php?' . self::QUERY_VAR . '=index', 'top' );
		add_rewrite_rule( '^video-sitemap-([0-9]+)\.xml$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * @param string[] $vars
	 * @return string[]
	 */
	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	public function print_schema(): void {
		if ( ! is_singular( PostType::NAME ) ) {
			return;
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post || ! self::listable( $post ) ) {
			return;
		}

		$schema = $this->schema( $post );
		if ( null !== $schema ) {
			wp_print_inline_script_tag( (string) wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP ), array( 'type' => 'application/ld+json' ) );
		}
	}

	/**
	 * The `VideoObject` of a video, or null when it has no poster.
	 *
	 * @return array<string, mixed>|null
	 */
	public function schema( WP_Post $post ): ?array {
		$card = $this->videos->card( $post );

		if ( '' === $card['poster'] ) {
			return null;
		}

		$schema = array(
			'@context'             => 'https://schema.org',
			'@type'                => 'VideoObject',
			'name'                 => $card['title'],
			'description'          => self::description( $card ),
			'thumbnailUrl'         => array( $card['poster'] ),
			'uploadDate'           => $card['date'],
			'embedUrl'             => self::embed_url( $post ),
			'isAccessibleForFree'  => 'free' === $card['access'],
			'interactionStatistic' => array(
				'@type'                => 'InteractionCounter',
				'interactionType'      => array( '@type' => 'WatchAction' ),
				'userInteractionCount' => $card['views'],
			),
		);

		if ( $card['duration'] > 0 ) {
			$schema['duration'] = 'PT' . $card['duration'] . 'S';
		}

		$file = self::public_file( $post, $card );
		if ( '' !== $file ) {
			$schema['contentUrl'] = $file;
		}

		$clips = self::clips( $post, $card );
		if ( array() !== $clips ) {
			$schema['hasPart'] = $clips;
		}

		/**
		 * Filter a video's structured data. Return null to print none, for an SEO plugin that writes its own.
		 *
		 * @param array<string, mixed>|null $schema The VideoObject.
		 * @param WP_Post                   $post   The video.
		 */
		return apply_filters( 'plugixa_video_schema', $schema, $post );
	}

	/**
	 * Print a sitemap file and stop, on a request for one.
	 */
	public function serve_sitemap(): void {
		$file = (string) get_query_var( self::QUERY_VAR );

		if ( '' === $file ) {
			return;
		}

		// A site asking not to be indexed publishes no sitemap.
		if ( ! get_option( 'blog_public' ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		if ( 'index' === $file ) {
			$this->print_index();
		} else {
			$this->print_videos( absint( $file ) );
		}
		exit;
	}

	/**
	 * Advertise the sitemap, so the owner has nothing to submit.
	 */
	public function robots( string $output, bool $is_public ): string {
		return $is_public ? rtrim( $output ) . "\nSitemap: " . home_url( '/video-sitemap.xml' ) . "\n" : $output;
	}

	public function index_xml(): string {
		ob_start();
		$this->print_index();

		return (string) ob_get_clean();
	}

	public function videos_xml( int $file ): string {
		ob_start();
		$this->print_videos( $file );

		return (string) ob_get_clean();
	}

	/**
	 * Every value is escaped where it is printed: addresses with esc_url(), text with esc_xml().
	 */
	private function print_index(): void {
		$files = (int) ceil( $this->video_count() / self::PER_FILE );

		echo '<?xml version="1.0" encoding="UTF-8"?>' . "
" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "
";
		for ( $file = 1; $file <= $files; $file++ ) {
			echo '<sitemap><loc>' . esc_url( home_url( '/video-sitemap-' . $file . '.xml' ) ) . "</loc></sitemap>
";
		}
		echo '</sitemapindex>' . "
";
	}

	private function print_videos( int $file ): void {
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "
"
			. '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "
";

		$posts = $this->page_of_videos( max( 1, $file ) )->posts;
		$this->videos->prime( $posts );

		foreach ( $posts as $post ) {
			$entry = $post instanceof WP_Post ? $this->video_entry( $post ) : null;
			if ( null === $entry ) {
				continue;
			}

			echo '<url><loc>' . esc_url( $entry['loc'] ) . '</loc><video:video>';
			foreach ( $entry['tags'] as $tag => $value ) {
				echo '<video:' . esc_xml( $tag ) . '>'
					. ( in_array( $tag, self::URL_TAGS, true ) ? esc_url( $value ) : esc_xml( $value ) )
					. '</video:' . esc_xml( $tag ) . '>';
			}
			echo "</video:video></url>
";
		}

		echo '</urlset>' . "
";
	}

	/**
	 * One video's sitemap entry, as RAW values (escaped when printed), or null without a poster.
	 *
	 * @return array{loc:string, tags:array<string, string>}|null
	 */
	private function video_entry( WP_Post $post ): ?array {
		$card = $this->videos->card( $post );

		if ( '' === $card['poster'] ) {
			return null;
		}

		$tags = array(
			'thumbnail_loc'         => $card['poster'],
			'title'                 => wp_strip_all_tags( $card['title'] ),
			'description'           => self::description( $card ),
			'player_loc'            => self::embed_url( $post ),
			'publication_date'      => $card['date'],
			'view_count'            => (string) $card['views'],
			'requires_subscription' => 'free' === $card['access'] ? 'no' : 'yes',
		);

		if ( $card['duration'] > 0 && $card['duration'] <= self::MAX_DURATION ) {
			$tags['duration'] = (string) $card['duration'];
		}

		$file = self::public_file( $post, $card );
		if ( '' !== $file ) {
			$tags['content_loc'] = $file;
		}

		return array(
			'loc'  => $card['permalink'],
			'tags' => $tags,
		);
	}

	/**
	 * get_post_embed_url() without its page-path lookup: that is one query per call (a whole
	 * sitemap file of them), and it guards against a PAGE at "<permalink>/embed", which a video's
	 * permalink cannot have. Same address otherwise, through the same core filter.
	 */
	private static function embed_url( WP_Post $post ): string {
		$permalink = (string) get_permalink( $post );
		$embed     = get_option( 'permalink_structure' )
			? trailingslashit( $permalink ) . user_trailingslashit( 'embed' )
			: add_query_arg( array( 'embed' => 'true' ), $permalink );

		/** This filter is documented in wp-includes/embed.php */
		return sanitize_url( (string) apply_filters( 'post_embed_url', $embed, $post ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter, applied as get_post_embed_url() applies it.
	}

	/**
	 * How many videos the sitemap lists: one id-only query, not a page of full posts.
	 */
	private function video_count(): int {
		return (int) ( new \WP_Query( array( 'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => false ) + self::listed() ) )->found_posts;
	}

	private function page_of_videos( int $page ): \WP_Query {
		return new \WP_Query(
			array(
				'posts_per_page' => self::PER_FILE,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			) + self::listed()
		);
	}

	/**
	 * Which videos a sitemap lists: public, without a password.
	 *
	 * @return array<string, mixed>
	 */
	private static function listed(): array {
		return array(
			'post_type'    => PostType::NAME,
			'post_status'  => 'publish',
			'has_password' => false,
		);
	}

	/**
	 * Chapters as `Clip` items. YouTube and Vimeo videos have none: their player is not ours, so a
	 * chapter link could not open at its moment.
	 *
	 * @param array<string, mixed> $card
	 * @return list<array<string, mixed>>
	 */
	private static function clips( WP_Post $post, array $card ): array {
		if ( in_array( $card['source'], array( 'youtube', 'vimeo' ), true ) ) {
			return array();
		}

		$duration = (int) $card['duration'];
		$chapters = Chapters::parse( $post->post_content, $duration );
		$clips    = array();

		foreach ( $chapters as $i => $chapter ) {
			$end  = $chapters[ $i + 1 ]['start'] ?? $duration;
			$clip = array(
				'@type'       => 'Clip',
				'name'        => $chapter['title'],
				'startOffset' => $chapter['start'],
				'url'         => add_query_arg( 't', $chapter['start'], $card['permalink'] ),
			);

			$clips[] = $end > 0 ? $clip + array( 'endOffset' => $end ) : $clip;
		}

		return $clips;
	}

	private static function listable( WP_Post $post ): bool {
		return 'publish' === $post->post_status && '' === $post->post_password;
	}

	/**
	 * @param array<string, mixed> $card
	 */
	private static function description( array $card ): string {
		$text = trim( wp_strip_all_tags( (string) $card['excerpt'] ) );

		return mb_substr( '' === $text ? wp_strip_all_tags( (string) $card['title'] ) : $text, 0, self::MAX_DESCRIPTION );
	}

	/**
	 * @param array<string, mixed> $card
	 */
	private static function public_file( WP_Post $post, array $card ): string {
		if ( 'free' !== $card['access'] || 'mp4' !== $card['source'] ) {
			return '';
		}

		$url = (string) get_post_meta( $post->ID, PostType::META_URL, true );

		// The site's own uploads play through a signed route, which expires.
		return str_starts_with( $url, 'http' ) && ! str_starts_with( $url, rest_url() ) ? $url : '';
	}
}

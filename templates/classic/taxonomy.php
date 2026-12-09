<?php
/**
 * Video category or tag page for classic themes: the theme's header and footer around the content of
 * templates/block/taxonomy.html (title, description, video grid), the same file block themes use.
 *
 * A theme overrides this with `plugixa-video/taxonomy.php` (or `plugixa-video/taxonomy-plvx_category.php`).
 * Some themes open <main> in header.php, so this file only prints a <div>.
 *
 * @package PlugixaVideo
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<div class="plvx-classic-archive">
	<?php echo wp_kses( \PlugixaVideo\Modules\Player\Services\Templates::classic_taxonomy_content(), \PlugixaVideo\Core\Security\Markup::view_tags() ); ?>
</div>
<?php
get_footer();

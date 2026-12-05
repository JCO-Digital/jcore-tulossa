<?php
/**
 * The page on a classic theme (no block templates): the mode's Global Content, or the default
 * content, in the theme's global styles where it has them.
 *
 * @package Jcore\Tulossa
 *
 * @var string $mode coming_soon or maintenance (set by Gate::serve()).
 */

use Jcore\Tulossa\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
	<style>
		.jcore-tulossa-page {
			margin: 0;
			font-family: var(--wp--preset--font-family--body, system-ui, sans-serif);
			text-align: center;
		}

		.jcore-tulossa-page .custom-logo {
			max-width: 160px;
			height: auto;
		}
	</style>
</head>
<body <?php body_class( 'jcore-tulossa' ); ?>>
<?php wp_body_open(); ?>
<main class="jcore-tulossa-page">
	<?php echo Content::html( $mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered blocks. ?>
</main>
<?php wp_footer(); ?>
</body>
</html>

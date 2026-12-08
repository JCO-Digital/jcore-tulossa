<?php
/**
 * The launch countdown: the time left until the launch time in the settings, counted down by
 * view.js. Nothing without a launch time, or once it has passed.
 *
 * @package Jcore\Tulossa
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content.
 * @var WP_Block $block      Block instance.
 */

use Jcore\Tulossa\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$launch = Settings::launch_timestamp();
if ( ! $launch || $launch <= time() ) {
	return;
}

$left  = $launch - time();
$units = array(
	array( (string) intdiv( $left, DAY_IN_SECONDS ), __( 'days', 'jcore-tulossa' ) ),
	array( sprintf( '%02d', intdiv( $left % DAY_IN_SECONDS, HOUR_IN_SECONDS ) ), __( 'hours', 'jcore-tulossa' ) ),
	array( sprintf( '%02d', intdiv( $left % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ) ), __( 'minutes', 'jcore-tulossa' ) ),
	array( sprintf( '%02d', $left % MINUTE_IN_SECONDS ), __( 'seconds', 'jcore-tulossa' ) ),
);
?>
<div
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core.
	echo get_block_wrapper_attributes(
		array(
			'class'                     => 'jcore-tulossa-countdown',
			// Seconds left by the server's clock: the visitor's clock may be wrong.
			'data-jcore-tulossa-left'   => (string) $left,
			'data-jcore-tulossa-launch' => (string) $launch,
		)
	);
	?>
>
	<ol class="jcore-tulossa-countdown__units" aria-hidden="true">
		<?php foreach ( $units as $unit ) : ?>
			<li class="jcore-tulossa-countdown__unit">
				<span class="jcore-tulossa-countdown__number"><?php echo esc_html( $unit[0] ); ?></span>
				<span class="jcore-tulossa-countdown__label"><?php echo esc_html( $unit[1] ); ?></span>
			</li>
		<?php endforeach; ?>
	</ol>
	<p class="jcore-tulossa-countdown__sr">
		<?php
		/* translators: %s: date and time the site opens, e.g. 1 March 2027 9:00. */
		echo esc_html( sprintf( __( 'Opens on %s.', 'jcore-tulossa' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $launch ) ) );
		?>
	</p>
</div>

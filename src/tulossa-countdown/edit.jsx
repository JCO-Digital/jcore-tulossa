import { __ } from '@wordpress/i18n';
import { useBlockProps } from '@wordpress/block-editor';

/**
 * In the editor: the same units the page shows, with dashes for the numbers.
 *
 * @return {Element} Element to render.
 */
export default function Edit() {
	const units = [
		__( 'days', 'jcore-tulossa' ),
		__( 'hours', 'jcore-tulossa' ),
		__( 'minutes', 'jcore-tulossa' ),
		__( 'seconds', 'jcore-tulossa' ),
	];

	return (
		<div { ...useBlockProps( { className: 'jcore-tulossa-countdown' } ) }>
			<ol className="jcore-tulossa-countdown__units">
				{ units.map( ( unit ) => (
					<li key={ unit } className="jcore-tulossa-countdown__unit">
						<span className="jcore-tulossa-countdown__number">
							–
						</span>
						<span className="jcore-tulossa-countdown__label">
							{ unit }
						</span>
					</li>
				) ) }
			</ol>
			<p className="jcore-tulossa-countdown__note">
				{ __(
					'Counts down to the launch time set in Settings → Tulossa. Hidden when none is set.',
					'jcore-tulossa'
				) }
			</p>
		</div>
	);
}

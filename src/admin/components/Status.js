import {
	Card,
	CardBody,
	CardHeader,
	ExternalLink,
	Notice,
	RadioControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import TimeControl from './TimeControl';

/**
 * The mode, the launch and closing times and links to the page itself.
 *
 * @param {Object}   props
 * @param {Object}   props.settings The settings being edited.
 * @param {Object}   props.saved    The settings as saved.
 * @param {Function} props.onChange Called with the changed settings.
 *
 * @return {Element} Element to render.
 */
export default function Status( { settings, saved, onChange } ) {
	const forced = settings.forced_mode;
	const modes = [
		{
			value: 'off',
			label: __( 'Off: the site is open', 'jcore-tulossa' ),
		},
		{
			value: 'coming_soon',
			label: __(
				'Coming soon: visitors see the coming soon page',
				'jcore-tulossa'
			),
		},
		{
			value: 'maintenance',
			label: __(
				'Maintenance: visitors see the maintenance page, search engines are asked to come back later',
				'jcore-tulossa'
			),
		},
	];
	const pages = [
		[ 'coming_soon', __( 'Coming soon page', 'jcore-tulossa' ) ],
		[ 'maintenance', __( 'Maintenance page', 'jcore-tulossa' ) ],
	];

	return (
		<Card>
			<CardHeader>
				<h2>{ __( 'Status', 'jcore-tulossa' ) }</h2>
			</CardHeader>
			<CardBody>
				{ forced && (
					<Notice status="warning" isDismissible={ false }>
						{ sprintf(
							/* translators: %s: the mode, e.g. maintenance. */
							__(
								'JCORE_TULOSSA_MODE in wp-config.php sets the mode to "%s" in this environment. The setting below is used where the constant is not set.',
								'jcore-tulossa'
							),
							forced
						) }
					</Notice>
				) }
				<RadioControl
					label={ __( 'Mode', 'jcore-tulossa' ) }
					selected={ settings.mode }
					options={ modes }
					onChange={ ( mode ) => onChange( { mode } ) }
				/>
				{ saved.mode !== 'off' && settings.mode === 'off' && (
					<p className="description">
						{ __(
							'Saving opens the site to everyone.',
							'jcore-tulossa'
						) }
					</p>
				) }

				<TimeControl
					id="jcore-tulossa-launch"
					label={ __( 'Launch time', 'jcore-tulossa' ) }
					help={ sprintf(
						/* translators: %s: the site's time zone, e.g. Europe/Helsinki. */
						__(
							'The site opens by itself at this time (%s). The countdown block counts down to it. Leave empty to open the site by hand.',
							'jcore-tulossa'
						),
						settings.timezone
					) }
					value={ settings.launch }
					onChange={ ( launch ) => onChange( { launch } ) }
					setText={ __( 'Set launch time', 'jcore-tulossa' ) }
					unsetLabel={ __(
						'Launch time: not set. Set launch time',
						'jcore-tulossa'
					) }
					/* translators: %s: the launch time. */
					changeLabel={ __(
						'Launch time: %s. Change',
						'jcore-tulossa'
					) }
					clearLabel={ __(
						'Clear the launch time',
						'jcore-tulossa'
					) }
				/>
				<TimeControl
					id="jcore-tulossa-close"
					label={ __( 'Closing time', 'jcore-tulossa' ) }
					help={ sprintf(
						/* translators: %s: the site's time zone, e.g. Europe/Helsinki. */
						__(
							'The site is open until this time (%s), then closes by itself and visitors see the coming soon page. Leave empty to close the site by hand.',
							'jcore-tulossa'
						),
						settings.timezone
					) }
					value={ settings.close }
					onChange={ ( close ) => onChange( { close } ) }
					setText={ __( 'Set closing time', 'jcore-tulossa' ) }
					unsetLabel={ __(
						'Closing time: not set. Set closing time',
						'jcore-tulossa'
					) }
					/* translators: %s: the closing time. */
					changeLabel={ __(
						'Closing time: %s. Change',
						'jcore-tulossa'
					) }
					clearLabel={ __(
						'Clear the closing time',
						'jcore-tulossa'
					) }
				/>
				{ settings.close && settings.mode !== 'off' && (
					<p className="description">
						{ __(
							'The site is closed already. Set the mode to Off to keep it open until the closing time.',
							'jcore-tulossa'
						) }
					</p>
				) }

				<h3>{ __( 'The page', 'jcore-tulossa' ) }</h3>
				<p>
					{ __(
						'Each page is a private page, marked “Coming soon page” and “Maintenance page” in Pages. Edit and translate it like any page; the template sets the layout around it. A deleted page is created again with the default content.',
						'jcore-tulossa'
					) }
				</p>
				<ul className="jcore-tulossa-admin__pages">
					{ pages.map( ( [ mode, label ] ) => (
						<li key={ mode }>
							<strong>{ label }</strong>
							<ExternalLink
								href={ settings.pages[ mode ].preview }
							>
								{ __( 'Preview', 'jcore-tulossa' ) }
							</ExternalLink>
							{ settings.pages[ mode ].content && (
								<a href={ settings.pages[ mode ].content }>
									{ __( 'Edit page', 'jcore-tulossa' ) }
								</a>
							) }
							{ settings.pages[ mode ].template && (
								<a href={ settings.pages[ mode ].template }>
									{ __( 'Edit template', 'jcore-tulossa' ) }
								</a>
							) }
						</li>
					) ) }
				</ul>
			</CardBody>
		</Card>
	);
}

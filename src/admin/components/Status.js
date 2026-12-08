import {
	BaseControl,
	Button,
	Card,
	CardBody,
	CardHeader,
	DateTimePicker,
	Dropdown,
	ExternalLink,
	Notice,
	RadioControl,
} from '@wordpress/components';
import { format, getSettings } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';

/**
 * The launch time is stored as the site's local time, "YYYY-MM-DDTHH:mm".
 *
 * @param {string|null} value The picker's value, "YYYY-MM-DDTHH:mm:ss", or null.
 *
 * @return {string} The value to store, or ''.
 */
const toLaunch = ( value ) => ( value ? value.slice( 0, 16 ) : '' );

/**
 * Whether the site shows times in 12-hour format: an "a" or "A" in its time format
 * (Settings → General) that isn't escaped. The same test as the post editor's scheduling:
 * reversed, an escaping backslash comes after the character.
 *
 * @return {boolean} Whether it does.
 */
const is12Hour = () =>
	/a(?!\\)/i.test(
		getSettings()
			.formats.time.toLowerCase()
			.replace( /\\\\/g, '' )
			.split( '' )
			.reverse()
			.join( '' )
	);

/**
 * The launch time as the site shows dates and times (Settings → General).
 *
 * @param {string} launch "YYYY-MM-DDTHH:mm".
 *
 * @return {string} The date and time.
 */
const formatLaunch = ( launch ) => {
	const { formats } = getSettings();
	return format( `${ formats.date } ${ formats.time }`, launch );
};

/**
 * The mode, the launch time and links to the page itself.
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

				<BaseControl
					__nextHasNoMarginBottom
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
				>
					<div className="jcore-tulossa-admin__launch">
						{ /* A button's label would replace its text (the time), so
						the name says both, and the help is linked to it. */ }
						<Dropdown
							popoverProps={ { placement: 'bottom-start' } }
							renderToggle={ ( { isOpen, onToggle } ) => (
								<Button
									id="jcore-tulossa-launch"
									variant="secondary"
									onClick={ onToggle }
									aria-expanded={ isOpen }
									aria-label={
										settings.launch
											? sprintf(
													/* translators: %s: the launch time. */
													__(
														'Launch time: %s. Change',
														'jcore-tulossa'
													),
													formatLaunch(
														settings.launch
													)
											  )
											: __(
													'Launch time: not set. Set launch time',
													'jcore-tulossa'
											  )
									}
									aria-describedby="jcore-tulossa-launch__help"
									__next40pxDefaultSize
								>
									{ settings.launch
										? formatLaunch( settings.launch )
										: __(
												'Set launch time',
												'jcore-tulossa'
										  ) }
								</Button>
							) }
							renderContent={ () => (
								<DateTimePicker
									currentDate={ settings.launch || null }
									onChange={ ( value ) =>
										onChange( {
											launch: toLaunch( value ),
										} )
									}
									is12Hour={ is12Hour() }
									startOfWeek={
										getSettings().l10n.startOfWeek
									}
								/>
							) }
						/>
						{ settings.launch && (
							<Button
								variant="tertiary"
								onClick={ () => onChange( { launch: '' } ) }
								aria-label={ __(
									'Clear the launch time',
									'jcore-tulossa'
								) }
								__next40pxDefaultSize
							>
								{ __( 'Clear', 'jcore-tulossa' ) }
							</Button>
						) }
					</div>
				</BaseControl>

				<h3>{ __( 'The page', 'jcore-tulossa' ) }</h3>
				<p>
					{ settings.maailma
						? __(
								'The content of each page is a Global Content post (tulossa and tulossa-maintenance). Edit the text there; translate it there too on a multilingual site.',
								'jcore-tulossa'
						  )
						: __(
								'Activate JCORE Maailma to edit the pages’ content as Global Content. Until then they show a default text.',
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
									{ __( 'Edit content', 'jcore-tulossa' ) }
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

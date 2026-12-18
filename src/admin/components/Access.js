import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	SelectControl,
	TextareaControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Who sees the real site while it is closed, and which paths stay open.
 *
 * @param {Object}   props
 * @param {Object}   props.settings The settings being edited.
 * @param {Function} props.onChange Called with the changed settings.
 *
 * @return {Element} Element to render.
 */
export default function Access( { settings, onChange } ) {
	const capabilities = [
		{
			value: 'manage_options',
			label: __( 'Administrators', 'jcore-tulossa' ),
		},
		{
			value: 'edit_others_posts',
			label: __( 'Editors and up', 'jcore-tulossa' ),
		},
		{
			value: 'edit_posts',
			label: __( 'Contributors and up', 'jcore-tulossa' ),
		},
		{
			value: 'read',
			label: __( 'Every logged-in user', 'jcore-tulossa' ),
		},
	];
	// A capability set in code (or by an older version) stays selectable.
	if ( ! capabilities.some( ( c ) => c.value === settings.capability ) ) {
		capabilities.push( {
			value: settings.capability,
			label: settings.capability,
		} );
	}

	const ips = settings.ips ? settings.ips.split( '\n' ) : [];
	const yourIp = settings.your_ip;
	const addYourIp = () =>
		onChange( { ips: [ ...ips, yourIp ].join( '\n' ) } );

	return (
		<Card>
			<CardHeader>
				<h2>{ __( 'Who sees the site', 'jcore-tulossa' ) }</h2>
			</CardHeader>
			<CardBody>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Logged-in users', 'jcore-tulossa' ) }
					help={ __(
						'These users see the real site while it is closed. Others see the page.',
						'jcore-tulossa'
					) }
					value={ settings.capability }
					options={ capabilities }
					onChange={ ( capability ) => onChange( { capability } ) }
				/>
				{ ( settings.signup_caps || [] ).includes(
					settings.capability
				) && (
					<Notice
						className="jcore-tulossa-admin__warning"
						status="warning"
						isDismissible={ false }
					>
						{ __(
							'Anyone can create an account on this site, and new accounts have this access: anyone who signs up sees the real site. Choose a stricter group, or turn off registration while the site is closed.',
							'jcore-tulossa'
						) }
					</Notice>
				) }

				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'IP addresses', 'jcore-tulossa' ) }
					help={ __(
						'One per line: an address (192.0.2.5) or a range (192.0.2.0/24, 2001:db8::/32). Visitors from these see the real site.',
						'jcore-tulossa'
					) }
					rows={ 4 }
					value={ settings.ips }
					onChange={ ( value ) => onChange( { ips: value } ) }
				/>
				{ yourIp && settings.ip_is_proxy && (
					<Notice
						className="jcore-tulossa-admin__warning"
						status="warning"
						isDismissible={ false }
					>
						{ sprintf(
							/* translators: %s: the address the site sees for the user. */
							__(
								'The site sees your address as %s, which looks like the address of a proxy, CDN or load balancer rather than your own. Every visitor coming through it would have the same address, so allowing it would open the site to everyone. Ask the host to pass the visitor’s real address to WordPress.',
								'jcore-tulossa'
							),
							yourIp
						) }
					</Notice>
				) }
				{ yourIp &&
					! settings.ip_is_proxy &&
					! ips.includes( yourIp ) && (
						<Button variant="link" onClick={ addYourIp }>
							{ sprintf(
								/* translators: %s: the user's IP address. */
								__( 'Add your address (%s)', 'jcore-tulossa' ),
								yourIp
							) }
						</Button>
					) }

				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Open paths', 'jcore-tulossa' ) }
					help={ __(
						'One per line, with the pages below it: /privacy-policy keeps that page open, /wp-json/jcore-kauppa a plugin’s REST callbacks. Search, feeds and the front page stay closed. The admin and login are always open; the REST API only to those who see the site.',
						'jcore-tulossa'
					) }
					rows={ 4 }
					value={ settings.paths }
					onChange={ ( paths ) => onChange( { paths } ) }
				/>
			</CardBody>
		</Card>
	);
}

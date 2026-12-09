import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { speak } from '@wordpress/a11y';
import { dateI18n, getSettings } from '@wordpress/date';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

const PATH = '/jcore-tulossa/v1/links';

/**
 * A Unix time as a date in the site's format, or a dash.
 *
 * @param {number} time Unix time, 0 for none.
 *
 * @return {string} The date.
 */
const date = ( time ) =>
	time ? dateI18n( getSettings().formats.date, time * 1000 ) : '–';

/**
 * When a link expires, in words.
 *
 * @param {Object} link The link.
 *
 * @return {string} Expired, the date, or Never.
 */
const expiry = ( link ) => {
	if ( link.expired ) {
		return __( 'Expired', 'jcore-tulossa' );
	}
	return link.expires ? date( link.expires ) : __( 'Never', 'jcore-tulossa' );
};

/**
 * Client preview links: create one, copy its address (shown once), revoke it.
 *
 * @param {Object}   props
 * @param {Function} props.onError Called with an error message.
 *
 * @return {Element} Element to render.
 */
export default function PreviewLinks( { onError } ) {
	const [ links, setLinks ] = useState( null );
	const [ name, setName ] = useState( '' );
	const [ days, setDays ] = useState( '30' );
	const [ busy, setBusy ] = useState( false );
	const [ created, setCreated ] = useState( null );
	const [ copied, setCopied ] = useState( false );
	const urlRef = useRef( null );

	useEffect( () => {
		apiFetch( { path: PATH } )
			.then( setLinks )
			.catch( ( e ) => onError( e.message ) );
	}, [ onError ] );

	const create = ( event ) => {
		event.preventDefault();
		setBusy( true );
		apiFetch( {
			path: PATH,
			method: 'POST',
			data: { name, days: Number( days ) },
		} )
			.then( ( response ) => {
				setLinks( response.links );
				setCreated( response.url );
				setCopied( false );
				setName( '' );
			} )
			.catch( ( e ) => onError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const revoke = ( link ) => {
		if (
			// eslint-disable-next-line no-alert -- A plain confirmation is enough here.
			! window.confirm(
				__(
					'Revoke this link? Anyone using it sees the page again.',
					'jcore-tulossa'
				)
			)
		) {
			return;
		}
		apiFetch( { path: `${ PATH }/${ link.id }`, method: 'DELETE' } )
			.then( setLinks )
			.catch( ( e ) => onError( e.message ) );
	};

	// The clipboard is only there on https (or localhost). Without it, or if
	// copying fails, the link is selected so it can be copied by hand.
	const selectUrl = () => {
		const doc = urlRef.current.ownerDocument;
		const selection = doc.defaultView.getSelection();
		const range = doc.createRange();
		range.selectNodeContents( urlRef.current );
		selection.removeAllRanges();
		selection.addRange( range );
		const message = __(
			'Could not copy. The link is selected: copy it with Ctrl+C or Cmd+C.',
			'jcore-tulossa'
		);
		onError( message );
		speak( message, 'assertive' );
	};
	const copy = () => {
		if ( ! window.navigator.clipboard ) {
			selectUrl();
			return;
		}
		window.navigator.clipboard
			.writeText( created )
			.then( () => {
				setCopied( true );
				speak( __( 'Link copied.', 'jcore-tulossa' ) );
			} )
			.catch( selectUrl );
	};

	const durations = [
		{ value: '7', label: __( '7 days', 'jcore-tulossa' ) },
		{ value: '30', label: __( '30 days', 'jcore-tulossa' ) },
		{ value: '90', label: __( '90 days', 'jcore-tulossa' ) },
		{ value: '0', label: __( 'Until revoked', 'jcore-tulossa' ) },
	];

	return (
		<Card>
			<CardHeader>
				<h2>{ __( 'Preview links', 'jcore-tulossa' ) }</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'A preview link lets someone without an account, such as a client, see the real site while it is closed. Their browser remembers it for up to 30 days, or until the link expires or is revoked.',
						'jcore-tulossa'
					) }
				</p>

				<form
					className="jcore-tulossa-admin__new-link"
					onSubmit={ create }
				>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Who is it for', 'jcore-tulossa' ) }
						value={ name }
						onChange={ setName }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Works for', 'jcore-tulossa' ) }
						value={ days }
						options={ durations }
						onChange={ setDays }
					/>
					<Button
						type="submit"
						variant="secondary"
						isBusy={ busy }
						disabled={ busy || ! name.trim() }
						__next40pxDefaultSize
					>
						{ __( 'Create link', 'jcore-tulossa' ) }
					</Button>
				</form>

				{ created && (
					<Notice
						status="success"
						onRemove={ () => setCreated( null ) }
					>
						<p>
							{ __(
								'Copy the link now: it is not shown again.',
								'jcore-tulossa'
							) }
						</p>
						<p className="jcore-tulossa-admin__url">
							<code ref={ urlRef }>{ created }</code>{ ' ' }
							<Button
								variant="secondary"
								size="small"
								onClick={ copy }
							>
								{ copied
									? __( 'Copied', 'jcore-tulossa' )
									: __( 'Copy', 'jcore-tulossa' ) }
							</Button>
						</p>
					</Notice>
				) }

				{ ! links && <Spinner /> }
				{ links && links.length > 0 && (
					<table className="widefat striped jcore-tulossa-admin__links">
						<thead>
							<tr>
								<th scope="col">
									{ __( 'For', 'jcore-tulossa' ) }
								</th>
								<th scope="col">
									{ __( 'Created', 'jcore-tulossa' ) }
								</th>
								<th scope="col">
									{ __( 'Expires', 'jcore-tulossa' ) }
								</th>
								<th scope="col">
									{ __( 'Last used', 'jcore-tulossa' ) }
								</th>
								<th scope="col">
									<span className="screen-reader-text">
										{ __( 'Actions', 'jcore-tulossa' ) }
									</span>
								</th>
							</tr>
						</thead>
						<tbody>
							{ links.map( ( link ) => (
								<tr key={ link.id }>
									<th scope="row">{ link.name }</th>
									<td>{ date( link.created ) }</td>
									<td>{ expiry( link ) }</td>
									<td>{ date( link.last_used ) }</td>
									<td>
										<Button
											variant="link"
											isDestructive
											onClick={ () => revoke( link ) }
											aria-label={ sprintf(
												/* translators: %s: who the link is for. */
												__(
													'Revoke the link for %s',
													'jcore-tulossa'
												),
												link.name
											) }
										>
											{ __( 'Revoke', 'jcore-tulossa' ) }
										</Button>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
			</CardBody>
		</Card>
	);
}

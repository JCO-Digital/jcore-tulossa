import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import Access from './components/Access';
import PreviewLinks from './components/PreviewLinks';
import Status from './components/Status';

const PATH = '/jcore-tulossa/v1/settings';

/**
 * Brings the admin bar badge up to date after a save: the bar is drawn when the page loads,
 * and the settings save without a reload.
 *
 * @param {Object|undefined} state The badge's texts from the server: title, closed, toggle.
 */
const updateAdminBar = ( state ) => {
	const node = document.getElementById( 'wp-admin-bar-jcore-tulossa' );
	if ( ! node || ! state ) {
		return;
	}
	node.classList.toggle( 'is-on', state.closed );
	node.classList.toggle( 'is-off', ! state.closed );
	const title = node.querySelector( ':scope > .ab-item' );
	if ( title ) {
		title.textContent = state.title;
	}
	const toggle = node.querySelector(
		'#wp-admin-bar-jcore-tulossa-toggle > .ab-item'
	);
	if ( toggle && state.toggle ) {
		toggle.textContent = state.toggle;
	}
};

/**
 * The settings screen: the mode, launch and closing times, who sees the real site, and the client
 * preview links. Settings save with the button; links are created and revoked at once.
 *
 * @return {Element} Element to render.
 */
export default function App() {
	const [ saved, setSaved ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const showError = useCallback(
		( text ) => setNotice( { status: 'error', text } ),
		[]
	);

	useEffect( () => {
		apiFetch( { path: PATH } )
			.then( ( settings ) => {
				setSaved( settings );
				setDraft( settings );
			} )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [] );

	if ( ! draft ) {
		return (
			<div className="wrap jcore-tulossa-admin">
				<h1>{ __( 'JCORE Tulossa', 'jcore-tulossa' ) }</h1>
				{ notice ? (
					<Notice status={ notice.status } isDismissible={ false }>
						{ notice.text }
					</Notice>
				) : (
					<Spinner />
				) }
			</div>
		);
	}

	const keys = [ 'mode', 'capability', 'launch', 'close', 'ips', 'paths' ];
	const dirty = keys.some( ( key ) => draft[ key ] !== saved[ key ] );
	const change = ( changes ) => setDraft( { ...draft, ...changes } );

	const save = () => {
		const data = {};
		keys.forEach( ( key ) => {
			if ( draft[ key ] !== saved[ key ] ) {
				data[ key ] = draft[ key ];
			}
		} );
		setSaving( true );
		setNotice( null );
		apiFetch( { path: PATH, method: 'POST', data } )
			.then( ( settings ) => {
				setSaved( settings );
				setDraft( settings );
				updateAdminBar( settings.admin_bar );
				setNotice( {
					status: 'success',
					text: __( 'Settings saved.', 'jcore-tulossa' ),
				} );
			} )
			.catch( ( e ) => setNotice( { status: 'error', text: e.message } ) )
			.finally( () => setSaving( false ) );
	};

	return (
		<div className="wrap jcore-tulossa-admin">
			<h1>{ __( 'JCORE Tulossa', 'jcore-tulossa' ) }</h1>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<Status settings={ draft } saved={ saved } onChange={ change } />
			<Access settings={ draft } onChange={ change } />
			<div className="jcore-tulossa-admin__save">
				<Button
					variant="primary"
					isBusy={ saving }
					disabled={ ! dirty || saving }
					onClick={ save }
					__next40pxDefaultSize
				>
					{ __( 'Save settings', 'jcore-tulossa' ) }
				</Button>
				{ dirty && (
					<Button
						variant="tertiary"
						disabled={ saving }
						onClick={ () => setDraft( saved ) }
						__next40pxDefaultSize
					>
						{ __( 'Discard changes', 'jcore-tulossa' ) }
					</Button>
				) }
			</div>
			<PreviewLinks onError={ showError } />
		</div>
	);
}

/**
 * "Preview the coming soon page" in the editor's Preview menu, on the Global Content posts of
 * the page (tulossa, tulossa-maintenance and their translations). Global Content has no page
 * of its own, so WordPress offers no preview for it; this one saves the changes as an
 * autosave, like the normal preview, and opens the page with them.
 */
import { useDispatch, useSelect } from '@wordpress/data';
import { PluginPreviewMenuItem, store as editorStore } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import { Path, SVG } from '@wordpress/primitives';

// The "opens in a new tab" arrow of core's own "Preview in new tab".
const external = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d="M19.5 4.5h-7V6h4.44l-5.97 5.97 1.06 1.06L18 7.06v4.44h1.5v-7Zm-13 1a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-3H17v3a.5.5 0 0 1-.5.5h-10a.5.5 0 0 1-.5-.5v-10a.5.5 0 0 1 .5-.5h3V5.5h-3Z" />
	</SVG>
);

const config = window.jcoreTulossaPreview || {};

/**
 * The page a Global Content post is the content of, from its slug ("tulossa",
 * "tulossa-maintenance", or either with a number a translation may get).
 *
 * @param {string} slug The post's slug, or its title before it has one.
 *
 * @return {string|null} coming_soon, maintenance, or null.
 */
const modeOf = ( slug ) => {
	if ( /^tulossa-maintenance(-\d+)?$/.test( slug ) ) {
		return 'maintenance';
	}
	if ( /^tulossa(-\d+)?$/.test( slug ) ) {
		return 'coming_soon';
	}
	return null;
};

/**
 * The menu item.
 *
 * @return {Element|null} Element to render.
 */
function PreviewItem() {
	const { postId, slug, autosaveable } = useSelect( ( select ) => {
		const store = select( editorStore );
		return {
			postId: store.getCurrentPostId(),
			slug:
				store.getEditedPostAttribute( 'slug' ) ||
				store.getEditedPostAttribute( 'title' ) ||
				'',
			autosaveable: store.isEditedPostAutosaveable(),
		};
	}, [] );
	const { autosave } = useDispatch( editorStore );
	const mode = modeOf( slug );
	if ( ! mode || ! config.url ) {
		return null;
	}

	const open = async () => {
		// Open the tab in the click itself: one opened after the save is blocked as a pop-up.
		const tab = window.open( '', 'jcore-tulossa-preview' );
		if ( autosaveable ) {
			await autosave( { isPreview: true } );
		}
		const url = new window.URL( config.url );
		url.searchParams.set( config.modeArg, mode );
		url.searchParams.set( config.postArg, String( postId ) );
		if ( tab ) {
			tab.location.href = url.toString();
		} else {
			window.location.href = url.toString();
		}
	};

	return (
		<PluginPreviewMenuItem icon={ external } onClick={ open }>
			{ mode === 'maintenance'
				? __( 'Preview the maintenance page', 'jcore-tulossa' )
				: __( 'Preview the coming soon page', 'jcore-tulossa' ) }
		</PluginPreviewMenuItem>
	);
}

if ( PluginPreviewMenuItem ) {
	registerPlugin( 'jcore-tulossa-preview', { render: PreviewItem } );
}

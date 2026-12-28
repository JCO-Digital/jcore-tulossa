import {
	BaseControl,
	Button,
	DateTimePicker,
	Dropdown,
} from '@wordpress/components';
import { format, getSettings } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';

/**
 * A time is stored as the site's local time, "YYYY-MM-DDTHH:mm".
 *
 * @param {string|null} value The picker's value, "YYYY-MM-DDTHH:mm:ss", or null.
 *
 * @return {string} The value to store, or ''.
 */
const toStored = ( value ) => ( value ? value.slice( 0, 16 ) : '' );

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
 * A time as the site shows dates and times (Settings → General).
 *
 * @param {string} time "YYYY-MM-DDTHH:mm".
 *
 * @return {string} The date and time.
 */
const formatTime = ( time ) => {
	const { formats } = getSettings();
	return format( `${ formats.date } ${ formats.time }`, time );
};

/**
 * A date and time in the settings: a button that shows it and opens a picker, and one that
 * clears it.
 *
 * @param {Object}   props
 * @param {string}   props.id          The button's ID.
 * @param {string}   props.label       The setting's name.
 * @param {string}   props.help        What it does.
 * @param {string}   props.value       "YYYY-MM-DDTHH:mm", or ''.
 * @param {Function} props.onChange    Called with the new value.
 * @param {string}   props.setText     The button's text without a time.
 * @param {string}   props.unsetLabel  The button's accessible name without a time.
 * @param {string}   props.changeLabel The button's accessible name with one, %s for the time.
 * @param {string}   props.clearLabel  The clear button's accessible name.
 *
 * @return {Element} Element to render.
 */
export default function TimeControl( {
	id,
	label,
	help,
	value,
	onChange,
	setText,
	unsetLabel,
	changeLabel,
	clearLabel,
} ) {
	return (
		<BaseControl
			__nextHasNoMarginBottom
			id={ id }
			label={ label }
			help={ help }
		>
			<div className="jcore-tulossa-admin__launch">
				{ /* A button's label would replace its text (the time), so
				the name says both, and the help is linked to it. */ }
				<Dropdown
					popoverProps={ { placement: 'bottom-start' } }
					renderToggle={ ( { isOpen, onToggle } ) => (
						<Button
							id={ id }
							variant="secondary"
							onClick={ onToggle }
							aria-expanded={ isOpen }
							aria-label={
								value
									? sprintf(
											changeLabel,
											formatTime( value )
									  )
									: unsetLabel
							}
							aria-describedby={ `${ id }__help` }
							__next40pxDefaultSize
						>
							{ value ? formatTime( value ) : setText }
						</Button>
					) }
					renderContent={ () => (
						<DateTimePicker
							currentDate={ value || null }
							onChange={ ( picked ) =>
								onChange( toStored( picked ) )
							}
							is12Hour={ is12Hour() }
							startOfWeek={ getSettings().l10n.startOfWeek }
						/>
					) }
				/>
				{ value && (
					<Button
						variant="tertiary"
						onClick={ () => onChange( '' ) }
						aria-label={ clearLabel }
						__next40pxDefaultSize
					>
						{ __( 'Clear', 'jcore-tulossa' ) }
					</Button>
				) }
			</div>
		</BaseControl>
	);
}

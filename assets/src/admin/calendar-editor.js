/**
 * The tabbed calendar editor. Holds a draft of every setting; Save sends the whole draft.
 */

import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner, TabPanel } from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { fullShortcodeFor, shortcodeFor } from './shortcode';
import CopyShortcode from './copy-button';
import { clearFixedErrors, errorsForTab, fromServer, toServer } from './hours';
import { initialTab } from './initial-tab';
import { editorTabs } from './tabs';

/**
 * A calendar from the server as an editable draft.
 *
 * @param {Object} calendar Calendar from the REST API.
 * @return {Object} Draft.
 */
function toDraft( calendar ) {
	return { ...calendar, weekly_hours: fromServer( calendar.weekly_hours ) };
}

/**
 * @param {Object} props
 * @param {number} props.id     Calendar ID.
 * @param {Object} props.config Screen config.
 * @return {Element} Editor.
 */
export default function CalendarEditor( { id, config } ) {
	const path = `/yangra/v1/admin/calendars/${ id }`;
	const tabs = useMemo( editorTabs, [] );

	const [ saved, setSaved ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ notice, setNotice ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ loadError, setLoadError ] = useState( '' );
	// `&tab=<name>` in the URL, such as from an email's link, opens that tab.
	const [ tab, setTab ] = useState( () => ( {
		name: initialTab( tabs, window.location.search ),
		key: 0,
	} ) );

	useEffect( () => {
		apiFetch( { path } )
			.then( ( calendar ) => {
				setSaved( toDraft( calendar ) );
				setDraft( toDraft( calendar ) );
			} )
			.catch( ( e ) =>
				setLoadError(
					e?.message ||
						__(
							'This calendar could not be loaded.',
							'yangra-scheduling'
						)
				)
			);
	}, [ path ] );

	const dirty =
		draft !== null && JSON.stringify( draft ) !== JSON.stringify( saved );

	useEffect( () => {
		if ( ! dirty ) {
			return;
		}

		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};

		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	const change = ( patch ) => {
		setErrors( ( current ) => clearFixedErrors( current, draft, patch ) );
		setDraft( ( current ) => ( { ...current, ...patch } ) );
		setNotice( null );
	};

	const save = async () => {
		setSaving( true );
		setNotice( null );

		try {
			const calendar = await apiFetch( {
				path,
				method: 'PUT',
				data: {
					...draft,
					weekly_hours: toServer( draft.weekly_hours ),
				},
			} );
			setSaved( toDraft( calendar ) );
			setDraft( toDraft( calendar ) );
			setErrors( {} );
			setNotice( {
				status: 'success',
				message: __( 'Calendar saved.', 'yangra-scheduling' ),
			} );
		} catch ( e ) {
			const fields = e?.data?.fields ?? {};
			const first = tabs.find( ( t ) =>
				errorsForTab( fields, t.fields )
			);

			setErrors( fields );
			setNotice( {
				status: 'error',
				message:
					e?.message ||
					__(
						'The calendar could not be saved.',
						'yangra-scheduling'
					),
			} );
			if ( first && first.name !== tab.name ) {
				// TabPanel picks its tab only when mounted, so remount it on the tab with the first error.
				setTab( { name: first.name, key: tab.key + 1 } );
			}
		}

		setSaving( false );
	};

	if ( loadError ) {
		return (
			<>
				<BackLink config={ config } />
				<Notice status="error" isDismissible={ false }>
					{ loadError }
				</Notice>
			</>
		);
	}

	if ( draft === null ) {
		return <Spinner />;
	}

	return (
		<div className="yangra-editor">
			<BackLink config={ config } />
			<h1>
				{ sprintf(
					/* translators: %s: calendar name. */
					__( 'Edit “%s”', 'yangra-scheduling' ),
					saved.name
				) }
			</h1>
			<EmbedHelp config={ config } id={ id } />

			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			<TabPanel
				key={ tab.key }
				className="yangra-editor__tabs"
				initialTabName={ tab.name }
				onSelect={ ( name ) =>
					setTab( ( current ) => ( { ...current, name } ) )
				}
				tabs={ tabs.map( ( t ) => ( {
					name: t.name,
					title: t.title,
					className: errorsForTab( errors, t.fields )
						? 'has-error'
						: undefined,
				} ) ) }
			>
				{ ( selected ) => {
					const { Component } = tabs.find(
						( t ) => t.name === selected.name
					);

					return (
						<div className="yangra-editor__panel">
							<Component
								draft={ draft }
								change={ change }
								errors={ errors }
								config={ config }
							/>
						</div>
					);
				} }
			</TabPanel>

			<div className="yangra-editor__actions">
				<Button
					__next40pxDefaultSize
					variant="primary"
					onClick={ save }
					isBusy={ saving }
					disabled={ saving || ! dirty }
				>
					{ __( 'Save changes', 'yangra-scheduling' ) }
				</Button>
				{ dirty && ! saving && (
					<span className="yangra-editor__unsaved">
						{ __(
							'You have unsaved changes.',
							'yangra-scheduling'
						) }
					</span>
				) }
			</div>
		</div>
	);
}

/**
 * @param {Object} props
 * @param {Object} props.config Screen config.
 * @return {Element} Link back to the calendar list.
 */
function BackLink( { config } ) {
	return (
		<p>
			<a href={ config.pageUrl }>
				{ __( '← All calendars', 'yangra-scheduling' ) }
			</a>
		</p>
	);
}

/**
 * How to embed the calendar: the shortcode, its ID, and every shortcode option with an example.
 *
 * @param {Object} props
 * @param {Object} props.config Screen config.
 * @param {number} props.id     Calendar ID.
 * @return {Element} Embed help.
 */
function EmbedHelp( { config, id } ) {
	return (
		<div className="yangra-editor__embed">
			<p>
				{ __( 'Embed it with:', 'yangra-scheduling' ) }{ ' ' }
				<CopyShortcode text={ shortcodeFor( config, id ) } />
				<span className="yangra-editor__id">
					{ sprintf(
						/* translators: %d: calendar ID. */
						__( 'Calendar ID: %d', 'yangra-scheduling' ),
						id
					) }
				</span>
			</p>
			<p>
				{ __(
					'Or, in the block editor, add the Yangra Booking Calendar block.',
					'yangra-scheduling'
				) }
			</p>
			<details>
				<summary>
					{ __( 'Shortcode options', 'yangra-scheduling' ) }
				</summary>
				<p>
					{ __( 'With every option:', 'yangra-scheduling' ) }{ ' ' }
					<code>{ fullShortcodeFor( config, id ) }</code>
				</p>
				<dl>
					<dt>
						<code>calendar</code>
					</dt>
					<dd>
						{ __(
							'The calendar’s ID. Without it, the first calendar.',
							'yangra-scheduling'
						) }
					</dd>
					<dt>
						<code>first_day</code>
					</dt>
					<dd>
						{ __(
							'First day of the week: a weekday name such as “sunday” or “monday”, or a number from 0 (Sunday) to 6 (Saturday). Without it, the site’s “Week starts on” setting.',
							'yangra-scheduling'
						) }
					</dd>
					<dt>
						<code>accent</code>
					</dt>
					<dd>
						{ __(
							'Accent color for available days, times and buttons, as a hex code such as #2563eb. Text on it switches between dark and white to stay readable. Without it, blue (#2563eb), or your theme’s --yangra-booking-accent if it sets one.',
							'yangra-scheduling'
						) }
					</dd>
				</dl>
				<p>
					{ __(
						'In the block editor, the Yangra Booking Calendar block has the same options in its sidebar.',
						'yangra-scheduling'
					) }
				</p>
			</details>
		</div>
	);
}

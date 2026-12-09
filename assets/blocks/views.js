/**
 * Plugixa Video view blocks (browse, library, channels, channel, playlist, and add-on views) — editor side.
 *
 * Plain JavaScript on purpose (no JSX, no build), like video.js. The front end is rendered on the
 * server by the matching shortcode (includes/Modules/Player/Services/Block.php). The editor shows an
 * outline of the view's layout rather than a preview: these views are filled by the public app,
 * which does not run here. The outline also makes the template thumbnails in Appearance > Editor
 * look like the page.
 */
( function ( wp ) {
	const { registerBlockType, getBlockType } = wp.blocks;
	const { createElement: el, useEffect, useState } = wp.element;
	const { useBlockProps } = wp.blockEditor;
	const { ComboboxControl } = wp.components;
	const apiFetch = wp.apiFetch;
	const { __ } = wp.i18n;
	const config = window.PlugixaVideoViewBlocks || { namespace: 'plvx/v1', views: [] };

	/** The route's first records, the search results, and the chosen one even when it is further down. */
	function useOptions( route, search, value ) {
		const [ options, setOptions ] = useState( [] );
		const [ chosen, setChosen ] = useState( null );

		useEffect( () => {
			let live = true;
			apiFetch( { path: `/${ config.namespace }/${ route }?per_page=20&search=${ encodeURIComponent( search ) }` } )
				.then( ( body ) => live && setOptions( ( ( body && body.data ) || [] ).map( ( item ) => ( { value: String( item.id ), label: item.title } ) ) ) )
				.catch( () => live && setOptions( [] ) );
			return () => {
				live = false;
			};
		}, [ route, search ] );

		useEffect( () => {
			let live = true;
			if ( value ) {
				apiFetch( { path: `/${ config.namespace }/${ route }/${ value }` } )
					.then( ( body ) => live && body && body.data && setChosen( { value: String( value ), label: body.data.title } ) )
					.catch( () => live && setChosen( null ) );
			}
			return () => {
				live = false;
			};
		}, [ route, value ] );

		return chosen && ! options.some( ( option ) => option.value === chosen.value ) ? [ chosen, ...options ] : options;
	}

	const SHADE = { background: 'currentColor', opacity: 0.12, borderRadius: '6px' };
	const box = ( style ) => el( 'div', { 'aria-hidden': true, style: Object.assign( {}, SHADE, style ) } );
	const line = ( width ) => box( { height: '10px', width, borderRadius: '4px' } );
	const row = ( children, style ) => el( 'div', { style: Object.assign( { display: 'grid', gap: '12px' }, style ) }, ...children );

	function cards( count, columns, ratio ) {
		const items = [];
		for ( let i = 0; i < count; i++ ) {
			items.push( el( 'div', { key: i, style: { display: 'grid', gap: '6px' } }, box( { aspectRatio: ratio || '16 / 9' } ), line( '80%' ), line( '50%' ) ) );
		}
		return row( items, { gap: '16px', gridTemplateColumns: 'repeat(' + columns + ', minmax(0, 1fr))' } );
	}

	function list( count ) {
		const items = [];
		for ( let i = 0; i < count; i++ ) {
			items.push( el( 'div', { key: i, style: { display: 'grid', gap: '12px', gridTemplateColumns: '160px 1fr', alignItems: 'center' } }, box( { aspectRatio: '16 / 9' } ), row( [ line( '60%' ), line( '35%' ) ], { gap: '6px' } ) ) );
		}
		return row( items );
	}

	/** The shape of each view, keyed by the block name after the slash, or the view's own `shape`. */
	function outline( kind ) {
		switch ( kind ) {
			case 'browse':
				return row( [ box( { height: '40px', width: '100%' } ), box( { aspectRatio: '21 / 7', width: '100%' } ), cards( 4, 4 ) ] );
			case 'library':
				return row( [ row( [ line( '80px' ), line( '80px' ), line( '80px' ) ], { gridTemplateColumns: 'repeat(3, max-content)', gap: '16px' } ), cards( 8, 4 ) ] );
			case 'channels':
				return cards( 8, 4, '1 / 1' );
			case 'channel':
				return row( [
					box( { aspectRatio: '6 / 1', width: '100%' } ),
					row( [ box( { width: '64px', height: '64px', borderRadius: '50%' } ), row( [ line( '200px' ), line( '120px' ) ], { gap: '8px' } ) ], { gridTemplateColumns: '64px 1fr', alignItems: 'center' } ),
					cards( 8, 4 ),
				] );
			case 'poster-list':
				return row( [
					row( [ box( { aspectRatio: '2 / 3' } ), row( [ box( { height: '28px', width: '60%' } ), line( '40%' ), line( '100%' ), line( '90%' ), box( { height: '36px', width: '140px' } ) ], { gap: '10px', alignContent: 'start' } ) ], { gridTemplateColumns: 'minmax(120px, 220px) 1fr' } ),
					list( 4 ),
				] );
			default: // playlist
				return row( [ box( { height: '28px', width: '40%' } ), list( 5 ) ] );
		}
	}

	function Picker( { view, value, onChange } ) {
		const [ search, setSearch ] = useState( '' );
		const options = useOptions( view.route, search, value );

		return el(
			'div',
			{ style: { width: '100%', maxWidth: 420 } },
			el( ComboboxControl, {
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
				label: view.label,
				value: value ? String( value ) : null,
				options,
				onFilterValueChange: setSearch,
				onChange: ( next ) => onChange( next ? Number( next ) : 0 ),
			} )
		);
	}

	config.views.forEach( ( view ) => {
		registerBlockType( view.name, {
			edit( { attributes, setAttributes, name } ) {
				const blockProps = useBlockProps();
				const type = getBlockType( name );
				const label = type ? type.title : __( 'Plugixa Video', 'plugixa-video' );

				return el(
					'div',
					blockProps,
					row( [
						outline( view.shape || name.split( '/' ).pop() ),
						el( 'div', { key: 'label', style: { fontSize: '12px', opacity: 0.7 } }, label + ' · ' + view.preview ),
						view.route ? el( Picker, { key: 'picker', view, value: attributes.id, onChange: ( id ) => setAttributes( { id } ) } ) : null,
					], { padding: '4px 0' } )
				);
			},
			save: () => null,
		} );
	} );
} )( window.wp );

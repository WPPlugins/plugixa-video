/**
 * Video details, Up next and Video grid blocks: editor side.
 *
 * Plain JavaScript on purpose (no JSX, no build), like video.js. The public app fills these on the
 * real page and does not run in the editor, so the canvas shows an outline of the layout while the
 * block's colours, spacing and border still apply to it.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, ToggleControl, SelectControl, RangeControl, TextControl } = wp.components;
	const { __ } = wp.i18n;

	/*
	 * An outline of what the block shows on the real page (cards, a hero, tiles), drawn in the text
	 * colour at low opacity so it reads on light and dark themes. It makes the template thumbnails
	 * in Appearance > Editor look like the page instead of an empty box.
	 */
	const SHADE = { background: 'currentColor', opacity: 0.12, borderRadius: '6px' };
	const box = ( style ) => el( 'div', { 'aria-hidden': true, style: Object.assign( {}, SHADE, style ) } );
	const line = ( width ) => box( { height: '10px', width, borderRadius: '4px' } );

	function cards( count, columns, ratio ) {
		const items = [];
		for ( let i = 0; i < count; i++ ) {
			items.push(
				el( 'div', { key: i, style: { display: 'grid', gap: '6px' } }, box( { aspectRatio: ratio } ), line( '80%' ), line( '50%' ) )
			);
		}
		return el( 'div', { style: { display: 'grid', gap: '16px', gridTemplateColumns: 'repeat(' + columns + ', minmax(0, 1fr))' } }, items );
	}

	function mock( kind, attributes ) {
		const poster = 'poster' === attributes.shape;
		const ratio = poster ? '2 / 3' : '16 / 9';

		switch ( kind ) {
			case 'grid': {
				const columns = attributes.columns || ( poster ? 6 : 4 );
				const shown = 'row' === attributes.layout ? columns : Math.min( attributes.count || 12, columns * 2 );
				return cards( shown, columns, ratio );
			}
			case 'hero':
				return box( { aspectRatio: '21 / 8', width: '100%' } );
			case 'genres':
				return cards( Math.min( attributes.count || 8, poster ? 6 : 4 ), poster ? 6 : 4, ratio );
			case 'rail': {
				const items = [];
				for ( let i = 0; i < 8; i++ ) {
					items.push( el( 'div', { key: i, style: { display: 'grid', gap: '6px', justifyItems: 'center' } }, box( { width: '56px', height: '56px', borderRadius: '50%' } ), line( '48px' ) ) );
				}
				return el( 'div', { style: { display: 'flex', gap: '16px', overflow: 'hidden' } }, items );
			}
			case 'next':
				return 'grid' === attributes.layout ? cards( Math.min( attributes.count || 8, 4 ), 4, '16 / 9' ) : el(
					'div',
					{ style: { display: 'grid', gap: '10px' } },
					[ 0, 1, 2, 3 ].map( ( i ) => el( 'div', { key: i, style: { display: 'grid', gap: '10px', gridTemplateColumns: '40% 1fr', alignItems: 'start' } }, box( { aspectRatio: '16 / 9' } ), el( 'div', { style: { display: 'grid', gap: '6px' } }, line( '90%' ), line( '60%' ) ) ) )
				);
			default: // details
				return el( 'div', { style: { display: 'grid', gap: '10px' } }, box( { height: '22px', width: '60%' } ), line( '30%' ), line( '100%' ), line( '85%' ) );
		}
	}

	function shell( icon, label, instructions, attributes, controls, kind ) {
		const blockProps = useBlockProps();

		return el(
			Fragment,
			null,
			el( InspectorControls, null, el( PanelBody, { title: __( 'Settings', 'plugixa-video' ) }, controls ) ),
			el(
				'div',
				blockProps,
				el(
					'div',
					{ style: { display: 'grid', gap: '12px', padding: 'full' === attributes.align ? '4px clamp(12px, 2vw, 28px)' : '4px 0' }, title: instructions },
					attributes.heading ? el( 'strong', null, attributes.heading ) : null,
					mock( kind, attributes ),
					el( 'div', { style: { fontSize: '12px', opacity: 0.7 } }, label + ' · ' + instructions )
				)
			)
		);
	}

	const toggle = ( attributes, setAttributes, key, label ) =>
		el( ToggleControl, {
			__nextHasNoMarginBottom: true,
			label,
			checked: attributes[ key ],
			onChange: ( value ) => setAttributes( { [ key ]: value } ),
		} );

	const select = ( attributes, setAttributes, key, label, options ) =>
		el( SelectControl, {
			__next40pxDefaultSize: true,
			__nextHasNoMarginBottom: true,
			label,
			value: attributes[ key ],
			options,
			onChange: ( value ) => setAttributes( { [ key ]: value } ),
		} );

	const text = ( attributes, setAttributes, key, label ) =>
		el( TextControl, {
			__next40pxDefaultSize: true,
			__nextHasNoMarginBottom: true,
			label,
			value: attributes[ key ],
			onChange: ( value ) => setAttributes( { [ key ]: value } ),
		} );

	const range = ( attributes, setAttributes, key, label, min, max ) =>
		el( RangeControl, {
			__next40pxDefaultSize: true,
			__nextHasNoMarginBottom: true,
			label,
			min,
			max,
			value: attributes[ key ],
			onChange: ( value ) => setAttributes( { [ key ]: value ?? min } ),
		} );

	registerBlockType( 'plugixa-video/video-details', {
		edit( { attributes, setAttributes } ) {
			return shell( 'text-page', __( 'Video details', 'plugixa-video' ), __( 'The current video\'s title, channel, buttons and description appear here.', 'plugixa-video' ), attributes, [
				toggle( attributes, setAttributes, 'showTitle', __( 'Title', 'plugixa-video' ) ),
				toggle( attributes, setAttributes, 'showChannel', __( 'Channel', 'plugixa-video' ) ),
				toggle( attributes, setAttributes, 'showActions', __( 'Like, save and share buttons', 'plugixa-video' ) ),
				toggle( attributes, setAttributes, 'showDescription', __( 'Description', 'plugixa-video' ) ),
			], 'details' );
		},
		save: () => null,
	} );

	registerBlockType( 'plugixa-video/up-next', {
		edit( { attributes, setAttributes } ) {
			return shell( 'playlist-video', __( 'Up next', 'plugixa-video' ), __( 'The videos that play next appear here.', 'plugixa-video' ), attributes, [
				select( attributes, setAttributes, 'layout', __( 'Layout', 'plugixa-video' ), [
					{ value: 'list', label: __( 'List', 'plugixa-video' ) },
					{ value: 'grid', label: __( 'Grid', 'plugixa-video' ) },
				] ),
				range( attributes, setAttributes, 'count', __( 'Number of videos', 'plugixa-video' ), 1, 12 ),
				toggle( attributes, setAttributes, 'autoplay', __( 'Start the next video automatically', 'plugixa-video' ) ),
			], 'next' );
		},
		save: () => null,
	} );

	registerBlockType( 'plugixa-video/video-grid', {
		edit( { attributes, setAttributes } ) {
			return shell( 'grid-view', __( 'Video grid', 'plugixa-video' ), __( 'Your videos appear here.', 'plugixa-video' ), attributes, [
				select( attributes, setAttributes, 'source', __( 'Videos from', 'plugixa-video' ), [
					{ value: 'all', label: __( 'The whole library', 'plugixa-video' ) },
					{ value: 'current', label: __( 'The category, tag or channel being viewed', 'plugixa-video' ) },
					{ value: 'continue', label: __( 'Continue watching (signed-in viewers)', 'plugixa-video' ) },
				] ),
				text( attributes, setAttributes, 'heading', __( 'Heading', 'plugixa-video' ) ),
				select( attributes, setAttributes, 'layout', __( 'Layout', 'plugixa-video' ), [
					{ value: 'grid', label: __( 'Grid', 'plugixa-video' ) },
					{ value: 'row', label: __( 'Sliding row', 'plugixa-video' ) },
				] ),
				select( attributes, setAttributes, 'shape', __( 'Card shape', 'plugixa-video' ), [
					{ value: 'landscape', label: __( 'Wide', 'plugixa-video' ) },
					{ value: 'poster', label: __( 'Poster', 'plugixa-video' ) },
				] ),
				toggle( attributes, setAttributes, 'ranked', __( 'Number the videos, like a Top 10', 'plugixa-video' ) ),
				select( attributes, setAttributes, 'orderby', __( 'Order', 'plugixa-video' ), [
					{ value: 'date', label: __( 'Latest', 'plugixa-video' ) },
					{ value: 'views', label: __( 'Most viewed', 'plugixa-video' ) },
					{ value: 'title', label: __( 'Title', 'plugixa-video' ) },
				] ),
				range( attributes, setAttributes, 'count', __( 'Videos per page', 'plugixa-video' ), 1, 48 ),
				range( attributes, setAttributes, 'columns', __( 'Columns (0 = automatic)', 'plugixa-video' ), 0, 6 ),
				toggle( attributes, setAttributes, 'pager', __( '"Load more" button', 'plugixa-video' ) ),
				toggle( attributes, setAttributes, 'compact', __( 'Compact cards', 'plugixa-video' ) ),
			], 'grid' );
		},
		save: () => null,
	} );

	registerBlockType( 'plugixa-video/video-hero', {
		edit( { attributes, setAttributes } ) {
			return shell( 'cover-image', __( 'Video hero', 'plugixa-video' ), __( 'A large slideshow of your videos appears here.', 'plugixa-video' ), attributes, [
				select( attributes, setAttributes, 'layout', __( 'Style', 'plugixa-video' ), [
					{ value: 'thumbs', label: __( 'Poster thumbnails', 'plugixa-video' ) },
					{ value: 'arrows', label: __( 'Arrows', 'plugixa-video' ) },
					{ value: 'feature', label: __( 'Picture with details beside it', 'plugixa-video' ) },
				] ),
				select( attributes, setAttributes, 'orderby', __( 'Order', 'plugixa-video' ), [
					{ value: 'date', label: __( 'Latest', 'plugixa-video' ) },
					{ value: 'views', label: __( 'Most viewed', 'plugixa-video' ) },
				] ),
				range( attributes, setAttributes, 'count', __( 'Number of videos', 'plugixa-video' ), 1, 8 ),
				range( attributes, setAttributes, 'seconds', __( 'Seconds per video (0 = stay)', 'plugixa-video' ), 0, 30 ),
			], 'hero' );
		},
		save: () => null,
	} );

	registerBlockType( 'plugixa-video/video-genres', {
		edit( { attributes, setAttributes } ) {
			return shell( 'category', __( 'Video genres', 'plugixa-video' ), __( 'One tile per video category appears here.', 'plugixa-video' ), attributes, [
				text( attributes, setAttributes, 'heading', __( 'Heading', 'plugixa-video' ) ),
				range( attributes, setAttributes, 'count', __( 'Number of categories', 'plugixa-video' ), 1, 24 ),
				select( attributes, setAttributes, 'shape', __( 'Tile shape', 'plugixa-video' ), [
					{ value: 'landscape', label: __( 'Wide', 'plugixa-video' ) },
					{ value: 'poster', label: __( 'Poster', 'plugixa-video' ) },
				] ),
			], 'genres' );
		},
		save: () => null,
	} );

	registerBlockType( 'plugixa-video/channel-rail', {
		edit( { attributes, setAttributes } ) {
			return shell( 'groups', __( 'Channel list', 'plugixa-video' ), __( 'A list of your channels appears here.', 'plugixa-video' ), attributes, [
				text( attributes, setAttributes, 'heading', __( 'Heading', 'plugixa-video' ) ),
				range( attributes, setAttributes, 'count', __( 'Number of channels', 'plugixa-video' ), 1, 30 ),
			], 'rail' );
		},
		save: () => null,
	} );
} )( window.wp );

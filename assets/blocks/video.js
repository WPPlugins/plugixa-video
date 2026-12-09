/**
 * Plugixa Video block — editor side.
 *
 * Plain JavaScript on purpose (no JSX, no build): it uses only packages the block editor already
 * loads, and this file IS its own human-readable source. The front end is rendered on the server
 * by the [plvx_video] shortcode (includes/Modules/Player/Block.php).
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, useEffect, useState, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, ComboboxControl, ToggleControl, Placeholder, Spinner } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const apiFetch = wp.apiFetch;
	const { __ } = wp.i18n;
	const ns = ( window.PlugixaVideoBlock && window.PlugixaVideoBlock.namespace ) || 'plvx/v1';

	/** Search videos as the editor types; the admin context lists drafts too. */
	function useVideoOptions( search ) {
		const [ options, setOptions ] = useState( [] );
		const [ loading, setLoading ] = useState( false );

		useEffect( () => {
			let live = true;
			setLoading( true );
			apiFetch( { path: `/${ ns }/videos?context=edit&per_page=20&search=${ encodeURIComponent( search ) }` } )
				.then( ( body ) => {
					const items = ( body && body.data ) || [];
					if ( live ) {
						setOptions( items.map( ( v ) => ( { value: String( v.id ), label: v.title + ( v.status !== 'publish' ? ` (${ v.status })` : '' ) } ) ) );
					}
				} )
				.catch( () => live && setOptions( [] ) )
				.finally( () => live && setLoading( false ) );
			return () => {
				live = false;
			};
		}, [ search ] );

		return { options, loading };
	}

	function Picker( { value, onChange } ) {
		const [ search, setSearch ] = useState( '' );
		const { options, loading } = useVideoOptions( search );

		return el( ComboboxControl, {
			__next40pxDefaultSize: true,
			__nextHasNoMarginBottom: true,
			label: __( 'Video', 'plugixa-video' ),
			value: value ? String( value ) : null,
			options,
			onFilterValueChange: setSearch,
			onChange: ( next ) => onChange( next ? Number( next ) : 0 ),
			help: loading ? __( 'Searching…', 'plugixa-video' ) : undefined,
		} );
	}

	registerBlockType( 'plugixa-video/video', {
		usesContext: [ 'postId', 'postType' ],
		edit( { attributes, setAttributes, context } ) {
			const blockProps = useBlockProps();
			const set = ( key ) => ( value ) => setAttributes( { [ key ]: value } );
			// A template has no post of its own: on the page, this block plays that page's video.
			const inVideoTemplate = ! attributes.id && ( ! context.postType || context.postType === 'wp_template' || context.postType === 'plvx_video' );

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Video', 'plugixa-video' ) },
						el( Picker, { value: attributes.id, onChange: set( 'id' ) } ),
						el( ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Autoplay', 'plugixa-video' ),
							checked: attributes.autoplay,
							onChange: set( 'autoplay' ),
						} )
					)
				),
				el(
					'div',
					blockProps,
					attributes.id
						? el( ServerSideRender, {
								block: 'plugixa-video/video',
								attributes,
								LoadingResponsePlaceholder: () => el( Placeholder, null, el( Spinner ) ),
						  } )
						: el(
								Placeholder,
								{
									icon: 'video-alt3',
									label: __( 'Plugixa Video', 'plugixa-video' ),
									instructions: inVideoTemplate ? __( 'The video of the page being viewed plays here.', 'plugixa-video' ) : __( 'Choose a video from your library.', 'plugixa-video' ),
								},
								inVideoTemplate ? null : el( 'div', { style: { width: '100%', maxWidth: 420 } }, el( Picker, { value: 0, onChange: set( 'id' ) } ) )
						  )
				)
			);
		},
		save: () => null,
	} );
} )( window.wp );

( function ( wp, settings ) {
	const { createElement: el, useEffect } = wp.element;
	const { Button, Flex, FlexBlock, FlexItem, Notice, TextControl, TextareaControl } = wp.components;
	const { useDispatch, useSelect } = wp.data;
	const { __, sprintf } = wp.i18n;
	const PluginDocumentSettingPanel =
		( wp.editor && wp.editor.PluginDocumentSettingPanel ) || wp.editPost.PluginDocumentSettingPanel;
	const sizing = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

	const replaceAt = ( list, index, item ) => list.map( ( old, i ) => ( i === index ? item : old ) );
	const removeAt = ( list, index ) => list.filter( ( _, i ) => i !== index );

	// WordPress shows labels in capitals, but property names are case-sensitive.
	const keepCase = ( text ) => el( 'span', { style: { textTransform: 'none' } }, text );

	function FieldValues( { field, values, onChange } ) {
		const shown = values.length ? values : [ '' ];
		return el(
			'div',
			{ style: { marginBottom: '24px' } },
			shown.map( ( value, index ) =>
				el(
					'div',
					{ key: index, style: { marginBottom: '8px' } },
					el( TextareaControl, {
						...sizing,
						rows: 1,
						label: keepCase( 0 === index ? field.label : sprintf( '%1$s (%2$d)', field.label, index + 1 ) ),
						hideLabelFromVision: index > 0,
						help: 0 === index ? field.name : undefined,
						value,
						onChange: ( next ) => onChange( replaceAt( shown, index, next ) ),
					} ),
					shown.length > 1 &&
						el(
							Button,
							{
								variant: 'link',
								isDestructive: true,
								'aria-label': sprintf( __( 'Remove value %1$d of %2$s', 'opendata-generator' ), index + 1, field.label ),
								onClick: () => onChange( removeAt( shown, index ) ),
							},
							__( 'Remove', 'opendata-generator' )
						)
				)
			),
			shown[ shown.length - 1 ] &&
				el(
					Button,
					{
						variant: 'secondary',
						'aria-label': sprintf( __( 'Add a value to %s', 'opendata-generator' ), field.label ),
						onClick: () => onChange( [ ...shown, '' ] ),
					},
					__( 'Add value', 'opendata-generator' )
				)
		);
	}

	function FieldsPanel() {
		const { postType, saved, edits } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return {
				postType: editor.getCurrentPostType(),
				saved: editor.getCurrentPostAttribute( 'odg_fields' ),
				edits: editor.getPostEdits().odg_fields,
			};
		}, [] );
		const { editPost } = useDispatch( 'core/editor' );

		if ( ! saved || ! settings.postTypes.includes( postType ) ) {
			return null;
		}
		const editable = settings.fields.filter( ( { name } ) => saved[ name ] );
		if ( ! editable.length ) {
			return null;
		}
		return el(
			PluginDocumentSettingPanel,
			{ name: 'odg-fields', title: __( 'OpenData Generator', 'opendata-generator' ) },
			editable.map( ( field ) =>
				el( FieldValues, {
					key: field.name,
					field,
					values: ( edits && edits[ field.name ] ) || saved[ field.name ],
					// Only changed fields are sent, so that other fields keep values saved elsewhere meanwhile.
					onChange: ( values ) => editPost( { odg_fields: { ...edits, [ field.name ]: values } } ),
				} )
			)
		);
	}

	function getRowError( row, index, rows ) {
		const field = row.field.trim();
		const property = row.property.trim();
		if ( ! field && ! property ) {
			return null;
		}
		if ( ! field || ! property ) {
			return __( 'Enter both a custom field and a property.', 'opendata-generator' );
		}
		if ( field.startsWith( '_' ) ) {
			return __( 'Custom fields that start with "_" are internal and are not published.', 'opendata-generator' );
		}
		if ( rows.findIndex( ( other ) => other.field.trim() === field ) !== index ) {
			return __( 'This custom field is already used in a row above.', 'opendata-generator' );
		}
		return null;
	}

	function MappingEdit() {
		const blockProps = wp.blockEditor.useBlockProps();
		const [ saved, setRows ] = wp.coreData.useEntityProp( 'postType', settings.mappingPostType, 'odg_mapping' );
		const { lockPostSaving, unlockPostSaving } = useDispatch( 'core/editor' );
		const rows = saved && saved.length ? saved : [ { field: '', property: '' } ];
		const errors = rows.map( getRowError );
		const isInvalid = errors.some( Boolean );

		useEffect( () => {
			if ( isInvalid ) {
				lockPostSaving( 'odg-mapping' );
			} else {
				unlockPostSaving( 'odg-mapping' );
			}
		}, [ isInvalid ] );

		const input = ( index, key, label, placeholder ) =>
			el( TextControl, {
				...sizing,
				label: 0 === index ? label : sprintf( '%1$s (%2$d)', label, index + 1 ),
				hideLabelFromVision: index > 0,
				placeholder,
				value: rows[ index ][ key ],
				onChange: ( value ) => setRows( replaceAt( rows, index, { ...rows[ index ], [ key ]: value } ) ),
			} );

		return el(
			'div',
			blockProps,
			el(
				'p',
				null,
				__( 'The title is the type, such as Event. Each row publishes a custom field of your posts under a property.', 'opendata-generator' )
			),
			rows.map( ( row, index ) =>
				el(
					'div',
					{ key: index, style: { marginBottom: '12px' } },
					el(
						Flex,
						{ align: 'flex-end' },
						el( FlexBlock, null, input( index, 'field', __( 'Custom field', 'opendata-generator' ), 'event_name' ) ),
						el( FlexBlock, null, input( index, 'property', __( 'Property', 'opendata-generator' ), 'name' ) ),
						el(
							FlexItem,
							null,
							el(
								Button,
								{
									variant: 'tertiary',
									isDestructive: true,
									'aria-label': sprintf( __( 'Remove row %d', 'opendata-generator' ), index + 1 ),
									onClick: () => setRows( removeAt( rows, index ) ),
								},
								__( 'Remove', 'opendata-generator' )
							)
						)
					),
					errors[ index ] && el( Notice, { status: 'warning', isDismissible: false }, errors[ index ] )
				)
			),
			el(
				Button,
				{ variant: 'secondary', onClick: () => setRows( [ ...rows, { field: '', property: '' } ] ) },
				__( 'Add row', 'opendata-generator' )
			)
		);
	}

	wp.plugins.registerPlugin( 'opendata-generator', { render: FieldsPanel, icon: null } );
	wp.blocks.registerBlockType( settings.mappingBlock, {
		apiVersion: 3,
		title: __( 'Mapping', 'opendata-generator' ),
		icon: 'networking',
		category: 'widgets',
		supports: { html: false, inserter: false, multiple: false, reusable: false },
		edit: MappingEdit,
		save: () => null,
	} );
} )( window.wp, window.odgBlockEditor );

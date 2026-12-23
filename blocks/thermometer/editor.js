/**
 * Editor UI for jd-donations/thermometer. Plain JS (no build step): settings in the sidebar,
 * preview rendered by the server through ServerSideRender.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var bc = wp.blockEditor;
	var c = wp.components;

	function CampaignPicker( props ) {
		var campaigns = wp.data.useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'postType', 'jddn_campaign', { per_page: 100, status: 'publish', _fields: 'id,title' } );
		}, [] );
		if ( ! campaigns ) {
			return el( c.Spinner );
		}
		if ( ! campaigns.length ) {
			return el( 'p', null, __( 'No published campaigns yet.', 'jd-donations' ) );
		}
		return el(
			'div',
			null,
			el( 'p', { className: 'components-base-control__help' }, __( 'Leave all unticked to show every open campaign that has a goal.', 'jd-donations' ) ),
			campaigns.map( function ( camp ) {
				var checked = props.value.indexOf( camp.id ) !== -1;
				return el( c.CheckboxControl, {
					key: camp.id,
					label: camp.title.rendered || '#' + camp.id,
					checked: checked,
					onChange: function ( on ) {
						props.onChange( on ? props.value.concat( camp.id ) : props.value.filter( function ( id ) { return id !== camp.id; } ) );
					},
				} );
			} )
		);
	}

	wp.blocks.registerBlockType( 'jd-donations/thermometer', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			return el(
				'div',
				bc.useBlockProps(),
				el(
					bc.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __( 'Campaigns', 'jd-donations' ) },
						el( CampaignPicker, { value: a.campaigns, onChange: function ( v ) { set( { campaigns: v } ); } } )
					),
					el(
						c.PanelBody,
						{ title: __( 'Display', 'jd-donations' ) },
						el( c.ToggleControl, { label: __( 'Show campaign title', 'jd-donations' ), checked: a.showTitle, onChange: function ( v ) { set( { showTitle: v } ); } } ),
						el( c.ToggleControl, { label: __( 'Show statistics boxes', 'jd-donations' ), checked: a.showStats, onChange: function ( v ) { set( { showStats: v } ); } } ),
						el( c.ToggleControl, { label: __( 'Show Donate button', 'jd-donations' ), checked: a.showButton, onChange: function ( v ) { set( { showButton: v } ); } } )
					),
					el( bc.PanelColorSettings, {
						title: __( 'Colors', 'jd-donations' ),
						colorSettings: [
							{ label: __( 'Main color', 'jd-donations' ), value: a.color, onChange: function ( v ) { set( { color: v || '#e63946' } ); } },
							{ label: __( 'Gradient color', 'jd-donations' ), value: a.color2, onChange: function ( v ) { set( { color2: v || '#ff8a5b' } ); } },
						],
					} )
				),
				el( wp.serverSideRender, { block: 'jd-donations/thermometer', attributes: a } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );

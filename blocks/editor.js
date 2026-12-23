/**
 * Editor UI for jd-donations/donation-form, campaign-progress and donor-wall. Plain JS (no build step):
 * settings in the sidebar, preview rendered by the server through ServerSideRender.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var bc = wp.blockEditor;
	var c = wp.components;

	function CampaignSelect( props ) {
		var campaigns = wp.data.useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'postType', 'jddn_campaign', { per_page: 100, status: 'publish', _fields: 'id,title' } );
		}, [] );
		if ( ! campaigns ) {
			return el( c.Spinner );
		}
		return el( c.SelectControl, {
			label: __( 'Campaign', 'jd-donations' ),
			help: props.help,
			value: String( props.value ),
			options: [ { value: '0', label: props.emptyLabel } ].concat(
				campaigns.map( function ( camp ) {
					return { value: String( camp.id ), label: camp.title.rendered || '#' + camp.id };
				} )
			),
			onChange: function ( v ) {
				props.onChange( parseInt( v, 10 ) || 0 );
			},
		} );
	}

	/**
	 * @param {string}   name     Block name without namespace.
	 * @param {Object}   opts     emptyLabel, help, needsCampaign (placeholder until one is picked), extra(a, set) panel controls.
	 */
	function register( name, opts ) {
		wp.blocks.registerBlockType( 'jd-donations/' + name, {
			edit: function ( props ) {
				var a = props.attributes;
				var set = props.setAttributes;
				// Campaign 0 = the page's own campaign: preview with it when editing a campaign (not saved).
				var own = wp.data.useSelect( function ( select ) {
					var ed = select( 'core/editor' );
					return ed && 'jddn_campaign' === ed.getCurrentPostType() ? ed.getCurrentPostId() : 0;
				}, [] );
				var campaign = a.campaign || own;
				var picker = el( CampaignSelect, {
					value: a.campaign,
					emptyLabel: opts.emptyLabel,
					help: opts.help,
					onChange: function ( v ) { set( { campaign: v } ); },
				} );
				var preview = opts.needsCampaign && ! campaign
					? el( c.Placeholder, { icon: opts.icon, label: opts.title, instructions: opts.help }, picker )
					// The form is a preview only: Disabled stops clicks and typing in the editor.
					: el( c.Disabled, null, el( wp.serverSideRender, { block: 'jd-donations/' + name, attributes: Object.assign( {}, a, { campaign: campaign } ) } ) );
				return el(
					'div',
					bc.useBlockProps(),
					el(
						bc.InspectorControls,
						null,
						el( c.PanelBody, { title: __( 'Settings', 'jd-donations' ) }, picker, opts.extra ? opts.extra( a, set ) : null )
					),
					preview
				);
			},
			save: function () {
				return null;
			},
		} );
	}

	register( 'donation-form', {
		title: __( 'Donation Form', 'jd-donations' ),
		icon: 'heart',
		needsCampaign: true,
		emptyLabel: __( '— Current campaign —', 'jd-donations' ),
		help: __( 'Choose the campaign this form collects donations for.', 'jd-donations' ),
	} );

	register( 'campaign-progress', {
		title: __( 'Campaign Progress', 'jd-donations' ),
		icon: 'chart-line',
		needsCampaign: true,
		emptyLabel: __( '— Current campaign —', 'jd-donations' ),
		help: __( 'Choose the campaign whose progress is shown.', 'jd-donations' ),
	} );

	register( 'donor-wall', {
		emptyLabel: __( '— All campaigns —', 'jd-donations' ),
		help: __( 'On a campaign page, "All campaigns" lists that campaign\'s donors only.', 'jd-donations' ),
		extra: function ( a, set ) {
			return [
				el( c.RangeControl, { key: 'limit', label: __( 'Number of donors', 'jd-donations' ), min: 1, max: 100, value: a.limit, onChange: function ( v ) { set( { limit: v || 10 } ); } } ),
				el( c.ToggleControl, { key: 'amount', label: __( 'Show amount', 'jd-donations' ), checked: a.showAmount, onChange: function ( v ) { set( { showAmount: v } ); } } ),
				el( c.ToggleControl, { key: 'comment', label: __( 'Show comment', 'jd-donations' ), checked: a.showComment, onChange: function ( v ) { set( { showComment: v } ); } } ),
			];
		},
	} );
} )( window.wp );

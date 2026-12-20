/* Editor placeholders for the Magna Wholesale blocks (the real output is rendered by the server). */
( function ( blocks, element, blockEditor ) {
	'use strict';
	if ( ! blocks || ! element || ! blockEditor || ! window.magna_wh_blocks ) {
		return;
	}
	var el = element.createElement;
	function register( name, cfg, icon ) {
		blocks.registerBlockType( name, {
			apiVersion: 3,
			title: cfg.title,
			description: cfg.desc,
			icon: icon,
			category: 'woocommerce',
			supports: { align: [ 'wide', 'full' ], html: false, multiple: false },
			attributes: { align: { type: 'string', default: 'wide' } },
			edit: function () {
				var props = blockEditor.useBlockProps( {
					style: { padding: '28px', border: '1px dashed #94a3b8', borderRadius: '12px', background: '#f8fafc', textAlign: 'center' },
				} );
				return el(
					'div',
					props,
					el( 'strong', { style: { display: 'block', fontSize: '16px', marginBottom: '6px' } }, cfg.title ),
					el( 'span', { style: { color: '#475569', fontSize: '14px' } }, cfg.desc )
				);
			},
			save: function () {
				return null;
			},
		} );
	}
	register( 'magna-wholesale/application', window.magna_wh_blocks.application, 'id-alt' );
	register( 'magna-wholesale/quick-order', window.magna_wh_blocks.quick, 'list-view' );
} )( window.wp && window.wp.blocks, window.wp && window.wp.element, window.wp && window.wp.blockEditor );

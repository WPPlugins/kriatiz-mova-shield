( function ( blocks, element, ssr, i18n ) {
	'use strict';
	var el = element.createElement;
	var __ = i18n.__;
	var Server = ssr && ( ssr.default || ssr );
	blocks.registerBlockType( 'mova-shield/seller', {
		apiVersion: 2,
		title: __( 'Seller details', 'kriatiz-mova-shield' ),
		description: __( 'Seller name, ЄДРПОУ/РНОКПП, address and contacts from Mova Shield settings.', 'kriatiz-mova-shield' ),
		icon: 'id',
		category: 'widgets',
		edit: function () {
			return el( 'div', {}, el( Server, { block: 'mova-shield/seller' } ) );
		},
		save: function () { return null; }
	} );
	blocks.registerBlockType( 'mova-shield/badge', {
		apiVersion: 2,
		title: __( 'Mova Shield badge', 'kriatiz-mova-shield' ),
		description: __( 'Badge "Site in Ukrainian", shown when the audit score is 70 or higher.', 'kriatiz-mova-shield' ),
		icon: 'translation',
		category: 'widgets',
		edit: function () {
			return el( 'div', {}, el( Server, { block: 'mova-shield/badge' } ) );
		},
		save: function () { return null; }
	} );
}( window.wp.blocks, window.wp.element, window.wp.serverSideRender, window.wp.i18n ) );

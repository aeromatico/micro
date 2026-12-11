(function () {
	'use strict';

	var data = window.wc.wcSettings.getSetting('aero_pay_data', {});
	var decode = window.wp.htmlEntities.decodeEntities;
	var el = window.wp.element.createElement;
	var title = decode(data.title || 'Pago con QR');

	function Content() {
		return el('div', null, decode(data.description || ''));
	}

	window.wc.wcBlocksRegistry.registerPaymentMethod({
		name: 'aero_pay',
		label: el('span', null, title),
		ariaLabel: title,
		content: el(Content),
		edit: el(Content),
		canMakePayment: function () {
			return true;
		},
		supports: { features: ['products'] }
	});
})();

(function () {
	'use strict';

	var message = document.getElementById('aeropay-message');

	if (!message || typeof aeroPay === 'undefined') {
		return;
	}

	function poll() {
		fetch(aeroPay.statusUrl, { credentials: 'same-origin' })
			.then(function (response) {
				return response.json();
			})
			.then(function (body) {
				if (body.status === 'paid') {
					message.textContent = 'Pago confirmado. Redirigiendo...';
					window.location.href = aeroPay.redirectUrl;
				} else if (body.status === 'cancelled') {
					Array.prototype.forEach.call(document.querySelectorAll('.aeropay-qr, #aeropay-box .btn'), function (el) {
						el.remove();
					});
					message.textContent = 'El cobro venció sin pago. Vuelve a comprar para generar un QR nuevo.';
				} else {
					window.setTimeout(poll, 5000);
				}
			})
			.catch(function () {
				window.setTimeout(poll, 5000);
			});
	}

	window.setTimeout(poll, 5000);
})();

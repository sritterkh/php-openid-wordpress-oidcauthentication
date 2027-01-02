/* Settings › OpenID Connect: shows the credential fields of the selected client authentication method. */
(function () {
	'use strict';

	var form = document.getElementById('chevalier-sso-provider-form');
	if (form) {
		var method = form.querySelector('[data-chevalier-sso-method]');
		var requestObjects = form.querySelector('[data-chevalier-sso-request-objects]');
		var binding = form.querySelector('[data-chevalier-sso-binding]');
		var certificateMethods = ['tls_client_auth', 'self_signed_tls_client_auth'];

		var update = function () {
			var value = method.value;
			var usesCertificate = certificateMethods.indexOf(value) !== -1;
			var uses = {
				secret: ['auto', 'client_secret_basic', 'client_secret_post', 'client_secret_jwt'].indexOf(value) !== -1,
				key: ['auto', 'private_key_jwt'].indexOf(value) !== -1 || (usesCertificate && requestObjects.value !== ''),
				certificate: usesCertificate || binding.value === 'mtls'
			};
			form.querySelectorAll('[data-chevalier-sso-uses]').forEach(function (row) {
				row.classList.toggle('chevalier-sso-hidden', !uses[row.getAttribute('data-chevalier-sso-uses')]);
			});
		};

		[method, requestObjects, binding].forEach(function (element) {
			element.addEventListener('change', update);
		});
		update();
	}

	document.querySelectorAll('[data-chevalier-sso-confirm]').forEach(function (button) {
		button.addEventListener('click', function (event) {
			if (!window.confirm(button.getAttribute('data-chevalier-sso-confirm'))) {
				event.preventDefault();
			}
		});
	});
}());

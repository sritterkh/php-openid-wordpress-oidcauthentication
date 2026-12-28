/* Settings › OpenID Connect: shows the credential fields of the selected client authentication method. */
(function () {
	'use strict';

	var form = document.getElementById('oidcauthentication-provider-form');
	if (form) {
		var method = form.querySelector('[data-oidcauthentication-method]');
		var requestObjects = form.querySelector('[data-oidcauthentication-request-objects]');
		var binding = form.querySelector('[data-oidcauthentication-binding]');
		var certificateMethods = ['tls_client_auth', 'self_signed_tls_client_auth'];

		var update = function () {
			var value = method.value;
			var usesCertificate = certificateMethods.indexOf(value) !== -1;
			var uses = {
				secret: ['auto', 'client_secret_basic', 'client_secret_post', 'client_secret_jwt'].indexOf(value) !== -1,
				key: ['auto', 'private_key_jwt'].indexOf(value) !== -1 || (usesCertificate && requestObjects.value !== ''),
				certificate: usesCertificate || binding.value === 'mtls'
			};
			form.querySelectorAll('[data-oidcauthentication-uses]').forEach(function (row) {
				row.classList.toggle('oidcauthentication-hidden', !uses[row.getAttribute('data-oidcauthentication-uses')]);
			});
		};

		[method, requestObjects, binding].forEach(function (element) {
			element.addEventListener('change', update);
		});
		update();
	}

	document.querySelectorAll('[data-oidcauthentication-confirm]').forEach(function (button) {
		button.addEventListener('click', function (event) {
			if (!window.confirm(button.getAttribute('data-oidcauthentication-confirm'))) {
				event.preventDefault();
			}
		});
	});
}());

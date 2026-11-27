(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var testBtn = document.getElementById('wpfh-teb-test-btn');
		var testInput = document.getElementById('wpfh-teb-test-input');
		var testStatus = document.getElementById('wpfh-teb-test-status');
		var clearBtn = document.getElementById('wpfh-teb-clear-log-btn');
		var logTbody = document.getElementById('wpfh-teb-log-tbody');

		if (testBtn && testInput && testStatus && typeof wpfhTebAdmin !== 'undefined') {
			testBtn.addEventListener('click', function () {
				var value = testInput.value.trim();
				testStatus.className = 'wpfh-teb-inline-status';
				if (!value) {
					testStatus.textContent = wpfhTebAdmin.i18n.emptyInput;
					return;
				}
				testStatus.textContent = wpfhTebAdmin.i18n.testing;
				testBtn.disabled = true;

				var formData = new FormData();
				formData.append('action', 'wpfh_teb_test_domain');
				formData.append('nonce', wpfhTebAdmin.nonce);
				formData.append('email', value);

				fetch(wpfhTebAdmin.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				})
					.then(function (resp) {
						return resp.json();
					})
					.then(function (res) {
						if (res && res.success && res.data) {
							testStatus.textContent = res.data.message;
							testStatus.className = 'wpfh-teb-inline-status ' + (res.data.blocked ? 'is-blocked' : 'is-success');
						} else {
							testStatus.textContent = (res && res.data && res.data.message) ? res.data.message : wpfhTebAdmin.i18n.requestFail;
							testStatus.className = 'wpfh-teb-inline-status is-blocked';
						}
					})
					.catch(function () {
						testStatus.textContent = wpfhTebAdmin.i18n.requestFail;
						testStatus.className = 'wpfh-teb-inline-status is-blocked';
					})
					.finally(function () {
						testBtn.disabled = false;
					});
			});
		}

		if (clearBtn && logTbody && typeof wpfhTebAdmin !== 'undefined') {
			clearBtn.addEventListener('click', function () {
				clearBtn.disabled = true;
				var formData = new FormData();
				formData.append('action', 'wpfh_teb_clear_logs');
				formData.append('nonce', wpfhTebAdmin.nonce);

				fetch(wpfhTebAdmin.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: formData
				})
					.then(function (resp) {
						return resp.json();
					})
					.then(function (res) {
						if (res && res.success) {
							logTbody.textContent = '';
							var tr = document.createElement('tr');
							var td = document.createElement('td');
							td.colSpan = 4;
							td.textContent = wpfhTebAdmin.i18n.logCleared;
							tr.appendChild(td);
							logTbody.appendChild(tr);
						}
					})
					.finally(function () {
						clearBtn.disabled = false;
					});
			});
		}
	});
})();

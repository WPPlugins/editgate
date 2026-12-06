/**
 * EditGate Editor Core – Policy Application, Toasts & Save Feedback.
 */
(function (window, document, $) {
	'use strict';

	const cfg = window.EditGateConfig || {};
	const policy = cfg.policy || {};

	const EditGateCore = {
		config: cfg,
		policy: policy,

		init() {
			if (!policy) {
				return;
			}
			this.applyBodyClasses();
			if (policy.restricted) {
				this.bindPostSaveFeedback();
			}
			if (policy.restricted) {
				this.bindBaseRevision();
				if (policy.block_media_global_meta) {
					this.bindMediaModalWarning();
				}
			}
		},

		applyBodyClasses() {
			if (!policy.restricted) {
				return;
			}
			const body = document.body;
			if (!body) {
				return;
			}
			body.classList.add('eg-restricted');
			if (policy.hide_advanced_tab) {
				body.classList.add('eg-hide-advanced');
			}
			if (policy.hide_style_tab) {
				body.classList.add('eg-hide-style');
			}
			if (policy.hide_site_settings) {
				body.classList.add('eg-hide-site-settings');
			}
			if (policy.lock_page_layout) {
				body.classList.add('eg-lock-page-layout');
			}
			if (policy.hide_pro_upsells) {
				body.classList.add('eg-hide-pro-upsells');
			}
		},

		showToast(message, customTitle) {
			const title = customTitle || cfg.strings?.lockedTitle || 'Protected by EditGate';
			const bodyText = message || 'This layout is locked to protect your site design.';

			document.querySelectorAll('.eg-toast').forEach((el) => el.remove());

			const toast = document.createElement('div');
			toast.className = 'eg-toast';
			toast.setAttribute('role', 'status');

			const titleEl = document.createElement('div');
			titleEl.className = 'eg-toast__title';
			titleEl.textContent = title;
			toast.appendChild(titleEl);

			const msgEl = document.createElement('div');
			msgEl.textContent = bodyText;
			toast.appendChild(msgEl);


			document.body.appendChild(toast);
			window.setTimeout(() => {
				toast.remove();
			}, 5500);
		},


		/**
		 * Sends the page-protection revision the client opened the editor with, so the
		 * Save Guard can detect that the agency changed the protection rules mid-session.
		 */
		bindBaseRevision() {
			const rev = parseInt(cfg.baseRevision, 10) || 0;
			if (!rev || !$.ajaxPrefilter) {
				return;
			}
			$.ajaxPrefilter((options) => {
				if (typeof options.data === 'string' && options.data.indexOf('save_builder') !== -1 && options.data.indexOf('editgate_base_revision=') === -1) {
					options.data += '&editgate_base_revision=' + rev;
				}
			});
		},

		bindPostSaveFeedback() {
			$(document).ajaxComplete((_evt, _xhr, settings) => {
				if (!settings || typeof settings.data !== 'string') {
					return;
				}
				if (settings.data.indexOf('save_builder') === -1) {
					return;
				}
				$.post(cfg.ajaxUrl, {
					action: 'editgate_get_save_report',
					nonce: cfg.nonce,
					post_id: cfg.postId
				}, (res) => {
					const report = res?.data?.report;
					if (!report) {
						return;
					}
					if (report.conflict) {
						this.showToast(cfg.strings?.conflictNotice || 'Revision conflict detected. Reload to see latest agency changes.');
					} else if (Array.isArray(report.reverted) && report.reverted.length > 0) {
						const count = report.reverted.length;
						this.showToast((cfg.strings?.revertedPrefix || 'Protected changes reverted:') + ' ' + count + ' item(s). Your allowed edits were saved.');
					}
				});
			});
		},

		bindMediaModalWarning() {
			const observer = new MutationObserver(() => {
				const altInput = document.querySelector('.media-modal .setting[data-setting="alt"]');
				if (altInput && !altInput.dataset.egWarned) {
					altInput.dataset.egWarned = '1';
					const note = document.createElement('p');
					note.style.cssText = 'color:#b45309;font-size:11px;margin:4px 0 0;';
					note.textContent = cfg.strings?.mediaAltWarning || 'Editing alt text here updates it globally across the site.';
					altInput.appendChild(note);
				}
			});
			observer.observe(document.body, { childList: true, subtree: true });
		}
	};

	window.EditGateCore = EditGateCore;
	$(() => EditGateCore.init());
})(window, document, jQuery);

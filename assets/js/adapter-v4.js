/**
 * EditGate – Elementor Editor V4 (Atomic Elements) Adapter.
 *
 * Isolates React-based V4 panel interactions from Classic V3 Marionette hooks:
 * - Hides the atomic Style and Interactions tabs when the Style / Advanced tab is hidden.
 * - The Server-Side Save Guard remains the authoritative enforcement layer.
 */
(function (window, document) {
	'use strict';

	const Core = window.EditGateCore;
	if (!Core || !Core.policy || !Core.policy.restricted) {
		return;
	}

	const policy = Core.policy;


	/**
	 * Hides atomic editing-panel tabs: Style (Hide Style tab) and Interactions (Hide Advanced tab).
	 * Elementor's tabs are ARIA tabs whose ids/aria-controls end in the tab value; the CSS in
	 * editor-guardrails.css covers the same selectors, this catches builds that only expose text.
	 */
	function guardAtomicTabs(root) {
		const hide = [];
		if (policy.hide_style_tab) {
			hide.push('style');
		}
		if (policy.hide_advanced_tab) {
			hide.push('interactions');
		}
		if (!hide.length) {
			return;
		}
		root.querySelectorAll('[role="tab"]').forEach((tab) => {
			if (tab.dataset.egTabGuarded) {
				return;
			}
			const key = ((tab.getAttribute('aria-controls') || '') + ' ' + (tab.id || '') + ' ' + (tab.getAttribute('value') || '')).toLowerCase();
			const text = (tab.textContent || '').trim().toLowerCase();
			const match = hide.some((name) => key.indexOf('-' + name) !== -1 || key.indexOf(name + ' ') === 0 || text === name);
			if (match) {
				tab.dataset.egTabGuarded = '1';
				tab.style.display = 'none';
				tab.setAttribute('aria-hidden', 'true');
				tab.tabIndex = -1;
			}
		});
	}

	function bootV4Observer() {
		const observer = new MutationObserver(() => {
			const panel = document.querySelector('#elementor-panel, [data-testid="atomic-panel"]');
			if (panel) {
				guardAtomicTabs(panel);
			}
		});
		observer.observe(document.body, { childList: true, subtree: true });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootV4Observer);
	} else {
		bootV4Observer();
	}
})(window, document);

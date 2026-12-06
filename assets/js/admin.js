/**
 * EditGate admin UI.
 * - 1-click presets on role panels
 * - Role list switching (all panels stay in the form, so saving keeps every role)
 * - Client lens role switching
 * - Protected pages search / status filter and bulk-select count
 */
(function (window, document) {
	'use strict';

	const presets = (window.EditGateAdmin && window.EditGateAdmin.presets) || {};

	/* ---------- presets ---------- */
	document.addEventListener('change', (e) => {
		if (!e.target || !e.target.classList.contains('eg-preset-select')) {
			return;
		}
		const preset = presets[e.target.value];
		if (!preset || !preset.rules) {
			return;
		}
		const card = e.target.closest('.eg-role-card');
		if (!card) {
			return;
		}
		const rules = preset.rules;
		const boolFields = [
			'hide_advanced_tab',
			'hide_style_tab',
			'hide_site_settings',
			'lock_page_layout',
			'hide_pro_upsells',
			'enforce_save_guard',
			'block_media_global_meta',
		];
		boolFields.forEach((field) => {
			const cb = card.querySelector('input[data-field="' + field + '"]');
			if (cb) {
				cb.checked = !!rules[field];
			}
		});
	});

	/* ---------- shared: pressed-button groups that show one panel ---------- */
	function switcher(buttons, panels, attrBtn, attrPanel, onPick) {
		buttons.forEach((btn) => {
			btn.addEventListener('click', () => {
				const key = btn.getAttribute(attrBtn);
				buttons.forEach((b) => b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'));
				panels.forEach((p) => {
					p.hidden = p.getAttribute(attrPanel) !== key;
				});
				if (onPick) {
					onPick(key);
				}
			});
		});
	}

	/* ---------- role list ---------- */
	const rolesForm = document.querySelector('[data-eg-roles]');
	if (rolesForm) {
		const current = rolesForm.querySelector('[data-eg-role-current]');
		switcher(
			Array.from(rolesForm.querySelectorAll('[data-eg-role]')),
			Array.from(rolesForm.querySelectorAll('[data-eg-role-panel]')),
			'data-eg-role',
			'data-eg-role-panel',
			(key) => {
				if (current) {
					current.value = key;
				}
				if (window.history && window.history.replaceState) {
					const url = new URL(window.location.href);
					url.searchParams.set('role', key);
					url.searchParams.delete('updated');
					window.history.replaceState(null, '', url.toString());
				}
			}
		);
	}

	/* ---------- client lens: switches save instantly, preview follows ---------- */
	const cfg = window.EditGateAdmin || {};
	const i18n = cfg.i18n || {};
	document.querySelectorAll('[data-eg-lens]').forEach((lens) => {
		switcher(
			Array.from(lens.querySelectorAll('[data-eg-lens-role]')),
			Array.from(lens.querySelectorAll('[data-eg-lens-panel]')),
			'data-eg-lens-role',
			'data-eg-lens-panel'
		);
		const master = lens.getAttribute('data-eg-master') === '1';

		lens.querySelectorAll('[data-eg-lens-panel]').forEach((panel) => {
			const roleBox = panel.querySelector('[data-eg-lens-field="enabled"]');
			const list = panel.querySelector('[data-eg-lens-list]');
			const status = panel.querySelector('[data-eg-lens-status]');
			let timer = null;

			const paint = () => {
				const roleOn = master && !!(roleBox && roleBox.checked);
				if (list) {
					list.classList.toggle('is-muted', !roleOn);
				}
				panel.querySelectorAll('[data-eg-lens-field]').forEach((cb) => {
					const field = cb.getAttribute('data-eg-lens-field');
					if (field === 'enabled') {
						return;
					}
					panel.querySelectorAll('[data-eg-demo="' + field + '"]').forEach((el) => {
						el.classList.toggle('is-on', roleOn && cb.checked);
					});
				});
			};

			const say = (text, isError) => {
				if (!status) {
					return;
				}
				status.textContent = text || '';
				status.classList.toggle('is-error', !!isError);
				window.clearTimeout(timer);
				if (text && !isError) {
					timer = window.setTimeout(() => { status.textContent = ''; }, 2500);
				}
			};

			const save = (cb) => {
				if (!cfg.ajaxUrl || !cfg.lensNonce) {
					return;
				}
				const body = new URLSearchParams({
					action: 'editgate_lens_toggle',
					nonce: cfg.lensNonce,
					role: cb.getAttribute('data-role') || '',
					field: cb.getAttribute('data-eg-lens-field') || '',
					value: cb.checked ? '1' : '0'
				});
				cb.disabled = true;
				window.fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
					.then((r) => r.json())
					.then((res) => {
						if (!res || !res.success) {
							throw new Error(res && res.data && res.data.message ? res.data.message : '');
						}
						say(i18n.saved || 'Saved', false);
					})
					.catch((err) => {
						cb.checked = !cb.checked;
						paint();
						say((err && err.message) || i18n.failed || 'Could not save.', true);
					})
					.finally(() => { cb.disabled = false; });
			};

			panel.addEventListener('change', (e) => {
				const cb = e.target && e.target.closest ? e.target.closest('[data-eg-lens-field]') : null;
				if (!cb) {
					return;
				}
				paint();
				save(cb);
			});

			panel.querySelectorAll('[data-eg-spot]').forEach((row) => {
				const key = row.getAttribute('data-eg-spot');
				const spot = (on) => {
					panel.querySelectorAll('[data-eg-demo="' + key + '"]').forEach((el) => el.classList.toggle('is-spot', on));
				};
				row.addEventListener('mouseenter', () => spot(true));
				row.addEventListener('mouseleave', () => spot(false));
				row.addEventListener('focusin', () => spot(true));
				row.addEventListener('focusout', () => spot(false));
			});

			paint();
		});
	});

	/* ---------- snapshots: page filter ---------- */
	const snapshotSearch = document.querySelector('[data-eg-snapshot-search]');
	if (snapshotSearch) {
		const sidebar = snapshotSearch.closest('nav');
		const input = snapshotSearch.querySelector('input');
		const links = Array.from(sidebar.querySelectorAll('[data-eg-snapshot-page]'));
		const empty = sidebar.querySelector('[data-eg-snapshot-empty]');
		const filterPages = () => {
			const query = input.value.trim().toLocaleLowerCase();
			let matches = 0;
			links.forEach((link) => {
				link.hidden = !link.firstElementChild.textContent.toLocaleLowerCase().includes(query);
				matches += Number(!link.hidden);
			});
			empty.hidden = matches > 0;
		};
		snapshotSearch.hidden = false;
		input.addEventListener('input', filterPages);
		filterPages();
	}

	/* ---------- protected pages: filters + bulk ---------- */
	const filters = document.querySelector('[data-eg-filters]');
	const table = document.querySelector('[data-eg-filter-table]');
	if (filters && table) {
		const search = filters.querySelector('[data-eg-filter-search]');
		const statusBtns = Array.from(filters.querySelectorAll('[data-eg-filter-status]'));
		const empty = document.querySelector('[data-eg-filter-empty]');
		const rows = Array.from(table.querySelectorAll('tbody tr'));
		const pressed = statusBtns.find((b) => b.getAttribute('aria-pressed') === 'true');
		let status = pressed ? pressed.getAttribute('data-eg-filter-status') : 'all';

		const apply = () => {
			const q = search ? search.value.trim().toLowerCase() : '';
			let shown = 0;
			rows.forEach((row) => {
				const ok = (status === 'all' || row.dataset.status === status) && (!q || (row.dataset.title || '').indexOf(q) !== -1);
				row.hidden = !ok;
				shown += ok ? 1 : 0;
			});
			if (empty) {
				empty.hidden = shown !== 0;
			}
		};
		statusBtns.forEach((btn) => {
			btn.addEventListener('click', () => {
				status = btn.getAttribute('data-eg-filter-status');
				statusBtns.forEach((b) => b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'));
				apply();
			});
		});
		if (search) {
			search.addEventListener('input', apply);
		}
		apply();

		const submit = document.querySelector('[data-eg-bulk-submit]');
		const count = document.querySelector('[data-eg-bulk-count]');
		const items = Array.from(document.querySelectorAll('[data-eg-bulk-item]'));
		const sync = () => {
			const n = items.filter((i) => i.checked).length;
			if (count) {
				count.textContent = String(n);
			}
			if (submit) {
				submit.disabled = n === 0;
			}
		};
		items.forEach((i) => i.addEventListener('change', sync));
		sync();
	}

})(window, document);

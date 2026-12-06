/**
 * EditGate – Elementor Classic (V3) Adapter.
 *
 * - Admin right-click menu: "Let Client Edit Content" for protected handoff pages.
 * - Blocks Elementor structural commands (delete, move, duplicate, create) for restricted users
 *   via data-dependency hooks, which are the hooks Elementor lets cancel a command.
 * - Renders padlock badges in the Navigator.
 *
 * The Server-Side Save Guard remains the authoritative enforcement layer.
 */
(function (window, $) {
	'use strict';

	const Core = window.EditGateCore;
	if (!Core) {
		return;
	}

	const cfg = Core.config || {};
	const policy = Core.policy || {};
	const str = cfg.strings || {};

	// Control types that never hold client content.
	const NON_CONTENT_TYPES = ['section', 'tab', 'tabs', 'heading', 'raw_html', 'divider', 'button', 'deprecated_notice', 'alert', 'notice', 'hidden'];

	// Elementor V4 atomic layout element types (atomic widgets use elType "widget" + an "e-" widgetType).
	const ATOMIC_LAYOUT_TYPES = ['e-div-block', 'e-flexbox', 'e-grid', 'e-tabs', 'e-tabs-menu', 'e-tab', 'e-tabs-content-area', 'e-tab-content', 'e-component', 'e-form'];

	// Atomic setting keys that are layout, not client content.
	const ATOMIC_NON_CONTENT = ['classes', 'attributes', '_cssid', 'tag', 'interactions'];

	function pagePolicy() {
		return policy.page_policy || {};
	}

	function modelOf(target) {
		return target && target.model ? target.model : target;
	}

	/**
	 * Is this an Elementor V4 atomic element? Accepts a container or a Backbone model.
	 */
	function isAtomic(target) {
		const model = modelOf(target);
		if (!model || typeof model.get !== 'function') {
			return false;
		}
		const elType = String(model.get('elType') || '');
		const widgetType = String(model.get('widgetType') || '');
		return elType.indexOf('e-') === 0 || widgetType.indexOf('e-') === 0;
	}


	function isProtectedPage() {
		const pp = pagePolicy();
		return !!(pp.enabled && pp.default_locked);
	}


	/**
	 * Content-tab control keys of an element (what a client may change when the element is unlocked).
	 */
	function contentFieldKeys(container) {
		if (isAtomic(container)) {
			return atomicContentKeys(container);
		}
		const controls = (container && (container.controls || (container.settings && container.settings.controls))) || {};
		return Object.keys(controls).filter((key) => {
			const c = controls[key] || {};
			if (key.charAt(0) === '_' || key === '__globals__' || key === '__dynamic__') {
				return false;
			}
			if (c.tab && c.tab !== 'content') {
				return false;
			}
			return NON_CONTENT_TYPES.indexOf(c.type) === -1;
		});
	}

	/**
	 * Content props of an atomic element: every prop in its schema (so props the client has not set
	 * yet still count), minus classes, attributes, ID, tag and interactions.
	 */
	function atomicContentKeys(container) {
		const model = modelOf(container);
		const type = model && model.get ? (model.get('widgetType') || model.get('elType')) : '';
		const caches = [window.elementor && window.elementor.widgetsCache, window.elementor && window.elementor.config && window.elementor.config.elements];
		let keys = [];
		caches.forEach((cache) => {
			const entry = cache && type ? cache[type] : null;
			if (!keys.length && entry && entry.atomic_props_schema) {
				keys = Object.keys(entry.atomic_props_schema);
			}
		});
		if (!keys.length) {
			const settings = container && container.settings;
			const values = settings && typeof settings.toJSON === 'function' ? settings.toJSON() : {};
			keys = Object.keys(values || {});
		}
		return keys.filter((key) => key.charAt(0) !== '_' && ATOMIC_NON_CONTENT.indexOf(key) === -1);
	}

	function savePagePolicy(updated, doneMessage) {
		return $.post(cfg.ajaxUrl, {
			action: 'editgate_save_page_policy',
			nonce: cfg.nonce,
			post_id: cfg.postId,
			policy: JSON.stringify(updated)
		}).done((res) => {
			if (res && res.success && res.data && res.data.policy) {
				policy.page_policy = res.data.policy;
				Core.showToast(doneMessage, 'EditGate');
				refreshNavigatorBadges();
			} else {
				Core.showToast((res && res.data && res.data.message) || str.policySaveError || 'Could not save.', 'EditGate');
			}
		}).fail((xhr) => {
			const msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
			Core.showToast(msg || str.policySaveError || 'Could not save.', 'EditGate');
		});
	}

	function toggleClientEditable(container) {
		const pp = JSON.parse(JSON.stringify(pagePolicy()));
		const fields = pp.editable_fields && !Array.isArray(pp.editable_fields) ? pp.editable_fields : {};
		const id = container.id;
		if (fields[id]) {
			delete fields[id];
			pp.editable_fields = fields;
			return savePagePolicy(pp, str.disallowDone || 'Locked again.');
		}
		const keys = contentFieldKeys(container);
		const model = container.model;
		fields[id] = {
			fields: keys,
			label: (model && (model.get('widgetType') || model.get('elType'))) || ''
		};
		pp.editable_fields = fields;
		return savePagePolicy(pp, str.allowEditDone || 'Client can edit this element.');
	}


	function registerAdminContextMenu() {
		if (policy.restricted || !cfg.isAdmin || !window.elementor || !window.elementor.hooks) {
			return;
		}

		const targets = ['widget', 'container', 'section', 'column'].concat(ATOMIC_LAYOUT_TYPES);
		targets.forEach((elType) => {
			window.elementor.hooks.addFilter('elements/' + elType + '/contextMenuGroups', (groups, view) => {
				if (!view || typeof view.getContainer !== 'function') {
					return groups;
				}
				// Elementor builds the menu groups before the view model is initialized.
				const getContainer = () => view.getContainer();
				const actions = [];

				// Protected handoff page tools.
				if (isProtectedPage()) {
					actions.push({
						name: 'eg_client_edit',
						icon: 'eicon-edit',
						title: () => (pagePolicy().editable_fields || {})[getContainer().id]
							? (str.disallowEdit || 'Stop Client Content Edits')
							: (str.allowEdit || 'Let Client Edit Content'),
						callback: () => toggleClientEditable(getContainer())
					});
				}


				if (actions.length) {
					groups.push({
						name: 'editgate',
						actions: actions
					});
				}
				return groups;
			});
		});
	}



	/**
	 * Is a structural change on this element blocked?
	 *
	 * @param {Object}  container Element being deleted / moved / duplicated, or the parent receiving a new child.
	 * @param {boolean} isTarget  True when the container is the parent receiving a child.
	 */
	function isStructurallyProtected(container, isTarget) {
		// On a protected page nothing may be added, moved, duplicated or deleted.
		if (!policy.page_policy_active || !isProtectedPage()) {
			return false;
		}
		return !container || container.id === 'document' ? !!isTarget : true;
	}

	function shouldBlock(command, args) {
		args = args || {};
		const containers = args.containers || (args.container ? [args.container] : []);
		if (command === 'document/elements/create') {
			return containers.some((c) => isStructurallyProtected(c, true));
		}
		if (command === 'document/elements/move' && args.target && isStructurallyProtected(args.target, true)) {
			return true;
		}
		return containers.some((c) => isStructurallyProtected(c, false));
	}

	/*
	 * Drag guards: stop a drag before it starts when the move would be blocked anyway, and refuse
	 * drops into locked containers while the drag is still in the air. This is only a usability layer:
	 * the command guards below and the server-side Save Guard stay the real enforcement.
	 */
	const LAYOUT_TYPES = ['section', 'column', 'container'];

	function containerFromNode(node) {
		const el = node && node.closest ? node.closest('.elementor-element[data-id]') : null;
		if (!el || !window.elementor || typeof window.elementor.getContainer !== 'function') {
			return null;
		}
		try {
			return window.elementor.getContainer(el.getAttribute('data-id')) || null;
		} catch (_err) {
			return null;
		}
	}

	function isLayout(container) {
		const type = container && container.model && container.model.get && container.model.get('elType');
		return !!type && (LAYOUT_TYPES.indexOf(type) !== -1 || (type !== 'widget' && type.indexOf('e-') === 0));
	}

	function moveBlocked(container) {
		return !!container && shouldBlock('document/elements/move', { container: container });
	}

	// Where a drop over this node would land: inside a hovered layout element, else beside the hovered widget.
	function dropBlocked(node) {
		const hovered = containerFromNode(node);
		if (!hovered) {
			return shouldBlock('document/elements/create', { container: { id: 'document' } });
		}
		const target = isLayout(hovered) ? hovered : hovered.parent;
		return shouldBlock('document/elements/create', { container: target && target.id ? target : { id: 'document' } });
	}

	let dragToastAt = 0;
	function dragToast() {
		const now = Date.now();
		if (now - dragToastAt > 2500) {
			dragToastAt = now;
			Core.showToast();
		}
	}

	// Mouse-driven sorters (top-level sections on the canvas, rows in the Structure panel) start on
	// mousedown; stopping it there keeps clicks (select / edit) working.
	function guardMouseDrag(root, findContainer) {
		let pending = null;
		root.addEventListener('mousedown', (event) => {
			pending = null;
			if (event.button !== 0 || !policy.restricted) {
				return;
			}
			const container = findContainer(event.target);
			if (container && moveBlocked(container)) {
				event.stopPropagation();
				pending = { x: event.clientX, y: event.clientY };
			}
		}, true);
		root.addEventListener('mousemove', (event) => {
			if (pending && event.buttons === 1 && Math.abs(event.clientX - pending.x) + Math.abs(event.clientY - pending.y) > 6) {
				pending = null;
				dragToast();
			}
		}, true);
		root.addEventListener('mouseup', () => {
			pending = null;
		}, true);
	}

	function bindPreviewDragGuards() {
		const doc = window.elementor && window.elementor.$previewContents && window.elementor.$previewContents[0];
		if (!doc || doc.__editgateDragGuards) {
			return;
		}
		doc.__editgateDragGuards = true;

		// Native drag (widgets and inner elements).
		doc.addEventListener('dragstart', (event) => {
			if (policy.restricted && moveBlocked(containerFromNode(event.target))) {
				event.preventDefault();
				event.stopImmediatePropagation();
				dragToast();
			}
		}, true);

		// Drops from the canvas or the Elements panel into a locked part of the page.
		['dragenter', 'dragover'].forEach((type) => {
			doc.addEventListener(type, (event) => {
				if (policy.restricted && dropBlocked(event.target)) {
					event.stopImmediatePropagation();
					if (event.dataTransfer) {
						event.dataTransfer.dropEffect = 'none';
					}
				}
			}, true);
		});
		doc.addEventListener('drop', (event) => {
			if (policy.restricted && dropBlocked(event.target)) {
				event.preventDefault();
				event.stopImmediatePropagation();
				dragToast();
			}
		}, true);

		// Top-level sections are sorted with their move handle.
		guardMouseDrag(doc, (node) => (node.closest && node.closest('.elementor-editor-element-edit') ? containerFromNode(node) : null));
	}

	let navigatorGuarded = false;
	function bindNavigatorDragGuards() {
		// The Structure panel is built lazily, so listen on the editor document and match its rows.
		// Its sorter skips rows marked data-locked="true": mark the pressed row for the length of the
		// press, so clicking still selects the element but dragging does not start.
		if (navigatorGuarded) {
			return;
		}
		navigatorGuarded = true;
		let marked = null;
		let pending = null;
		const unmark = () => {
			if (marked) {
				marked.removeAttribute('data-locked');
				marked = null;
			}
			pending = null;
		};
		document.addEventListener('mousedown', (event) => {
			unmark();
			if (event.button !== 0 || !policy.restricted || !event.target.closest) {
				return;
			}
			const row = event.target.closest('#elementor-navigator .elementor-navigator__element[data-id]');
			if (!row || row.getAttribute('data-locked') === 'true' || !window.elementor) {
				return;
			}
			let container = null;
			try {
				container = window.elementor.getContainer(row.getAttribute('data-id'));
			} catch (_err) {
				container = null;
			}
			if (moveBlocked(container)) {
				row.setAttribute('data-locked', 'true');
				marked = row;
				pending = { x: event.clientX, y: event.clientY };
			}
		}, true);
		document.addEventListener('mousemove', (event) => {
			if (pending && event.buttons === 1 && Math.abs(event.clientX - pending.x) + Math.abs(event.clientY - pending.y) > 6) {
				pending = null;
				dragToast();
			}
		}, true);
		document.addEventListener('mouseup', () => window.setTimeout(unmark, 0), true);
	}

	function bindDragGuards() {
		if (!policy.restricted) {
			return;
		}
		bindPreviewDragGuards();
		bindNavigatorDragGuards();
	}

	let guardsRegistered = false;

	function registerCommandGuards() {
		if (guardsRegistered || !policy.restricted || !window.$e || !window.$e.hooks || !window.$e.modules) {
			return;
		}
		guardsRegistered = true;

		const guardedCommands = [
			'document/elements/delete',
			'document/elements/move',
			'document/elements/duplicate',
			'document/elements/create',
			'document/elements/paste'
		];

		const hookData = window.$e.modules.hookData;
		const Dependency = hookData && hookData.Dependency;

		guardedCommands.forEach((cmd) => {
			try {
				if (Dependency && typeof window.$e.hooks.registerDataDependency === 'function') {
					// Dependency hooks run before the command; returning false cancels it.
					class EditGateDependency extends Dependency {
						getCommand() {
							return cmd;
						}
						getId() {
							return 'editgate-guard-' + cmd.replace(/\//g, '-');
						}
						getConditions(args) {
							return shouldBlock(cmd, args);
						}
						apply() {
							Core.showToast();
							return false;
						}
					}
					window.$e.hooks.registerDataDependency(new EditGateDependency());
				}
			} catch (_err) {
				// Server-Side Save Guard still reverts the change on save.
			}
		});
	}

	function refreshNavigatorBadges() {
		if (!window.elementor || !window.elementor.elements) {
			return;
		}
		const fields = (isProtectedPage() && pagePolicy().editable_fields) || {};
		const walk = (models) => {
			if (!models || !models.forEach) {
				return;
			}
			models.forEach((model) => {
				const id = model.get('id');
				let mode = '';
				if (!mode && fields[id]) {
					mode = 'client_editable';
				}
				const navEl = document.querySelector('#elementor-navigator .elementor-navigator__item[data-model-cid="' + model.cid + '"] .elementor-navigator__element__title');

				if (navEl) {
					const existing = navEl.querySelector('.eg-nav-padlock');
					if (existing) {
						existing.remove();
					}
					if (mode) {
						const open = mode === 'client_editable';
						const badge = document.createElement('span');
						badge.className = 'eg-nav-padlock' + (open ? ' eg-nav-padlock--zone' : '');
						badge.title = 'EditGate: ' + mode.replace(/_/g, ' ');
						badge.textContent = open ? '🔓' : '🔒';
						navEl.appendChild(badge);
					}
				}
				const children = model.get('elements');
				if (children) {
					walk(children);
				}
			});
		};
		walk(window.elementor.elements);
	}

	let registeredHooks;
	function bindEditor() {
		const hooks = window.elementor?.hooks;
		if (!hooks || typeof hooks.addFilter !== 'function' || registeredHooks === hooks) {
			return;
		}
		registeredHooks = hooks;
		registerAdminContextMenu();
		registerCommandGuards();
		bindDragGuards();
		if (window.elementor && window.elementor.on) {
			window.elementor.on('document:loaded', () => {
				registerCommandGuards();
				bindDragGuards();
				window.setTimeout(refreshNavigatorBadges, 1000);
			});
			window.elementor.on('preview:loaded', bindDragGuards);
		}
		window.setTimeout(refreshNavigatorBadges, 1500);
	}
	$(window).on('elementor:init', bindEditor);
	bindEditor();

	// Expose for debugging / tests.
	Core.v3 = { shouldBlock: shouldBlock, contentFieldKeys: contentFieldKeys, isAtomic: isAtomic };
})(window, jQuery);

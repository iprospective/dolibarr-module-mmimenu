/* Copyright (C) 2026 MMI Mathieu Moulin iProspective <contact@iprospective.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * mmimenu (RM4262) — sur le menu eldy, sans le remplacer :
 *  - menu du haut : volets multi-niveaux (arbre eldy servi par ajax/tree.php, mis en cache dans
 *    sessionStorage), ouverture au survol (délais réglables, tolérance en diagonale) ou au clic
 *    (Échap ou clic ailleurs pour fermer) ;
 *  - menu de gauche natif posé en surimpression et escamotable : poignée (clic, survol), bord de
 *    l'écran, raccourci clavier ; épinglage en option, mémorisé pour l'utilisateur.
 * La configuration effective (globale + préférences de l'utilisateur) arrive dans l'en-tête
 * (window.mmimenuConf, class/actions_mmimenu.class.php), avec la classe du body déjà posée.
 */
(function () {
	'use strict';

	var C = null;
	var initDone = false;

	function el(tag, cls, attrs) {
		var e = document.createElement(tag);
		if (cls) {
			e.className = cls;
		}
		if (attrs) {
			Object.keys(attrs).forEach(function (k) { e.setAttribute(k, attrs[k]); });
		}
		return e;
	}

	function isTyping(target) {
		if (!target) {
			return false;
		}
		var tag = (target.tagName || '').toLowerCase();
		return tag === 'input' || tag === 'textarea' || tag === 'select' || target.isContentEditable;
	}

	/* ------------------------------------------------------------------ arbre (cache navigateur) */

	var tree = null;
	var treeWaiters = [];
	var treeLoading = false;

	function cacheKey() {
		return 'mmimenu.tree.' + C.userId;
	}

	function loadTree(cb) {
		if (tree) {
			cb(tree);
			return;
		}
		treeWaiters.push(cb);
		if (treeLoading) {
			return;
		}
		treeLoading = true;
		try {
			var raw = window.sessionStorage.getItem(cacheKey());
			if (raw) {
				var o = JSON.parse(raw);
				if (o && o.version === C.version && (Date.now() - o.at) < C.cacheTtl * 1000 && o.menus) {
					return treeReady(o.menus);
				}
			}
		} catch (e) { /* stockage indisponible : on charge */ }
		fetch(C.treeUrl, {credentials: 'same-origin', headers: {'Accept': 'application/json'}})
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(function (d) {
				if (!d || !d.menus) {
					treeLoading = false;
					return;
				}
				try {
					window.sessionStorage.setItem(cacheKey(), JSON.stringify({version: d.version, at: Date.now(), menus: d.menus}));
				} catch (e) { /* quota : sans cache */ }
				treeReady(d.menus);
			})
			.catch(function () { treeLoading = false; });
	}

	function treeReady(menus) {
		tree = menus;
		treeLoading = false;
		var w = treeWaiters;
		treeWaiters = [];
		w.forEach(function (cb) { cb(tree); });
	}

	/* ------------------------------------------------------------------ menu du haut */

	var top = {
		stack: [],          // [{panel, owner (li ou item), active (item)}]
		openTimer: null,
		closeTimer: null,
		aimTimer: null,
		points: [],
		lastPointer: 'mouse',
		owner: null          // li du menu du haut dont le volet est ouvert
	};

	function topLis() {
		return Array.prototype.slice.call(document.querySelectorAll('#tmenu_tooltip li[id^="mainmenutd_"]'))
			.filter(function (li) { return !li.classList.contains('menuhider'); });
	}

	function idselOf(li) {
		return li.id.replace(/^mainmenutd_/, '');
	}

	function nodesFor(li) {
		var t = tree && tree[idselOf(li)];
		return t && t.items && t.items.length ? t : null;
	}

	function renderPanel(nodes, depth, home) {
		var panel = el('div', 'mmimenu-drop mmimenu-depth-' + depth, {role: 'menu'});
		if (home) {
			nodes = [{t: '<span class="fas fa-home pictofixedwidth" aria-hidden="true"></span>' + C.i18n.dashboard, u: home, e: 1}].concat(nodes);
		}
		nodes.forEach(function (node) {
			var item = el('div', 'mmimenu-item' + (node.e ? '' : ' mmimenu-disabled') + (node.c ? ' mmimenu-parent' : ''));
			var link;
			if (node.u && node.e) {
				link = el('a', 'mmimenu-link', {href: node.u, role: 'menuitem'});
				if (node.g) {
					link.setAttribute('target', node.g);
				}
			} else {
				link = el('span', 'mmimenu-link', {role: 'menuitem', tabindex: '-1'});
				if (!node.e) {
					link.setAttribute('aria-disabled', 'true');
				}
			}
			link.innerHTML = (node.p || '') + node.t;
			if (node.c) {
				link.setAttribute('aria-haspopup', 'true');
				link.appendChild(el('span', 'mmimenu-arrow fas fa-chevron-right', {'aria-hidden': 'true'}));
			}
			item.appendChild(link);
			item._node = node;
			item._depth = depth;
			item.addEventListener('mouseenter', function () { onItemEnter(item); });
			if (node.c) {
				link.addEventListener('click', function (ev) {
					if (!(node.u && node.e)) {
						ev.preventDefault();
						activate(item, true);
					}
				});
			}
			panel.appendChild(item);
		});
		panel.addEventListener('mouseenter', cancelClose);
		panel.addEventListener('mouseleave', scheduleClose);
		panel.addEventListener('keydown', onPanelKey);
		document.body.appendChild(panel);
		return panel;
	}

	function place(panel, x, y, altRight) {
		var margin = 6;
		panel.style.maxHeight = (window.innerHeight - 2 * margin) + 'px';
		panel.style.left = Math.max(margin, x) + 'px';
		panel.style.top = y + 'px';
		var r = panel.getBoundingClientRect();
		if (r.right > window.innerWidth - margin) {
			var nx = (altRight !== undefined ? altRight : window.innerWidth - margin) - r.width;
			panel.style.left = Math.max(margin, nx) + 'px';
			panel.classList.add('mmimenu-flip');
		}
		r = panel.getBoundingClientRect();
		if (r.bottom > window.innerHeight - margin) {
			panel.style.top = Math.max(margin, window.innerHeight - margin - r.height) + 'px';
		}
	}

	function openTop(li, focusFirst) {
		var t = nodesFor(li);
		if (!t) {
			return;
		}
		if (top.owner === li && top.stack.length) {
			return;
		}
		closeTop();
		var home = (C.top.mode === 'click' || top.lastPointer === 'touch') ? t.u : '';
		var panel = renderPanel(t.items, 0, home);
		var r = li.getBoundingClientRect();
		place(panel, r.left, r.bottom);
		top.stack = [{panel: panel, owner: li, active: null}];
		top.owner = li;
		li.classList.add('mmimenu-open');
		li.setAttribute('aria-expanded', 'true');
		if (focusFirst) {
			focusItem(panel.querySelector('.mmimenu-item'));
		}
	}

	function truncate(depth) {
		while (top.stack.length > depth + 1) {
			var s = top.stack.pop();
			s.panel.remove();
		}
		var cur = top.stack[depth];
		if (cur && cur.active) {
			cur.active.classList.remove('mmimenu-active');
			cur.active = null;
		}
	}

	function closeTop() {
		clearTimeout(top.openTimer);
		clearTimeout(top.closeTimer);
		clearTimeout(top.aimTimer);
		top.stack.forEach(function (s) { s.panel.remove(); });
		top.stack = [];
		if (top.owner) {
			top.owner.classList.remove('mmimenu-open');
			top.owner.setAttribute('aria-expanded', 'false');
		}
		top.owner = null;
	}

	function activate(item, toggle) {
		var d = item._depth;
		var level = top.stack[d];
		if (!level) {
			return;
		}
		if (level.active === item) {
			if (toggle && top.stack[d + 1]) {
				truncate(d);
			}
			return;
		}
		truncate(d);
		level.active = item;
		item.classList.add('mmimenu-active');
		if (item._node.c) {
			var sub = renderPanel(item._node.c, d + 1, '');
			var r = item.getBoundingClientRect();
			place(sub, r.right - 2, r.top - 4, r.left + 2);
			top.stack.push({panel: sub, owner: item, active: null});
		}
	}

	// Tolérance en diagonale (« menu-aim ») : la souris file vers le sous-volet ouvert ⇒ on attend
	function aiming(depth) {
		if (!C.top.aim || !top.stack[depth + 1] || top.points.length < 2) {
			return false;
		}
		var sub = top.stack[depth + 1].panel.getBoundingClientRect();
		var prev = top.points[0];
		var cur = top.points[top.points.length - 1];
		var flipped = top.stack[depth + 1].panel.classList.contains('mmimenu-flip');
		var x = flipped ? sub.right : sub.left;
		var up = {x: x, y: sub.top - 30};
		var down = {x: x, y: sub.bottom + 30};
		function slope(a, b) { return (b.y - a.y) / ((b.x - a.x) || 0.0001); }
		if (flipped) {
			return slope(cur, up) > slope(prev, up) && slope(cur, down) < slope(prev, down);
		}
		return slope(cur, up) < slope(prev, up) && slope(cur, down) > slope(prev, down);
	}

	function onItemEnter(item) {
		cancelClose();
		clearTimeout(top.aimTimer);
		var d = item._depth;
		if (top.stack[d] && top.stack[d].active !== item && aiming(d)) {
			top.aimTimer = setTimeout(function () {
				if (item.matches(':hover')) {
					activate(item);
				}
			}, 180);
			return;
		}
		activate(item);
	}

	function scheduleClose() {
		if (C.top.mode !== 'hover') {
			return;
		}
		clearTimeout(top.closeTimer);
		top.closeTimer = setTimeout(closeTop, C.top.closeDelay);
	}

	function cancelClose() {
		clearTimeout(top.closeTimer);
	}

	function focusItem(item) {
		if (!item) {
			return;
		}
		var link = item.querySelector('.mmimenu-link');
		if (link) {
			if (!link.hasAttribute('tabindex') && link.tagName !== 'A') {
				link.setAttribute('tabindex', '-1');
			}
			link.focus();
		}
	}

	function onPanelKey(ev) {
		var item = ev.target.closest && ev.target.closest('.mmimenu-item');
		if (!item) {
			return;
		}
		var d = item._depth;
		var items = Array.prototype.slice.call(item.parentNode.querySelectorAll(':scope > .mmimenu-item'));
		var i = items.indexOf(item);
		if (ev.key === 'ArrowDown') {
			ev.preventDefault();
			focusItem(items[(i + 1) % items.length]);
		} else if (ev.key === 'ArrowUp') {
			ev.preventDefault();
			focusItem(items[(i - 1 + items.length) % items.length]);
		} else if (ev.key === 'ArrowRight' && item._node.c) {
			ev.preventDefault();
			activate(item);
			var sub = top.stack[d + 1];
			if (sub) {
				focusItem(sub.panel.querySelector('.mmimenu-item'));
			}
		} else if (ev.key === 'ArrowLeft' && d > 0) {
			ev.preventDefault();
			var parent = top.stack[d].owner;
			truncate(d - 1);
			focusItem(parent);
		}
	}

	function initTop() {
		var lis = topLis();
		if (!lis.length) {
			return;
		}
		document.addEventListener('pointerdown', function (ev) { top.lastPointer = ev.pointerType || 'mouse'; }, true);
		document.addEventListener('mousemove', function (ev) {
			if (!top.stack.length) {
				return;
			}
			top.points.push({x: ev.clientX, y: ev.clientY});
			if (top.points.length > 3) {
				top.points.shift();
			}
		});

		lis.forEach(function (li) {
			li.addEventListener('mouseenter', function () {
				cancelClose();
				loadTree(function () {
					if (!nodesFor(li)) {
						return;
					}
					if (top.stack.length && top.owner !== li) {
						openTop(li);		// barre de menus : un volet ouvert suit la souris sans délai
						return;
					}
					if (C.top.mode === 'hover') {
						clearTimeout(top.openTimer);
						top.openTimer = setTimeout(function () { openTop(li); }, C.top.openDelay);
					}
				});
			});
			li.addEventListener('mouseleave', function () {
				clearTimeout(top.openTimer);
				scheduleClose();
			});
			li.addEventListener('click', function (ev) {
				if (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button > 0 || !nodesFor(li)) {
					return;
				}
				var touch = top.lastPointer === 'touch';
				if (C.top.mode === 'click' || touch) {
					// clic : ouvre / ferme ; au toucher, le premier appui ouvre, le second suit le lien
					if (top.owner === li && top.stack.length) {
						if (C.top.mode === 'click') {
							ev.preventDefault();
							closeTop();
						}
						return;
					}
					ev.preventDefault();
					openTop(li);
				}
			});
			li.addEventListener('keydown', function (ev) {
				if (ev.key === 'ArrowDown' && nodesFor(li)) {
					ev.preventDefault();
					openTop(li, true);
				}
			});
			li.setAttribute('aria-expanded', 'false');
		});

		document.addEventListener('mousedown', function (ev) {
			if (!top.stack.length) {
				return;
			}
			var inside = top.stack.some(function (s) { return s.panel.contains(ev.target); }) || (top.owner && top.owner.contains(ev.target));
			if (!inside) {
				closeTop();
			}
		});
		window.addEventListener('resize', closeTop);
		window.addEventListener('scroll', function () {
			if (!top.stack.length || !top.owner) {
				return;
			}
			var r = top.owner.getBoundingClientRect();
			if (r.bottom < 0) {
				closeTop();
				return;
			}
			truncate(0);
			top.stack[0].panel.style.top = r.bottom + 'px';
		}, {passive: true});

		// Préchargement à l'inactivité : le premier survol est alors instantané
		var idle = window.requestIdleCallback || function (f) { return setTimeout(f, 400); };
		idle(function () { loadTree(markParents); });
	}

	function markParents() {
		topLis().forEach(function (li) {
			if (nodesFor(li)) {
				li.classList.add('mmimenu-has');
				li.setAttribute('aria-haspopup', 'true');
			}
		});
	}

	/* ------------------------------------------------------------------ menu de gauche */

	// suppress : après une fermeture, la poignée ou le bord peuvent se retrouver sous la souris (le menu
	// les recouvrait) ; le navigateur y voit un survol qui rouvrirait le menu. On l'ignore tant que la
	// souris n'en est pas sortie.
	var left = {nav: null, openTimer: null, closeTimer: null, openedBy: '', handle: null, edge: null, suppress: false};

	function parseShortcut(s) {
		var parts = String(s || '').split('+').map(function (p) { return p.trim().toLowerCase(); }).filter(Boolean);
		if (!parts.length) {
			return null;
		}
		var k = {alt: false, ctrl: false, shift: false, meta: false, key: parts.pop()};
		parts.forEach(function (p) {
			if (p === 'alt' || p === 'option') {
				k.alt = true;
			} else if (p === 'ctrl' || p === 'control') {
				k.ctrl = true;
			} else if (p === 'shift' || p === 'maj') {
				k.shift = true;
			} else if (p === 'meta' || p === 'cmd') {
				k.meta = true;
			}
		});
		return k;
	}

	function shortcutMatches(k, ev) {
		if (!k || ev.altKey !== k.alt || ev.ctrlKey !== k.ctrl || ev.shiftKey !== k.shift || ev.metaKey !== k.meta) {
			return false;
		}
		var key = (ev.key || '').toLowerCase();
		var code = (ev.code || '').toLowerCase();		// Alt+lettre sous macOS : ev.key est un caractère spécial
		return key === k.key || code === 'key' + k.key || code === k.key;
	}

	function setTopOffset() {
		var head = document.getElementById('id-top');
		var h = head ? Math.max(0, head.getBoundingClientRect().bottom) : 0;
		document.documentElement.style.setProperty('--mmimenu-top', h + 'px');
	}

	function leftOpen(by) {
		clearTimeout(left.closeTimer);
		setTopOffset();
		document.body.classList.add('mmimenu-left-open');
		left.openedBy = by;
		if (left.handle) {
			left.handle.setAttribute('aria-expanded', 'true');
		}
	}

	function leftClose() {
		clearTimeout(left.openTimer);
		clearTimeout(left.closeTimer);
		left.suppress = true;
		document.body.classList.remove('mmimenu-left-open', 'mmimenu-left-peek', 'mmimenu-left-stay');
		left.openedBy = '';
		if (left.handle) {
			left.handle.setAttribute('aria-expanded', 'false');
		}
	}

	function leftIsOpen() {
		return document.body.classList.contains('mmimenu-left-open');
	}

	function leftHoverOpen() {
		clearTimeout(left.closeTimer);
		if (leftIsOpen() || left.suppress) {
			return;
		}
		clearTimeout(left.openTimer);
		left.openTimer = setTimeout(function () {
			if (!leftIsOpen()) {
				leftOpen('hover');
			}
		}, C.left.openDelay);
	}

	function leftHoverLeave() {
		clearTimeout(left.openTimer);
		if (left.openedBy === 'hover') {
			clearTimeout(left.closeTimer);
			left.closeTimer = setTimeout(leftClose, C.left.closeDelay);
		}
	}

	function setPinned(pinned) {
		document.body.classList.toggle('mmimenu-left-pinned', pinned);
		document.body.classList.toggle('mmimenu-left-overlay', !pinned);
		leftClose();
		var body = new URLSearchParams();
		body.set('token', C.token);
		body.set('pinned', pinned ? '1' : '0');
		fetch(C.prefUrl, {method: 'POST', credentials: 'same-origin', body: body}).catch(function () {});
	}

	function leftAbort() {
		document.body.classList.remove('mmimenu-left-overlay', 'mmimenu-left-pinned', 'mmimenu-left-open', 'mmimenu-left-peek', 'mmimenu-left-stay');
	}

	function initLeft() {
		var nav = document.querySelector('.side-nav');
		var inner = document.getElementById('id-left');
		if (!nav || !inner) {
			return leftAbort();
		}
		// Écran réduit : Dolibarr a déjà son propre masquage (menuhider) — on n'y touche pas
		var hider = document.querySelector('li.menuhider');
		if (hider && window.getComputedStyle(hider).display !== 'none') {
			return leftAbort();
		}
		left.nav = nav;
		setTopOffset();
		window.addEventListener('resize', setTopOffset);

		// Outils en tête du menu : épingler / désépingler, fermer
		var tools = el('div', 'mmimenu-left-tools');
		if (C.left.pin) {
			var pin = el('button', 'mmimenu-tool mmimenu-pin', {type: 'button'});
			pin.innerHTML = '<span class="fas fa-thumbtack" aria-hidden="true"></span>';
			var syncPin = function () {
				var p = document.body.classList.contains('mmimenu-left-pinned');
				pin.title = p ? C.i18n.unpin : C.i18n.pin;
				pin.setAttribute('aria-pressed', p ? 'true' : 'false');
			};
			pin.addEventListener('click', function () {
				setPinned(!document.body.classList.contains('mmimenu-left-pinned'));
				syncPin();
			});
			tools.appendChild(pin);
			left.syncPin = syncPin;
		}
		var close = el('button', 'mmimenu-tool mmimenu-close', {type: 'button', title: C.i18n.close});
		close.innerHTML = '<span class="fas fa-times" aria-hidden="true"></span>';
		close.addEventListener('click', leftClose);
		tools.appendChild(close);
		inner.insertBefore(tools, inner.firstChild);

		var peeking = document.body.classList.contains('mmimenu-left-peek');
		var staying = document.body.classList.contains('mmimenu-left-stay');
		leftAbort();
		document.body.classList.add(C.left.pin && C.left.pinned ? 'mmimenu-left-pinned' : 'mmimenu-left-overlay');
		if (staying && document.body.classList.contains('mmimenu-left-overlay')) {
			// Maintien : on arrive d'un lien du menu de gauche, la souris y est sans doute encore. Il reste
			// affiché ; au premier mouvement hors du menu, il se replie (délai de disparition).
			document.body.classList.add('mmimenu-left-open', 'mmimenu-left-peek');
			left.openedBy = 'hover';
			var firstMove = function (ev) {
				document.removeEventListener('mousemove', firstMove);
				document.body.classList.remove('mmimenu-left-peek');
				if (!nav.contains(ev.target)) {
					leftHoverLeave();
				}
			};
			document.addEventListener('mousemove', firstMove);
		} else if (peeking && document.body.classList.contains('mmimenu-left-overlay')) {
			// Aperçu à l'arrivée : déjà affiché (classes posées dans l'en-tête), replié après le délai si
			// la souris n'est pas dessus ; sinon il se comporte comme ouvert au survol
			document.body.classList.add('mmimenu-left-open', 'mmimenu-left-peek');
			left.openedBy = 'hover';
			left.closeTimer = setTimeout(function () {
				document.body.classList.remove('mmimenu-left-peek');
				if (!nav.matches(':hover')) {
					leftClose();
				}
			}, C.left.peekDelay);
		}
		if (left.syncPin) {
			left.syncPin();
		}

		var recall = C.left.recall || [];
		var title = C.i18n.menu + (recall.indexOf('shortcut') >= 0 && C.left.shortcut ? ' (' + C.left.shortcut + ')' : '');
		if (recall.indexOf('handle_click') >= 0 || recall.indexOf('handle_hover') >= 0) {
			var handle = el('button', 'mmimenu-handle', {type: 'button', title: title, 'aria-label': title, 'aria-expanded': 'false'});
			handle.innerHTML = '<span class="fas fa-bars" aria-hidden="true"></span>';
			if (recall.indexOf('handle_click') >= 0) {
				handle.addEventListener('click', function () {
					if (leftIsOpen() && left.openedBy !== 'hover') {
						leftClose();
					} else {
						leftOpen('click');
					}
				});
			}
			if (recall.indexOf('handle_hover') >= 0) {
				handle.addEventListener('mouseenter', leftHoverOpen);
				handle.addEventListener('mouseleave', leftHoverLeave);
			}
			document.body.appendChild(handle);
			left.handle = handle;
		}
		if (recall.indexOf('edge_hover') >= 0) {
			var edge = el('div', 'mmimenu-edge', {'aria-hidden': 'true'});
			edge.addEventListener('mouseenter', leftHoverOpen);
			edge.addEventListener('mouseleave', leftHoverLeave);
			document.body.appendChild(edge);
			left.edge = edge;
		}
		left.suppress = false;
		document.addEventListener('mousemove', function (ev) {
			if (left.suppress && !(left.handle && left.handle.contains(ev.target)) && !(left.edge && left.edge.contains(ev.target))) {
				left.suppress = false;
			}
		}, {passive: true});
		var sc = recall.indexOf('shortcut') >= 0 ? parseShortcut(C.left.shortcut) : null;
		if (sc) {
			document.addEventListener('keydown', function (ev) {
				if (!document.body.classList.contains('mmimenu-left-overlay')) {
					return;
				}
				if (!sc.alt && !sc.ctrl && !sc.meta && isTyping(ev.target)) {
					return;
				}
				if (shortcutMatches(sc, ev)) {
					ev.preventDefault();
					if (leftIsOpen()) {
						leftClose();
					} else {
						leftOpen('key');
						var first = nav.querySelector('#id-left a[href]');
						if (first) {
							first.focus();
						}
					}
				}
			});
		}

		if (C.left.stay) {
			nav.addEventListener('click', function (ev) {
				var a = ev.target.closest && ev.target.closest('a[href]');
				if (!a || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey
					|| (a.getAttribute('target') && a.getAttribute('target') !== '_self') || a.getAttribute('href').charAt(0) === '#') {
					return;
				}
				try {
					window.sessionStorage.setItem('mmimenu.stay', String(Date.now()));
				} catch (e) { /* sans stockage : pas de maintien */ }
			});
		}
		nav.addEventListener('mouseenter', function () { clearTimeout(left.closeTimer); });
		nav.addEventListener('mouseleave', leftHoverLeave);
		document.addEventListener('mousedown', function (ev) {
			if (!leftIsOpen() || nav.contains(ev.target) || (left.handle && left.handle.contains(ev.target))) {
				return;
			}
			leftClose();
		});
	}

	/* ------------------------------------------------------------------ commun */

	function init() {
		if (initDone || !window.mmimenuConf || !document.body) {
			return;
		}
		C = window.mmimenuConf;
		if (window.innerWidth < (C.minWidth || 0)) {
			leftAbort();
			return;
		}
		initDone = true;
		if (C.top.mode === 'hover' || C.top.mode === 'click') {
			initTop();
		}
		if (C.left.mode === 'overlay') {
			initLeft();
		}
		// Échap en capture : certains composants de la page arrêtent la propagation
		window.addEventListener('keydown', function (ev) {
			if (ev.key !== 'Escape') {
				return;
			}
			if (top.stack.length) {
				var owner = top.owner;
				closeTop();
				var a = owner && owner.querySelector('a.tmenulabel, a');
				if (a) {
					a.focus();
				}
			} else if (leftIsOpen()) {
				leftClose();
			}
		}, true);
	}

	window.mmimenuInit = init;
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();

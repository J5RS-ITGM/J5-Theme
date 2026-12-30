/* NIJ Check Tool. Calls this site's own route (inc/j5-nij-check.php), which
   calls the DP server side. Every value is printed with textContent: nothing from the
   response is ever written as HTML. Same layout for every row and every brand. */
(function () {
	'use strict';

	/* Copy buttons (hub "Link To This Tool", and "Copy Link To This Result" on a card). */
	function copyText(text, btn) {
		var done = function () {
			var old = btn.textContent;
			btn.textContent = 'Copied';
			setTimeout(function () { btn.textContent = old; }, 1600);
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done, function () {});
			return;
		}
		var ta = document.createElement('textarea');
		ta.value = text;
		ta.setAttribute('readonly', '');
		ta.style.position = 'fixed';
		ta.style.opacity = '0';
		document.body.appendChild(ta);
		ta.select();
		try { if (document.execCommand('copy')) { done(); } } catch (e) { /* nothing to do */ }
		document.body.removeChild(ta);
	}
	document.addEventListener('click', function (e) {
		var btn = e.target && e.target.closest ? e.target.closest('[data-j5nc-copy],[data-j5nc-copytext]') : null;
		if (!btn) { return; }
		var src = btn.getAttribute('data-j5nc-copy');
		var node = src ? document.getElementById(src) : null;
		copyText(node ? node.textContent : (btn.getAttribute('data-j5nc-copytext') || ''), btn);
	});
	var cfg = window.J5NijCheck || {};
	var form = document.getElementById('j5nc-form');
	var box = document.getElementById('j5nc-results');
	var input = document.getElementById('j5nc-q');
	var kind = document.getElementById('j5nc-kind');
	var go = document.getElementById('j5nc-go');
	if (!form || !box || !input || !cfg.route) { return; } /* hub and notice board: copy buttons only */

	var seq = 0;
	var manIn = document.getElementById('j5nc-man');

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined && text !== null) { n.textContent = text; }
		return n;
	}
	function link(href, text, cls) {
		var a = el('a', cls, text);
		a.href = href;
		a.rel = 'noopener';
		a.target = '_blank';
		return a;
	}
	function line(dl, name, value) {
		if (!value) { return; }
		var row = el('div');
		row.appendChild(el('dt', '', name));
		row.appendChild(el('dd', '', value));
		dl.appendChild(row);
	}
	function message(text, cls) {
		box.textContent = '';
		box.appendChild(el('p', 'j5nc-msg' + (cls ? ' ' + cls : ''), text));
	}

	function card(r, checked) {
		var c = el('article', 'j5nc-card is-' + r.tone);

		var head = el('div', 'j5nc-card__head');
		var names = el('div');
		names.appendChild(el('p', 'j5nc-card__man', r.manufacturer));
		names.appendChild(el('h3', 'j5nc-card__model', r.model));
		head.appendChild(names);
		head.appendChild(el('span', 'j5nc-badge is-' + r.tone, r.label));
		c.appendChild(head);

		if (r.meaning) { c.appendChild(el('p', 'j5nc-card__mean', r.meaning)); }

		var dl = el('dl', 'j5nc-facts');
		line(dl, 'Threat Rating', r.threat);
		line(dl, 'Armor', r.type);
		line(dl, 'Standard', r.standard);
		line(dl, 'NIJ Status', r.nij_status);
		line(dl, 'Sizes', (r.sizes || []).join('\n')); /* one size per line */
		line(dl, 'Gender', r.gender);
		line(dl, 'Warranty', r.warranty);
		c.appendChild(dl);

		if (r.notice) {
			var n = el('div', 'j5nc-notice');
			n.appendChild(el('p', 'j5nc-notice__title', r.notice.title));
			if (r.notice.issued) { n.appendChild(el('p', '', 'Issued ' + r.notice.issued)); }
			n.appendChild(el('p', '', 'Notice status: ' + r.notice.state));
			if (r.notice.names) { n.appendChild(el('p', '', r.notice.names)); }
			if (r.notice.url) {
				var p = el('p');
				p.appendChild(link(r.notice.url, 'Read The NIJ Notice'));
				n.appendChild(p);
			}
			c.appendChild(n);
		}

		var foot = el('div', 'j5nc-card__foot');
		if (checked) { foot.appendChild(el('p', 'j5nc-checked', 'NIJ list checked ' + checked)); }
		var links = el('p', 'j5nc-card__links');
		if (r.nij_url) { links.appendChild(link(r.nij_url, 'View The NIJ Listing')); }
		var share = el('button', 'j5nc-linkbtn', 'Copy Link To This Result');
		share.type = 'button';
		share.setAttribute('data-j5nc-copytext', location.origin + location.pathname + '?q=' + encodeURIComponent(r.model) + '&manufacturer=' + encodeURIComponent(r.manufacturer));
		links.appendChild(share);
		if (cfg.armorsync) { links.appendChild(link(cfg.armorsync, 'Track This Armor Free')); }
		if (links.childNodes.length) { foot.appendChild(links); }
		c.appendChild(foot);
		return c;
	}

	function render(d) {
		box.textContent = '';
		if (d.short) {
			message('Type at least 2 characters in the manufacturer box or the model box.');
			return;
		}
		var rows = d.rows || [];
		if (d.sample) {
			box.appendChild(el('p', 'j5nc-msg is-sample', 'Sample data. The Dealer Portal route is not live yet, so only administrators see these rows. Visitors see "not available".'));
		}
		if (!rows.length) {
			box.appendChild(el('p', 'j5nc-msg', 'We did not find that on the NIJ list. Check the spelling against the label on the armor and try again.'));
			if (d.checked) { box.appendChild(el('p', 'j5nc-checked', 'NIJ list checked ' + d.checked)); }
			return;
		}
		box.appendChild(el('h2', 'j5nc-h2', rows.length === 1 ? '1 Listing Found' : rows.length + ' Listings Found'));
		if (rows.length > 1) {
			box.appendChild(el('p', 'j5nc-sub', 'The same model number can be listed under more than one company. Match the manufacturer and the model to your label.'));
		}
		rows.forEach(function (r) { box.appendChild(card(r, d.checked)); });
		if (d.more) {
			box.appendChild(el('p', 'j5nc-msg', 'There are more matches than we can show here. Fill in the manufacturer or more of the model number to narrow it down.'));
		}
	}

	function check(pushUrl) {
		var q = input.value.replace(/\s+/g, ' ').trim().slice(0, 120);
		var man = manIn ? manIn.value.replace(/\s+/g, ' ').trim().slice(0, 120) : '';
		var k = kind ? kind.value : '';
		if (q.length < 2 && man.length < 2) { render({ short: true }); return; }

		var mine = ++seq;
		box.setAttribute('aria-busy', 'true');
		go.disabled = true;
		message('Checking the NIJ list…');

		var tail = [q ? 'q=' + encodeURIComponent(q) : '', man ? 'manufacturer=' + encodeURIComponent(man) : '', k ? 'kind=' + encodeURIComponent(k) : ''].filter(Boolean).join('&');
		var url = cfg.route + (cfg.route.indexOf('?') === -1 ? '?' : '&') + tail;
		var opts = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
		if (cfg.nonce) { opts.headers['X-WP-Nonce'] = cfg.nonce; }

		fetch(url, opts).then(function (res) {
			return res.json().catch(function () { return null; }).then(function (d) { return { status: res.status, d: d }; });
		}).then(function (r) {
			if (mine !== seq) { return; }
			if (r.status === 429) { message('That is a lot of searches in a short time. Wait a minute and try again.'); return; }
			if (r.status !== 200 || !r.d || !r.d.ok) { message('The lookup is not available right now. Please try again in a little while.'); return; }
			render(r.d);
			if (pushUrl && window.history && history.replaceState) {
				history.replaceState(null, '', location.pathname + '?' + tail);
			}
		}).catch(function () {
			if (mine === seq) { message('The lookup is not available right now. Please try again in a little while.'); }
		}).then(function () {
			if (mine === seq) { box.setAttribute('aria-busy', 'false'); go.disabled = false; }
		});
	}

	/* Manufacturer pick list: a short scrolling list under the box, filtered as you type. */
	(function () {
		var list = document.getElementById('j5nc-mans');
		var data = document.getElementById('j5nc-mans-data');
		if (!manIn || !list || !data) { return; }
		var names = [];
		try { names = JSON.parse(data.textContent) || []; } catch (e) { return; }
		if (!names.length) { return; }
		var active = -1;
		var shown = [];

		function close() {
			list.hidden = true;
			active = -1;
			manIn.setAttribute('aria-expanded', 'false');
			manIn.removeAttribute('aria-activedescendant');
		}
		function mark(i) {
			var items = list.children;
			if (active > -1 && items[active]) { items[active].classList.remove('is-on'); items[active].setAttribute('aria-selected', 'false'); }
			active = i;
			if (i > -1 && items[i]) {
				items[i].classList.add('is-on');
				items[i].setAttribute('aria-selected', 'true');
				manIn.setAttribute('aria-activedescendant', items[i].id);
				var top = items[i].offsetTop, bottom = top + items[i].offsetHeight;
				if (top < list.scrollTop) { list.scrollTop = top; }
				else if (bottom > list.scrollTop + list.clientHeight) { list.scrollTop = bottom - list.clientHeight; }
			}
		}
		function open() {
			var typed = manIn.value.replace(/\s+/g, ' ').trim().toLowerCase();
			var starts = [], has = [];
			names.forEach(function (n) {
				var at = typed ? n.toLowerCase().indexOf(typed) : 0;
				if (at === 0) { starts.push(n); } else if (at > 0) { has.push(n); }
			});
			shown = starts.concat(has);
			list.textContent = '';
			active = -1;
			if (!shown.length || (shown.length === 1 && shown[0].toLowerCase() === typed)) { close(); return; }
			shown.forEach(function (n, i) {
				var li = el('li', '', n);
				li.id = 'j5nc-man-' + i;
				li.setAttribute('role', 'option');
				li.setAttribute('aria-selected', 'false');
				list.appendChild(li);
			});
			list.scrollTop = 0;
			list.hidden = false;
			manIn.setAttribute('aria-expanded', 'true');
		}
		function pick(i) {
			if (shown[i] === undefined) { return; }
			manIn.value = shown[i];
			close();
		}

		manIn.addEventListener('focus', open);
		manIn.addEventListener('click', function () { if (list.hidden) { open(); } });
		manIn.addEventListener('input', open);
		manIn.addEventListener('blur', function () { setTimeout(close, 150); });
		manIn.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') {
				e.preventDefault();
				if (list.hidden) { open(); }
				if (shown.length) { mark(active < shown.length - 1 ? active + 1 : 0); }
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				if (!list.hidden && shown.length) { mark(active > 0 ? active - 1 : shown.length - 1); }
			} else if (e.key === 'Enter') {
				if (!list.hidden && active > -1) { e.preventDefault(); pick(active); } else { close(); }
			} else if (e.key === 'Escape') {
				if (!list.hidden) { e.preventDefault(); close(); }
			}
		});
		/* mousedown, not click: it lands before the box loses focus */
		list.addEventListener('mousedown', function (e) {
			var li = e.target && e.target.closest ? e.target.closest('li') : null;
			if (!li) { return; }
			e.preventDefault();
			pick(Array.prototype.indexOf.call(list.children, li));
		});
	})();

	form.addEventListener('submit', function (e) { e.preventDefault(); check(true); });

	/* A shared link (?q=...&kind=...) runs the search on load. */
	try {
		var p = new URLSearchParams(location.search);
		if (p.get('q') || p.get('manufacturer')) {
			input.value = (p.get('q') || '').slice(0, 120);
			if (manIn) { manIn.value = (p.get('manufacturer') || '').slice(0, 120); }
			if (kind && (p.get('kind') === 'hard' || p.get('kind') === 'soft')) { kind.value = p.get('kind'); }
			check(false);
		}
	} catch (e) { /* old browser: the form still works */ }
})();

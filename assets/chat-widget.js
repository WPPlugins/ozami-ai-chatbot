/* Ozami AI Chatbot - chat bubble. Settings come from WordPress via window.OzamiAI. */
(function () {
	'use strict';
	var cfg = window.OzamiAI;
	if (!cfg || window.__ozamiAILoaded) { return; }
	window.__ozamiAILoaded = true;

	var t = cfg.i18n || {};
	var API = String(cfg.rest).replace(/\/$/, '');
	var history = [];
	var log = []; // Messages shown on screen, kept so a page refresh doesn't wipe the chat.
	var lastQuestion = '';
	var chatId = ''; // Random, one per chat. Lets an add-on keep the questions of one chat together. Not linked to a person.
	var busy = false;
	var epoch = 0; // Bumped on "New chat" so a reply still in flight is dropped.
	var root, panel, msgs, input;

	// Icons: Hugeicons free (stroke rounded), MIT licence. They take the colour of the button text.
	var ICON = {
		chat: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><path d="M21.9598 12.9919C21.6856 17.2342 18.3536 20.6134 14.1706 20.8915C13.4574 20.9389 12.7285 21.001 12 21.001C10.4054 21.001 8.95127 20.8637 7.44544 20.2902C7.44544 20.2902 5.56108 21.7589 3.69962 21.4587C3.31009 21.3959 3.11532 21.3644 3.00091 21.1343C2.8865 20.9042 3.00788 20.6756 3.25063 20.2185C3.65964 19.4483 3.92248 18.6737 3.80076 17.8306C3.73703 17.3892 3.50433 16.9974 3.27644 16.6136L3.26529 16.5948C2.62637 15.5188 2.12462 14.2975 2.04024 12.9919C1.98659 12.1617 1.98659 11.3019 2.04024 10.4717C2.31441 6.22935 5.64639 2.85011 9.8294 2.57205C11.2536 2.47738 12.7435 2.47719 14.1706 2.57205C18.3536 2.85011 21.6856 6.22935 21.9598 10.4717C22.0134 11.3019 22.0134 12.1617 21.9598 12.9919Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/><path d="M8.75 14.501H15.25M8.75 9.50098H12.25" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>',
		close: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><path d="M18.9991 19L5 5.00098" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/><path d="M19 5L5.00092 18.999" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>',
		refresh: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><path d="M20.4879 15C19.2524 18.4956 15.9187 21 12 21C7.02943 21 3 16.9706 3 12C3 7.02943 7.02943 3 12 3C15.7292 3 18.9286 5.26806 20.2941 8.5" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/><path d="M15 9H18C19.4142 9 20.1213 9 20.5607 8.56066C21 8.12132 21 7.41421 21 6V3" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>',
		up: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><path d="M2 12.5V18.5C2 18.9647 2 19.197 2.03843 19.3902C2.19624 20.1836 2.81644 20.8038 3.60982 20.9616C3.80302 21 4.03534 21 4.5 21C4.96466 21 5.19698 21 5.39018 20.9616C6.18356 20.8038 6.80376 20.1836 6.96157 19.3902C7 19.197 7 18.9647 7 18.5V12.5C7 12.0353 7 11.803 6.96157 11.6098C6.80376 10.8164 6.18356 10.1962 5.39018 10.0384C5.19698 10 4.96466 10 4.5 10C4.03534 10 3.80302 10 3.60982 10.0384C2.81644 10.1962 2.19624 10.8164 2.03843 11.6098C2 11.803 2 12.0353 2 12.5Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/><path d="M14 10H19.5107C20.8855 10 22 11.1145 22 12.4893C22 13.4915 21.8603 14.4889 21.585 15.4526L20.9325 17.7362C20.3805 19.6681 18.6148 21 16.6056 21H13.5C10.7 21 7.83333 19.8333 7 19V12C7 11 8.23223 9.26777 10 7.5C11.3849 6.1151 11.7309 4.89002 11.8681 3.99079C11.9558 3.41598 12.4185 3 13 3C14 3 15.5 4 15.5 6C15.5 8 14.5 9 14 10Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>',
		down: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><path d="M22 11.5V5.5C22 5.03535 22 4.80302 21.9616 4.60982C21.8038 3.81644 21.1836 3.19624 20.3902 3.03843C20.197 3 19.9647 3 19.5 3C19.0353 3 18.803 3 18.6098 3.03843C17.8164 3.19624 17.1962 3.81644 17.0384 4.60982C17 4.80302 17 5.03535 17 5.5V11.5C17 11.9647 17 12.197 17.0384 12.3902C17.1962 13.1836 17.8164 13.8038 18.6098 13.9616C18.803 14 19.0353 14 19.5 14C19.9647 14 20.197 14 20.3902 13.9616C21.1836 13.8038 21.8038 13.1836 21.9616 12.3902C22 12.197 22 11.9647 22 11.5Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/><path d="M10 14H4.48926C3.11448 14 2 12.8855 2 11.5107C2 10.5085 2.13969 9.51109 2.41503 8.54738L3.0675 6.26375C3.61946 4.3319 5.38519 3 7.39436 3H10.5C13.3 3 16.1667 4.16667 17 5V12C17 13 15.7678 14.7322 14 16.5C12.6151 17.8849 12.2691 19.11 12.1319 20.0092C12.0442 20.584 11.5815 21 11 21C10 21 8.5 20 8.5 18C8.5 16 9.5 15 10 14Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>'
	};

	// The chat lives in sessionStorage: it survives refreshes and page changes, and is
	// forgotten when the visitor closes the tab. Storage can be blocked, so never rely on it.
	var KEY = 'ozamiAIChat';
	function save() {
		try { sessionStorage.setItem(KEY, JSON.stringify({ id: chatId, log: log.slice(-60), history: history.slice(-20), open: panel.classList.contains('open') })); } catch (e) { }
	}
	function load() {
		try { return JSON.parse(sessionStorage.getItem(KEY)) || null; } catch (e) { return null; }
	}

	function newId() {
		var a = '';
		try {
			var b = new Uint8Array(8);
			window.crypto.getRandomValues(b);
			for (var i = 0; i < b.length; i++) { a += ('0' + b[i].toString(16)).slice(-2); }
		} catch (e) {
			for (var j = 0; j < 16; j++) { a += Math.floor(Math.random() * 16).toString(16); }
		}
		return a;
	}

	function el(tag, attrs, text) {
		var n = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
		if (text !== undefined) { n.textContent = text; }
		return n;
	}
	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		return String(str).replace(/%(\d+)\$s/g, function (m, n) { return args[n - 1]; });
	}
	// Requests give up after 60 seconds so the visitor is never left waiting on "Typing...".
	function post(path, body) {
		var ctrl = window.AbortController ? new AbortController() : null;
		var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 60000) : null;
		return fetch(API + path, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'same-origin',
			body: JSON.stringify(body),
			signal: ctrl ? ctrl.signal : undefined
		}).then(function (r) {
			clearTimeout(timer);
			return r.json();
		}, function (e) {
			clearTimeout(timer);
			throw e;
		});
	}

	function build() {
		// An add-on can hide the chat on phones or on desktop.
		if (cfg.hideOn && window.matchMedia) {
			var small = window.matchMedia('(max-width: 768px)').matches;
			if ((cfg.hideOn === 'mobile' && small) || (cfg.hideOn === 'desktop' && !small)) { return; }
		}
		var color = /^#[0-9a-f]{3,8}$/i.test(cfg.color || '') ? cfg.color : '#2563eb';
		var side = cfg.position === 'left' ? 'left' : 'right';
		var host = el('div', { id: 'ozami-ai-chatbot' });
		host.style.cssText = 'position:fixed;z-index:2147483000;bottom:20px;' + side + ':20px;';
		document.body.appendChild(host);
		root = host.attachShadow({ mode: 'open' }); // Keeps the theme's CSS from affecting the widget.

		var style = el('style');
		style.textContent =
			'*{box-sizing:border-box;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}' +
			'.btn{width:60px;height:60px;border-radius:50%;border:0;background:' + color + ';color:#fff;cursor:pointer;box-shadow:0 6px 20px rgba(0,0,0,.25);display:flex;align-items:center;justify-content:center}' +
			'.btn svg{width:28px;height:28px}' +
			'.panel{display:none;position:absolute;bottom:72px;' + side + ':0;width:360px;max-width:calc(100vw - 40px);height:540px;max-height:calc(100vh - 110px);background:#fff;border-radius:14px;box-shadow:0 10px 40px rgba(0,0,0,.25);overflow:hidden;flex-direction:column}' +
			'.panel.open{display:flex}' +
			'.tip{position:absolute;bottom:72px;' + side + ':0;width:240px;background:#fff;color:#111;border-radius:12px;padding:12px 30px 12px 14px;box-shadow:0 6px 24px rgba(0,0,0,.2);font-size:14px;line-height:1.4;cursor:pointer}.tipx{position:absolute;top:6px;right:6px;background:none;border:0;color:#9ca3af;cursor:pointer;padding:2px;display:flex}.tipx svg{width:14px;height:14px}' +
			'.head{background:' + color + ';color:#fff;padding:14px 16px;font-weight:600;display:flex;justify-content:space-between;align-items:center;font-size:15px}' +
			'.title{display:flex;align-items:center;gap:10px}.title img{width:28px;height:28px;border-radius:6px;background:#fff;padding:4px}' +
			'.brand{font-size:11px;text-align:center;padding:0 0 8px;background:#fff}.brand a{color:#9ca3af;text-decoration:none}.brand a:hover{text-decoration:underline}' +
			'.head button{background:none;border:0;color:#fff;font-size:22px;line-height:1;cursor:pointer;display:flex;align-items:center;padding:2px}.head button svg{width:20px;height:20px}' +
			'.tools{display:flex;align-items:center;gap:6px}.head .fresh{opacity:.85}.head .fresh:hover{opacity:1}' +
			'.confirm{display:flex;align-items:center;gap:8px;flex-wrap:wrap;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:10px;font-size:13px;color:#111;align-self:stretch;flex-shrink:0}.confirm span{flex:1 1 100%}.confirm button{background:' + color + ';color:#fff;border:0;border-radius:8px;padding:7px 14px;cursor:pointer;font-size:13px}.confirm .no{background:#e5e7eb;color:#111}' +
			'.notice{font-size:11px;color:#555;background:#f3f4f6;padding:6px 12px;border-bottom:1px solid #e5e7eb}.notice a{color:#555}' +
			'.msgs{flex:1;overflow-y:auto;padding:14px;background:#f7f8fa;display:flex;flex-direction:column;gap:10px}' +
			'.m{max-width:85%;padding:9px 12px;border-radius:12px;font-size:14px;line-height:1.45;white-space:pre-wrap;word-wrap:break-word;flex-shrink:0}' +
			'.bot{background:#fff;border:1px solid #e5e7eb;align-self:flex-start;color:#111}' +
			'.user{background:' + color + ';color:#fff;align-self:flex-end}' +
			'.bot a{color:' + color + '}.typing{color:#888;font-style:italic}' +
			'.foot{display:flex;border-top:1px solid #e5e7eb;padding:8px;gap:6px;background:#fff}' +
			'.foot input{flex:1;border:1px solid #d1d5db;border-radius:8px;padding:10px;font-size:14px;outline:none;min-width:0}' +
			'.foot input:focus,.form input:focus,.form textarea:focus{border-color:' + color + '}' +
			'.foot button,.form button{background:' + color + ';color:#fff;border:0;border-radius:8px;padding:0 14px;cursor:pointer;font-size:14px}' +
			'.human{font-size:12px;text-align:center;padding:2px 0 8px;background:#fff}.human button{background:none;border:0;color:#666;cursor:pointer;text-decoration:underline;font-size:12px}' +
			'.form{display:flex;flex-direction:column;gap:6px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:10px;align-self:stretch;flex-shrink:0}' +
			'.form input,.form textarea{border:1px solid #d1d5db;border-radius:6px;padding:8px;font-size:13px;width:100%;outline:none}' +
			'.form textarea{min-height:70px;resize:vertical}.form button{padding:9px}.form b{font-size:13px}' +
			'.fhead{display:flex;justify-content:space-between;align-items:center}.form .fx{background:none;color:#6b7280;line-height:1;padding:0 4px;display:flex}.form .fx svg{width:18px;height:18px}.form .fx:hover{color:#111}' +
			'.hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}.err{color:#b91c1c;font-size:12px}' +
			'.chips{display:flex;flex-wrap:wrap;gap:6px;flex-shrink:0}.chip{border:1px solid ' + color + ';color:' + color + ';background:#fff;border-radius:999px;padding:7px 12px;font-size:13px;cursor:pointer;text-align:left;line-height:1.3}.chip:hover{background:' + color + ';color:#fff}' +
			'.rate{display:flex;align-items:center;gap:4px;align-self:flex-start;margin-top:-6px;font-size:12px;color:#6b7280;flex-shrink:0}.rate button{background:none;border:0;color:#9ca3af;cursor:pointer;padding:3px;display:flex;border-radius:6px}.rate button:hover{color:#111;background:#eef0f3}.rate svg{width:16px;height:16px}' +
			'.dots{display:flex;align-items:center;gap:4px;padding:13px 14px}.dots span{width:7px;height:7px;border-radius:50%;background:#9ca3af;animation:oz-b 1.2s infinite ease-in-out}.dots span:nth-child(2){animation-delay:.15s}.dots span:nth-child(3){animation-delay:.3s}@keyframes oz-b{0%,80%,100%{opacity:.3;transform:translateY(0)}40%{opacity:1;transform:translateY(-3px)}}@media (prefers-reduced-motion:reduce){.dots span{animation:none;opacity:.6}}';
		root.appendChild(style);

		panel = el('div', { class: 'panel', role: 'dialog', 'aria-label': cfg.botName });
		var head = el('div', { class: 'head' });
		var title = el('span', { class: 'title' });
		if (cfg.logo) { title.appendChild(el('img', { src: cfg.logo, alt: '' })); }
		title.appendChild(el('span', {}, cfg.botName));
		head.appendChild(title);
		var close = el('button', { type: 'button', 'aria-label': t.close });
		close.innerHTML = ICON.close;
		var fresh = el('button', { type: 'button', class: 'fresh', 'aria-label': t.newChat || 'New chat', title: t.newChat || 'New chat' });
		fresh.innerHTML = ICON.refresh;
		var tools = el('span', { class: 'tools' });
		tools.appendChild(fresh);
		tools.appendChild(close);
		head.appendChild(tools);
		panel.appendChild(head);

		if (cfg.privacyNotice) {
			var notice = el('div', { class: 'notice' }, cfg.privacyNotice + ' ');
			if (cfg.privacyUrl) {
				notice.appendChild(el('a', { href: cfg.privacyUrl, target: '_blank', rel: 'noopener' }, t.privacy));
			}
			panel.appendChild(notice);
		}

		msgs = el('div', { class: 'msgs', 'aria-live': 'polite' });
		panel.appendChild(msgs);

		var foot = el('form', { class: 'foot' });
		input = el('input', { type: 'text', placeholder: t.placeholder, maxlength: '1000', 'aria-label': t.placeholder });
		foot.appendChild(input);
		foot.appendChild(el('button', { type: 'submit' }, t.send));
		panel.appendChild(foot);

		var human = el('div', { class: 'human' });
		var humanBtn = el('button', { type: 'button' }, t.talkHuman);
		human.appendChild(humanBtn);
		panel.appendChild(human);
		if (cfg.brandUrl) {
			var brand = el('div', { class: 'brand' });
			brand.appendChild(el('a', { href: cfg.brandUrl, target: '_blank', rel: 'nofollow noopener' }, t.poweredBy));
			panel.appendChild(brand);
		}
		root.appendChild(panel);

		var bubble = el('button', { class: 'btn', type: 'button', 'aria-label': t.open });
		bubble.innerHTML = ICON.chat;
		root.appendChild(bubble);

		bubble.addEventListener('click', function () { panel.classList.toggle('open'); save(); if (panel.classList.contains('open')) { input.focus(); } });
		close.addEventListener('click', function () { panel.classList.remove('open'); save(); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel.classList.contains('open')) { panel.classList.remove('open'); save(); bubble.focus(); } });
		fresh.addEventListener('click', confirmReset);
		humanBtn.addEventListener('click', function () { showForm(t.wantHuman); });
		foot.addEventListener('submit', function (e) {
			e.preventDefault();
			var text = input.value.trim();
			if (!text || busy) { return; }
			input.value = '';
			ask(text);
		});

		var saved = load();
		if (saved && Array.isArray(saved.log) && saved.log.length) {
			history = Array.isArray(saved.history) ? saved.history : [];
			chatId = typeof saved.id === 'string' ? saved.id : '';
			saved.log.forEach(function (m) { addMsg(m.who === 'user' ? 'user' : 'bot', m.text); });
			if (saved.open) { panel.classList.add('open'); }
			save();
		} else {
			addMsg('bot', cfg.welcome);
			showChips();
		}

		// A short message above the bubble, once per visit. An add-on turns it on with cfg.greeting = { text, delay }.
		var g = cfg.greeting;
		var seen = false;
		try { seen = sessionStorage.getItem(KEY + 'Greeted') === '1'; } catch (e) { }
		if (g && g.text && !seen) {
			setTimeout(function () {
				if (panel.classList.contains('open')) { return; }
				var tip = el('div', { class: 'tip', role: 'status' });
				tip.appendChild(el('span', {}, g.text));
				var x = el('button', { type: 'button', class: 'tipx', 'aria-label': t.close });
				x.innerHTML = ICON.close;
				tip.appendChild(x);
				root.appendChild(tip);
				try { sessionStorage.setItem(KEY + 'Greeted', '1'); } catch (e) { }
				tip.addEventListener('click', function () { tip.remove(); panel.classList.add('open'); save(); input.focus(); });
				x.addEventListener('click', function (e) { e.stopPropagation(); tip.remove(); });
				bubble.addEventListener('click', function () { tip.remove(); });
			}, Math.max(1, Math.min(120, parseInt(g.delay, 10) || 8)) * 1000);
		}
	}

	// Only links to this website (or its subdomains) become clickable. Any other URL is shown as
	// plain text, so a manipulated answer can never offer visitors a clickable phishing link.
	function isOwnSite(url) {
		try {
			var host = new URL(url).hostname.toLowerCase().replace(/^www\./, '');
			var own = String(cfg.siteHost || window.location.hostname).toLowerCase().replace(/^www\./, '');
			return host === own || host.slice(-(own.length + 1)) === '.' + own;
		} catch (e) { return false; }
	}

	function addMsg(who, text, temporary) {
		var d = el('div', { class: 'm ' + who });
		if (!temporary) { log.push({ who: who, text: String(text) }); save(); }
		// Turn URLs into links without using innerHTML for server text.
		String(text).split(/(https?:\/\/[^\s<>()]+[^\s<>().,!?])/g).forEach(function (part, i) {
			if (i % 2 && isOwnSite(part)) { d.appendChild(el('a', { href: part, target: '_blank', rel: 'noopener noreferrer' }, part)); }
			else if (part) { d.appendChild(document.createTextNode(part)); }
		});
		msgs.appendChild(d);
		msgs.scrollTop = msgs.scrollHeight;
		return d;
	}

	// "New chat": asks inside the panel, then clears the conversation and starts over.
	function confirmReset() {
		if (msgs.querySelector('.confirm')) { return; }
		var c = el('div', { class: 'confirm' });
		c.appendChild(el('span', {}, t.endChat || 'End this chat and start over?'));
		var yes = el('button', { type: 'button' }, t.yes || 'Yes');
		var no = el('button', { type: 'button', class: 'no' }, t.no || 'No');
		yes.addEventListener('click', function () {
			epoch++; busy = false; log = []; history = []; lastQuestion = ''; chatId = '';
			try { sessionStorage.removeItem(KEY); } catch (e) { }
			while (msgs.firstChild) { msgs.removeChild(msgs.firstChild); }
			addMsg('bot', cfg.welcome);
			showChips();
			input.focus();
		});
		no.addEventListener('click', function () { c.remove(); });
		c.appendChild(yes);
		c.appendChild(no);
		msgs.appendChild(c);
		msgs.scrollTop = msgs.scrollHeight;
	}

	function ask(text) {
		var gen = epoch;
		busy = true;
		if (!chatId) { chatId = newId(); }
		lastQuestion = text;
		var chips = msgs.querySelector('.chips');
		if (chips) { chips.remove(); }
		addMsg('user', text);
		var typing = addMsg('bot typing', t.typing, true);
		// Three bouncing dots instead of the word "Typing..." (the word stays for screen readers).
		typing.textContent = '';
		typing.className += ' dots';
		typing.setAttribute('aria-label', t.typing);
		for (var d = 0; d < 3; d++) { typing.appendChild(el('span')); }
		// Promise wrapper: a sync error (e.g. a theme overwriting window.fetch) still reaches .catch.
		Promise.resolve().then(function () { return post('/chat', { message: text, history: history.slice(-6), chat_id: chatId }); })
			.then(function (data) {
				typing.remove();
				if (gen !== epoch) { return; } // Chat was reset while waiting.
				history.push({ role: 'user', content: text });
				if (data.error || data.code) { addMsg('bot', data.error || t.genError); return; }
				if (data.handoff) {
					var why = data.reason === 'unavailable' && t.unavailable ? t.unavailable : t.noAnswer;
					addMsg('bot', why);
					history.push({ role: 'assistant', content: why });
					showForm(text);
				} else {
					addMsg('bot', data.answer);
					history.push({ role: 'assistant', content: String(data.answer).slice(0, 4000) }); // The server accepts up to 4000 characters per message.
					addRate(data);
				}
			})
			.catch(function () {
				// No reply (timeout, server error): offer the contact form so the question isn't lost.
				typing.remove();
				if (gen !== epoch) { return; }
				addMsg('bot', t.unavailable || t.netError);
				showForm(text);
			})
			.then(function () { if (gen === epoch) { busy = false; save(); } });
	}

	// Suggested questions under the welcome message.
	function showChips() {
		var items = cfg.starters || [];
		if (!items.length) { return; }
		var box = el('div', { class: 'chips' });
		items.forEach(function (q) {
			var b = el('button', { type: 'button', class: 'chip' }, q);
			b.addEventListener('click', function () { if (busy) { return; } ask(q); });
			box.appendChild(b);
		});
		msgs.appendChild(box);
		msgs.scrollTop = msgs.scrollHeight;
	}

	// Thumbs up / down under an answer.
	function addRate(data) {
		if (!cfg.feedback || !data.qid) { return; }
		var row = el('div', { class: 'rate' });
		[[ICON.up, 1, t.helpful], [ICON.down, -1, t.notHelpful]].forEach(function (x) {
			var b = el('button', { type: 'button', 'aria-label': x[2], title: x[2] });
			b.innerHTML = x[0];
			b.addEventListener('click', function () {
				post('/feedback', { id: data.qid, token: data.qtok, value: x[1] }).catch(function () {});
				row.textContent = t.rated || '';
			});
			row.appendChild(b);
		});
		msgs.appendChild(row);
		msgs.scrollTop = msgs.scrollHeight;
	}

	function showForm(prefill) {
		panel.classList.add('open');
		if (msgs.querySelector('.form')) { return; }
		var f = el('form', { class: 'form' });
		var fhead = el('div', { class: 'fhead' });
		fhead.appendChild(el('b', {}, t.formTitle));
		var fclose = el('button', { type: 'button', class: 'fx', 'aria-label': t.close });
		fclose.innerHTML = ICON.close;
		fclose.addEventListener('click', function () { f.remove(); input.focus(); });
		fhead.appendChild(fclose);
		f.appendChild(fhead);
		var fields = {
			name: el('input', { name: 'name', placeholder: t.name, maxlength: '100', required: 'required', autocomplete: 'name' }),
			email: el('input', { name: 'email', type: 'email', placeholder: t.email, maxlength: '200', required: 'required', autocomplete: 'email' }),
			phone: el('input', { name: 'phone', type: 'tel', placeholder: t.phone, maxlength: '40', autocomplete: 'tel' }),
			requirement: el('textarea', { name: 'requirement', placeholder: t.requirement, maxlength: '3000', required: 'required' }),
			ozami_confirm: el('input', { name: 'ozami_confirm', class: 'hp', tabindex: '-1', autocomplete: 'off', 'aria-hidden': 'true' })
		};
		fields.requirement.value = prefill || lastQuestion || '';
		Object.keys(fields).forEach(function (k) { f.appendChild(fields[k]); });
		var err = el('div', { class: 'err' });
		var btn = el('button', { type: 'submit' }, t.submit);
		f.appendChild(err);
		f.appendChild(btn);

		f.addEventListener('submit', function (e) {
			e.preventDefault();
			btn.disabled = true; btn.textContent = t.sending; err.textContent = '';
			post('/lead', {
				name: fields.name.value, email: fields.email.value, phone: fields.phone.value,
				requirement: fields.requirement.value, ozami_confirm: fields.ozami_confirm.value,
				transcript: history.slice(-20), pageUrl: window.location.href
			}).then(function (data) {
				if (data.ok) {
					f.remove();
					addMsg('bot', fmt(t.thanks, fields.name.value, fields.email.value));
				} else {
					err.textContent = data.error || t.sendFailed;
					btn.disabled = false; btn.textContent = t.submit;
				}
			}).catch(function () {
				err.textContent = t.netError;
				btn.disabled = false; btn.textContent = t.submit;
			});
		});
		msgs.appendChild(f);
		msgs.scrollTop = msgs.scrollHeight;
		fields.name.focus();
	}

	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', build); } else { build(); }
})();

/* Ozami AI Chatbot - admin: knowledge base builder, test email, model pickers, strictness slider. */
(function ($) {
	'use strict';
	var cfg = window.OzamiAIAdmin;
	if (!cfg) { return; }
	var t = cfg.i18n;

	function fmt(str) {
		var args = Array.prototype.slice.call(arguments, 1);
		return str.replace(/%(\d+)\$[ds]|%[ds]/g, function (m, n) {
			return n ? args[n - 1] : args.shift();
		});
	}
	function log(text) {
		$('#ozami-ai-log').show().append(document.createTextNode(text + '\n'));
	}

	// ACF-style layout: show WordPress "Screen Options" / "Help" under our header.
	// They sit right under the title bar, above any notice that WordPress or other plugins show on the page.
	var $body = $('.ozami-ai-wrap .ozami-ai-body').first();
	var $headerEnd = $('.ozami-ai-wrap .wp-header-end').first();
	if ($headerEnd.length && $('#screen-meta-links').length) {
		// Order: options panel (opens under the title bar), then the tab buttons.
		$('#screen-meta-links').insertBefore($headerEnd).addClass('ozami-ai-screen-links');
		$('#screen-meta').insertBefore('#screen-meta-links');
	} else if ($body.length && $('#screen-meta-links').length) {
		$('#screen-meta-links').prependTo($body).addClass('ozami-ai-screen-links');
		$('#screen-meta').prependTo($body);
	}

	// Model dropdowns: show the text box when "Custom model ID" is chosen.
	$('.ozami-ai-model-select').on('change', function () {
		var custom = $(this).siblings('.ozami-ai-model-custom');
		if ($(this).val() === 'custom') { custom.show().trigger('focus'); } else { custom.hide(); }
	});

	// Section bar: looks like tabs, works as scroll navigation with the active section highlighted.
	(function () {
		var nav = document.querySelector('.ozami-ai-sectionnav');
		if (!nav) { return; }
		var wrap = nav.closest('.ozami-ai-wrap');
		var titlebar = wrap.querySelector('.ozami-ai-titlebar');
		var links = Array.prototype.slice.call(nav.querySelectorAll('a'));
		var sections = links.map(function (a) { return document.getElementById(a.getAttribute('href').slice(1)); });
		var GAP = 20;          // Space between the sticky bars and a card after clicking a tab.
		var clicked = null;    // Tab chosen by a click: stays active until the visitor scrolls by hand.
		var ticking = false;

		// Real bar heights (they can wrap on small screens), used by the sticky offsets.
		function measure() {
			wrap.style.setProperty('--oz-titlebar-h', titlebar.offsetHeight + 'px');
			wrap.style.setProperty('--oz-sectionnav-h', nav.offsetHeight + 'px');
		}
		// Bottom edge of the sticky bars right now, in viewport pixels.
		function stackBottom() { return nav.getBoundingClientRect().bottom; }
		// Bottom edge once the bars are stuck (the top bar above them scrolls away).
		function stuckBottom() { return (parseFloat(window.getComputedStyle(nav).top) || 0) + nav.offsetHeight; }

		function setActive(i) {
			links.forEach(function (a, n) {
				var on = n === i;
				a.classList.toggle('is-active', on);
				if (on) { a.setAttribute('aria-current', 'true'); } else { a.removeAttribute('aria-current'); }
			});
			// Keep the active tab visible when the bar scrolls sideways (small screens).
			var a = links[i];
			if (a && (a.offsetLeft < nav.scrollLeft || a.offsetLeft + a.offsetWidth > nav.scrollLeft + nav.clientWidth)) {
				nav.scrollLeft = a.offsetLeft - 16;
			}
		}

		// Which card is being read: the last one whose top has passed a reading line just under the
		// sticky bars. Near the end of the page the last cards can never reach the top, so over the
		// final stretch the line slides down to the bottom of the screen and every tab still gets its turn.
		function current() {
			var line = stackBottom() + GAP + 60;
			var remaining = document.documentElement.scrollHeight - window.innerHeight - window.scrollY;
			var stretch = window.innerHeight * 0.6;
			if (remaining < stretch) {
				line += (1 - Math.max(0, remaining) / stretch) * Math.max(0, window.innerHeight - 40 - line);
			}
			var active = 0;
			sections.forEach(function (sec, i) {
				if (sec && sec.getBoundingClientRect().top <= line) { active = i; }
			});
			return active;
		}
		function spy() {
			ticking = false;
			setActive(null !== clicked ? clicked : current());
		}
		function onScroll() {
			if (!ticking) { ticking = true; window.requestAnimationFrame(spy); }
		}
		// Only real input from the visitor (wheel, touch, keys, scrollbar) releases a clicked tab.
		function userScroll() {
			if (null !== clicked) { clicked = null; onScroll(); }
		}

		links.forEach(function (a, i) {
			a.addEventListener('click', function (e) {
				var sec = sections[i];
				if (!sec) { return; }
				e.preventDefault();
				clicked = i;
				setActive(i);
				var top = window.scrollY + sec.getBoundingClientRect().top - stuckBottom() - GAP;
				var smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
				window.scrollTo({ top: Math.max(0, top), behavior: smooth ? 'smooth' : 'auto' });
				if (history.replaceState) { history.replaceState(null, '', '#' + sec.id); }
			});
		});

		measure();
		window.addEventListener('resize', function () { measure(); spy(); });
		window.addEventListener('scroll', onScroll, { passive: true });
		window.addEventListener('wheel', userScroll, { passive: true });
		window.addEventListener('touchstart', userScroll, { passive: true });
		window.addEventListener('keydown', function (e) {
			if (['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End', ' '].indexOf(e.key) > -1) { userScroll(); }
		});
		document.addEventListener('mousedown', function (e) {
			if (e.clientX >= document.documentElement.clientWidth) { userScroll(); } // Dragging the scrollbar.
		});

		// Opened with a section in the address (e.g. #ozami-ai-sec-limits): go there.
		var start = -1;
		sections.forEach(function (sec, i) { if (sec && location.hash === '#' + sec.id) { start = i; } });
		if (start > -1) {
			setTimeout(function () { links[start].dispatchEvent(new MouseEvent('click', { cancelable: true })); }, 0);
		}
		spy();
	})();

	// Match strictness slider: live value + plain-language label.
	var $score = $('#ozami-ai-score');
	// Labels are relative to the recommended range of the search engine in use.
	function scoreLabel(v) {
		var low = parseFloat($score.data('low')) || 0.3, high = parseFloat($score.data('high')) || 0.45;
		if (v < low - 0.1) { return t.veryLenient; }
		if (v < low) { return t.lenient; }
		if (v <= high) { return t.balanced; }
		if (v <= high + 0.2) { return t.strict; }
		return t.veryStrict;
	}
	$('#ozami-ai-score-reset').on('click', function () {
		$score.val($score.data('default')).trigger('change');
	});
	function updateScore() {
		var v = parseFloat($score.val());
		$('#ozami-ai-score-value').text(v.toFixed(2));
		$('#ozami-ai-score-label').text(scoreLabel(v));
	}
	if ($score.length) { $score.on('input change', updateScore); updateScore(); }

	// Confirm deletes (row links and bulk action).
	// ---------- Where the AI key is kept: WordPress (core) or this plugin ----------
	$(document).on('change', 'input[name="ozami_ai_settings[ai_source]"]', function () {
		$('.ozami-ai-own-key').prop('hidden', $('input[name="ozami_ai_settings[ai_source]"]:checked').val() === 'core');
		$('.ozami-ai-core-provider').prop('hidden', $('input[name="ozami_ai_settings[ai_source]"]:checked').val() !== 'core');
		ozamiVoyageVisibility();
	});
	// Voyage AI (optional smart search) shows with WordPress AI, or with an own Claude key.
	function ozamiVoyageVisibility() {
		var src = $('input[name="ozami_ai_settings[ai_source]"]:checked').val(), prov = $('input[name="ozami_ai_settings[provider]"]:checked').val();
		$('.ozami-ai-voyage-block').prop('hidden', !(src === 'core' || prov === 'claude'));
	}
	$(document).on('change', 'input[name="ozami_ai_settings[provider]"]', ozamiVoyageVisibility);

	// ---------- AI provider picker: show only the chosen provider's fields ----------
	$(document).on('change', 'input[name="ozami_ai_settings[provider]"]', function () {
		var p = $(this).val();
		$('.ozami-ai-provider-section').each(function () {
			$(this).toggleClass('is-active', $(this).data('provider') === p);
		});
	});

	// ---------- API key fields: show / hide, copy ----------
	function keyMsg($wrap, text, ok) {
		$wrap.nextAll('.ozami-ai-key-msg').first().text(text || '').toggleClass('is-error', !ok);
	}
	function setVisible($input, visible) {
		var $wrap = $input.closest('.ozami-ai-key-field, .ozami-ai-key-input');
		var $toggle = $wrap.find('.ozami-ai-toggle-key');
		$input.attr('type', visible ? 'text' : 'password');
		$toggle.attr({ 'aria-pressed': visible ? 'true' : 'false', title: visible ? t.hideKey : t.showKey, 'aria-label': visible ? t.hideKey : t.showKey })
			.find('.dashicons').toggleClass('dashicons-visibility', !visible).toggleClass('dashicons-hidden', visible);
		$wrap.find('.ozami-ai-copy-key').prop('hidden', !visible || !$input.val());
	}
	$(document).on('click', '.ozami-ai-toggle-key', function () {
		var $input = $(this).closest('.ozami-ai-key-input').find('input');
		var $field = $(this).closest('.ozami-ai-key-field');
		var show = $input.attr('type') === 'password';
		if (!show) { setVisible($input, false); return; }
		// Saved key not in the page: fetch it securely, only when asked.
		if (!$input.val() && String($input.data('saved')) === '1') {
			var $btn = $(this).prop('disabled', true);
			$.post(cfg.ajaxUrl, { action: 'ozami_ai_reveal_key', _ajax_nonce: cfg.nonce, provider: $input.data('provider') }, function (r) {
				if (r.success) { $input.val(r.data).data('revealed', r.data); setVisible($input, true); keyMsg($field, '', true); }
				else { keyMsg($field, r.data || t.revealFailed, false); }
			}).fail(function () { keyMsg($field, t.revealFailed, false); })
			.always(function () { $btn.prop('disabled', false); });
			return;
		}
		setVisible($input, true);
	});
	$(document).on('input', '.ozami-ai-key-input input', function () {
		var $input = $(this);
		$input.closest('.ozami-ai-key-input').find('.ozami-ai-copy-key').prop('hidden', $input.attr('type') !== 'text' || !$input.val());
	});
	$(document).on('click', '.ozami-ai-copy-key', function () {
		var $btn = $(this), $input = $btn.closest('.ozami-ai-key-input').find('input'), $field = $btn.closest('.ozami-ai-key-field');
		var value = $input.val();
		var done = function () {
			$btn.addClass('is-copied').find('.dashicons').removeClass('dashicons-admin-page').addClass('dashicons-yes');
			keyMsg($field, t.copied, true);
			setTimeout(function () { $btn.removeClass('is-copied').find('.dashicons').removeClass('dashicons-yes').addClass('dashicons-admin-page'); keyMsg($field, '', true); }, 1800);
		};
		var fallback = function () {
			$input.trigger('focus').trigger('select');
			try { if (document.execCommand('copy')) { done(); return; } } catch (e) {}
			keyMsg($field, t.copyFailed, false);
		};
		if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(value).then(done, fallback); } else { fallback(); }
	});
	// A revealed key that was not changed doesn't need to be re-sent on save.
	$('#ozami-ai-settings-form').on('submit', function () {
		$(this).find('.ozami-ai-key-input input').each(function () {
			var $i = $(this);
			if ($i.data('revealed') && $i.val() === $i.data('revealed')) { $i.val(''); }
		});
	});

	// Remove (×) button next to the Voyage AI key.
	$(document).on('click', '.ozami-ai-remove-key', function (e) {
		if (!window.confirm($(this).data('confirm'))) { e.preventDefault(); }
	});

	$(document).on('click', '.ozami-ai-confirm', function (e) {
		// A screen can set its own wording with data-confirm (for example Chat History in Pro).
		if (!window.confirm($(this).data('confirm') || t.confirmDelete)) { e.preventDefault(); }
	});
	$('#doaction, #doaction2').on('click', function (e) {
		var sel = $(this).siblings('select').val();
		if (sel === 'delete' && !window.confirm($(this).closest('form').data('confirm-bulk') || t.confirmBulk)) { e.preventDefault(); }
	});

	// "Test chatbot": run a question through every step and show where it fails or is slow.
	$('#ozami-ai-test-chat-toggle').on('click', function () {
		var box = $('#ozami-ai-test-chat');
		box.prop('hidden', !box.prop('hidden'));
		if (!box.prop('hidden')) { $('#ozami-ai-test-q').trigger('focus'); }
	});
	$('#ozami-ai-test-q').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); $('#ozami-ai-test-chat-run').trigger('click'); } });
	$('#ozami-ai-test-chat-run').on('click', function () {
		var btn = $(this).prop('disabled', true), list = $('#ozami-ai-test-steps').empty();
		var item = function (cls, text) { return $('<li>').addClass(cls).text(text).appendTo(list); };
		item('is-wait', t.testing);
		$.ajax({ url: cfg.ajaxUrl, method: 'POST', timeout: 150000,
			data: { action: 'ozami_ai_test_chat', _ajax_nonce: cfg.nonce, question: $('#ozami-ai-test-q').val() } })
			.done(function (r) {
				list.empty();
				if (!r || !r.success) { item('is-bad', (r && r.data) || t.testNoReply); return; }
				var allOk = true;
				r.data.steps.forEach(function (s) {
					allOk = allOk && s.ok;
					var li = item(s.ok ? 'is-ok' : 'is-bad', s.label + ', ' + fmt(t.seconds, s.time));
					if (s.detail) { $('<div class="ozami-ai-test-detail">').text(s.detail).appendTo(li); }
				});
				if (r.data.answer) {
					var a = item('is-answer', t.testAnswer);
					$('<div class="ozami-ai-test-detail">').text(r.data.answer).appendTo(a);
				}
				// The visitors' side: can a browser without a login reach the chat route?
				frontendCheck(item).then(function (ok) { if (allOk && ok) { item('is-ok', t.testAllOk); } });
			})
			.fail(function () { list.empty(); item('is-bad', t.testNoReply); })
			.always(function () { btn.prop('disabled', false); });
	});

	// "Get started" checklist: tick a step as soon as it is done, without reloading the page.
	function stepDone(name) {
		var $box = $('#ozami-ai-checklist'), $li = $box.find('li[data-step="' + name + '"]');
		if (!$li.length || $li.hasClass('is-done')) { return; }
		$li.addClass('is-done').find('.dashicons').removeClass('dashicons-no-alt').addClass('dashicons-yes-alt');
		var total = $box.find('li').length, done = $box.find('li.is-done').length;
		if (done >= total) { $('#ozami-ai-checklist-count').text(fmt(t.stepsDone, done, total)); setTimeout(function () { $box.slideUp(300, function () { $(this).remove(); }); }, 1500); }
		else { $('#ozami-ai-checklist-count').text(fmt(t.stepsDone, done, total)); }
	}

	// Same request a visitor's browser makes, so theme or firewall blocks show up here.
	function frontendCheck(item) {
		var li = item('is-wait', t.checkingFront);
		return fetch(cfg.restUrl + 'ping', { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'omit', body: '{}' })
			.then(function (r) { return r.json().then(function (d) { return !!(r.ok && d && d.ok); }, function () { return false; }); })
			.catch(function () { return false; })
			.then(function (ok) {
				li.removeClass('is-wait').addClass(ok ? 'is-ok' : 'is-bad').text((ok ? t.frontOk : t.frontBad));
				if (ok) { stepDone('frontend'); $.post(cfg.ajaxUrl, { action: 'ozami_ai_frontend_ok', _ajax_nonce: cfg.nonce }); }
				return ok;
			});
	}

	var mailTimer = null;
	$('#ozami-ai-test-email').on('click', function () {
		var btn = $(this).prop('disabled', true);
		var msg = $('#ozami-ai-test-email-msg').removeClass('is-ok is-error').text(t.sendingEmail);
		clearTimeout(mailTimer);
		$.post(cfg.ajaxUrl, { action: 'ozami_ai_test_email', _ajax_nonce: cfg.nonce }, function (r) {
			if (r.success) {
				stepDone('email');
				// The "sent" message goes away by itself; a failure stays until the next try.
				mailTimer = setTimeout(function () { msg.removeClass('is-ok is-error').text(''); }, 10000);
			}
			msg.addClass(r.success ? 'is-ok' : 'is-error').text(r.success ? r.data : (t.mailFailed + ' ' + r.data));
		}).fail(function () {
			msg.addClass('is-error').text(t.mailFailed + ' ' + t.mailNoReply);
		}).always(function () { btn.prop('disabled', false); });
	});

	/**
	 * Learn the website in small batches. ui = { bar, status, log, done(sources, errors), fail(msg) }
	 */
	function runBuild(ui) {
		ui.status(t.collecting);
		ui.bar(0);
		$.post(cfg.ajaxUrl, { action: 'ozami_ai_sources', _ajax_nonce: cfg.nonce }, function (r) {
			if (!r.success) { ui.fail(r.data); return; }
			var all = r.data, done = 0, errors = 0, size = 3, stopMsg = '';
			// Own answers are learned too but are not "pages": the progress text counts pages only.
			var pagesTotal = all.filter(function (k) { return k.indexOf('qa:') !== 0; }).length, pagesDone = 0;
			function next() {
				if (done >= all.length) {
					$.post(cfg.ajaxUrl, { action: 'ozami_ai_finish', _ajax_nonce: cfg.nonce }, function (f) {
						// Update the Knowledge base numbers and search mode without a page refresh.
						if (f.data && f.data.html) { $('#ozami-ai-stats-wrap').html(f.data.html); }
						$('#ozami-ai-rebuild-notice').remove();
						if (f.data && f.data.sources > 0) { stepDone('key'); stepDone('kb'); }
						ui.done(f.data.sources, errors);
					}).fail(function () { ui.fail(t.timeout); });
					return;
				}
				var batch = all.slice(done, done + size);
				var failed = false;
				$.post(cfg.ajaxUrl, { action: 'ozami_ai_index', _ajax_nonce: cfg.nonce, keys: batch }, function (res) {
					if (res.success) {
						res.data.forEach(function (x) { if (x.error) { errors++; ui.log('Failed: ' + x.key + ': ' + x.error); if (x.stop && !stopMsg) { stopMsg = x.message || x.error; } } });
					} else { errors++; ui.log('Failed: ' + res.data); }
				}).fail(function () { failed = true; ui.log('Failed: ' + t.timeout); })
				.always(function () {
					// A slow batch failed: retry it one page at a time before counting errors.
					if (failed && batch.length > 1) { size = 1; next(); return; }
					if (failed) { errors++; }
					done += batch.length;
					pagesDone += batch.filter(function (k) { return k.indexOf('qa:') !== 0; }).length;
					ui.bar(Math.round(done / all.length * 100));
					ui.status(fmt(t.progress, pagesDone, pagesTotal));
					if (stopMsg) { ui.fail(stopMsg); return; }
					next();
				});
			}
			next();
		}).fail(function () { ui.fail(t.timeout); });
	}

	// Alert box shown after a build (replaces the progress bar). Success fades out after 6 seconds.
	var alertTimer;
	function buildAlert(type, msg, autoHide) {
		clearTimeout(alertTimer);
		$('#ozami-ai-progress').hide();
		var $a = $('#ozami-ai-build-alert');
		$a.removeClass('is-success is-warning is-error').addClass(type).stop(true, true).prop('hidden', false).css({ display: 'flex', opacity: 1 });
		$a.find('.ozami-ai-result-text').text(msg);
		if (autoHide) { alertTimer = setTimeout(function () { $a.fadeOut(400); }, 6000); }
	}

	// Settings page: "Build knowledge base" button.
	$('#ozami-ai-build').on('click', function () {
		var btn = $(this).prop('disabled', true);
		clearTimeout(alertTimer);
		$('#ozami-ai-build-alert').hide();
		$('#ozami-ai-progress').show();
		$('#ozami-ai-log').empty().hide();
		runBuild({
			bar: function (p) { $('#ozami-ai-bar').css('width', p + '%'); },
			status: function (m) { $('#ozami-ai-status').text(m); },
			log: log,
			done: function (n, errors) {
				var msg = fmt(t.done, n);
				if (errors) { msg += ' ' + fmt(t.errors, errors); }
				// Replace the progress bar and text with an alert box. Success hides itself; problems stay.
				buildAlert(errors ? 'is-warning' : 'is-success', msg, !errors);
				btn.prop('disabled', false);
			},
			fail: function (m) { buildAlert('is-error', m, false); btn.prop('disabled', false); }
		});
	});

	// ---------- Setup wizard ----------
	var wz = window.OzamiAIWizard;
	if (wz && $('.ozami-ai-wizard').length) {
		var chosen = function () { return $('input[name="ozami_ai_wz_provider"]:checked').val() || 'claude'; };
		var useCore = function () { return $('input[name="ozami_ai_wz_source"]:checked').val() === 'core'; };
		var goTo = function (step) {
			if (step === 2) {
				// Step 2: Voyage AI for Claude; for ChatGPT / Gemini smart search is already included.
				var p = chosen(), isClaude = useCore() || p === 'claude';
				$('.ozami-ai-wz-step2[data-for="claude"]').prop('hidden', !isClaude);
				$('.ozami-ai-wz-step2[data-for="included"]').prop('hidden', isClaude);
				var $txt = $('.ozami-ai-wz-included-text');
				$txt.text($txt.data(p) || '');
			}
			$('.ozami-ai-card').attr('hidden', true);
			$('.ozami-ai-card[data-panel="' + step + '"]').removeAttr('hidden').find('input[type=password]:visible:first').trigger('focus');
			$('.ozami-ai-steps li').each(function () {
				var n = parseInt($(this).data('step'), 10);
				$(this).toggleClass('is-active', n === step).toggleClass('is-done', n < step);
			});
			window.scrollTo(0, 0);
		};
		var say = function (panel, msg, ok) {
			// No text, no icon. "pending" shows plain text while a check runs (no tick until it passed).
			var $m = panel.find('.ozami-ai-msg-line').text(msg || '');
			$m.toggleClass('is-error', !!msg && !ok && ok !== 'pending').toggleClass('is-ok', !!msg && ok === true);
		};

		$('.ozami-ai-wz-go').on('click', function () { goTo(parseInt($(this).data('next'), 10)); });

		// Where the AI key is kept: WordPress (core) or this plugin.
		$('input[name="ozami_ai_wz_source"]').on('change', function () {
			var core = useCore();
			$('.ozami-ai-wz-core').prop('hidden', !core);
			$('.ozami-ai-wz-own').prop('hidden', core);
		});
		$('.ozami-ai-wz-usecore').on('click', function () {
			var btn = $(this).prop('disabled', true), panel = btn.closest('.ozami-ai-wz-core');
			say(panel, wz.checking, 'pending');
			$.post(cfg.ajaxUrl, { action: 'ozami_ai_wizard_key', _ajax_nonce: cfg.nonce, provider: 'core' }, function (r) {
				if (r.success) { say(panel, r.data, true); setTimeout(function () { goTo(parseInt(btn.data('next'), 10)); }, 400); } else { say(panel, r.data, false); }
			}).fail(function () { say(panel, wz.netError, false); })
			.always(function () { btn.prop('disabled', false); });
		});

		// Provider cards: show that provider's key field.
		$('input[name="ozami_ai_wz_provider"]').on('change', function () {
			var p = $(this).val();
			$('.ozami-ai-wz-provider').each(function () { $(this).toggleClass('is-active', $(this).data('provider') === p); });
			$('.ozami-ai-wz-provider.is-active input[type=password]').trigger('focus');
		});

		// "Keep saved key": switch to that provider without re-entering the key.
		$('.ozami-ai-wz-keep').on('click', function () {
			var btn = $(this).prop('disabled', true), block = btn.closest('.ozami-ai-wz-provider');
			$.post(cfg.ajaxUrl, { action: 'ozami_ai_wizard_key', _ajax_nonce: cfg.nonce, provider: btn.data('provider'), keep: 1 }, function (r) {
				if (r.success) { goTo(parseInt(btn.data('next'), 10)); } else { say(block, r.data, false); }
			}).fail(function () { say(block, wz.netError, false); })
			.always(function () { btn.prop('disabled', false); });
		});

		$('.ozami-ai-wz-check').on('click', function () {
			var btn = $(this), panel = btn.closest('.ozami-ai-wz-provider, .ozami-ai-wz-step2, .ozami-ai-card');
			var key = $.trim($(btn.data('input')).val());
			if (!key) {
				// A key is already saved: carry on with it instead of asking again.
				if (String(btn.data('saved')) === '1') {
					var $keep = panel.find('.ozami-ai-wz-keep');
					if ($keep.length) { $keep.trigger('click'); } else { goTo(parseInt(btn.data('next'), 10)); }
					return;
				}
				say(panel, wz.keyMissing, false);
				return;
			}
			var label = btn.text();
			btn.prop('disabled', true).text(wz.checking);
			say(panel, wz.checking, 'pending');
			$.post(cfg.ajaxUrl, { action: 'ozami_ai_wizard_key', _ajax_nonce: cfg.nonce, provider: btn.data('provider'), key: key }, function (r) {
				if (r.success) {
					say(panel, r.data, true);
					$(btn.data('input')).val('');
					setTimeout(function () { goTo(parseInt(btn.data('next'), 10)); }, 600);
				} else { say(panel, r.data, false); }
			}).fail(function () { say(panel, wz.netError, false); })
			.always(function () { btn.prop('disabled', false).text(label); });
		});

		$('#ozami-ai-wz-learn').on('click', function () {
			var btn = $(this).prop('disabled', true), panel = btn.closest('.ozami-ai-card');
			var types = $('.ozami-ai-wz-type:checked').map(function () { return this.value; }).get();
			say(panel, wz.saving, 'pending');
			$.post(cfg.ajaxUrl, { action: 'ozami_ai_wizard_site', _ajax_nonce: cfg.nonce, support_email: $('#ozami-ai-wz-email').val(), post_types: types }, function (r) {
				if (!r.success) { say(panel, r.data, false); btn.prop('disabled', false); return; }
				say(panel, '', true);
				panel.find('.ozami-ai-wz-progress').removeAttr('hidden');
				runBuild({
					bar: function (p) { panel.find('.ozami-ai-wz-bar').css('width', p + '%'); },
					status: function (m) { panel.find('.ozami-ai-wz-status').text(m); },
					log: function (m) { if (window.console) { window.console.warn(m); } },
					done: function (n, errors) {
						$('.ozami-ai-wz-learned').text(wz.learned + ' ' + fmt(wz.pages, n) + (errors ? ' ' + fmt(t.errors, errors) : ''));
						btn.prop('disabled', false);
						goTo(4);
					},
					fail: function (m) { say(panel, m, false); btn.prop('disabled', false); }
				});
			}).fail(function () { say(panel, wz.netError, false); btn.prop('disabled', false); });
		});

		$('#ozami-ai-wz-finish').on('click', function () {
			var btn = $(this).prop('disabled', true);
			var enabled = $('#ozami-ai-wz-enable').is(':checked');
			$.post(cfg.ajaxUrl, { action: 'ozami_ai_wizard_finish', _ajax_nonce: cfg.nonce, enabled: enabled ? 1 : 0 }, function () {
				if (enabled) { window.open(btn.data('site'), '_blank', 'noopener'); }
				window.location.href = btn.data('settings');
			}).fail(function () { btn.prop('disabled', false); });
		});
	}
})(jQuery);

/* After saving an API key: scroll to "Build knowledge base", highlight it and show a tip until it is clicked. */
jQuery(function ($) {
	var cfg = window.OzamiAIAdmin;
	var $btn = $('#ozami-ai-build');
	if (!cfg || !cfg.highlightBuild || !$btn.length || $btn.prop('disabled')) { return; }
	var empty = !!cfg.buildEmpty; // Nothing learned yet (or out of date) vs. the knowledge base is fine and only refreshing is offered.
	var tip = empty ? ((cfg.i18n && cfg.i18n.buildTip) || 'Next step: click here to start learning your pages') : ((cfg.i18n && cfg.i18n.buildTipRefresh) || 'API key saved. Click here to refresh what the chatbot has learned');
	var $tip = $('<div class="ozami-ai-tip" role="status"></div>').text(tip);
	$btn.addClass('ozami-ai-pulse').closest('.ozami-ai-button-row').addClass('has-tip').prepend($tip);
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var el = $btn.get(0);
	setTimeout(function () { el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' }); }, 300);
	$btn.one('click', function () { $btn.removeClass('ozami-ai-pulse'); $tip.remove(); $btn.closest('.ozami-ai-button-row').removeClass('has-tip'); });
});

/* Own answers: add and remove question / answer rows. */
jQuery(function ($) {
	var $list = $('#ozami-ai-qa-list');
	if (!$list.length) { return; }
	var max = parseInt($list.data('max'), 10) || 10, name = $list.data('name');
	function renumber() {
		$list.children('.ozami-ai-qa-row').each(function (i) {
			$(this).find('input').attr('name', name + '[qa][' + i + '][q]');
			$(this).find('textarea').attr('name', name + '[qa][' + i + '][a]');
		});
		$('#ozami-ai-qa-add').prop('disabled', $list.children().length >= max);
	}
	$('#ozami-ai-qa-add').on('click', function () {
		if ($list.children().length >= max) { return; }
		var $row = $list.children('.ozami-ai-qa-row').first().clone();
		$row.find('input, textarea').val('');
		$list.append($row);
		renumber();
		$row.find('input').trigger('focus');
	});
	$list.on('click', '.ozami-ai-qa-remove', function () {
		var $rows = $list.children('.ozami-ai-qa-row');
		if ($rows.length > 1) { $(this).closest('.ozami-ai-qa-row').remove(); } else { $(this).closest('.ozami-ai-qa-row').find('input, textarea').val(''); }
		renumber();
	});
	renumber();
	// Opened from "Write an answer": show the question and put the cursor in the answer.
	var $t = $list.children('.ozami-ai-qa-row.is-target');
	if ($t.length) {
		setTimeout(function () { $t[0].scrollIntoView({ block: 'center' }); $t.find('textarea').trigger('focus'); }, 150);
	}
});

/* Side drawer menu on small screens (same links as the tabs). */
(function () {
	'use strict';
	var btn = document.querySelector('.ozami-ai-menu-btn');
	var drawer = document.getElementById('ozami-ai-drawer');
	var backdrop = document.querySelector('.ozami-ai-drawer-backdrop');
	if (!btn || !drawer || !backdrop) { return; }
	var closeBtn = drawer.querySelector('.ozami-ai-drawer-close');

	function open() {
		drawer.classList.add('is-open');
		backdrop.hidden = false;
		btn.setAttribute('aria-expanded', 'true');
		document.body.classList.add('ozami-ai-drawer-open');
		closeBtn.focus();
	}
	function close(restoreFocus) {
		drawer.classList.remove('is-open');
		backdrop.hidden = true;
		btn.setAttribute('aria-expanded', 'false');
		document.body.classList.remove('ozami-ai-drawer-open');
		if (restoreFocus) { btn.focus(); }
	}
	btn.addEventListener('click', function () { if (drawer.classList.contains('is-open')) { close(true); } else { open(); } });
	closeBtn.addEventListener('click', function () { close(true); });
	backdrop.addEventListener('click', function () { close(true); });
	document.addEventListener('keydown', function (e) {
		if (!drawer.classList.contains('is-open')) { return; }
		if (e.key === 'Escape') { close(true); return; }
		if (e.key === 'Tab') {
			// Keep the keyboard inside the open drawer.
			var items = drawer.querySelectorAll('a[href], button');
			var first = items[0], last = items[items.length - 1];
			if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
			else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
		}
	});
	// Growing the window back to desktop size closes it.
	if (window.matchMedia) {
		var mq = window.matchMedia('(min-width: 783px)');
		var onChange = function (e) { if (e.matches) { close(false); } };
		if (mq.addEventListener) { mq.addEventListener('change', onChange); } else if (mq.addListener) { mq.addListener(onChange); }
	}
})();

/* Question lists: choosing how many rows to show reloads the list straight away. */
document.addEventListener('change', function (e) {
	if (e.target.matches && e.target.matches('.ozami-ai-listtools-pp select')) { e.target.form.submit(); }
});

/* Question lists: Select all, and ask before deleting. */
jQuery(function ($) {
	// Delete selected shows only while at least one row is ticked.
	function syncBulk($form) {
		var $all = $form.find('.ozami-ai-qpick'), n = $all.filter(':checked').length;
		$form.find('.ozami-ai-qbulk-btn').prop('hidden', !n);
		$form.find('.ozami-ai-qall').prop({ checked: n > 0 && n === $all.length, indeterminate: n > 0 && n < $all.length });
	}
	$(document).on('change', '.ozami-ai-qall', function () {
		var $form = $(this).closest('form');
		$form.find('.ozami-ai-qpick').prop('checked', this.checked);
		syncBulk($form);
	});
	$(document).on('change', '.ozami-ai-qpick', function () { syncBulk($(this).closest('form')); });
	$('.ozami-ai-qform').each(function () { syncBulk($(this)); });
	$(document).on('click', '.ozami-ai-qform .ozami-ai-rank-del', function (e) {
		if (!window.confirm($(this).closest('form').data('confirm-one'))) { e.preventDefault(); }
	});
	$(document).on('click', '.ozami-ai-qform .ozami-ai-qbulk-btn', function (e) {
		var form = $(this).closest('form');
		if (!form.find('.ozami-ai-qpick:checked').length) { e.preventDefault(); window.alert(form.data('pick-first')); return; }
		if (!window.confirm(form.data('confirm-many'))) { e.preventDefault(); }
	});
});

/* Suggested questions: add and remove rows. */
jQuery(function ($) {
	var $list = $('#ozami-ai-starter-list');
	if (!$list.length) { return; }
	var max = parseInt($list.data('max'), 10) || 8, name = $list.data('name');
	var $add = $('#ozami-ai-starter-add');
	function refresh() { $add.prop('disabled', $list.children().length >= max); }
	$add.on('click', function () {
		if ($list.children().length >= max) { return; }
		var $row = $('<div class="ozami-ai-starter-row"></div>');
		$('<input type="text" maxlength="80">').attr({ name: name + '[starters_list][]', placeholder: $list.data('placeholder') }).appendTo($row);
		$('<button type="button" class="ozami-ai-icon-btn ozami-ai-starter-remove"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>').attr({ title: $list.data('remove'), 'aria-label': $list.data('remove') }).appendTo($row);
		$list.append($row);
		$row.find('input').trigger('focus');
		refresh();
	});
	$list.on('click', '.ozami-ai-starter-remove', function () {
		$(this).closest('.ozami-ai-starter-row').remove();
		refresh();
	});
	refresh();
});

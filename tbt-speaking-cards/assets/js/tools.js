/**
 * TBT Speaking Cards 0.1.0 — teacher pages (library + builder).
 *
 * Talks to the tbt-speaking-cards/v1 REST routes with the wp_rest nonce. All
 * card text goes in with textContent / value, never as HTML. The builder's
 * Approve-and-share stage follows Translation Drill (refreshApprove(),
 * save(), copyText(), drawQr()) and the TBT Approve-and-Share standard.
 */
(function () {
  'use strict';

  var config = window.tbtScTools || {};
  var L = config.limits || {};
  var MAX_CARDS = L.cards || 10;
  var MAX_PHRASES = L.phrases || 4;
  var MAX_TITLE = L.title || 80;
  var MAX_SITUATION = L.situation || 450;
  var MAX_PHRASE = L.phrase || 60;
  var SITUATION_COUNT_FROM = 400;
  var UPLOAD_BYTES = (L.uploadMb || 5) * 1024 * 1024;
  var UPLOAD_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
  var BULK_PARALLEL = 2;

  var T = {
    sessionExpired: 'Your session has expired. Refresh the page.',
    network: "Couldn't reach the server. Check your connection and try again.",
    generic: 'Something went wrong. Try again.',
    copied: 'Copied!',
    stateNew: 'Not saved yet.',
    stateDraft: 'Draft — students cannot open it yet.',
    stateLive: 'Published — students with the link can see the cards.',
    saveDraft: 'Save draft',
    publish: 'Approve and publish',
    saveChanges: 'Save changes',
    saving: 'Saving…',
    savedDraft: 'Draft saved.',
    published: 'Published. Share the link or the QR code with your students.',
    savedLive: 'Saved. Students see the changes straight away.',
    unpublishConfirm: 'Move this set back to drafts? Students will no longer be able to open it.',
    deleteSetConfirm: "Delete this set? It disappears from every lesson it's in.",
    deleteCardConfirm: 'Delete this card?',
    needTitle: 'Give the set a title first.',
    needPhrase: 'Type at least one phrase: AI writes the situation around it.',
    needText: 'Add a title or a situation first: the picture is drawn from them.',
    badUpload: 'Use a JPG, PNG or WebP picture up to 5 MB.',
    noCards: 'Add at least one card.'
  };

  /* ---------- Shared helpers ---------- */

  function api(method, path, body) {
    var opts = {
      method: method,
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': config.nonce || '' }
    };
    if (body instanceof FormData) {
      opts.body = body;
    } else if (body !== undefined) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    return fetch(String(config.restBase || '').replace(/\/$/, '') + path, opts)
      .then(function (response) {
        return response.text().then(function (text) {
          var data = null;
          try { data = text ? JSON.parse(text) : null; } catch (e) { data = null; }
          if (!response.ok) {
            var err = new Error(errorMessage(response.status, data));
            err.status = response.status;
            err.code = data && data.code;
            throw err;
          }
          return data;
        });
      }, function () {
        var err = new Error(T.network);
        err.status = 0;
        throw err;
      });
  }

  function errorMessage(status, data) {
    var code = data && data.code;
    if (code === 'rest_cookie_invalid_nonce' || code === 'tbt_sc_not_logged_in' || status === 401) {
      return T.sessionExpired;
    }
    if (data && data.message) return String(data.message);
    if (status === 403) return T.sessionExpired;
    return T.generic;
  }

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    attrs = attrs || {};
    Object.keys(attrs).forEach(function (key) {
      var value = attrs[key];
      if (value == null || value === false) return;
      if (key === 'className') node.className = value;
      else if (key === 'text') node.textContent = value;
      else if (key === 'hidden') node.hidden = !!value;
      else if (key === 'disabled') node.disabled = !!value;
      else if (key === 'value') node.value = value;
      else if (key.indexOf('on') === 0) node.addEventListener(key.slice(2), value);
      else node.setAttribute(key, value === true ? '' : value);
    });
    (children || []).forEach(function (child) {
      if (child == null || child === false) return;
      node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
    });
    return node;
  }

  /* Drill's copyText(): "Copied!" for 1.6 s, clipboard API with a hidden-textarea fallback. */
  function copyText(text, button) {
    var label = button.getAttribute('data-label') || button.textContent;
    button.setAttribute('data-label', label);
    function done() {
      button.textContent = T.copied;
      setTimeout(function () { button.textContent = label; }, 1600);
    }
    function fallback() {
      var area = el('textarea', { readonly: true, style: 'position:fixed;opacity:0' });
      area.value = text;
      document.body.appendChild(area);
      area.select();
      try {
        document.execCommand('copy');
        done();
      } catch (e) {}
      document.body.removeChild(area);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, fallback);
    } else {
      fallback();
    }
  }

  /* Drill's drawQr(): qrcodejs, local copy, no outside request. */
  function drawQr(target, url) {
    target.innerHTML = '';
    if (!url || typeof window.QRCode === 'undefined') return;
    /* eslint-disable no-new */
    new window.QRCode(target, {
      text: url,
      width: 176,
      height: 176,
      colorDark: '#0E2A4F',
      colorLight: '#FFFFFF',
      correctLevel: window.QRCode.CorrectLevel.M
    });
  }

  function showError(box, message) {
    if (!box) return;
    box.textContent = message || '';
    box.hidden = !message;
    if (message && box.scrollIntoView) {
      box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

  /* ---------- Library ---------- */

  function initLibrary(root) {
    var search = root.querySelector('[data-tbtsc-search]');
    var clearBtn = root.querySelector('[data-tbtsc-search-clear]');
    var summary = root.querySelector('[data-tbtsc-summary]');
    var summaryText = root.querySelector('[data-tbtsc-summary-text]');
    var reset = root.querySelector('[data-tbtsc-reset]');
    var noMatch = root.querySelector('[data-tbtsc-nomatch]');
    var libError = root.querySelector('[data-tbtsc-lib-error]');

    function rows() {
      return Array.prototype.slice.call(root.querySelectorAll('[data-tbtsc-set]'));
    }

    function filter() {
      var q = search ? search.value.trim().toLowerCase() : '';
      var all = rows();
      var shown = 0;
      all.forEach(function (row) {
        var match = !q || (row.getAttribute('data-search') || '').indexOf(q) !== -1;
        row.hidden = !match;
        if (match) shown++;
      });
      if (clearBtn) clearBtn.hidden = !q;
      if (summary) {
        summary.hidden = !q;
        if (q) summaryText.textContent = shown + ' of ' + all.length + ' sets ·';
      }
      if (noMatch) noMatch.hidden = !(q && shown === 0 && all.length > 0);
    }

    function clearSearch() {
      if (!search) return;
      search.value = '';
      filter();
      search.focus();
    }

    if (search) {
      search.addEventListener('input', filter);
      search.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { e.preventDefault(); clearSearch(); }
      });
      document.addEventListener('keydown', function (e) {
        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
        var t = e.target;
        var tag = (t && t.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || (t && t.isContentEditable)) return;
        e.preventDefault();
        search.focus();
      });
    }
    if (clearBtn) clearBtn.addEventListener('click', clearSearch);
    if (reset) reset.addEventListener('click', clearSearch);

    root.addEventListener('click', function (e) {
      var btn = e.target.closest ? e.target.closest('button') : null;
      if (!btn || !root.contains(btn)) return;

      if (btn.hasAttribute('data-tbtsc-copy')) {
        copyText(btn.getAttribute('data-tbtsc-copy'), btn);
        return;
      }

      if (btn.hasAttribute('data-tbtsc-delete')) {
        var row = btn.closest('[data-tbtsc-set]');
        if (!row || !window.confirm(T.deleteSetConfirm)) return;
        btn.disabled = true;
        showError(libError, '');
        api('DELETE', '/sets/' + row.getAttribute('data-id'))
          .then(function () {
            row.parentNode.removeChild(row);
            if (rows().length === 0) {
              window.location.reload();
              return;
            }
            filter();
          })
          .catch(function (err) {
            btn.disabled = false;
            showError(libError, err.message);
          });
      }
    });
  }

  /* ---------- Builder ---------- */

  var keySeq = 0;

  function newCard(data) {
    data = data || {};
    keySeq++;
    return {
      key: 'c' + keySeq,
      title: data.title || '',
      situation: data.situation || '',
      phrasesText: Array.isArray(data.phrases) ? data.phrases.join('\n') : '',
      image: data.image && data.image.src ? data.image : null,
      busyText: false,
      busyImage: false,
      error: ''
    };
  }

  function phraseList(card) {
    return card.phrasesText.split(/\r\n|\r|\n/).map(function (s) { return s.trim(); }).filter(Boolean);
  }

  function isEmptyCard(card) {
    return !card.title.trim() && !card.situation.trim() && !phraseList(card).length && !card.image;
  }

  function playerCard(card) {
    return {
      title: card.title.trim(),
      situation: card.situation.trim(),
      phrases: phraseList(card).slice(0, MAX_PHRASES),
      image: card.image
    };
  }

  function initBuilder(root) {
    var $ = function (role) { return root.querySelector('[data-role="' + role + '"]'); };

    var errorBox = $('error');
    var loading = $('loading');
    var stages = $('stages');
    var titleInput = $('title');
    var levelSelect = $('level');
    var topicInput = $('topic');
    var itemsEl = $('items');
    var addBtn = $('add');
    var addMax = $('add-max');
    var allSitBtn = $('all-situations');
    var allImgBtn = $('all-pictures');
    var bulkError = $('bulk-error');
    var usageLine = $('usage');
    var stateLine = $('state-line');
    var warnings = $('warnings');
    var saveBtn = $('save');
    var previewLink = $('preview');
    var publishBtn = $('publish');
    var unpublishBtn = $('unpublish');
    var savedMsg = $('saved-msg');
    var share = $('share');
    var anotherRow = $('another-row');
    var previewHost = root.querySelector('.tbt-speaking-app.is-single');
    var preview = previewHost && window.TBTSpeakingCards ? window.TBTSpeakingCards.init(previewHost) : null;

    var aiText = !!config.aiText;
    var aiImage = !!config.aiImage;

    var state = {
      id: parseInt(root.getAttribute('data-set-id'), 10) || 0,
      status: 'new',
      url: '',
      previewUrl: '',
      shortcode: '',
      dirty: false,
      saving: false,
      usage: config.usage || null
    };
    var cards = [];
    var current = 0;
    var bulkRunning = false;

    allSitBtn.hidden = !aiText;
    allImgBtn.hidden = !aiImage;

    /* ----- dirty / leave-site ----- */

    function markDirty() {
      state.dirty = true;
      refreshApprove();
    }

    window.addEventListener('beforeunload', function (e) {
      if (!state.dirty) return;
      e.preventDefault();
      e.returnValue = '';
    });

    /* ----- usage line ----- */

    function refreshUsage() {
      var u = state.usage;
      if (config.unlimited || !u || !u.sets || u.sets.max == null) {
        usageLine.hidden = true;
        return;
      }
      usageLine.textContent = 'Today: ' + u.sets.used + ' of ' + u.sets.max + ' new sets · ' +
        u.images.used + ' of ' + u.images.max + ' AI pictures';
      usageLine.hidden = false;
    }

    /* ----- preview ----- */

    function showPreview(reset) {
      if (!preview) return;
      preview.show(playerCard(cards[current] || newCard()), !!reset);
    }

    function setCurrent(i, reset) {
      if (i < 0 || i >= cards.length) return;
      var changed = i !== current;
      current = i;
      Array.prototype.forEach.call(itemsEl.children, function (node, n) {
        node.classList.toggle('is-current', n === current);
      });
      if (changed || reset) showPreview(true);
    }

    /* ----- card editors ----- */

    function counterText(n, max) {
      return n + ' / ' + max;
    }

    function updateCounters(item, card) {
      var sitCount = item.querySelector('[data-count="situation"]');
      var len = card.situation.length;
      sitCount.textContent = counterText(len, MAX_SITUATION);
      sitCount.hidden = len < SITUATION_COUNT_FROM;
      sitCount.classList.toggle('is-over', len > MAX_SITUATION);

      var phrCount = item.querySelector('[data-count="phrases"]');
      var n = phraseList(card).length;
      phrCount.textContent = counterText(n, MAX_PHRASES);
      phrCount.classList.toggle('is-over', n > MAX_PHRASES);

      var sitBtn = item.querySelector('[data-act="situation"]');
      if (sitBtn && !card.busyText) {
        sitBtn.textContent = card.situation.trim() ? 'Rewrite situation (AI)' : 'Write situation (AI)';
      }
    }

    function buildItem(card, i) {
      var id = 'tbtsc-' + card.key;
      var hasImage = !!(card.image && card.image.src);

      var thumbChildren = [];
      if (hasImage) {
        var img = el('img', { src: card.image.src, alt: '' });
        if (card.image.srcset) {
          img.srcset = card.image.srcset;
          img.sizes = '150px';
        }
        thumbChildren.push(img);
        thumbChildren.push(el('button', {
          type: 'button', className: 'tbtsc-thumb-x', 'data-act': 'remove-image',
          'aria-label': 'Remove picture', title: 'Remove picture', text: '×', disabled: card.busyImage
        }));
      } else {
        thumbChildren.push(el('span', { className: 'tbtsc-thumb-empty', text: 'No picture' }));
      }

      var thumb = el('div', {
        className: 'tbtsc-thumb' + (hasImage ? ' has-image' : '') + (card.busyImage ? ' tbtsc-busy' : ''),
        'aria-busy': card.busyImage ? 'true' : null
      }, thumbChildren);

      var acts = el('div', { className: 'tbtsc-item-acts' }, [
        aiImage ? el('button', {
          type: 'button', className: 'tbtsc-btn tbtsc-btn--ghost tbtsc-btn--sm', 'data-act': 'image',
          text: hasImage ? 'New AI picture' : 'Make picture (AI)', disabled: card.busyImage
        }) : null,
        el('button', {
          type: 'button', className: 'tbtsc-btn tbtsc-btn--ghost tbtsc-btn--sm', 'data-act': 'upload',
          text: 'Upload picture', disabled: card.busyImage
        }),
        el('input', {
          type: 'file', className: 'tbtsc-file', 'data-act': 'file', tabindex: '-1',
          accept: 'image/jpeg,image/png,image/webp', 'aria-hidden': 'true'
        })
      ]);

      var sitBtn = aiText ? el('button', {
        type: 'button',
        className: 'tbtsc-btn tbtsc-btn--ghost tbtsc-btn--sm' + (card.busyText ? ' tbtsc-busy' : ''),
        'data-act': 'situation',
        text: card.situation.trim() ? 'Rewrite situation (AI)' : 'Write situation (AI)',
        disabled: card.busyText,
        'aria-busy': card.busyText ? 'true' : null
      }) : null;

      var fields = el('div', { className: 'tbtsc-item-fields' }, [
        el('div', { className: 'tbtsc-item-num', text: 'Card ' + (i + 1) }),
        el('div', {}, [
          el('label', { className: 'tbtsc-label', 'for': id + '-title', text: 'Title' }),
          el('input', {
            type: 'text', className: 'tbtsc-input', id: id + '-title', 'data-f': 'title',
            maxlength: String(MAX_TITLE), placeholder: 'e.g. The first home', value: card.title
          })
        ]),
        el('div', {}, [
          el('div', { className: 'tbtsc-field-head' }, [
            el('label', { className: 'tbtsc-label', 'for': id + '-sit', text: 'Situation' }),
            el('span', { className: 'tbtsc-count', 'data-count': 'situation', 'aria-live': 'polite' })
          ]),
          el('textarea', {
            className: 'tbtsc-textarea', id: id + '-sit', 'data-f': 'situation', rows: '3',
            maxlength: String(MAX_SITUATION), placeholder: 'What happens, and the question students answer.', value: card.situation
          })
        ]),
        el('div', {}, [
          el('div', { className: 'tbtsc-field-head' }, [
            el('label', { className: 'tbtsc-label', 'for': id + '-phr' }, [
              'Phrases ', el('span', { className: 'tbtsc-optional', text: '(one per line)' })
            ]),
            el('span', { className: 'tbtsc-count', 'data-count': 'phrases', 'aria-live': 'polite' })
          ]),
          el('textarea', {
            className: 'tbtsc-textarea tbtsc-textarea--phrases', id: id + '-phr', 'data-f': 'phrases', rows: '3',
            placeholder: 'put down a deposit\nset somebody back', value: card.phrasesText
          })
        ]),
        el('div', { className: 'tbtsc-item-foot' }, [
          sitBtn,
          el('span', { className: 'tbtsc-spacer' }),
          el('button', {
            type: 'button', className: 'tbtsc-linkbtn tbtsc-linkbtn--soft tbtsc-linkbtn--icon', 'data-act': 'up',
            'aria-label': 'Move card ' + (i + 1) + ' up', title: 'Move up', text: '↑', disabled: i === 0
          }),
          el('button', {
            type: 'button', className: 'tbtsc-linkbtn tbtsc-linkbtn--soft tbtsc-linkbtn--icon', 'data-act': 'down',
            'aria-label': 'Move card ' + (i + 1) + ' down', title: 'Move down', text: '↓', disabled: i === cards.length - 1
          }),
          el('button', {
            type: 'button', className: 'tbtsc-linkbtn tbtsc-linkbtn--danger', 'data-act': 'delete', text: 'Delete'
          })
        ]),
        el('p', { className: 'tbtsc-err', 'data-ierr': true, role: 'alert', text: card.error, hidden: !card.error })
      ]);

      var item = el('div', {
        className: 'tbtsc-item' + (i === current ? ' is-current' : ''),
        'data-i': String(i),
        'data-key': card.key
      }, [el('div', {}, [thumb, acts]), fields]);

      updateCounters(item, card);
      return item;
    }

    function drawItems() {
      var active = document.activeElement;
      var focusKey = null, focusField = null;
      if (active && itemsEl.contains(active)) {
        var activeItem = active.closest('.tbtsc-item');
        focusKey = activeItem && activeItem.getAttribute('data-key');
        focusField = active.getAttribute('data-f') || active.getAttribute('data-act');
      }
      itemsEl.innerHTML = '';
      cards.forEach(function (card, i) {
        itemsEl.appendChild(buildItem(card, i));
      });
      if (focusKey && focusField) {
        var again = itemsEl.querySelector('[data-key="' + focusKey + '"] [data-f="' + focusField + '"], [data-key="' + focusKey + '"] [data-act="' + focusField + '"]');
        if (again && !again.disabled) again.focus({ preventScroll: true });
      }
      refreshAdd();
    }

    function drawCard(card) {
      var i = cards.indexOf(card);
      if (i === -1) return;
      var old = itemsEl.children[i];
      var fresh = buildItem(card, i);
      if (old) itemsEl.replaceChild(fresh, old);
      if (i === current) showPreview(false);
    }

    function itemFor(card) {
      var i = cards.indexOf(card);
      return i === -1 ? null : itemsEl.children[i];
    }

    function setCardError(card, message) {
      card.error = message || '';
      var item = itemFor(card);
      if (!item) return;
      var box = item.querySelector('[data-ierr]');
      box.textContent = card.error;
      box.hidden = !card.error;
    }

    function refreshAdd() {
      var full = cards.length >= MAX_CARDS;
      addBtn.disabled = full;
      addMax.hidden = !full;
    }

    function structureChanged() {
      drawItems();
      showPreview(true);
      markDirty();
    }

    /* ----- AI and pictures ----- */

    function applyUsage(usage) {
      if (usage) {
        state.usage = usage;
        refreshUsage();
      }
    }

    /* Resolves to 'ok', 'skip', 'error' or 'limit' (a 429: stop a bulk run). */
    function writeSituation(card) {
      var phrases = phraseList(card);
      if (!phrases.length) {
        setCardError(card, T.needPhrase);
        return Promise.resolve('skip');
      }
      if (card.busyText) return Promise.resolve('skip');
      setCardError(card, '');
      card.busyText = true;
      drawCard(card);
      return api('POST', '/ai/situation', {
        title: card.title.trim(),
        phrases: phrases.slice(0, MAX_PHRASES),
        level: levelSelect.value,
        topic: topicInput.value.trim()
      }).then(function (res) {
        card.busyText = false;
        if (!card.title.trim() && res.title) card.title = String(res.title).slice(0, MAX_TITLE);
        card.situation = String(res.situation || '').slice(0, MAX_SITUATION);
        drawCard(card);
        markDirty();
        return 'ok';
      }, function (err) {
        card.busyText = false;
        drawCard(card);
        setCardError(card, err.message);
        return err.status === 429 ? 'limit' : 'error';
      });
    }

    function makePicture(card) {
      if (!card.title.trim() && !card.situation.trim()) {
        setCardError(card, T.needText);
        return Promise.resolve('skip');
      }
      if (card.busyImage) return Promise.resolve('skip');
      setCardError(card, '');
      card.busyImage = true;
      drawCard(card);
      return api('POST', '/ai/image', {
        title: card.title.trim(),
        situation: card.situation.trim(),
        set_id: state.id || 0
      }).then(function (res) {
        card.busyImage = false;
        card.image = { id: res.image_id, src: res.src, srcset: res.srcset || '' };
        applyUsage(res.usage);
        drawCard(card);
        markDirty();
        return 'ok';
      }, function (err) {
        card.busyImage = false;
        drawCard(card);
        setCardError(card, err.message);
        return err.status === 429 ? 'limit' : 'error';
      });
    }

    function uploadPicture(card, file) {
      if (!file) return;
      if (UPLOAD_TYPES.indexOf(file.type) === -1 || file.size > UPLOAD_BYTES) {
        setCardError(card, T.badUpload);
        return;
      }
      setCardError(card, '');
      card.busyImage = true;
      drawCard(card);
      var form = new FormData();
      form.append('file', file);
      form.append('set_id', String(state.id || 0));
      api('POST', '/image/upload', form).then(function (res) {
        card.busyImage = false;
        card.image = { id: res.image_id, src: res.src, srcset: res.srcset || '' };
        drawCard(card);
        markDirty();
      }, function (err) {
        card.busyImage = false;
        drawCard(card);
        setCardError(card, err.message);
      });
    }

    /* Bulk: cards one by one, never more than two at a time, stop at a 429. */
    function runBulk(todo, task, button) {
      if (bulkRunning || !todo.length) return;
      bulkRunning = true;
      button.disabled = true;
      showError(bulkError, '');
      var queue = todo.slice();
      var stopped = false;
      function worker() {
        if (stopped || !queue.length) return Promise.resolve();
        var card = queue.shift();
        if (cards.indexOf(card) === -1) return worker();
        return task(card).then(function (result) {
          if (result === 'limit' && !stopped) {
            stopped = true;
            showError(bulkError, card.error);
          }
          return worker();
        });
      }
      var workers = [];
      for (var n = 0; n < Math.min(BULK_PARALLEL, queue.length); n++) workers.push(worker());
      Promise.all(workers).then(function () {
        bulkRunning = false;
        button.disabled = false;
      });
    }

    allSitBtn.addEventListener('click', function () {
      var todo = cards.filter(function (c) { return !isEmptyCard(c) && !c.situation.trim(); });
      todo.forEach(function (c) { if (!phraseList(c).length) setCardError(c, T.needPhrase); });
      runBulk(todo.filter(function (c) { return phraseList(c).length; }), writeSituation, allSitBtn);
    });

    allImgBtn.addEventListener('click', function () {
      var todo = cards.filter(function (c) { return !isEmptyCard(c) && !c.image; });
      todo.forEach(function (c) { if (!c.title.trim() && !c.situation.trim()) setCardError(c, T.needText); });
      runBulk(todo.filter(function (c) { return c.title.trim() || c.situation.trim(); }), makePicture, allImgBtn);
    });

    /* ----- editor events ----- */

    function cardOf(node) {
      var item = node.closest('.tbtsc-item');
      if (!item || !itemsEl.contains(item)) return null;
      var i = Array.prototype.indexOf.call(itemsEl.children, item);
      return i === -1 ? null : { i: i, item: item, card: cards[i] };
    }

    itemsEl.addEventListener('focusin', function (e) {
      var hit = cardOf(e.target);
      if (hit && hit.i !== current) setCurrent(hit.i);
    });

    itemsEl.addEventListener('input', function (e) {
      var f = e.target.getAttribute('data-f');
      var hit = f && cardOf(e.target);
      if (!hit) return;
      if (f === 'title') hit.card.title = e.target.value;
      else if (f === 'situation') hit.card.situation = e.target.value;
      else if (f === 'phrases') hit.card.phrasesText = e.target.value;
      updateCounters(hit.item, hit.card);
      if (hit.i !== current) setCurrent(hit.i);
      showPreview(false);
      markDirty();
    });

    itemsEl.addEventListener('change', function (e) {
      if (e.target.getAttribute('data-act') !== 'file') return;
      var hit = cardOf(e.target);
      var file = e.target.files && e.target.files[0];
      e.target.value = '';
      if (hit) uploadPicture(hit.card, file);
    });

    itemsEl.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-act]');
      var hit = btn && cardOf(btn);
      if (!hit || btn.disabled) return;
      var act = btn.getAttribute('data-act');
      var i = hit.i, card = hit.card;
      if (i !== current) setCurrent(i);

      if (act === 'situation') {
        writeSituation(card);
      } else if (act === 'image') {
        makePicture(card);
      } else if (act === 'upload') {
        hit.item.querySelector('[data-act="file"]').click();
      } else if (act === 'remove-image') {
        card.image = null;
        drawCard(card);
        markDirty();
      } else if (act === 'up' && i > 0) {
        cards.splice(i - 1, 0, cards.splice(i, 1)[0]);
        current = i - 1;
        structureChanged();
      } else if (act === 'down' && i < cards.length - 1) {
        cards.splice(i + 1, 0, cards.splice(i, 1)[0]);
        current = i + 1;
        structureChanged();
      } else if (act === 'delete') {
        if (!isEmptyCard(card) && !window.confirm(T.deleteCardConfirm)) return;
        cards.splice(i, 1);
        if (!cards.length) cards.push(newCard());
        current = Math.min(current, cards.length - 1);
        structureChanged();
      }
    });

    addBtn.addEventListener('click', function () {
      if (cards.length >= MAX_CARDS) return;
      cards.push(newCard());
      current = cards.length - 1;
      structureChanged();
      var last = itemsEl.lastElementChild;
      if (last) {
        last.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var input = last.querySelector('[data-f="title"]');
        if (input) input.focus({ preventScroll: true });
      }
    });

    [titleInput, topicInput].forEach(function (input) {
      input.addEventListener('input', markDirty);
    });
    levelSelect.addEventListener('change', markDirty);

    /* ----- Approve and share ----- */

    /* The same rules as tbt_sc_publish_problems(), on the cards that will be
       saved (a card with nothing in it is dropped), plus a fifth phrase. */
    function collectWarnings() {
      var out = [];
      var kept = 0;
      cards.forEach(function (card, i) {
        if (isEmptyCard(card)) return;
        kept++;
        var n = i + 1;
        var phrases = phraseList(card);
        if (!card.title.trim()) out.push({ i: i, field: 'title', blocking: true, text: 'Card ' + n + ' has no title.' });
        if (!card.situation.trim()) out.push({ i: i, field: 'situation', blocking: true, text: 'Card ' + n + ' has no situation.' });
        if (!phrases.length) out.push({ i: i, field: 'phrases', blocking: true, text: 'Card ' + n + ' has no phrases.' });
        if (phrases.length > MAX_PHRASES) out.push({ i: i, field: 'phrases', blocking: true, text: 'Card ' + n + ' has more than ' + MAX_PHRASES + ' phrases.' });
        if (phrases.some(function (p) { return p.length > MAX_PHRASE; })) out.push({ i: i, field: 'phrases', blocking: true, text: 'Card ' + n + ' has a phrase longer than ' + MAX_PHRASE + ' characters.' });
        if (!card.image) out.push({ i: i, field: 'image', blocking: false, text: 'Card ' + n + ' has no picture (it will show text only).' });
      });
      if (!kept) out.unshift({ i: 0, field: 'title', blocking: true, text: T.noCards });
      return out;
    }

    function jumpTo(w) {
      var item = itemsEl.children[w.i];
      if (!item) return;
      setCurrent(w.i);
      item.scrollIntoView({ behavior: 'smooth', block: 'center' });
      var target = w.field === 'image'
        ? item.querySelector('[data-act="image"], [data-act="upload"]')
        : item.querySelector('[data-f="' + w.field + '"]');
      if (target) target.focus({ preventScroll: true });
    }

    function refreshApprove() {
      var live = state.status === 'publish';
      var list = collectWarnings();

      warnings.innerHTML = '';
      list.forEach(function (w) {
        warnings.appendChild(el('li', { className: w.blocking ? 'is-blocking' : '' }, [
          el('button', {
            type: 'button',
            className: 'tbtsc-linkbtn',
            text: w.text,
            onclick: function () { jumpTo(w); }
          })
        ]));
      });
      warnings.hidden = !list.length;

      stateLine.textContent = !state.id ? T.stateNew : (live ? T.stateLive : T.stateDraft);
      saveBtn.textContent = T.saveDraft;
      saveBtn.hidden = live;
      publishBtn.textContent = live ? T.saveChanges : T.publish;
      unpublishBtn.hidden = !live;

      var previewUrl = live ? state.url : state.previewUrl;
      previewLink.hidden = !state.id || !previewUrl;
      if (previewUrl) previewLink.href = previewUrl;

      [saveBtn, publishBtn, unpublishBtn].forEach(function (b) { b.disabled = state.saving; });

      share.hidden = !(live && state.url);
      anotherRow.hidden = share.hidden;
      if (live && state.url) {
        var urlInput = $('share-url');
        if (urlInput.value !== state.url) {
          urlInput.value = state.url;
          $('share-open').href = state.url;
          drawQr($('share-qr'), state.url);
        }
        $('share-shortcode').value = state.shortcode;
      }
    }

    function payload(status) {
      return {
        title: titleInput.value.trim(),
        level: levelSelect.value,
        topic: topicInput.value.trim(),
        status: status,
        cards: cards.filter(function (c) { return !isEmptyCard(c); }).map(function (c) {
          return {
            title: c.title.trim(),
            situation: c.situation.trim(),
            phrases: phraseList(c),
            image_id: c.image ? c.image.id : 0
          };
        })
      };
    }

    function applySet(set) {
      state.id = set.id;
      state.status = set.status === 'publish' ? 'publish' : 'draft';
      state.url = set.url || '';
      state.previewUrl = set.preview_url || '';
      state.shortcode = set.shortcode || '';
      applyUsage(set.usage);
    }

    function save(status) {
      showError(errorBox, '');
      if (!titleInput.value.trim()) {
        showError(errorBox, T.needTitle);
        titleInput.focus({ preventScroll: true });
        return;
      }

      if (status === 'publish') {
        var blocking = collectWarnings().filter(function (w) { return w.blocking; });
        if (blocking.length) {
          showError(errorBox, 'Not published: ' + blocking[0].text);
          jumpTo(blocking[0]);
          return;
        }
      }

      var body = payload(status);
      var wasLive = state.status === 'publish';
      var wasNew = !state.id;
      var edits = state.dirty;

      state.saving = true;
      savedMsg.textContent = T.saving;
      refreshApprove();

      var request = wasNew ? api('POST', '/sets', body) : api('PUT', '/sets/' + state.id, body);
      request.then(function (set) {
        applySet(set);
        state.dirty = false;

        if (wasNew && window.history && window.history.replaceState) {
          var url = new URL(window.location.href);
          url.searchParams.set('set', String(set.id));
          window.history.replaceState(null, '', url.toString());
        }

        if (status === 'publish') {
          savedMsg.textContent = wasLive ? T.savedLive : T.published;
        } else {
          savedMsg.textContent = T.savedDraft;
        }
        state.saving = false;
        refreshApprove();
        if (status === 'publish' && !wasLive && !share.hidden) {
          share.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }).catch(function (err) {
        state.saving = false;
        state.dirty = edits || state.dirty;
        savedMsg.textContent = '';
        refreshApprove();
        showError(errorBox, err.message);
      });
    }

    saveBtn.addEventListener('click', function () { save('draft'); });
    publishBtn.addEventListener('click', function () { save('publish'); });
    unpublishBtn.addEventListener('click', function () {
      if (window.confirm(T.unpublishConfirm)) save('draft');
    });
    $('share-copy').addEventListener('click', function (e) {
      copyText(state.url, e.currentTarget);
    });
    $('shortcode-copy').addEventListener('click', function (e) {
      copyText(state.shortcode, e.currentTarget);
    });

    /* ----- start ----- */

    function start(set) {
      if (set) {
        applySet(set);
        titleInput.value = set.title || '';
        levelSelect.value = set.level || 'B2';
        topicInput.value = set.topic || '';
        cards = (set.cards || []).map(newCard);
      }
      if (!cards.length) cards.push(newCard());
      current = 0;
      loading.hidden = true;
      stages.hidden = false;
      drawItems();
      refreshUsage();
      state.dirty = false;
      refreshApprove();
      showPreview(true);
    }

    if (state.id) {
      api('GET', '/sets/' + state.id).then(start, function (err) {
        loading.hidden = true;
        showError(errorBox, err.message);
      });
    } else {
      start(null);
    }
  }

  /* ---------- Boot ---------- */

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-tbtsc-library]'), initLibrary);
    Array.prototype.forEach.call(document.querySelectorAll('[data-tbtsc-builder]'), initBuilder);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

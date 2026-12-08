/**
 * TBT Speaking Cards 0.1.0 — player.
 *
 * A clone of TBT Flashcards 2.7.0's player (initInstance(), renderCard(),
 * renderStack(), fitFaces(), the keyboard handler): the same flip, stack,
 * nav and finish card, with a situation on the front and phrases on the back.
 * No audio and no confetti.
 *
 * Modes (data-mode): inline (a lesson), deck (the set's own page) and single
 * (the builder's preview: one card, no nav, fed by tools.js through
 * window.TBTSpeakingCards). All card text goes in with textContent.
 */
(function () {
  'use strict';

  var INTRO = 'Try using these words and expressions:';
  var activeContainer = null;

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text != null) node.textContent = text;
    return node;
  }

  function clear(node) {
    while (node && node.firstChild) node.removeChild(node.firstChild);
  }

  /**
   * Initialise one player. Idempotent: returns the instance's small API.
   */
  function initInstance(container) {
    if (container._tbtsc) return container._tbtsc;

    var cardsUrl = container.getAttribute('data-cards-url');
    var nonce = container.getAttribute('data-nonce');
    var single = container.getAttribute('data-mode') === 'single';

    var cards = [];
    var currentIndex = 0;
    var isFlipped = false;

    var cardScene = container.querySelector('.sc-scene');
    var cardEl = container.querySelector('.sc-card');
    var frontFace = container.querySelector('.sc-front');
    var frontContent = container.querySelector('[data-front]');
    var backContent = container.querySelector('[data-back]');
    var prevBtn = container.querySelector('.sc-prev-btn');
    var nextBtn = container.querySelector('.sc-next-btn');
    var progressEl = container.querySelector('.sc-progress');
    var deckBarFill = container.querySelector('.sc-deck-bar-fill');
    var hintEls = container.querySelectorAll('.sc-hint');
    var faceTagEls = container.querySelectorAll('.sc-tag');
    var stackEl = container.querySelector('.sc-stack');
    var faceEls = container.querySelectorAll('.sc-face');
    var finishMsg = null;
    var finishSub = null;

    function updateProgress() {
      var total = cards.length;
      var shown = isFinishCard() ? total : currentIndex + 1;
      if (progressEl) progressEl.textContent = shown + ' / ' + total;
      if (deckBarFill) {
        var done = isFinishCard() ? total : currentIndex;
        deckBarFill.style.width = (total ? (done / total) * 100 : 0) + '%';
      }
    }

    function isFinishCard() {
      return !single && cards.length > 0 && currentIndex === cards.length;
    }

    function setDisplay(els, value) {
      for (var i = 0; i < els.length; i++) els[i].style.display = value;
    }

    /**
     * Undealt cards under the live card: one back per remaining card, max 4.
     * Empty on the last and finish card. The builder preview always shows two.
     */
    function renderStack() {
      if (!stackEl) return;
      clear(stackEl);
      var remaining = single ? 2 : (isFinishCard() ? 0 : cards.length - 1 - currentIndex);
      var n = Math.min(4, Math.max(0, remaining));
      for (var i = 0; i < n; i++) {
        var d = i + 1;
        var back = el('div', 'sc-stack-card');
        back.style.transform = 'translate(' + (2 * d) + 'px, ' + (3 * d) + 'px) rotate(' + ((d % 2 ? 1 : -1) * 0.5 * d) + 'deg)';
        back.style.opacity = String(1 - 0.08 * d);
        back.style.zIndex = String(4 - d);
        stackEl.appendChild(back);
      }
    }

    /**
     * Long-text fit (Flashcards 2.5.0, unchanged but for the class names): a
     * face whose content is taller than its room gets a smaller --fit, 5% at
     * a time, never below 0.7 and never above 1. Content is measured from its
     * in-flow children, because the face centres it and clips.
     */
    function faceOverflows(face) {
      var cs = window.getComputedStyle(face);
      var box = face.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
      if (box <= 0) return false;
      // Room the absolutely placed tag and hint take beyond the padding; the
      // content is centred, so keep the larger of the two on both sides.
      var top = 0, bottom = 0;
      var used = 0, count = 0, tooWide = false;
      for (var i = 0; i < face.children.length; i++) {
        var child = face.children[i];
        var ecs = window.getComputedStyle(child);
        if (ecs.display === 'none') continue;
        if (ecs.position === 'absolute') {
          if (child.classList.contains('sc-tag')) {
            top = Math.max(top, child.offsetTop + child.offsetHeight - parseFloat(cs.paddingTop));
          } else if (child.classList.contains('sc-hint')) {
            bottom = Math.max(bottom, face.clientHeight - child.offsetTop - parseFloat(cs.paddingBottom));
          }
          continue;
        }
        used += child.offsetHeight + parseFloat(ecs.marginTop) + parseFloat(ecs.marginBottom);
        if (child.scrollWidth > child.clientWidth + 1) tooWide = true;
        count++;
      }
      if (!count) return false;
      used += (count - 1) * (parseFloat(cs.rowGap) || 0);
      // Plus a little breathing room, so fitted text never touches the hint.
      var room = box - 2 * Math.max(0, top, bottom) - 0.03 * face.clientWidth;
      return tooWide || used > room + 0.5;
    }

    function fitFaces() {
      for (var i = 0; i < faceEls.length; i++) {
        var face = faceEls[i];
        var fit = 1;
        face.style.setProperty('--fit', '1');
        while (fit > 0.7 + 1e-6 && faceOverflows(face)) {
          fit = Math.round((fit - 0.05) * 100) / 100;
          face.style.setProperty('--fit', String(fit));
        }
      }
    }

    var fitTimer = null;
    function scheduleFit() {
      if (fitTimer) clearTimeout(fitTimer);
      fitTimer = setTimeout(function () {
        fitTimer = null;
        if (cards.length) fitFaces();
      }, 100);
    }

    window.addEventListener('resize', scheduleFit);
    if (typeof ResizeObserver !== 'undefined' && cardScene) {
      new ResizeObserver(scheduleFit).observe(cardScene);
    }
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(function () {
        if (cards.length) fitFaces();
      });
    }

    /* Front, layout A: the picture on the left, the title and situation on the right. */
    function buildFront(card) {
      var body = el('div', 'sc-fbody');
      var image = card.image && card.image.src ? card.image : null;
      if (image) {
        var thumb = el('div', 'sc-thumb');
        var img = document.createElement('img');
        img.src = image.src;
        if (image.srcset) {
          img.srcset = image.srcset;
          img.sizes = '(min-width: 900px) 220px, 24vw';
        }
        img.alt = '';
        img.decoding = 'async';
        img.addEventListener('load', scheduleFit);
        thumb.appendChild(img);
        body.appendChild(thumb);
      } else {
        body.classList.add('is-text-only');
      }
      var text = el('div');
      var title = card.title || (single ? 'Untitled situation' : '');
      text.appendChild(el('h4', 'sc-title', title));
      text.appendChild(el('p', 'sc-sit', card.situation || ''));
      body.appendChild(text);
      return body;
    }

    /* Back: the italic intro line, then the phrases one per line. */
    function buildBack(card) {
      var body = el('div', 'sc-bbody');
      var phrases = (card.phrases || []).filter(function (p) { return p && String(p).trim(); });
      body.appendChild(el('div', 'sc-intro', INTRO));
      var list = el('div', 'sc-phrases');
      phrases.forEach(function (p) {
        list.appendChild(el('span', 'sc-phrase', p));
      });
      if (!phrases.length && single) {
        list.appendChild(el('span', 'sc-empty', 'No phrases yet.'));
      }
      body.appendChild(list);
      return body;
    }

    function renderCard() {
      if (isFinishCard()) {
        clear(frontContent);
        clear(backContent);
        frontContent.style.display = 'none';

        if (!finishMsg) {
          finishMsg = el('div', 'sc-finish-message', 'Well done!');
          finishSub = el('div', 'sc-finish-sub');
          finishMsg.appendChild(finishSub);
          var again = el('button', 'sc-again-btn', 'Start again');
          again.type = 'button';
          again.addEventListener('click', function (e) {
            e.stopPropagation();
            restart();
          });
          finishMsg.appendChild(again);
          frontFace.appendChild(finishMsg);
        }
        finishSub.textContent = "You've talked through all " + cards.length + (cards.length === 1 ? ' situation.' : ' situations.');
        finishMsg.style.display = 'block';
        setDisplay(hintEls, 'none');
        setDisplay(faceTagEls, 'none');
        if (prevBtn) prevBtn.disabled = false;
        if (nextBtn) nextBtn.disabled = true;

        cardEl.classList.remove('is-flipped');
        isFlipped = false;
        updateProgress();
        renderStack();
        fitFaces();
        return;
      }

      // Hide the finish message when going back.
      if (finishMsg) finishMsg.style.display = 'none';
      frontContent.style.display = '';
      setDisplay(hintEls, '');
      setDisplay(faceTagEls, '');

      var card = cards[currentIndex] || { title: '', situation: '', phrases: [], image: null };
      clear(frontContent);
      frontContent.appendChild(buildFront(card));
      clear(backContent);
      backContent.appendChild(buildBack(card));

      if (prevBtn) prevBtn.disabled = currentIndex === 0;
      if (nextBtn) nextBtn.disabled = false;
      updateProgress();
      renderStack();
      fitFaces();

      if (isFlipped && !single) {
        isFlipped = false;
        cardEl.classList.remove('is-flipped');
      }
    }

    function flipCard() {
      if (!cards.length || isFinishCard()) return;
      isFlipped = !isFlipped;
      cardEl.classList.toggle('is-flipped', isFlipped);
    }

    function slide(cls) {
      cardEl.classList.remove('slide-left', 'slide-right');
      void cardEl.offsetWidth; // force reflow
      cardEl.classList.add(cls);
    }

    function nextCard() {
      if (single || currentIndex >= cards.length) return;
      currentIndex++;
      slide('slide-left');
      renderCard();
    }

    function restart() {
      if (cards.length === 0) return;
      currentIndex = 0;
      slide('slide-right');
      renderCard();
    }

    function prevCard() {
      if (single || currentIndex <= 0) return;
      currentIndex--;
      slide('slide-right');
      renderCard();
    }

    // Bind events.
    cardScene.addEventListener('click', function () {
      flipCard();
    });
    if (prevBtn) prevBtn.addEventListener('click', prevCard);
    if (nextBtn) nextBtn.addEventListener('click', nextCard);

    // The last set clicked takes the keys.
    container.addEventListener('click', function () {
      activeContainer = container;
    });

    // Default the first lesson or deck player as active (never the builder preview).
    if (!activeContainer && !single) {
      activeContainer = container;
    }

    document.addEventListener('keydown', function (e) {
      if (activeContainer !== container) return;
      if (cards.length === 0) return;
      var tag = (e.target.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;

      if (e.key === 'ArrowRight' && !single) { nextCard(); e.preventDefault(); }
      else if (e.key === 'ArrowLeft' && !single) { prevCard(); e.preventDefault(); }
      else if (e.key === ' ') { flipCard(); e.preventDefault(); }
    });

    var api = {
      /* Builder preview: show this card. reset = turn it back to the front. */
      show: function (card, reset) {
        cards = [card || { title: '', situation: '', phrases: [], image: null }];
        currentIndex = 0;
        if (reset) {
          isFlipped = false;
          cardEl.classList.remove('is-flipped');
        }
        renderCard();
      },
      refit: scheduleFit
    };
    container._tbtsc = api;

    if (cardsUrl) {
      var headers = {};
      if (nonce) headers['X-WP-Nonce'] = nonce;
      fetch(cardsUrl, { credentials: 'same-origin', headers: headers })
        .then(function (response) {
          if (!response.ok) throw new Error('Failed to load cards');
          return response.json();
        })
        .then(function (data) {
          cards = data && Array.isArray(data.cards) ? data.cards : [];
          if (cards.length > 0) {
            currentIndex = 0;
            isFlipped = false;
            renderCard();
          } else {
            frontContent.appendChild(el('div', 'sc-empty', 'This set has no cards yet.'));
          }
        })
        .catch(function (err) {
          clear(frontContent);
          frontContent.appendChild(el('div', 'sc-empty', "Couldn't load the cards. Refresh the page to try again."));
          if (window.console) console.error('TBT Speaking Cards:', err);
        });
    }

    return api;
  }

  function init() {
    var containers = document.querySelectorAll('.tbt-speaking-app');
    for (var i = 0; i < containers.length; i++) {
      initInstance(containers[i]);
    }
  }

  window.TBTSpeakingCards = { init: initInstance };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

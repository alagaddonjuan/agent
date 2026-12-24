/* Valtora Shared Kit Interactions (Unminified Source) */
(function () {
  'use strict';

  var $ = function (selector, root) {
    return (root || document).querySelector(selector);
  };
  var $$ = function (selector, root) {
    return [].slice.call((root || document).querySelectorAll(selector));
  };
  var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function init() {
    // 1. Spotlight hover coordinates on feature cards
    $$('.k-fc').forEach(function (card) {
      card.addEventListener('pointermove', function (e) {
        var rect = card.getBoundingClientRect();
        card.style.setProperty('--mx', (e.clientX - rect.left) + 'px');
        card.style.setProperty('--my', (e.clientY - rect.top) + 'px');
      });
    });

    // 2. Subtle pointer parallax on hero stage
    $$('.k-stage').forEach(function (stage) {
      stage.addEventListener('pointermove', function (e) {
        var rect = stage.getBoundingClientRect();
        stage.style.setProperty('--px', ((e.clientX - rect.left) / rect.width - 0.5).toFixed(3));
        stage.style.setProperty('--py', ((e.clientY - rect.top) / rect.height - 0.5).toFixed(3));
      });
      stage.addEventListener('pointerleave', function () {
        stage.style.setProperty('--px', 0);
        stage.style.setProperty('--py', 0);
      });
    });

    // 3. Auto-advancing showcase tabs
    $$('.k-tabs').forEach(function (root) {
      var buttons = $$('.k-tl button', root);
      var images = $$('.k-tv img', root);
      var current = 0;
      var timer;

      function go(index) {
        current = index;
        buttons.forEach(function (btn, k) {
          btn.classList.remove('on');
          if (k === index) {
            void btn.offsetWidth;
            btn.classList.add('on');
          }
        });
        images.forEach(function (img, k) {
          img.classList.toggle('on', k === index);
        });
        clearTimeout(timer);
        if (!reducedMotion && buttons.length > 1) {
          timer = setTimeout(function () {
            go((current + 1) % buttons.length);
          }, 6000);
        }
      }

      buttons.forEach(function (btn, i) {
        btn.addEventListener('click', function () { go(i); });
      });
      if (buttons.length) go(0);
    });

    // 4. Drag-to-scroll horizontal rails
    $$('.k-rail').forEach(function (rail) {
      var isDown = false;
      var startX = 0;
      var startScrollLeft = 0;
      rail.addEventListener('pointerdown', function (e) {
        isDown = true;
        startX = e.clientX;
        startScrollLeft = rail.scrollLeft;
        rail.classList.add('d');
      });
      window.addEventListener('pointerup', function () {
        isDown = false;
        rail.classList.remove('d');
      });
      rail.addEventListener('pointermove', function (e) {
        if (!isDown) return;
        rail.scrollLeft = startScrollLeft - (e.clientX - startX);
      });
    });

    // 5. Testimonial quote switcher
    $$('.k-big').forEach(function (big) {
      var root = big.parentNode;
      var quotes = $$('div', big).filter(function (d) { return d.parentNode === big; });
      var avatars = $$('.k-ava button', root);
      var who = $('.who', root);
      var timer;
      var current = 0;

      function go(index) {
        current = index;
        quotes.forEach(function (q, k) { q.classList.toggle('on', k === index); });
        avatars.forEach(function (b, k) { b.classList.toggle('on', k === index); });
        if (who && avatars[index]) {
          who.innerHTML = avatars[index].dataset.who || '';
        }
        clearTimeout(timer);
        if (!reducedMotion && quotes.length > 1) {
          timer = setTimeout(function () {
            go((current + 1) % quotes.length);
          }, 7000);
        }
      }

      avatars.forEach(function (btn, i) {
        btn.addEventListener('click', function () { go(i); });
      });
      if (avatars.length) go(0);
    });

    // 6. Monthly / Annual pricing toggle with animated numbers
    $$('.k-pricewrap').forEach(function (root) {
      var toggle = $('.k-tg', root);
      var isYearly = false;
      if (!toggle) return;
      $$('button', toggle).forEach(function (btn, i) {
        btn.addEventListener('click', function () {
          isYearly = (i === 1);
          toggle.classList.toggle('y', isYearly);
          $$('.pp', root).forEach(function (priceEl) {
            var to = +priceEl.dataset[isYearly ? 'y' : 'm'];
            var from = +priceEl.textContent || 0;
            var start = performance.now();
            (function tick(now) {
              var progress = Math.min(1, (now - start) / 500);
              priceEl.textContent = Math.round(from + (to - from) * progress);
              if (progress < 1) requestAnimationFrame(tick);
            })(start);
          });
        });
      });
    });

    // 7. FAQ accordion
    $$('.k-faq').forEach(function (root) {
      $$('.k-fq button', root).forEach(function (btn) {
        btn.addEventListener('click', function () {
          var item = btn.parentNode;
          var isOpen = item.classList.contains('on');
          $$('.k-fq', root).forEach(function (x) { x.classList.remove('on'); });
          if (!isOpen) item.classList.add('on');
        });
      });
    });

    // 8. Accessible CTA & Newsletter Forms
    // Interactive demo widgets (such as Prism image generator & Easel board chat)
    // carry data-kit-ignore="true" so their own demo main.js handles submission.
    $$('form').forEach(function (form) {
      if (form.hasAttribute('data-kit-ignore')) return;

      form.setAttribute('novalidate', '');
      form.addEventListener('submit', function (e) {
        e.preventDefault();

        var isValid = true;
        $$('input[required], textarea[required], select[required], input[type="email"]', form).forEach(function (field) {
          var value = (field.value || '').trim();
          var invalid = (field.required && !value) ||
            (field.type === 'email' && value && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value));
          field.classList.toggle('is-error', invalid);
          field.setAttribute('aria-invalid', invalid ? 'true' : 'false');
          if (invalid) isValid = false;
        });

        if (!isValid) return;

        var submitBtn = $('button[type="submit"], button', form);
        var originalLabel = submitBtn ? submitBtn.textContent.trim() : '';
        var successLabel = form.getAttribute('data-success') || (/subscribe/i.test(originalLabel) ? 'Subscribed ✓' : 'Request sent ✓');
        var actionUrl = (form.getAttribute('action') || '').trim();

        function finish(message) {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = message;
          }
          setTimeout(function () {
            if (submitBtn) submitBtn.textContent = originalLabel || 'Submit';
          }, 2200);
        }

        // If the buyer configured a real backend endpoint (e.g. Formspree, Basin, PHP, Node),
        // post the named FormData fields and reflect the actual response.
        if (actionUrl && actionUrl !== '#' && window.fetch) {
          if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Sending…';
          }
          fetch(actionUrl, {
            method: (form.getAttribute('method') || 'POST').toUpperCase(),
            body: new FormData(form),
            headers: { 'Accept': 'application/json' }
          })
            .then(function (res) {
              if (!res.ok) throw new Error('HTTP ' + res.status);
              form.reset();
              finish(successLabel);
            })
            .catch(function () {
              finish('Could not send — try again');
            });
        } else {
          // Static preview mode (no action attribute configured yet)
          form.reset();
          finish(successLabel);
        }
      });
    });

    // 9. Animated counters on scroll
    var counters = $$('.k-sec [data-c]');
    if (counters.length && 'IntersectionObserver' in window) {
      counters.forEach(function (el) {
        new IntersectionObserver(function (entries, observer) {
          if (entries[0].isIntersecting) {
            observer.disconnect();
            var to = +el.dataset.c;
            var decimals = +el.dataset.d || 0;
            var start = performance.now();
            (function tick(now) {
              var k = Math.min(1, (now - start) / 1600);
              var eased = 1 - Math.pow(1 - k, 4);
              el.textContent = (to * eased).toFixed(decimals);
              if (k < 1 && !reducedMotion) {
                requestAnimationFrame(tick);
              } else {
                el.textContent = to.toFixed(decimals);
              }
            })(start);
          }
        }, { threshold: 0.4 }).observe(el);
      });
    }

    // 10. Tabbed photo explorer (k3-tabs)
    $$('.k3-tabs').forEach(function (root) {
      var buttons = $$('.k3-tb button', root);
      var images = $$('.k3-tv img', root);
      var current = 0;
      var timer;

      function go(index) {
        current = index;
        buttons.forEach(function (b, k) { b.classList.toggle('on', k === index); });
        images.forEach(function (m, k) { m.classList.toggle('on', k === index); });
        clearTimeout(timer);
        if (!reducedMotion && buttons.length > 1) {
          timer = setTimeout(function () {
            go((current + 1) % buttons.length);
          }, 5500);
        }
      }

      buttons.forEach(function (btn, i) {
        btn.addEventListener('click', function () { go(i); });
        btn.addEventListener('mouseenter', function () { go(i); });
      });
      if (buttons.length) go(0);
    });

    // 11. Hover index preview switcher (k3-idx)
    $$('.k3-idx').forEach(function (root) {
      var rows = $$('.k3-ir', root);
      var img = root.querySelector('.k3-iv img');
      rows.forEach(function (row) {
        row.addEventListener('mouseenter', function () {
          rows.forEach(function (x) { x.classList.toggle('on', x === row); });
          if (img && row.dataset.img) {
            img.style.opacity = 0.2;
            setTimeout(function () {
              img.src = row.dataset.img;
              img.style.opacity = 1;
            }, 120);
          }
        });
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

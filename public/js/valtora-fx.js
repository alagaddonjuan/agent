/* Valtora Shared Kinetic FX Engine (Login + Control Center Dashboard)
 * Brings the original Kora template's flow-field canvas, radial spotlights,
 * magnetic buttons, count-ups, and staggered reveals to every internal screen.
 */
(function () {
  var RM = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var $$ = function (sel) { return [].slice.call(document.querySelectorAll(sel)); };

  function initFlowField(canvasId, opacityScale, densityDivisor, maxParticles) {
    var cv = document.getElementById(canvasId);
    if (!cv || !cv.getContext) return;
    var cx = cv.getContext('2d');
    var W = 0, H = 0, pts = [], mx = -999, my = -999, t = 0;
    var DPR = Math.min(window.devicePixelRatio || 1, 2);
    var cols = ['rgba(34,199,248,', 'rgba(8,120,248,', 'rgba(109,94,247,'];

    function size() {
      var r = cv.getBoundingClientRect();
      W = Math.max(1, r.width);
      H = Math.max(1, r.height);
      cv.width = W * DPR;
      cv.height = H * DPR;
      cx.setTransform(DPR, 0, 0, DPR, 0, 0);
      cx.fillStyle = '#070A10';
      cx.fillRect(0, 0, W, H);
      pts = [];
      var n = Math.min(maxParticles, Math.floor((W * H) / densityDivisor));
      for (var k = 0; k < n; k++) {
        pts.push({
          x: Math.random() * W,
          y: Math.random() * H,
          s: 0.4 + Math.random() * 1.1,
          c: cols[k % cols.length]
        });
      }
    }

    size();
    window.addEventListener('resize', size);
    window.addEventListener('pointermove', function (e) {
      var r = cv.getBoundingClientRect();
      mx = e.clientX - r.left;
      my = e.clientY - r.top;
    }, { passive: true });
    window.addEventListener('pointerleave', function () { mx = my = -999; });

    function ang(x, y) {
      return Math.sin(x * 0.003 + t * 0.32) * 2.1 + Math.cos(y * 0.0038 - t * 0.25) * 2.1 + Math.sin((x + y) * 0.002 + t * 0.18);
    }

    function frame() {
      t += 0.009;
      cx.fillStyle = canvasId === 'fx-app' ? 'rgba(6,9,15,0.13)' : 'rgba(6,9,15,0.08)';
      cx.fillRect(0, 0, W, H);
      cx.lineWidth = canvasId === 'fx-app' ? 0.9 : 1;
      for (var k = 0; k < pts.length; k++) {
        var p = pts[k], a = ang(p.x, p.y), px = p.x, py = p.y;
        p.x += Math.cos(a) * p.s * 1.35;
        p.y += Math.sin(a) * p.s * 1.35;
        var dx = p.x - mx, dy = p.y - my, d = dx * dx + dy * dy;
        if (d < 22000) {
          var f = (1 - d / 22000) * 4.5, dd = Math.sqrt(d) + 0.1;
          p.x += (dx / dd) * f;
          p.y += (dy / dd) * f;
        }
        var near = d < 58000;
        var alpha = near ? Math.min(0.85, 0.72 * opacityScale) : (0.14 + p.s * 0.11) * opacityScale;
        cx.strokeStyle = (near ? 'rgba(34,199,248,' : p.c) + alpha.toFixed(3) + ')';
        cx.beginPath();
        cx.moveTo(px, py);
        cx.lineTo(p.x, p.y);
        cx.stroke();
        if (p.x < 0 || p.x > W || p.y < 0 || p.y > H) {
          p.x = Math.random() * W;
          p.y = Math.random() * H;
        }
      }
      if (!RM) requestAnimationFrame(frame);
    }

    if (RM) {
      for (var z = 0; z < 90; z++) frame();
    } else {
      frame();
    }
  }

  function initSpotlights() {
    $$('.v-card, .v-kpi, .v-ap-item, .v-auth-card').forEach(function (card) {
      card.addEventListener('pointermove', function (e) {
        var r = card.getBoundingClientRect();
        card.style.setProperty('--mx', (e.clientX - r.left) + 'px');
        card.style.setProperty('--my', (e.clientY - r.top) + 'px');
      });
    });
  }

  function initMagnetic() {
    $$('[data-mag], .v-btn:not(.xs)').forEach(function (btn) {
      btn.addEventListener('pointermove', function (e) {
        if (RM) return;
        var r = btn.getBoundingClientRect();
        var tx = (e.clientX - r.left - r.width / 2) * 0.16;
        var ty = (e.clientY - r.top - r.height / 2) * 0.22;
        btn.style.transform = 'translate(' + tx.toFixed(1) + 'px,' + ty.toFixed(1) + 'px)';
      });
      btn.addEventListener('pointerleave', function () {
        btn.style.transform = '';
      });
    });
  }

  function initReveals() {
    $$('.rv').forEach(function (el, idx) {
      el.style.setProperty('--d', Math.min(0.45, idx * 0.045).toFixed(3) + 's');
      requestAnimationFrame(function () {
        requestAnimationFrame(function () {
          el.classList.add('in');
        });
      });
    });
  }

  function initCounters() {
    $$('[data-c]').forEach(function (el) {
      var to = parseFloat(el.dataset.c || '0');
      var d = parseInt(el.dataset.d || '0', 10);
      var prefix = el.dataset.prefix || '';
      var suffix = el.dataset.suffix || '';
      var useLocale = el.dataset.locale !== '0';
      if (isNaN(to)) return;
      var s = performance.now();
      (function tick(now) {
        var k = Math.min(1, (now - s) / 1150);
        var e = 1 - Math.pow(1 - k, 4);
        var val = to * e;
        var formatted = d > 0 ? val.toFixed(d) : (useLocale ? Math.round(val).toLocaleString('en-NG') : String(Math.round(val)));
        el.textContent = prefix + formatted + suffix;
        if (k < 1 && !RM) requestAnimationFrame(tick);
        else {
          var finalVal = d > 0 ? to.toFixed(d) : (useLocale ? Math.round(to).toLocaleString('en-NG') : String(Math.round(to)));
          el.textContent = prefix + finalVal + suffix;
        }
      })(s);
    });
  }

  function boot() {
    initFlowField('fx-login', 0.95, 1900, 680);
    initFlowField('fx-app', 0.22, 6800, 140);
    initSpotlights();
    initMagnetic();
    initReveals();
    initCounters();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();

/* Valtora x Q4I Landing Page Motion Engine (100% of original Kora effects, Q4I palette & data) */
(function () {
  var RM = matchMedia('(prefers-reduced-motion:reduce)').matches;
  var $ = function (s) { return document.querySelector(s); };
  var $$ = function (s) { return [].slice.call(document.querySelectorAll(s)); };

  /* 1. Word-by-word masked headline reveal */
  var words = ['Turn', 'every', 'product', 'into', '<i class="it">autonomous</i>', 'sales.'];
  var h = $('#h1');
  if (h) {
    h.innerHTML = words.map(function (w, k) {
      return '<span class="wd"><span style="--i:' + k + '">' + w + '</span></span>';
    }).join(' ');
  }

  /* 2. Infinite ecosystem marquee */
  var logos = ['Q4I Social Commerce', 'Eventio', 'Q4I Hosting', 'Q4I CRM', 'Q4I Pay', 'Q4I Sender', 'RexPay', 'Shipbubble', 'WhatsApp Cloud', '9PSB'];
  var mq = $('#mq');
  if (mq) {
    mq.innerHTML = logos.concat(logos).map(function (l) { return '<span>' + l + '</span>'; }).join('');
  }

  /* 3. Live typing command prompt + animated result chips */
  var P = [
    ['Close every IG vendor asking "how does Escrow Vault protect me?"', ['Read WhatsApp', 'Escrow explained', '4-digit PIN pitch', '₦627k attributed']],
    ['Find Lagos event organizers using bank transfer screenshots', ['Signal scan', '42 events found', 'wa.me drafted', 'Queued for approval']],
    ['Recover every stalled empty storefront created in the last 2h', ['Webhook caught', 'Photo request sent', '3 stores live', 'CRM upsell ready']]
  ];
  var pi = 0, ci = 0, tt = $('#typed'), ch = $('#chips');
  function type() {
    if (!tt || !ch) return;
    var s = P[pi][0];
    ci = 0;
    ch.innerHTML = '';
    (function step() {
      tt.innerHTML = s.slice(0, ci) + '<span class="cur"></span>';
      if (ci++ < s.length) {
        setTimeout(step, RM ? 0 : 28 + Math.random() * 36);
      } else {
        var c = P[pi][1], k = 0;
        (function add() {
          if (k < c.length) {
            var sp = document.createElement('span');
            sp.textContent = (k === c.length - 1 ? '✓ ' : '') + c[k];
            if (k === c.length - 1) sp.className = 'ok';
            ch.appendChild(sp);
            k++;
            setTimeout(add, 500);
          } else {
            setTimeout(function () { pi = (pi + 1) % P.length; type(); }, 2600);
          }
        })();
      }
    })();
  }
  setTimeout(type, 800);

  /* 4. Interactive 900-particle Q4I flow field canvas */
  var cv = $('#fx');
  if (cv && cv.getContext) {
    var cx = cv.getContext('2d'), W, H, pts = [], mx = -999, my = -999;
    var DPR = Math.min(devicePixelRatio || 1, 2), t = 0, vis = true;
    var palettes = ['rgba(34,199,248,', 'rgba(8,120,248,', 'rgba(109,94,247,'];

    function size() {
      var r = cv.getBoundingClientRect();
      W = r.width; H = r.height;
      cv.width = W * DPR; cv.height = H * DPR;
      cx.setTransform(DPR, 0, 0, DPR, 0, 0);
      cx.fillStyle = '#070A10';
      cx.fillRect(0, 0, W, H);
      pts = [];
      var n = Math.min(900, Math.floor(W * H / 1700));
      for (var k = 0; k < n; k++) {
        pts.push({
          x: Math.random() * W,
          y: Math.random() * H,
          s: 0.4 + Math.random() * 1.15,
          c: palettes[k % palettes.length]
        });
      }
    }
    size();
    addEventListener('resize', size);
    var heroEl = $('#top');
    if (heroEl) {
      heroEl.addEventListener('pointermove', function (e) {
        var r = cv.getBoundingClientRect();
        mx = e.clientX - r.left; my = e.clientY - r.top;
      });
      heroEl.addEventListener('pointerleave', function () { mx = my = -999; });
    }
    new IntersectionObserver(function (e) { vis = e[0].isIntersecting; }).observe(cv);

    function ang(x, y) {
      return Math.sin(x * 0.0032 + t * 0.35) * 2.2 + Math.cos(y * 0.0041 - t * 0.28) * 2.2 + Math.sin((x + y) * 0.0021 + t * 0.2);
    }
    function frame() {
      if (vis) {
        t += 0.012;
        cx.fillStyle = 'rgba(7,10,16,0.08)';
        cx.fillRect(0, 0, W, H);
        cx.lineWidth = 1;
        for (var k = 0; k < pts.length; k++) {
          var p = pts[k], a = ang(p.x, p.y), px = p.x, py = p.y;
          p.x += Math.cos(a) * p.s * 1.5;
          p.y += Math.sin(a) * p.s * 1.5;
          var dx = p.x - mx, dy = p.y - my, d = dx * dx + dy * dy;
          if (d < 22000) {
            var f = (1 - d / 22000) * 5, dd = Math.sqrt(d) + 0.1;
            p.x += dx / dd * f; p.y += dy / dd * f;
          }
          var near = d < 62000;
          cx.strokeStyle = near ? 'rgba(34,199,248,0.85)' : (p.c + (0.16 + p.s * 0.13) + ')');
          cx.beginPath(); cx.moveTo(px, py); cx.lineTo(p.x, p.y); cx.stroke();
          if (p.x < 0 || p.x > W || p.y < 0 || p.y > H) {
            p.x = Math.random() * W; p.y = Math.random() * H;
          }
        }
      }
      if (!RM) requestAnimationFrame(frame);
    }
    if (RM) { for (var z = 0; z < 200; z++) { t += 0.012; frame(); } } else frame();
  }

  /* 5. Magnetic buttons */
  $$('[data-mag]').forEach(function (b) {
    b.addEventListener('pointermove', function (e) {
      var r = b.getBoundingClientRect();
      b.style.transform = 'translate(' + ((e.clientX - r.left - r.width / 2) * 0.25) + 'px,' + ((e.clientY - r.top - r.height / 2) * 0.35) + 'px)';
    });
    b.addEventListener('pointerleave', function () { b.style.transform = ''; });
  });

  /* 6. Mouse-tracking radial spotlight on cards */
  $$('.ag, .bc').forEach(function (c) {
    c.addEventListener('pointermove', function (e) {
      var r = c.getBoundingClientRect();
      c.style.setProperty('--mx', (e.clientX - r.left) + 'px');
      c.style.setProperty('--my', (e.clientY - r.top) + 'px');
    });
  });

  /* 7. Scroll reveals (only below-the-fold start hidden) */
  var io = new IntersectionObserver(function (es) {
    es.forEach(function (e) {
      if (e.isIntersecting) {
        e.target.classList.remove('pre');
        io.unobserve(e.target);
      }
    });
  }, { threshold: 0.12 });
  $$('.rv').forEach(function (el) {
    if (el.getBoundingClientRect().top > innerHeight) {
      el.classList.add('pre');
      io.observe(el);
    }
  });

  /* 8. Animated count-up stats */
  var statsEl = $('#stats'), counted = 0;
  if (statsEl) {
    new IntersectionObserver(function (es) {
      if (es[0].isIntersecting && !counted) {
        counted = 1;
        $$('#stats [data-c]').forEach(function (el) {
          var to = +el.dataset.c, d = +el.dataset.d, s = performance.now();
          (function f(n) {
            var k = Math.min(1, (n - s) / 1600), e = 1 - Math.pow(1 - k, 4);
            el.textContent = (to * e).toFixed(d);
            if (k < 1 && !RM) requestAnimationFrame(f); else el.textContent = to.toFixed(d);
          })(s);
        });
      }
    }, { threshold: 0.3 }).observe(statsEl);
  }

  /* 9. Scroll-driven sticky story, horizontal agent track, auto-hide pill nav */
  var story = $('.story'), stEl = $$('.st'), pn = $$('.pn'), stepsEl = $('#steps'), hs = $('.hs'), track = $('#track'), cur = 0, pill = $('#pill'), lastY = scrollY;
  function setStep(n) {
    if (n === cur) return;
    cur = n;
    stEl.forEach(function (s, k) { s.classList.toggle('on', k === n); });
    pn.forEach(function (s, k) { s.classList.toggle('on', k === n); });
  }
  stEl.forEach(function (s, k) {
    s.addEventListener('click', function () {
      if (!story) return;
      var r = story.getBoundingClientRect(), top = scrollY + r.top, span = story.offsetHeight - innerHeight;
      scrollTo({ top: top + span * ((k + 0.5) / 4), behavior: 'smooth' });
    });
  });
  function onScroll() {
    var y = scrollY;
    if (story && stepsEl) {
      var r = story.getBoundingClientRect(), span = Math.max(1, story.offsetHeight - innerHeight);
      var p = Math.max(0, Math.min(1, -r.top / span));
      stepsEl.style.setProperty('--p', p);
      setStep(Math.min(3, Math.floor(p * 4)));
    }
    if (hs && track) {
      if (innerWidth > 800) {
        var r2 = hs.getBoundingClientRect(), sp2 = Math.max(1, hs.offsetHeight - innerHeight);
        var p2 = Math.max(0, Math.min(1, -r2.top / sp2));
        track.style.transform = 'translate3d(' + (-p2 * Math.max(0, track.scrollWidth - innerWidth + 40)) + 'px,0,0)';
      } else {
        track.style.transform = '';
      }
    }
    if (pill) pill.style.transform = (y > lastY && y > 400) ? 'translateY(-90px)' : 'none';
    lastY = y;
  }
  var tick = 0;
  addEventListener('scroll', function () {
    if (!tick) { tick = 1; requestAnimationFrame(function () { tick = 0; onScroll(); }); }
  }, { passive: true });
  addEventListener('resize', onScroll);
  onScroll();

  /* 10. 3D tilt dashboard stage + animated Bezier chart (#cv1) */
  function drawChart() {
    var c = $('#cv1'); if (!c) return;
    var r = c.getBoundingClientRect(), d = Math.min(devicePixelRatio || 1, 2);
    c.width = r.width * d; c.height = r.height * d;
    var g = c.getContext('2d'); g.scale(d, d);
    var W = r.width, H = r.height, data = [18, 28, 24, 42, 38, 56, 49, 68, 60, 79, 73, 94], t0 = performance.now();
    function f(n) {
      var k = Math.min(1, (n - t0) / 1400), e = 1 - Math.pow(1 - k, 3);
      g.clearRect(0, 0, W, H);
      g.strokeStyle = 'rgba(209,213,219,.08)';
      for (var i = 0; i < 4; i++) { g.beginPath(); g.moveTo(0, H * i / 4 + 0.5); g.lineTo(W, H * i / 4 + 0.5); g.stroke(); }
      var pts2 = data.map(function (v, idx) { return [idx * (W / (data.length - 1)), H - (v / 100) * H * e - 4]; });
      var gr = g.createLinearGradient(0, 0, 0, H);
      gr.addColorStop(0, 'rgba(34,199,248,0.38)');
      gr.addColorStop(0.55, 'rgba(8,120,248,0.12)');
      gr.addColorStop(1, 'rgba(8,120,248,0)');
      g.beginPath();
      pts2.forEach(function (pt, idx) {
        idx ? g.bezierCurveTo((pts2[idx - 1][0] + pt[0]) / 2, pts2[idx - 1][1], (pts2[idx - 1][0] + pt[0]) / 2, pt[1], pt[0], pt[1]) : g.moveTo(pt[0], pt[1]);
      });
      g.strokeStyle = '#22C7F8'; g.lineWidth = 2.6; g.stroke();
      g.lineTo(W, H); g.lineTo(0, H); g.closePath(); g.fillStyle = gr; g.fill();
      if (k < 1 && !RM) requestAnimationFrame(f);
    }
    requestAnimationFrame(f);
  }
  var shotEl = $('#shot');
  if (shotEl) {
    var shotIO = new IntersectionObserver(function (e) {
      if (e[0].isIntersecting) {
        drawChart();
        $$('#shot [data-c]').forEach(function (el) {
          var to = +el.dataset.c, d = +el.dataset.d, s = performance.now();
          (function f(n) {
            var k = Math.min(1, (n - s) / 1600), e = 1 - Math.pow(1 - k, 4);
            el.textContent = (to * e).toFixed(d);
            if (k < 1 && !RM) requestAnimationFrame(f);
          })(s);
        });
        shotIO.disconnect();
      }
    }, { threshold: 0.2 });
    shotIO.observe(shotEl);
    function tilt() {
      var r = shotEl.getBoundingClientRect();
      var p = Math.max(0, Math.min(1, (innerHeight - r.top) / (innerHeight * 0.9)));
      var e = RM ? 1 : p;
      shotEl.style.setProperty('--r', (16 * (1 - e)).toFixed(2) + 'deg');
      shotEl.style.setProperty('--s', (0.94 + 0.06 * e).toFixed(3));
    }
    addEventListener('scroll', tilt, { passive: true });
    tilt();
  }
  $$('.ap').forEach(function (b) {
    b.addEventListener('click', function () { b.textContent = 'Approved ✓'; b.classList.add('done'); });
  });

  /* 11. Bento toggles, voice chips, heatmap & pulsing grid */
  $$('.sw').forEach(function (s) {
    s.addEventListener('click', function () { s.dataset.on = s.dataset.on === '1' ? '0' : '1'; });
  });
  $$('.vc span').forEach(function (s) {
    s.addEventListener('click', function () { s.classList.toggle('on'); });
  });
  var heat = $('#heat');
  if (heat) {
    var hh = '';
    for (var i = 0; i < 98; i++) {
      var col = i % 14, row = (i / 14) | 0;
      var o = ((col === 0 || col === 7) && row < 5) ? 0.95 : (Math.abs(Math.sin(i * 1.7)) > 0.78 ? 0.52 : 0.05);
      hh += '<i style="--o:' + o + '"></i>';
    }
    heat.innerHTML = hh;
  }
  var T = ['WA', 'GM', 'RX', 'SB', 'SC', 'EV', 'CR', 'HS', 'PY', 'IG', 'TK', '9P'], ig = $('#ig');
  if (ig) {
    ig.innerHTML = T.map(function (lb) { return '<div>' + lb + '</div>'; }).join('');
    var cs = ig.children;
    setInterval(function () {
      for (var ii = 0; ii < cs.length; ii++) cs[ii].classList.remove('pulse');
      for (var kk = 0; kk < 3; kk++) cs[(Math.random() * cs.length) | 0].classList.add('pulse');
    }, 1400);
  }

  /* 12. Dual counter-scrolling Q4I + West African stack tiles */
  var AP = [
    ['WhatsApp Cloud', '#10B981,#22C7F8'],
    ['Q4I Neural', '#6D5EF7,#22C7F8'],
    ['RexPay', '#0878F8,#22C7F8'],
    ['Shipbubble', '#F59E0B,#EF4444'],
    ['Eventio', '#6D5EF7,#0878F8'],
    ['Q4I Social', '#22C7F8,#10B981'],
    ['Q4I CRM', '#0878F8,#6D5EF7'],
    ['Q4I Host', '#22C7F8,#0878F8'],
    ['9PSB Vault', '#10B981,#0878F8'],
    ['Instagram DM', '#EC4899,#F59E0B'],
    ['TikTok', '#22C7F8,#6D5EF7'],
    ['Bulk SMS', '#F59E0B,#10B981']
  ];
  function buildTiles(id, a) {
    var el = $(id); if (!el) return;
    el.innerHTML = a.concat(a).map(function (x) {
      return '<div class="tile"><i style="--g:' + x[1] + '">' + x[0].slice(0, 2).toUpperCase() + '</i>' + x[0] + '</div>';
    }).join('');
  }
  buildTiles('#t1', AP);
  buildTiles('#t2', AP.slice().reverse());

  /* 13. Interactive live terminal ("Pick a job. Watch it run.") */
  var JOBS = [
    ['social-commerce-closer', 'Read inbound WhatsApp voice note & text', 'Detect fake-transfer-alert objection', 'Explain Escrow Vault + 4-digit PIN + ₦50 payout', 'Attach 1-click vendor onboarding link', 'Log attributed conversion in Q4I CRM', [['2.4s', 'reply speed'], ['₦0/mo', 'barrier removed'], ['1.5%', 'escrow fee']]],
    ['eventio-signal-hunter', 'Scan Lagos upcoming concert flyers', 'Filter events using bank screenshot RSVPs', 'Score organizers A/B/C with Q4I Neural Engine', 'Draft personalized wa.me preview pitch', 'Queue in HITL Approval Inbox', [['42', 'events scored'], ['14', 'Grade A leads'], ['100%', 'WABA safe']]],
    ['webhook-recovery-agent', 'Verify HMAC-SHA256 store.created event', 'Detect products_count === 0 after 1h', 'Craft photo-to-storefront WhatsApp nudge', 'Respect tenant daily outbound cap', 'Track product.added activation', [['18s', 'trigger time'], ['3×', 'store activation'], ['0', 'spam risk']]],
    ['crm-cross-sell-agent', 'Monitor order.paid & ticket.order_paid', 'Flag merchants crossing ₦100,000 GMV', 'Generate Q4I CRM + Hosting custom domain offer', 'Queue upsell for human approval', 'Attribute expansion MRR to Q4I Growth', [['₦627k', 'GMV tracked'], ['+35%', 'LTV expansion'], ['24/7', 'autopilot']]]
  ];
  var tok = 0, cur2 = 0;
  function run(k) {
    var tl = $('#tl'), tr = $('#tres'), ttEl = $('#tt');
    if (!tl || !tr || !ttEl) return;
    var n = ++tok, j = JOBS[k];
    tl.innerHTML = ''; tr.innerHTML = ''; ttEl.textContent = j[0];
    var i = 1;
    (function step() {
      if (n !== tok) return;
      if (i > 5) {
        tr.innerHTML = j[6].map(function (r, q) {
          return '<div style="animation-delay:' + (q * 0.12) + 's"><strong>' + r[0] + '</strong><span>' + r[1] + '</span></div>';
        }).join('');
        return;
      }
      var d = document.createElement('div');
      d.className = 'ln';
      d.innerHTML = '<div class="sp"></div><span>' + j[i] + '</span><span class="mono">step ' + i + '/5</span><div class="pb"><i></i></div>';
      tl.appendChild(d);
      requestAnimationFrame(function () {
        requestAnimationFrame(function () { d.querySelector('.pb i').style.width = '100%'; });
      });
      setTimeout(function () {
        if (n !== tok) return;
        d.classList.add('done');
        d.querySelector('.pb').style.opacity = 0;
        i++; step();
      }, RM ? 60 : 950);
    })();
  }
  $$('#pl button').forEach(function (b) {
    b.addEventListener('click', function () {
      $$('#pl button').forEach(function (x) { x.classList.remove('on'); });
      b.classList.add('on');
      cur2 = +b.dataset.k;
      run(cur2);
    });
  });
  var repBtn = $('#rep');
  if (repBtn) repBtn.addEventListener('click', function () { run(cur2); });
  var termEl = $('.term');
  if (termEl) {
    var tio = new IntersectionObserver(function (e) {
      if (e[0].isIntersecting) { run(0); tio.disconnect(); }
    }, { threshold: 0.25 });
    tio.observe(termEl);
  }

  /* 14. Draggable Before / After comparison slider */
  var ba = $('#bax'), dr = 0;
  if (ba) {
    function setX(clientX) {
      var r = ba.getBoundingClientRect();
      var x = Math.max(4, Math.min(96, (clientX - r.left) / r.width * 100));
      ba.style.setProperty('--x', x + '%');
    }
    ba.addEventListener('pointerdown', function (e) { dr = 1; ba.setPointerCapture(e.pointerId); setX(e.clientX); });
    ba.addEventListener('pointermove', function (e) { if (dr) setX(e.clientX); });
    ba.addEventListener('pointerup', function () { dr = 0; });
    var bio = new IntersectionObserver(function (e) {
      if (e[0].isIntersecting && !RM) {
        var t0 = performance.now();
        (function f(n) {
          if (dr) return;
          var k = (n - t0) / 2600;
          if (k < 1) { ba.style.setProperty('--x', (50 + Math.sin(k * Math.PI * 2) * 30 * (1 - k)) + '%'); requestAnimationFrame(f); }
        })(t0);
        bio.disconnect();
      }
    }, { threshold: 0.4 });
    bio.observe(ba);
  }

  /* 15. Interactive Naira ROI Calculator */
  var r1 = $('#r1'), r2 = $('#r2'), o1 = $('#o1'), o2 = $('#o2');
  if (r1 && r2 && o1 && o2) {
    var shown = [0, 0], tgt = [0, 0];
    function calc() {
      $('#v1').textContent = r1.value;
      $('#v2').textContent = '₦' + Number(r2.value).toLocaleString('en-NG');
      var recoveredOrders = Math.round(r1.value * 0.24 * 12);
      var annualValue = recoveredOrders * Number(r2.value);
      tgt = [recoveredOrders, annualValue];
    }
    function ani() {
      shown[0] += (tgt[0] - shown[0]) * 0.14;
      shown[1] += (tgt[1] - shown[1]) * 0.14;
      o1.textContent = Math.round(shown[0]).toLocaleString('en-NG');
      o2.textContent = '₦' + Math.round(shown[1]).toLocaleString('en-NG');
      requestAnimationFrame(ani);
    }
    r1.addEventListener('input', calc);
    r2.addEventListener('input', calc);
    calc();
    ani();
  }

  /* 16. Smooth FAQ accordion */
  $$('#fq .qi button').forEach(function (b) {
    b.addEventListener('click', function () {
      var q = b.parentNode, on = q.classList.contains('on');
      $$('#fq .qi').forEach(function (x) { x.classList.remove('on'); });
      if (!on) q.classList.add('on');
    });
  });

  /* 17. Auto-rotating quote switcher with animated progress bar */
  var qs = $$('#qs>div'), ds = $$('#dots button'), qi = 0, qt;
  function showQ(n) {
    if (!qs.length) return;
    qi = n;
    qs.forEach(function (q, k) { q.classList.toggle('on', k === n); });
    ds.forEach(function (d, k) {
      d.classList.remove('on');
      if (k === n) { void d.offsetWidth; d.classList.add('on'); }
    });
    clearTimeout(qt);
    if (!RM) qt = setTimeout(function () { showQ((qi + 1) % qs.length); }, 6000);
  }
  ds.forEach(function (d, k) { d.addEventListener('click', function () { showQ(k); }); });
  showQ(0);
})();

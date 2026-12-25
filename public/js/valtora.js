// Valtora Control Center client helpers (smooth animated cubic Bezier revenue curve)
window.Valtora = {
  copyText(text, btn) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(() => {
        if (btn) {
          const orig = btn.textContent;
          btn.textContent = 'Copied!';
          setTimeout(() => btn.textContent = orig, 1600);
        }
      });
    }
  },
  toggleSidebar() {
    const el = document.getElementById('vAside');
    if (el) el.classList.toggle('open');
  },
  drawRevenueChart(canvasId, labels, revenues, messages) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const RM = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const ctx = canvas.getContext('2d');
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const rect = canvas.getBoundingClientRect();
    const w = Math.max(300, rect.width);
    const h = 200;
    canvas.width = w * dpr;
    canvas.height = h * dpr;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const padL = 14, padR = 14, padT = 18, padB = 30;
    const plotW = w - padL - padR;
    const plotH = h - padT - padB;
    const maxRev = Math.max(...revenues, 50000);
    const maxMsg = Math.max(...messages, 5);
    const stepX = plotW / Math.max(labels.length - 1, 1);
    const t0 = performance.now();

    function frame(now) {
      const k = RM ? 1 : Math.min(1, (now - t0) / 1100);
      const ease = 1 - Math.pow(1 - k, 3);
      ctx.clearRect(0, 0, w, h);

      // Subtle horizontal gridlines
      ctx.strokeStyle = 'rgba(209,213,219,0.08)';
      ctx.lineWidth = 1;
      for (let i = 0; i <= 3; i++) {
        const y = padT + (plotH / 3) * i;
        ctx.beginPath();
        ctx.moveTo(padL, y);
        ctx.lineTo(w - padR, y);
        ctx.stroke();
      }

      // Animated purple message bars
      const barW = Math.min(26, stepX * 0.4);
      messages.forEach((val, idx) => {
        const x = padL + idx * stepX - barW / 2;
        const bh = (val / maxMsg) * (plotH * 0.48) * ease;
        const bg = ctx.createLinearGradient(0, padT + plotH - bh, 0, padT + plotH);
        bg.addColorStop(0, 'rgba(109,94,247,0.55)');
        bg.addColorStop(1, 'rgba(109,94,247,0.12)');
        ctx.fillStyle = bg;
        ctx.beginPath();
        ctx.roundRect ? ctx.roundRect(x, padT + plotH - bh, barW, bh, [6, 6, 0, 0]) : ctx.rect(x, padT + plotH - bh, barW, bh);
        ctx.fill();
      });

      // Compute smooth cubic Bezier curve points
      const pts = revenues.map((val, idx) => [
        padL + idx * stepX,
        padT + plotH - (val / maxRev) * plotH * ease
      ]);

      const grad = ctx.createLinearGradient(0, padT, 0, padT + plotH);
      grad.addColorStop(0, 'rgba(34,199,248,0.34)');
      grad.addColorStop(0.6, 'rgba(8,120,248,0.10)');
      grad.addColorStop(1, 'rgba(8,120,248,0)');

      ctx.beginPath();
      pts.forEach((p, i) => {
        if (i === 0) ctx.moveTo(p[0], p[1]);
        else {
          const prev = pts[i - 1];
          const cx = (prev[0] + p[0]) / 2;
          ctx.bezierCurveTo(cx, prev[1], cx, p[1], p[0], p[1]);
        }
      });
      ctx.strokeStyle = '#22C7F8';
      ctx.lineWidth = 2.6;
      ctx.shadowColor = 'rgba(34,199,248,0.45)';
      ctx.shadowBlur = 10;
      ctx.stroke();
      ctx.shadowBlur = 0;

      ctx.lineTo(pts[pts.length - 1][0], padT + plotH);
      ctx.lineTo(pts[0][0], padT + plotH);
      ctx.closePath();
      ctx.fillStyle = grad;
      ctx.fill();

      // Dots & Day Labels
      ctx.font = '11px "Geist Mono", monospace';
      ctx.textAlign = 'center';
      labels.forEach((label, idx) => {
        const p = pts[idx];
        ctx.beginPath();
        ctx.arc(p[0], p[1], 4, 0, Math.PI * 2);
        ctx.fillStyle = '#0878F8';
        ctx.fill();
        ctx.strokeStyle = '#F8FAFC';
        ctx.lineWidth = 1.6;
        ctx.stroke();

        ctx.fillStyle = 'rgba(248,250,252,0.54)';
        ctx.fillText(label, p[0], h - 9);
      });

      if (k < 1) requestAnimationFrame(frame);
    }

    requestAnimationFrame(frame);
  }
};

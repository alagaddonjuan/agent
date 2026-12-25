// Q4I Growth Control Center helpers — interactive cubic Bezier revenue curve + hover crosshair/tooltip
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
  formatShortNaira(val) {
    if (val >= 1000000) return '₦' + (val / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
    if (val >= 1000) return '₦' + Math.round(val / 1000) + 'k';
    return '₦' + Math.round(val);
  },
  drawRevenueChart(canvasId, labels, revenues, messages) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const tip = document.getElementById(canvasId + 'Tip');
    const RM = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const ctx = canvas.getContext('2d');
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const rect = canvas.getBoundingClientRect();
    const w = Math.max(300, rect.width);
    const h = 245;
    canvas.width = w * dpr;
    canvas.height = h * dpr;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const padL = 52, padR = 16, padT = 20, padB = 30;
    const plotW = w - padL - padR;
    const plotH = h - padT - padB;
    const rawMax = Math.max(...revenues, 50000);
    const maxRev = Math.ceil(rawMax / 50000) * 50000;
    const maxMsg = Math.max(...messages, 4);
    const stepX = plotW / Math.max(labels.length - 1, 1);
    const t0 = performance.now();
    let hoverIdx = -1;
    let lastPts = [];

    const fmt = this.formatShortNaira;

    function render(ease) {
      ctx.clearRect(0, 0, w, h);

      // Horizontal gridlines + Y-axis labels
      ctx.font = '10.5px "Geist Mono", monospace';
      ctx.textAlign = 'right';
      for (let i = 0; i <= 4; i++) {
        const y = padT + (plotH / 4) * i;
        const val = maxRev * (1 - i / 4);
        ctx.strokeStyle = i === 4 ? 'rgba(209,213,219,0.16)' : 'rgba(209,213,219,0.07)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(padL, y);
        ctx.lineTo(w - padR, y);
        ctx.stroke();

        ctx.fillStyle = 'rgba(248,250,252,0.40)';
        ctx.fillText(fmt(val), padL - 9, y + 3.5);
      }

      // Rounded purple message activity bars
      const barW = Math.min(28, stepX * 0.36);
      messages.forEach((val, idx) => {
        if (val <= 0) return;
        const x = padL + idx * stepX - barW / 2;
        const bh = Math.max(6, (val / maxMsg) * (plotH * 0.44) * ease);
        const bg = ctx.createLinearGradient(0, padT + plotH - bh, 0, padT + plotH);
        bg.addColorStop(0, hoverIdx === idx ? 'rgba(139,125,255,0.75)' : 'rgba(109,94,247,0.48)');
        bg.addColorStop(1, 'rgba(109,94,247,0.08)');
        ctx.fillStyle = bg;
        ctx.beginPath();
        if (ctx.roundRect) ctx.roundRect(x, padT + plotH - bh, barW, bh, [6, 6, 0, 0]);
        else ctx.rect(x, padT + plotH - bh, barW, bh);
        ctx.fill();
      });

      // Compute smooth cubic Bezier curve points (clamped >= 0 so curve never dips below axis)
      const pts = revenues.map((val, idx) => [
        padL + idx * stepX,
        padT + plotH - (val / maxRev) * plotH * ease
      ]);
      lastPts = pts;

      // Area fill under curve
      const grad = ctx.createLinearGradient(0, padT, 0, padT + plotH);
      grad.addColorStop(0, 'rgba(34,199,248,0.32)');
      grad.addColorStop(0.55, 'rgba(8,120,248,0.09)');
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
      ctx.shadowColor = 'rgba(34,199,248,0.5)';
      ctx.shadowBlur = 12;
      ctx.stroke();
      ctx.shadowBlur = 0;

      ctx.lineTo(pts[pts.length - 1][0], padT + plotH);
      ctx.lineTo(pts[0][0], padT + plotH);
      ctx.closePath();
      ctx.fillStyle = grad;
      ctx.fill();

      // Hover dashed crosshair
      if (hoverIdx >= 0 && pts[hoverIdx]) {
        const hp = pts[hoverIdx];
        ctx.save();
        ctx.setLineDash([4, 4]);
        ctx.strokeStyle = 'rgba(34,199,248,0.55)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(hp[0], padT);
        ctx.lineTo(hp[0], padT + plotH);
        ctx.stroke();
        ctx.restore();
      }

      // Data nodes & X-axis labels
      ctx.textAlign = 'center';
      labels.forEach((label, idx) => {
        const p = pts[idx];
        const isActive = hoverIdx === idx;
        ctx.beginPath();
        ctx.arc(p[0], p[1], isActive ? 6 : 3.8, 0, Math.PI * 2);
        ctx.fillStyle = isActive ? '#22C7F8' : '#0878F8';
        if (isActive) {
          ctx.shadowColor = '#22C7F8';
          ctx.shadowBlur = 14;
        }
        ctx.fill();
        ctx.shadowBlur = 0;
        ctx.strokeStyle = '#F8FAFC';
        ctx.lineWidth = isActive ? 2 : 1.5;
        ctx.stroke();

        ctx.fillStyle = isActive ? '#F8FAFC' : 'rgba(248,250,252,0.50)';
        ctx.font = (isActive ? '600 ' : '') + '11px "Geist Mono", monospace';
        ctx.fillText(label, p[0], h - 9);
      });
    }

    function animate(now) {
      const k = RM ? 1 : Math.min(1, (now - t0) / 1050);
      const ease = 1 - Math.pow(1 - k, 3);
      render(ease);
      if (k < 1) requestAnimationFrame(animate);
    }
    requestAnimationFrame(animate);

    // Interactive hover tooltip
    canvas.onmousemove = (e) => {
      const r = canvas.getBoundingClientRect();
      const mx = e.clientX - r.left;
      let best = 0, bestD = Infinity;
      lastPts.forEach((p, i) => {
        const d = Math.abs(p[0] - mx);
        if (d < bestD) { bestD = d; best = i; }
      });
      if (best !== hoverIdx) {
        hoverIdx = best;
        render(1);
      }
      if (tip && lastPts[hoverIdx]) {
        tip.style.opacity = '1';
        tip.style.left = lastPts[hoverIdx][0] + 'px';
        tip.style.top = Math.max(46, lastPts[hoverIdx][1]) + 'px';
        tip.innerHTML = '<strong>' + labels[hoverIdx] + '</strong> · <span style="color:#22C7F8">₦'
          + Number(revenues[hoverIdx]).toLocaleString('en-NG') + '</span> · <span style="color:#c4b5fd">'
          + messages[hoverIdx] + ' msg</span>';
      }
    };
    canvas.onmouseleave = () => {
      hoverIdx = -1;
      render(1);
      if (tip) tip.style.opacity = '0';
    };
  }
};

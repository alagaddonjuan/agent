// Valtora Control Center client helpers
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
    const ctx = canvas.getContext('2d');
    const dpr = window.devicePixelRatio || 1;
    const rect = canvas.getBoundingClientRect();
    const w = Math.max(300, rect.width);
    const h = 190;
    canvas.width = w * dpr;
    canvas.height = h * dpr;
    ctx.scale(dpr, dpr);

    ctx.clearRect(0, 0, w, h);
    const padL = 12, padR = 12, padT = 18, padB = 28;
    const plotW = w - padL - padR;
    const plotH = h - padT - padB;
    const maxRev = Math.max(...revenues, 50000);
    const maxMsg = Math.max(...messages, 5);

    // Subtle horizontal gridlines
    ctx.strokeStyle = 'rgba(209,213,219,0.09)';
    ctx.lineWidth = 1;
    for (let i = 0; i <= 3; i++) {
      const y = padT + (plotH / 3) * i;
      ctx.beginPath();
      ctx.moveTo(padL, y);
      ctx.lineTo(w - padR, y);
      ctx.stroke();
    }

    const stepX = plotW / Math.max(labels.length - 1, 1);

    // Bars for message activity
    const barW = Math.min(26, stepX * 0.42);
    messages.forEach((val, idx) => {
      const x = padL + idx * stepX - barW / 2;
      const bh = (val / maxMsg) * (plotH * 0.45);
      ctx.fillStyle = 'rgba(109,94,247,0.32)';
      ctx.fillRect(x, padT + plotH - bh, barW, bh);
    });

    // Area gradient for Revenue
    const grad = ctx.createLinearGradient(0, padT, 0, padT + plotH);
    grad.addColorStop(0, 'rgba(34,199,248,0.32)');
    grad.addColorStop(1, 'rgba(8,120,248,0.0)');

    ctx.beginPath();
    revenues.forEach((val, idx) => {
      const x = padL + idx * stepX;
      const y = padT + plotH - (val / maxRev) * plotH;
      if (idx === 0) ctx.moveTo(x, y);
      else ctx.lineTo(x, y);
    });
    ctx.lineTo(padL + (labels.length - 1) * stepX, padT + plotH);
    ctx.lineTo(padL, padT + plotH);
    ctx.closePath();
    ctx.fillStyle = grad;
    ctx.fill();

    // Revenue Line
    ctx.beginPath();
    ctx.strokeStyle = '#22C7F8';
    ctx.lineWidth = 2.5;
    revenues.forEach((val, idx) => {
      const x = padL + idx * stepX;
      const y = padT + plotH - (val / maxRev) * plotH;
      if (idx === 0) ctx.moveTo(x, y);
      else ctx.lineTo(x, y);
    });
    ctx.stroke();

    // Dots & Day Labels
    ctx.font = '11px "Geist Mono", monospace';
    ctx.textAlign = 'center';
    labels.forEach((label, idx) => {
      const x = padL + idx * stepX;
      const y = padT + plotH - (revenues[idx] / maxRev) * plotH;
      ctx.beginPath();
      ctx.arc(x, y, 4, 0, Math.PI * 2);
      ctx.fillStyle = '#0878F8';
      ctx.fill();
      ctx.strokeStyle = '#F8FAFC';
      ctx.lineWidth = 1.5;
      ctx.stroke();

      ctx.fillStyle = 'rgba(248,250,252,0.52)';
      ctx.fillText(label, x, h - 8);
    });
  }
};

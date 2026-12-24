<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\Response;

class WidgetController extends Controller
{
    public function script(Tenant $tenant): Response
    {
        $endpoint = url("/api/v1/widget/{$tenant->slug}/message");
        $brand = addslashes($tenant->name);
        $hook = addslashes($tenant->product_brain['offer_hook'] ?? 'Ask anything — or jump straight into WhatsApp.');
        $waDigits = preg_replace('/\D+/', '', (string) ($tenant->whatsapp_display_number ?: '2349045936806'));
        $waDefault = "https://wa.me/{$waDigits}?text=" . rawurlencode("Hi {$tenant->name}! I'm chatting from your website.");

        $js = <<<JS
(function(){
  if (window.__valtoraWidgetLoaded) return;
  window.__valtoraWidgetLoaded = true;
  const endpoint = "{$endpoint}";
  const waDefault = "{$waDefault}";
  const sid = localStorage.getItem('valtora_sid_{$tenant->slug}') || ('w_' + Math.random().toString(36).slice(2, 12));
  localStorage.setItem('valtora_sid_{$tenant->slug}', sid);

  const style = document.createElement('style');
  style.textContent = \`
    .vl-btn{position:fixed;right:20px;bottom:20px;z-index:99999;background:linear-gradient(135deg,#0878F8,#6D5EF7);color:#F8FAFC;border:0;border-radius:999px;padding:13px 18px;font:600 14px system-ui,sans-serif;box-shadow:0 12px 32px rgba(8,120,248,.42);cursor:pointer;display:flex;align-items:center;gap:8px}
    .vl-panel{position:fixed;right:20px;bottom:78px;width:340px;max-width:calc(100vw - 32px);background:#0D131F;border:1px solid rgba(209,213,219,.16);border-radius:20px;box-shadow:0 24px 60px rgba(0,0,0,.65);color:#F8FAFC;font:14px/1.45 system-ui,sans-serif;z-index:99999;display:none;flex-direction:column;overflow:hidden}
    .vl-panel.open{display:flex}
    .vl-hd{padding:14px 16px;background:linear-gradient(135deg,#0B3A75,#0D131F);border-bottom:1px solid rgba(209,213,219,.12);display:flex;justify-content:space-between;align-items:center}
    .vl-hd b{font-size:14px;display:block}.vl-hd span{font-size:11px;color:#22C7F8}
    .vl-msgs{padding:14px;max-height:270px;overflow-y:auto;display:flex;flex-direction:column;gap:9px}
    .vl-m{padding:9px 12px;border-radius:14px;max-width:86%;font-size:13px}
    .vl-m.ai{background:#1F2937;color:#F8FAFC;align-self:flex-start}
    .vl-m.me{background:#0878F8;color:#fff;align-self:flex-end}
    .vl-ft{padding:10px;border-top:1px solid rgba(209,213,219,.12);display:flex;gap:7px}
    .vl-ft input{flex:1;background:#070A10;border:1px solid rgba(209,213,219,.18);border-radius:10px;padding:9px 11px;color:#F8FAFC;font-size:13px;outline:none}
    .vl-ft button{background:#0878F8;color:#fff;border:0;border-radius:10px;padding:0 13px;font-weight:600;cursor:pointer}
    .vl-wa{display:block;text-align:center;padding:8px;font-size:12px;color:#10B981;border-top:1px solid rgba(209,213,219,.08);text-decoration:none}
  \`;
  document.head.appendChild(style);

  const btn = document.createElement('button');
  btn.className = 'vl-btn';
  btn.innerHTML = '<span>✦</span> Chat {$brand}';

  const panel = document.createElement('div');
  panel.className = 'vl-panel';
  panel.innerHTML = \`
    <div class="vl-hd"><div><b>{$brand} · AI Concierge</b><span>● Online via Valtora</span></div><button type="button" id="vlClose" style="background:none;border:0;color:#F8FAFC;font-size:18px;cursor:pointer">&times;</button></div>
    <div class="vl-msgs" id="vlMsgs"><div class="vl-m ai">{$hook}</div></div>
    <form class="vl-ft" id="vlForm"><input id="vlInp" placeholder="Ask about pricing, setup..." required /><button type="submit">Send</button></form>
    <a class="vl-wa" id="vlWa" href="\${waDefault}" target="_blank" rel="noopener">Continue on WhatsApp →</a>
  \`;

  document.body.appendChild(btn);
  document.body.appendChild(panel);
  btn.onclick = () => panel.classList.toggle('open');
  panel.querySelector('#vlClose').onclick = () => panel.classList.remove('open');

  panel.querySelector('#vlForm').onsubmit = async (e) => {
    e.preventDefault();
    const inp = panel.querySelector('#vlInp');
    const msgs = panel.querySelector('#vlMsgs');
    const text = inp.value.trim();
    if (!text) return;
    inp.value = '';
    const u = document.createElement('div'); u.className = 'vl-m me'; u.textContent = text; msgs.appendChild(u);
    msgs.scrollTop = msgs.scrollHeight;
    try {
      const r = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ message: text, session_id: sid }) });
      const d = await r.json();
      const a = document.createElement('div'); a.className = 'vl-m ai'; a.textContent = d.reply || 'Thanks! Tap WhatsApp below for faster help.'; msgs.appendChild(a);
      if (d.wa_handoff_url) panel.querySelector('#vlWa').href = d.wa_handoff_url;
    } catch {
      const a = document.createElement('div'); a.className = 'vl-m ai'; a.textContent = 'Connection hiccup — tap WhatsApp below to chat directly!'; msgs.appendChild(a);
    }
    msgs.scrollTop = msgs.scrollHeight;
  };
})();
JS;

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}

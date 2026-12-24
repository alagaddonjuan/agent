
(function(){
var RM=matchMedia('(prefers-reduced-motion:reduce)').matches;
var $=function(s){return document.querySelector(s)},$$=function(s){return [].slice.call(document.querySelectorAll(s))};
/* headline */
var words=['Software','that','<i class="it">works</i>','while','you','sleep.'],h=$('#h1'),i=0;
h.innerHTML=words.map(function(w,k){return '<span class="wd"><span style="--i:'+k+'">'+w+'</span></span>'}).join(' ');
/* marquee */
var logos=['Northwind','Fieldnote','Atlas','Kestrel','Orbitly','Tidewater','Haus','Quillbase','Paperplane','Tandem'];
var m=logos.concat(logos).map(function(l){return '<span>'+l+'</span>'}).join('');$('#mq').innerHTML=m;
/* typed prompt */
var P=[['Chase every unpaid invoice older than 30 days',['Read Xero','7 overdue','Reminders sent','$18.2k recovered']],['Summarize this week’s support themes for the team',['Read 412 tickets','5 themes','Posted to #cx']],['Onboard Lena Fischer starting Monday',['Accounts created','Laptop ordered','Intro scheduled']]],pi=0,ci=0,tt=$('#typed'),ch=$('#chips');
function type(){var s=P[pi][0];ci=0;ch.innerHTML='';(function step(){tt.innerHTML=s.slice(0,ci)+'<span class="cur"></span>';if(ci++<s.length){setTimeout(step,RM?0:28+Math.random()*40)}else{var c=P[pi][1],k=0;(function add(){if(k<c.length){var sp=document.createElement('span');sp.textContent=(k==c.length-1?'✓ ':'')+c[k];if(k==c.length-1)sp.className='ok';ch.appendChild(sp);k++;setTimeout(add,520)}else{setTimeout(function(){pi=(pi+1)%P.length;type()},2600)}})()}})()}
setTimeout(type,900);
/* flow field */
var cv=$('#fx'),cx=cv.getContext('2d'),W,H,pts=[],mx=-999,my=-999,DPR=Math.min(devicePixelRatio||1,2),t=0;
function size(){var r=cv.getBoundingClientRect();W=r.width;H=r.height;cv.width=W*DPR;cv.height=H*DPR;cx.setTransform(DPR,0,0,DPR,0,0);cx.fillStyle='#07070A';cx.fillRect(0,0,W,H);pts=[];var n=Math.min(900,Math.floor(W*H/1800));for(var k=0;k<n;k++)pts.push({x:Math.random()*W,y:Math.random()*H,s:.4+Math.random()*1.1})}
size();addEventListener('resize',size);
$('#top').addEventListener('pointermove',function(e){var r=cv.getBoundingClientRect();mx=e.clientX-r.left;my=e.clientY-r.top});
$('#top').addEventListener('pointerleave',function(){mx=my=-999});
var vis=true;new IntersectionObserver(function(e){vis=e[0].isIntersecting}).observe(cv);
function ang(x,y){return Math.sin(x*.0032+t*.35)*2.2+Math.cos(y*.0041-t*.28)*2.2+Math.sin((x+y)*.0021+t*.2)}
function frame(){if(vis){t+=.012;cx.fillStyle='rgba(7,7,10,.075)';cx.fillRect(0,0,W,H);cx.lineWidth=1;
for(var k=0;k<pts.length;k++){var p=pts[k],a=ang(p.x,p.y),px=p.x,py=p.y;p.x+=Math.cos(a)*p.s*1.5;p.y+=Math.sin(a)*p.s*1.5;
var dx=p.x-mx,dy=p.y-my,d=dx*dx+dy*dy;if(d<22000){var f=(1-d/22000)*5,dd=Math.sqrt(d)+.1;p.x+=dx/dd*f;p.y+=dy/dd*f}
var near=d<60000;cx.strokeStyle=near?'rgba(210,255,63,.75)':'rgba(210,255,63,'+(.14+p.s*.12)+')';cx.beginPath();cx.moveTo(px,py);cx.lineTo(p.x,p.y);cx.stroke();
if(p.x<0||p.x>W||p.y<0||p.y>H){p.x=Math.random()*W;p.y=Math.random()*H}}}
if(!RM)requestAnimationFrame(frame)}
if(RM){for(var z=0;z<260;z++){t+=.012;frame()}}else frame();
/* magnetic */
$$('[data-mag]').forEach(function(b){b.addEventListener('pointermove',function(e){var r=b.getBoundingClientRect();b.style.transform='translate('+((e.clientX-r.left-r.width/2)*.28)+'px,'+((e.clientY-r.top-r.height/2)*.4)+'px)'});b.addEventListener('pointerleave',function(){b.style.transform=''})});
/* card spotlight */
$$('.ag').forEach(function(c){c.addEventListener('pointermove',function(e){var r=c.getBoundingClientRect();c.style.setProperty('--mx',(e.clientX-r.left)+'px');c.style.setProperty('--my',(e.clientY-r.top)+'px')})});
/* reveals (only below the fold start hidden) */
var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.remove('pre');io.unobserve(e.target);if(e.target.id=='stats')cnt()}})},{threshold:.15});
$$('.rv').forEach(function(el){if(el.getBoundingClientRect().top>innerHeight){el.classList.add('pre');io.observe(el)}});
/* count up */
var counted=0;function cnt(){}
var so=new IntersectionObserver(function(es){if(es[0].isIntersecting&&!counted){counted=1;$$('[data-c]').forEach(function(el){var to=+el.dataset.c,d=+el.dataset.d,s=performance.now();(function f(n){var k=Math.min(1,(n-s)/1600),e=1-Math.pow(1-k,4);el.textContent=(to*e).toFixed(d);if(k<1&&!RM)requestAnimationFrame(f);else el.textContent=to.toFixed(d)})(s)})}},{threshold:.3});so.observe($('#stats'));
/* scroll driven */
var story=$('.story'),stEl=$$('.st'),pn=$$('.pn'),stepsEl=$('#steps'),hs=$('.hs'),track=$('#track'),cur=0,pill=$('#pill'),lastY=scrollY;
function setStep(n){if(n==cur)return;cur=n;stEl.forEach(function(s,k){s.classList.toggle('on',k==n)});pn.forEach(function(s,k){s.classList.toggle('on',k==n)})}
stEl.forEach(function(s,k){s.addEventListener('click',function(){var r=story.getBoundingClientRect(),top=scrollY+r.top,span=story.offsetHeight-innerHeight;scrollTo({top:top+span*((k+.5)/4)})})});
function onScroll(){var y=scrollY;
var r=story.getBoundingClientRect(),span=story.offsetHeight-innerHeight,p=Math.max(0,Math.min(1,-r.top/span));stepsEl.style.setProperty('--p',p);setStep(Math.min(3,Math.floor(p*4)));
if(innerWidth>800){var r2=hs.getBoundingClientRect(),sp2=hs.offsetHeight-innerHeight,p2=Math.max(0,Math.min(1,-r2.top/sp2));track.style.transform='translate3d('+(-p2*(track.scrollWidth-innerWidth+40))+'px,0,0)'}else track.style.transform='';
pill.style.transform=(y>lastY&&y>400)?'translateY(-90px)':'none';lastY=y}
var tick=0;addEventListener('scroll',function(){if(!tick){tick=1;requestAnimationFrame(function(){tick=0;onScroll()})}},{passive:true});addEventListener('resize',onScroll);onScroll();

/* ---- v2 additions ---- */
function drawChart(){var c=$('#cv1');if(!c)return;var r=c.getBoundingClientRect(),d=Math.min(devicePixelRatio||1,2);c.width=r.width*d;c.height=r.height*d;var g=c.getContext('2d');g.scale(d,d);var W=r.width,H=r.height,data=[22,30,26,40,36,52,47,64,58,76,70,92],t0=performance.now();
function f(n){var k=Math.min(1,(n-t0)/1400),e=1-Math.pow(1-k,3);g.clearRect(0,0,W,H);g.strokeStyle='rgba(255,255,255,.06)';for(var i=0;i<4;i++){g.beginPath();g.moveTo(0,H*i/4+.5);g.lineTo(W,H*i/4+.5);g.stroke()}
var pts=data.map(function(v,i){return[i*(W/(data.length-1)),H-(v/100)*H*e-4]});var gr=g.createLinearGradient(0,0,0,H);gr.addColorStop(0,'rgba(210,255,63,.35)');gr.addColorStop(1,'rgba(210,255,63,0)');
g.beginPath();pts.forEach(function(p,i){i?g.bezierCurveTo((pts[i-1][0]+p[0])/2,pts[i-1][1],(pts[i-1][0]+p[0])/2,p[1],p[0],p[1]):g.moveTo(p[0],p[1])});var path=g;g.strokeStyle='#D2FF3F';g.lineWidth=2.4;g.stroke();g.lineTo(W,H);g.lineTo(0,H);g.closePath();g.fillStyle=gr;g.fill();
if(k<1&&!RM)requestAnimationFrame(f)}requestAnimationFrame(f)}
var shotIO=new IntersectionObserver(function(e){if(e[0].isIntersecting){drawChart();$$('#shot [data-c]').forEach(function(el){var to=+el.dataset.c,d=+el.dataset.d,s=performance.now();(function f(n){var k=Math.min(1,(n-s)/1600),e=1-Math.pow(1-k,4);el.textContent=(to*e).toFixed(d);if(k<1&&!RM)requestAnimationFrame(f)})(s)});shotIO.disconnect()}},{threshold:.25});shotIO.observe($('#shot'));
function tilt(){var s=$('#shot'),r=s.getBoundingClientRect(),p=Math.max(0,Math.min(1,(innerHeight-r.top)/(innerHeight*.9)));var e=RM?1:p;s.style.setProperty('--r',(16*(1-e)).toFixed(2)+'deg');s.style.setProperty('--s',(.94+.06*e).toFixed(3))}
addEventListener('scroll',tilt,{passive:true});tilt();
$$('.ap').forEach(function(b){b.addEventListener('click',function(){b.textContent='Approved';b.classList.add('done')})});
/* bento */
$$('.bc').forEach(function(c){c.addEventListener('pointermove',function(e){var r=c.getBoundingClientRect();c.style.setProperty('--mx',(e.clientX-r.left)+'px');c.style.setProperty('--my',(e.clientY-r.top)+'px')})});
$$('.sw').forEach(function(s){s.addEventListener('click',function(){s.dataset.on=s.dataset.on=='1'?'0':'1'})});
$$('.vc span').forEach(function(s){s.addEventListener('click',function(){s.classList.toggle('on')})});
var heat=$('#heat');if(heat){var h='';for(var i=0;i<98;i++){var col=i%14,row=(i/14)|0,o=((col==0||col==7)&&row<5)?.95:(Math.abs(Math.sin(i*1.7))>.8?.5:.04);h+='<i style="--o:'+o+'"></i>'}heat.innerHTML=h}
var T=['Sl','Gm','No','Hs','St','Xr','Zd','Ln','As','Qb','Dr','Wa'],ig=$('#ig');if(ig){ig.innerHTML=T.map(function(t){return'<div>'+t+'</div>'}).join('');var cs=ig.children;setInterval(function(){for(var i=0;i<cs.length;i++)cs[i].classList.remove('pulse');for(var k=0;k<3;k++)cs[(Math.random()*cs.length)|0].classList.add('pulse')},1400)}
/* tiles */
var AP=[['Slack','#D2FF3F,#6BD6A0'],['Gmail','#FF9B8A,#FFC38A'],['Notion','#E9E6DD,#B9B5A8'],['HubSpot','#FFB36B,#FF7A7A'],['Stripe','#9BB8FF,#C59BFF'],['Xero','#8AE3FF,#6BD6A0'],['Zendesk','#D2FF3F,#9BD4FF'],['Linear','#C59BFF,#9BB8FF'],['Asana','#FF9BC7,#FFB36B'],['QuickBooks','#6BD6A0,#D2FF3F'],['Drive','#FFD76B,#6BD6A0'],['WhatsApp','#6BD6A0,#B8FF8A']];
function tiles(id,a){var h=a.concat(a).map(function(x){return'<div class="tile"><i style="--g:'+x[1]+'">'+x[0][0]+'</i>'+x[0]+'</div>'}).join('');$(id).innerHTML=h}
tiles('#t1',AP);tiles('#t2',AP.slice().reverse());
/* try it */
var JOBS=[['sales-agent','Read CRM: 1,284 deals','Filter stalled over $10k','Draft nudges in each owner\u2019s voice','Wait for approval','Send and post to #sales',[['17','deals revived'],['$412k','pipeline in play'],['44s','runtime']]],
['finance-agent','Read Xero invoices','Find 7 overdue invoices','Write polite reminders','Send from your address','Log payments as they arrive',[['7','reminders sent'],['$18.2k','recovered'],['0','manual steps']]],
['support-agent','Read 412 tickets','Group into 5 themes','Find the top 3 bugs behind them','Draft the weekly summary','Post to #cx',[['412','tickets read'],['5','themes found'],['12s','runtime']]],
['ops-agent','Create accounts for Lena','Order laptop and badge','Schedule intro calls','Send the welcome pack','Add to the team channels',[['9','steps done'],['3','teams notified'],['0','forms filled']]]];
var tok=0,cur2=0;
function run(k){var n=++tok,j=JOBS[k],tl=$('#tl'),tr=$('#tres');tl.innerHTML='';tr.innerHTML='';$('#tt').textContent=j[0];var i=1;
(function step(){if(n!=tok)return;if(i>5){var rs=j[6];tr.innerHTML=rs.map(function(r,q){return'<div style="animation-delay:'+(q*.12)+'s"><strong>'+r[0]+'</strong><span>'+r[1]+'</span></div>'}).join('');return}
var d=document.createElement('div');d.className='ln';d.innerHTML='<div class="sp"></div><span>'+j[i]+'</span><span class="mono">step '+i+'/5</span><div class="pb"><i></i></div>';tl.appendChild(d);requestAnimationFrame(function(){requestAnimationFrame(function(){d.querySelector('.pb i').style.width='100%'})});
var me=d;setTimeout(function(){if(n!=tok)return;me.classList.add('done');me.querySelector('.pb').style.opacity=0;i++;step()},RM?60:1050)})()}
$$('#pl button').forEach(function(b){b.addEventListener('click',function(){$$('#pl button').forEach(function(x){x.classList.remove('on')});b.classList.add('on');cur2=+b.dataset.k;run(cur2)})});
$('#rep').addEventListener('click',function(){run(cur2)});
var tio=new IntersectionObserver(function(e){if(e[0].isIntersecting){run(0);tio.disconnect()}},{threshold:.3});tio.observe($('.term'));
/* before / after */
var ba=$('#bax'),dr=0;function setX(cx){var r=ba.getBoundingClientRect(),x=Math.max(4,Math.min(96,(cx-r.left)/r.width*100));ba.style.setProperty('--x',x+'%')}
ba.addEventListener('pointerdown',function(e){dr=1;ba.setPointerCapture(e.pointerId);setX(e.clientX)});ba.addEventListener('pointermove',function(e){if(dr)setX(e.clientX)});ba.addEventListener('pointerup',function(){dr=0});
var bio=new IntersectionObserver(function(e){if(e[0].isIntersecting&&!RM){var t0=performance.now();(function f(n){if(dr)return;var k=(n-t0)/2600;if(k<1){ba.style.setProperty('--x',(50+Math.sin(k*Math.PI*2)*30*(1-k))+'%');requestAnimationFrame(f)}})(t0);bio.disconnect()}},{threshold:.5});bio.observe(ba);
/* calc */
var r1=$('#r1'),r2=$('#r2'),shown=[0,0],tgt=[0,0];function calc(){$('#v1').textContent=r1.value;$('#v2').textContent=r2.value;var hrs=r1.value*r2.value*.8*48;tgt=[hrs,hrs*45]}
function ani(){shown[0]+=(tgt[0]-shown[0])*.12;shown[1]+=(tgt[1]-shown[1])*.12;$('#o1').textContent=Math.round(shown[0]).toLocaleString('en-US');$('#o2').textContent='$'+Math.round(shown[1]).toLocaleString('en-US');requestAnimationFrame(ani)}
r1.addEventListener('input',calc);r2.addEventListener('input',calc);calc();ani();
/* faq */
$$('#fq .qi button').forEach(function(b){b.addEventListener('click',function(){var q=b.parentNode,on=q.classList.contains('on');$$('#fq .qi').forEach(function(x){x.classList.remove('on')});if(!on)q.classList.add('on')})});

/* quotes */
var qs=$$('#qs>div'),ds=$$('#dots button'),qi=0,qt;
function showQ(n){qi=n;qs.forEach(function(q,k){q.classList.toggle('on',k==n)});ds.forEach(function(d,k){d.classList.remove('on');if(k==n){void d.offsetWidth;d.classList.add('on')}});clearTimeout(qt);if(!RM)qt=setTimeout(function(){showQ((qi+1)%qs.length)},6000)}
ds.forEach(function(d,k){d.addEventListener('click',function(){showQ(k)})});showQ(0);
})();

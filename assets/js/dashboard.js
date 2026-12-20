(function(){
var D=window.DASH,$=function(i){return document.getElementById(i)},NS='http://www.w3.org/2000/svg',TODAY=new Date(D.today+'T12:00:00');
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
var h=new Date().getHours();$('greet').textContent=(h<12?'Good morning':h<18?'Good afternoon':'Good evening')+', '+D.name;
var B=D.b,R=D.r;
var DUE=D.due;
var days=function(d){return Math.floor((TODAY-new Date(d+'T12:00:00'))/864e5)};
var owed=D.owed,paid=D.paid;
$('sum').innerHTML=D.out+' book'+(D.out==1?' is':'s are')+' out and <b>'+DUE.length+' '+(DUE.length==1?'is':'are')+' overdue</b>. '+D.books+' titles, '+D.members+' members. Unpaid fines today: &#2547;'+owed.toLocaleString()+'.';

/* KPIs */
var K=[['Books in library',D.books,'','',null],['Members',D.members,'','',null],['Books out',D.out,'','up',B.slice(-7)],['Overdue',DUE.length,'','dn',null]];
function spark(a,c){var w=84,hh=30,m=Math.max.apply(0,a),n=Math.min.apply(0,a),p=a.map(function(v,i){return (i*w/(a.length-1)).toFixed(1)+','+(hh-2-(v-n)/(m-n||1)*(hh-6)).toFixed(1)});return '<svg viewBox="0 0 84 30" width="84" height="30"><polyline points="'+p.join(' ')+'" fill="none" stroke="'+c+'" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'}
$('kpis').innerHTML=K.map(function(k){return '<div class="kpi"><div><div class="n" data-n="'+k[1]+'">0</div><div class="l">'+k[0]+'</div></div>'+(k[4]&&k[4].some(function(v){return v>0})?spark(k[4],'#1b8a8f'):'')+'</div>'}).join('');
document.querySelectorAll('[data-n]').forEach(function(e){var t=+e.dataset.n,s=0;(function f(){s++;e.textContent=Math.round(t*Math.min(1,s/25));if(s<25)requestAnimationFrame(f)})()});

/* Trend chart */
function el(n,a,p){var e=document.createElementNS(NS,n);for(var k in a)e.setAttribute(k,a[k]);(p||null)&&p.appendChild(e);return e}
function draw(mode){
  var mon=mode==='m',box=$('trend'),old=box.querySelector('svg'),oe=box.querySelector('.noact');if(old)old.remove();if(oe)oe.remove();
  var b=mon?D.mb:B.slice(-mode),r=mon?D.mr:R.slice(-mode),d=b.length;
  var lab=function(i,full){if(mon)return D.ml[i];var dt=new Date(TODAY-(d-1-i)*864e5);return dt.toLocaleDateString('en-GB',full?{weekday:'short',day:'numeric',month:'short'}:{day:'numeric',month:'short'})};
  var W=700,H=250,L=30,Bt=26,T=10,mx=Math.ceil(Math.max.apply(0,b.concat(r))/2)*2+2;
  var s=el('svg',{viewBox:'0 0 '+W+' '+H,role:'img','aria-label':'Borrowed and returned books per day'});box.insertBefore(s,$('tip'));
  var x=function(i){return L+i*(W-L-8)/(d-1)},y=function(v){return T+(H-T-Bt)*(1-v/mx)};
  for(var g=0;g<=mx;g+=2){el('line',{x1:L,x2:W-8,y1:y(g),y2:y(g),stroke:'var(--line)'},s);var t=el('text',{x:L-6,y:y(g)+4,'text-anchor':'end','font-size':11,fill:'var(--mute)'},s);t.textContent=g}
  function path(a){return a.map(function(v,i){return (i?'L':'M')+x(i).toFixed(1)+' '+y(v).toFixed(1)}).join('')}
  var defs=el('defs',{},s),lg=el('linearGradient',{id:'ag',x1:0,y1:0,x2:0,y2:1},defs);el('stop',{offset:'0','stop-color':'#2563a8','stop-opacity':.28},lg);el('stop',{offset:'1','stop-color':'#2563a8','stop-opacity':0},lg);
  el('path',{d:path(b)+'L'+x(d-1)+' '+y(0)+'L'+x(0)+' '+y(0)+'Z',fill:'url(#ag)'},s);
  el('path',{d:path(r),fill:'none',stroke:'#c99a3a','stroke-width':2.5,'stroke-linejoin':'round'},s);
  el('path',{d:path(b),fill:'none',stroke:'var(--navy2)','stroke-width':3,'stroke-linejoin':'round'},s);
  var step=mon?1:d>14?5:d>7?2:1;
  for(var i=0;i<d;i+=step){var tx=el('text',{x:x(i),y:H-6,'text-anchor':'middle','font-size':11,fill:'var(--mute)'},s);tx.textContent=lab(i)}
  if(!b.concat(r).some(function(v){return v>0})){var m=document.createElement('div');m.className='noact';m.textContent='No borrowing or returns in this period. Try "6 months".';box.appendChild(m)}
  var vl=el('line',{y1:T,y2:H-Bt,stroke:'var(--mute)','stroke-dasharray':'3 3',opacity:0},s),dot=el('circle',{r:5,fill:'var(--navy2)',stroke:'#fff','stroke-width':2,opacity:0},s),tip=$('tip');
  var hit=el('rect',{x:L,y:T,width:W-L,height:H-T-Bt,fill:'transparent'},s);
  function move(ev){var q=s.getBoundingClientRect(),px=(ev.clientX-q.left)/q.width*W,i=Math.max(0,Math.min(d-1,Math.round((px-L)/((W-L-8)/(d-1)))));
    vl.setAttribute('x1',x(i));vl.setAttribute('x2',x(i));vl.setAttribute('opacity',1);dot.setAttribute('cx',x(i));dot.setAttribute('cy',y(b[i]));dot.setAttribute('opacity',1);
    tip.innerHTML='<b>'+lab(i,1)+'</b><br>'+b[i]+' borrowed &middot; '+r[i]+' returned';
    tip.style.left=(x(i)/W*q.width)+'px';tip.style.top=(y(b[i])/H*q.height)+'px';tip.style.opacity=1}
  hit.addEventListener('pointermove',move);hit.addEventListener('pointerleave',function(){tip.style.opacity=0;vl.setAttribute('opacity',0);dot.setAttribute('opacity',0)});
}
var recent=B.slice(-14).concat(R.slice(-14)).some(function(v){return v>0}),older=D.mb.concat(D.mr).some(function(v){return v>0}),start=(!recent&&older)?'m':14;
document.querySelectorAll('#rng button').forEach(function(o){o.classList.toggle('on',o.dataset.d==String(start))});
draw(start);
document.querySelectorAll('#rng button').forEach(function(bt){bt.onclick=function(){document.querySelectorAll('#rng button').forEach(function(o){o.classList.toggle('on',o===bt)});draw(bt.dataset.d==='m'?'m':+bt.dataset.d)}});

/* Fines gauge */
(function(){var s=$('gauge'),cx=100,cy=100,R=80,f=(owed+paid)?owed/(owed+paid):0;
  function arc(a,b,c){var p=function(t){return [cx+R*Math.cos(Math.PI*(1-t)),cy-R*Math.sin(Math.PI*(1-t))]},A=p(a),B2=p(b);return '<path d="M'+A[0]+' '+A[1]+' A'+R+' '+R+' 0 0 1 '+B2[0]+' '+B2[1]+'" fill="none" stroke="'+c+'" stroke-width="16" stroke-linecap="round"/>'}
  s.innerHTML=arc(0,1,'var(--line)')+arc(0,f,'#d6504a')+'<text x="14" y="108" font-size="10" fill="var(--mute)">paid &#2547;'+paid.toLocaleString()+'</text>';
  $('gv').innerHTML='&#2547;'+owed.toLocaleString()})();

/* Donut */
var PAL=['#2563a8','#c99a3a','#1b8a8f','#7a5fc4','#d6504a','#5a9a3c','#8a6d3b','#4a6fa5'],C=D.cats.map(function(c,i){return [c[0],c[1],PAL[i%PAL.length]]}),tot=C.reduce(function(s,c){return s+c[1]},0)||1;
(function(){var s=$('donut'),a=0,r=44,L=2*Math.PI*r,h='';C.forEach(function(c,i){var l=c[1]/tot*L;h+='<circle class="sl" data-i="'+i+'" cx="60" cy="60" r="'+r+'" fill="none" stroke="'+c[2]+'" stroke-width="18" stroke-dasharray="'+(l-1.5)+' '+(L-l+1.5)+'" stroke-dashoffset="'+(-a)+'" transform="rotate(-90 60 60)"/>';a+=l});
  s.innerHTML=h+'<text x="60" y="58" text-anchor="middle" font-size="18" font-weight="700" fill="var(--ink)" font-family="Georgia">'+tot+'</text><text x="60" y="73" text-anchor="middle" font-size="9" fill="var(--mute)">borrows</text>';
  $('cats').innerHTML=C.map(function(c,i){return '<li data-i="'+i+'"><span><i style="background:'+c[2]+'"></i>'+esc(c[0])+'</span><b>'+Math.round(c[1]/tot*100)+'%</b></li>'}).join('');
  document.querySelectorAll('#cats li').forEach(function(li){li.onmouseenter=function(){s.querySelectorAll('.sl').forEach(function(e){e.style.opacity=e.dataset.i==li.dataset.i?1:.25})};li.onmouseleave=function(){s.querySelectorAll('.sl').forEach(function(e){e.style.opacity=1})}})})();

/* Books */
var BK=D.all;
function cov(b,el){var t=b.title,hu=0;for(var i=0;i<t.length;i++)hu=(hu*31+t.charCodeAt(i))%360;el.style.setProperty('--a','hsl('+hu+',45%,34%)');el.style.setProperty('--b','hsl('+((hu+40)%360)+',55%,18%)');el.innerHTML='<span>'+esc(t)+'</span><small>'+esc(b.author)+'</small>'+(b.img?'<img src="'+esc(b.img)+'" alt="" onerror="this.remove()">':'')}
var cur=-1;function pick(){if(!BK.length)return;var n;do{n=Math.floor(Math.random()*BK.length)}while(BK.length>1&&n==cur);cur=n;var b=BK[n];cov(b,$('bc'));$('bt').textContent=b.title;$('bm').textContent=b.blurb+' Borrowed '+b.n+' time'+(b.n==1?'':'s')+'.'}
pick();$('spin').onclick=pick;
var TOP=BK.filter(function(b){return b.n>0}).sort(function(a,b){return b.n-a.n}).slice(0,6);
$('top').innerHTML=TOP.length?TOP.map(function(b,i){return '<div><div class="cov" id="t'+i+'"></div><b>'+b.n+' borrow'+(b.n==1?'':'s')+'</b>'+esc(b.author)+'</div>'}).join(''):'<p class="empty">No borrows yet.</p>';TOP.forEach(function(b,i){cov(b,$('t'+i))});

/* Overdue with live-ticking fine */
$('od').textContent=DUE.length+' books';
$('odb').innerHTML=DUE.length?'<div class="orow oh"><span>Member</span><span>Book</span><span>Days</span><span>Fine</span></div>'+DUE.map(function(r){var d=days(r[2]);return '<div class="orow"><span>'+esc(r[0])+'</span><span>'+esc(r[1])+'</span><span>'+d+'</span><span class="fine">&#2547;'+(d*20).toLocaleString()+'</span></div>'}).join(''):'<p class="empty">Nothing is overdue. Nice.</p>';
var ICON={out:['#2563a8','&#8599;'],back:['#1b8a8f','&#8634;'],fine:['#c99a3a','&#2547;']};
$('feed').innerHTML=D.feed.length?D.feed.map(function(f){var i=ICON[f[0]];return '<li><span class="dot" style="background:'+i[0]+'">'+i[1]+'</span><div>'+esc(f[1])+'<time>'+esc(f[2])+'</time></div></li>'}).join(''):'<li class="empty">No activity yet.</li>';
})();

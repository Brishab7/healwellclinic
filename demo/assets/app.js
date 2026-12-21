'use strict';
/* HEALWELL demo — vanilla JS, localStorage, fictional DEMO data only. */
/* ---------- Pure logic (also unit-tested in Node) ---------- */
const pad=n=>String(n).padStart(2,'0');
const fmtDate=d=>d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate());
const today=()=>fmtDate(new Date());
const parseDate=s=>{const[a,b,c]=String(s||'').split('-').map(Number);return new Date(a,(b||1)-1,c||1)};
const addDays=(s,n)=>{const d=parseDate(s);d.setDate(d.getDate()+n);return fmtDate(d)};
const offset=n=>addDays(today(),n);
function dateRangeFor(preset,custom,nowStr){
  const now=nowStr||today(),d=parseDate(now);
  if(preset==='today')return{from:now,to:now,label:'Today'};
  if(preset==='yesterday'){const y=addDays(now,-1);return{from:y,to:y,label:'Yesterday'}}
  if(preset==='week'){const dow=(d.getDay()+6)%7;const mon=addDays(now,-dow);return{from:mon,to:addDays(mon,6),label:'This week'}}
  if(preset==='month')return{from:now.slice(0,8)+'01',to:fmtDate(new Date(d.getFullYear(),d.getMonth()+1,0)),label:'This month'};
  if(preset==='year')return{from:d.getFullYear()+'-01-01',to:d.getFullYear()+'-12-31',label:'This year'};
  if(preset==='custom'&&custom&&custom.from&&custom.to)return{from:custom.from<=custom.to?custom.from:custom.to,to:custom.from<=custom.to?custom.to:custom.from,label:'Custom'};
  return{from:now,to:now,label:'Today'};
}
const inRange=(date,r)=>!!date&&date>=r.from&&date<=r.to;
const round2=n=>Math.round((+n||0)*100)/100;
function invoiceCalc(subtotal,discountPct,taxPct){
  const sub=Math.max(0,+subtotal||0),disc=round2(sub*(+discountPct||0)/100);
  const taxable=round2(sub-disc),tax=round2(taxable*(+taxPct||0)/100);
  return{subtotal:round2(sub),discount:disc,taxable,tax,total:round2(taxable+tax)};
}
const normalizePhone=p=>String(p||'').replace(/\D/g,'').replace(/^977/,'');
const normalizeName=n=>String(n||'').trim().toLowerCase().replace(/\s+/g,' ');
function levenshtein(a,b){const m=a.length,n=b.length;if(!m)return n;if(!n)return m;
  let prev=Array.from({length:n+1},(_,i)=>i);
  for(let i=1;i<=m;i++){const cur=[i];for(let j=1;j<=n;j++)cur[j]=Math.min(prev[j]+1,cur[j-1]+1,prev[j-1]+(a[i-1]===b[j-1]?0:1));prev=cur}
  return prev[n]}
function findDuplicates(patients,cand,excludeId){
  const ph=normalizePhone(cand.phone),nm=normalizeName(cand.name);
  return patients.filter(p=>p.id!==excludeId&&((ph&&ph.length>=7&&normalizePhone(p.phone)===ph)||
    (nm&&(normalizeName(p.name)===nm||levenshtein(normalizeName(p.name),nm)<=2))));
}
const toMin=t=>{const[a,b]=String(t||'0:0').split(':').map(Number);return a*60+(b||0)};
function findConflict(appts,cand,excludeId){
  const s=toMin(cand.time),e=s+(+cand.duration||30);
  return appts.find(a=>a.id!==excludeId&&a.date===cand.date&&!['Cancelled','No-show'].includes(a.status)&&
    ((cand.doctor&&a.doctor===cand.doctor)||(cand.room&&a.room===cand.room))&&
    s<toMin(a.time)+(+a.duration||30)&&toMin(a.time)<e)||null;
}
function stockStatus(item,nowStr){
  const now=nowStr||today();const alerts=[];
  if(item.expiry&&item.expiry<now)alerts.push('Expired');
  else if(item.expiry&&item.expiry<=addDays(now,30))alerts.push('Expiring soon');
  if((+item.qty||0)<=0)alerts.push('Out of stock');
  else if((+item.qty||0)<=(+item.reorder||0))alerts.push('Low stock');
  return alerts;
}
function paginate(rows,page,per){const pages=Math.max(1,Math.ceil(rows.length/per));
  const p=Math.min(Math.max(1,page),pages);return{rows:rows.slice((p-1)*per,p*per),page:p,pages,total:rows.length}}
const csvCell=v=>'"'+String(v??'').replace(/"/g,'""')+'"';
const toCSV=(head,rows)=>[head,...rows].map(r=>r.map(csvCell).join(',')).join('\n');
if(typeof module!=='undefined'&&module.exports)module.exports={dateRangeFor,inRange,invoiceCalc,findDuplicates,findConflict,stockStatus,paginate,toCSV,addDays,levenshtein};

/* ---------- Seed (fictional DEMO data) ---------- */
const SERVICES=['Initial Consultation','Sports Injury Rehabilitation','Stroke Rehabilitation','Muscle Rehabilitation','Posture Correction','Physiotherapy Session'];
const PAY_METHODS=['Cash','eSewa','Khalti','Fonepay','Bank'];
const ROOMS=['Room 1','Room 2','Physio Hall'];
function seed(){return{
 patients:[
  {id:1,name:'Demo Patient A',phone:'9800000001',age:34,gender:'Male',condition:'Lower back pain (demo)',blood:'B+',emergency:'9800000011',code:'HW-P-0001',address:'Pokhara (demo)',created:offset(-20),consent:'Signed (demo)'},
  {id:2,name:'Demo Patient B',phone:'9800000002',age:47,gender:'Female',condition:'Knee pain (demo)',blood:'O+',emergency:'9800000012',code:'HW-P-0002',address:'Pokhara (demo)',created:offset(-12),consent:'Signed (demo)'},
  {id:3,name:'Demo Patient C',phone:'9800000003',age:26,gender:'Male',condition:'Sports injury (demo)',blood:'A+',emergency:'9800000013',code:'HW-P-0003',address:'Pokhara (demo)',created:offset(-5),consent:'Pending'},
  {id:4,name:'Demo Patient D',phone:'9800000004',age:61,gender:'Female',condition:'Stroke rehab (demo)',blood:'AB+',emergency:'9800000014',code:'HW-P-0004',address:'Pokhara (demo)',created:offset(-2),consent:'Signed (demo)'},
  {id:5,name:'Demo Patient E',phone:'9800000005',age:29,gender:'Female',condition:'Neck pain (demo)',blood:'B-',emergency:'9800000015',code:'HW-P-0005',address:'Pokhara (demo)',created:today(),consent:'Pending'}],
 appointments:[
  {id:1,patientId:1,date:today(),time:'10:00',duration:30,doctor:'Demo Doctor',room:'Room 1',service:'Initial Consultation',status:'Confirmed'},
  {id:2,patientId:2,date:today(),time:'11:00',duration:45,doctor:'Demo Physio',room:'Physio Hall',service:'Muscle Rehabilitation',status:'Checked-in'},
  {id:3,patientId:3,date:offset(1),time:'10:30',duration:30,doctor:'Demo Doctor',room:'Room 1',service:'Sports Injury Rehabilitation',status:'Pending'},
  {id:4,patientId:4,date:offset(2),time:'09:00',duration:60,doctor:'Demo Physio',room:'Physio Hall',service:'Stroke Rehabilitation',status:'Confirmed'},
  {id:5,patientId:5,date:offset(-1),time:'12:00',duration:30,doctor:'Demo Doctor',room:'Room 2',service:'Posture Correction',status:'Completed'},
  {id:6,patientId:1,date:offset(3),time:'10:00',duration:30,doctor:'Demo Physio',room:'Room 1',service:'Physiotherapy Session',status:'Confirmed'},
  {id:7,patientId:2,date:offset(-3),time:'11:00',duration:45,doctor:'Demo Physio',room:'Physio Hall',service:'Muscle Rehabilitation',status:'No-show'}],
 treatments:[
  {id:1,patientId:1,service:'Muscle Rehabilitation',sessionsTotal:6,sessionsDone:3,note:'Demo plan: core strengthening',goal:'Pain ≤2/10, return to desk work',frequency:'3×/week'},
  {id:2,patientId:4,service:'Stroke Rehabilitation',sessionsTotal:12,sessionsDone:5,note:'Demo plan: gait training',goal:'Walk 50m with support',frequency:'Daily'}],
 assessments:[
  {id:1,patientId:1,date:offset(-14),pain:8,location:'Lower back',duration:'3 weeks',rom:'Lumbar flexion 40°',strength:'Core 3/5',posture:'Anterior pelvic tilt',diagnosis:'Mechanical LBP (demo)',goals:'Pain ≤2, lift 10kg'}],
 physioSessions:[
  {id:1,patientId:1,treatmentId:1,date:offset(-12),painBefore:8,painAfter:6,note:'Heat + mobilization (demo)',therapist:'Demo Physio'},
  {id:2,patientId:1,treatmentId:1,date:offset(-7),painBefore:6,painAfter:4,note:'Core exercises (demo)',therapist:'Demo Physio'},
  {id:3,patientId:1,treatmentId:1,date:offset(-2),painBefore:5,painAfter:3,note:'Strength progression (demo)',therapist:'Demo Physio'},
  {id:4,patientId:4,treatmentId:2,date:offset(-4),painBefore:4,painAfter:3,note:'Gait training (demo)',therapist:'Demo Physio'}],
 invoices:[
  {id:1,patientId:1,service:'Initial Consultation',subtotal:600,discountPct:0,taxPct:0,total:600,paid:600,date:today(),payments:[{date:today(),amount:600,method:'Cash'}]},
  {id:2,patientId:2,service:'Muscle Rehabilitation',subtotal:1500,discountPct:10,taxPct:0,total:1350,paid:1000,date:today(),payments:[{date:today(),amount:1000,method:'eSewa'}]},
  {id:3,patientId:3,service:'Sports Injury Rehabilitation',subtotal:2000,discountPct:0,taxPct:13,total:2260,paid:0,date:offset(-1),payments:[]},
  {id:4,patientId:4,service:'Stroke Rehabilitation',subtotal:1800,discountPct:0,taxPct:0,total:1800,paid:1800,date:offset(-6),payments:[{date:offset(-6),amount:1800,method:'Bank'}]},
  {id:5,patientId:5,service:'Posture Correction',subtotal:900,discountPct:0,taxPct:0,total:900,paid:900,date:offset(-13),payments:[{date:offset(-13),amount:900,method:'Khalti'}]}],
 expenses:[
  {id:1,title:'Clinic supplies (demo)',category:'Supplies',amount:2500,date:today()},
  {id:2,title:'Electricity (demo)',category:'Utilities',amount:1800,date:offset(-2)},
  {id:3,title:'Rent share (demo)',category:'Rent',amount:15000,date:offset(-10)}],
 staff:[
  {id:1,name:'Demo Admin',role:'Admin',phone:'9800000101',active:'Yes',qualification:'BBA (demo)',specialty:'Operations',fee:0},
  {id:2,name:'Demo Doctor',role:'Doctor',phone:'9800000102',active:'Yes',qualification:'MBBS (demo)',specialty:'General',fee:600},
  {id:3,name:'Demo Physio',role:'Doctor',phone:'9800000103',active:'Yes',qualification:'BPT (demo)',specialty:'Physiotherapy',fee:800},
  {id:4,name:'Demo Receptionist',role:'Receptionist',phone:'9800000104',active:'Yes',qualification:'+2 (demo)',specialty:'Front desk',fee:0},
  {id:5,name:'Demo Accountant',role:'Accountant',phone:'9800000105',active:'Yes',qualification:'BBS (demo)',specialty:'Accounts',fee:0},
  {id:6,name:'Demo Lab Tech',role:'Lab Technician',phone:'9800000106',active:'Yes',qualification:'CMLT (demo)',specialty:'Laboratory',fee:0},
  {id:7,name:'Demo Pharmacist',role:'Pharmacist',phone:'9800000107',active:'Yes',qualification:'D.Pharm (demo)',specialty:'Pharmacy',fee:0},
  {id:8,name:'Demo Staff',role:'Staff',phone:'9800000108',active:'Yes',qualification:'—',specialty:'Support',fee:0}],
 attendance:[{id:1,staffId:2,date:today(),status:'Present'},{id:2,staffId:4,date:today(),status:'Present'}],
 leaves:[{id:1,staffId:8,from:offset(5),to:offset(6),reason:'Personal (demo)',status:'Pending'}],
 inventory:[
  {id:1,name:'Demo Pain Gel',type:'Medicine',sku:'MED-001',qty:24,unit:'tube',reorder:10,expiry:offset(180),supplier:'Demo Supplier A',price:350},
  {id:2,name:'Demo Vitamin D',type:'Medicine',sku:'MED-002',qty:6,unit:'strip',reorder:10,expiry:offset(20),supplier:'Demo Supplier A',price:220},
  {id:3,name:'Demo Old Stock',type:'Medicine',sku:'MED-003',qty:3,unit:'box',reorder:5,expiry:offset(-5),supplier:'Demo Supplier B',price:500},
  {id:4,name:'TENS Machine (demo)',type:'Equipment',sku:'EQ-001',qty:2,unit:'unit',reorder:1,expiry:'',supplier:'Demo Supplier B',price:12000},
  {id:5,name:'Resistance Bands (demo)',type:'Equipment',sku:'EQ-002',qty:15,unit:'set',reorder:5,expiry:'',supplier:'Demo Supplier A',price:800}],
 suppliers:[{id:1,name:'Demo Supplier A',phone:'9800000201',address:'Pokhara (demo)'},{id:2,name:'Demo Supplier B',phone:'9800000202',address:'Kathmandu (demo)'}],
 stockMoves:[{id:1,itemId:1,date:offset(-3),kind:'In',qty:30,note:'Opening stock (demo)'}],
 labTests:[
  {id:1,patientId:1,test:'Vitamin D (demo)',date:today(),status:'Pending',result:''},
  {id:2,patientId:4,test:'HbA1c (demo)',date:offset(-2),status:'Completed',result:'6.1% (demo)'}],
 settings:{clinic:'HEALWELL Healthcare',tagline:'HEALTHCARE PVT LTD',address:'Malepatan-5, Pokhara',phone:'9856082233',email:'carehealwell@gmail.com',pan:'624728412',fee:600,taxPct:0,discountPct:0,slot:30,theme:'light',accent:'#0e9594'}
}}
/* ---------- Load + migrate v1 data (merge defaults, never crash) ---------- */
const KEY='healwell_demo_v1';
const store=(typeof localStorage!=='undefined')?localStorage:{getItem:()=>null,setItem:()=>{}};
let db;try{db=JSON.parse(store.getItem(KEY))||seed()}catch(e){db=seed()}
(function migrate(){
  const s=seed();
  for(const k of Object.keys(s))if(db[k]==null)db[k]=s[k];
  db.settings={...s.settings,...(db.settings||{})};
  db.settings.fee=+db.settings.fee||600;db.settings.taxPct=+db.settings.taxPct||0;
  db.settings.discountPct=+db.settings.discountPct||0;db.settings.slot=+db.settings.slot||30;
  db.patients.forEach((p,i)=>{p.code=p.code||('HW-P-'+String(i+1).padStart(4,'0'));p.blood=p.blood||'—';
    p.emergency=p.emergency||'Not provided';p.created=p.created||today();p.consent=p.consent||'Pending';p.address=p.address||''});
  db.appointments.forEach(a=>{a.doctor=a.doctor||'Demo Doctor';a.room=a.room||'Room 1';a.duration=+a.duration||30});
  db.treatments.forEach(t=>{t.goal=t.goal||'';t.frequency=t.frequency||''});
  db.invoices.forEach(i=>{i.subtotal=i.subtotal??i.total;i.discountPct=i.discountPct??0;i.taxPct=i.taxPct??0;
    i.payments=i.payments||(i.paid>0?[{date:i.date,amount:i.paid,method:'Cash'}]:[])});
  db.expenses.forEach(e=>e.category=e.category||'General');
  db.staff.forEach(u=>{u.qualification=u.qualification||'—';u.specialty=u.specialty||'';u.fee=+u.fee||0;u.active=u.active||'Yes'});
  if(db.staff.length<8){const have=new Set(db.staff.map(u=>u.role));
    s.staff.forEach(u=>{if(!have.has(u.role))db.staff.push(u)})}
})();
const save=()=>store.setItem(KEY,JSON.stringify(db));

/* ---------- Roles & permissions ---------- */
const PERMS={
 Admin:{views:['dashboard','patients','appointments','physio','billing','pharmacy','lab','expenses','reports','staff','settings'],label:'Admin / Owner',desc:'Full access — everything.'},
 Doctor:{views:['dashboard','patients','appointments','physio','lab'],label:'Doctor / Physio',desc:'Clinical — patients, physio, lab results. No money.'},
 Receptionist:{views:['dashboard','patients','appointments','billing'],label:'Receptionist',desc:'Front desk — booking, check-in, payments.'},
 Accountant:{views:['dashboard','billing','expenses','reports'],label:'Accountant',desc:'Money — billing, expenses, reports. No clinical.'},
 'Lab Technician':{views:['dashboard','patients','lab'],label:'Lab Technician',desc:'Lab tests & results only.'},
 Pharmacist:{views:['dashboard','pharmacy','billing'],label:'Pharmacist',desc:'Inventory, stock & suppliers.'},
 Staff:{views:['dashboard','appointments','staff'],label:'Staff',desc:'Schedule, attendance & leave.'}};
const NAV=[['dashboard','▦ Dashboard'],['patients','♟ Patients'],['appointments','📅 Appointments'],['physio','✚ Physio'],['billing','🧾 Billing'],['pharmacy','💊 Pharmacy / Inventory'],['lab','🔬 Lab'],['expenses','💸 Expenses'],['reports','📊 Reports'],['staff','👥 Staff'],['settings','⚙ Settings']];
let role=null,view='dashboard',query='';
const ui={preset:'month',from:offset(-30),to:today(),apptMode:'daily',apptAnchor:today(),
  invFilter:'All',physioPatient:1,report:{type:'invoices',from:offset(-90),to:today(),q:'',sort:'date-desc',page:1}};
const can=v=>!!role&&PERMS[role].views.includes(v);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const pname=id=>(db.patients.find(p=>p.id==id)||{}).name||'—';
const sname=id=>(db.staff.find(p=>p.id==id)||{}).name||'—';
const money=n=>'NPR '+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
function toast(m){const t=document.createElement('div');t.className='toast';t.textContent=m;document.body.appendChild(t);setTimeout(()=>t.remove(),2800)}
function guard(v){if(can(v))return true;toast('⛔ '+(role||'')+' cannot access '+v+' in this demo');return false}
function go(v){if(!guard(v)){view='dashboard';render();return}view=v;render()}
const head=(t,s,btn='')=>`<div class="page-head"><div><h1>${t}</h1><p class="subtitle">${s}</p></div><div class="page-actions">${btn}</div></div>`;
function badge(s){const ok=['Confirmed','Paid','Completed','Checked-in','Present','Approved','Signed (demo)','In'];
  const warn=['Pending','Partial','Low stock','Expiring soon','Late'];const bad=['Cancelled','No-show','Unpaid','Expired','Out of stock','Absent','Rejected'];
  return `<span class="badge ${ok.includes(s)?'badge-success':warn.includes(s)?'badge-warning':bad.includes(s)?'badge-danger':'badge-info'}">${esc(s)}</span>`}
function table(h,rows){return rows.length?`<div class="table-wrap"><table class="data"><thead><tr>${h.map(x=>`<th>${x}</th>`).join('')}</tr></thead><tbody>${rows.map(r=>`<tr>${r.map(c=>`<td>${c}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`:'<div class="empty-state">No records yet.</div>'}
const stat=(label,value,sub,goView,cls='')=>`<button type="button" class="stat-card clickable ${cls}" data-go="${goView}" title="Open ${goView}"><div class="stat-label">${label}</div><div class="stat-value">${value}</div><div class="stat-sub">${sub}</div></button>`;
/* SVG charts (no library) */
function barChart(items){const max=Math.max(...items.map(i=>i.value),1);const w=560,h=190,bw=w/Math.max(items.length,1);
  return `<svg viewBox="0 0 ${w} ${h+28}" class="chart" role="img" aria-label="Bar chart">${items.map((it,i)=>{
    const bh=Math.max(3,(h-30)*it.value/max);return `<rect x="${i*bw+6}" y="${h-bh}" width="${Math.max(8,bw-12)}" height="${bh}" rx="5" fill="var(--teal)"><title>${esc(it.label)}: ${it.value}</title></rect>
    <text x="${i*bw+bw/2}" y="${h-bh-5}" text-anchor="middle" font-size="11" fill="var(--muted)">${it.short??it.value}</text>
    <text x="${i*bw+bw/2}" y="${h+16}" text-anchor="middle" font-size="11" fill="var(--muted)">${esc(it.label)}</text>`}).join('')}</svg>`}
function donut(items){const total=items.reduce((a,i)=>a+i.value,0)||1;let acc=0;const cols=['#0e9594','#0b4f7c','#e8a33d','#e4572e','#178a4c','#7c5cbf'];
  const arcs=items.map((it,i)=>{const a0=acc/total*2*Math.PI-Math.PI/2;acc+=it.value;const a1=acc/total*2*Math.PI-Math.PI/2;
    const x0=90+70*Math.cos(a0),y0=90+70*Math.sin(a0),x1=90+70*Math.cos(a1),y1=90+70*Math.sin(a1);
    return it.value?`<path d="M${x0} ${y0} A70 70 0 ${a1-a0>Math.PI?1:0} 1 ${x1} ${y1}" fill="none" stroke="${cols[i%6]}" stroke-width="26"><title>${esc(it.label)}: ${it.value}</title></path>`:''}).join('');
  return `<div class="donut-wrap"><svg viewBox="0 0 180 180" class="chart donut">${arcs}<text x="90" y="96" text-anchor="middle" font-size="20" font-weight="700" fill="var(--text)">${total===1&&!items.some(i=>i.value)?0:items.reduce((a,i)=>a+i.value,0)}</text></svg>
  <ul class="legend">${items.map((it,i)=>`<li><span style="background:${cols[i%6]}"></span>${esc(it.label)} — <b>${it.value}</b></li>`).join('')}</ul></div>`}
function lineChart(points,label){if(points.length<2)return '<div class="empty-state">Record at least 2 sessions to see the recovery graph.</div>';
  const w=560,h=200,max=10;const xy=points.map((p,i)=>[40+i*(w-70)/(points.length-1),h-30-(p.value/max)*(h-60)]);
  return `<svg viewBox="0 0 ${w} ${h}" class="chart" role="img" aria-label="${esc(label)}">
  ${[0,5,10].map(v=>`<line x1="40" x2="${w-20}" y1="${h-30-v/max*(h-60)}" y2="${h-30-v/max*(h-60)}" stroke="var(--border)"/><text x="8" y="${h-26-v/max*(h-60)}" font-size="11" fill="var(--muted)">${v}</text>`).join('')}
  <polyline fill="none" stroke="var(--teal)" stroke-width="3" points="${xy.map(p=>p.join(',')).join(' ')}"/>
  ${xy.map((p,i)=>`<circle cx="${p[0]}" cy="${p[1]}" r="5" fill="var(--blue)"><title>${esc(points[i].label)}: pain ${points[i].value}/10</title></circle>
  <text x="${p[0]}" y="${h-8}" text-anchor="middle" font-size="10" fill="var(--muted)">${esc(points[i].label.slice(5))}</text>`).join('')}</svg>`}
function applyTheme(){if(typeof document==='undefined')return;
  document.documentElement.dataset.theme=db.settings.theme==='dark'?'dark':'light';
  document.documentElement.style.setProperty('--teal',db.settings.accent||'#0e9594')}
function range(){return dateRangeFor(ui.preset,{from:ui.from,to:ui.to})}
function paymentsIn(r){const out=[];db.invoices.forEach(i=>(i.payments||[]).forEach(p=>{if(inRange(p.date,r))out.push({...p,invoiceId:i.id,patientId:i.patientId})}));return out}
function render(){
  applyTheme();const app=document.getElementById('app');
  if(!role){app.innerHTML=`<div class="login-wrap"><div class="login-card">
    <img src="assets/logo.svg" width="58" height="58" alt=""><h1>${esc(db.settings.clinic.split(' ')[0].toUpperCase())}</h1>
    <p class="muted">Clinic Management Software — <b>Demo Preview</b><br>Fictional DEMO data. Real software is PHP/MySQL.</p>
    <p><b>Choose a demo role:</b></p><div class="role-grid">
    ${Object.keys(PERMS).map(r=>`<button class="role-btn" data-role="${esc(r)}"><b>${PERMS[r].label}</b><br><small>${PERMS[r].desc}</small></button>`).join('')}</div>
    <button class="btn btn-primary" id="loginBtn" style="width:100%;justify-content:center" disabled>Select role to enter demo</button>
    <p class="small muted">No password needed for demo. Data saves in this browser only.</p></div></div>`;
    let sel=null;app.querySelectorAll('[data-role]').forEach(b=>b.onclick=()=>{sel=b.dataset.role;
      app.querySelectorAll('.role-btn').forEach(x=>x.classList.toggle('sel',x===b));
      const l=document.getElementById('loginBtn');l.disabled=false;l.textContent='Enter as '+sel});
    document.getElementById('loginBtn').onclick=()=>{role=sel;render()};return}
  const views={dashboard,patients,appointments,physio,billing,pharmacy,lab,expenses,reports,staff,settings};
  if(!can(view))view='dashboard';
  const alerts=db.inventory.flatMap(i=>stockStatus(i).map(a=>({i,a})));
  app.innerHTML=`<div class="demo-banner">🧪 <b>DEMO preview</b> — fictional data only. Real HEALWELL software is PHP/MySQL. <button class="btn btn-sm btn-ghost" id="resetBtn">Reset demo data</button></div>
  <div class="app-shell"><aside class="sidebar" id="sidebar"><a class="brand" href="#"><img src="assets/logo.svg" width="38" height="38" alt=""><span class="brand-text"><strong>HEALWELL</strong><small>Clinic Management</small></span></a>
  <nav class="sidebar-nav">${NAV.filter(([v])=>can(v)).map(([v,l])=>`<a href="#" class="nav-link ${view===v?'active':''}" data-view="${v}">${l}${v==='pharmacy'&&alerts.length?` <span class="nav-badge">${alerts.length}</span>`:''}</a>`).join('')}</nav>
  <div class="sidebar-foot">${esc(db.settings.clinic)}<br><span>${esc(db.settings.address)}</span></div></aside>
  <div class="main-wrap"><header class="topbar"><button class="icon-btn" id="menuBtn" aria-label="Menu">☰</button>
  <div class="global-search"><input id="q" placeholder="${can('patients')?'Search patients…':'Patient search not available for this role'}" value="${esc(query)}" ${can('patients')?'':'disabled'}></div>
  <div class="topbar-actions"><button class="btn btn-ghost btn-sm" id="themeBtn" title="Toggle light/dark">${db.settings.theme==='dark'?'☀ Light':'🌙 Dark'}</button>
  <span class="avatar">${esc(role[0])}</span><b>${PERMS[role].label}</b>
  <select id="roleSwitch" title="Switch demo role">${Object.keys(PERMS).map(r=>`<option ${r===role?'selected':''}>${esc(r)}</option>`).join('')}</select>
  <button class="btn btn-ghost btn-sm" id="logoutBtn">Logout</button></div></header>
  <main class="content" id="content">${views[view]()}</main>
  <footer class="app-footer"><span>HEALWELL DEMO preview — fictional data</span><span>${today()}</span></footer></div></div>`;
  app.querySelectorAll('[data-view]').forEach(a=>a.onclick=e=>{e.preventDefault();go(a.dataset.view)});
  document.getElementById('logoutBtn').onclick=()=>{role=null;view='dashboard';render()};
  document.getElementById('roleSwitch').onchange=e=>{role=e.target.value;view='dashboard';render();toast('Now viewing as '+PERMS[role].label)};
  document.getElementById('resetBtn').onclick=()=>{if(confirm('Reset DEMO data to seed?')){db=seed();save();render();toast('Demo reset')}};
  document.getElementById('menuBtn').onclick=()=>document.getElementById('sidebar').classList.toggle('open');
  document.getElementById('themeBtn').onclick=()=>{db.settings.theme=db.settings.theme==='dark'?'light':'dark';save();render()};
  const q=document.getElementById('q');q.oninput=()=>{query=q.value;if(can('patients')){view='patients';render();
    const n=document.getElementById('q');n.focus();n.setSelectionRange(n.value.length,n.value.length)}};
  bind();
}
function filterBar(){const r=range();
  return `<section class="card filter-bar"><div class="preset-row" role="group" aria-label="Date filter">
  ${[['today','Today'],['yesterday','Yesterday'],['week','Week'],['month','Month'],['year','Year'],['custom','Custom']].map(([k,l])=>
    `<button class="btn btn-sm ${ui.preset===k?'btn-primary':'btn-ghost'}" data-preset="${k}">${l}</button>`).join('')}
  <span class="muted small">${r.label}: ${r.from} → ${r.to}</span></div>
  ${ui.preset==='custom'?`<div class="custom-row"><label>From <input type="date" id="dashFrom" value="${ui.from}"></label>
  <label>To <input type="date" id="dashTo" value="${ui.to}"></label><button class="btn btn-sm btn-teal" id="dashApply">Apply</button></div>`:''}</section>`}
function dashboard(){
  const r=range(),appts=db.appointments.filter(a=>inRange(a.date,r));
  const pays=paymentsIn(r),collected=pays.reduce((a,p)=>a+p.amount,0);
  const due=db.invoices.reduce((a,i)=>a+Math.max(0,i.total-i.paid),0);
  const exp=db.expenses.filter(e=>inRange(e.date,r)).reduce((a,e)=>a+e.amount,0);
  const newP=db.patients.filter(p=>inRange(p.created,r)).length;
  const sessions=db.physioSessions.filter(s=>inRange(s.date,r)).length;
  const low=db.inventory.filter(i=>stockStatus(i).length).length;
  const labPend=db.labTests.filter(t=>t.status==='Pending').length;
  const todays=db.appointments.filter(a=>a.date===today()).sort((a,b)=>a.time.localeCompare(b.time));
  const byRole={
   Admin:[stat('Patients',db.patients.length,newP+' new in range','patients'),
     stat('Appointments',appts.length,r.label,'appointments','blue'),
     stat('Collected',money(collected),'due '+money(due),'billing','green'),
     stat('Expenses',money(exp),'net '+money(collected-exp),'expenses','amber'),
     stat('Physio sessions',sessions,'in range','physio'),
     stat('Stock alerts',low,'low / expiry','pharmacy','red')],
   Doctor:[stat("Today's patients",todays.length,'appointments today','appointments','blue'),
     stat('Appointments',appts.length,r.label,'appointments'),
     stat('Active treatments',db.treatments.filter(t=>t.sessionsDone<t.sessionsTotal).length,'plans in progress','physio','green'),
     stat('Sessions',sessions,'in range','physio','amber'),
     stat('Lab pending',labPend,'awaiting result','lab')],
   Receptionist:[stat("Today's bookings",todays.length,'appointments today','appointments','blue'),
     stat('Patients',db.patients.length,newP+' new in range','patients'),
     stat('Payment due',money(due),'to collect','billing','amber'),
     stat('Checked in',todays.filter(a=>['Checked-in','Completed'].includes(a.status)).length,'today','appointments','green')],
   Accountant:[stat('Collected',money(collected),r.label,'billing','green'),
     stat('Outstanding due',money(due),'all invoices','billing','amber'),
     stat('Expenses',money(exp),r.label,'expenses','red'),
     stat('Net',money(collected-exp),'collected − expenses','reports','blue')],
   'Lab Technician':[stat('Lab pending',labPend,'awaiting result','lab','amber'),
     stat('Lab completed',db.labTests.filter(t=>t.status==='Completed'&&inRange(t.date,r)).length,'in range','lab','green'),
     stat('Patients',db.patients.length,'registered (demo)','patients')],
   Pharmacist:[stat('Stock alerts',low,'low / expiry / out','pharmacy','red'),
     stat('Medicines',db.inventory.filter(i=>i.type==='Medicine').length,'items','pharmacy'),
     stat('Equipment',db.inventory.filter(i=>i.type==='Equipment').length,'items','pharmacy','blue'),
     stat('Suppliers',db.suppliers.length,'listed','pharmacy','green')],
   Staff:[stat("Today's schedule",todays.length,'appointments today','appointments','blue'),
     stat('Present today',db.attendance.filter(a=>a.date===today()&&a.status==='Present').length,'staff marked','staff','green'),
     stat('Leave pending',db.leaves.filter(l=>l.status==='Pending').length,'requests','staff','amber')]};
  // Collections chart: bucket by day (cap 14 buckets)
  const days=[];for(let d=r.from;d<=r.to&&days.length<366;d=addDays(d,1))days.push(d);
  const step=Math.max(1,Math.ceil(days.length/14));const buckets=[];
  for(let i=0;i<days.length;i+=step){const chunk=days.slice(i,i+step);
    buckets.push({label:chunk[0].slice(5),value:pays.filter(p=>chunk.includes(p.date)).reduce((a,p)=>a+p.amount,0)})}
  buckets.forEach(b=>b.short=b.value>=1000?Math.round(b.value/100)/10+'k':b.value);
  const statusItems=['Confirmed','Pending','Checked-in','Completed','Cancelled','No-show']
    .map(s=>({label:s,value:appts.filter(a=>a.status===s).length})).filter(x=>x.value);
  const showMoney=['Admin','Accountant'].includes(role);
  return head(PERMS[role].label+' Dashboard','DEMO data · click any card to open that module')+filterBar()+
  `<div class="stat-grid">${(byRole[role]||byRole.Admin).join('')}</div>
  <div class="grid-2">
   ${showMoney?`<section class="card"><h2>Collections — ${r.label}</h2>${barChart(buckets)}</section>`
     :`<section class="card"><h2>Appointments by day — ${r.label}</h2>${barChart(days.slice(-14).map(d=>({label:d.slice(5),value:db.appointments.filter(a=>a.date===d).length})))}</section>`}
   <section class="card"><h2>Appointment status — ${r.label}</h2>${statusItems.length?donut(statusItems):'<div class="empty-state">No appointments in range.</div>'}</section>
  </div>
  <section class="card"><h2>Today's schedule</h2>${table(['Time','Patient','Doctor','Room','Service','Status'],
    todays.map(a=>[a.time,esc(pname(a.patientId)),esc(a.doctor),esc(a.room),esc(a.service),badge(a.status)]))}</section>
  <p class="muted small">${PERMS[role].desc} Hidden modules are blocked by permission guards, not just hidden in the menu.</p>`;
}

/* ---------- Patients ---------- */
function patients(){
  const clinical=['Admin','Doctor'].includes(role);
  const list=db.patients.filter(p=>(p.name+p.phone+p.code+(clinical?p.condition:'')).toLowerCase().includes(query.toLowerCase()));
  const canAdd=['Admin','Receptionist'].includes(role);
  return head('Patients','DEMO patients — fictional',canAdd?`<button class="btn btn-primary" data-add="patient">+ Add patient</button>`:'')+
  `<section class="card">${table(['ID','Name','Phone','Age','Gender',...(clinical?['Condition']:[]),'Consent',''],
   list.map(p=>[esc(p.code),`<b>${esc(p.name)}</b>`,esc(p.phone),p.age,esc(p.gender),...(clinical?[esc(p.condition)]:[]),badge(p.consent),
   `<div class="row-actions"><button class="btn btn-sm" data-timeline="${p.id}">Timeline</button>
    <button class="btn btn-sm" data-qr="${p.id}">QR</button>
    ${['Admin','Receptionist'].includes(role)?`<button class="btn btn-sm btn-teal" data-card="${p.id}">💳 Card</button>`:''}
    <button class="btn btn-sm" data-consent="${p.id}">Consent</button>
    ${clinical?`<button class="btn btn-sm" data-discharge="${p.id}">Discharge</button>`:''}
    ${role==='Admin'?`<button class="btn btn-sm btn-danger" data-del-patient="${p.id}">Delete</button>`:''}</div>`]))}</section>`;
}
function timeline(id){
  const p=db.patients.find(x=>x.id===id);if(!p)return;
  const ev=[];
  ev.push({date:p.created,icon:'🆕',text:'Registered · '+p.code+' · consent: '+p.consent});
  db.appointments.filter(a=>a.patientId===id).forEach(a=>ev.push({date:a.date,icon:'📅',text:`${a.time} ${a.service} with ${a.doctor} (${a.room}) — ${a.status}`}));
  db.assessments.filter(a=>a.patientId===id).forEach(a=>ev.push({date:a.date,icon:'📋',text:`Assessment: pain ${a.pain}/10, ${a.location} — ${a.diagnosis}`}));
  db.physioSessions.filter(s=>s.patientId===id).forEach(s=>ev.push({date:s.date,icon:'✚',text:`Session: pain ${s.painBefore}→${s.painAfter}/10 · ${s.note}`}));
  db.labTests.filter(t=>t.patientId===id).forEach(t=>ev.push({date:t.date,icon:'🔬',text:`Lab: ${t.test} — ${t.status}${t.result?' · '+t.result:''}`}));
  if(['Admin','Receptionist','Accountant'].includes(role))
    db.invoices.filter(i=>i.patientId===id).forEach(i=>ev.push({date:i.date,icon:'🧾',text:`Invoice INV-${i.id} ${i.service}: ${money(i.total)} (paid ${money(i.paid)})`}));
  ev.sort((a,b)=>b.date.localeCompare(a.date));
  showModal('Patient timeline — '+p.name,
   `<p><b>${esc(p.code)}</b> · ${p.age} · ${esc(p.gender)} · ${esc(p.phone)} · Blood ${esc(p.blood)}</p>
    <ul class="timeline">${ev.map(e=>`<li><span class="tl-date">${e.date}</span><span>${e.icon} ${esc(e.text)}</span></li>`).join('')}</ul>`);
}
function showQR(id){
  const p=db.patients.find(x=>x.id===id);if(!p)return;
  // NOTE: QR image comes from api.qrserver.com (needs internet). Inline QR generation
  // would need a bundled QR library; the patient code below is the offline fallback.
  showModal('Patient QR — '+p.name,
   `<div style="text-align:center"><img src="${qrUrl(p)}" width="220" height="220" alt="Patient QR code"
     onerror="this.outerHTML='<p class=muted>QR image needs internet in this demo.</p>'">
    <p><b>${esc(p.code)}</b> · ${esc(p.name)} · ${esc(p.phone)}</p>
    <p class="muted small">Scan shows patient ID details (demo). QR via api.qrserver.com — offline fallback is the printed code.</p></div>`);
}
function genericDoc(title,pt,bodyHtml){
  return `<div class="hw-letterhead"><img class="hw-watermark" src="assets/healwell-logo.svg" alt="">
  <div class="hw-lh-head"><img class="hw-lh-logo" src="assets/healwell-logo.svg" alt="">
  <div class="hw-lh-divider"></div><div class="hw-lh-title"><h1>HEALWELL</h1><p>${esc(db.settings.tagline||'HEALTHCARE PVT LTD')}</p></div>
  <div class="hw-lh-contact"><div><b>⌖</b>${esc(db.settings.address)}</div><div><b>☎</b>${esc(db.settings.phone)}</div><div><b>✉</b>${esc(db.settings.email||'')}</div></div></div>
  <div class="hw-lh-pan">Pan No.:- ${esc(db.settings.pan||'')}</div><div class="hw-lh-rule"></div>
  <div class="hw-lh-meta"><div>Patient: <span>${esc(pt.name)} (${esc(pt.code||'')})</span></div><div>Date: <span>${today()}</span></div></div>
  <div class="hw-lh-body"><h2>${esc(title)}</h2>${bodyHtml}
  <div class="hw-sign"><div>Patient / guardian signature</div><div>Authorized signature (HealWell)</div></div></div>${HW_WAVE}</div>`;
}
function printDoc(title,pt,body){
  const html=genericDoc(title,pt,body);
  const bg=showModal(title+' — print preview',`<div style="overflow:auto;max-height:62vh;background:#e9efec;padding:14px">${html}</div>`,
   `<button class="btn btn-primary" id="docPrint">🖨 Print / Save PDF</button>`);
  bg.querySelector('#docPrint').onclick=()=>doPrint(html,false);
}
function consentDoc(p){printDoc('CONSENT FORM',p,
  `<p>I, <b>${esc(p.name)}</b> (${p.age}, ${esc(p.gender)}), confirm that the proposed physiotherapy / treatment
   for <b>${esc(p.condition)}</b> has been explained to me, including benefits, risks and alternatives.</p>
   <p>I consent to treatment, clinical photography for records, and storage of my health records by
   ${esc(db.settings.clinic)}. Emergency contact: ${esc(p.emergency)}.</p>
   <p class="muted">DEMO document — fictional data, not a legal form.</p>`)}
function dischargeDoc(p){
  const ts=db.treatments.filter(t=>t.patientId===p.id);
  const ss=db.physioSessions.filter(s=>s.patientId===p.id);
  const last=ss[ss.length-1];
  printDoc('DISCHARGE SUMMARY',p,
  `<p><b>Condition:</b> ${esc(p.condition)} &nbsp;·&nbsp; <b>Blood:</b> ${esc(p.blood)} &nbsp;·&nbsp; <b>Phone:</b> ${esc(p.phone)}</p>
   ${ts.map(t=>`<p><b>${esc(t.service)}:</b> ${t.sessionsDone}/${t.sessionsTotal} sessions · Goal: ${esc(t.goal||'—')} · ${esc(t.note)}</p>`).join('')||'<p>No treatment plan recorded.</p>'}
   <p><b>Sessions recorded:</b> ${ss.length}${last?` · Latest pain after session: ${last.painAfter}/10 (${last.date})`:''}</p>
   <p><b>Home advice (demo):</b> continue prescribed exercises, posture care, return if pain worsens.</p>
   <p class="muted">DEMO document — fictional data.</p>`);
}
/* ---------- Physio ---------- */
function physio(){
  const pid=+ui.physioPatient;
  const ss=db.physioSessions.filter(s=>s.patientId===pid).slice().sort((a,b)=>a.date.localeCompare(b.date));
  const canEdit=['Admin','Doctor'].includes(role);
  return head('Physiotherapy','Assessments, treatment plans, sessions & recovery (DEMO)',
    canEdit?`<button class="btn btn-primary" data-add="assessment">+ Initial assessment</button>
    <button class="btn btn-teal" data-add="treatment">+ Treatment plan</button>
    <button class="btn btn-ghost" data-add="session">+ Record session</button>`:'')+
  `<section class="card"><h2>Recovery progress — pain after session</h2>
   <div class="field" style="max-width:320px"><label>Patient</label>
   <select id="physioPatient">${db.patients.map(p=>`<option value="${p.id}" ${p.id===pid?'selected':''}>${esc(p.name)}</option>`).join('')}</select></div>
   ${lineChart(ss.map(s=>({label:s.date,value:+s.painAfter})),'Pain recovery graph')}
   ${table(['Date','Pain before','Pain after','Therapist','Note'],ss.map(s=>[s.date,s.painBefore+'/10',s.painAfter+'/10',esc(s.therapist||''),esc(s.note)]))}</section>
  <div class="grid-2"><section class="card"><h2>Initial assessments</h2>
   ${db.assessments.map(a=>`<div class="mini"><b>${esc(pname(a.patientId))}</b> · ${a.date} · Pain <b>${a.pain}/10</b> (${esc(a.location)}, ${esc(a.duration)})<br>
    ROM: ${esc(a.rom)} · Strength: ${esc(a.strength)} · Posture: ${esc(a.posture)}<br>
    Diagnosis: ${esc(a.diagnosis)}<br><span class="muted">Goals: ${esc(a.goals)}</span></div>`).join('')||'<div class="empty-state">No assessments.</div>'}</section>
  <section class="card"><h2>Treatment plans</h2>
   ${db.treatments.map(t=>`<div class="mini"><b>${esc(t.service)}</b> — ${esc(pname(t.patientId))}<br>
    <span class="muted">${esc(t.note)}${t.goal?' · Goal: '+esc(t.goal):''}${t.frequency?' · '+esc(t.frequency):''}</span>
    <div class="bar-row"><span>Sessions</span><div class="bar-track"><div class="bar-fill" style="width:${Math.round(t.sessionsDone/Math.max(1,t.sessionsTotal)*100)}%"></div></div><b>${t.sessionsDone}/${t.sessionsTotal}</b></div>
    ${canEdit?`<button class="btn btn-teal btn-sm" data-session-plan="${t.id}">Record session</button>`:''}</div>`).join('')||'<div class="empty-state">No plans.</div>'}</section></div>`;
}
/* ---------- Appointments ---------- */
function apptActions(a){
  const front=['Admin','Receptionist'].includes(role),clin=['Admin','Doctor'].includes(role);
  if(['Cancelled','No-show','Completed'].includes(a.status))
    return role==='Admin'?`<button class="btn btn-sm btn-danger" data-del-appt="${a.id}">Delete</button>`:'';
  return `<div class="row-actions">
   ${front&&a.status!=='Checked-in'?`<button class="btn btn-sm btn-teal" data-checkin="${a.id}">Check in</button>`:''}
   ${clin?`<button class="btn btn-sm" data-complete-appt="${a.id}">Complete</button>`:''}
   ${front?`<button class="btn btn-sm" data-reschedule="${a.id}">Reschedule</button>
   <button class="btn btn-sm" data-noshow="${a.id}">No-show</button>
   <button class="btn btn-sm btn-danger" data-cancel-appt="${a.id}">Cancel</button>`:''}
   ${role==='Admin'?`<button class="btn btn-sm btn-danger" data-del-appt="${a.id}">Delete</button>`:''}</div>`;
}
function appointments(){
  const anchor=ui.apptAnchor,mode=ui.apptMode;
  const front=['Admin','Receptionist'].includes(role);
  let body='';
  if(mode==='daily'){
    const rows=db.appointments.filter(a=>a.date===anchor).sort((a,b)=>a.time.localeCompare(b.time));
    body=`<section class="card"><h2>Daily — ${anchor}</h2>${table(['Time','Patient','Doctor','Room','Service','Status',''],
      rows.map(a=>[a.time+' ('+(a.duration||30)+'m)',esc(pname(a.patientId)),esc(a.doctor),esc(a.room),esc(a.service),badge(a.status),apptActions(a)]))}</section>`;
  }else if(mode==='weekly'){
    const dow=(parseDate(anchor).getDay()+6)%7,mon=addDays(anchor,-dow);
    body=`<section class="card"><h2>Weekly — ${mon} → ${addDays(mon,6)}</h2><div class="week-grid">
    ${Array.from({length:7},(_,i)=>{const d=addDays(mon,i);
      const rows=db.appointments.filter(a=>a.date===d).sort((a,b)=>a.time.localeCompare(b.time));
      return `<div class="week-day ${d===today()?'today':''}"><h4>${['Mon','Tue','Wed','Thu','Fri','Sat','Sun'][i]} ${d.slice(5)}</h4>
      ${rows.map(a=>`<span class="week-appt ${a.status==='Cancelled'?'cancelled':''}"><b>${a.time}</b> ${esc(pname(a.patientId))}<br>${esc(a.service)} · ${esc(a.room)}<br>${badge(a.status)}</span>`).join('')||'<span class="muted small">—</span>'}</div>`}).join('')}</div></section>`;
  }else{
    const d0=parseDate(anchor),y=d0.getFullYear(),m=d0.getMonth();
    const first=fmtDate(new Date(y,m,1)),startDow=(parseDate(first).getDay()+6)%7;
    const cells=Array.from({length:42},(_,i)=>addDays(first,i-startDow));
    body=`<section class="card"><h2>Monthly — ${first.slice(0,7)}</h2><div class="month-grid">
    ${['Mon','Tue','Wed','Thu','Fri','Sat','Sun'].map(x=>`<div class="month-head">${x}</div>`).join('')}
    ${cells.map(d=>{const rows=db.appointments.filter(a=>a.date===d);
      return `<button type="button" class="month-cell ${d.slice(0,7)!==first.slice(0,7)?'dim':''} ${d===today()?'today':''}" data-appt-day="${d}">
      <b>${+d.slice(8)}</b>${rows.slice(0,3).map(a=>`<span>${a.time} ${esc(pname(a.patientId).replace('Demo ',''))}</span>`).join('')}
      ${rows.length>3?`<span class="muted">+${rows.length-3} more</span>`:''}</button>`}).join('')}</div>
    <p class="muted small">Tap a day to open its daily view with actions.</p></section>`;
  }
  return head('Appointments','Doctor + room conflict detection · slot '+db.settings.slot+' min (DEMO)',
    front?`<button class="btn btn-primary" data-add="appointment">+ Book appointment</button>`:'')+
  `<section class="card filter-bar"><div class="preset-row">
    ${[['daily','Daily'],['weekly','Weekly'],['monthly','Monthly']].map(([k,l])=>
      `<button class="btn btn-sm ${mode===k?'btn-primary':'btn-ghost'}" data-appt-mode="${k}">${l}</button>`).join('')}
    <button class="btn btn-sm btn-ghost" data-appt-nav="-1">← Prev</button>
    <button class="btn btn-sm btn-ghost" data-appt-nav="0">Today</button>
    <button class="btn btn-sm btn-ghost" data-appt-nav="1">Next →</button>
    <input type="date" id="apptAnchor" value="${anchor}" aria-label="Calendar date"></div></section>`+body;
}

/* ---------- Billing / expenses ---------- */
function billing(){
  const canCreate=['Admin','Receptionist','Accountant'].includes(role);
  return head('Billing','Discount & tax from Settings · Cash / eSewa / Khalti / Fonepay / Bank (DEMO)',
   canCreate?`<button class="btn btn-primary" data-add="invoice">+ New invoice</button>`:'')+
  `<section class="card">${table(['#','Date','Patient','Service','Subtotal','Disc','Tax','Total','Paid','Due','Status',''],
   db.invoices.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(i=>{
    const c=invoiceCalc(i.subtotal??i.total,i.discountPct,i.taxPct),due=Math.max(0,i.total-i.paid);
    const st=due<=0?'Paid':i.paid>0?'Partial':'Unpaid';
    const methods=[...new Set((i.payments||[]).map(p=>p.method))].join(', ');
    return['INV-'+i.id,i.date,esc(pname(i.patientId)),esc(i.service),money(c.subtotal),
     (i.discountPct||0)+'%',''+(i.taxPct||0)+'%',money(i.total),money(i.paid)+(methods?`<br><small class="muted">${esc(methods)}</small>`:''),money(due),badge(st),
     `<div class="row-actions">${due>0&&['Admin','Receptionist','Accountant'].includes(role)?`<button class="btn btn-sm btn-teal" data-pay="${i.id}">Collect</button>`:''}
      <button class="btn btn-sm" data-print="${i.id}">🖨 Bill</button></div>`]}))}</section>`;
}
function expenses(){
  return head('Expenses','DEMO clinic expenses',`<button class="btn btn-primary" data-add="expense">+ Add expense</button>`)+
  `<section class="card">${table(['Date','Title','Category','Amount',''],
   db.expenses.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(e=>[e.date,esc(e.title),esc(e.category||'General'),money(e.amount),
   `<button class="btn btn-sm btn-danger" data-del-exp="${e.id}">Delete</button>`]))}
  <p><b>Total: ${money(db.expenses.reduce((a,e)=>a+e.amount,0))}</b></p></section>`;
}
/* ---------- Pharmacy / inventory ---------- */
function pharmacy(){
  const alerts=db.inventory.flatMap(i=>stockStatus(i).map(a=>({i,a})));
  const list=db.inventory.filter(i=>ui.invFilter==='All'||i.type===ui.invFilter);
  return head('Pharmacy / Inventory','Medicines & equipment, stock in/out, expiry & low-stock alerts (DEMO)',
   `<button class="btn btn-primary" data-add="inventory">+ Add item</button>
    <button class="btn btn-ghost" data-add="supplier">+ Supplier</button>`)+
  (alerts.length?`<div class="alert alert-warning">⚠ <b>${alerts.length} stock alert(s):</b> ${
    alerts.map(({i,a})=>esc(i.name)+' — '+a).join(' · ')}</div>`:'<div class="alert alert-success">✓ No stock alerts.</div>')+
  `<section class="card"><div class="preset-row" style="margin-bottom:12px">
   ${['All','Medicine','Equipment'].map(f=>`<button class="btn btn-sm ${ui.invFilter===f?'btn-primary':'btn-ghost'}" data-inv-filter="${f}">${f}</button>`).join('')}</div>
  ${table(['Item','Type','SKU','Qty','Reorder','Expiry','Supplier','Price','Alerts',''],
   list.map(i=>[`<b>${esc(i.name)}</b>`,esc(i.type),esc(i.sku||''),(i.qty)+' '+esc(i.unit||''),i.reorder,i.expiry||'—',
    esc(i.supplier||''),money(i.price),stockStatus(i).map(badge).join(' ')||badge('OK'),
    `<div class="row-actions"><button class="btn btn-sm btn-teal" data-stock-in="${i.id}">Stock in</button>
     <button class="btn btn-sm" data-stock-out="${i.id}">Stock out</button>
     <button class="btn btn-sm" data-edit-item="${i.id}">Edit</button>
     <button class="btn btn-sm btn-danger" data-del-item="${i.id}">Delete</button></div>`]))}</section>
  <div class="grid-2"><section class="card"><h2>Suppliers</h2>
   ${table(['Name','Phone','Address'],db.suppliers.map(s=>[`<b>${esc(s.name)}</b>`,esc(s.phone),esc(s.address||'')]))}</section>
  <section class="card"><h2>Recent stock moves</h2>
   ${table(['Date','Item','Kind','Qty','Note'],db.stockMoves.slice().sort((a,b)=>b.date.localeCompare(a.date)).slice(0,10)
     .map(m=>[m.date,esc((db.inventory.find(i=>i.id===m.itemId)||{}).name||'—'),badge(m.kind),m.qty,esc(m.note||'')]))}</section></div>`;
}
/* ---------- Lab ---------- */
function lab(){
  const canEdit=['Admin','Lab Technician'].includes(role);
  return head('Laboratory','DEMO lab tests',canEdit?`<button class="btn btn-primary" data-add="lab">+ Add test</button>`:'')+
  `<section class="card">${table(['Date','Patient','Test','Status','Result',''],
   db.labTests.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(t=>[t.date,esc(pname(t.patientId)),esc(t.test),badge(t.status),esc(t.result||'—'),
   canEdit&&t.status!=='Completed'?`<button class="btn btn-sm btn-teal" data-lab-result="${t.id}">Enter result</button>`:'']))}</section>`;
}
/* ---------- Reports ---------- */
function reportRows(){
  const r=ui.report;let head,rows;
  if(r.type==='invoices'){head=['Date','Invoice','Patient','Service','Total','Paid','Due','Methods'];
    rows=db.invoices.map(i=>[i.date,'INV-'+i.id,pname(i.patientId),i.service,i.total,i.paid,Math.max(0,i.total-i.paid),
      [...new Set((i.payments||[]).map(p=>p.method))].join('/')]);}
  else if(r.type==='appointments'){head=['Date','Time','Patient','Doctor','Room','Service','Status'];
    rows=db.appointments.map(a=>[a.date,a.time,pname(a.patientId),a.doctor,a.room,a.service,a.status]);}
  else if(r.type==='patients'){head=['Registered','Code','Name','Phone','Age','Gender','Condition'];
    rows=db.patients.map(p=>[p.created,p.code,p.name,p.phone,p.age,p.gender,p.condition]);}
  else if(r.type==='expenses'){head=['Date','Title','Category','Amount'];
    rows=db.expenses.map(e=>[e.date,e.title,e.category||'General',e.amount]);}
  else if(r.type==='inventory'){head=['Item','Type','SKU','Qty','Expiry','Supplier','Alerts'];
    rows=db.inventory.map(i=>[today(),i.name,i.type,i.sku,i.qty,i.expiry||'',i.supplier,stockStatus(i).join('/')]).map(x=>x.slice(1));}
  else{head=['Date','Patient','Pain before','Pain after','Therapist','Note'];
    rows=db.physioSessions.map(s=>[s.date,pname(s.patientId),s.painBefore,s.painAfter,s.therapist||'',s.note]);}
  const dateIdx=r.type==='inventory'?-1:0;
  rows=rows.filter(row=>(dateIdx<0||(row[0]>=r.from&&row[0]<=r.to))&&
    row.join(' ').toLowerCase().includes(r.q.toLowerCase()));
  const amtIdx=head.findIndex(h=>['Total','Amount','Qty'].includes(h));
  rows.sort((a,b)=>{
    if(r.sort==='date-asc')return String(a[0]).localeCompare(String(b[0]));
    if(r.sort==='amount-desc'&&amtIdx>=0)return (+b[amtIdx]||0)-(+a[amtIdx]||0);
    if(r.sort==='amount-asc'&&amtIdx>=0)return (+a[amtIdx]||0)-(+b[amtIdx]||0);
    if(r.sort==='name')return String(a[2]||a[0]).localeCompare(String(b[2]||b[0]));
    return String(b[0]).localeCompare(String(a[0]))});
  return{head,rows};
}
function reports(){
  const r=ui.report,{head:h,rows}=reportRows();
  const pg=paginate(rows,r.page,8);ui.report.page=pg.page;
  const fmt=v=>typeof v==='number'&&v>=100?money(v):esc(v);
  return head('Reports','Filter, search, sort, paginate, print & CSV (DEMO)')+
  `<section class="card"><div class="toolbar">
   <div class="field"><label>Report</label><select id="repType">
    ${[['invoices','Invoices'],['appointments','Appointments'],['patients','Patients'],['expenses','Expenses'],['inventory','Inventory'],['sessions','Physio sessions']]
      .map(([k,l])=>`<option value="${k}" ${r.type===k?'selected':''}>${l}</option>`).join('')}</select></div>
   <div class="field"><label>From</label><input type="date" id="repFrom" value="${r.from}"></div>
   <div class="field"><label>To</label><input type="date" id="repTo" value="${r.to}"></div>
   <div class="field"><label>Search</label><input id="repQ" value="${esc(r.q)}" placeholder="Search report…"></div>
   <div class="field"><label>Sort</label><select id="repSort">
    ${[['date-desc','Date ↓'],['date-asc','Date ↑'],['amount-desc','Amount ↓'],['amount-asc','Amount ↑'],['name','Name A–Z']]
      .map(([k,l])=>`<option value="${k}" ${r.sort===k?'selected':''}>${l}</option>`).join('')}</select></div>
   <button class="btn btn-teal" id="repApply">Apply</button>
   <button class="btn btn-ghost" id="repCsv">⬇ CSV export</button>
   <button class="btn btn-ghost" id="repPrint">🖨 Print report</button>
   <button class="btn btn-ghost" id="exportBtn">⬇ JSON backup</button></div>
  ${table(h,pg.rows.map(row=>row.map(fmt)))}
  <div class="pagination"><span>${pg.total} record(s) · page ${pg.page}/${pg.pages}</span>
   <span class="page-links"><button class="btn btn-sm btn-ghost" data-rep-page="-1" ${pg.page<=1?'disabled':''}>← Prev</button>
   <button class="btn btn-sm btn-ghost" data-rep-page="1" ${pg.page>=pg.pages?'disabled':''}>Next →</button></span></div></section>`;
}
/* ---------- Staff ---------- */
function staff(){
  const isAdmin=role==='Admin';
  return head('Staff / Users','Qualification, fee, attendance & leave (DEMO)',
   isAdmin?`<button class="btn btn-primary" data-add="staff">+ Add staff</button>`:'')+
  `<section class="card"><h2>Team</h2>${table(['Name','Role','Qualification','Specialty','Fee','Phone','Active','Attendance today',''],
   db.staff.map(u=>{const att=db.attendance.find(a=>a.staffId===u.id&&a.date===today());
    return[`<b>${esc(u.name)}</b>`,badge(u.role),esc(u.qualification||'—'),esc(u.specialty||''),u.fee?money(u.fee):'—',esc(u.phone),esc(u.active),
    att?badge(att.status):'<span class="muted">Not marked</span>',
    `<div class="row-actions">${isAdmin||role==='Staff'?['Present','Absent','Late'].map(s=>
      `<button class="btn btn-sm ${att&&att.status===s?'btn-teal':'btn-ghost'}" data-att="${u.id}:${s}">${s}</button>`).join(''):''}
     ${isAdmin?`<button class="btn btn-sm" data-toggle-staff="${u.id}">${u.active==='Yes'?'Deactivate':'Activate'}</button>`:''}</div>`]}))}</section>
  <div class="grid-2"><section class="card"><h2>Leave requests</h2>
   <button class="btn btn-teal btn-sm" data-add="leave" style="margin-bottom:10px">+ Request leave</button>
   ${table(['Staff','From','To','Reason','Status',''],db.leaves.map(l=>[esc(sname(l.staffId)),l.from,l.to,esc(l.reason),badge(l.status),
    isAdmin&&l.status==='Pending'?`<div class="row-actions"><button class="btn btn-sm btn-teal" data-leave="${l.id}:Approved">Approve</button>
    <button class="btn btn-sm btn-danger" data-leave="${l.id}:Rejected">Reject</button></div>`:'']))}</section>
  <section class="card"><h2>Attendance (recent)</h2>
   ${table(['Date','Staff','Status'],db.attendance.slice().sort((a,b)=>b.date.localeCompare(a.date)).slice(0,10)
     .map(a=>[a.date,esc(sname(a.staffId)),badge(a.status)]))}</section></div>`;
}
/* ---------- Settings ---------- */
function settings(){
  const s=db.settings;
  const f=(k,l,type='text')=>`<div class="field"><label>${l}</label><input name="${k}" type="${type}" value="${esc(s[k]??'')}"></div>`;
  return head('Settings','Clinic branding, PAN, tax, slots & theme (DEMO)')+
  `<section class="card"><form id="settingsForm"><h2>Clinic branding</h2><div class="form-grid">
   ${f('clinic','Clinic name')}${f('tagline','Tagline')}${f('address','Address')}${f('phone','Phone')}
   ${f('email','Email (letterhead)')}${f('pan','PAN No. (letterhead)')}
   <div class="field"><label>Accent colour</label><input name="accent" type="color" value="${esc(s.accent||'#0e9594')}"></div>
   <div class="field"><label>Theme</label><select name="theme">
     <option value="light" ${s.theme!=='dark'?'selected':''}>Light</option>
     <option value="dark" ${s.theme==='dark'?'selected':''}>Dark</option></select></div></div>
   <h2>Billing & appointments</h2><div class="form-grid">
   ${f('fee','Consultation fee (NPR)','number')}${f('taxPct','Default tax %','number')}
   ${f('discountPct','Default discount %','number')}${f('slot','Appointment slot (minutes)','number')}</div>
   <div class="form-actions"><button class="btn btn-primary">Save settings</button></div></form></section>`;
}

/* ---------- Modal & form helpers ---------- */
function showModal(title,bodyHtml,extraBtns=''){
  const bg=document.createElement('div');bg.className='modal-bg';
  bg.innerHTML=`<div class="modal" style="max-width:720px"><h2>${esc(title)}</h2>${bodyHtml}
   <div class="form-actions">${extraBtns}<button class="btn btn-ghost" id="modalClose">Close</button></div></div>`;
  document.body.appendChild(bg);
  bg.querySelector('#modalClose').onclick=()=>bg.remove();
  bg.onclick=e=>{if(e.target===bg)bg.remove()};
  return bg;
}
function modal(title,fields,onSubmit){
  const bg=document.createElement('div');bg.className='modal-bg';
  bg.innerHTML=`<div class="modal" style="max-width:680px"><h2>${esc(title)}</h2><form><div class="form-grid">${fields}</div>
  <div class="form-actions"><button class="btn btn-primary">Save</button>
  <button type="button" class="btn btn-ghost" id="cancelBtn">Cancel</button></div></form></div>`;
  document.body.appendChild(bg);
  bg.querySelector('#cancelBtn').onclick=()=>bg.remove();
  bg.onclick=e=>{if(e.target===bg)bg.remove()};
  bg.querySelector('form').onsubmit=e=>{e.preventDefault();
    const data=Object.fromEntries(new FormData(e.target));
    if(onSubmit(data)!==false){bg.remove();save();render()}};
  return bg;
}
const field=(n,l,type='text',req='required',val='')=>`<div class="field"><label>${l}</label><input name="${n}" type="${type}" ${req} value="${esc(val)}"></div>`;
const area=(n,l,val='')=>`<div class="field"><label>${l}</label><textarea name="${n}" rows="2">${esc(val)}</textarea></div>`;
const sel=(n,l,opts,val)=>`<div class="field"><label>${l}</label><select name="${n}">${opts.map(o=>{
  const v=Array.isArray(o)?o[0]:o,t=Array.isArray(o)?o[1]:o;
  return `<option value="${esc(v)}" ${String(v)===String(val)?'selected':''}>${esc(t)}</option>`}).join('')}</select></div>`;
const patientSelect=(val)=>sel('patientId','Patient',db.patients.map(p=>[p.id,p.name+' ('+p.code+')']),val);
const doctorSelect=(val)=>sel('doctor','Doctor / Physio',
  db.staff.filter(u=>u.role==='Doctor'&&u.active==='Yes').map(u=>u.name),val);
const serviceField=(val)=>sel('service','Service',SERVICES,val);
const needRole=(roles,what)=>{if(roles.includes(role))return true;toast('⛔ '+role+' cannot '+what+' in this demo');return false};
function bind(){
  const on=(s,fn)=>document.querySelectorAll(s).forEach(el=>el.onclick=()=>fn(el));
  on('[data-go]',el=>go(el.dataset.go));
  on('[data-preset]',el=>{ui.preset=el.dataset.preset;render()});
  const da=document.getElementById('dashApply');
  if(da)da.onclick=()=>{ui.from=document.getElementById('dashFrom').value||ui.from;
    ui.to=document.getElementById('dashTo').value||ui.to;render()};
  on('[data-appt-mode]',el=>{ui.apptMode=el.dataset.apptMode;render()});
  on('[data-appt-nav]',el=>{const n=+el.dataset.apptNav;
    if(n===0)ui.apptAnchor=today();
    else ui.apptAnchor=addDays(ui.apptAnchor,n*(ui.apptMode==='monthly'?30:ui.apptMode==='weekly'?7:1));render()});
  const aa=document.getElementById('apptAnchor');
  if(aa)aa.onchange=()=>{ui.apptAnchor=aa.value||today();render()};
  on('[data-appt-day]',el=>{ui.apptAnchor=el.dataset.apptDay;ui.apptMode='daily';render()});
  on('[data-inv-filter]',el=>{ui.invFilter=el.dataset.invFilter;render()});
  const pp=document.getElementById('physioPatient');
  if(pp)pp.onchange=()=>{ui.physioPatient=+pp.value;render()};
  on('[data-add]',el=>addForm(el.dataset.add));
  on('[data-checkin]',el=>setAppt(el.dataset.checkin,'Checked-in'));
  on('[data-complete-appt]',el=>setAppt(el.dataset.completeAppt,'Completed'));
  on('[data-cancel-appt]',el=>{if(confirm('Cancel this appointment?'))setAppt(el.dataset.cancelAppt,'Cancelled')});
  on('[data-noshow]',el=>setAppt(el.dataset.noshow,'No-show'));
  on('[data-reschedule]',el=>reschedule(+el.dataset.reschedule));
  on('[data-del-appt]',el=>{if(needRole(['Admin'],'delete appointments')&&confirm('Delete appointment?')){
    db.appointments=db.appointments.filter(a=>a.id!=el.dataset.delAppt);save();render()}});
  on('[data-del-patient]',el=>{if(needRole(['Admin'],'delete patients')&&confirm('Delete patient?')){
    db.patients=db.patients.filter(p=>p.id!=el.dataset.delPatient);save();render()}});
  on('[data-timeline]',el=>timeline(+el.dataset.timeline));
  on('[data-qr]',el=>showQR(+el.dataset.qr));
  on('[data-consent]',el=>consentDoc(db.patients.find(p=>p.id==el.dataset.consent)));
  on('[data-discharge]',el=>dischargeDoc(db.patients.find(p=>p.id==el.dataset.discharge)));
  on('[data-card]',el=>showCard(+el.dataset.card));
  on('[data-session-plan]',el=>sessionForm(+el.dataset.sessionPlan));
  on('[data-print]',el=>printBill(db.invoices.find(x=>x.id==el.dataset.print)));
  on('[data-pay]',el=>payForm(+el.dataset.pay));
  on('[data-del-exp]',el=>{db.expenses=db.expenses.filter(e=>e.id!=el.dataset.delExp);save();render()});
  on('[data-stock-in]',el=>stockForm(+el.dataset.stockIn,'In'));
  on('[data-stock-out]',el=>stockForm(+el.dataset.stockOut,'Out'));
  on('[data-edit-item]',el=>itemForm(db.inventory.find(i=>i.id==el.dataset.editItem)));
  on('[data-del-item]',el=>{if(confirm('Delete inventory item?')){
    db.inventory=db.inventory.filter(i=>i.id!=el.dataset.delItem);save();render()}});
  on('[data-lab-result]',el=>{const t=db.labTests.find(x=>x.id==el.dataset.labResult);
    modal('Enter lab result — '+t.test,field('result','Result'),d=>{
      t.result=d.result;t.status='Completed';toast('Lab result saved')})});
  on('[data-toggle-staff]',el=>{const u=db.staff.find(x=>x.id==el.dataset.toggleStaff);
    u.active=u.active==='Yes'?'No':'Yes';save();render()});
  on('[data-att]',el=>{const[id,st]=el.dataset.att.split(':');
    const ex=db.attendance.find(a=>a.staffId==id&&a.date===today());
    if(ex)ex.status=st;else db.attendance.push({id:Date.now(),staffId:+id,date:today(),status:st});
    save();render();toast(sname(+id)+' marked '+st)});
  on('[data-leave]',el=>{const[id,st]=el.dataset.leave.split(':');
    db.leaves.find(l=>l.id==id).status=st;save();render();toast('Leave '+st.toLowerCase())});
  on('[data-rep-page]',el=>{ui.report.page+=+el.dataset.repPage;render()});
  const repApply=document.getElementById('repApply');
  if(repApply)repApply.onclick=()=>{ui.report.type=document.getElementById('repType').value;
    ui.report.from=document.getElementById('repFrom').value;ui.report.to=document.getElementById('repTo').value;
    ui.report.q=document.getElementById('repQ').value;ui.report.sort=document.getElementById('repSort').value;
    ui.report.page=1;render()};
  const repCsv=document.getElementById('repCsv');
  if(repCsv)repCsv.onclick=()=>{const{head:h,rows}=reportRows();
    download(new Blob([toCSV(h,rows)],{type:'text/csv'}),'healwell-demo-'+ui.report.type+'.csv');toast('CSV exported')};
  const repPrint=document.getElementById('repPrint');
  if(repPrint)repPrint.onclick=()=>{const{head:h,rows}=reportRows();
    doPrint(`<div class="report-print"><h1>${esc(db.settings.clinic)} — ${esc(ui.report.type)} report (DEMO)</h1>
     <p>${ui.report.from} → ${ui.report.to} · ${rows.length} record(s) · printed ${today()}</p>
     ${table(h,rows.map(r=>r.map(v=>esc(v))))}</div>`,false)};
  const ex=document.getElementById('exportBtn');
  if(ex)ex.onclick=()=>download(new Blob([JSON.stringify(db,null,2)],{type:'application/json'}),'healwell-demo-data.json');
  const sf=document.getElementById('settingsForm');
  if(sf)sf.onsubmit=e=>{e.preventDefault();const d=Object.fromEntries(new FormData(sf));
    db.settings={...db.settings,...d,fee:+d.fee||600,taxPct:+d.taxPct||0,discountPct:+d.discountPct||0,slot:+d.slot||30};
    save();render();toast('Settings saved')};
}
function download(blob,name){const a=document.createElement('a');
  a.href=URL.createObjectURL(blob);a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(a.href),2000)}
function setAppt(id,status){const a=db.appointments.find(x=>x.id==id);if(!a)return;
  a.status=status;save();render();toast(pname(a.patientId)+' — '+status)}
function conflictCheck(cand,excludeId){
  const c=findConflict(db.appointments,cand,excludeId);
  if(c){alert('⚠️ Conflict: '+c.doctor+' / '+c.room+' already booked '+c.date+' '+c.time+
    ' for '+pname(c.patientId)+' ('+(c.duration||30)+' min). Choose another time, doctor or room.');return true}
  return false}
function reschedule(id){
  const a=db.appointments.find(x=>x.id===id);if(!a)return;
  modal('Reschedule — '+pname(a.patientId),
   field('date','Date','date','required',a.date)+field('time','Time','time','required',a.time)+
   field('duration','Duration (min)','number','required',a.duration||30)+doctorSelect(a.doctor)+sel('room','Room',ROOMS,a.room),
   d=>{const cand={...a,...d,duration:+d.duration};
     if(conflictCheck(cand,id))return false;
     Object.assign(a,cand,{status:'Confirmed'});toast('Appointment rescheduled')});
}
function payForm(id){
  if(!needRole(['Admin','Receptionist','Accountant'],'collect payments'))return;
  const i=db.invoices.find(x=>x.id===id);const due=Math.max(0,i.total-i.paid);
  modal('Collect payment — INV-'+i.id+' ('+pname(i.patientId)+')',
   field('amount','Amount (due '+money(due)+')','number','required',due)+sel('method','Payment method',PAY_METHODS)+
   field('date','Date','date','required',today()),
   d=>{const amt=Math.min(due,Math.max(0,+d.amount||0));if(!amt){alert('Enter an amount above 0.');return false}
     i.paid=round2(i.paid+amt);i.payments=i.payments||[];
     i.payments.push({date:d.date,amount:amt,method:d.method});toast('Payment recorded via '+d.method)});
}
function stockForm(id,kind){
  const i=db.inventory.find(x=>x.id===id);
  modal('Stock '+kind.toLowerCase()+' — '+i.name+' (now '+i.qty+' '+esc(i.unit||'')+')',
   field('qty','Quantity','number','required','1')+field('note','Note','text','')+field('date','Date','date','required',today()),
   d=>{const q=Math.max(0,+d.qty||0);if(!q){alert('Enter quantity.');return false}
     if(kind==='Out'&&q>i.qty){alert('⚠️ Only '+i.qty+' in stock.');return false}
     i.qty+=kind==='In'?q:-q;
     db.stockMoves.push({id:Date.now(),itemId:id,date:d.date,kind,qty:q,note:d.note});
     toast('Stock '+kind.toLowerCase()+' recorded')});
}
function itemForm(item){
  const i=item||{};
  modal(item?'Edit item':'Add inventory item',
   field('name','Name','text','required',i.name||'')+sel('type','Type',['Medicine','Equipment'],i.type)+
   field('sku','SKU / code','text','',i.sku||'')+field('qty','Quantity','number','required',i.qty??0)+
   field('unit','Unit','text','',i.unit||'pcs')+field('reorder','Reorder level','number','required',i.reorder??5)+
   field('expiry','Expiry date','date','',i.expiry||'')+
   sel('supplier','Supplier',db.suppliers.map(s=>s.name),i.supplier)+field('price','Price (NPR)','number','required',i.price??0),
   d=>{const rec={...d,qty:+d.qty,reorder:+d.reorder,price:+d.price};
     if(item)Object.assign(item,rec);else db.inventory.push({id:Date.now(),...rec});
     toast('Inventory saved')});
}
function sessionForm(treatmentId){
  if(!needRole(['Admin','Doctor'],'record sessions'))return;
  const t=treatmentId?db.treatments.find(x=>x.id===treatmentId):null;
  modal('Record physio session',
   (t?`<div class="field"><label>Patient</label><input value="${esc(pname(t.patientId))}" disabled></div>`:patientSelect(ui.physioPatient))+
   field('date','Date','date','required',today())+
   field('painBefore','Pain before (0–10)','number','required','5')+
   field('painAfter','Pain after (0–10)','number','required','3')+
   sel('therapist','Therapist',db.staff.filter(u=>u.role==='Doctor').map(u=>u.name))+
   area('note','Session note'),
   d=>{const pb=Math.min(10,Math.max(0,+d.painBefore||0)),pa=Math.min(10,Math.max(0,+d.painAfter||0));
     const pid=t?t.patientId:+d.patientId;
     db.physioSessions.push({id:Date.now(),patientId:pid,treatmentId:treatmentId||null,
       date:d.date,painBefore:pb,painAfter:pa,note:d.note,therapist:d.therapist});
     if(t&&t.sessionsDone<t.sessionsTotal)t.sessionsDone++;
     ui.physioPatient=pid;toast('Session recorded — pain '+pb+'→'+pa)});
}
function addForm(k){
  const roles={patient:['Admin','Receptionist'],appointment:['Admin','Receptionist'],
    treatment:['Admin','Doctor'],assessment:['Admin','Doctor'],session:['Admin','Doctor'],
    invoice:['Admin','Receptionist','Accountant'],expense:['Admin','Accountant'],
    staff:['Admin'],leave:['Admin','Staff','Doctor','Receptionist','Accountant','Lab Technician','Pharmacist'],
    inventory:['Admin','Pharmacist'],supplier:['Admin','Pharmacist'],lab:['Admin','Lab Technician']}[k];
  if(roles&&!needRole(roles,'add '+k))return;
  if(k==='patient')modal('Add patient',
    field('name','Full name')+field('phone','Phone')+field('age','Age','number')+
    sel('gender','Gender',['Male','Female','Other'])+field('condition','Condition','text','')+
    sel('blood','Blood group',['A+','A-','B+','B-','O+','O-','AB+','AB-','—'],'—')+
    field('emergency','Emergency contact','text','')+field('address','Address','text','')+
    sel('consent','Consent',['Pending','Signed (demo)']),
    d=>{const dup=findDuplicates(db.patients,d);
      if(dup.length&&!confirm('⚠️ Possible duplicate patient:\n'+
        dup.map(p=>'• '+p.name+' ('+p.code+', '+p.phone+')').join('\n')+
        '\n\nAdd anyway as a new patient?'))return false;
      const n=db.patients.length+1;
      db.patients.push({id:Date.now(),...d,age:+d.age,created:today(),
        code:'HW-P-'+String(Math.max(n,...db.patients.map(p=>(parseInt((p.code||'').slice(5))||0)+1))).padStart(4,'0')});
      toast('Patient added')});
  else if(k==='appointment')modal('Book appointment',
    patientSelect()+field('date','Date','date','required',today())+field('time','Time','time','required','10:00')+
    field('duration','Duration (min)','number','required',db.settings.slot)+doctorSelect()+
    sel('room','Room',ROOMS)+serviceField(),
    d=>{const cand={...d,patientId:+d.patientId,duration:+d.duration};
      if(conflictCheck(cand))return false;
      db.appointments.push({id:Date.now(),...cand,status:'Pending'});toast('Appointment booked')});
  else if(k==='assessment')modal('Initial physio assessment',
    patientSelect(ui.physioPatient)+field('date','Date','date','required',today())+
    field('pain','Pain score (0–10)','number','required','5')+field('location','Pain location')+
    field('duration','Duration of symptoms')+field('rom','Range of motion (ROM)','text','')+
    field('strength','Muscle strength','text','')+field('posture','Posture','text','')+
    field('diagnosis','Diagnosis')+area('goals','Goals'),
    d=>{db.assessments.push({id:Date.now(),...d,patientId:+d.patientId,
      pain:Math.min(10,Math.max(0,+d.pain||0))});ui.physioPatient=+d.patientId;toast('Assessment saved')});
  else if(k==='treatment')modal('Add treatment plan',
    patientSelect(ui.physioPatient)+serviceField()+field('sessionsTotal','Total sessions','number','required','6')+
    field('frequency','Frequency','text','','3×/week')+field('goal','Goal','text','')+area('note','Plan note'),
    d=>{db.treatments.push({id:Date.now(),...d,patientId:+d.patientId,sessionsTotal:+d.sessionsTotal,sessionsDone:0});
      toast('Treatment plan added')});
  else if(k==='session')sessionForm(null);
  else if(k==='invoice')modal('New invoice',
    patientSelect()+serviceField()+field('subtotal','Subtotal (NPR)','number','required',db.settings.fee)+
    field('discountPct','Discount %','number','required',db.settings.discountPct)+
    field('taxPct','Tax %','number','required',db.settings.taxPct)+
    field('paid','Paid now (NPR)','number','required','0')+sel('method','Payment method',PAY_METHODS)+
    field('date','Date','date','required',today()),
    d=>{const c=invoiceCalc(d.subtotal,d.discountPct,d.taxPct);
      const paid=Math.min(c.total,Math.max(0,+d.paid||0));
      db.invoices.push({id:Date.now(),patientId:+d.patientId,service:d.service,date:d.date,
        subtotal:c.subtotal,discountPct:+d.discountPct||0,taxPct:+d.taxPct||0,total:c.total,paid,
        payments:paid>0?[{date:d.date,amount:paid,method:d.method}]:[]});
      toast('Invoice created — total '+money(c.total))});
  else if(k==='expense')modal('Add expense',
    field('title','Title')+sel('category','Category',['Supplies','Utilities','Rent','Salary','Marketing','General'])+
    field('amount','Amount (NPR)','number')+field('date','Date','date','required',today()),
    d=>{db.expenses.push({id:Date.now(),...d,amount:+d.amount});toast('Expense added')});
  else if(k==='staff')modal('Add staff',
    field('name','Full name')+sel('role','Role',Object.keys(PERMS))+field('phone','Phone')+
    field('qualification','Qualification','text','')+field('specialty','Specialty','text','')+
    field('fee','Consultation fee (NPR)','number','required','0'),
    d=>{db.staff.push({id:Date.now(),...d,fee:+d.fee||0,active:'Yes'});toast('Staff added')});
  else if(k==='leave')modal('Request leave',
    sel('staffId','Staff',db.staff.map(u=>[u.id,u.name]))+
    field('from','From','date','required',offset(1))+field('to','To','date','required',offset(1))+
    field('reason','Reason'),
    d=>{if(d.to<d.from){alert('End date is before start date.');return false}
      db.leaves.push({id:Date.now(),...d,staffId:+d.staffId,status:'Pending'});toast('Leave requested')});
  else if(k==='inventory')itemForm(null);
  else if(k==='supplier')modal('Add supplier',
    field('name','Supplier name')+field('phone','Phone')+field('address','Address','text',''),
    d=>{db.suppliers.push({id:Date.now(),...d});toast('Supplier added')});
  else if(k==='lab')modal('Add lab test',
    patientSelect()+field('test','Test name')+field('date','Date','date','required',today()),
    d=>{db.labTests.push({id:Date.now(),...d,patientId:+d.patientId,status:'Pending',result:''});
      toast('Lab test added')});
}

/* ---------- Letterhead bill + membership card (preserved) ---------- */
const HW_WAVE='<div class="hw-wave"><svg viewBox="0 0 800 74" preserveAspectRatio="none"><path d="M0 52 C220 78 430 6 800 34 L800 74 L0 74Z" fill="#0b5d3b"/><path d="M0 46 C230 72 440 0 800 27" fill="none" stroke="#12805a" stroke-width="4"/></svg></div>';
function letterheadBill(i){
 const pt=db.patients.find(x=>x.id===i.patientId)||{};
 const due=Math.max(0,i.total-i.paid);const c=invoiceCalc(i.subtotal??i.total,i.discountPct,i.taxPct);
 const methods=[...new Set((i.payments||[]).map(x=>x.method))].join(', ');
 return `<div class="hw-letterhead">
 <img class="hw-watermark" src="assets/healwell-logo.svg" alt="">
 <div class="hw-lh-head"><img class="hw-lh-logo" src="assets/healwell-logo.svg" alt="HealWell logo">
 <div class="hw-lh-divider"></div>
 <div class="hw-lh-title"><h1>HEALWELL</h1><p>HEALTHCARE PVT LTD</p></div>
 <div class="hw-lh-contact"><div><b>⌖</b>${esc(db.settings.address)}</div><div><b>☎</b>${esc(db.settings.phone)}</div><div><b>✉</b>${esc(db.settings.email||'')}</div></div></div>
 <div class="hw-lh-pan">Pan No.:- ${esc(db.settings.pan||'')}</div><div class="hw-lh-rule"></div>
 <div class="hw-lh-meta"><div>Ref No.: <span>HW-INV-${i.id}</span></div><div>Date: <span>${esc(i.date)}</span></div></div>
 <div class="hw-lh-body"><h2>INVOICE / BILL</h2>
 <p><b>Patient:</b> ${esc(pt.name||pname(i.patientId))} &nbsp;·&nbsp; <b>Patient ID:</b> ${esc(pt.code||'—')} &nbsp;·&nbsp; <b>Phone:</b> ${esc(pt.phone||'—')}</p>
 <table class="hw-bill-table"><thead><tr><th>#</th><th>Description</th><th>Amount</th></tr></thead>
 <tbody><tr><td>1</td><td>${esc(i.service)}</td><td>${money(c.subtotal)}</td></tr></tbody></table>
 <div class="hw-bill-totals"><div><span>Subtotal</span><b>${money(c.subtotal)}</b></div>
 ${c.discount?`<div><span>Discount (${i.discountPct}%)</span><b>− ${money(c.discount)}</b></div>`:''}
 ${c.tax?`<div><span>Tax (${i.taxPct}%)</span><b>+ ${money(c.tax)}</b></div>`:''}
 <div class="grand"><span>Total</span><span>${money(i.total)}</span></div>
 <div><span>Paid${methods?' ('+esc(methods)+')':''}</span><b>${money(i.paid)}</b></div>
 <div><span>Balance due</span><b>${money(due)}</b></div></div>
 <p style="margin-top:26px">Thank you for choosing HealWell. Please bring this bill on your next visit.</p>
 <div class="hw-sign"><div>Patient signature</div><div>Authorized signature (HealWell)</div></div></div>
 ${HW_WAVE}</div>`;
}
function doPrint(html,card){
 let pa=document.getElementById('printArea');
 if(!pa){pa=document.createElement('div');pa.id='printArea';document.body.appendChild(pa)}
 pa.innerHTML=html;
 let st=document.getElementById('printPageStyle');
 if(!st){st=document.createElement('style');st.id='printPageStyle';document.head.appendChild(st)}
 st.textContent=card?'@media print{@page{size:85.6mm 54mm;margin:0}}':'@media print{@page{size:A4;margin:0}}';
 setTimeout(()=>window.print(),350);
}
function printBill(i){
 const bg=document.createElement('div');bg.className='modal-bg';
 bg.innerHTML=`<div class="modal" style="max-width:900px"><h2>Bill preview — HealWell letterhead</h2>
 <div style="overflow:auto;max-height:68vh;background:#e9efec;padding:14px">${letterheadBill(i)}</div>
 <div class="form-actions"><button class="btn btn-primary" id="pbPrint">🖨 Print / Save PDF</button><button class="btn btn-ghost" id="pbClose">Close</button></div></div>`;
 document.body.appendChild(bg);
 bg.querySelector('#pbClose').onclick=()=>bg.remove();
 bg.onclick=e=>{if(e.target===bg)bg.remove()};
 bg.querySelector('#pbPrint').onclick=()=>doPrint(letterheadBill(i),false);
}
function qrUrl(pt){return 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&margin=4&color=073d27&data='+encodeURIComponent('HEALWELL HEALTHCARE PVT LTD\nPatient: '+pt.name+'\nPatient ID: '+(pt.code||'')+'\nPhone: '+pt.phone+'\nMalepatan-5, Pokhara · '+db.settings.phone)}
function memberCard(pt){
 const initials=pt.name.split(/\s+/).map(w=>w[0]).slice(0,2).join('').toUpperCase();
 return `<div class="member-card" id="memberCard">
 <div class="mc-head"><div><b>HEALWELL</b><small>HEALTHCARE PVT LTD</small></div><div class="mc-med">MEMBERSHIP CARD</div></div>
 <div class="mc-body"><div class="mc-photo">${pt.photo?`<img src="${esc(pt.photo)}" alt="">`:esc(initials)}</div>
 <div><div class="mc-name">${esc(pt.name)}</div><div class="mc-id">Patient ID: ${esc(pt.code||'—')}</div>
 <div class="mc-grid">
 <div><label>AGE</label>${esc(pt.age)} years</div><div><label>GENDER</label>${esc(pt.gender)}</div><div><label>BLOOD GROUP</label>${esc(pt.blood||'—')}</div>
 <div><label>PHONE</label>${esc(pt.phone)}</div><div><label>EMERGENCY</label>${esc(pt.emergency||'Not provided')}</div><div><label>ISSUED</label>${today()}</div>
 </div></div>
 <div class="mc-side"><div class="mc-chip"></div><img class="mc-qr" crossorigin="anonymous" src="${qrUrl(pt)}" alt="Patient QR"></div></div>
 <div class="mc-foot"><svg viewBox="0 0 800 90" preserveAspectRatio="none"><path d="M0 58 C220 88 430 8 800 40 L800 90 L0 90Z" fill="#0b5d3b"/><path d="M0 50 C230 80 440 0 800 32" fill="none" stroke="#c9a227" stroke-width="5"/></svg>
 <div class="mc-foot-text"><span>Malepatan-5, Pokhara</span><span>${esc(db.settings.phone)} · ${esc(db.settings.email||'')}</span></div></div></div>`;
}
function showCard(id){
 if(!['Admin','Receptionist'].includes(role)){toast('⛔ Membership card — Receptionist/Admin only');return}
 const pt=db.patients.find(x=>x.id===id);if(!pt)return;
 const bg=document.createElement('div');bg.className='modal-bg';
 bg.innerHTML=`<div class="modal" style="max-width:640px"><h2>Patient Membership Card</h2><p class="muted small">${esc(pt.name)} · prints at card size 85.6 × 54 mm</p>
 <div style="background:#e9efec;padding:18px;border-radius:12px;overflow:auto">${memberCard(pt)}</div>
 <div class="form-actions"><button class="btn btn-ghost" id="mcEdit">✎ Edit card details</button>
 <button class="btn btn-ghost" id="mcDownload">⬇ Download image</button>
 <button class="btn btn-ghost" id="mcClose">Close</button>
 <button class="btn btn-primary" id="mcPrint">🖨 Print Card</button></div></div>`;
 document.body.appendChild(bg);
 bg.querySelector('#mcClose').onclick=()=>bg.remove();
 bg.onclick=e=>{if(e.target===bg)bg.remove()};
 bg.querySelector('#mcPrint').onclick=()=>doPrint(memberCard(pt),true);
 bg.querySelector('#mcDownload').onclick=()=>downloadCard(pt);
 bg.querySelector('#mcEdit').onclick=()=>{bg.remove();
  modal('Edit card details',field('name','Full name','text','required',pt.name)+field('phone','Phone','text','required',pt.phone)+field('age','Age','number','required',pt.age)+`<div class="field"><label>Gender</label><select name="gender">${['Male','Female','Other'].map(g=>`<option ${pt.gender===g?'selected':''}>${g}</option>`).join('')}</select></div>`+field('blood','Blood group','text','',pt.blood||'')+field('emergency','Emergency contact','text','',pt.emergency||''),
  d=>{Object.assign(pt,d,{age:+d.age});toast('Card details updated');setTimeout(()=>showCard(id),50)});};
}
function downloadCard(pt){
 const c=document.createElement('canvas');c.width=1012;c.height=638;const x=c.getContext('2d');
 const rr=(a,b,w,h,r)=>{x.beginPath();x.roundRect(a,b,w,h,r)};
 x.fillStyle='#fff';rr(0,0,1012,638,52);x.fill();x.save();rr(0,0,1012,638,52);x.clip();
 const g=x.createLinearGradient(0,0,1012,0);g.addColorStop(0,'#073d27');g.addColorStop(.6,'#0b5d3b');g.addColorStop(1,'#12805a');
 x.fillStyle=g;x.fillRect(0,0,1012,118);
 x.fillStyle='#fff';x.font='800 40px Arial';x.fillText('HEALWELL',48,58);
 x.fillStyle='#f2d98c';x.font='700 20px Arial';x.fillText('H E A L T H C A R E   P V T   L T D',48,92);
 x.font='800 24px Arial';x.textAlign='right';x.fillText('MEMBERSHIP CARD',964,66);x.textAlign='left';
 x.fillStyle='#e7f2ec';rr(48,150,210,260,22);x.fill();x.strokeStyle='#0b5d3b';x.lineWidth=4;rr(48,150,210,260,22);x.stroke();
 x.fillStyle='#0b5d3b';x.font='800 84px Arial';x.textAlign='center';
 x.fillText(pt.name.split(/\s+/).map(w=>w[0]).slice(0,2).join('').toUpperCase(),153,310);x.textAlign='left';
 x.fillStyle='#073d27';x.font='800 46px Arial';x.fillText(pt.name,292,198);
 x.fillStyle='#0b5d3b';x.font='800 29px Arial';x.fillText('Patient ID: '+(pt.code||'—'),292,242);
 const rows=[['AGE',pt.age+' years'],['GENDER',pt.gender],['BLOOD GROUP',pt.blood||'—'],['PHONE',pt.phone],['EMERGENCY',pt.emergency||'Not provided'],['ISSUED',today()]];
 rows.forEach((r,i)=>{const cx=292+(i%3)*215,cy=300+Math.floor(i/3)*96;
  x.fillStyle='#7a8a82';x.font='700 19px Arial';x.fillText(r[0],cx,cy);
  x.fillStyle='#17352a';x.font='700 27px Arial';x.fillText(String(r[1]),cx,cy+36)});
 const chip=x.createLinearGradient(830,150,960,240);chip.addColorStop(0,'#f2d98c');chip.addColorStop(1,'#c9a227');
 x.fillStyle=chip;rr(842,150,122,90,18);x.fill();x.strokeStyle='#a8841c';x.lineWidth=3;rr(842,150,122,90,18);x.stroke();
 x.beginPath();x.moveTo(842,195);x.lineTo(964,195);x.moveTo(903,150);x.lineTo(903,240);x.stroke();
 const finish=()=>{x.fillStyle='#0b5d3b';x.beginPath();x.moveTo(0,560);
  x.bezierCurveTo(280,620,540,500,1012,545);x.lineTo(1012,638);x.lineTo(0,638);x.closePath();x.fill();
  x.strokeStyle='#c9a227';x.lineWidth=7;x.beginPath();x.moveTo(0,550);
  x.bezierCurveTo(280,610,540,490,1012,535);x.stroke();
  x.fillStyle='#fff';x.font='700 23px Arial';x.fillText('Malepatan-5, Pokhara',48,612);
  x.textAlign='right';x.fillText(db.settings.phone+' · '+(db.settings.email||''),964,612);x.textAlign='left';x.restore();
  const a=document.createElement('a');a.download='healwell-membership-card-'+(pt.code||pt.id)+'.png';
  a.href=c.toDataURL('image/png');a.click();toast('Membership card image downloaded')};
 const img=new Image();img.crossOrigin='anonymous';
 img.onload=()=>{x.drawImage(img,842,262,122,122);finish()};
 img.onerror=()=>finish();
 img.src=qrUrl(pt);
}

if(typeof document!=='undefined')render();

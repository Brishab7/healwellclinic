'use strict';
const KEY='healwell_demo_v1';
const today=()=>new Date().toISOString().slice(0,10);
const offset=d=>{const x=new Date();x.setDate(x.getDate()+d);return x.toISOString().slice(0,10)};
function seed(){return{
 patients:[
  {id:1,name:'Demo Patient A',phone:'98XXXXXXXX',age:34,gender:'Male',condition:'Lower back pain (demo)'},
  {id:2,name:'Demo Patient B',phone:'98XXXXXXXX',age:47,gender:'Female',condition:'Knee pain (demo)'},
  {id:3,name:'Demo Patient C',phone:'98XXXXXXXX',age:26,gender:'Male',condition:'Sports injury (demo)'},
  {id:4,name:'Demo Patient D',phone:'98XXXXXXXX',age:61,gender:'Female',condition:'Stroke rehab (demo)'}],
 appointments:[
  {id:1,patientId:1,date:today(),time:'10:00',service:'Initial Consultation',status:'Confirmed'},
  {id:2,patientId:2,date:today(),time:'11:00',service:'Muscle Rehabilitation',status:'Confirmed'},
  {id:3,patientId:3,date:offset(1),time:'10:30',service:'Sports Injury Rehabilitation',status:'Pending'},
  {id:4,patientId:4,date:offset(2),time:'09:00',service:'Stroke Rehabilitation',status:'Confirmed'}],
 treatments:[
  {id:1,patientId:1,service:'Muscle Rehabilitation',sessionsTotal:6,sessionsDone:2,note:'Demo treatment plan'},
  {id:2,patientId:4,service:'Stroke Rehabilitation',sessionsTotal:12,sessionsDone:5,note:'Demo treatment plan'}],
 invoices:[
  {id:1,patientId:1,service:'Initial Consultation',total:600,paid:600,date:today()},
  {id:2,patientId:2,service:'Muscle Rehabilitation',total:1500,paid:1000,date:today()},
  {id:3,patientId:3,service:'Sports Injury Rehabilitation',total:2000,paid:0,date:offset(-1)}],
 expenses:[
  {id:1,title:'Clinic supplies (demo)',amount:2500,date:today()},
  {id:2,title:'Electricity (demo)',amount:1800,date:offset(-2)}],
 settings:{clinic:'HEALWELL Healthcare',address:'Malepatan, Pokhara-05, Nepal',phone:'+977-9856082233',fee:600}
}}
let db;try{db=JSON.parse(localStorage.getItem(KEY))||seed()}catch(e){db=seed()}
let role=null,view='dashboard',query='';
const save=()=>localStorage.setItem(KEY,JSON.stringify(db));
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const pname=id=>(db.patients.find(p=>p.id==id)||{}).name||'—';
const money=n=>'NPR '+Number(n||0).toLocaleString('en-IN');
function toast(m){const t=document.createElement('div');t.className='toast';t.textContent=m;document.body.appendChild(t);setTimeout(()=>t.remove(),2600)}
const NAV=[['dashboard','▦ Dashboard'],['patients','♟ Patients'],['appointments','📅 Appointments'],['treatments','✚ Treatments'],['billing','🧾 Billing'],['expenses','💸 Expenses'],['reports','📊 Reports'],['settings','⚙ Settings']];
function render(){
 const app=document.getElementById('app');
 if(!role){app.innerHTML=`<div class="login-wrap"><div class="login-card">
  <img src="assets/logo.svg" width="58" height="58" alt=""><h1>HEALWELL</h1>
  <p class="muted">Clinic Management Software — <b>Demo Preview</b><br>Fictional demo data. Real software is PHP/MySQL.</p>
  <p><b>Choose a demo role:</b></p><div class="role-grid">
  ${['Admin','Doctor','Receptionist'].map(r=>`<button class="role-btn" data-role="${r}">${r}</button>`).join('')}</div>
  <button class="btn btn-primary" id="loginBtn" style="width:100%;justify-content:center" disabled>Select role to enter demo</button>
  <p class="small muted">No password needed for demo. Data saves in this browser only.</p></div></div>`;
  let sel=null;app.querySelectorAll('[data-role]').forEach(b=>b.onclick=()=>{sel=b.dataset.role;app.querySelectorAll('.role-btn').forEach(x=>x.classList.toggle('sel',x===b));const l=document.getElementById('loginBtn');l.disabled=false;l.textContent='Enter as '+sel});
  document.getElementById('loginBtn').onclick=()=>{role=sel;render()};return}
 const views={dashboard,patients,appointments,treatments,billing,expenses,reports,settings};
 app.innerHTML=`<div class="demo-banner">🧪 <b>Demo preview</b> — fictional data only. Real HEALWELL software is PHP/MySQL. <button class="btn btn-sm btn-ghost" id="resetBtn">Reset demo data</button></div>
 <div class="app-shell"><aside class="sidebar" id="sidebar"><a class="brand" href="#"><img src="assets/logo.svg" width="38" height="38" alt=""><span class="brand-text"><strong>HEALWELL</strong><small>Clinic Management</small></span></a>
 <nav class="sidebar-nav">${NAV.map(([v,l])=>`<a href="#" class="nav-link ${view===v?'active':''}" data-view="${v}">${l}</a>`).join('')}</nav>
 <div class="sidebar-foot">${esc(db.settings.clinic)}<br><span>${esc(db.settings.address)}</span></div></aside>
 <div class="main-wrap"><header class="topbar"><button class="icon-btn" id="menuBtn">☰</button>
 <div class="global-search"><input id="q" placeholder="Search patients…" value="${esc(query)}"></div>
 <div class="topbar-actions"><span class="avatar">${role[0]}</span><b>${role}</b><button class="btn btn-ghost btn-sm" id="logoutBtn">Logout</button></div></header>
 <main class="content" id="content">${views[view]()}</main>
 <footer class="app-footer"><span>HEALWELL demo preview</span><span>${today()}</span></footer></div></div>`;
 app.querySelectorAll('[data-view]').forEach(a=>a.onclick=e=>{e.preventDefault();view=a.dataset.view;render()});
 document.getElementById('logoutBtn').onclick=()=>{role=null;render()};
 document.getElementById('resetBtn').onclick=()=>{if(confirm('Reset demo data?')){db=seed();save();render();toast('Demo reset')}};
 document.getElementById('menuBtn').onclick=()=>document.getElementById('sidebar').classList.toggle('open');
 const q=document.getElementById('q');q.oninput=()=>{query=q.value;if(view!=='patients')view='patients';render();const n=document.getElementById('q');n.focus();n.setSelectionRange(n.value.length,n.value.length)};
 bind();
}
function head(t,s,btn=''){return `<div class="page-head"><div><h1>${t}</h1><p class="subtitle">${s}</p></div><div class="page-actions">${btn}</div></div>`}
function dashboard(){
 const rev=db.invoices.reduce((a,i)=>a+i.paid,0),due=db.invoices.reduce((a,i)=>a+i.total-i.paid,0),exp=db.expenses.reduce((a,e)=>a+e.amount,0);
 const days=[-3,-2,-1,0].map(offset),vals=days.map(d=>db.invoices.filter(i=>i.date===d).reduce((a,i)=>a+i.paid,0));
 const max=Math.max(...vals,1);
 return head('Dashboard','Welcome, '+role+' — demo overview')+
 `<div class="stat-grid">
  <div class="stat-card"><div class="stat-label">Patients</div><div class="stat-value">${db.patients.length}</div><div class="stat-sub">demo records</div></div>
  <div class="stat-card blue"><div class="stat-label">Appointments</div><div class="stat-value">${db.appointments.length}</div><div class="stat-sub">${db.appointments.filter(a=>a.date===today()).length} today</div></div>
  <div class="stat-card green"><div class="stat-label">Collected</div><div class="stat-value">${money(rev)}</div><div class="stat-sub">due ${money(due)}</div></div>
  <div class="stat-card amber"><div class="stat-label">Expenses</div><div class="stat-value">${money(exp)}</div><div class="stat-sub">demo</div></div></div>
 <div class="grid-2"><section class="card"><h2>Collections (last 4 days)</h2>${days.map((d,i)=>`<div class="bar-row"><span>${d.slice(5)}</span><div class="bar-track"><div class="bar-fill" style="width:${Math.round(vals[i]/max*100)}%"></div></div><b>${money(vals[i])}</b></div>`).join('')}</section>
 <section class="card"><h2>Upcoming appointments</h2>${table(['Date','Time','Patient','Service','Status'],db.appointments.slice().sort((a,b)=>(a.date+a.time).localeCompare(b.date+b.time)).slice(0,5).map(a=>[a.date,a.time,pname(a.patientId),a.service,badge(a.status)]))}</section></div>`}
function badge(s){return `<span class="badge ${s==='Confirmed'||s==='Paid'?'badge-success':s==='Pending'||s==='Partial'?'badge-warning':'badge-info'}">${esc(s)}</span>`}
function table(h,rows){return rows.length?`<div class="table-wrap"><table class="data"><thead><tr>${h.map(x=>`<th>${x}</th>`).join('')}</tr></thead><tbody>${rows.map(r=>`<tr>${r.map(c=>`<td>${c}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`:'<div class="empty-state">No records yet.</div>'}
function patients(){
 const list=db.patients.filter(p=>(p.name+p.phone+p.condition).toLowerCase().includes(query.toLowerCase()));
 return head('Patients','Demo patients — fictional',`<button class="btn btn-primary" data-add="patient">+ Add patient</button>`)+
 `<section class="card">${table(['Name','Phone','Age','Gender','Condition',''],list.map(p=>[`<b>${esc(p.name)}</b>`,esc(p.phone),p.age,esc(p.gender),esc(p.condition),`<button class="btn btn-sm btn-danger" data-del-patient="${p.id}">Delete</button>`]))}</section>`}
function appointments(){
 return head('Appointments','Calendar list with overlap check',`<button class="btn btn-primary" data-add="appointment">+ Book appointment</button>`)+
 `<section class="card">${table(['Date','Time','Patient','Service','Status',''],db.appointments.slice().sort((a,b)=>(a.date+a.time).localeCompare(b.date+b.time)).map(a=>[a.date,a.time,pname(a.patientId),esc(a.service),badge(a.status),`<button class="btn btn-sm" data-cycle-appt="${a.id}">Change status</button> <button class="btn btn-sm btn-danger" data-del-appt="${a.id}">Delete</button>`]))}</section>`}
function treatments(){
 return head('Treatments & Sessions','Demo treatment plans',`<button class="btn btn-primary" data-add="treatment">+ Add treatment</button>`)+
 `<div class="grid-2">${db.treatments.map(t=>`<section class="card"><h2>${esc(t.service)}</h2><p><b>${esc(pname(t.patientId))}</b> · ${esc(t.note)}</p>
 <div class="bar-row"><span>Sessions</span><div class="bar-track"><div class="bar-fill" style="width:${Math.round(t.sessionsDone/t.sessionsTotal*100)}%"></div></div><b>${t.sessionsDone}/${t.sessionsTotal}</b></div>
 <button class="btn btn-teal btn-sm" data-session="${t.id}" ${t.sessionsDone>=t.sessionsTotal?'disabled':''}>Complete session</button></section>`).join('')||'<div class="empty-state">No treatments.</div>'}</div>`}
function billing(){
 return head('Billing','Invoices & partial payments',`<button class="btn btn-primary" data-add="invoice">+ New invoice</button>`)+
 `<section class="card">${table(['#','Patient','Service','Total','Paid','Due','Status',''],db.invoices.map(i=>{const due=i.total-i.paid,st=due<=0?'Paid':i.paid>0?'Partial':'Unpaid';return['INV-'+i.id,pname(i.patientId),esc(i.service),money(i.total),money(i.paid),money(due),badge(st),due>0?`<button class="btn btn-sm btn-teal" data-pay="${i.id}">Record payment</button>`:`<button class="btn btn-sm" data-print="${i.id}">Print</button>`]}))}</section>`}
function expenses(){
 return head('Expenses','Demo clinic expenses',`<button class="btn btn-primary" data-add="expense">+ Add expense</button>`)+
 `<section class="card">${table(['Date','Title','Amount',''],db.expenses.map(e=>[e.date,esc(e.title),money(e.amount),`<button class="btn btn-sm btn-danger" data-del-exp="${e.id}">Delete</button>`]))}
 <p><b>Total: ${money(db.expenses.reduce((a,e)=>a+e.amount,0))}</b></p></section>`}
function reports(){
 const rev=db.invoices.reduce((a,i)=>a+i.paid,0),exp=db.expenses.reduce((a,e)=>a+e.amount,0);
 return head('Reports','Demo summary')+`<div class="stat-grid">
 <div class="stat-card green"><div class="stat-label">Collected</div><div class="stat-value">${money(rev)}</div></div>
 <div class="stat-card red"><div class="stat-label">Expenses</div><div class="stat-value">${money(exp)}</div></div>
 <div class="stat-card blue"><div class="stat-label">Net</div><div class="stat-value">${money(rev-exp)}</div></div>
 <div class="stat-card"><div class="stat-label">Sessions done</div><div class="stat-value">${db.treatments.reduce((a,t)=>a+t.sessionsDone,0)}</div></div></div>
 <section class="card"><h2>Export demo data</h2><button class="btn btn-primary" id="exportBtn">Download JSON</button></section>`}
function settings(){
 return head('Settings','Demo clinic settings')+`<section class="card"><form id="settingsForm"><div class="form-grid">
 ${[['clinic','Clinic name'],['address','Address'],['phone','Phone'],['fee','Consultation fee (NPR)']].map(([k,l])=>`<div class="field"><label>${l}</label><input name="${k}" value="${esc(db.settings[k])}"></div>`).join('')}
 </div><div class="form-actions"><button class="btn btn-primary">Save settings</button></div></form></section>`}
function modal(title,fields,onSubmit){
 const bg=document.createElement('div');bg.className='modal-bg';
 bg.innerHTML=`<div class="modal"><h2>${title}</h2><form><div class="form-grid">${fields}</div>
 <div class="form-actions"><button class="btn btn-primary">Save</button><button type="button" class="btn btn-ghost" id="cancelBtn">Cancel</button></div></form></div>`;
 document.body.appendChild(bg);
 bg.querySelector('#cancelBtn').onclick=()=>bg.remove();
 bg.onclick=e=>{if(e.target===bg)bg.remove()};
 bg.querySelector('form').onsubmit=e=>{e.preventDefault();const data=Object.fromEntries(new FormData(e.target));if(onSubmit(data)!==false){bg.remove();save();render()}};
}
const field=(n,l,type='text',req='required',val='')=>`<div class="field"><label>${l}</label><input name="${n}" type="${type}" ${req} value="${val}"></div>`;
const patientSelect=()=>`<div class="field"><label>Patient</label><select name="patientId">${db.patients.map(p=>`<option value="${p.id}">${esc(p.name)}</option>`).join('')}</select></div>`;
const serviceField=()=>`<div class="field"><label>Service</label><select name="service"><option>Initial Consultation</option><option>Sports Injury Rehabilitation</option><option>Stroke Rehabilitation</option><option>Muscle Rehabilitation</option><option>Posture Correction</option></select></div>`;
function bind(){
 const on=(sel,fn)=>document.querySelectorAll(sel).forEach(el=>el.onclick=()=>fn(el));
 on('[data-add]',el=>{const k=el.dataset.add;
  if(k==='patient')modal('Add patient',field('name','Full name')+field('phone','Phone')+field('age','Age','number')+`<div class="field"><label>Gender</label><select name="gender"><option>Male</option><option>Female</option><option>Other</option></select></div>`+field('condition','Condition'),d=>{db.patients.push({id:Date.now(),...d,age:+d.age});toast('Patient added')});
  if(k==='appointment')modal('Book appointment',patientSelect()+field('date','Date','date','required',today())+field('time','Time','time','required','10:00')+serviceField(),d=>{
   if(db.appointments.some(a=>a.date===d.date&&a.time===d.time)){alert('⚠️ Overlap: another appointment exists at this date/time.');return false}
   db.appointments.push({id:Date.now(),...d,patientId:+d.patientId,status:'Pending'});toast('Appointment booked')});
  if(k==='treatment')modal('Add treatment',patientSelect()+serviceField()+field('sessionsTotal','Total sessions','number','required','6')+field('note','Note','text',''),d=>{db.treatments.push({id:Date.now(),...d,patientId:+d.patientId,sessionsTotal:+d.sessionsTotal,sessionsDone:0});toast('Treatment added')});
  if(k==='invoice')modal('New invoice',patientSelect()+serviceField()+field('total','Total (NPR)','number','required','600')+field('paid','Paid now (NPR)','number','required','0'),d=>{db.invoices.push({id:Date.now(),...d,patientId:+d.patientId,total:+d.total,paid:+d.paid,date:today()});toast('Invoice created')});
  if(k==='expense')modal('Add expense',field('title','Title')+field('amount','Amount (NPR)','number')+field('date','Date','date','required',today()),d=>{db.expenses.push({id:Date.now(),...d,amount:+d.amount});toast('Expense added')});
 });
 on('[data-del-patient]',el=>{if(confirm('Delete patient?')){db.patients=db.patients.filter(p=>p.id!=el.dataset.delPatient);save();render()}});
 on('[data-del-appt]',el=>{db.appointments=db.appointments.filter(a=>a.id!=el.dataset.delAppt);save();render()});
 on('[data-del-exp]',el=>{db.expenses=db.expenses.filter(e=>e.id!=el.dataset.delExp);save();render()});
 on('[data-cycle-appt]',el=>{const a=db.appointments.find(x=>x.id==el.dataset.cycleAppt);a.status=a.status==='Pending'?'Confirmed':a.status==='Confirmed'?'Completed':'Pending';save();render()});
 on('[data-session]',el=>{const t=db.treatments.find(x=>x.id==el.dataset.session);if(t.sessionsDone<t.sessionsTotal)t.sessionsDone++;save();render();toast('Session completed')});
 on('[data-pay]',el=>{const i=db.invoices.find(x=>x.id==el.dataset.pay);const amt=prompt('Payment amount (due '+money(i.total-i.paid)+')',i.total-i.paid);if(amt&&+amt>0){i.paid=Math.min(i.total,i.paid+ +amt);save();render();toast('Payment recorded')}});
 on('[data-print]',el=>{const i=db.invoices.find(x=>x.id==el.dataset.print);const w=window.open('','_blank');w.document.write(`<h1>HEALWELL Invoice INV-${i.id}</h1><p>${esc(pname(i.patientId))} — ${esc(i.service)}</p><p>Total ${money(i.total)} · Paid ${money(i.paid)}</p><p>Demo invoice</p>`);w.document.close();w.print()});
 const sf=document.getElementById('settingsForm');if(sf)sf.onsubmit=e=>{e.preventDefault();db.settings=Object.fromEntries(new FormData(sf));save();toast('Settings saved')};
 const ex=document.getElementById('exportBtn');if(ex)ex.onclick=()=>{const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([JSON.stringify(db,null,2)],{type:'application/json'}));a.download='healwell-demo-data.json';a.click()};
}
render();

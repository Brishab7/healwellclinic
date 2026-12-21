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
const pct=(a,b)=>b?Math.round(a/b*1000)/10:0;
function prevRange(r){const len=Math.round((parseDate(r.to)-parseDate(r.from))/86400000)+1;
  return{from:addDays(r.from,-len),to:addDays(r.from,-1),label:'Previous '+len+'d'}}
const QUEUE_FLOW=['Scheduled','Arrived','Checked In','Waiting','In Consultation','In Treatment','Completed'];
const nextQueueStatus=st=>{const i=QUEUE_FLOW.indexOf(st);return i>=0&&i<QUEUE_FLOW.length-1?QUEUE_FLOW[i+1]:null};
/* PIN lock (demo): only a salted SHA-256 hash is stored, never the PIN itself. */
const pinValid=pin=>/^\d{4,6}$/.test(String(pin||''));
async function hashPin(username,pin){
  const subtle=(typeof crypto!=='undefined'&&crypto.subtle)||(typeof globalThis!=='undefined'&&globalThis.crypto&&globalThis.crypto.subtle);
  if(!subtle)throw new Error('crypto.subtle unavailable (needs a secure context)');
  const data=new TextEncoder().encode('healwell-demo-pin:'+username+':'+pin);
  const buf=await subtle.digest('SHA-256',data);
  return [...new Uint8Array(buf)].map(b=>b.toString(16).padStart(2,'0')).join('');
}
const verifyPinHash=async(username,pin,hash)=>!!hash&&(await hashPin(username,pin))===hash;
const PIN_MAX_FAILS=5,PIN_LOCKOUT_MS=60000;
function registerPinFailure(rec,now){
  const fails=((rec&&rec.fails)||0)+1;
  if(fails>=PIN_MAX_FAILS)return{...(rec||{}),fails:0,lockedUntil:now+PIN_LOCKOUT_MS,locked:true};
  return{...(rec||{}),fails,lockedUntil:0,locked:false};
}
const pinLockRemaining=(rec,now)=>Math.max(0,Math.ceil((((rec&&rec.lockedUntil)||0)-now)/1000));
if(typeof module!=='undefined'&&module.exports)module.exports={dateRangeFor,inRange,invoiceCalc,findDuplicates,findConflict,stockStatus,paginate,toCSV,addDays,levenshtein,pct,prevRange,nextQueueStatus,QUEUE_FLOW,pinValid,hashPin,verifyPinHash,registerPinFailure,pinLockRemaining,PIN_MAX_FAILS,PIN_LOCKOUT_MS};

/* ---------- Seed (fictional DEMO data) ---------- */
const SERVICES=['Initial Consultation','Sports Injury Rehabilitation','Stroke Rehabilitation','Muscle Rehabilitation','Posture Correction','Physiotherapy Session','10-Session Physio Package','Stroke Rehab Package'];
const PAY_METHODS=['Cash','eSewa','Khalti','Fonepay','Bank'];
const ROOMS=['Room 1','Room 2','Physio Hall','Assessment Room'];
const REGIONS=['Neck','Shoulder','Elbow','Wrist / Hand','Back','Hip','Knee','Ankle / Foot','Sports Injury','Neurological','Post-operative'];
const TEMPLATES={
 'Neck':{location:'Neck / cervical',rom:'Cervical rotation 45° each side',strength:'Deep neck flexors 3/5',posture:'Forward head posture',diagnosis:'Mechanical neck pain (demo)',goals:'Pain ≤2/10, full desk-work tolerance',tests:'Spurling negative (demo), ULTT screen'},
 'Shoulder':{location:'Shoulder',rom:'Flexion 120°, abduction 110°',strength:'Rotator cuff 3+/5',posture:'Rounded shoulders',diagnosis:'Rotator cuff tendinopathy (demo)',goals:'Overhead reach without pain',tests:'Painful arc, empty-can (demo)'},
 'Elbow':{location:'Elbow / forearm',rom:'Extension lag 10°',strength:'Wrist extensors 3/5',posture:'—',diagnosis:'Lateral elbow tendinopathy (demo)',goals:'Grip 25kg pain-free',tests:'Cozen test positive (demo)'},
 'Wrist / Hand':{location:'Wrist / hand',rom:'Wrist extension 50°',strength:'Grip 12kg (demo)',posture:'—',diagnosis:'Wrist sprain recovery (demo)',goals:'Full grip for daily tasks',tests:'Watson shift screen (demo)'},
 'Back':{location:'Lower back',rom:'Lumbar flexion 40°',strength:'Core 3/5',posture:'Anterior pelvic tilt',diagnosis:'Mechanical lower back pain (demo)',goals:'Pain ≤2/10, lift 10kg',tests:'SLR 60° (demo), slump screen'},
 'Hip':{location:'Hip / groin',rom:'Hip IR 25°, flexion 100°',strength:'Glute med 3/5',posture:'Trendelenburg sign',diagnosis:'Hip impingement pattern (demo)',goals:'Walk 30 min pain-free',tests:'FADIR positive (demo)'},
 'Knee':{location:'Knee',rom:'Flexion 110°, extension 0°',strength:'Quadriceps 3+/5',posture:'Valgus on squat',diagnosis:'Patellofemoral pain (demo)',goals:'Stairs without pain',tests:'Single-leg squat, Clarke sign (demo)'},
 'Ankle / Foot':{location:'Ankle / foot',rom:'Dorsiflexion 8cm knee-to-wall',strength:'Calf raises 8 reps',posture:'Over-pronation',diagnosis:'Lateral ankle sprain (demo)',goals:'Single-leg balance 30s',tests:'Anterior drawer (demo)'},
 'Sports Injury':{location:'Sport-specific (demo)',rom:'Sport range screened',strength:'Limb symmetry 80% (demo)',posture:'Landing mechanics review',diagnosis:'Sports injury rehab (demo)',goals:'Return-to-sport test pass',tests:'Hop test battery (demo)'},
 'Neurological':{location:'Neurological (demo)',rom:'Passive ROM full',strength:'Affected side 2-3/5',posture:'Sitting balance fair',diagnosis:'Stroke rehabilitation (demo)',goals:'Walk 50m with support',tests:'Berg balance screen (demo)'},
 'Post-operative':{location:'Post-operative site (demo)',rom:'Per surgeon protocol',strength:'Graded loading',posture:'Protected gait',diagnosis:'Post-operative rehab (demo)',goals:'Protocol milestones on time',tests:'Wound / swelling check (demo)'}};
function seed(){return{
 patients:[
  {id:1,name:'Demo Patient A',phone:'9800000001',age:34,gender:'Male',condition:'Lower back pain (demo)',blood:'B+',emergency:'9800000011',code:'HW-P-0001',address:'Pokhara (demo)',created:offset(-55),consent:'Signed (demo)'},
  {id:2,name:'Demo Patient B',phone:'9800000002',age:47,gender:'Female',condition:'Knee pain (demo)',blood:'O+',emergency:'9800000012',code:'HW-P-0002',address:'Pokhara (demo)',created:offset(-48),consent:'Signed (demo)'},
  {id:3,name:'Demo Patient C',phone:'9800000003',age:26,gender:'Male',condition:'Sports injury (demo)',blood:'A+',emergency:'9800000013',code:'HW-P-0003',address:'Pokhara (demo)',created:offset(-20),consent:'Pending'},
  {id:4,name:'Demo Patient D',phone:'9800000004',age:61,gender:'Female',condition:'Stroke rehab (demo)',blood:'AB+',emergency:'9800000014',code:'HW-P-0004',address:'Pokhara (demo)',created:offset(-45),consent:'Signed (demo)'},
  {id:5,name:'Demo Patient E',phone:'9800000005',age:29,gender:'Female',condition:'Neck pain (demo)',blood:'B-',emergency:'9800000015',code:'HW-P-0005',address:'Pokhara (demo)',created:offset(-9),consent:'Pending'},
  {id:6,name:'Demo Patient F',phone:'9800000006',age:38,gender:'Male',condition:'Shoulder pain (demo)',blood:'O-',emergency:'9800000016',code:'HW-P-0006',address:'Pokhara (demo)',created:offset(-4),consent:'Signed (demo)'},
  {id:7,name:'Demo Patient G',phone:'9800000007',age:52,gender:'Female',condition:'Hip pain (demo)',blood:'A-',emergency:'9800000017',code:'HW-P-0007',address:'Pokhara (demo)',created:offset(-2),consent:'Signed (demo)'},
  {id:8,name:'Demo Patient H',phone:'9800000008',age:23,gender:'Female',condition:'Ankle sprain (demo)',blood:'B+',emergency:'9800000018',code:'HW-P-0008',address:'Pokhara (demo)',created:today(),consent:'Pending'}],
 appointments:[
  {id:1,patientId:4,date:today(),time:'08:30',duration:60,doctor:'Demo Physio',room:'Physio Hall',service:'Stroke Rehabilitation',status:'Completed'},
  {id:2,patientId:1,date:today(),time:'09:00',duration:45,doctor:'Demo Physio',room:'Room 1',service:'Physiotherapy Session',status:'In Treatment'},
  {id:3,patientId:2,date:today(),time:'10:00',duration:45,doctor:'Demo Physio',room:'Physio Hall',service:'Muscle Rehabilitation',status:'Waiting'},
  {id:4,patientId:5,date:today(),time:'10:30',duration:30,doctor:'Demo Doctor',room:'Room 2',service:'Posture Correction',status:'Checked In'},
  {id:5,patientId:3,date:today(),time:'11:00',duration:30,doctor:'Demo Doctor',room:'Room 1',service:'Sports Injury Rehabilitation',status:'Arrived'},
  {id:6,patientId:6,date:today(),time:'11:30',duration:30,doctor:'Demo Doctor',room:'Assessment Room',service:'Initial Consultation',status:'Scheduled'},
  {id:7,patientId:1,date:offset(3),time:'10:00',duration:45,doctor:'Demo Physio',room:'Room 1',service:'Physiotherapy Session',status:'Scheduled'},
  {id:8,patientId:4,date:offset(2),time:'09:00',duration:60,doctor:'Demo Physio',room:'Physio Hall',service:'Stroke Rehabilitation',status:'Scheduled'},
  {id:9,patientId:7,date:offset(4),time:'12:00',duration:30,doctor:'Demo Doctor',room:'Room 2',service:'Initial Consultation',status:'Scheduled'},
  {id:10,patientId:2,date:offset(7),time:'11:00',duration:45,doctor:'Demo Physio',room:'Physio Hall',service:'Muscle Rehabilitation',status:'Scheduled'},
  {id:11,patientId:5,date:offset(-1),time:'12:00',duration:30,doctor:'Demo Doctor',room:'Room 2',service:'Posture Correction',status:'Completed'},
  {id:12,patientId:1,date:offset(-2),time:'10:00',duration:45,doctor:'Demo Physio',room:'Room 1',service:'Physiotherapy Session',status:'Completed'},
  {id:13,patientId:2,date:offset(-3),time:'11:00',duration:45,doctor:'Demo Physio',room:'Physio Hall',service:'Muscle Rehabilitation',status:'No-show'},
  {id:14,patientId:4,date:offset(-4),time:'09:00',duration:60,doctor:'Demo Physio',room:'Physio Hall',service:'Stroke Rehabilitation',status:'Completed'},
  {id:15,patientId:3,date:offset(-5),time:'10:30',duration:30,doctor:'Demo Doctor',room:'Room 1',service:'Sports Injury Rehabilitation',status:'Completed'},
  {id:16,patientId:1,date:offset(-7),time:'10:00',duration:45,doctor:'Demo Physio',room:'Room 1',service:'Physiotherapy Session',status:'Completed'},
  {id:17,patientId:2,date:offset(-9),time:'11:00',duration:45,doctor:'Demo Physio',room:'Physio Hall',service:'Muscle Rehabilitation',status:'Completed'},
  {id:18,patientId:6,date:offset(-6),time:'13:00',duration:30,doctor:'Demo Doctor',room:'Room 2',service:'Initial Consultation',status:'Cancelled'},
  {id:19,patientId:4,date:offset(-11),time:'09:00',duration:60,doctor:'Demo Physio',room:'Physio Hall',service:'Stroke Rehabilitation',status:'Completed'},
  {id:20,patientId:1,date:offset(-12),time:'10:00',duration:45,doctor:'Demo Physio',room:'Room 1',service:'Muscle Rehabilitation',status:'Completed'},
  {id:21,patientId:5,date:offset(-13),time:'12:00',duration:30,doctor:'Demo Doctor',room:'Room 2',service:'Initial Consultation',status:'Completed'},
  {id:22,patientId:2,date:offset(-16),time:'11:00',duration:45,doctor:'Demo Physio',room:'Physio Hall',service:'Muscle Rehabilitation',status:'Completed'},
  {id:23,patientId:3,date:offset(-18),time:'10:30',duration:30,doctor:'Demo Doctor',room:'Room 1',service:'Sports Injury Rehabilitation',status:'Cancelled'},
  {id:24,patientId:4,date:offset(-21),time:'09:00',duration:60,doctor:'Demo Physio',room:'Physio Hall',service:'Stroke Rehabilitation',status:'Completed'},
  {id:25,patientId:1,date:offset(-24),time:'10:00',duration:45,doctor:'Demo Physio',room:'Room 1',service:'Muscle Rehabilitation',status:'Completed'},
  {id:26,patientId:2,date:offset(-28),time:'11:00',duration:45,doctor:'Demo Physio',room:'Physio Hall',service:'Muscle Rehabilitation',status:'No-show'},
  {id:27,patientId:4,date:offset(-35),time:'09:00',duration:60,doctor:'Demo Physio',room:'Physio Hall',service:'Stroke Rehabilitation',status:'Completed'},
  {id:28,patientId:1,date:offset(-40),time:'10:00',duration:30,doctor:'Demo Doctor',room:'Room 1',service:'Initial Consultation',status:'Completed'},
  {id:29,patientId:2,date:offset(-44),time:'11:00',duration:30,doctor:'Demo Doctor',room:'Room 2',service:'Initial Consultation',status:'Completed'},
  {id:30,patientId:7,date:offset(-1),time:'12:00',duration:30,doctor:'Demo Doctor',room:'Room 2',service:'Initial Consultation',status:'Cancelled'}],
 treatments:[
  {id:1,patientId:1,service:'Muscle Rehabilitation',sessionsTotal:10,sessionsDone:4,note:'Demo plan: core strengthening',goal:'Pain ≤2/10, return to desk work',frequency:'3×/week',pkg:'10-Session Physio Package'},
  {id:2,patientId:4,service:'Stroke Rehabilitation',sessionsTotal:12,sessionsDone:8,note:'Demo plan: gait training',goal:'Walk 50m with support',frequency:'Daily',pkg:'Stroke Rehab Package'},
  {id:3,patientId:2,service:'Muscle Rehabilitation',sessionsTotal:8,sessionsDone:3,note:'Demo plan: quadriceps strengthening',goal:'Stairs without pain',frequency:'2×/week',pkg:'10-Session Physio Package'},
  {id:4,patientId:5,service:'Posture Correction',sessionsTotal:6,sessionsDone:2,note:'Demo plan: neck / posture',goal:'Desk work 4h pain-free',frequency:'2×/week',pkg:''}],
 assessments:[
  {id:1,patientId:1,date:offset(-40),type:'Initial',region:'Back',status:'Completed',pain:8,location:'Lower back',duration:'3 weeks',rom:'Lumbar flexion 40°',strength:'Core 3/5',posture:'Anterior pelvic tilt',diagnosis:'Mechanical lower back pain (demo)',goals:'Pain ≤2, lift 10kg',tests:'SLR 60° (demo)',followUp:offset(-14)},
  {id:2,patientId:1,date:offset(-14),type:'Reassessment',region:'Back',status:'Completed',pain:5,location:'Lower back',duration:'Improving',rom:'Lumbar flexion 60°',strength:'Core 4-/5',posture:'Improving',diagnosis:'Mechanical lower back pain (demo)',goals:'Pain ≤2, lift 10kg',tests:'SLR 75° (demo)',followUp:offset(-1)},
  {id:3,patientId:4,date:offset(-42),type:'Initial',region:'Neurological',status:'Completed',pain:6,location:'Affected side (demo)',duration:'Post-stroke',rom:'Passive ROM full',strength:'Affected side 2/5',posture:'Sitting balance fair',diagnosis:'Stroke rehabilitation (demo)',goals:'Walk 50m with support',tests:'Berg balance screen (demo)',followUp:offset(-21)},
  {id:4,patientId:4,date:offset(-21),type:'Reassessment',region:'Neurological',status:'Completed',pain:4,location:'Affected side (demo)',duration:'Improving',rom:'Active-assisted ROM',strength:'Affected side 3/5',posture:'Standing with support',diagnosis:'Stroke rehabilitation (demo)',goals:'Walk 50m with support',tests:'Berg balance improved (demo)',followUp:offset(-3)},
  {id:5,patientId:4,date:offset(-3),type:'Final',region:'Neurological',status:'Completed',pain:2,location:'Affected side (demo)',duration:'—',rom:'Active ROM good',strength:'Affected side 4-/5',posture:'Walks with stick',diagnosis:'Stroke rehabilitation (demo)',goals:'Maintain home program',tests:'Walks 50m with stick (demo)',followUp:offset(14)},
  {id:6,patientId:2,date:offset(-44),type:'Initial',region:'Knee',status:'Completed',pain:7,location:'Knee',duration:'2 months',rom:'Flexion 110°',strength:'Quadriceps 3+/5',posture:'Valgus on squat',diagnosis:'Patellofemoral pain (demo)',goals:'Stairs without pain',tests:'Single-leg squat (demo)',followUp:today()},
  {id:7,patientId:3,date:today(),type:'Initial',region:'Sports Injury',status:'Pending',pain:6,location:'Sport-specific (demo)',duration:'1 week',rom:'To assess',strength:'To assess',posture:'To assess',diagnosis:'Awaiting assessment (demo)',goals:'Return to sport',tests:'Hop test battery planned',followUp:offset(7)},
  {id:8,patientId:6,date:today(),type:'Initial',region:'Shoulder',status:'Pending',pain:6,location:'Shoulder',duration:'3 weeks',rom:'To assess',strength:'To assess',posture:'Rounded shoulders',diagnosis:'Awaiting assessment (demo)',goals:'Overhead reach pain-free',tests:'Painful arc planned',followUp:offset(7)},
  {id:9,patientId:5,date:offset(-9),type:'Initial',region:'Neck',status:'Completed',pain:6,location:'Neck / cervical',duration:'1 month',rom:'Rotation 45°',strength:'Deep neck flexors 3/5',posture:'Forward head posture',diagnosis:'Mechanical neck pain (demo)',goals:'Desk work pain-free',tests:'Spurling negative (demo)',followUp:offset(1)}],
 physioSessions:[
  {id:1,patientId:1,treatmentId:1,date:offset(-24),painBefore:8,painAfter:6,note:'Heat + mobilization (demo)',therapist:'Demo Physio',sets:3,reps:10,duration:45,intensity:'Moderate',equipment:'Hot pack, TENS Machine (demo)'},
  {id:2,patientId:1,treatmentId:1,date:offset(-16),painBefore:6,painAfter:4,note:'Core exercises (demo)',therapist:'Demo Physio',sets:3,reps:12,duration:45,intensity:'Moderate',equipment:'Resistance Bands (demo)'},
  {id:3,patientId:1,treatmentId:1,date:offset(-7),painBefore:5,painAfter:3,note:'Strength progression (demo)',therapist:'Demo Physio',sets:4,reps:12,duration:45,intensity:'High',equipment:'Therapy Ball (demo)'},
  {id:4,patientId:1,treatmentId:1,date:offset(-2),painBefore:4,painAfter:2,note:'Loaded carry practice (demo)',therapist:'Demo Physio',sets:4,reps:10,duration:40,intensity:'High',equipment:'Dumbbells (demo)'},
  {id:5,patientId:4,treatmentId:2,date:offset(-21),painBefore:5,painAfter:4,note:'Gait training (demo)',therapist:'Demo Physio',sets:5,reps:6,duration:60,intensity:'Low',equipment:'Parallel Bars (demo)'},
  {id:6,patientId:4,treatmentId:2,date:offset(-11),painBefore:4,painAfter:3,note:'Sit-to-stand practice (demo)',therapist:'Demo Physio',sets:4,reps:8,duration:55,intensity:'Moderate',equipment:'Parallel Bars (demo)'},
  {id:7,patientId:4,treatmentId:2,date:offset(-4),painBefore:3,painAfter:2,note:'Walking with stick (demo)',therapist:'Demo Physio',sets:4,reps:10,duration:50,intensity:'Moderate',equipment:'Walking Stick (demo)'},
  {id:8,patientId:2,treatmentId:3,date:offset(-16),painBefore:7,painAfter:5,note:'Quadriceps setting (demo)',therapist:'Demo Physio',sets:3,reps:15,duration:40,intensity:'Low',equipment:'Resistance Bands (demo)'},
  {id:9,patientId:2,treatmentId:3,date:offset(-9),painBefore:6,painAfter:4,note:'Step-ups (demo)',therapist:'Demo Physio',sets:3,reps:10,duration:45,intensity:'Moderate',equipment:'Step Platform (demo)'},
  {id:10,patientId:5,treatmentId:4,date:offset(-1),painBefore:6,painAfter:4,note:'Neck mobility + posture (demo)',therapist:'Demo Physio',sets:3,reps:10,duration:30,intensity:'Low',equipment:'Hot pack'}],
 invoices:[
  {id:1,patientId:1,service:'Initial Consultation',subtotal:600,discountPct:0,taxPct:0,total:600,paid:600,date:offset(-40),payments:[{date:offset(-40),amount:600,method:'Cash'}]},
  {id:2,patientId:2,service:'Initial Consultation',subtotal:600,discountPct:0,taxPct:0,total:600,paid:600,date:offset(-44),payments:[{date:offset(-44),amount:600,method:'eSewa'}]},
  {id:3,patientId:1,service:'10-Session Physio Package',pkg:'10-Session Physio Package',subtotal:8000,discountPct:10,taxPct:0,total:7200,paid:7200,date:offset(-24),payments:[{date:offset(-24),amount:4000,method:'Bank'},{date:offset(-16),amount:3200,method:'Fonepay'}]},
  {id:4,patientId:4,service:'Stroke Rehab Package',pkg:'Stroke Rehab Package',subtotal:12000,discountPct:0,taxPct:0,total:12000,paid:9000,date:offset(-35),payments:[{date:offset(-35),amount:6000,method:'Bank'},{date:offset(-11),amount:3000,method:'Cash'}]},
  {id:5,patientId:2,service:'10-Session Physio Package',pkg:'10-Session Physio Package',subtotal:8000,discountPct:5,taxPct:0,total:7600,paid:3800,date:offset(-16),payments:[{date:offset(-16),amount:3800,method:'Khalti'}]},
  {id:6,patientId:3,service:'Sports Injury Rehabilitation',subtotal:2000,discountPct:0,taxPct:13,total:2260,paid:0,date:offset(-5),payments:[]},
  {id:7,patientId:5,service:'Posture Correction',subtotal:900,discountPct:0,taxPct:0,total:900,paid:900,date:offset(-13),payments:[{date:offset(-13),amount:900,method:'Khalti'}]},
  {id:8,patientId:5,service:'Physiotherapy Session',subtotal:800,discountPct:0,taxPct:0,total:800,paid:800,date:offset(-1),payments:[{date:offset(-1),amount:800,method:'Cash'}]},
  {id:9,patientId:6,service:'Initial Consultation',subtotal:600,discountPct:0,taxPct:0,total:600,paid:600,date:today(),payments:[{date:today(),amount:600,method:'Fonepay'}]},
  {id:10,patientId:2,service:'Muscle Rehabilitation',subtotal:1500,discountPct:10,taxPct:0,total:1350,paid:1000,date:today(),payments:[{date:today(),amount:1000,method:'eSewa'}]},
  {id:11,patientId:7,service:'Initial Consultation',subtotal:600,discountPct:0,taxPct:0,total:600,paid:0,date:offset(-1),payments:[]},
  {id:12,patientId:4,service:'Physiotherapy Session',subtotal:1000,discountPct:0,taxPct:0,total:1000,paid:1000,date:today(),payments:[{date:today(),amount:1000,method:'Cash'}]}],
 expenses:[
  {id:1,title:'Clinic supplies (demo)',category:'Supplies',amount:2500,date:today()},
  {id:2,title:'Electricity (demo)',category:'Utilities',amount:1800,date:offset(-2)},
  {id:3,title:'Rent share (demo)',category:'Rent',amount:15000,date:offset(-10)},
  {id:4,title:'Marketing (demo)',category:'Marketing',amount:3000,date:offset(-18)},
  {id:5,title:'Rent share (demo)',category:'Rent',amount:15000,date:offset(-40)},
  {id:6,title:'Equipment maintenance (demo)',category:'Supplies',amount:2200,date:offset(-33)}],
 staff:[
  {id:1,name:'Demo Admin',role:'Admin',phone:'9800000101',active:'Yes',qualification:'BBA (demo)',specialty:'Operations',fee:0},
  {id:2,name:'Demo Doctor',role:'Doctor',phone:'9800000102',active:'Yes',qualification:'MBBS (demo)',specialty:'General',fee:600},
  {id:3,name:'Demo Physio',role:'Doctor',phone:'9800000103',active:'Yes',qualification:'BPT (demo)',specialty:'Physiotherapy',fee:800},
  {id:4,name:'Demo Receptionist',role:'Receptionist',phone:'9800000104',active:'Yes',qualification:'+2 (demo)',specialty:'Front desk',fee:0},
  {id:5,name:'Demo Accountant',role:'Accountant',phone:'9800000105',active:'Yes',qualification:'BBS (demo)',specialty:'Accounts',fee:0},
  {id:6,name:'Demo Staff',role:'Staff',phone:'9800000108',active:'Yes',qualification:'—',specialty:'Support',fee:0}],
 attendance:[{id:1,staffId:2,date:today(),status:'Present'},{id:2,staffId:3,date:today(),status:'Present'},{id:3,staffId:4,date:today(),status:'Present'},{id:4,staffId:6,date:offset(-1),status:'Present'},{id:5,staffId:6,date:offset(-2),status:'Late'},{id:6,staffId:5,date:offset(-1),status:'Present'}],
 leaves:[{id:1,staffId:6,from:offset(5),to:offset(6),reason:'Personal (demo)',status:'Pending'}],
 inventory:[
  {id:1,name:'TENS Machine (demo)',type:'Equipment',sku:'EQ-001',qty:2,unit:'unit',reorder:1,expiry:'',supplier:'Demo Supplier B',price:12000,location:'Room 1'},
  {id:2,name:'Ultrasound Therapy Unit (demo)',type:'Equipment',sku:'EQ-002',qty:1,unit:'unit',reorder:1,expiry:'',supplier:'Demo Supplier B',price:45000,location:'Physio Hall'},
  {id:3,name:'Resistance Bands (demo)',type:'Equipment',sku:'EQ-003',qty:15,unit:'set',reorder:5,expiry:'',supplier:'Demo Supplier A',price:800,location:'Physio Hall'},
  {id:4,name:'Therapy Balls (demo)',type:'Equipment',sku:'EQ-004',qty:4,unit:'pcs',reorder:2,expiry:'',supplier:'Demo Supplier A',price:1500,location:'Physio Hall'},
  {id:5,name:'Parallel Bars (demo)',type:'Equipment',sku:'EQ-005',qty:1,unit:'set',reorder:1,expiry:'',supplier:'Demo Supplier B',price:28000,location:'Physio Hall'},
  {id:6,name:'Hot Packs (demo)',type:'Supplies',sku:'SUP-001',qty:3,unit:'pcs',reorder:5,expiry:offset(90),supplier:'Demo Supplier A',price:600,location:'Room 2'},
  {id:7,name:'Clinic Towels (demo)',type:'Supplies',sku:'SUP-002',qty:24,unit:'pcs',reorder:10,expiry:'',supplier:'Demo Supplier A',price:250,location:'Store'},
  {id:8,name:'Ultrasound Gel (demo)',type:'Supplies',sku:'SUP-003',qty:2,unit:'bottle',reorder:4,expiry:offset(25),supplier:'Demo Supplier A',price:450,location:'Physio Hall'},
  {id:9,name:'Step Platform (demo)',type:'Equipment',sku:'EQ-006',qty:2,unit:'pcs',reorder:1,expiry:'',supplier:'Demo Supplier B',price:3500,location:'Physio Hall'}],
 suppliers:[{id:1,name:'Demo Supplier A',phone:'9800000201',address:'Pokhara (demo)'},{id:2,name:'Demo Supplier B',phone:'9800000202',address:'Kathmandu (demo)'}],
 stockMoves:[{id:1,itemId:3,date:offset(-3),kind:'In',qty:20,note:'Opening stock (demo)'},{id:2,itemId:6,date:offset(-1),kind:'Out',qty:2,note:'In use — Room 2 (demo)'}],
 exercises:[
  {id:1,name:'Chin Tucks (demo)',region:'Neck',sets:3,reps:10,hold:'5 sec',instructions:'Sit tall, gently draw chin straight back, hold, relax.',caution:'Stop if dizzy.'},
  {id:2,name:'Wall Angels (demo)',region:'Shoulder',sets:3,reps:10,hold:'—',instructions:'Back to wall, slide arms up and down slowly.',caution:'Keep ribs down.'},
  {id:3,name:'Eccentric Wrist Extension (demo)',region:'Elbow',sets:3,reps:15,hold:'3 sec lower',instructions:'Lower light weight slowly with forearm supported.',caution:'Mild discomfort only.'},
  {id:4,name:'Bird-Dog (demo)',region:'Back',sets:3,reps:8,hold:'5 sec',instructions:'On all fours, extend opposite arm and leg, keep trunk still.',caution:'Breathe normally.'},
  {id:5,name:'Glute Bridge (demo)',region:'Hip',sets:3,reps:12,hold:'3 sec',instructions:'Lift hips until trunk and thighs align, lower slowly.',caution:'Avoid back arching.'},
  {id:6,name:'Terminal Knee Extension (demo)',region:'Knee',sets:3,reps:15,hold:'2 sec',instructions:'Band behind knee, straighten fully, control return.',caution:'Keep heel down.'},
  {id:7,name:'Single-Leg Balance (demo)',region:'Ankle / Foot',sets:3,reps:1,hold:'30 sec',instructions:'Stand on one leg near support, progress eyes closed.',caution:'Use support nearby.'},
  {id:8,name:'Sit-to-Stand (demo)',region:'Neurological',sets:4,reps:8,hold:'—',instructions:'Stand from chair with minimal hand support, sit slowly.',caution:'Supervision if unsteady.'},
  {id:9,name:'Nordic Curl Eccentric (demo)',region:'Sports Injury',sets:3,reps:5,hold:'Slow lower',instructions:'Kneeling, lower body slowly from knees with ankles held.',caution:'Advanced — physio guidance.'},
  {id:10,name:'Heel Slides (demo)',region:'Post-operative',sets:3,reps:10,hold:'5 sec',instructions:'Slide heel toward body within protocol range.',caution:'Follow surgeon protocol.'}],
 homePrograms:[
  {id:1,patientId:1,exerciseId:4,sets:3,reps:8,frequency:'Daily',note:'Morning routine (demo)',assigned:offset(-7),status:'Active'},
  {id:2,patientId:2,exerciseId:6,sets:3,reps:15,frequency:'Daily',note:'Both legs (demo)',assigned:offset(-9),status:'Active'},
  {id:3,patientId:4,exerciseId:8,sets:4,reps:8,frequency:'2× daily',note:'With family support (demo)',assigned:offset(-11),status:'Active'},
  {id:4,patientId:5,exerciseId:1,sets:3,reps:10,frequency:'Hourly at desk',note:'Desk breaks (demo)',assigned:offset(-1),status:'Active'}],
 tasks:[
  {id:1,title:'Prepare Physio Hall for morning sessions (demo)',assigneeId:6,priority:'High',deadline:today(),status:'In Progress',comments:[{by:'Demo Admin',date:today(),text:'Bands and balls ready (demo).'}]},
  {id:2,title:'Call patients with dues over 14 days (demo)',assigneeId:4,priority:'High',deadline:offset(1),status:'Pending',comments:[]},
  {id:3,title:'Reconcile eSewa / Khalti receipts (demo)',assigneeId:5,priority:'Medium',deadline:offset(2),status:'Pending',comments:[]},
  {id:4,title:'Check hot pack stock and reorder (demo)',assigneeId:6,priority:'Medium',deadline:offset(3),status:'Pending',comments:[]},
  {id:5,title:'Update exercise handouts (demo)',assigneeId:3,priority:'Low',deadline:offset(5),status:'Completed',comments:[{by:'Demo Physio',date:offset(-1),text:'Printed set ready (demo).'}]},
  {id:6,title:'Weekly equipment safety check (demo)',assigneeId:6,priority:'High',deadline:offset(-1),status:'Pending',comments:[]},
  {id:7,title:'Confirm tomorrow appointments (demo)',assigneeId:4,priority:'Medium',deadline:today(),status:'Completed',comments:[]}],
 announcements:[
  {id:1,title:'Saturday closed (demo)',body:'Clinic remains closed on Saturdays. Sunday–Friday 8 AM–8 PM.',date:offset(-2),by:'Demo Admin'},
  {id:2,title:'New exercise handouts (demo)',body:'Updated home exercise sheets are at reception.',date:offset(-1),by:'Demo Physio'}],
 notifications:[
  {id:1,role:'Admin',title:'Stock alert (demo)',body:'Hot Packs below reorder level.',date:today(),read:false},
  {id:2,role:'Receptionist',title:'Queue update (demo)',body:'Demo Patient C has arrived.',date:today(),read:false},
  {id:3,role:'Doctor',title:'Reassessment due (demo)',body:'Demo Patient A follow-up was due yesterday.',date:today(),read:false},
  {id:4,role:'Accountant',title:'Outstanding dues (demo)',body:'Package balances need follow-up.',date:offset(-1),read:true},
  {id:5,role:'Staff',title:'Task due today (demo)',body:'Prepare Physio Hall for morning sessions.',date:today(),read:false},
  {id:6,role:'All',title:'Announcement (demo)',body:'Saturday closed — see announcements.',date:offset(-2),read:true}],
 communications:[
  {id:1,patientId:2,channel:'SMS (demo)',kind:'Appointment reminder',date:offset(-1),message:'Reminder: session today 10:00 (demo).',status:'Sent'},
  {id:2,patientId:1,channel:'WhatsApp (demo)',kind:'Follow-up',date:offset(-2),message:'How is your back pain today? (demo)',status:'Replied'},
  {id:3,patientId:5,channel:'SMS (demo)',kind:'Appointment reminder',date:today(),message:'Reminder: visit today 10:30 (demo).',status:'Sent'},
  {id:4,patientId:6,channel:'Call (demo)',kind:'Confirmation',date:today(),message:'Confirmed initial consultation 11:30 (demo).',status:'Sent'},
  {id:5,patientId:2,channel:'SMS (demo)',kind:'Payment reminder',date:offset(1),message:'Package balance reminder scheduled (demo).',status:'Scheduled'},
  {id:6,patientId:4,channel:'WhatsApp (demo)',kind:'Home program',date:offset(2),message:'Home exercise check-in scheduled (demo).',status:'Scheduled'}],
 users:[
  {id:1,staffId:1,username:'admin.demo',role:'Admin',active:'Yes',lastLogin:today(),failed:0},
  {id:2,staffId:2,username:'doctor.demo',role:'Doctor',active:'Yes',lastLogin:today(),failed:0},
  {id:3,staffId:3,username:'physio.demo',role:'Doctor',active:'Yes',lastLogin:today(),failed:1},
  {id:4,staffId:4,username:'reception.demo',role:'Receptionist',active:'Yes',lastLogin:today(),failed:0},
  {id:5,staffId:5,username:'accounts.demo',role:'Accountant',active:'Yes',lastLogin:offset(-1),failed:0},
  {id:6,staffId:6,username:'staff.demo',role:'Staff',active:'Yes',lastLogin:offset(-1),failed:2}],
 loginHistory:[
  {id:1,username:'admin.demo',role:'Admin',date:today(),time:'08:02',status:'Success',device:'Clinic PC (demo)'},
  {id:2,username:'reception.demo',role:'Receptionist',date:today(),time:'08:10',status:'Success',device:'Front desk (demo)'},
  {id:3,username:'physio.demo',role:'Doctor',date:today(),time:'08:15',status:'Success',device:'Tablet (demo)'},
  {id:4,username:'staff.demo',role:'Staff',date:offset(-1),time:'07:58',status:'Failed — wrong password (demo)',device:'Phone (demo)'},
  {id:5,username:'unknown.demo',role:'—',date:offset(-1),time:'22:41',status:'Failed — unknown user (demo)',device:'Unknown (demo)'},
  {id:6,username:'accounts.demo',role:'Accountant',date:offset(-1),time:'09:05',status:'Success',device:'Clinic PC (demo)'}],
 activityLog:[
  {id:1,date:today(),user:'Demo Admin',action:'Viewed executive dashboard (demo)'},
  {id:2,date:today(),user:'Demo Receptionist',action:'Checked in Demo Patient E (demo)'},
  {id:3,date:offset(-1),user:'Demo Accountant',action:'Recorded payment INV-8 (demo)'},
  {id:4,date:offset(-1),user:'Demo Physio',action:'Recorded session for Demo Patient E (demo)'},
  {id:5,date:offset(-2),user:'Demo Admin',action:'Reset a demo user password (demo)'}],
 refunds:[
  {id:1,invoiceId:7,patientId:5,amount:200,method:'Cash',date:offset(-12),reason:'Session shortened (demo)',status:'Completed'},
  {id:2,invoiceId:3,patientId:1,amount:500,method:'Bank',date:offset(-15),reason:'Package adjustment (demo)',status:'Completed'}],
 advances:[
  {id:1,patientId:3,amount:1000,balance:1000,method:'eSewa',date:offset(-1),note:'Advance for sports rehab (demo)'},
  {id:2,patientId:7,amount:600,balance:600,method:'Cash',date:offset(-1),note:'Advance for consultation (demo)'},
  {id:3,patientId:2,amount:2000,balance:1000,method:'Khalti',date:offset(-3),note:'Part applied to INV-10 (demo)'}],
 departments:[
  {id:1,name:'Physiotherapy',head:'Demo Physio',active:'Yes'},
  {id:2,name:'Consultation',head:'Demo Doctor',active:'Yes'},
  {id:3,name:'Rehabilitation',head:'Demo Physio',active:'Yes'},
  {id:4,name:'Administration',head:'Demo Admin',active:'Yes'}],
 rooms:[
  {id:1,name:'Room 1',type:'Treatment room',capacity:1,active:'Yes'},
  {id:2,name:'Room 2',type:'Treatment room',capacity:1,active:'Yes'},
  {id:3,name:'Physio Hall',type:'Exercise hall',capacity:6,active:'Yes'},
  {id:4,name:'Assessment Room',type:'Assessment',capacity:1,active:'Yes'}],
 servicePricing:[
  {id:1,name:'Initial Consultation',dept:'Consultation',price:600,duration:30,active:'Yes'},
  {id:2,name:'Physiotherapy Session',dept:'Physiotherapy',price:800,duration:45,active:'Yes'},
  {id:3,name:'Muscle Rehabilitation',dept:'Physiotherapy',price:1500,duration:45,active:'Yes'},
  {id:4,name:'Sports Injury Rehabilitation',dept:'Rehabilitation',price:2000,duration:30,active:'Yes'},
  {id:5,name:'Stroke Rehabilitation',dept:'Rehabilitation',price:1800,duration:60,active:'Yes'},
  {id:6,name:'Posture Correction',dept:'Physiotherapy',price:900,duration:30,active:'Yes'},
  {id:7,name:'10-Session Physio Package',dept:'Physiotherapy',price:8000,duration:45,active:'Yes'},
  {id:8,name:'Stroke Rehab Package',dept:'Rehabilitation',price:12000,duration:60,active:'Yes'}],
 holidays:[
  {id:1,name:'Saturday weekly off (demo)',date:offset(3),note:'Clinic closed'},
  {id:2,name:'Public holiday (demo)',date:offset(17),note:'Clinic closed'},
  {id:3,name:'Staff training day (demo)',date:offset(31),note:'Morning closed'}],
 settings:{clinic:'HEALWELL Healthcare',tagline:'HEALTHCARE PVT LTD',address:'Malepatan-5, Pokhara',phone:'9856082233',email:'carehealwell@gmail.com',pan:'624728412',fee:600,taxPct:0,discountPct:0,slot:30,theme:'light',accent:'#0e9594',
  openTime:'08:00',closeTime:'20:00',closedDay:'Saturday',policyCancellation:'Free reschedule up to 4 hours before (demo).',policyLate:'Late arrival may shorten the session (demo).',policyNoShow:'Two no-shows may need advance payment (demo).',
  invoicePrefix:'HW-INV-',invoiceFooter:'Thank you for choosing HealWell. Please bring this bill on your next visit.',invoiceDueDays:7}
}}
/* ---------- Load + migrate (merge defaults, never crash) ---------- */
const KEY='healwell_demo_v2';
const store=(typeof localStorage!=='undefined')?localStorage:{getItem:()=>null,setItem:()=>{},removeItem:()=>{}};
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
  const ROLE_LIST=['Admin','Doctor','Receptionist','Accountant','Staff'];
  db.staff=db.staff.filter(u=>ROLE_LIST.includes(u.role));
  db.users=(db.users||[]).filter(u=>ROLE_LIST.includes(u.role));
  db.inventory=db.inventory.filter(i=>['Equipment','Supplies'].includes(i.type));
  const statusMap={'Confirmed':'Scheduled','Pending':'Scheduled','Checked-in':'Checked In'};
  db.appointments.forEach(a=>{if(statusMap[a.status])a.status=statusMap[a.status]});
  db.assessments.forEach(a=>{a.type=a.type||'Initial';a.region=a.region||'Back';a.status=a.status||'Completed';a.followUp=a.followUp||'';a.tests=a.tests||''});
  db.physioSessions.forEach(x=>{x.sets=x.sets??3;x.reps=x.reps??10;x.duration=x.duration??45;x.intensity=x.intensity||'Moderate';x.equipment=x.equipment||'—'});
  db.inventory.forEach(i=>{i.location=i.location||'Store'})
})();
const save=()=>store.setItem(KEY,JSON.stringify(db));

/* ---------- Roles & permissions ---------- */
const PERMS={
 Admin:{views:['dashboard','patients','appointments','queue','physio','exercises','billing','equipment','expenses','reports','staff','portal','settings'],label:'Admin / Owner',desc:'Full access — BI, clinic setup, users & everything.'},
 Doctor:{views:['dashboard','patients','appointments','queue','physio','exercises','portal'],label:'Doctor / Physio',desc:'Clinical — assessments, treatment, exercises. No money.'},
 Receptionist:{views:['dashboard','patients','appointments','queue','billing','portal'],label:'Receptionist',desc:'Front desk — booking, queue, reminders, payments.'},
 Accountant:{views:['dashboard','billing','expenses','reports'],label:'Accountant',desc:'Money — finance, refunds, advances, reports. No clinical.'},
 Staff:{views:['dashboard','appointments','queue','equipment','staff'],label:'Staff',desc:'Tasks, schedule, equipment & supplies, attendance.'}};
const NAV=[['dashboard','▦ Dashboard'],['patients','♟ Patients'],['appointments','📅 Appointments'],['queue','🧑‍🤝‍🧑 Reception Queue'],['physio','✚ Physio'],['exercises','🏃 Exercise Library'],['billing','🧾 Billing'],['equipment','🛠 Equipment & Supplies'],['expenses','💸 Expenses'],['reports','📊 Reports'],['staff','👥 Staff & Tasks'],['portal','🪪 Patient Portal'],['settings','⚙ Settings']];
let role=null,view='dashboard',query='';
/* ---------- Demo PIN lock: per-user PIN, hash-only storage, lockout, auto-lock ---------- */
const PIN_KEY='healwell_demo_pins_v1'; /* separate from db: never in JSON export/backup */
let currentUser=null,locked=false,lockedUser=null,pinCtx=null,pinTimer=null,autoLockTimer=null;
const AUTO_LOCK_MS=5*60*1000;
function loadPins(){try{return JSON.parse(store.getItem(PIN_KEY))||{}}catch(e){return{}}}
function savePins(p){store.setItem(PIN_KEY,JSON.stringify(p))}
const pinRecord=u=>loadPins()[u.username]||null;
const userName=u=>sname(u.staffId);
const initialsOf=name=>String(name||'?').split(/\s+/).map(w=>w[0]).filter(Boolean).slice(0,2).join('').toUpperCase();
function cleanupPin(){if(pinTimer){clearInterval(pinTimer);pinTimer=null}
  if(typeof document!=='undefined'&&pinCtx&&pinCtx.keyHandler)document.removeEventListener('keydown',pinCtx.keyHandler);
  pinCtx=null}
function beginPin(user,purpose){
  if(!user)return;
  if(user.active!=='Yes'){toast('⛔ '+user.username+' is inactive in this demo');return}
  if(typeof document!=='undefined')document.querySelectorAll('.modal-bg').forEach(m=>m.remove());
  const has=!!(pinRecord(user)&&pinRecord(user).hash);
  const stage=purpose==='change'?(has?'current':'set1'):(has?'enter':'set1');
  pinCtx={user,purpose,stage,buf:'',tempHash:null,msg:'',busy:false,justSet:false};
  render();
}
function cancelPin(){
  const p=pinCtx&&pinCtx.purpose;cleanupPin();
  if(p==='login'){render();return} /* back to user list */
  render(); /* switch/change/unlock-cancel returns to current screen state */
}
function lockApp(manual){
  if(!role||!currentUser||pinCtx)return;
  locked=true;lockedUser=currentUser;
  if(autoLockTimer){clearTimeout(autoLockTimer);autoLockTimer=null}
  beginPin(currentUser,'unlock');
  if(!manual)toast('🔒 Locked after 5 minutes of inactivity (demo)');
}
function resetAutoLock(){
  if(autoLockTimer)clearTimeout(autoLockTimer);
  if(!role||locked||pinCtx)return;
  autoLockTimer=setTimeout(()=>lockApp(false),AUTO_LOCK_MS);
}
if(typeof document!=='undefined'){
  ['pointerdown','keydown','touchstart'].forEach(ev=>document.addEventListener(ev,()=>{
    if(role&&!locked&&!pinCtx)resetAutoLock();
  },{passive:true}));
}
function pinSuccess(){
  const {user,purpose,justSet}=pinCtx;cleanupPin();
  if(purpose==='change'){render();toast('✅ PIN changed for '+user.username+' (demo)');resetAutoLock();return}
  if(purpose==='unlock'){locked=false;lockedUser=null;render();
    toast('🔓 Welcome back, '+userName(user));resetAutoLock();return}
  currentUser=user;role=user.role;locked=false;lockedUser=null;view='dashboard';user.failed=0;
  db.loginHistory.unshift({id:Date.now(),username:user.username,role:user.role,date:today(),
    time:new Date().toTimeString().slice(0,5),status:'Success',device:'Demo browser (PIN)'});
  logAct((purpose==='switch'?'Switched to ':'Logged in as ')+user.username+' ('+role+', PIN verified, demo)');
  save();render();
  toast((justSet?'✅ PIN set. ':'')+'Welcome, '+userName(user)+' — '+PERMS[role].label);
  resetAutoLock();
}
async function submitPin(){
  if(!pinCtx||pinCtx.busy)return;
  const ctx=pinCtx,user=ctx.user,pin=ctx.buf;
  const setMsg=m=>{ctx.msg=m;if(ctx.update)ctx.update()};
  if(!pinValid(pin)){setMsg('Enter a 4–6 digit PIN.');return}
  const pins=loadPins(),rec=pins[user.username]||{};
  if((ctx.stage==='enter'||ctx.stage==='current')&&pinLockRemaining(rec,Date.now())>0){
    setMsg('Too many wrong attempts. Try again in '+pinLockRemaining(rec,Date.now())+'s.');return}
  ctx.busy=true;if(ctx.update)ctx.update();
  try{
    if(ctx.stage==='set1'){ctx.tempHash=await hashPin(user.username,pin);
      ctx.stage='set2';ctx.buf='';ctx.msg='';ctx.busy=false;render();return}
    if(ctx.stage==='set2'){
      const h=await hashPin(user.username,pin);
      if(h!==ctx.tempHash){ctx.stage='set1';ctx.tempHash=null;ctx.buf='';ctx.busy=false;
        ctx.msg='PINs did not match — start again.';render();return}
      const p2=loadPins();p2[user.username]={hash:ctx.tempHash,fails:0,lockedUntil:0};savePins(p2);
      ctx.justSet=ctx.purpose!=='change';ctx.busy=false;pinSuccess();return}
    /* enter / current: verify against stored hash */
    const ok=await verifyPinHash(user.username,pin,rec.hash);
    if(ok){const p2=loadPins();p2[user.username]={...rec,fails:0,lockedUntil:0};savePins(p2);
      if(ctx.stage==='current'){ctx.stage='set1';ctx.buf='';ctx.msg='';ctx.busy=false;render();return}
      ctx.busy=false;pinSuccess();return}
    const next=registerPinFailure(rec,Date.now());
    const p2=loadPins();p2[user.username]={hash:rec.hash,fails:next.fails,lockedUntil:next.lockedUntil};savePins(p2);
    user.failed=(user.failed||0)+1;
    db.loginHistory.unshift({id:Date.now(),username:user.username,role:user.role,date:today(),
      time:new Date().toTimeString().slice(0,5),status:'Failed — wrong PIN (demo)',device:'Demo browser (PIN)'});
    save();ctx.buf='';ctx.busy=false;
    ctx.msg=next.locked?'Too many wrong attempts — locked for 60 seconds.'
      :'Wrong PIN. '+(PIN_MAX_FAILS-next.fails)+' attempt(s) left before a 60s lockout.';
    render();
  }catch(e){ctx.busy=false;setMsg('PIN check needs a secure (HTTPS) page in this browser.')}
}
function pinTitles(ctx){
  const name=userName(ctx.user);
  if(ctx.stage==='set1')return ctx.purpose==='change'?['Set a new PIN','Choose a new 4–6 digit PIN for '+ctx.user.username+'.']
    :['Create your PIN','First time for '+name+' — choose a 4–6 digit PIN. You will use it to unlock this demo.'];
  if(ctx.stage==='set2')return['Confirm your PIN','Enter the same PIN again to confirm.'];
  if(ctx.stage==='current')return['Change PIN','Enter your current PIN first, '+name+'.'];
  if(ctx.purpose==='unlock')return['Welcome back, '+name,'Enter your PIN to unlock.'];
  if(ctx.purpose==='switch')return['Switch to '+name,'Enter '+ctx.user.username+'’s PIN to switch — no free switching.'];
  return['Enter your PIN','Welcome, '+name+' — enter your PIN to continue.'];
}
function renderPinScreen(app){
  const ctx=pinCtx,user=ctx.user,[title,sub]=pinTitles(ctx);
  const rec=pinRecord(user)||{},remain=pinLockRemaining(rec,Date.now());
  const primary=ctx.stage==='set1'?'Continue':ctx.stage==='set2'?(ctx.purpose==='change'?'Save new PIN':'Set PIN & enter')
    :ctx.stage==='current'?'Verify PIN':ctx.purpose==='unlock'?'Unlock':'Enter demo';
  app.innerHTML=`<div class="pin-wrap"><div class="pin-card">
    <img class="pin-logo" src="assets/healwell-logo.svg" alt="HealWell">
    <span class="pin-avatar">${esc(initialsOf(userName(user)))}</span>
    <h1>${esc(title)}</h1><p class="pin-sub">${esc(sub)}</p>
    <p class="pin-user">${esc(userName(user))} · ${esc(PERMS[user.role].label)} · ${esc(user.username)}</p>
    <div class="pin-dots" id="pinDots" aria-label="PIN entry"></div>
    <input id="pinInput" class="pin-input" type="password" inputmode="numeric" pattern="[0-9]*"
      maxlength="6" autocomplete="off" placeholder="PIN (4–6 digits)" aria-label="PIN" value="${esc(ctx.buf)}">
    <p class="pin-msg" id="pinMsg" role="alert">${esc(remain>0?'Too many wrong attempts. Try again in '+remain+'s.':ctx.msg)}</p>
    <div class="pin-pad" id="pinPad">
      ${[1,2,3,4,5,6,7,8,9].map(n=>`<button type="button" class="pin-key" data-pin-key="${n}">${n}</button>`).join('')}
      <button type="button" class="pin-key pin-key-alt" data-pin-key="clear">C</button>
      <button type="button" class="pin-key" data-pin-key="0">0</button>
      <button type="button" class="pin-key pin-key-alt" data-pin-key="back" aria-label="Backspace">⌫</button>
    </div>
    <button class="btn btn-primary pin-submit" id="pinSubmit">${primary}</button>
    <div class="pin-links">
      ${ctx.purpose==='unlock'?`<button type="button" class="pin-link" id="pinSwitchUser">Switch user</button>`
        :`<button type="button" class="pin-link" id="pinCancel">${ctx.purpose==='login'?'← Choose a different user':'Cancel'}</button>`}
    </div>
    <p class="pin-demo-note">🧪 DEMO only — your PIN is stored only as a salted SHA-256 hash in this browser
      (never as plain text, never in data exports). 5 wrong tries = 60-second lockout.</p>
  </div></div>`;
  const dots=document.getElementById('pinDots'),input=document.getElementById('pinInput'),
        msg=document.getElementById('pinMsg'),submit=document.getElementById('pinSubmit');
  ctx.update=()=>{
    dots.innerHTML=[0,1,2,3,4,5].map(i=>`<span class="pin-dot ${i<ctx.buf.length?'filled':''} ${i>=4?'optional':''}"></span>`).join('');
    if(input.value!==ctx.buf)input.value=ctx.buf;
    const r=pinLockRemaining(pinRecord(user)||{},Date.now());
    msg.textContent=r>0?'Too many wrong attempts. Try again in '+r+'s.':ctx.msg;
    const dis=r>0||ctx.busy;
    submit.disabled=dis||!pinValid(ctx.buf);
    app.querySelectorAll('.pin-key').forEach(k=>k.disabled=dis);
    input.disabled=dis;
  };
  const press=k=>{
    if(pinLockRemaining(pinRecord(user)||{},Date.now())>0)return;
    if(k==='back')ctx.buf=ctx.buf.slice(0,-1);
    else if(k==='clear')ctx.buf='';
    else if(/^\d$/.test(k)&&ctx.buf.length<6)ctx.buf+=k;
    ctx.msg='';ctx.update();
    if(ctx.buf.length===6)submitPin();
  };
  app.querySelectorAll('[data-pin-key]').forEach(b=>b.onclick=()=>press(b.dataset.pinKey));
  input.oninput=()=>{ctx.buf=input.value.replace(/\D/g,'').slice(0,6);ctx.msg='';ctx.update();
    if(ctx.buf.length===6)submitPin()};
  submit.onclick=()=>submitPin();
  const cancel=document.getElementById('pinCancel');if(cancel)cancel.onclick=cancelPin;
  const sw=document.getElementById('pinSwitchUser');
  if(sw)sw.onclick=()=>{cleanupPin();role=null;currentUser=null;render()};
  ctx.keyHandler=e=>{
    if(!pinCtx)return;
    if(e.key==='Enter'){e.preventDefault();submitPin();return}
    if(e.target===input)return; /* input event handles typing */
    if(/^\d$/.test(e.key))press(e.key);
    else if(e.key==='Backspace'){e.preventDefault();press('back')}
    else if(e.key==='Escape'&&ctx.purpose!=='unlock')cancelPin();
  };
  document.addEventListener('keydown',ctx.keyHandler);
  if(pinTimer)clearInterval(pinTimer);
  pinTimer=setInterval(()=>{if(pinCtx&&pinCtx.update)pinCtx.update()},500);
  ctx.update();
}
function renderLogin(app){
  const pins=loadPins();
  app.innerHTML=`<div class="login-split">
   <aside class="login-brand-panel">
     <div class="login-brand-inner">
       <span class="login-logo-badge"><img src="assets/healwell-logo.svg" alt="HealWell logo"></span>
       <h1>HEALWELL</h1><p class="login-tagline-sub">HEALTHCARE PVT LTD</p>
       <p class="login-tagline">Compassionate care, smarter clinic management.</p>
       <div class="login-clinic-info">
         <p>📍 Malepatan-5, Pokhara</p>
         <p>🕗 Sunday–Friday · 8:00 AM – 8:00 PM</p>
         <p>🌿 Saturday closed</p>
         <p>📞 ${esc(db.settings.phone)}</p>
       </div>
       <span class="login-demo-badge">🧪 DEMO PREVIEW — fictional data</span>
     </div>
   </aside>
   <main class="login-panel">
     <div class="login-panel-inner">
       <h2>Welcome back</h2>
       <p class="muted">Select your account, then enter your PIN. First time? You will set your PIN (4–6 digits).</p>
       ${locked&&lockedUser?`<button class="btn btn-ghost btn-sm" id="backToLock">← Back to lock screen (${esc(lockedUser.username)})</button>`:''}
       <div class="user-grid">
       ${db.users.map(u=>{const has=!!(pins[u.username]&&pins[u.username].hash);return `
         <button type="button" class="user-card" data-login-user="${esc(u.username)}" ${u.active!=='Yes'?'disabled':''}>
           <span class="user-avatar">${esc(initialsOf(userName(u)))}</span>
           <span class="user-card-main"><b>${esc(userName(u))}</b>
             <small>${esc(PERMS[u.role]?PERMS[u.role].label:u.role)} · ${esc(u.username)}</small></span>
           <span class="pin-chip ${has?'set':''}">${u.active!=='Yes'?'Inactive':has?'🔒 PIN set':'Set PIN'}</span>
           <span class="user-chevron">›</span>
         </button>`}).join('')}
       </div>
       <p class="login-demo-note">🧪 <b>Demo note:</b> fictional data only, saved in this browser. Each demo user has their own PIN,
       stored only as a salted SHA-256 hash — never plain text and never included in exports. The real HEALWELL software is PHP/MySQL.</p>
     </div>
   </main></div>`;
  app.querySelectorAll('[data-login-user]').forEach(b=>b.onclick=()=>{
    const u=db.users.find(x=>x.username===b.dataset.loginUser);
    if(u)beginPin(u,'login')});
  const back=document.getElementById('backToLock');
  if(back)back.onclick=()=>beginPin(lockedUser,'unlock');
}

const ui={preset:'month',from:offset(-30),to:today(),apptMode:'daily',apptAnchor:today(),
  invFilter:'All',physioPatient:1,portalPatient:1,exRegion:'All',queueDate:today(),report:{type:'invoices',from:offset(-90),to:today(),q:'',sort:'date-desc',page:1}};
const can=v=>!!role&&PERMS[role].views.includes(v);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const pname=id=>(db.patients.find(p=>p.id==id)||{}).name||'—';
const sname=id=>(db.staff.find(p=>p.id==id)||{}).name||'—';
const money=n=>'NPR '+Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:2});
const roomNames=()=>db.rooms.filter(r=>r.active==='Yes').map(r=>r.name);
const serviceNames=()=>db.servicePricing.filter(x=>x.active==='Yes').map(x=>x.name);
function notify(target,title,body){db.notifications.unshift({id:Date.now()+Math.random(),role:target,title,body,date:today(),read:false})}
function logAct(action){db.activityLog.unshift({id:Date.now()+Math.random(),date:today(),user:'Demo '+(role||'User'),action})}
function toast(m){const t=document.createElement('div');t.className='toast';t.textContent=m;document.body.appendChild(t);setTimeout(()=>t.remove(),2800)}
function guard(v){if(can(v))return true;toast('⛔ '+(role||'')+' cannot access '+v+' in this demo');return false}
function go(v){if(!guard(v)){view='dashboard';render();return}view=v;render()}
const head=(t,s,btn='')=>`<div class="page-head"><div><h1>${t}</h1><p class="subtitle">${s}</p></div><div class="page-actions">${btn}</div></div>`;
function badge(s){const ok=['Scheduled','Paid','Completed','Checked In','Present','Approved','Signed (demo)','In','Active','Sent','Replied','Success','Yes','OK','In Treatment','In Consultation'];
  const warn=['Pending','Partial','Low stock','Expiring soon','Late','Waiting','Arrived','In Progress','Medium','Scheduled '];const bad=['Cancelled','No-show','Unpaid','Expired','Out of stock','Absent','Rejected','High','No','Failed'];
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
  document.body.classList.remove('sidebar-open');
  if(pinCtx){renderPinScreen(app);return}
  if(!role){renderLogin(app);return}
  const views={dashboard,patients,appointments,queue,physio,exercises,billing,equipment,expenses,reports,staff,portal,settings};
  if(!can(view))view='dashboard';
  const alerts=db.inventory.flatMap(i=>stockStatus(i).map(a=>({i,a})));
  const navItem=([v,l])=>{const i=l.indexOf(' ');return{icon:l.slice(0,i),label:l.slice(i+1)}};
  const TOP={Admin:['patients','appointments','billing'],Doctor:['patients','appointments','physio'],
    Receptionist:['patients','appointments','queue'],Accountant:['billing','expenses','reports'],
    Staff:['appointments','queue','equipment']};
  const bottomViews=['dashboard',...(TOP[role]||[]).filter(v=>can(v))];
  const bottomBtn=v=>{const n=navItem(NAV.find(x=>x[0]===v));
    return `<button type="button" class="bottom-nav-btn ${view===v?'active':''}" data-view="${v}">
      <span class="bottom-nav-icon">${n.icon}</span><span class="bottom-nav-label">${esc(n.label)}</span></button>`};
  app.innerHTML=`<div class="demo-banner">🧪 <b>DEMO preview</b> — fictional data only. Real HEALWELL software is PHP/MySQL. <button class="btn btn-sm btn-ghost" id="resetBtn">Reset demo data</button></div>
  <div class="app-shell"><div class="sidebar-overlay" id="sidebarOverlay"></div>
  <aside class="sidebar" id="sidebar"><div class="brand-row"><a class="brand" href="#"><img src="assets/healwell-logo.svg" width="42" height="42" alt=""><span class="brand-text"><strong>HEALWELL</strong><small>Clinic Management</small></span></a>
  <button class="icon-btn sidebar-close" id="sidebarClose" aria-label="Close menu">✕</button></div>
  <nav class="sidebar-nav">${NAV.filter(([v])=>can(v)).map(([v,l])=>`<a href="#" class="nav-link ${view===v?'active':''}" data-view="${v}">${l}${v==='equipment'&&alerts.length?` <span class="nav-badge">${alerts.length}</span>`:''}</a>`).join('')}</nav>
  <div class="sidebar-foot">${esc(db.settings.clinic)}<br><span>${esc(db.settings.address)} · Sun–Fri 8–8</span></div></aside>
  <div class="main-wrap"><header class="topbar"><button class="icon-btn" id="menuBtn" aria-label="Menu">☰</button>
  <div class="global-search"><input id="q" placeholder="${can('patients')?'Search patients…':'Patient search not available for this role'}" value="${esc(query)}" ${can('patients')?'':'disabled'}></div>
  <div class="topbar-actions"><button class="icon-btn bell-btn" id="bellBtn" title="Notifications" aria-label="Notifications">🔔${(()=>{const n=db.notifications.filter(x=>!x.read&&(x.role===role||x.role==='All')).length;return n?`<span class="dot-badge">${n}</span>`:''})()}</button>
  <button class="btn btn-ghost btn-sm topbar-btn" id="themeBtn" title="Toggle light/dark">${db.settings.theme==='dark'?'☀':'🌙'}<span class="topbar-btn-label"> ${db.settings.theme==='dark'?'Light':'Dark'}</span></button>
  <button class="btn btn-ghost btn-sm topbar-btn" id="lockBtn" title="Lock now (PIN required to unlock)">🔒<span class="topbar-btn-label"> Lock</span></button>
  <button class="btn btn-ghost btn-sm topbar-btn" id="changePinBtn" title="Change my PIN">🔑<span class="topbar-btn-label"> PIN</span></button>
  <span class="avatar">${esc(initialsOf(currentUser?userName(currentUser):role))}</span>
  <span class="user-text"><b>${esc(currentUser?userName(currentUser):PERMS[role].label)}</b><small class="role-label">${esc(PERMS[role].label)}${currentUser?' · '+esc(currentUser.username):''}</small></span>
  <select id="roleSwitch" class="role-switch" title="Switch user (their PIN is required)">
    ${db.users.filter(u=>u.active==='Yes').map(u=>`<option value="${esc(u.username)}" ${currentUser&&u.username===currentUser.username?'selected':''}>${esc(u.username)} · ${esc(u.role)}</option>`).join('')}</select>
  <button class="btn btn-ghost btn-sm" id="logoutBtn">Logout</button></div></header>
  <main class="content" id="content">${views[view]()}</main>
  <footer class="app-footer"><span>HEALWELL DEMO preview — fictional data · auto-locks after 5 min</span><span>${today()}</span></footer></div></div>
  <nav class="bottom-nav" aria-label="Quick navigation">${bottomViews.map(bottomBtn).join('')}
    <button type="button" class="bottom-nav-btn" id="bottomMenu"><span class="bottom-nav-icon">☰</span><span class="bottom-nav-label">Menu</span></button></nav>`;
  app.querySelectorAll('[data-view]').forEach(a=>a.onclick=e=>{e.preventDefault();
    document.body.classList.remove('sidebar-open');go(a.dataset.view)});
  document.getElementById('logoutBtn').onclick=()=>{role=null;currentUser=null;locked=false;lockedUser=null;
    view='dashboard';if(autoLockTimer)clearTimeout(autoLockTimer);render()};
  document.getElementById('roleSwitch').onchange=e=>{
    const u=db.users.find(x=>x.username===e.target.value);
    if(!u||(currentUser&&u.username===currentUser.username)){render();return}
    beginPin(u,'switch')}; /* target user's PIN required — no free switching */
  document.getElementById('lockBtn').onclick=()=>lockApp(true);
  document.getElementById('changePinBtn').onclick=()=>{if(currentUser)beginPin(currentUser,'change')};
  document.getElementById('resetBtn').onclick=()=>{
    if(confirm('Reset DEMO data to seed? This also clears ALL demo PINs — every user will set a new PIN on next login.')){
      db=seed();save();store.removeItem(PIN_KEY);
      role=null;currentUser=null;locked=false;lockedUser=null;view='dashboard';
      render();toast('Demo reset — data and PINs cleared')}};
  const toggleSidebar=()=>document.body.classList.toggle('sidebar-open');
  document.getElementById('menuBtn').onclick=toggleSidebar;
  document.getElementById('bottomMenu').onclick=toggleSidebar;
  document.getElementById('sidebarClose').onclick=()=>document.body.classList.remove('sidebar-open');
  document.getElementById('sidebarOverlay').onclick=()=>document.body.classList.remove('sidebar-open');
  document.getElementById('bellBtn').onclick=()=>notificationsModal();
  document.getElementById('themeBtn').onclick=()=>{db.settings.theme=db.settings.theme==='dark'?'light':'dark';save();render()};
  const q=document.getElementById('q');q.oninput=()=>{query=q.value;if(can('patients')){view='patients';render();
    const n=document.getElementById('q');n.focus();n.setSelectionRange(n.value.length,n.value.length)}};
  bind();resetAutoLock();
}
function filterBar(){const r=range();
  return `<section class="card filter-bar"><div class="preset-row" role="group" aria-label="Date filter">
  ${[['today','Today'],['yesterday','Yesterday'],['week','Week'],['month','Month'],['year','Year'],['custom','Custom']].map(([k,l])=>
    `<button class="btn btn-sm ${ui.preset===k?'btn-primary':'btn-ghost'}" data-preset="${k}">${l}</button>`).join('')}
  <span class="muted small">${r.label}: ${r.from} → ${r.to}</span></div>
  ${ui.preset==='custom'?`<div class="custom-row"><label>From <input type="date" id="dashFrom" value="${ui.from}"></label>
  <label>To <input type="date" id="dashTo" value="${ui.to}"></label><button class="btn btn-sm btn-teal" id="dashApply">Apply</button></div>`:''}</section>`}
/* ---------- Business intelligence (computed from demo data) ---------- */
function biStats(r){
  const appts=db.appointments.filter(a=>inRange(a.date,r));
  const due=appts.filter(a=>a.date<=today());
  const completed=appts.filter(a=>a.status==='Completed').length;
  const cancelled=appts.filter(a=>a.status==='Cancelled').length;
  const noshow=appts.filter(a=>a.status==='No-show').length;
  const pays=paymentsIn(r),collected=pays.reduce((a,x)=>a+x.amount,0);
  const refunds=db.refunds.filter(x=>inRange(x.date,r)).reduce((a,x)=>a+x.amount,0);
  const netCollected=collected-refunds;
  const exp=db.expenses.filter(e=>inRange(e.date,r)).reduce((a,e)=>a+e.amount,0);
  const uniq=[...new Set(appts.map(a=>a.patientId))];
  const returning=uniq.filter(id=>db.appointments.filter(a=>a.patientId===id&&a.date<r.from).length>0||
    appts.filter(a=>a.patientId===id).length>1).length;
  const paying=[...new Set(pays.map(x=>x.patientId))];
  const days=Math.max(1,Math.round((parseDate(r.to)-parseDate(r.from))/86400000)+1);
  const closedDow=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'].indexOf(db.settings.closedDay);
  let workDays=0;for(let d=r.from;d<=r.to;d=addDays(d,1))if(parseDate(d).getDay()!==closedDow)workDays++;
  workDays=Math.max(1,workDays);
  const openMin=Math.max(60,toMin(db.settings.closeTime||'20:00')-toMin(db.settings.openTime||'08:00'));
  const util=(key,names)=>names.map(n=>{const mins=appts.filter(a=>a[key]===n&&!['Cancelled','No-show'].includes(a.status))
      .reduce((a,x)=>a+(+x.duration||30),0);
    return{name:n,mins,pct:Math.min(100,pct(mins,workDays*openMin))}});
  const byService={};pays.forEach(x=>{const inv=db.invoices.find(i=>i.id===x.invoiceId);
    const sv=inv?inv.service:'Other';byService[sv]=(byService[sv]||0)+x.amount});
  const pkgs=db.invoices.filter(i=>i.pkg&&inRange(i.date,r));
  const outstanding=db.invoices.reduce((a,i)=>a+Math.max(0,i.total-i.paid),0);
  const aging={'0–7 days':0,'8–14 days':0,'15–30 days':0,'30+ days':0};
  db.invoices.forEach(i=>{const d=Math.max(0,i.total-i.paid);if(!d)return;
    const age=Math.round((parseDate(today())-parseDate(i.date))/86400000);
    aging[age<=7?'0–7 days':age<=14?'8–14 days':age<=30?'15–30 days':'30+ days']+=d});
  return{appts,completed,cancelled,noshow,collected,refunds,netCollected,exp,uniq,returning,paying,days,
    conversion:pct(completed,Math.max(0,due.length-due.filter(a=>a.status==='Cancelled').length)),
    cancelRate:pct(cancelled,appts.length),noshowRate:pct(noshow,appts.length),
    retention:pct(returning,uniq.length),
    avgRevPatient:paying.length?Math.round(netCollected/paying.length):0,
    sessions:db.physioSessions.filter(x=>inRange(x.date,r)).length,
    newPatients:db.patients.filter(x=>inRange(x.created,r)).length,
    doctorUtil:util('doctor',[...new Set(db.appointments.map(a=>a.doctor))]),
    roomUtil:util('room',roomNames()),
    byService:Object.entries(byService).map(([label,value])=>({label:(''+label).replace(' Rehabilitation',' Rehab').slice(0,18),value,short:value>=1000?Math.round(value/100)/10+'k':value})).sort((a,b)=>b.value-a.value),
    pkgCount:pkgs.length,pkgBilled:pkgs.reduce((a,i)=>a+i.total,0),pkgCollected:pkgs.reduce((a,i)=>a+i.paid,0),
    outstanding,aging};
}
const utilBars=rows=>rows.map(u=>`<div class="bar-row"><span>${esc(u.name)}</span>
  <div class="bar-track"><div class="bar-fill" style="width:${u.pct}%"></div></div><b>${u.pct}%</b></div>
  <p class="muted small" style="margin:-4px 0 8px">${u.mins} booked min in period</p>`).join('')||'<div class="empty-state">No bookings.</div>';
function adminBI(r,b){
  const pr=prevRange(r),pb=biStats(pr);
  const cmp=[['Net collected',b.netCollected,pb.netCollected,money],['Appointments',b.appts.length,pb.appts.length,v=>v],
    ['Completed',b.completed,pb.completed,v=>v],['New patients',b.newPatients,pb.newPatients,v=>v],
    ['Expenses',b.exp,pb.exp,money],['Net (collected − expenses)',b.netCollected-b.exp,pb.netCollected-pb.exp,money],
    ['Package sales',b.pkgCount,pb.pkgCount,v=>v]];
  const delta=(c,pv)=>pv===0?(c?'▲ new':'—'):((c-pv)/Math.abs(pv)*100>=0?'▲ ':'▼ ')+Math.abs(Math.round((c-pv)/Math.abs(pv)*100))+'%';
  return `<section class="card"><h2>📈 Executive BI — ${r.label} (computed from demo data)</h2>
  <div class="stat-grid">
   ${stat('Retention / returning',b.retention+'%',b.returning+' of '+b.uniq.length+' patients returned','patients','green')}
   ${stat('Appointment conversion',b.conversion+'%',b.completed+' completed of due visits','appointments','blue')}
   ${stat('Cancellation rate',b.cancelRate+'%',b.cancelled+' cancelled','appointments','amber')}
   ${stat('No-show rate',b.noshowRate+'%',b.noshow+' no-shows','queue','red')}
   ${stat('Avg revenue / patient',money(b.avgRevPatient),b.paying.length+' paying patients','billing','green')}
   ${stat('Revenue / session',money(b.sessions?Math.round(b.netCollected/b.sessions):0),b.sessions+' physio sessions','physio')}
   ${stat('Package sales',b.pkgCount,money(b.pkgCollected)+' collected of '+money(b.pkgBilled),'billing','blue')}
   ${stat('Outstanding receivables',money(b.outstanding),'all unpaid balances','billing','amber')}
  </div>
  <div class="grid-2">
   <div><h3>Period compare — current vs previous ${b.days} days</h3>
   ${table(['Metric','Current','Previous','Change'],cmp.map(([l,c,pv,f])=>[l,f(c),f(pv),delta(c,pv)]))}
   <p class="muted small">Previous period: ${pr.from} → ${pr.to} (equal length).</p></div>
   <div><h3>Revenue by treatment / service</h3>${b.byService.length?barChart(b.byService):'<div class="empty-state">No collections in period.</div>'}
   <h3>Receivables aging</h3>${table(['Age','Amount'],Object.entries(b.aging).map(([k,v])=>[k,money(v)]))}</div>
  </div>
  <div class="grid-2"><div><h3>Doctor utilization</h3>${utilBars(b.doctorUtil)}</div>
  <div><h3>Room utilization</h3>${utilBars(b.roomUtil)}</div></div>
  <p class="muted small">Utilization = booked minutes ÷ (working days in period × clinic open hours ${esc(db.settings.openTime)}–${esc(db.settings.closeTime)}). Conversion = completed ÷ due appointments excluding cancellations.</p></section>`;
}
const latestAssessments=()=>{const by={};db.assessments.forEach(a=>{if(!by[a.patientId]||a.date>by[a.patientId].date)by[a.patientId]=a});return Object.values(by)};
const reassessmentDue=()=>latestAssessments().filter(a=>a.status==='Completed'&&a.type!=='Final'&&a.followUp&&a.followUp<=today());
function doctorSection(){
  const pending=db.assessments.filter(a=>a.status==='Pending');
  const due=reassessmentDue();
  const ups=db.assessments.filter(a=>a.followUp&&a.followUp>today()&&a.followUp<=offset(7));
  const recent=[...db.physioSessions.map(x=>({date:x.date,text:'Session · '+pname(x.patientId)+' · pain '+x.painBefore+'→'+x.painAfter+'/10'})),
    ...db.assessments.map(x=>({date:x.date,text:x.type+' assessment · '+pname(x.patientId)+' · '+x.region+' · pain '+x.pain+'/10'}))]
    .sort((a,b)=>b.date.localeCompare(a.date)).slice(0,6);
  const row=(a,extra)=>[esc(pname(a.patientId)),esc(a.region),esc(a.type),a.followUp||a.date,extra||badge(a.status)];
  return `<section class="card"><h2>🩺 Clinical dashboard</h2><div class="grid-2">
   <div><h3>Pending assessments (${pending.length})</h3>${table(['Patient','Region','Type','Date',''],pending.map(a=>row(a,
     `<button class="btn btn-sm btn-teal" data-act="complete-assessment" data-id="${a.id}">Complete</button>`)))}</div>
   <div><h3>Reassessment due (${due.length})</h3>${table(['Patient','Region','Last type','Was due',''],due.map(a=>row(a,
     `<button class="btn btn-sm" data-act="reassess" data-id="${a.patientId}">Reassess</button>`)))}</div>
   <div><h3>Follow-ups next 7 days (${ups.length})</h3>${table(['Patient','Region','Type','Follow-up','Status'],ups.map(a=>row(a)))}</div>
   <div><h3>Recent clinical records</h3>${table(['Date','Record'],recent.map(x=>[x.date,esc(x.text)]))}</div>
  </div></section>`;
}
function accountantSection(r,b){
  const methods={};paymentsIn(r).forEach(x=>methods[x.method]=(methods[x.method]||0)+x.amount);
  const advBal=db.advances.reduce((a,x)=>a+x.balance,0);
  return `<section class="card"><h2>💰 Financial dashboard — ${r.label}</h2>
  <div class="stat-grid">
   ${stat('Gross collected',money(b.collected),'payments in period','billing','green')}
   ${stat('Refunds',money(b.refunds),'in period','billing','red')}
   ${stat('Net collected',money(b.netCollected),'after refunds','billing','blue')}
   ${stat('Advance balance held',money(advBal),'unapplied advances','billing','amber')}
   ${stat('Receivables',money(b.outstanding),'outstanding dues','billing','amber')}
   ${stat('Net position',money(b.netCollected-b.exp),'net collected − expenses','reports','green')}
  </div><div class="grid-2">
   <div><h3>Collections by method</h3>${Object.keys(methods).length?donut(Object.entries(methods).map(([label,value])=>({label,value}))):'<div class="empty-state">No payments.</div>'}</div>
   <div><h3>Receivables aging</h3>${table(['Age','Amount'],Object.entries(b.aging).map(([k,v])=>[k,money(v)]))}
   <h3>Revenue by treatment</h3>${b.byService.length?barChart(b.byService):'<div class="empty-state">No collections.</div>'}</div>
  </div></section>`;
}
function dashboard(){
  const r=range(),b=biStats(r),appts=b.appts;
  const due=b.outstanding,exp=b.exp,collected=b.netCollected;
  const newP=b.newPatients,sessions=b.sessions;
  const low=db.inventory.filter(i=>stockStatus(i).length).length;
  const todays=db.appointments.filter(a=>a.date===today()).sort((a,b2)=>a.time.localeCompare(b2.time));
  const queueToday=todays.filter(a=>QUEUE_FLOW.includes(a.status)&&a.status!=='Completed');
  const myTasks=db.tasks.filter(t=>t.status!=='Completed');
  const byRole={
   Admin:[stat('Patients',db.patients.length,newP+' new in range','patients'),
     stat('Appointments',appts.length,r.label,'appointments','blue'),
     stat('Net collected',money(collected),'due '+money(due),'billing','green'),
     stat('Expenses',money(exp),'net '+money(collected-exp),'expenses','amber'),
     stat('Physio sessions',sessions,'in range','physio'),
     stat('Equipment alerts',low,'low / expiry','equipment','red')],
   Doctor:[stat("Today's patients",todays.length,'appointments today','queue','blue'),
     stat('Pending assessments',db.assessments.filter(a=>a.status==='Pending').length,'awaiting assessment','physio','amber'),
     stat('Reassessment due',reassessmentDue().length,'follow-up overdue','physio','red'),
     stat('Active treatments',db.treatments.filter(t=>t.sessionsDone<t.sessionsTotal).length,'plans in progress','physio','green'),
     stat('Sessions',sessions,'in range','physio')],
   Receptionist:[stat("Today's bookings",todays.length,'appointments today','appointments','blue'),
     stat('In queue now',queueToday.length,'not yet completed','queue','amber'),
     stat('Patients',db.patients.length,newP+' new in range','patients'),
     stat('Payment due',money(due),'to collect','billing','amber'),
     stat('Reminders scheduled',db.communications.filter(c=>c.status==='Scheduled').length,'upcoming','queue','green')],
   Accountant:[stat('Net collected',money(collected),r.label,'billing','green'),
     stat('Outstanding due',money(due),'all invoices','billing','amber'),
     stat('Expenses',money(exp),r.label,'expenses','red'),
     stat('Net',money(collected-exp),'collected − expenses','reports','blue')],
   Staff:[stat('Open tasks',myTasks.length,myTasks.filter(t=>t.deadline<today()).length+' overdue','staff','amber'),
     stat("Today's schedule",todays.length,'appointments today','queue','blue'),
     stat('Equipment alerts',low,'low / expiry','equipment','red'),
     stat('Present today',db.attendance.filter(a=>a.date===today()&&a.status==='Present').length,'staff marked','staff','green'),
     stat('Leave pending',db.leaves.filter(l=>l.status==='Pending').length,'requests','staff','amber')]};
  const pays=paymentsIn(r),days=[];for(let d=r.from;d<=r.to&&days.length<366;d=addDays(d,1))days.push(d);
  const step=Math.max(1,Math.ceil(days.length/14));const buckets=[];
  for(let i=0;i<days.length;i+=step){const chunk=days.slice(i,i+step);
    buckets.push({label:chunk[0].slice(5),value:pays.filter(x=>chunk.includes(x.date)).reduce((a,x)=>a+x.amount,0)})}
  buckets.forEach(x=>x.short=x.value>=1000?Math.round(x.value/100)/10+'k':x.value);
  const statusItems=[...QUEUE_FLOW,'Cancelled','No-show']
    .map(x=>({label:x,value:appts.filter(a=>a.status===x).length})).filter(x=>x.value);
  const showMoney=['Admin','Accountant'].includes(role);
  const extra=role==='Admin'?adminBI(r,b):role==='Doctor'?doctorSection():
    role==='Accountant'?accountantSection(r,b):
    role==='Receptionist'?`<section class="card"><h2>🧑‍🤝‍🧑 Queue right now</h2>${table(['Time','Patient','Service','Status',''],
      queueToday.map(a=>[a.time,esc(pname(a.patientId)),esc(a.service),badge(a.status),
      `<button class="btn btn-sm btn-teal" data-act="queue-advance" data-id="${a.id}">Advance → ${esc(nextQueueStatus(a.status)||'—')}</button>`]))}
      <p><button class="btn btn-ghost btn-sm" data-go="queue">Open full reception queue</button></p></section>`:
    role==='Staff'?`<section class="card"><h2>✅ My open tasks</h2>${table(['Task','Priority','Deadline','Status'],
      myTasks.slice(0,6).map(t=>[esc(t.title),badge(t.priority),t.deadline+(t.deadline<today()?' ⚠':''),badge(t.status)]))}
      <h3>Announcements</h3>${db.announcements.map(a=>`<div class="mini"><b>${esc(a.title)}</b> · ${a.date}<br><span class="muted">${esc(a.body)}</span></div>`).join('')}</section>`:'';
  return head(PERMS[role].label+' Dashboard','DEMO data · click any card to open that module')+filterBar()+
  `<div class="stat-grid">${(byRole[role]||byRole.Admin).join('')}</div>`+extra+
  `<div class="grid-2">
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
    ${clinical?`<button class="btn btn-sm" data-discharge="${p.id}">Discharge</button>
    <button class="btn btn-sm" data-act="doc-referral" data-id="${p.id}">Referral</button>`:''}
    ${role==='Admin'?`<button class="btn btn-sm btn-danger" data-del-patient="${p.id}">Delete</button>`:''}</div>`]))}</section>`;
}
function timeline(id){
  const p=db.patients.find(x=>x.id===id);if(!p)return;
  const ev=[];
  ev.push({date:p.created,icon:'🆕',text:'Registered · '+p.code+' · consent: '+p.consent});
  db.appointments.filter(a=>a.patientId===id).forEach(a=>ev.push({date:a.date,icon:'📅',text:`${a.time} ${a.service} with ${a.doctor} (${a.room}) — ${a.status}`}));
  db.assessments.filter(a=>a.patientId===id).forEach(a=>ev.push({date:a.date,icon:'📋',text:`Assessment: pain ${a.pain}/10, ${a.location} — ${a.diagnosis}`}));
  db.physioSessions.filter(s=>s.patientId===id).forEach(s=>ev.push({date:s.date,icon:'✚',text:`Session: pain ${s.painBefore}→${s.painAfter}/10 · ${s.note}`}));
  db.homePrograms.filter(h=>h.patientId===id).forEach(h=>{const ex=db.exercises.find(e=>e.id===h.exerciseId);
    ev.push({date:h.assigned,icon:'🏃',text:'Home program: '+(ex?ex.name:'exercise')+' '+h.sets+'×'+h.reps+' · '+h.frequency})});
  db.communications.filter(c=>c.patientId===id).forEach(c=>ev.push({date:c.date,icon:'✉',text:c.channel+' '+c.kind+' — '+c.status}));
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
  const pid=+ui.physioPatient,pt=db.patients.find(x=>x.id===pid)||db.patients[0];
  const ss=db.physioSessions.filter(x=>x.patientId===pid).slice().sort((a,b)=>a.date.localeCompare(b.date));
  const canEdit=['Admin','Doctor'].includes(role);
  const mine=db.assessments.filter(a=>a.patientId===pid);
  const latest=t=>mine.filter(a=>a.type===t).sort((a,b)=>b.date.localeCompare(a.date))[0];
  const cmp=['Initial','Reassessment','Final'].map(t=>latest(t));
  const cmpRow=(label,f)=>[label,...cmp.map(a=>a?esc(f(a)):'—')];
  return head('Physiotherapy','Assessments, treatment plans, sessions & recovery (DEMO)',
    canEdit?`<button class="btn btn-primary" data-add="assessment">+ Initial assessment</button>
    <button class="btn btn-teal" data-add="treatment">+ Treatment plan</button>
    <button class="btn btn-ghost" data-add="session">+ Record session</button>`:'')+
  (canEdit?`<section class="card"><h2>Assessment templates by body region</h2>
   <p class="muted small">Pick a region — the assessment form opens prefilled with demo ROM, strength, posture, tests and goals.</p>
   <div class="template-grid">${REGIONS.map(rg=>`<button class="btn btn-ghost" data-act="template" data-id="${esc(rg)}">${esc(rg)}</button>`).join('')}</div></section>`:'')+
  `<section class="card"><h2>Recovery progress — pain after session</h2>
   <div class="field" style="max-width:320px"><label>Patient</label>
   <select id="physioPatient">${db.patients.map(x=>`<option value="${x.id}" ${x.id===pid?'selected':''}>${esc(x.name)}</option>`).join('')}</select></div>
   ${lineChart(ss.map(x=>({label:x.date,value:+x.painAfter})),'Pain recovery graph')}
   ${table(['Date','Pain','Sets × Reps','Duration','Intensity','Equipment','Therapist','Note'],
     ss.map(x=>[x.date,x.painBefore+'→'+x.painAfter+'/10',(x.sets||'—')+' × '+(x.reps||'—'),(x.duration||'—')+' min',esc(x.intensity||'—'),esc(x.equipment||'—'),esc(x.therapist||''),esc(x.note)]))}
   <h3>Clinical documents — ${esc(pt.name)}</h3>
   <div class="preset-row">
    <button class="btn btn-sm btn-ghost" data-act="doc-assessment" data-id="${pid}">🖨 Assessment report</button>
    <button class="btn btn-sm btn-ghost" data-act="doc-plan" data-id="${pid}">🖨 Treatment plan</button>
    <button class="btn btn-sm btn-ghost" data-act="doc-progress" data-id="${pid}">🖨 Progress report</button>
    <button class="btn btn-sm btn-ghost" data-discharge="${pid}">🖨 Discharge summary</button>
    <button class="btn btn-sm btn-ghost" data-act="doc-referral" data-id="${pid}">🖨 Referral letter</button>
    <button class="btn btn-sm btn-ghost" data-act="doc-home" data-id="${pid}">🖨 Home exercise sheet</button>
   </div></section>
  <section class="card"><h2>Recovery comparison — ${esc(pt.name)}</h2>
   ${table(['Measure','Initial','Reassessment','Final'],[
     cmpRow('Date',a=>a.date),cmpRow('Pain /10',a=>a.pain),cmpRow('ROM',a=>a.rom),
     cmpRow('Strength',a=>a.strength),cmpRow('Posture',a=>a.posture),cmpRow('Goals',a=>a.goals)])}
   ${cmp[0]&&cmp[2]?`<p><b>Pain change initial → final: ${cmp[0].pain} → ${cmp[2].pain}/10</b> (demo)</p>`:
     cmp[0]&&cmp[1]?`<p><b>Pain change initial → reassessment: ${cmp[0].pain} → ${cmp[1].pain}/10</b> (demo)</p>`:''}
  </section>
  <div class="grid-2"><section class="card"><h2>Assessments</h2>
   ${db.assessments.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(a=>`<div class="mini"><b>${esc(pname(a.patientId))}</b> · ${a.date} · ${badge(a.type)} ${badge(a.region)} ${badge(a.status)}<br>
    Pain <b>${a.pain}/10</b> (${esc(a.location)}, ${esc(a.duration)})<br>
    ROM: ${esc(a.rom)} · Strength: ${esc(a.strength)} · Posture: ${esc(a.posture)}<br>
    Tests: ${esc(a.tests||'—')}<br>Diagnosis: ${esc(a.diagnosis)}<br>
    <span class="muted">Goals: ${esc(a.goals)}${a.followUp?' · Follow-up: '+a.followUp:''}</span>
    <div class="preset-row" style="margin-top:6px"><button class="btn btn-sm btn-ghost" data-act="doc-assessment-one" data-id="${a.id}">🖨 Report</button>
    ${canEdit&&a.status==='Pending'?`<button class="btn btn-sm btn-teal" data-act="complete-assessment" data-id="${a.id}">Complete assessment</button>`:''}</div></div>`).join('')||'<div class="empty-state">No assessments.</div>'}</section>
  <section class="card"><h2>Treatment plans</h2>
   ${db.treatments.map(t=>`<div class="mini"><b>${esc(t.service)}</b> — ${esc(pname(t.patientId))}${t.pkg?' · '+badge(t.pkg):''}<br>
    <span class="muted">${esc(t.note)}${t.goal?' · Goal: '+esc(t.goal):''}${t.frequency?' · '+esc(t.frequency):''}</span>
    <div class="bar-row"><span>Sessions</span><div class="bar-track"><div class="bar-fill" style="width:${Math.round(t.sessionsDone/Math.max(1,t.sessionsTotal)*100)}%"></div></div><b>${t.sessionsDone}/${t.sessionsTotal}</b></div>
    <div class="preset-row">${canEdit?`<button class="btn btn-teal btn-sm" data-session-plan="${t.id}">Record session</button>`:''}
    <button class="btn btn-sm btn-ghost" data-act="doc-plan" data-id="${t.patientId}">🖨 Plan</button></div></div>`).join('')||'<div class="empty-state">No plans.</div>'}</section></div>`;
}
/* ---------- Exercise library & home programs ---------- */
function exercises(){
  const canEdit=['Admin','Doctor'].includes(role);
  const list=db.exercises.filter(e=>ui.exRegion==='All'||e.region===ui.exRegion);
  return head('Exercise Library','Assign home programs & print exercise sheets (DEMO)',
    canEdit?`<button class="btn btn-primary" data-act="add-exercise">+ Add exercise</button>
    <button class="btn btn-teal" data-act="assign-home">Assign home program</button>`:'')+
  `<section class="card"><div class="preset-row" style="margin-bottom:12px">
   ${['All',...REGIONS].map(rg=>`<button class="btn btn-sm ${ui.exRegion===rg?'btn-primary':'btn-ghost'}" data-act="ex-filter" data-id="${esc(rg)}">${esc(rg)}</button>`).join('')}</div>
   <div class="grid-3">${list.map(e=>`<div class="mini ex-card"><b>${esc(e.name)}</b><br>${badge(e.region)}
    <p class="small">${esc(e.instructions)}</p>
    <p class="small muted">${e.sets} sets × ${e.reps} reps${e.hold&&e.hold!=='—'?' · hold '+esc(e.hold):''}<br>⚠ ${esc(e.caution||'')}</p>
    ${canEdit?`<button class="btn btn-sm btn-teal" data-act="assign-home" data-id="${e.id}">Assign to patient</button>`:''}</div>`).join('')||'<div class="empty-state">No exercises for this region.</div>'}</div></section>
  <section class="card"><h2>Assigned home programs</h2>
   ${table(['Patient','Exercise','Dose','Frequency','Assigned','Status',''],
     db.homePrograms.slice().sort((a,b)=>b.assigned.localeCompare(a.assigned)).map(h=>{
       const e=db.exercises.find(x=>x.id===h.exerciseId)||{};
       return[esc(pname(h.patientId)),esc(e.name||'—'),h.sets+' × '+h.reps,esc(h.frequency),h.assigned,badge(h.status),
       `<div class="row-actions"><button class="btn btn-sm" data-act="doc-home" data-id="${h.patientId}">🖨 Sheet</button>
       ${canEdit?`<button class="btn btn-sm btn-danger" data-act="del-home" data-id="${h.id}">Remove</button>`:''}</div>`]}))}</section>`;
}
/* ---------- Clinical documents (letterhead print) ---------- */
function assessmentDoc(a){
  const pt=db.patients.find(x=>x.id===a.patientId);if(!pt||!a)return;
  printDoc((a.type||'INITIAL').toUpperCase()+' ASSESSMENT REPORT',pt,
  `<p><b>Region:</b> ${esc(a.region||'—')} · <b>Date:</b> ${a.date} · <b>Status:</b> ${esc(a.status)}</p>
   <p><b>Condition:</b> ${esc(pt.condition)} · <b>Pain:</b> ${a.pain}/10 at ${esc(a.location)} (${esc(a.duration)})</p>
   <p><b>Range of motion:</b> ${esc(a.rom)}<br><b>Strength:</b> ${esc(a.strength)}<br><b>Posture:</b> ${esc(a.posture)}</p>
   <p><b>Special tests:</b> ${esc(a.tests||'—')}</p>
   <p><b>Clinical impression:</b> ${esc(a.diagnosis)}</p>
   <p><b>Goals:</b> ${esc(a.goals)}${a.followUp?'<br><b>Follow-up / reassessment:</b> '+a.followUp:''}</p>
   <p class="muted">DEMO document — fictional data.</p>`);
}
function treatmentPlanDoc(pt){
  const ts=db.treatments.filter(t=>t.patientId===pt.id);
  const hs=db.homePrograms.filter(h=>h.patientId===pt.id&&h.status==='Active');
  printDoc('TREATMENT PLAN',pt,
  (ts.map(t=>`<p><b>${esc(t.service)}</b>${t.pkg?' ('+esc(t.pkg)+')':''}: ${t.sessionsDone}/${t.sessionsTotal} sessions · ${esc(t.frequency||'')}<br>
    Goal: ${esc(t.goal||'—')}<br>${esc(t.note)}</p>`).join('')||'<p>No treatment plan recorded.</p>')+
  (hs.length?`<p><b>Home program:</b></p><ul>${hs.map(h=>{const e=db.exercises.find(x=>x.id===h.exerciseId)||{};
    return `<li>${esc(e.name||'Exercise')} — ${h.sets} × ${h.reps}, ${esc(h.frequency)}</li>`}).join('')}</ul>`:'')+
  `<p class="muted">DEMO document — fictional data.</p>`);
}
function progressDoc(pt){
  const ss=db.physioSessions.filter(x=>x.patientId===pt.id).sort((a,b)=>a.date.localeCompare(b.date));
  const as=db.assessments.filter(a=>a.patientId===pt.id).sort((a,b)=>a.date.localeCompare(b.date));
  printDoc('PROGRESS REPORT',pt,
  `<p><b>Condition:</b> ${esc(pt.condition)}</p>
   ${as.map(a=>`<p><b>${esc(a.type)} (${a.date}):</b> pain ${a.pain}/10 · ROM ${esc(a.rom)} · strength ${esc(a.strength)}</p>`).join('')}
   <p><b>Sessions:</b> ${ss.length}${ss.length?` · pain ${ss[0].painBefore}/10 → ${ss[ss.length-1].painAfter}/10`:''}</p>
   ${ss.map(x=>`<p>${x.date}: pain ${x.painBefore}→${x.painAfter}/10 · ${x.sets}×${x.reps} · ${x.duration} min · ${esc(x.intensity)} · ${esc(x.note)}</p>`).join('')}
   <p class="muted">DEMO document — fictional data.</p>`);
}
function referralDoc(pt){
  const a=db.assessments.filter(x=>x.patientId===pt.id).sort((x,y)=>y.date.localeCompare(x.date))[0];
  printDoc('REFERRAL LETTER',pt,
  `<p>Dear Doctor,</p>
   <p>Thank you for seeing <b>${esc(pt.name)}</b> (${pt.age}, ${esc(pt.gender)}), referred for further opinion / management.</p>
   <p><b>Presenting condition:</b> ${esc(pt.condition)}${a?`<br><b>Latest assessment (${a.date}):</b> pain ${a.pain}/10, ${esc(a.location)}; ROM ${esc(a.rom)}; strength ${esc(a.strength)}.<br>
   <b>Clinical impression:</b> ${esc(a.diagnosis)}`:''}</p>
   <p>Physiotherapy is ongoing at HealWell. We would value your advice and will continue rehabilitation as advised.</p>
   <p>Kind regards,<br>HealWell Healthcare, Malepatan-5, Pokhara · ${esc(db.settings.phone)}</p>
   <p class="muted">DEMO document — fictional data.</p>`);
}
function homeSheetDoc(pt){
  const hs=db.homePrograms.filter(h=>h.patientId===pt.id&&h.status==='Active');
  printDoc('HOME EXERCISE SHEET',pt,
  (hs.map(h=>{const e=db.exercises.find(x=>x.id===h.exerciseId)||{};
    return `<p><b>${esc(e.name||'Exercise')}</b> — ${h.sets} sets × ${h.reps} reps · ${esc(h.frequency)}<br>
    ${esc(e.instructions||'')}${e.hold&&e.hold!=='—'?'<br>Hold: '+esc(e.hold):''}<br>
    <span class="muted">Caution: ${esc(e.caution||'Stop if pain sharply increases and inform your physio.')}</span></p>`}).join('')
    ||'<p>No home program assigned yet.</p>')+
  `<p>Do exercises as advised. Mild effort is normal; sharp pain is not — contact HealWell ${esc(db.settings.phone)}.</p>
   <p class="muted">DEMO document — fictional data.</p>`);
}
/* ---------- Appointments ---------- */
function apptActions(a){
  const front=['Admin','Receptionist'].includes(role),clin=['Admin','Doctor'].includes(role);
  if(['Cancelled','No-show','Completed'].includes(a.status))
    return role==='Admin'?`<button class="btn btn-sm btn-danger" data-del-appt="${a.id}">Delete</button>`:'';
  const nx=nextQueueStatus(a.status);
  return `<div class="row-actions">
   ${nx&&(front||clin||role==='Staff')?`<button class="btn btn-sm btn-teal" data-act="queue-advance" data-id="${a.id}">→ ${esc(nx)}</button>`:''}
   ${front?`<button class="btn btn-sm" data-reschedule="${a.id}">Reschedule</button>
   <button class="btn btn-sm" data-act="remind" data-id="${a.id}">Remind</button>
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
    front?`<button class="btn btn-primary" data-add="appointment">+ Book appointment</button> <button class="btn btn-ghost" data-go="queue">Reception queue</button>`:'')+
  `<section class="card filter-bar"><div class="preset-row">
    ${[['daily','Daily'],['weekly','Weekly'],['monthly','Monthly']].map(([k,l])=>
      `<button class="btn btn-sm ${mode===k?'btn-primary':'btn-ghost'}" data-appt-mode="${k}">${l}</button>`).join('')}
    <button class="btn btn-sm btn-ghost" data-appt-nav="-1">← Prev</button>
    <button class="btn btn-sm btn-ghost" data-appt-nav="0">Today</button>
    <button class="btn btn-sm btn-ghost" data-appt-nav="1">Next →</button>
    <input type="date" id="apptAnchor" value="${anchor}" aria-label="Calendar date"></div></section>`+body;
}

/* ---------- Reception queue & communications ---------- */
function queue(){
  const d=ui.queueDate;
  const rows=db.appointments.filter(a=>a.date===d).sort((a,b)=>a.time.localeCompare(b.time));
  const counts=QUEUE_FLOW.map(st=>[st,rows.filter(a=>a.status===st).length]);
  const front=['Admin','Receptionist'].includes(role);
  return head('Reception Queue','Scheduled → Arrived → Checked In → Waiting → In Consultation → In Treatment → Completed (DEMO)',
    front?`<button class="btn btn-primary" data-add="appointment">+ Book appointment</button>
    <button class="btn btn-teal" data-act="add-reminder">+ Schedule reminder</button>`:'')+
  `<section class="card filter-bar"><div class="preset-row">
    <label>Queue date <input type="date" id="queueDate" value="${d}"></label>
    <button class="btn btn-sm btn-ghost" data-act="queue-today">Today</button>
    ${counts.map(([st,n])=>`<span class="badge ${n?'badge-info':'badge-muted'}">${esc(st)}: ${n}</span>`).join('')}
    <span class="badge badge-danger">No-show: ${rows.filter(a=>a.status==='No-show').length}</span>
    <span class="badge badge-warning">Cancelled: ${rows.filter(a=>a.status==='Cancelled').length}</span>
   </div></section>
  <section class="card"><h2>Queue — ${d}</h2>
   ${table(['#','Time','Patient','Doctor','Room','Service','Status','Advance'],
    rows.map((a,i)=>[i+1,a.time+' ('+(a.duration||30)+'m)',`<b>${esc(pname(a.patientId))}</b>`,esc(a.doctor),esc(a.room),esc(a.service),badge(a.status),apptActions(a)]))}</section>
  <div class="grid-2"><section class="card"><h2>Reminders scheduled</h2>
   ${table(['Date','Patient','Channel','Kind','Message',''],
    db.communications.filter(c=>c.status==='Scheduled').sort((a,b)=>a.date.localeCompare(b.date))
     .map(c=>[c.date,esc(pname(c.patientId)),esc(c.channel),esc(c.kind),esc(c.message),
      front?`<button class="btn btn-sm btn-teal" data-act="send-comm" data-id="${c.id}">Send now (demo)</button>`:'']))}</section>
  <section class="card"><h2>Communication history</h2>
   ${table(['Date','Patient','Channel','Kind','Status'],
    db.communications.slice().sort((a,b)=>b.date.localeCompare(a.date)).slice(0,12)
     .map(c=>[c.date,esc(pname(c.patientId)),esc(c.channel),esc(c.kind),badge(c.status)]))}</section></div>`;
}
/* ---------- Billing / expenses ---------- */
function billing(){
  const canCreate=['Admin','Receptionist','Accountant'].includes(role);
  const advBal=db.advances.reduce((a,x)=>a+x.balance,0);
  const refundTotal=db.refunds.reduce((a,x)=>a+x.amount,0);
  return head('Billing','Discount & tax from Settings · Cash / eSewa / Khalti / Fonepay / Bank (DEMO)',
   canCreate?`<button class="btn btn-primary" data-add="invoice">+ New invoice</button>
   <button class="btn btn-teal" data-act="add-advance">+ Advance payment</button>
   <button class="btn btn-ghost" data-act="add-refund">Issue refund</button>`:'')+
  `<div class="stat-grid">
   ${stat('Outstanding dues',money(db.invoices.reduce((a,i)=>a+Math.max(0,i.total-i.paid),0)),'receivables','billing','amber')}
   ${stat('Advance balance held',money(advBal),'unapplied patient advances','billing','blue')}
   ${stat('Refunds issued',money(refundTotal),db.refunds.length+' refund(s)','billing','red')}
   ${stat('Package invoices',db.invoices.filter(i=>i.pkg).length,money(db.invoices.filter(i=>i.pkg).reduce((a,i)=>a+i.paid,0))+' collected','billing','green')}
  </div>
  <section class="card"><h2>Invoices</h2>${table(['#','Date','Patient','Service','Subtotal','Disc','Tax','Total','Paid','Due','Status',''],
   db.invoices.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(i=>{
    const c=invoiceCalc(i.subtotal??i.total,i.discountPct,i.taxPct),due=Math.max(0,i.total-i.paid);
    const st=due<=0?'Paid':i.paid>0?'Partial':'Unpaid';
    const methods=[...new Set((i.payments||[]).map(x=>x.method))].join(', ');
    return['INV-'+i.id,i.date,esc(pname(i.patientId)),esc(i.service)+(i.pkg?' '+badge('Package'):''),money(c.subtotal),
     (i.discountPct||0)+'%',''+(i.taxPct||0)+'%',money(i.total),money(i.paid)+(methods?`<br><small class="muted">${esc(methods)}</small>`:''),money(due),badge(st),
     `<div class="row-actions">${due>0&&canCreate?`<button class="btn btn-sm btn-teal" data-pay="${i.id}">Collect</button>`:''}
      ${i.paid>0&&['Admin','Accountant'].includes(role)?`<button class="btn btn-sm" data-act="add-refund" data-id="${i.id}">Refund</button>`:''}
      <button class="btn btn-sm" data-print="${i.id}">🖨 Bill</button></div>`]}))}</section>
  <div class="grid-2"><section class="card"><h2>Advance payments</h2>
   ${table(['Date','Patient','Method','Advance','Balance','Note',''],
    db.advances.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(x=>[x.date,esc(pname(x.patientId)),esc(x.method),
     money(x.amount),money(x.balance),esc(x.note||''),
     x.balance>0&&canCreate?`<button class="btn btn-sm btn-teal" data-act="apply-advance" data-id="${x.id}">Apply to due invoice</button>`:'']))}</section>
  <section class="card"><h2>Refunds</h2>
   ${table(['Date','Patient','Invoice','Method','Amount','Reason','Status'],
    db.refunds.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(x=>[x.date,esc(pname(x.patientId)),'INV-'+x.invoiceId,
     esc(x.method),money(x.amount),esc(x.reason||''),badge(x.status)]))}</section></div>`;
}
function expenses(){
  return head('Expenses','DEMO clinic expenses',`<button class="btn btn-primary" data-add="expense">+ Add expense</button>`)+
  `<section class="card">${table(['Date','Title','Category','Amount',''],
   db.expenses.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(e=>[e.date,esc(e.title),esc(e.category||'General'),money(e.amount),
   `<button class="btn btn-sm btn-danger" data-del-exp="${e.id}">Delete</button>`]))}
  <p><b>Total: ${money(db.expenses.reduce((a,e)=>a+e.amount,0))}</b></p></section>`;
}
/* ---------- Equipment & supplies ---------- */
function equipment(){
  const alerts=db.inventory.flatMap(i=>stockStatus(i).map(a=>({i,a})));
  const list=db.inventory.filter(i=>ui.invFilter==='All'||i.type===ui.invFilter);
  const canEdit=['Admin','Staff'].includes(role);
  return head('Equipment & Supplies','Clinic equipment and consumable supplies only — stock in/out, expiry & low-stock alerts (DEMO)',
   canEdit?`<button class="btn btn-primary" data-add="inventory">+ Add item</button>
    <button class="btn btn-ghost" data-add="supplier">+ Supplier</button>`:'')+
  (alerts.length?`<div class="alert alert-warning">⚠ <b>${alerts.length} stock alert(s):</b> ${
    alerts.map(({i,a})=>esc(i.name)+' — '+a).join(' · ')}</div>`:'<div class="alert alert-success">✓ No stock alerts.</div>')+
  `<div class="stat-grid">
   ${stat('Equipment items',db.inventory.filter(i=>i.type==='Equipment').length,'machines & therapy gear','equipment','blue')}
   ${stat('Supply items',db.inventory.filter(i=>i.type==='Supplies').length,'consumables','equipment')}
   ${stat('Stock value',money(db.inventory.reduce((a,i)=>a+i.qty*i.price,0)),'qty × price','equipment','green')}
   ${stat('Alerts',alerts.length,'low / expiry / out','equipment','red')}
  </div>
  <section class="card"><div class="preset-row" style="margin-bottom:12px">
   ${['All','Equipment','Supplies'].map(f=>`<button class="btn btn-sm ${ui.invFilter===f?'btn-primary':'btn-ghost'}" data-inv-filter="${f}">${f}</button>`).join('')}</div>
  ${table(['Item','Type','SKU','Qty','Reorder','Location','Expiry','Supplier','Price','Alerts',''],
   list.map(i=>[`<b>${esc(i.name)}</b>`,esc(i.type),esc(i.sku||''),(i.qty)+' '+esc(i.unit||''),i.reorder,esc(i.location||'—'),i.expiry||'—',
    esc(i.supplier||''),money(i.price),stockStatus(i).map(badge).join(' ')||badge('OK'),
    canEdit?`<div class="row-actions"><button class="btn btn-sm btn-teal" data-stock-in="${i.id}">Stock in</button>
     <button class="btn btn-sm" data-stock-out="${i.id}">Stock out</button>
     <button class="btn btn-sm" data-edit-item="${i.id}">Edit</button>
     <button class="btn btn-sm btn-danger" data-del-item="${i.id}">Delete</button></div>`:'']))}</section>
  <div class="grid-2"><section class="card"><h2>Suppliers</h2>
   ${table(['Name','Phone','Address'],db.suppliers.map(x=>[`<b>${esc(x.name)}</b>`,esc(x.phone),esc(x.address||'')]))}</section>
  <section class="card"><h2>Recent stock moves</h2>
   ${table(['Date','Item','Kind','Qty','Note'],db.stockMoves.slice().sort((a,b)=>b.date.localeCompare(a.date)).slice(0,10)
     .map(m=>[m.date,esc((db.inventory.find(i=>i.id===m.itemId)||{}).name||'—'),badge(m.kind),m.qty,esc(m.note||'')]))}</section></div>`;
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
  else if(r.type==='refunds'){head=['Date','Patient','Invoice','Method','Amount','Reason'];
    rows=db.refunds.map(x=>[x.date,pname(x.patientId),'INV-'+x.invoiceId,x.method,x.amount,x.reason||'']);}
  else if(r.type==='tasks'){head=['Deadline','Task','Assignee','Priority','Status'];
    rows=db.tasks.map(t=>[t.deadline,t.title,sname(t.assigneeId),t.priority,t.status]);}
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
  return head('Reports','Filter, search, sort, paginate, PDF (print) & CSV (DEMO)')+
  `<section class="card"><div class="toolbar">
   <div class="field"><label>Report</label><select id="repType">
    ${[['invoices','Invoices'],['appointments','Appointments'],['patients','Patients'],['expenses','Expenses'],['inventory','Equipment & supplies'],['sessions','Physio sessions'],['refunds','Refunds'],['tasks','Tasks']]
      .map(([k,l])=>`<option value="${k}" ${r.type===k?'selected':''}>${l}</option>`).join('')}</select></div>
   <div class="field"><label>From</label><input type="date" id="repFrom" value="${r.from}"></div>
   <div class="field"><label>To</label><input type="date" id="repTo" value="${r.to}"></div>
   <div class="field"><label>Search</label><input id="repQ" value="${esc(r.q)}" placeholder="Search report…"></div>
   <div class="field"><label>Sort</label><select id="repSort">
    ${[['date-desc','Date ↓'],['date-asc','Date ↑'],['amount-desc','Amount ↓'],['amount-asc','Amount ↑'],['name','Name A–Z']]
      .map(([k,l])=>`<option value="${k}" ${r.sort===k?'selected':''}>${l}</option>`).join('')}</select></div>
   <button class="btn btn-teal" id="repApply">Apply</button>
   <button class="btn btn-ghost" id="repCsv">⬇ CSV export</button>
   <button class="btn btn-primary" id="repPrint">🖨 PDF via print</button>
   <button class="btn btn-ghost" id="exportBtn">⬇ JSON backup</button></div>
  ${table(h,pg.rows.map(row=>row.map(fmt)))}
  <div class="pagination"><span>${pg.total} record(s) · page ${pg.page}/${pg.pages}</span>
   <span class="page-links"><button class="btn btn-sm btn-ghost" data-rep-page="-1" ${pg.page<=1?'disabled':''}>← Prev</button>
   <button class="btn btn-sm btn-ghost" data-rep-page="1" ${pg.page>=pg.pages?'disabled':''}>Next →</button></span></div></section>`;
}
/* ---------- Staff, tasks & announcements ---------- */
function staff(){
  const isAdmin=role==='Admin';
  const perf=db.staff.map(u=>{
    const ts=db.tasks.filter(t=>t.assigneeId===u.id);
    const att=db.attendance.filter(a=>a.staffId===u.id);
    return{name:u.name,role:u.role,tasks:ts.length,done:ts.filter(t=>t.status==='Completed').length,
      overdue:ts.filter(t=>t.status!=='Completed'&&t.deadline<today()).length,
      att:att.length?Math.round(att.filter(a=>a.status==='Present').length/att.length*100)+'%':'—'}});
  return head('Staff / Users','Team, tasks, announcements, attendance & leave (DEMO)',
   `<button class="btn btn-primary" data-act="add-task">+ Assign task</button>
    ${isAdmin?`<button class="btn btn-ghost" data-add="staff">+ Add staff</button>
    <button class="btn btn-teal" data-act="add-announcement">+ Announcement</button>`:''}`)+
  `<section class="card"><h2>Team</h2>${table(['Name','Role','Qualification','Specialty','Fee','Phone','Active','Attendance today',''],
   db.staff.map(u=>{const att=db.attendance.find(a=>a.staffId===u.id&&a.date===today());
    return[`<b>${esc(u.name)}</b>`,badge(u.role),esc(u.qualification||'—'),esc(u.specialty||''),u.fee?money(u.fee):'—',esc(u.phone),esc(u.active),
    att?badge(att.status):'<span class="muted">Not marked</span>',
    `<div class="row-actions">${isAdmin||role==='Staff'?['Present','Absent','Late'].map(x=>
      `<button class="btn btn-sm ${att&&att.status===x?'btn-teal':'btn-ghost'}" data-att="${u.id}:${x}">${x}</button>`).join(''):''}
     ${isAdmin?`<button class="btn btn-sm" data-toggle-staff="${u.id}">${u.active==='Yes'?'Deactivate':'Activate'}</button>`:''}</div>`]}))}</section>
  <section class="card"><h2>Tasks</h2>
   ${table(['Task','Assignee','Priority','Deadline','Status','Comments',''],
    db.tasks.slice().sort((a,b)=>a.deadline.localeCompare(b.deadline)).map(t=>[
     `<b>${esc(t.title)}</b>`,esc(sname(t.assigneeId)),badge(t.priority),
     t.deadline+(t.status!=='Completed'&&t.deadline<today()?' ⚠ overdue':''),
     badge(t.status),
     (t.comments||[]).map(c=>`<div class="small">${esc(c.by)} (${c.date}): ${esc(c.text)}</div>`).join('')||'<span class="muted small">—</span>',
     `<div class="row-actions">
      ${t.status!=='Completed'?`<button class="btn btn-sm btn-teal" data-act="task-next" data-id="${t.id}">${t.status==='Pending'?'Start':'Complete'}</button>`:''}
      <button class="btn btn-sm" data-act="task-comment" data-id="${t.id}">Comment</button>
      ${isAdmin?`<button class="btn btn-sm" data-act="edit-task" data-id="${t.id}">Edit</button>
      <button class="btn btn-sm btn-danger" data-act="del-task" data-id="${t.id}">Delete</button>`:''}</div>`]))}</section>
  <div class="grid-2"><section class="card"><h2>Announcements</h2>
   ${db.announcements.slice().sort((a,b)=>b.date.localeCompare(a.date)).map(a=>
     `<div class="mini"><b>${esc(a.title)}</b> · ${a.date} · ${esc(a.by||'')}<br><span class="muted">${esc(a.body)}</span></div>`).join('')||'<div class="empty-state">No announcements.</div>'}
   <h2 style="margin-top:18px">Performance summary (computed)</h2>
   ${table(['Staff','Role','Tasks','Done','Overdue','Attendance'],perf.map(x=>[esc(x.name),badge(x.role),x.tasks,x.done,x.overdue,x.att]))}</section>
  <section class="card"><h2>Leave requests</h2>
   <button class="btn btn-teal btn-sm" data-add="leave" style="margin-bottom:10px">+ Request leave</button>
   ${table(['Staff','From','To','Reason','Status',''],db.leaves.map(l=>[esc(sname(l.staffId)),l.from,l.to,esc(l.reason),badge(l.status),
    isAdmin&&l.status==='Pending'?`<div class="row-actions"><button class="btn btn-sm btn-teal" data-leave="${l.id}:Approved">Approve</button>
    <button class="btn btn-sm btn-danger" data-leave="${l.id}:Rejected">Reject</button></div>`:'']))}
   <h2 style="margin-top:18px">Attendance (recent)</h2>
   ${table(['Date','Staff','Status'],db.attendance.slice().sort((a,b)=>b.date.localeCompare(a.date)).slice(0,10)
     .map(a=>[a.date,esc(sname(a.staffId)),badge(a.status)]))}</section></div>`;
}
/* ---------- Patient portal (demo view) ---------- */
function portal(){
  const pid=+ui.portalPatient,pt=db.patients.find(x=>x.id===pid)||db.patients[0];
  const appts=db.appointments.filter(a=>a.patientId===pid).sort((a,b)=>(b.date+b.time).localeCompare(a.date+a.time));
  const ts=db.treatments.filter(t=>t.patientId===pid);
  const hs=db.homePrograms.filter(h=>h.patientId===pid&&h.status==='Active');
  const invs=db.invoices.filter(i=>i.patientId===pid).sort((a,b)=>b.date.localeCompare(a.date));
  const ss=db.physioSessions.filter(x=>x.patientId===pid).sort((a,b)=>a.date.localeCompare(b.date));
  return head('Patient Portal','Demo view of what a patient sees — own profile, visits, treatment, exercises & invoices',
    `<button class="btn btn-primary" data-act="portal-request">Request appointment</button>
     <button class="btn btn-ghost" data-act="doc-home" data-id="${pid}">🖨 My exercise sheet</button>`)+
  `<section class="card"><div class="field" style="max-width:340px"><label>Viewing as patient (demo)</label>
   <select id="portalPatient">${db.patients.map(x=>`<option value="${x.id}" ${x.id===pid?'selected':''}>${esc(x.name)} (${esc(x.code)})</option>`).join('')}</select></div>
   <div class="profile-head"><div class="profile-photo-fallback">${esc(pt.name.split(/\s+/).map(w=>w[0]).slice(0,2).join(''))}</div>
   <div><h2 style="margin:0">${esc(pt.name)}</h2><p class="muted">${esc(pt.code)} · ${pt.age} · ${esc(pt.gender)} · Blood ${esc(pt.blood)}<br>
   ${esc(pt.phone)} · ${esc(pt.address||'')} · Emergency ${esc(pt.emergency)}</p>
   <p>Condition: <b>${esc(pt.condition)}</b> · Consent: ${badge(pt.consent)}</p></div></div></section>
  <div class="grid-2"><section class="card"><h2>My appointments</h2>
   ${table(['Date','Time','Doctor','Room','Service','Status'],appts.slice(0,8).map(a=>[a.date,a.time,esc(a.doctor),esc(a.room),esc(a.service),badge(a.status)]))}</section>
  <section class="card"><h2>My treatment & recovery</h2>
   ${ts.map(t=>`<div class="mini"><b>${esc(t.service)}</b><br><span class="muted">Goal: ${esc(t.goal||'—')} · ${esc(t.frequency||'')}</span>
    <div class="bar-row"><span>Sessions</span><div class="bar-track"><div class="bar-fill" style="width:${Math.round(t.sessionsDone/Math.max(1,t.sessionsTotal)*100)}%"></div></div><b>${t.sessionsDone}/${t.sessionsTotal}</b></div></div>`).join('')||'<div class="empty-state">No treatment plan yet.</div>'}
   ${lineChart(ss.map(x=>({label:x.date,value:+x.painAfter})),'My pain recovery')}</section>
  <section class="card"><h2>My home exercises</h2>
   ${hs.map(h=>{const e=db.exercises.find(x=>x.id===h.exerciseId)||{};
     return `<div class="mini"><b>${esc(e.name||'Exercise')}</b> — ${h.sets} × ${h.reps} · ${esc(h.frequency)}<br>
     <span class="muted small">${esc(e.instructions||'')}</span></div>`}).join('')||'<div class="empty-state">No home program assigned.</div>'}</section>
  <section class="card"><h2>My invoices</h2>
   ${table(['#','Date','Service','Total','Paid','Due',''],invs.map(i=>[ 'INV-'+i.id,i.date,esc(i.service),money(i.total),money(i.paid),
     money(Math.max(0,i.total-i.paid)),`<button class="btn btn-sm" data-print="${i.id}">🖨 Bill</button>`]))}
   <p><b>Total due: ${money(invs.reduce((a,i)=>a+Math.max(0,i.total-i.paid),0))}</b></p></section></div>`;
}
/* ---------- Settings: clinic management + users ---------- */
function settings(){
  const st=db.settings;
  const f=(k,l,type='text')=>`<div class="field"><label>${l}</label><input name="${k}" type="${type}" value="${esc(st[k]??'')}"></div>`;
  const crud=(kind,id)=>`<div class="row-actions"><button class="btn btn-sm" data-act="edit-${kind}" data-id="${id}">Edit</button>
    <button class="btn btn-sm btn-danger" data-act="del-${kind}" data-id="${id}">Delete</button></div>`;
  return head('Settings','Clinic setup, departments, rooms, pricing, hours, policies, invoices & users (DEMO)')+
  `<section class="card security-card"><h2>🔐 My PIN &amp; security (demo)</h2>
   <p class="muted small">Signed in as <b>${esc(currentUser?userName(currentUser)+' ('+currentUser.username+')':'—')}</b> ·
   PIN ${currentUser&&pinRecord(currentUser)&&pinRecord(currentUser).hash?'<b>set</b>':'<b>not set</b>'} ·
   stored only as a salted SHA-256 hash in this browser, never in exports. Auto-lock after 5 minutes of inactivity;
   5 wrong PIN tries lock that user for 60 seconds.</p>
   <div class="form-actions"><button class="btn btn-primary btn-sm" data-act="change-pin">🔑 Change my PIN</button>
   <button class="btn btn-ghost btn-sm" data-act="lock-now">🔒 Lock now</button></div></section>
  <section class="card"><form id="settingsForm"><h2>Clinic branding</h2><div class="form-grid">
   ${f('clinic','Clinic name')}${f('tagline','Tagline')}${f('address','Address')}${f('phone','Phone')}
   ${f('email','Email (letterhead)')}${f('pan','PAN No. (letterhead)')}
   <div class="field"><label>Accent colour</label><input name="accent" type="color" value="${esc(st.accent||'#0e9594')}"></div>
   <div class="field"><label>Theme</label><select name="theme">
     <option value="light" ${st.theme!=='dark'?'selected':''}>Light</option>
     <option value="dark" ${st.theme==='dark'?'selected':''}>Dark</option></select></div></div>
   <h2>Billing & appointments</h2><div class="form-grid">
   ${f('fee','Consultation fee (NPR)','number')}${f('taxPct','Default tax %','number')}
   ${f('discountPct','Default discount %','number')}${f('slot','Appointment slot (minutes)','number')}</div>
   <h2>Operating hours</h2><div class="form-grid">
   ${f('openTime','Opens','time')}${f('closeTime','Closes','time')}
   <div class="field"><label>Weekly closed day</label><select name="closedDay">
    ${['Saturday','Sunday','None'].map(d=>`<option ${st.closedDay===d?'selected':''}>${d}</option>`).join('')}</select></div></div>
   <h2>Clinic policies</h2><div class="form-grid">
   ${f('policyCancellation','Cancellation policy')}${f('policyLate','Late arrival policy')}${f('policyNoShow','No-show policy')}</div>
   <h2>Invoice configuration</h2><div class="form-grid">
   ${f('invoicePrefix','Invoice prefix')}${f('invoiceDueDays','Payment due (days)','number')}${f('invoiceFooter','Invoice footer text')}</div>
   <div class="form-actions"><button class="btn btn-primary">Save settings</button></div></form></section>
  <div class="grid-2">
  <section class="card"><h2>Departments</h2><button class="btn btn-teal btn-sm" data-act="add-dept" style="margin-bottom:10px">+ Department</button>
   ${table(['Name','Head','Active',''],db.departments.map(d=>[`<b>${esc(d.name)}</b>`,esc(d.head),badge(d.active),crud('dept',d.id)]))}</section>
  <section class="card"><h2>Treatment rooms</h2><button class="btn btn-teal btn-sm" data-act="add-room" style="margin-bottom:10px">+ Room</button>
   ${table(['Name','Type','Capacity','Active',''],db.rooms.map(d=>[`<b>${esc(d.name)}</b>`,esc(d.type),d.capacity,badge(d.active),crud('room',d.id)]))}</section>
  <section class="card"><h2>Services & pricing</h2><button class="btn btn-teal btn-sm" data-act="add-service" style="margin-bottom:10px">+ Service</button>
   ${table(['Service','Department','Price','Mins','Active',''],db.servicePricing.map(d=>[`<b>${esc(d.name)}</b>`,esc(d.dept),money(d.price),d.duration,badge(d.active),crud('service',d.id)]))}</section>
  <section class="card"><h2>Holidays & closures</h2><button class="btn btn-teal btn-sm" data-act="add-holiday" style="margin-bottom:10px">+ Holiday</button>
   ${table(['Date','Name','Note',''],db.holidays.slice().sort((a,b)=>a.date.localeCompare(b.date)).map(d=>[d.date,`<b>${esc(d.name)}</b>`,esc(d.note||''),
     `<button class="btn btn-sm btn-danger" data-act="del-holiday" data-id="${d.id}">Delete</button>`]))}
   <p class="muted small">Open ${esc(st.openTime)}–${esc(st.closeTime)}, closed ${esc(st.closedDay)} (demo).</p></section>
  </div>
  <section class="card"><h2>Users & permissions</h2>
   <button class="btn btn-primary btn-sm" data-act="add-user" style="margin-bottom:10px">+ Create user</button>
   <p class="muted small">5 roles only: ${Object.keys(PERMS).map(r=>PERMS[r].label).join(' · ')}. Each role sees only its modules (permission-guarded).</p>
   ${table(['User','Username','Role','Modules','PIN','Active','Last login','Failed',''],
    db.users.map(u=>[`<b>${esc(sname(u.staffId))}</b>`,esc(u.username),badge(u.role),
     '<span class="small muted">'+esc((PERMS[u.role]?PERMS[u.role].views:[]).join(', '))+'</span>',
     (pinRecord(u)&&pinRecord(u).hash)?badge('Yes').replace('>Yes<','>PIN set<'):badge('No').replace('>No<','>Not set<'),
     badge(u.active),u.lastLogin||'—',u.failed||0,
     `<div class="row-actions"><button class="btn btn-sm" data-act="edit-user" data-id="${u.id}">Edit / role</button>
      <button class="btn btn-sm" data-act="toggle-user" data-id="${u.id}">${u.active==='Yes'?'Deactivate':'Activate'}</button>
      <button class="btn btn-sm btn-teal" data-act="reset-user" data-id="${u.id}">Reset PIN</button></div>`]))}</section>
  <div class="grid-2"><section class="card"><h2>Login history</h2>
   ${table(['Date','Time','Username','Role','Status','Device'],
    db.loginHistory.slice(0,12).map(x=>[x.date,x.time,esc(x.username),esc(x.role),
     x.status.startsWith('Success')?badge('Success'):badge('Failed'),esc(x.device||'')]))}
   <h3>Failed login attempts (${db.loginHistory.filter(x=>!x.status.startsWith('Success')).length})</h3>
   ${table(['Date','Username','Detail'],db.loginHistory.filter(x=>!x.status.startsWith('Success'))
     .map(x=>[x.date+' '+x.time,esc(x.username),esc(x.status)]))}</section>
  <section class="card"><h2>Activity log</h2>
   ${table(['Date','User','Action'],db.activityLog.slice(0,14).map(x=>[x.date,esc(x.user),esc(x.action)]))}</section></div>`;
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
const serviceField=(val)=>sel('service','Service',serviceNames().length?serviceNames():SERVICES,val);
const needRole=(roles,what)=>{if(roles.includes(role))return true;toast('⛔ '+role+' cannot '+what+' in this demo');return false};
function notificationsModal(){
  const mine=db.notifications.filter(n=>n.role===role||n.role==='All'||role==='Admin');
  const bg=showModal('🔔 Notifications — '+PERMS[role].label,
   (mine.length?mine.map(n=>`<div class="mini ${n.read?'':'notif-unread'}"><b>${esc(n.title)}</b> ${n.read?'':'<span class="badge badge-warning">Unread</span>'}
     <span class="muted small">${n.date} · for ${esc(n.role)}</span><br>${esc(n.body)}</div>`).join('')
    :'<div class="empty-state">No notifications.</div>'),
   `<button class="btn btn-teal" id="notifReadAll">Mark all read</button>`);
  bg.querySelector('#notifReadAll').onclick=()=>{mine.forEach(n=>n.read=true);save();bg.remove();render();toast('All notifications read')};
}
function assessmentForm(region,pid,type,completeId){
  if(!needRole(['Admin','Doctor'],'record assessments'))return;
  const t=TEMPLATES[region]||TEMPLATES.Back;
  modal((type||'Initial')+' assessment — '+region+' template',
   patientSelect(pid||ui.physioPatient)+sel('type','Assessment type',['Initial','Reassessment','Final'],type||'Initial')+
   sel('region','Body region',REGIONS,region)+field('date','Date','date','required',today())+
   field('pain','Pain score (0–10)','number','required','5')+
   field('location','Pain location','text','required',t.location)+field('duration','Duration of symptoms','text','','')+
   field('rom','Range of motion (ROM)','text','',t.rom)+field('strength','Muscle strength','text','',t.strength)+
   field('posture','Posture','text','',t.posture)+field('tests','Special tests','text','',t.tests)+
   field('diagnosis','Diagnosis / impression','text','required',t.diagnosis)+
   field('followUp','Follow-up / reassessment date','date','',offset(14))+area('goals','Goals',t.goals),
   d=>{if(completeId){const old=db.assessments.find(x=>x.id===completeId);if(old)old.status='Completed'}
     db.assessments.push({id:Date.now(),...d,patientId:+d.patientId,status:'Completed',
      pain:Math.min(10,Math.max(0,+d.pain||0))});
     ui.physioPatient=+d.patientId;logAct('Recorded '+d.type+' assessment ('+d.region+') for '+pname(+d.patientId));
     notify('Doctor','Assessment recorded (demo)',pname(+d.patientId)+' — '+d.region+' '+d.type+'.');
     toast('Assessment saved')});
}
function handleAct(act,id){
  const numId=isNaN(+id)?id:+id;
  const pt=()=>db.patients.find(x=>x.id===numId);
  if(act==='change-pin'){if(currentUser)beginPin(currentUser,'change');return}
  if(act==='lock-now'){lockApp(true);return}
  if(act==='queue-advance'){const a=db.appointments.find(x=>x.id===numId);const nx=a&&nextQueueStatus(a.status);
    if(nx){setAppt(a.id,nx);notify('Receptionist','Queue update (demo)',pname(a.patientId)+' → '+nx+'.')}return}
  if(act==='queue-today'){ui.queueDate=today();render();return}
  if(act==='remind'||act==='add-reminder'){
    const a=act==='remind'?db.appointments.find(x=>x.id===numId):null;
    modal('Schedule reminder',patientSelect(a?a.patientId:undefined)+
     sel('channel','Channel',['SMS (demo)','WhatsApp (demo)','Call (demo)','Email (demo)'])+
     sel('kind','Kind',['Appointment reminder','Payment reminder','Follow-up','Home program','Confirmation'])+
     field('date','Send date','date','required',a?a.date:offset(1))+
     area('message','Message',a?'Reminder: '+a.service+' on '+a.date+' '+a.time+' at HealWell (demo).':''),
     d=>{db.communications.push({id:Date.now(),...d,patientId:+d.patientId,status:'Scheduled'});
       notify('Receptionist','Reminder scheduled (demo)',pname(+d.patientId)+' · '+d.date);
       toast('Reminder scheduled')});return}
  if(act==='send-comm'){const c=db.communications.find(x=>x.id===numId);
    if(c){c.status='Sent';c.date=today();logAct('Sent '+c.channel+' reminder to '+pname(c.patientId));save();render();toast('Reminder sent (demo)')}return}
  if(act==='template'){assessmentForm(id);return}
  if(act==='reassess'){const a=db.assessments.filter(x=>x.patientId===numId).sort((x,y)=>y.date.localeCompare(x.date))[0];
    assessmentForm(a?a.region:'Back',numId,'Reassessment');return}
  if(act==='complete-assessment'){const a=db.assessments.find(x=>x.id===numId);
    if(a)assessmentForm(a.region,a.patientId,a.type,a.id);return}
  if(act==='doc-assessment'){const a=db.assessments.filter(x=>x.patientId===numId).sort((x,y)=>y.date.localeCompare(x.date))[0];
    if(a)assessmentDoc(a);else toast('No assessment yet for this patient');return}
  if(act==='doc-assessment-one'){assessmentDoc(db.assessments.find(x=>x.id===numId));return}
  if(act==='doc-plan'){treatmentPlanDoc(pt());return}
  if(act==='doc-progress'){progressDoc(pt());return}
  if(act==='doc-referral'){referralDoc(pt());return}
  if(act==='doc-home'){homeSheetDoc(pt());return}
  if(act==='ex-filter'){ui.exRegion=id;render();return}
  if(act==='add-exercise'){modal('Add exercise',
    field('name','Exercise name')+sel('region','Region',REGIONS)+
    field('sets','Sets','number','required','3')+field('reps','Reps','number','required','10')+
    field('hold','Hold','text','','—')+area('instructions','Instructions')+field('caution','Caution','text',''),
    d=>{db.exercises.push({id:Date.now(),...d,sets:+d.sets,reps:+d.reps});toast('Exercise added')});return}
  if(act==='assign-home'){const ex=db.exercises.find(x=>x.id===numId);
    modal('Assign home program',patientSelect(ui.physioPatient)+
     sel('exerciseId','Exercise',db.exercises.map(e=>[e.id,e.name+' ('+e.region+')']),ex?ex.id:undefined)+
     field('sets','Sets','number','required',ex?ex.sets:3)+field('reps','Reps','number','required',ex?ex.reps:10)+
     sel('frequency','Frequency',['Daily','2× daily','Alternate days','Hourly at desk','3×/week'])+
     field('note','Note','text',''),
     d=>{db.homePrograms.push({id:Date.now(),...d,patientId:+d.patientId,exerciseId:+d.exerciseId,
        sets:+d.sets,reps:+d.reps,assigned:today(),status:'Active'});
       notify('Doctor','Home program assigned (demo)',pname(+d.patientId)+' received a home program.');
       toast('Home program assigned')});return}
  if(act==='del-home'){if(confirm('Remove this home program?')){
    db.homePrograms=db.homePrograms.filter(h=>h.id!==numId);save();render()}return}
  if(act==='add-task'||act==='edit-task'){const t=act==='edit-task'?db.tasks.find(x=>x.id===numId):null;
    modal(t?'Edit task':'Assign task',field('title','Task','text','required',t?t.title:'')+
     sel('assigneeId','Assignee',db.staff.filter(u=>u.active==='Yes').map(u=>[u.id,u.name+' ('+u.role+')']),t?t.assigneeId:undefined)+
     sel('priority','Priority',['High','Medium','Low'],t?t.priority:'Medium')+
     field('deadline','Deadline','date','required',t?t.deadline:offset(1))+
     sel('status','Status',['Pending','In Progress','Completed'],t?t.status:'Pending'),
     d=>{const rec={...d,assigneeId:+d.assigneeId};
       if(t)Object.assign(t,rec);else db.tasks.push({id:Date.now(),...rec,comments:[]});
       notify('Staff','Task assigned (demo)',d.title+' · due '+d.deadline);toast('Task saved')});return}
  if(act==='del-task'){if(confirm('Delete task?')){db.tasks=db.tasks.filter(t=>t.id!==numId);save();render()}return}
  if(act==='task-next'){const t=db.tasks.find(x=>x.id===numId);
    if(t){t.status=t.status==='Pending'?'In Progress':'Completed';logAct('Task '+t.status+': '+t.title);save();render();toast('Task '+t.status)}return}
  if(act==='task-comment'){const t=db.tasks.find(x=>x.id===numId);
    modal('Comment — '+t.title,area('text','Comment'),
     d=>{t.comments=t.comments||[];t.comments.push({by:'Demo '+role,date:today(),text:d.text});toast('Comment added')});return}
  if(act==='add-announcement'){modal('New announcement',field('title','Title')+area('body','Announcement'),
    d=>{db.announcements.unshift({id:Date.now(),...d,date:today(),by:'Demo '+role});
      notify('All','Announcement (demo)',d.title);toast('Announcement posted')});return}
  if(act==='add-advance'){modal('Record advance payment',patientSelect()+
    field('amount','Amount (NPR)','number','required','1000')+sel('method','Method',PAY_METHODS)+
    field('date','Date','date','required',today())+field('note','Note','text',''),
    d=>{const amt=Math.max(0,+d.amount||0);if(!amt){alert('Enter amount.');return false}
      db.advances.push({id:Date.now(),...d,patientId:+d.patientId,amount:amt,balance:amt});
      logAct('Advance '+money(amt)+' from '+pname(+d.patientId));toast('Advance recorded')});return}
  if(act==='apply-advance'){const adv=db.advances.find(x=>x.id===numId);if(!adv)return;
    const inv=db.invoices.filter(i=>i.patientId===adv.patientId&&i.total>i.paid)
      .sort((a,b)=>a.date.localeCompare(b.date))[0];
    if(!inv){toast('No due invoice for '+pname(adv.patientId));return}
    const amt=Math.min(adv.balance,inv.total-inv.paid);
    adv.balance=round2(adv.balance-amt);inv.paid=round2(inv.paid+amt);
    inv.payments.push({date:today(),amount:amt,method:adv.method});
    logAct('Applied advance '+money(amt)+' to INV-'+inv.id);save();render();
    toast('Applied '+money(amt)+' to INV-'+inv.id);return}
  if(act==='add-refund'){const inv0=db.invoices.find(i=>i.id===numId);
    modal('Issue refund',sel('invoiceId','Invoice (with payments)',
      db.invoices.filter(i=>i.paid>0).map(i=>[i.id,'INV-'+i.id+' · '+pname(i.patientId)+' · paid '+money(i.paid)]),inv0?inv0.id:undefined)+
     field('amount','Refund amount (NPR)','number','required','')+sel('method','Method',PAY_METHODS)+
     field('date','Date','date','required',today())+field('reason','Reason'),
     d=>{const inv=db.invoices.find(i=>i.id===+d.invoiceId);const amt=Math.max(0,+d.amount||0);
       if(!inv||!amt||amt>inv.paid){alert('Refund must be above 0 and not more than paid ('+money(inv?inv.paid:0)+').');return false}
       inv.paid=round2(inv.paid-amt);
       db.refunds.push({id:Date.now(),invoiceId:inv.id,patientId:inv.patientId,amount:amt,
         method:d.method,date:d.date,reason:d.reason,status:'Completed'});
       logAct('Refund '+money(amt)+' on INV-'+inv.id);notify('Accountant','Refund issued (demo)',money(amt)+' · INV-'+inv.id);
       toast('Refund issued')});return}
  if(act==='portal-request'){modal('Request appointment — '+pname(ui.portalPatient),
    sel('service','Service',serviceNames())+field('date','Preferred date','date','required',offset(1))+
    field('time','Preferred time','time','required','10:00')+area('note','Note for clinic'),
    d=>{db.appointments.push({id:Date.now(),patientId:+ui.portalPatient,date:d.date,time:d.time,
        duration:db.settings.slot,doctor:(db.staff.find(u=>u.role==='Doctor')||{}).name||'Demo Doctor',
        room:roomNames()[0]||'Room 1',service:d.service,status:'Scheduled'});
      db.communications.push({id:Date.now()+1,patientId:+ui.portalPatient,channel:'Portal (demo)',
        kind:'Appointment request',date:today(),message:d.service+' '+d.date+' '+d.time+(d.note?' · '+d.note:''),status:'Sent'});
      notify('Receptionist','Portal appointment request (demo)',pname(ui.portalPatient)+' · '+d.date+' '+d.time);
      toast('Appointment requested — reception will confirm (demo)')});return}
  const crudMap={dept:['departments','Department',[['name','Name'],['head','Head']]],
    room:['rooms','Room',[['name','Name'],['type','Type'],['capacity','Capacity','number']]],
    service:['servicePricing','Service',[['name','Service'],['dept','Department'],['price','Price (NPR)','number'],['duration','Duration (min)','number']]]};
  for(const kind of Object.keys(crudMap)){
    if(act==='add-'+kind||act==='edit-'+kind){
      const[key,label,fields]=crudMap[kind];
      const rec=act==='edit-'+kind?db[key].find(x=>x.id===numId):null;
      modal((rec?'Edit ':'Add ')+label.toLowerCase(),
        fields.map(([n,l,t])=>field(n,l,t||'text','required',rec?rec[n]:'')).join('')+
        sel('active','Active',['Yes','No'],rec?rec.active:'Yes'),
        d=>{fields.forEach(([n,l,t])=>{if(t==='number')d[n]=+d[n]||0});
          if(rec)Object.assign(rec,d);else db[key].push({id:Date.now(),...d});
          logAct((rec?'Edited ':'Added ')+label.toLowerCase()+' '+d.name);toast(label+' saved')});return}
    if(act==='del-'+kind){const[key,label]=crudMap[kind];
      if(confirm('Delete this '+label.toLowerCase()+'?')){db[key]=db[key].filter(x=>x.id!==numId);save();render()}return}}
  if(act==='add-holiday'){modal('Add holiday / closure',
    field('name','Name')+field('date','Date','date','required',offset(7))+field('note','Note','text',''),
    d=>{db.holidays.push({id:Date.now(),...d});notify('All','Clinic closure (demo)',d.name+' · '+d.date);toast('Holiday added')});return}
  if(act==='del-holiday'){if(confirm('Delete holiday?')){db.holidays=db.holidays.filter(h=>h.id!==numId);save();render()}return}
  if(act==='add-user'||act==='edit-user'){const u=act==='edit-user'?db.users.find(x=>x.id===numId):null;
    modal(u?'Edit user / assign role':'Create user',
     sel('staffId','Staff member',db.staff.map(x=>[x.id,x.name]),u?u.staffId:undefined)+
     field('username','Username','text','required',u?u.username:'')+
     sel('role','Role',Object.keys(PERMS),u?u.role:'Staff')+
     sel('active','Active',['Yes','No'],u?u.active:'Yes'),
     d=>{const rec={...d,staffId:+d.staffId};
       if(u){Object.assign(u,rec);const st=db.staff.find(x=>x.id===u.staffId);if(st)st.role=d.role}
       else db.users.push({id:Date.now(),...rec,lastLogin:'—',failed:0});
       logAct((u?'Edited user ':'Created user ')+d.username+' ('+d.role+')');toast('User saved')});return}
  if(act==='toggle-user'){const u=db.users.find(x=>x.id===numId);
    if(u){u.active=u.active==='Yes'?'No':'Yes';logAct((u.active==='Yes'?'Activated':'Deactivated')+' user '+u.username);save();render()}return}
  if(act==='reset-user'){const u=db.users.find(x=>x.id===numId);if(!u)return;
    if(confirm('Clear the demo PIN for '+u.username+'? They will set a new PIN on next login.')){
      const pins=loadPins();delete pins[u.username];savePins(pins);
      u.failed=0;logAct('Reset PIN for '+u.username+' (demo)');save();
      notify(u.role,'PIN reset (demo)','Your demo PIN was cleared by Admin — set a new one at next login.');
      render();toast('PIN cleared for '+u.username+' (demo)')}return}
}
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
  on('[data-act]',el=>handleAct(el.dataset.act,el.dataset.id));
  const qp=document.getElementById('queueDate');
  if(qp)qp.onchange=()=>{ui.queueDate=qp.value||today();render()};
  const portalSel=document.getElementById('portalPatient');
  if(portalSel)portalSel.onchange=()=>{ui.portalPatient=+portalSel.value;render()};
  on('[data-checkin]',el=>setAppt(el.dataset.checkin,'Checked In'));
  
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
    doPrint(`<div class="report-print"><h1>${esc(db.settings.clinic)} — ${esc(ui.report.type)} report (DEMO)</h1><p>Save as PDF from the print dialog.</p>
     <p>${ui.report.from} → ${ui.report.to} · ${rows.length} record(s) · printed ${today()}</p>
     ${table(h,rows.map(r=>r.map(v=>esc(v))))}</div>`,false)};
  const ex=document.getElementById('exportBtn');
  if(ex)ex.onclick=()=>{download(new Blob([JSON.stringify(db,null,2)],{type:'application/json'}),'healwell-demo-data.json');toast('JSON backup exported — PIN hashes are never included')};
  const sf=document.getElementById('settingsForm');
  if(sf)sf.onsubmit=e=>{e.preventDefault();const d=Object.fromEntries(new FormData(sf));
    db.settings={...db.settings,...d,fee:+d.fee||600,taxPct:+d.taxPct||0,discountPct:+d.discountPct||0,slot:+d.slot||30,invoiceDueDays:+d.invoiceDueDays||7};logAct('Updated clinic settings');
    save();render();toast('Settings saved')};
}
function download(blob,name){const a=document.createElement('a');
  a.href=URL.createObjectURL(blob);a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(a.href),2000)}
function setAppt(id,status){const a=db.appointments.find(x=>x.id==id);if(!a)return;
  a.status=status;logAct('Appointment '+pname(a.patientId)+' → '+status);save();render();toast(pname(a.patientId)+' — '+status)}
function conflictCheck(cand,excludeId){
  const c=findConflict(db.appointments,cand,excludeId);
  if(c){alert('⚠️ Conflict: '+c.doctor+' / '+c.room+' already booked '+c.date+' '+c.time+
    ' for '+pname(c.patientId)+' ('+(c.duration||30)+' min). Choose another time, doctor or room.');return true}
  return false}
function reschedule(id){
  const a=db.appointments.find(x=>x.id===id);if(!a)return;
  modal('Reschedule — '+pname(a.patientId),
   field('date','Date','date','required',a.date)+field('time','Time','time','required',a.time)+
   field('duration','Duration (min)','number','required',a.duration||30)+doctorSelect(a.doctor)+sel('room','Room',roomNames(),a.room),
   d=>{const cand={...a,...d,duration:+d.duration};
     if(conflictCheck(cand,id))return false;
     Object.assign(a,cand);toast('Appointment rescheduled')});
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
  modal(item?'Edit item':'Add equipment / supply item',
   field('name','Name','text','required',i.name||'')+sel('type','Type',['Equipment','Supplies'],i.type)+
   field('sku','SKU / code','text','',i.sku||'')+field('qty','Quantity','number','required',i.qty??0)+
   field('unit','Unit','text','',i.unit||'pcs')+field('reorder','Reorder level','number','required',i.reorder??5)+
   field('expiry','Expiry date','date','',i.expiry||'')+
   field('location','Location','text','',i.location||'Store')+sel('supplier','Supplier',db.suppliers.map(x=>x.name),i.supplier)+field('price','Price (NPR)','number','required',i.price??0),
   d=>{const rec={...d,qty:+d.qty,reorder:+d.reorder,price:+d.price};
     if(item)Object.assign(item,rec);else db.inventory.push({id:Date.now(),...rec});
     toast('Item saved')});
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
   field('sets','Sets','number','required','3')+field('reps','Reps','number','required','10')+
   field('duration','Duration (min)','number','required','45')+
   sel('intensity','Intensity',['Low','Moderate','High'],'Moderate')+
   field('equipment','Equipment used','text','','Resistance Bands (demo)')+
   area('note','Session note'),
   d=>{const pb=Math.min(10,Math.max(0,+d.painBefore||0)),pa=Math.min(10,Math.max(0,+d.painAfter||0));
     const pid=t?t.patientId:+d.patientId;
     db.physioSessions.push({id:Date.now(),patientId:pid,treatmentId:treatmentId||null,
       date:d.date,painBefore:pb,painAfter:pa,note:d.note,therapist:d.therapist,
       sets:+d.sets||0,reps:+d.reps||0,duration:+d.duration||0,intensity:d.intensity,equipment:d.equipment});
     if(t&&t.sessionsDone<t.sessionsTotal)t.sessionsDone++;
     ui.physioPatient=pid;toast('Session recorded — pain '+pb+'→'+pa)});
}
function addForm(k){
  const roles={patient:['Admin','Receptionist'],appointment:['Admin','Receptionist'],
    treatment:['Admin','Doctor'],assessment:['Admin','Doctor'],session:['Admin','Doctor'],
    invoice:['Admin','Receptionist','Accountant'],expense:['Admin','Accountant'],
    staff:['Admin'],leave:['Admin','Staff','Doctor','Receptionist','Accountant'],
    inventory:['Admin','Staff'],supplier:['Admin','Staff']}[k];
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
    sel('room','Room',roomNames())+serviceField(),
    d=>{const cand={...d,patientId:+d.patientId,duration:+d.duration};
      if(conflictCheck(cand))return false;
      db.appointments.push({id:Date.now(),...cand,status:'Scheduled'});notify('Receptionist','New booking (demo)',pname(cand.patientId)+' · '+cand.date+' '+cand.time);toast('Appointment booked')});
  else if(k==='assessment')assessmentForm('Back',ui.physioPatient,'Initial');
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
    d=>{const id=Date.now();db.staff.push({id,...d,fee:+d.fee||0,active:'Yes'});
      db.users.push({id:id+1,staffId:id,username:d.name.toLowerCase().replace(/[^a-z]+/g,'.')+'.demo',role:d.role,active:'Yes',lastLogin:'—',failed:0});
      toast('Staff + user added')});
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

if(typeof module!=='undefined'&&module.exports)Object.assign(module.exports,{PERMS,NAV,seed,biStats,TEMPLATES,REGIONS,pinValid,hashPin,verifyPinHash,registerPinFailure,pinLockRemaining});
if(typeof document!=='undefined')render();

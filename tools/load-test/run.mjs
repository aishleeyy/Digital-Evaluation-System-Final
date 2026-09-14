import { readFile, writeFile } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';
const args = Object.fromEntries(process.argv.slice(2).reduce((rows, arg, i, all) => arg.startsWith('--') ? [...rows, [arg.slice(2), all[i + 1]]] : rows, []));
if (!args['base-url'] || !args['event-id']) {
  console.log('Usage: node tools/load-test/run.mjs --base-url http://HOST:PORT --event-id ID --users 800 --concurrency 50 --rounds 2 --output results.json');
  process.exit(1);
}
const base = args['base-url'].replace(/\/$/, '') + '/api';
const eventId = Number(args['event-id']);
const users = Number(args.users ?? 100), concurrency = Number(args.concurrency ?? 10), rounds = Number(args.rounds ?? 2);
if (![eventId, users, concurrency, rounds].every(n => Number.isInteger(n) && n > 0)) throw new Error('All numeric arguments must be positive integers.');
const runId = randomUUID();
const metrics = {}, identities = [], failures = [], codes = new Set();
let workflowErrors = 0;
async function request(name, path, body, token) {
  const start = performance.now();
  let ok = false, status = 0;
  try {
    const response = await fetch(base + path, {
      method: body ? 'POST' : 'GET',
      headers: {Accept:'application/json', ...(body ? {'Content-Type':'application/json'} : {}), ...(token ? {'X-Participant-Session':token} : {})},
      body: body ? JSON.stringify(body) : undefined,
      signal: AbortSignal.timeout(30000),
    });
    status = response.status;
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || `HTTP ${status}`);
    ok = true;
    return data;
  } catch(error) {
    if (failures.length < 20) failures.push({request:name, status, message:error.message});
    throw error;
  } finally {
    (metrics[name] ??= []).push({ms:performance.now()-start, ok, status});
  }
}
async function pool(items, task) {
  let index=0;
  await Promise.all(Array.from({length:Math.min(concurrency,items.length)},async()=> {
    while(index<items.length) { const item=items[index++]; try {await task(item);} catch(error) { workflowErrors++; if(failures.length<20) failures.push({workflow:true,message:error.message}); } }
  }));
}
const start=performance.now();
await pool(Array.from({length:users},(_,i)=>i),async i=>{
  const identity=await request('register','/participants/register',{event_id:eventId,device_id:`load-${runId}-${i}`,hardware_id:`load-hardware-${runId}-${i}`});
  if (!identity.participant_id || !identity.participant_code || !identity.session_token) throw new Error('Incomplete identity');
  if(codes.has(identity.participant_code)) throw new Error('Duplicate participant code');
  codes.add(identity.participant_code);
  const card=await request('generate','/bingo-card/generate',{participant_id:identity.participant_id},identity.session_token);
  if (!card.booths?.length) throw new Error('Empty bingo card');
  identities.push({...identity, card});
});
const registrationSeconds=(performance.now()-start)/1000;
console.log(`Registered and generated cards: ${identities.length}/${users} in ${registrationSeconds.toFixed(2)}s`);
for(let round=0;round<rounds;round++) {
 await pool(identities,async identity=> {
   await request('card',`/bingo-card?participant_id=${identity.participant_id}`,null,identity.session_token);
   await request('status',`/participants/${identity.participant_id}/evaluation/status`,null,identity.session_token);
 });
 console.log(`Read/status round ${round+1}/${rounds} complete`);
}
if (args.catalog) {
 const catalog = JSON.parse(await readFile(args.catalog, 'utf8'));
 await pool(identities, async identity => {
   const used = new Set(identity.card.booths.filter(b => b.category !== 'wildcard').map(b => b.booth_id));
   for (const slot of identity.card.booths) {
     const booth = slot.category === 'wildcard'
       ? catalog.find(b => b.category !== 'wildcard' && b.zone === slot.zone && !used.has(b.id))
       : catalog.find(b => b.id === slot.booth_id);
     if (!booth) throw new Error('No eligible fixture booth found');
     used.add(booth.id);
     const scan = await request('scan', '/scan/complete', {participant_id: identity.participant_id, expected_booth_id: slot.booth_id, scanned_qr: booth.qr_code}, identity.session_token);
     if (scan.result !== 'success') throw new Error(`Scan rejected: ${scan.result}`);
   }
   const data = await request('questions', `/participants/${identity.participant_id}/evaluation/questions`, null, identity.session_token);
   const selections = {};
   const answers = (data.questions ?? []).map(q => {
     const options = q.date_question_id ? q.programs_by_date?.[selections[q.date_question_id]] ?? [] : q.options ?? [];
     const answer = q.type === 'rating' ? '5' : q.type === 'text' ? 'Load test feedback' : q.type === 'multi_choice' ? [options[0]] : options[0];
     selections[q.id] = answer;
     return {question_id:q.id, answer, other_text:'Load test specification', remarks:'Load test remarks'};
   });
   const result = await request('evaluation', `/participants/${identity.participant_id}/evaluation`, {privacy_consent:true,personal_information:{affiliation:'Government',contact_number:'09000000000'},answers}, identity.session_token);
   if (!result.evaluation_completed) throw new Error('Evaluation was not saved');
 });
 console.log('Scan and evaluation workflows complete');
}
const soakSeconds = Number(args['soak-seconds'] ?? 0);
if (!Number.isFinite(soakSeconds) || soakSeconds < 0) throw new Error('Invalid soak duration');
if (soakSeconds > 0) {
 const end = performance.now() + soakSeconds * 1000;
 const progressTimer = setInterval(() => console.log(`Soak test: ${Math.max(0, Math.ceil((end-performance.now())/1000))}s remaining`), 20000);
 await Promise.all(identities.map(async identity => {
   await new Promise(resolve => setTimeout(resolve, Math.random() * 20000));
   while (performance.now() < end) {
     try {
       await request('soak_card', `/bingo-card?participant_id=${identity.participant_id}`, null, identity.session_token);
       await request('soak_status', `/participants/${identity.participant_id}/evaluation/status`, null, identity.session_token);
     } catch { workflowErrors++; }
     await new Promise(resolve => setTimeout(resolve, Math.min(20000 + Math.random()*5000, Math.max(0,end-performance.now()))));
   }
 }));
 clearInterval(progressTimer);
}
const seconds=(performance.now()-start)/1000;
const summary=Object.fromEntries(Object.entries(metrics).map(([name,rows])=>{
 const sorted=rows.map(r=>r.ms).sort((a,b)=>a-b);
 const percentile=p=>Math.round(sorted[Math.max(0,Math.ceil(sorted.length*p)-1)]??0);
 return [name,{requests:rows.length,errors:rows.filter(r=>!r.ok).length,p50_ms:percentile(.5),p95_ms:percentile(.95),p99_ms:percentile(.99),max_ms:percentile(1)}];
}));
const report={runId,base,eventId,users,concurrency,rounds,soakSeconds,registered:identities.length,uniqueCodes:codes.size,workflowErrors,seconds:Math.round(seconds*100)/100,registrationSeconds,summary,failures};
console.log(JSON.stringify(report,null,2));
if(args.output) await writeFile(args.output,JSON.stringify(report,null,2)+'\n');
if(workflowErrors || identities.length!==users || Object.values(summary).some(r=>r.errors)) process.exitCode=1;

import { readFileSync, writeFileSync } from 'node:fs';
import { randomBytes, randomUUID, sign } from 'node:crypto';
import { performance } from 'node:perf_hooks';

const file = process.argv[2];
const fixture = JSON.parse(readFileSync(file, 'utf8'));
const origin = new URL(fixture.origin);
if (origin.hostname !== '127.0.0.1' || origin.protocol !== 'http:' || fixture.users.length !== 100)
    throw Error('Load client guard failed');
const metrics = {};
let inflight = 0, peak = 0;
const started = performance.now();
const audio = readFileSync(fixture.root + '/audio.wav');
const video = readFileSync(fixture.root + '/video.mp4');
const photo = readFileSync(fixture.root + '/photo.jpg');

async function request(user, operation, target, options = {}, expected = [200]) {
    const method = options.method ?? 'GET';
    const headers = {Accept:'application/json', Cookie:user.cookie, 'X-Inertia':'true', 'X-Inertia-Version':fixture.version, ...options.headers};
    if (method !== 'GET') { delete headers['X-Inertia']; headers['X-CSRF-TOKEN'] = user.csrf; }
    if (options.noCsrf) delete headers['X-CSRF-TOKEN'];
    if (user.key) {
        const time = String(Math.floor(Date.now() / 1000));
        const nonce = randomBytes(16).toString('hex');
        headers['X-Workforce-Time'] = time;
        headers['X-Workforce-Nonce'] = nonce;
        headers['X-Workforce-Proof'] = sign('sha256', Buffer.from(`workforce-device-v1\n${method}\n${target}\n${time}\n${nonce}`), user.key).toString('base64');
        if (options.badProof) headers['X-Workforce-Proof'] = 'invalid';
        headers['X-Employee-Upload-Scope'] = `${user.id}:${user.device}`;
    }
    if(options.replay) Object.assign(headers,options.replay);
    if(options.captureProof) user.replayProof={...headers};
    const tick = performance.now();
    inflight++; peak = Math.max(peak, inflight);
    let status = 0, body = '';
    try {
        const response = await fetch(origin.origin + target, {method, headers, body:options.body, redirect:'manual', signal:AbortSignal.timeout(45000)});
        if(response.headers.get('X-Workforce-Load-Run')!==fixture.run) throw Error('Wrong benchmark server');
        status = response.status; body = await response.text();
    } finally {
        inflight--;
        (metrics[operation] ??= []).push({ms:performance.now()-tick,status,ok:expected.includes(status)});
    }
    if (!expected.includes(status)) throw Error(`Unexpected status in ${operation}: ${status}`);
    for (const label of fixture.labels.filter(label => label !== user.label)) {
        if (body.includes(label)) throw Error('Foreign tenant evidence in response');
    }
    return body;
}

const failures = [];
async function phase(fn, users = fixture.users) {
    const result = await Promise.allSettled(users.map(fn));
    for (const entry of result) if (entry.status === 'rejected') failures.push(String(entry.reason?.message ?? 'Request failed'));
}
await phase(user => request(user,'initial_read',user.key?'/employee':`/tenants/${user.tenant}/reports?range=30`));
await phase(async user => {
    if (!user.key) return request(user,'manager_search',`/tenants/${user.tenant}/team?search=Synthetic`);
    const form = new FormData();
    user.submission = randomUUID();
    form.set('submission_key',user.submission);
    form.set('text',`${user.label} synthetic load evidence; quantity and completion unknown.`);
    user.mediaKind = user.index%10===0 ? 'video' : user.index%10<8 ? 'audio' : 'text';
    if(user.mediaKind==='audio') form.set('audio',new Blob([audio],{type:'audio/wav'}),'synthetic.wav');
    if(user.mediaKind==='video') form.set('video',new Blob([video],{type:'video/mp4'}),'synthetic.mp4');
    if(user.mediaKind!=='text' && user.index%5===0) form.append('images[]',new Blob([photo],{type:'image/jpeg'}),'synthetic.jpg');
    const response = JSON.parse(await request(user,'submit_'+user.mediaKind,'/employee/reports',{method:'POST',body:form},[201]));
    user.report = response.id;
    if (!Number.isSafeInteger(user.report)) throw Error('Missing receipt');
    if(user.index<10) {
        const retry=JSON.parse(await request(user,'upload_retry','/employee/reports',{method:'POST',body:form},[201]));
        if(retry.id!==user.report) throw Error('Duplicate upload created another report');
    }
});
for(let round=0;round<3;round++) {
    await phase(user=>request(user,'concurrent_read',user.key
        ? `/employee/report-progress?ids%5B%5D=${user.report ?? 0}`
        : `/tenants/${user.tenant}/reports?range=30`));
}
// Keep all 100 sessions active for a measured interval, with realistic bounded
// think time. This exercises repeated queries while background work drains.
await phase(async user => {
    const until = performance.now() + 30000;
    let round = 0;
    do {
        await request(user, 'steady_read', user.key
            ? (round % 2 === 0 ? '/employee' : `/employee/report-progress?ids%5B%5D=${user.report ?? 0}`)
            : `/tenants/${user.tenant}/reports?range=30`);
        round++;
        await new Promise(resolve => setTimeout(resolve, 1500 + Math.floor(Math.random() * 500)));
    } while (performance.now() < until);
});
await phase(async user=> {
    if (!user.key) return request(user,'export',`/tenants/${user.tenant}/reports/export`);
    const result = JSON.parse(await request(user,'receipt',`/employee/upload-receipt?key=${user.submission}`));
    if(result.id!==user.report) throw Error('Wrong upload receipt');
});
await phase(user=>request(user,'tenant_denial',user.key
    ? `/employee/reports/${fixture.foreignReports[user.tenant]}`
    : `/tenants/${fixture.foreignTenants[user.tenant]}/reports`,{},[404]));
const employees = fixture.users.filter(u=>u.key);
await phase(async user => {
    await request(user,'valid_device_proof','/employee',{captureProof:true});
    await request(user,'replay_denial','/employee',{replay:user.replayProof},[401]);
    await request(user,'invalid_device_proof','/employee', {badProof:true},[401]);
    await request(user,'csrf_denial','/employee/reports',{method:'POST',body:new FormData(),noCsrf:true},[419]);
    if(user.mediaKind!=='text') {
        const detail=JSON.parse(await request(user,'private_detail',`/employee/reports/${user.report}`));
        const media=detail.props.media[0].id;
        await request(user,'private_range',`/employee/reports/${user.report}/media/${media}`,{headers:{Range:'bytes=0-31'}},[206]);
        await request(user,'foreign_private_range',`/employee/reports/${fixture.foreignReports[user.tenant]}/media/${media}`,{headers:{Range:'bytes=0-31'}},[404]);
    }
}, employees.slice(0,5));
const sorted = xs=>xs.slice().sort((a,b)=>a-b);
const percentile = (values,p)=>{const v=sorted(values);return v.length?Math.round(v[Math.max(0,Math.ceil(p*v.length)-1)]*100)/100:0;};
const groups=Object.fromEntries(Object.entries(metrics).map(([name,values])=>[name,{
    requests:values.length,unexpected:values.filter(v=>!v.ok).length,
    p50_ms:percentile(values.map(v=>v.ms),.5),p95_ms:percentile(values.map(v=>v.ms),.95),p99_ms:percentile(values.map(v=>v.ms),.99),
    statuses:Object.fromEntries([...new Set(values.map(v=>v.status))].map(s=>[s,values.filter(v=>v.status===s).length]))
}]));
const total=Object.values(metrics).reduce((n,v)=>n+v.length,0);
const elapsed=(performance.now()-started)/1000;
const success = failures.length===0 && peak===100;
writeFileSync(fixture.root+'/client-result.json',JSON.stringify({success,virtual_users:100,employees:95,managers:5,tenants:5,steady_seconds:30,think_time_ms:[1500,1999],peak_inflight:peak,requests:total,seconds:Math.round(elapsed*100)/100,requests_per_second:Math.round(total/elapsed*100)/100,unexpected_requests:Object.values(groups).reduce((n,v)=>n+v.unexpected,0),scenario_failures:failures.length,groups,reports:employees.filter(u=>u.report).map(u=>({id:u.report,tenant:u.tenant,kind:u.mediaKind}))}));
if(!success) process.exitCode=1;

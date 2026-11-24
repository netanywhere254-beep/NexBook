<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}"><title>NexBook Resume Studio</title>
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#182338;background:#f3f6fb}*{box-sizing:border-box}body{margin:0}.top{height:64px;background:#101a2c;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 24px}.brand{font-weight:800}.brand span{color:#62c5ff}.top a{color:#dce8f8;text-decoration:none;font-size:13px}.shell{max-width:1440px;margin:auto;padding:24px;display:grid;grid-template-columns:260px minmax(320px,1fr) minmax(320px,.9fr);gap:18px}.panel,.preview{background:#fff;border:1px solid #e2e8f1;border-radius:14px;box-shadow:0 8px 28px #172b4510}.side{padding:16px}.primary,.secondary{border:0;border-radius:9px;padding:11px 14px;font-weight:650;cursor:pointer}.primary{background:#176bd6;color:#fff}.secondary{background:#edf3fb;color:#25354d}.list{display:grid;gap:6px;margin-top:14px}.resume-item{border:0;background:#f7f9fc;border-radius:9px;text-align:left;padding:12px;cursor:pointer;color:#24334a}.resume-item.active{background:#eaf2ff;outline:1px solid #b8d2fa}.resume-item small{display:block;color:#7d899b;margin-top:4px}.editor{padding:22px}.heading{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.heading h1{font-size:22px;margin:0}.muted{color:#7d899b;font-size:12px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.field{display:grid;gap:6px;margin:14px 0}.field label{font-size:12px;font-weight:700;color:#59677d}.field input,.field textarea,.field select{width:100%;border:1px solid #dce4ef;border-radius:8px;padding:10px;font:inherit;font-size:14px;color:#24334a;background:#fff}.field textarea{min-height:90px;resize:vertical}.field.full{grid-column:1/-1}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:18px}.preview-wrap{padding:16px;background:#e9eef5;border-radius:14px}.preview{min-height:780px;padding:42px;max-width:680px;margin:auto;color:#263348}.cv-name{font-size:30px;font-weight:800;margin:0}.cv-contact{color:#6c788b;font-size:12px;margin:7px 0 26px}.cv-section{margin:22px 0}.cv-section h3{font-size:12px;letter-spacing:1.2px;text-transform:uppercase;border-bottom:1px solid #dce3ec;padding-bottom:7px;color:#176bd6}.cv-section p{font-size:13px;line-height:1.65;white-space:pre-wrap}.skill{display:inline-block;background:#edf3fb;border-radius:5px;padding:5px 8px;margin:3px;font-size:12px}.state{font-size:12px;color:#728096}.template-modern .cv-name{color:#176bd6}.template-classic .cv-section h3{color:#333;border-color:#999}.template-creative{border-top:8px solid #176bd6}.template-compact{padding:26px}.template-compact .cv-section{margin:13px 0}
@media(max-width:1050px){.shell{grid-template-columns:220px 1fr}.preview-wrap{grid-column:1/-1}.preview{min-height:600px}}@media(max-width:680px){.shell{display:flex;flex-direction:column;padding:12px}.grid{grid-template-columns:1fr}.field.full{grid-column:auto}.preview{padding:24px;min-height:500px}.top{padding:0 14px}}
@media print{body{background:#fff}.top,.side,.editor{display:none!important}.shell{display:block;padding:0}.preview-wrap{display:block;background:#fff;padding:0}.preview{box-shadow:none;border:0;border-radius:0;max-width:none;min-height:0;padding:18mm}}
</style></head>
<body>
<header class="top"><div class="brand">NexBook <span>Resume Studio</span></div><a href="/">Back to workspace</a></header>
<div class="shell">
<aside class="panel side"><button class="primary" id="newResume" style="width:100%">＋ Create resume</button><div class="muted" style="margin-top:14px">YOUR RESUMES</div><div class="list" id="resumeList"><div class="muted">Loading…</div></div></aside>
<section class="panel editor">
<div class="heading"><div><h1>Build your CV</h1><div class="muted">Edit your details and see the preview update instantly.</div></div><span class="state" id="saveState">Ready</span></div>
<div class="field"><label for="resumeTitle">Resume title</label><input id="resumeTitle" maxlength="180" value="My professional CV"></div>
<div class="field"><label for="template">Design template</label><select id="template"><option value="professional">Professional</option><option value="modern">Modern</option><option value="classic">Classic</option><option value="creative">Creative</option><option value="compact">Compact</option></select></div>
<div class="grid">
<div class="field"><label for="name">Full name</label><input id="name" placeholder="Your full name"></div>
<div class="field"><label for="email">Email address</label><input id="email" type="email" placeholder="you@example.com"></div>
<div class="field"><label for="phone">Phone</label><input id="phone" placeholder="+254…"></div>
<div class="field"><label for="location">Location</label><input id="location" placeholder="City, Country"></div>
<div class="field full"><label for="summary">Professional summary</label><textarea id="summary" placeholder="A concise introduction highlighting your strengths…"></textarea></div>
<div class="field full"><label for="experience">Work experience (one role per line)</label><textarea id="experience" placeholder="Job title — Company — Dates&#10;Key achievement or responsibility"></textarea></div>
<div class="field full"><label for="education">Education (one qualification per line)</label><textarea id="education" placeholder="Qualification — Institution — Year"></textarea></div>
<div class="field full"><label for="skills">Skills (separate with commas)</label><input id="skills" placeholder="Leadership, Excel, Networking, Customer service"></div>
<div class="field full"><label for="certifications">Certifications (one per line)</label><textarea id="certifications" placeholder="Certification — Issuer — Year"></textarea></div>
</div>
<div class="actions"><button class="primary" id="save">Save resume</button><button class="secondary" id="print">Print / Save PDF</button><button class="secondary" id="downloadDocx">Download DOCX</button><button class="secondary" id="delete" disabled>Delete</button></div>
<div class="muted" style="margin-top:12px">Tip: choose “Print / Save PDF” and select “Save as PDF” in your browser. DOCX export and guided CV import are planned next.</div>
</section>
<div class="preview-wrap"><article class="preview template-professional" id="preview"><h2 class="cv-name" id="pName">Your Name</h2><div class="cv-contact" id="pContact">Email · Phone · Location</div><section class="cv-section"><h3>Profile</h3><p id="pSummary">Your professional summary will appear here.</p></section><section class="cv-section"><h3>Experience</h3><p id="pExperience">Your work experience will appear here.</p></section><section class="cv-section"><h3>Education</h3><p id="pEducation">Your education will appear here.</p></section><section class="cv-section"><h3>Skills</h3><div id="pSkills"></div></section><section class="cv-section"><h3>Certifications</h3><p id="pCertifications"></p></section></article></div>
</div>
<script>
(()=> {
const csrf=document.querySelector('meta[name="csrf-token"]').content;
const $=id=>document.getElementById(id);
let currentId=null,dirty=false;
const fields=['resumeTitle','template','name','email','phone','location','summary','experience','education','skills','certifications'];
const val=id=>$(id).value.trim();
const lines=id=>val(id).split(/\r?\n/).map(x=>x.trim()).filter(Boolean);
function render(){
$('pName').textContent=val('name')||'Your Name';
$('pContact').textContent=[val('email'),val('phone'),val('location')].filter(Boolean).join(' · ')||'Email · Phone · Location';
$('pSummary').textContent=val('summary')||'Your professional summary will appear here.';
$('pExperience').textContent=val('experience')||'Your work experience will appear here.';
$('pEducation').textContent=val('education')||'Your education will appear here.';
$('pCertifications').textContent=val('certifications');
$('pSkills').replaceChildren(...(val('skills').split(',').map(x=>x.trim()).filter(Boolean).map(skill=>{const s=document.createElement('span');s.className='skill';s.textContent=skill;return s;})));
$('preview').className='preview template-'+val('template');
}
fields.forEach(id=>$(id).addEventListener('input',()=>{dirty=true;render();$('saveState').textContent='Unsaved changes';}));
async function api(url,options={}){const response=await fetch(url,{...options,headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf,...(options.headers||{})}});if(!response.ok){const body=await response.json().catch(()=>({}));throw new Error(body.message||Object.values(body.errors||{}).flat().join(' ')||'Request failed');}return response.status===204?null:response.json();}
function payload(){return {title:val('resumeTitle')||'Untitled resume',template_key:val('template'),status:'draft',content:{personal:{name:val('name'),email:val('email'),phone:val('phone'),location:val('location')},summary:val('summary'),experience:lines('experience'),education:lines('education'),skills:val('skills').split(',').map(x=>x.trim()).filter(Boolean),certifications:lines('certifications')}};}
function fill(record){currentId=record.id;const c=record.content||{},p=c.personal||{};$('resumeTitle').value=record.title||'';$('template').value=record.template_key||'professional';$('name').value=p.name||'';$('email').value=p.email||'';$('phone').value=p.phone||'';$('location').value=p.location||'';$('summary').value=c.summary||'';$('experience').value=(c.experience||[]).map(x=>typeof x==='string'?x:JSON.stringify(x)).join('\n');$('education').value=(c.education||[]).map(x=>typeof x==='string'?x:JSON.stringify(x)).join('\n');$('skills').value=(c.skills||[]).join(', ');$('certifications').value=(c.certifications||[]).join('\n');$('delete').disabled=false;dirty=false;$('saveState').textContent='Saved';render();list();}
async function list(){try{const result=await api('/nexbook/resumes');const items=result.data||[];$('resumeList').replaceChildren();if(!items.length){$('resumeList').innerHTML='<div class="muted">No resumes yet. Create your first CV.</div>';return;}items.forEach(item=>{const b=document.createElement('button');b.className='resume-item'+(item.id===currentId?' active':'');b.innerHTML='<strong></strong><small></small>';b.querySelector('strong').textContent=item.title;b.querySelector('small').textContent=(item.template_key||'professional')+' · v'+item.version;b.addEventListener('click',()=>load(item.id));$('resumeList').append(b);});}catch(e){$('resumeList').textContent=e.message;}}
async function load(id){try{const r=await api('/nexbook/resumes/'+id);fill(r.data);}catch(e){alert(e.message);}}
$('newResume').addEventListener('click',()=>{currentId=null;fields.forEach(id=>$(id).value='');$('resumeTitle').value='My professional CV';$('template').value='professional';$('delete').disabled=true;dirty=true;$('saveState').textContent='New resume';render();list();});
$('save').addEventListener('click',async()=>{try{$('saveState').textContent='Saving…';const data=payload();const result=currentId?await api('/nexbook/resumes/'+currentId,{method:'PUT',body:JSON.stringify(data)}):await api('/nexbook/resumes',{method:'POST',body:JSON.stringify(data)});fill(result.data);$('saveState').textContent='Saved successfully';}catch(e){$('saveState').textContent='Not saved';alert(e.message);}});
$('delete').addEventListener('click',async()=>{if(!currentId||!confirm('Move this resume to deleted items?'))return;try{await api('/nexbook/resumes/'+currentId,{method:'DELETE'});currentId=null;$('newResume').click();await list();}catch(e){alert(e.message);}});
$('print').addEventListener('click',()=>window.print());
$('downloadDocx').addEventListener('click',()=>{if(dirty){$('saveState').textContent='Save your resume before downloading DOCX.';return;}if(!currentId){$('saveState').textContent='Save your resume before downloading DOCX.';return;}window.location.href='/nexbook/resumes/'+currentId+'/export';});
render();list();
})();
</script></body></html>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $mode === 'register' ? 'Create account' : 'Sign in' }} · NexBook</title>
<style>
:root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#182338;background:#f3f6fb}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:22px;background:radial-gradient(circle at 15% 10%,#e0efff 0,transparent 34%),#f3f6fb}.shell{width:min(100%,440px)}.brand{text-align:center;font-size:25px;font-weight:850;letter-spacing:-1px;margin-bottom:22px;color:#14233b}.brand span{color:#2682e6}.tag{text-align:center;color:#8391a5;font-size:12px;margin-top:-15px;margin-bottom:23px}.card{background:#fff;border:1px solid #e3eaf3;border-radius:18px;padding:28px;box-shadow:0 18px 55px #18365a0c}.card h1{font-size:22px;margin:0 0 6px}.muted{color:#8391a5;font-size:12px;line-height:1.6;margin:0 0 20px}.field{display:grid;gap:7px;margin:14px 0}.field label{font-size:12px;font-weight:700;color:#52627a}.field input{width:100%;border:1px solid #dce5f0;border-radius:9px;padding:12px;font:inherit;font-size:14px;outline:none}.field input:focus{border-color:#4d91e8;box-shadow:0 0 0 3px #4d91e81a}.submit{width:100%;border:0;border-radius:9px;background:#2678df;color:#fff;font-weight:750;padding:13px;margin-top:8px;cursor:pointer}.submit:disabled{opacity:.6;cursor:wait}.switch{text-align:center;color:#7e8ca0;font-size:12px;margin:18px 0 0}.switch a{color:#2678df;text-decoration:none;font-weight:700}.message{display:none;margin:14px 0 0;padding:11px 12px;border-radius:9px;background:#fff5e6;color:#805c21;font-size:12px;line-height:1.5}.message.show{display:block}.message.error{background:#fff0ef;color:#9a3833}.hint{font-size:11px;color:#9aa5b4;margin-top:6px}.foot{text-align:center;color:#a2adbb;font-size:10px;margin-top:18px}@media(max-width:480px){.card{padding:22px}.brand{font-size:23px}}
</style>
</head>
<body>
<main class="shell">
<div class="brand">Nex<span>Book</span></div>
<div class="tag">Business finance, clearly managed.</div>
<section class="card">
<h1>{{ $mode === 'register' ? 'Create your NexBook account' : 'Welcome back' }}</h1>
<p class="muted">{{ $mode === 'register' ? 'Create your personal account. Your organisation owner or administrator can invite you into a workspace.' : 'Sign in to continue to your secure organisation workspace.' }}</p>
<form id="authForm" novalidate>
@if ($mode === 'register')
<div class="field"><label for="name">Full name</label><input id="name" name="name" autocomplete="name" maxlength="120" required></div>
@endif
<div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" required></div>
<div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="{{ $mode === 'register' ? 'new-password' : 'current-password' }}" required>@if ($mode === 'register')<div class="hint">At least 12 characters, including uppercase, lowercase, a number and a symbol.</div>@endif</div>
@if ($mode === 'register')
<div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
@else
<details style="margin:12px 0;font-size:11px;color:#718097"><summary style="cursor:pointer;color:#2678df">Forgot password?</summary><form id="forgotForm" style="display:flex;gap:7px;margin-top:10px"><input id="forgotEmail" type="email" placeholder="Your account email" required style="min-width:0;flex:1;border:1px solid #dce5f0;border-radius:8px;padding:10px;font:inherit"><button class="submit" style="width:auto;margin:0;padding:9px 12px" type="submit">Send link</button></form><div id="forgotMessage" class="hint" aria-live="polite"></div></details>
@endif
<button class="submit" id="submit" type="submit">{{ $mode === 'register' ? 'Create account' : 'Sign in' }}</button>
<div class="message" id="message" role="status" aria-live="polite"></div>
</form>
<p class="switch">{{ $mode === 'register' ? 'Already have an account?' : 'New to NexBook?' }} <a href="{{ $mode === 'register' ? '/login' : '/register' }}">{{ $mode === 'register' ? 'Sign in' : 'Create an account' }}</a></p>
</section>
<div class="foot">Protected workspace access · NexBook by Nexora</div>
</main>
<script>
(()=> {
const mode=@json($mode),csrf=document.querySelector('meta[name="csrf-token"]').content;
const form=document.getElementById('authForm'),button=document.getElementById('submit'),message=document.getElementById('message');
function show(text,error=false){message.textContent=text;message.classList.add('show');message.classList.toggle('error',error);}
async function request(url,data){const response=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(data)});const body=await response.json().catch(()=>({}));if(!response.ok)throw new Error(body.message||Object.values(body.errors||{}).flat().join(' ')||'Request failed. Please try again.');return body;}
const forgotForm=document.getElementById('forgotForm');if(forgotForm){forgotForm.addEventListener('submit',async event=>{event.preventDefault();const output=document.getElementById('forgotMessage');output.textContent='Sending…';try{const result=await request('/auth/forgot-password',{email:document.getElementById('forgotEmail').value.trim()});output.textContent=result.message||'If the account exists, a reset link will be sent.';}catch(error){output.textContent=error.message;}});}
form.addEventListener('submit',async event=>{
event.preventDefault();message.classList.remove('show','error');button.disabled=true;button.textContent=mode==='register'?'Creating account…':'Signing in…';
const data={email:document.getElementById('email').value.trim(),password:document.getElementById('password').value};
try{
if(mode==='register'){
data.name=document.getElementById('name').value.trim();data.password_confirmation=document.getElementById('password_confirmation').value;
const result=await request('/auth/register',data);
show((result.message||'Account created.')+' Check your email for a verification link. Once verified, ask your organisation administrator for an invitation if you do not yet belong to a workspace.');
button.textContent='Account created';
}else{
const result=await request('/auth/login',data);
if(result.email_verification_required){show('Your email address must be verified before workspace access. Check your inbox for the verification link, then sign in again.');button.disabled=false;button.textContent='Sign in';return;}
const me=await fetch('/auth/me',{credentials:'same-origin',headers:{'Accept':'application/json'}}).then(r=>r.json());
const organizations=me.user?.organizations||[];
if(!organizations.length){show('You are signed in, but no organisation is linked to this account yet. Ask your organisation owner or administrator to invite you.');button.disabled=false;button.textContent='Sign in';return;}
const active=organizations.find(o=>String(o.id)===String(me.active_organization_id))||organizations[0];
await request('/auth/organization',{organization_id:active.id});
window.location.assign('/nexbook');
}
}catch(error){show(error.message,true);button.disabled=false;button.textContent=mode==='register'?'Create account':'Sign in';}
});
})();
</script>
</body>
</html>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>NexBook Writer</title>
    <style>
        :root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#172033;background:#f4f6fa}
        *{box-sizing:border-box}body{margin:0}.top{height:64px;background:#101a2c;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 22px}
        .brand{font-weight:750;letter-spacing:.2px}.brand span{color:#61c5ff}.top a{color:#dce8f8;text-decoration:none;font-size:13px}
        .layout{display:grid;grid-template-columns:290px minmax(0,1fr);min-height:calc(100vh - 64px)}
        aside{background:#fff;border-right:1px solid #e4e9f1;padding:20px 14px}.new{width:100%;border:0;border-radius:10px;background:#1267d6;color:white;font-weight:650;padding:12px;cursor:pointer}
        .search{width:100%;margin:14px 0 10px;padding:10px;border:1px solid #dce3ed;border-radius:8px}.list{display:grid;gap:5px}.doc{border:0;background:transparent;text-align:left;padding:12px;border-radius:8px;cursor:pointer;color:#243047}.doc:hover,.doc.active{background:#edf4ff}.doc strong{display:block;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.doc small{display:block;color:#8490a3;margin-top:5px}
        main{padding:26px clamp(16px,4vw,58px);max-width:1100px;width:100%;margin:0 auto}.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:18px}
        .bar button,.bar select{border:1px solid #dce3ed;background:#fff;border-radius:8px;padding:9px 11px;cursor:pointer;color:#26344c}.bar button.primary{background:#1267d6;color:#fff;border-color:#1267d6}.bar button:disabled{opacity:.45;cursor:default}
        .state{font-size:12px;color:#758196;margin-left:auto}.title{width:100%;font-size:28px;font-weight:700;border:0;background:transparent;outline:none;padding:12px 0;color:#172033}
        .paper{background:#fff;min-height:68vh;border:1px solid #e5eaf1;border-radius:12px;padding:clamp(18px,4vw,48px);box-shadow:0 8px 28px #192b4610}
        textarea{display:block;width:100%;min-height:58vh;resize:vertical;border:0;outline:0;font:16px/1.8 ui-monospace,SFMono-Regular,Consolas,monospace;color:#29364b;background:transparent}
        .hint{font-size:12px;color:#8994a6;margin-top:14px}.empty{padding:20px;color:#8792a3;font-size:13px;text-align:center}
        @media(max-width:760px){.layout{grid-template-columns:1fr}aside{border-right:0;border-bottom:1px solid #e4e9f1;padding:12px}.list{display:flex;overflow:auto}.doc{min-width:150px}.paper{min-height:58vh}textarea{min-height:50vh}main{padding:18px 12px}.top{padding:0 14px}}
    </style>
</head>
<body>
<header class="top"><div class="brand">NexBook <span>Writer</span></div><a href="/">Back to workspace</a></header>
<div class="layout">
    <aside>
        <button class="new" id="newDoc">＋ New document</button>
        <input class="search" id="search" type="search" placeholder="Search your notes">
        <div class="list" id="documents"><div class="empty">Loading your documents…</div></div>
    </aside>
    <main>
        <div class="bar">
            <button type="button" data-insert="## ">H</button>
            <button type="button" data-insert="**bold**">B</button>
            <button type="button" data-insert="_italic_"><i>I</i></button>
            <button type="button" data-insert="- ">• List</button>
            <button type="button" data-insert="1. ">1. List</button>
            <button type="button" data-insert="> ">Quote</button>
            <select id="format" aria-label="Document format"><option value="markdown">Markdown</option><option value="plain">Plain text</option></select>
            <button id="favorite" type="button">☆ Favourite</button>
            <button id="history" type="button">History</button>
            <button id="print" type="button">Print</button>
            <select id="export" aria-label="Export format"><option value="">Export…</option><option value="docx">Word document (.docx)</option><option value="rtf">Word-compatible RTF (.rtf)</option><option value="txt">Text (.txt)</option><option value="md">Markdown (.md)</option></select>
            <span class="state" id="saveState">Ready</span>
        </div>
        <div class="paper">
            <input id="title" class="title" maxlength="180" placeholder="Untitled document" value="Untitled document">
            <textarea id="content" placeholder="Start writing… your notes are saved in your NexBook workspace."></textarea>
            <div class="hint">Your documents are private to this organisation. Changes are saved automatically and previous versions are kept in history.</div>
        </div>
    </main>
</div>
<script>
(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const title = document.getElementById('title');
    const body = document.getElementById('content');
    const format = document.getElementById('format');
    const state = document.getElementById('saveState');
    const list = document.getElementById('documents');
    let activeId = null, activeFavorite = false, saveTimer = null, loading = false;
    const api = async (url, options = {}) => {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: {'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf,...(options.headers||{})}
        });
        if (!response.ok) {
            const payload = await response.json().catch(() => ({}));
            throw new Error(payload.message || 'Could not complete the request.');
        }
        return response.status === 204 ? null : response.json();
    };
    const setState = value => { state.textContent = value; };
    const renderList = async (term = '') => {
        const payload = await api('/nexbook/documents?search=' + encodeURIComponent(term));
        list.replaceChildren();
        if (!payload.data.length) {
            const empty = document.createElement('div'); empty.className='empty'; empty.textContent='No documents yet. Create your first note.'; list.append(empty); return;
        }
        payload.data.forEach(item => {
            const button = document.createElement('button');
            button.className = 'doc' + (item.id === activeId ? ' active' : '');
            const name = document.createElement('strong'); name.textContent = item.title;
            const meta = document.createElement('small'); meta.textContent = (item.format || 'markdown') + ' · v' + item.version;
            button.append(name, meta);
            button.addEventListener('click', () => openDocument(item.id));
            list.append(button);
        });
    };
    const openDocument = async id => {
        try {
            if (saveTimer) { clearTimeout(saveTimer); saveTimer = null; await save(); }
            const payload = await api('/nexbook/documents/' + id);
            const item = payload.data; loading = true;
            activeId = item.id; activeFavorite = !!item.is_favorite;
            title.value = item.title; body.value = item.content || ''; format.value = item.format || 'markdown';
            document.getElementById('favorite').textContent = activeFavorite ? '★ Favourite' : '☆ Favourite';
            loading = false; setState('Saved · v' + item.version); await renderList(document.getElementById('search').value);
        } catch (error) { loading = false; setState(error.message); }
    };
    const save = async () => {
        if (loading) return;
        const payload = {title: title.value.trim() || 'Untitled document', content: body.value, format: format.value, is_favorite: activeFavorite};
        try {
            setState('Saving…');
            const result = await api(activeId ? '/nexbook/documents/' + activeId : '/nexbook/documents', {
                method: activeId ? 'PUT' : 'POST', body: JSON.stringify(payload)
            });
            activeId = result.data.id; setState('All changes saved · v' + result.data.version);
            await renderList(document.getElementById('search').value);
        } catch (error) { setState('Save failed: ' + error.message); }
    };
    const scheduleSave = () => {
        if (loading) return;
        setState('Unsaved changes…');
        if (saveTimer) clearTimeout(saveTimer);
        saveTimer = setTimeout(() => { saveTimer = null; save(); }, 750);
    };
    document.getElementById('newDoc').addEventListener('click', async () => {
        if (saveTimer) { clearTimeout(saveTimer); saveTimer = null; await save(); }
        loading = true; activeId = null; activeFavorite = false;
        title.value = 'Untitled document'; body.value = ''; format.value = 'markdown';
        loading = false; setState('New document'); await renderList(document.getElementById('search').value); body.focus();
    });
    [title, body, format].forEach(el => el.addEventListener('input', scheduleSave));
    document.getElementById('favorite').addEventListener('click', () => {
        activeFavorite = !activeFavorite;
        document.getElementById('favorite').textContent = activeFavorite ? '★ Favourite' : '☆ Favourite';
        scheduleSave();
    });
    document.querySelectorAll('[data-insert]').forEach(button => button.addEventListener('click', () => {
        const insertion = button.dataset.insert, start = body.selectionStart, end = body.selectionEnd;
        const selected = body.value.slice(start, end);
        let replacement = insertion;
        if (insertion === '**bold**' && selected) replacement = '**' + selected + '**';
        else if (insertion === '_italic_' && selected) replacement = '_' + selected + '_';
        body.setRangeText(replacement, start, end, 'end'); body.focus(); scheduleSave();
    }));
    document.getElementById('export').addEventListener('change', async event => {
        const selected = event.target.value; event.target.value = '';
        if (!selected) return;
        if (saveTimer) { clearTimeout(saveTimer); saveTimer = null; await save(); }
        if (!activeId) { setState('Save the note before exporting.'); return; }
        window.location.href = '/nexbook/documents/' + activeId + '/export?format=' + selected;
    });
    document.getElementById('history').addEventListener('click', async () => {
        if (!activeId) { setState('Save the note before viewing history.'); return; }
        try {
            const payload = await api('/nexbook/documents/' + activeId + '/revisions');
            const versions = payload.data.map(item => 'v' + item.version + ' — ' + item.title + ' — ' + new Date(item.created_at).toLocaleString());
            alert('Document history\n\n' + versions.join('\n'));
        } catch (error) { setState(error.message); }
    });
    document.getElementById('print').addEventListener('click', () => window.print());
    document.getElementById('search').addEventListener('input', event => {
        clearTimeout(window.nexbookSearchTimer);
        window.nexbookSearchTimer = setTimeout(() => renderList(event.target.value).catch(error => setState(error.message)), 250);
    });
    renderList().catch(error => { list.textContent = error.message; });
})();
</script>
</body>
</html>

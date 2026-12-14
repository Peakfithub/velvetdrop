// Live support chat (polls every 4 seconds). Works for customers and admins.
{
  const box = document.getElementById('chat');
  if (box) {
    const list = document.getElementById('msgs'), form = document.getElementById('send'), input = document.getElementById('body');
    const me = box.dataset.me, conv = box.dataset.conv || '', api = box.dataset.api;
    let last = 0, busy = false;
    const q = p => api + '?' + new URLSearchParams({...p, ...(conv ? {conv} : {})});
    const fmt = s => { const d = new Date(s.replace(' ', 'T')); return isNaN(d) ? '' : d.toLocaleString([], {month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit'}); };
    function add(m) {
      if (m.id <= last) return; last = m.id;
      const el = document.createElement('div');
      el.className = 'msg' + (m.sender === me ? ' me' : '');
      el.textContent = m.body;
      const t = document.createElement('time'); const who = m.sender === me ? 'You' : (me === 'admin' ? 'Customer' : 'Velvet Drop support');
      t.textContent = (window.vdT ? vdT(who) : who) + ' · ' + fmt(m.at);
      el.append(t); list.append(el);
    }
    async function poll() {
      if (busy) return; busy = true;
      try {
        const r = await fetch(q({after: last}), {credentials: 'same-origin'});
        const d = await r.json();
        if (d.messages?.length) {
          const atEnd = list.scrollHeight - list.scrollTop - list.clientHeight < 60;
          d.messages.forEach(add);
          if (atEnd) list.scrollTop = list.scrollHeight;
        }
      } catch (e) {} finally { busy = false; }
    }
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const body = input.value.trim(); if (!body) return;
      input.value = ''; input.focus();
      const fd = new FormData(); fd.append('body', body); fd.append('csrf', box.dataset.csrf); if (conv) fd.append('conv', conv);
      await fetch(q({after: last}), {method: 'POST', body: fd, credentials: 'same-origin'}).then(r => r.json()).then(d => {
        (d.messages || []).forEach(add); list.scrollTop = list.scrollHeight;
      }).catch(() => { input.value = body; });
    });
    input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
    poll().then(() => list.scrollTop = list.scrollHeight); setInterval(poll, 4000);
  }
}

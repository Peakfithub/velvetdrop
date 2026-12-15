// Product & category pages: 18+ check, add to bag, Favorite fire, bag count (shares the store's saved bag)
{
  const get = (k, d) => { try { return JSON.parse(localStorage.getItem(k)) ?? d; } catch (e) { return d; } };
  const set = (k, v) => { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} };
  const gate = document.getElementById('gate');
  if (gate && !get('vd-age', false)) gate.hidden = false;
  document.getElementById('gate-yes')?.addEventListener('click', () => { set('vd-age', true); gate.hidden = true; });
  const count = () => { const c = get('vd-cart', {}); const n = Object.values(c).reduce((a, b) => a + b, 0); const b = document.getElementById('bagn'); if (b) b.textContent = n || ''; };
  const favs = new Set(get('vd-favs', [])), pending = new Set(get('vd-favs-pending', []));
  const paint = () => document.querySelectorAll('[data-fav]').forEach(b => {
    const on = favs.has(b.dataset.fav); b.setAttribute('aria-pressed', on);
    const l = b.querySelector('span:last-child'); if (l) l.textContent = on ? 'In your Favorite fire' : 'Add to Favorite fire';
  });
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-add]');
    if (a) { const c = get('vd-cart', {}); c[a.dataset.add] = (c[a.dataset.add] || 0) + 1; set('vd-cart', c); location.href = '/#bag'; return; }
    const f = e.target.closest('[data-fav]');
    if (f) { const k = f.dataset.fav, on = !favs.has(k); on ? (favs.add(k), pending.add(k)) : (favs.delete(k), pending.delete(k)); set('vd-favs', [...favs]); set('vd-favs-pending', [...pending]); paint(); }
  });
  count(); paint();
}

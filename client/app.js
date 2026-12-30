'use strict';
// Client web Aplikasi Atlet - Bulan Hidayatul Hikmah (23670116)
// Token JWT disimpan di sessionStorage dan dikirim lewat header Authorization: Bearer <token>.
// Client TIDAK memanggil API pihak ketiga; semuanya lewat server (API key hanya ada di .env server).

const API = location.pathname.replace(/\/client\/.*$/, '') + '/server';
const $ = (s, el = document) => el.querySelector(s);
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const app = $('#app');

// ---------- Sesi ----------
const sesi = {
  get token() { return sessionStorage.getItem('token'); },
  get user() { try { return JSON.parse(sessionStorage.getItem('user') || 'null'); } catch { return null; } },
  simpan(token, user) { sessionStorage.setItem('token', token); sessionStorage.setItem('user', JSON.stringify(user)); },
  hapus() { sessionStorage.removeItem('token'); sessionStorage.removeItem('user'); },
};
function decodeJwt(t) {
  try {
    const p = t.split('.')[1].replace(/-/g, '+').replace(/_/g, '/');
    return JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(p), c => c.charCodeAt(0))));
  } catch { return null; }
}

// ---------- Pemanggil API ----------
async function api(path, { method = 'GET', body, auth = true } = {}) {
  const h = { Accept: 'application/json' };
  if (body !== undefined) h['Content-Type'] = 'application/json';
  if (auth && sesi.token) h.Authorization = 'Bearer ' + sesi.token;
  let res;
  try { res = await fetch(API + path, { method, headers: h, body: body !== undefined ? JSON.stringify(body) : undefined }); }
  catch { throw { status: 0, pesan: 'Tidak dapat menghubungi server. Periksa koneksi atau pastikan server berjalan.' }; }
  let data = null;
  try { data = await res.json(); } catch { /* bukan JSON */ }
  if (res.status === 401 && auth) { sesi.hapus(); toast('Sesi berakhir, silakan login lagi', true); location.hash = '#/login'; }
  if (!res.ok) throw { status: res.status, pesan: data?.pesan || ('Galat ' + res.status), errors: data?.errors, data };
  return data;
}
const qs = o => Object.entries(o).filter(([, v]) => v !== '' && v != null).map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(v)}`).join('&');

// ---------- Komponen kecil ----------
let toastTimer;
function toast(msg, galat = false) {
  const t = $('#toast'); t.textContent = msg; t.className = 'toast' + (galat ? ' galat' : ''); t.hidden = false;
  clearTimeout(toastTimer); toastTimer = setTimeout(() => t.hidden = true, 3500);
}
function modal(isi, lebar) {
  const latar = document.createElement('div');
  latar.className = 'modal-latar';
  latar.innerHTML = `<div class="modal" role="dialog" aria-modal="true" ${lebar ? `style="max-width:${lebar}px"` : ''}>${isi}</div>`;
  const tutup = () => latar.remove();
  latar.addEventListener('mousedown', e => { if (e.target === latar) tutup(); });
  document.body.appendChild(latar);
  return { el: latar.firstElementChild, tutup };
}
const badge = (v, kls = v) => `<span class="tag ${esc(kls)}">${esc(v)}</span>`;
const badgeStatus = s => `<span class="pill ${Number(s) > 0 && Number(s) < 400 ? 'st-ok' : 'st-bad'}">${esc(s)}</span>`;
const inisial = n => String(n || '?').trim().split(/\s+/).slice(0, 2).map(k => k[0]).join('').toUpperCase();
const IKON = {
  beranda: '<svg viewBox="0 0 24 24"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/></svg>',
  atlet: '<svg viewBox="0 0 24 24"><circle cx="12" cy="7" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/></svg>',
  jadwal: '<svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>',
  pengguna: '<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.5 3-6 7-6s7 2.5 7 6"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14c2.5.6 4 2.6 4 6"/></svg>',
  log: '<svg viewBox="0 0 24 24"><path d="M5 4h14v16H5z"/><path d="M9 9h6M9 13h6M9 17h3"/></svg>',
  docs: '<svg viewBox="0 0 24 24"><path d="M8 6l-6 6 6 6M16 6l6 6-6 6"/></svg>',
  ubah: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>',
  hapus: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>',
  klub: '<svg viewBox="0 0 24 24"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/></svg>',
};
function pesanGalat(e) {
  let t = esc(e.pesan || 'Terjadi kesalahan');
  if (e.errors && typeof e.errors === 'object') t += '<ul>' + Object.entries(e.errors).map(([k, v]) => `<li><b>${esc(k)}</b>: ${esc(v)}</li>`).join('') + '</ul>';
  return t;
}
const adaRole = (...r) => r.includes(sesi.user?.role);

// Modal formulir generik. fields: [{k,label,type,opsi,req,step,min,max,help}]
function formModal({ judul, fields, nilai = {}, simpan, tombol = 'Simpan' }) {
  const m = modal(`<h3>${esc(judul)}</h3><form novalidate><div class="baris2">${fields.map(f => {
    const v = nilai[f.k] ?? '';
    let input;
    if (f.type === 'select') input = `<select name="${f.k}">${f.opsi.map(o => `<option value="${esc(o.v)}" ${String(o.v) === String(v) ? 'selected' : ''}>${esc(o.t)}</option>`).join('')}</select>`;
    else if (f.type === 'textarea') input = `<textarea name="${f.k}" rows="2" maxlength="255">${esc(v)}</textarea>`;
    else input = `<input name="${f.k}" type="${f.type || 'text'}" value="${esc(v)}" ${f.step ? `step="${f.step}"` : ''} ${f.min != null ? `min="${f.min}"` : ''} ${f.max != null ? `max="${f.max}"` : ''}>`;
    return `<div ${f.lebar ? 'style="grid-column:1/-1"' : ''}><label>${esc(f.label)}${f.req ? ' *' : ''}</label>${input}<div class="err" data-err="${f.k}"></div>${f.help ? `<div class="help">${esc(f.help)}</div>` : ''}</div>`;
  }).join('')}</div><div class="alert galat" hidden id="galatForm"></div>
  <div class="aksi-form"><button type="button" class="btn garis" data-tutup>Batal</button><button class="btn" type="submit">${esc(tombol)}</button></div></form>`);
  const form = $('form', m.el);
  $('[data-tutup]', m.el).onclick = m.tutup;
  form.onsubmit = async e => {
    e.preventDefault();
    const data = {};
    fields.forEach(f => {
      const raw = form.elements[f.k].value.trim();
      data[f.k] = f.type === 'number' ? (raw === '' ? null : Number(raw)) : raw;
    });
    m.el.querySelectorAll('[data-err]').forEach(x => x.textContent = '');
    $('#galatForm', m.el).hidden = true;
    const btn = $('button[type=submit]', m.el); btn.disabled = true;
    try { await simpan(data); m.tutup(); }
    catch (er) {
      Object.entries(er.errors || {}).forEach(([k, v]) => { const x = m.el.querySelector(`[data-err="${k}"]`); if (x) x.textContent = v; });
      const g = $('#galatForm', m.el); g.innerHTML = pesanGalat({ pesan: er.pesan }); g.hidden = false;
    } finally { btn.disabled = false; }
  };
  return m;
}

// Tampilan daftar generik: pencarian, filter, urutan, paginasi. Mode tabel (cfg.kolom) atau kartu (cfg.kartu).
function viewDaftar(cfg) {
  const st = { page: 1, limit: cfg.limit || (cfg.kartu ? 9 : 10), q: '', sort: cfg.sort, f: {} };
  app.innerHTML = `<div class="page-head"><div><h2>${esc(cfg.judul)}</h2><p class="count" id="jumlah"></p></div><div id="aksiAtas">${cfg.tombolAtas || ''}</div></div>
    ${cfg.info ? `<div class="alert info">${esc(cfg.info)}</div>` : ''}
    <div class="filter">${cfg.cari ? `<input id="cari" type="search" placeholder="${esc(cfg.cari === true ? 'Cari…' : cfg.cari)}" aria-label="Cari">` : ''}
    ${cfg.urutOpsi ? `<select id="urutan" aria-label="Urutkan">${cfg.urutOpsi.map(o => `<option value="${esc(o.v)}">${esc(o.t)}</option>`).join('')}</select>` : ''}
    ${(cfg.filter || []).map(f => f.opsi
      ? `<select data-f="${f.k}" aria-label="${esc(f.label)}"><option value="">${esc(f.label)}: semua</option>${f.opsi.map(o => `<option>${esc(o)}</option>`).join('')}</select>`
      : `<input data-f="${f.k}" placeholder="${esc(f.label)}" aria-label="${esc(f.label)}" ${f.type ? `type="${f.type}"` : ''}>`).join('')}</div>
    <div id="tabel">Memuat…</div><div class="pager" id="pager"></div>`;
  let baris = [];
  async function muat() {
    try {
      const j = await api(`${cfg.endpoint}?${qs({ page: st.page, limit: st.limit, sort: st.sort, q: st.q, ...st.f })}`);
      baris = j.data;
      const m = j.meta;
      $('#jumlah').textContent = `${m.total} ${cfg.satuan || 'data'}`;
      if (!baris.length) $('#tabel').innerHTML = '<div class="kosong"><strong>Tidak ada data yang cocok.</strong></div>';
      else if (cfg.kartu) $('#tabel').innerHTML = `<div class="cards">${baris.map((r, i) => cfg.kartu(r, i)).join('')}</div>`;
      else {
        const arah = st.sort.startsWith('-') ? '▼' : '▲', kolomUrut = st.sort.replace(/^-/, '');
        $('#tabel').innerHTML = `<div class="table-wrap"><table class="tbl responsif"><thead><tr>${cfg.kolom.map(c =>
          `<th ${c.urut ? `class="urut" data-urut="${c.urut}"` : ''}>${esc(c.label)}${c.urut === kolomUrut ? ' ' + arah : ''}</th>`).join('')}${cfg.aksi ? '<th>Aksi</th>' : ''}</tr></thead>
          <tbody>${baris.map((r, i) => `<tr>${cfg.kolom.map(c => `<td data-label="${esc(c.label)}">${c.fmt ? c.fmt(r) : esc(r[c.k])}</td>`).join('')}
          ${cfg.aksi ? `<td class="aksi">${cfg.aksi(r).map(a => `<button class="btn kecil ${a.kls || 'lunak'}" data-i="${i}" data-a="${a.k}">${esc(a.label)}</button>`).join('')}</td>` : ''}</tr>`).join('')}</tbody></table></div>`;
      }
      $('#pager').innerHTML = `<span>Halaman ${m.page} dari ${m.total_pages}</span>
        <span><button class="btn kecil garis" id="prev" ${m.page <= 1 ? 'disabled' : ''}>‹ Sebelumnya</button>
        <button class="btn kecil garis" id="next" ${m.page >= m.total_pages ? 'disabled' : ''}>Berikutnya ›</button></span>`;
      $('#prev').onclick = () => { st.page--; muat(); };
      $('#next').onclick = () => { st.page++; muat(); };
    } catch (e) { $('#tabel').innerHTML = `<div class="alert galat">${pesanGalat(e)}</div>`; $('#pager').innerHTML = ''; }
  }
  app.onclick = e => {
    const th = e.target.closest('[data-urut]');
    if (th) { const k = th.dataset.urut; st.sort = st.sort === k ? '-' + k : k; st.page = 1; muat(); return; }
    const b = e.target.closest('button[data-a]');
    if (b) cfg.onAksi(b.dataset.a, baris[+b.dataset.i], muat);
    if (e.target.closest('[data-tambah]')) cfg.onAksi('tambah', null, muat);
  };
  let tunda;
  const ubah = () => { clearTimeout(tunda); tunda = setTimeout(() => { st.page = 1; muat(); }, 300); };
  if (cfg.cari) $('#cari').oninput = e => { st.q = e.target.value.trim(); ubah(); };
  if (cfg.urutOpsi) $('#urutan').onchange = e => { st.sort = e.target.value; st.page = 1; muat(); };
  app.querySelectorAll('[data-f]').forEach(el => el.oninput = () => { st.f[el.dataset.f] = el.value.trim(); ubah(); });
  muat();
}

// ---------- Halaman tamu: Daftar & Login ----------
function viewDaftarAkun() {
  $('#panelTamu').innerHTML = `<h2>Daftar akun</h2><p class="sub">Akun baru otomatis berperan <b>atlet</b>. Role lain diberikan oleh admin.</p>
    <form id="f" novalidate>
      <label>Nama lengkap<input name="nama" autocomplete="name"><em class="err" data-err="nama"></em></label>
      <label>Username<input name="username" autocomplete="username"><em class="err" data-err="username"></em><span class="help">4-30 karakter, hanya huruf dan angka</span></label>
      <label>Email<input name="email" type="email" autocomplete="email"><em class="err" data-err="email"></em></label>
      <label>Password<input name="password" type="password" autocomplete="new-password"><em class="err" data-err="password"></em><span class="help">Minimal 8 karakter</span></label>
      <label>Ulangi password<input name="ulang" type="password" autocomplete="new-password"><em class="err" data-err="ulang"></em></label>
      <p class="alert galat" id="galat" role="alert" hidden></p>
      <button class="btn" type="submit" style="width:100%;padding:.85rem">Daftar</button>
    </form><p class="alt">Sudah punya akun? <a href="#/login">Masuk</a></p>`;
  $('#f').onsubmit = async e => {
    e.preventDefault();
    const f = e.target, d = Object.fromEntries(new FormData(f));
    $('#panelTamu').querySelectorAll('[data-err]').forEach(x => x.textContent = ''); $('#galat').hidden = true;
    if (d.password !== d.ulang) { $('[data-err=ulang]').textContent = 'Password tidak sama'; return; }
    const btn = $('button[type=submit]', f); btn.disabled = true;
    try {
      await api('/auth/register', { method: 'POST', auth: false, body: { nama: d.nama, username: d.username, email: d.email, password: d.password } });
      sessionStorage.setItem('usernameBaru', d.username);
      toast('Pendaftaran berhasil, silakan login'); location.hash = '#/login';
    } catch (er) {
      Object.entries(er.errors || {}).forEach(([k, v]) => { const x = $(`[data-err=${k}]`); if (x) x.textContent = v; });
      $('#galat').textContent = er.pesan; $('#galat').hidden = false;
    } finally { btn.disabled = false; }
  };
}
function viewLogin() {
  const awal = sessionStorage.getItem('usernameBaru') || '';
  $('#panelTamu').innerHTML = `<h2>Selamat datang</h2><p class="sub">Masuk untuk mengelola data atlet.</p>
    <form id="f" novalidate>
      <label>Username<input name="username" value="${esc(awal)}" autocomplete="username" required></label>
      <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
      <p class="alert galat" id="galat" role="alert" hidden></p>
      <button class="btn" type="submit">Masuk</button>
    </form>
    <p class="alt">Belum punya akun? <a href="#/daftar">Daftar</a></p>
    <details><summary>Akun uji</summary><p class="mono">admin / Admin12345<br>pelatih / Pelatih123<br>atlet01 / Atlet12345<br>atlet02 / Atlet12345</p></details>`;
  $('#f').onsubmit = async e => {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(e.target)); $('#galat').hidden = true;
    const btn = $('button[type=submit]', e.target); btn.disabled = true;
    try {
      const j = await api('/auth/login', { method: 'POST', auth: false, body: d });
      sessionStorage.removeItem('usernameBaru');
      sesi.simpan(j.token, j.user); location.hash = '#/beranda';
    } catch (er) { $('#galat').textContent = er.pesan; $('#galat').hidden = false; }
    finally { btn.disabled = false; }
  };
}

// ---------- Beranda (sesuai role) ----------
const HAK = {
  admin: ['Mengelola semua atlet dan jadwal latihan', 'Melihat daftar pengguna dan mengubah role', 'Melihat log aktivitas API (termasuk panggilan API pihak ketiga)'],
  pelatih: ['Menambah dan mengubah data atlet', 'Membuat dan mengelola jadwal latihan yang Anda buat sendiri', 'Melihat cuaca lokasi latihan dan info klub'],
  atlet: ['Melihat daftar atlet dan info klub', 'Melihat jadwal latihan milik Anda sendiri dan cuacanya', 'Memperbarui status/catatan jadwal milik Anda'],
};
let timerToken;
async function viewBeranda() {
  const u = sesi.user, payload = decodeJwt(sesi.token);
  app.innerHTML = `<section class="panel"><h2>Selamat datang, ${esc(u.nama || u.username)} 👋</h2>
    <p>Anda masuk sebagai ${badge(u.role)}. Hak akses Anda:</p><ul class="hak">${HAK[u.role].map(h => `<li>${esc(h)}</li>`).join('')}</ul></section>
    <section class="stats" id="stat"></section>
    <section class="panel"><h3>Token JWT Anda</h3>
      <div class="help">Disimpan di sessionStorage dan dikirim sebagai <span class="mono">Authorization: Bearer …</span></div>
      <pre class="kode" id="tok"></pre>
      <button class="btn kecil lunak" id="tampil">Tampilkan token lengkap</button> <button class="btn kecil lunak" id="salin">Salin token</button>
      <h3 style="margin-top:14px">Isi token (payload)</h3><pre class="kode">${esc(JSON.stringify(payload, null, 2))}</pre>
      <div class="alert info" id="sisa"></div></section>`;
  const tok = sesi.token; let penuh = false;
  const isiTok = () => $('#tok').textContent = penuh ? tok : tok.slice(0, 40) + '…';
  isiTok();
  $('#tampil').onclick = e => { penuh = !penuh; e.target.textContent = penuh ? 'Sembunyikan token' : 'Tampilkan token lengkap'; isiTok(); };
  $('#salin').onclick = () => navigator.clipboard?.writeText(tok).then(() => toast('Token disalin'), () => toast('Gagal menyalin', true));
  clearInterval(timerToken);
  const hitung = () => {
    const s = (payload?.exp || 0) - Math.floor(Date.now() / 1000), el = $('#sisa'); if (!el) return clearInterval(timerToken);
    el.textContent = s > 0 ? `Token berlaku ${Math.floor(s / 60)} menit ${s % 60} detik lagi (exp: ${new Date(payload.exp * 1000).toLocaleString('id-ID')}).` : 'Token sudah kedaluwarsa. Silakan login lagi.';
  };
  hitung(); timerToken = setInterval(hitung, 1000);
  // Ringkasan data (sesuai hak akses role)
  const kartu = [['Atlet terdaftar', '/atlet?limit=1'], ['Jadwal latihan' + (u.role === 'admin' ? '' : ' Anda'), '/jadwal-latihan?limit=1']];
  if (u.role === 'admin') kartu.push(['Pengguna', '/users?limit=1'], ['Catatan log', '/logs?limit=1']);
  const hasil = await Promise.all(kartu.map(([, p]) => api(p).then(j => j.meta.total).catch(() => '-')));
  $('#stat').innerHTML = kartu.map(([l], i) => `<div class="stat"><span>${esc(l)}</span><b>${esc(hasil[i])}</b></div>`).join('');
}

// ---------- Atlet ----------
function viewAtlet() {
  const bisaTulis = adaRole('admin', 'pelatih');
  const medan = async (nilai = {}, id = null) => {
    let akun = [{ v: '', t: '(tidak terhubung)' }];
    if (adaRole('admin')) { try { akun = akun.concat((await api('/users?role=atlet&limit=100&sort=username')).data.map(x => ({ v: x.id, t: `${x.username} - ${x.nama}` }))); } catch { /* abaikan */ } }
    const fields = [
      { k: 'kode_atlet', label: 'Kode atlet', req: true, help: 'Nomor dada, mis. ATL-009' }, { k: 'nama', label: 'Nama', req: true },
      { k: 'cabang_olahraga', label: 'Cabang olahraga', req: true }, { k: 'tim', label: 'Tim / klub', req: true },
      { k: 'tinggi_cm', label: 'Tinggi (cm)', type: 'number', req: true, min: 100, max: 250 }, { k: 'berat_kg', label: 'Berat (kg)', type: 'number', step: '0.1', req: true, min: 30, max: 200 },
    ];
    if (adaRole('admin')) fields.push({ k: 'user_id', label: 'Akun atlet (opsional)', type: 'select', opsi: akun, lebar: true, help: 'Menghubungkan data atlet ke akun role atlet; dasar kepemilikan jadwal' });
    formModal({ judul: id ? 'Ubah atlet' : 'Tambah atlet', fields, nilai, simpan: async d => {
      if (adaRole('admin')) d.user_id = d.user_id === '' ? null : Number(d.user_id); else delete d.user_id;
      await api(id ? `/atlet/${id}` : '/atlet', { method: id ? 'PUT' : 'POST', body: d });
      toast(id ? 'Atlet diperbarui' : 'Atlet ditambahkan'); viewAtlet();
    } });
  };
  viewDaftar({
    judul: 'Daftar atlet', endpoint: '/atlet', sort: '-id', cari: 'Cari nama, kode, cabang, atau tim…', satuan: 'atlet terdaftar',
    urutOpsi: [{ v: '-id', t: 'Terbaru' }, { v: 'nama', t: 'Nama A-Z' }, { v: '-nama', t: 'Nama Z-A' }, { v: 'cabang_olahraga', t: 'Cabang olahraga' },
      { v: '-tinggi_cm', t: 'Tinggi (tertinggi)' }, { v: '-berat_kg', t: 'Berat (terberat)' }],
    tombolAtas: bisaTulis ? '<button class="btn" data-tambah>+ Tambah atlet</button>' : '',
    info: bisaTulis ? '' : 'Role atlet hanya dapat melihat data atlet.',
    kartu: (r, i) => `<article class="card"><div class="card-top"><span class="bib">${esc(r.kode_atlet)}</span><span class="avatar big">${esc(inisial(r.nama))}</span></div>
      <h3>${esc(r.nama)}</h3><p class="tim">${esc(r.tim)}</p><span class="chip">${esc(r.cabang_olahraga)}</span>${r.akun ? `<span class="akun">akun: ${esc(r.akun)}</span>` : ''}
      <dl class="ukur"><div><dt>Tinggi</dt><dd>${esc(r.tinggi_cm)} cm</dd></div><div><dt>Berat</dt><dd>${esc(r.berat_kg)} kg</dd></div></dl>
      <div class="aksi"><button class="ico" data-i="${i}" data-a="klub">${IKON.klub}Klub</button>
      ${bisaTulis ? `<button class="ico" data-i="${i}" data-a="ubah">${IKON.ubah}Ubah</button>` : ''}
      ${adaRole('admin') ? `<button class="ico del" data-i="${i}" data-a="hapus">${IKON.hapus}Hapus</button>` : ''}</div></article>`,
    async onAksi(a, r, muat) {
      if (a === 'tambah') return medan();
      if (a === 'ubah') return medan(r, r.id);
      if (a === 'hapus') {
        if (!confirm(`Hapus atlet ${r.nama}? Jadwal latihannya ikut terhapus.`)) return;
        try { await api(`/atlet/${r.id}`, { method: 'DELETE' }); toast('Atlet dihapus'); muat(); } catch (e) { toast(e.pesan, true); }
      }
      if (a === 'klub') {
        const m = modal(`<h3>Info klub: ${esc(r.tim)}</h3><div id="isi">Memuat dari TheSportsDB (via server)…</div><div class="aksi-form"><button class="btn garis" data-tutup>Tutup</button></div>`);
        $('[data-tutup]', m.el).onclick = m.tutup;
        try {
          const j = await api(`/atlet/${r.id}/klub`), k = j.data.klub;
          $('#isi', m.el).innerHTML = (k.ditemukan ? `<div class="klub">${/^https:\/\//.test(k.lencana || '') ? `<img src="${esc(k.lencana)}" alt="Lencana ${esc(k.nama)}">` : ''}
            <div><b>${esc(k.nama)}</b><br>${esc(k.olahraga || '')} · ${esc(k.liga || '-')}<br>${esc(k.negara || '-')}${k.tahun_berdiri ? ' · berdiri ' + esc(k.tahun_berdiri) : ''}<br>Stadion: ${esc(k.stadion || '-')}</div></div>
            <p>${esc(k.deskripsi || '')}</p>` : `<div class="alert warn">Tim "${esc(j.data.atlet.tim_dicari)}" tidak ditemukan di TheSportsDB (biasanya hanya klub profesional tertentu).</div>`)
            + `<div class="help">${esc(j.pesan)}${j.basi ? ' ⚠️' : ''} · Sumber: <a href="${esc(j.sumber.url)}" target="_blank" rel="noopener">${esc(j.sumber.nama)}</a></div>`;
        } catch (e) { $('#isi', m.el).innerHTML = `<div class="alert warn">${esc(e.pesan)}</div>`; }
      }
    },
  });
}

// ---------- Jadwal latihan ----------
function viewJadwal() {
  const bisaTulis = adaRole('admin', 'pelatih'), adalahAtlet = adaRole('atlet');
  const STATUS = ['terjadwal', 'selesai', 'batal'].map(s => ({ v: s, t: s }));
  const medan = async (r = null) => {
    let atlet = [];
    try { atlet = (await api('/atlet?limit=100&sort=nama')).data.map(a => ({ v: a.id, t: `${a.kode_atlet} - ${a.nama}` })); } catch { /* abaikan */ }
    formModal({ judul: r ? 'Ubah jadwal latihan' : 'Tambah jadwal latihan', nilai: r || { latitude: -6.9667, longitude: 110.4167, status: 'terjadwal' },
      fields: [
        { k: 'atlet_id', label: 'Atlet', type: 'select', opsi: atlet, req: true, lebar: true }, { k: 'judul', label: 'Judul', req: true, lebar: true },
        { k: 'tanggal', label: 'Tanggal', type: 'date', req: true }, { k: 'status', label: 'Status', type: 'select', opsi: STATUS },
        { k: 'jam_mulai', label: 'Jam mulai', type: 'time', req: true }, { k: 'jam_selesai', label: 'Jam selesai', type: 'time', req: true },
        { k: 'lokasi', label: 'Lokasi', req: true, lebar: true },
        { k: 'latitude', label: 'Latitude', type: 'number', step: 'any', req: true, help: 'Untuk prakiraan cuaca (default: Semarang)' },
        { k: 'longitude', label: 'Longitude', type: 'number', step: 'any', req: true },
        { k: 'catatan', label: 'Catatan', type: 'textarea', lebar: true }],
      simpan: async d => {
        d.atlet_id = Number(d.atlet_id);
        await api(r ? `/jadwal-latihan/${r.id}` : '/jadwal-latihan', { method: r ? 'PUT' : 'POST', body: d });
        toast(r ? 'Jadwal diperbarui' : 'Jadwal ditambahkan'); viewJadwal();
      } });
  };
  viewDaftar({
    judul: adalahAtlet ? 'Jadwal Latihan Saya' : 'Jadwal Latihan', endpoint: '/jadwal-latihan', sort: '-tanggal', cari: true,
    tombolAtas: bisaTulis ? '<button class="btn" data-tambah>+ Tambah jadwal</button>' : '',
    info: adalahAtlet ? 'Anda hanya melihat jadwal milik Anda. Jika kosong, minta admin menghubungkan akun Anda ke data atlet.' : (adaRole('pelatih') ? 'Anda melihat jadwal yang Anda buat sendiri.' : ''),
    filter: [{ k: 'status', label: 'Status', opsi: ['terjadwal', 'selesai', 'batal'] }, { k: 'tanggal', label: 'Tanggal', type: 'date' }],
    kolom: [{ k: 'tanggal', label: 'Tanggal', urut: 'tanggal' }, { label: 'Jam', fmt: r => `${esc(r.jam_mulai)}-${esc(r.jam_selesai)}` },
      { k: 'judul', label: 'Judul', urut: 'judul' }, { k: 'nama_atlet', label: 'Atlet', urut: 'nama_atlet' }, { k: 'lokasi', label: 'Lokasi', urut: 'lokasi' },
      { label: 'Status', urut: 'status', fmt: r => badge(r.status) }, { k: 'dibuat_oleh', label: 'Dibuat oleh' }],
    aksi: r => [{ k: 'cuaca', label: 'Cuaca' }, ...(adalahAtlet ? [{ k: 'status', label: 'Perbarui' }] : []),
      ...(bisaTulis ? [{ k: 'ubah', label: 'Ubah' }, { k: 'hapus', label: 'Hapus', kls: 'bahaya' }] : [])],
    async onAksi(a, r, muat) {
      if (a === 'tambah') return medan();
      if (a === 'ubah') return medan(r);
      if (a === 'status') return formModal({ judul: 'Perbarui jadwal: ' + r.judul, nilai: r,
        fields: [{ k: 'status', label: 'Status', type: 'select', opsi: STATUS, lebar: true }, { k: 'catatan', label: 'Catatan', type: 'textarea', lebar: true }],
        simpan: async d => { await api(`/jadwal-latihan/${r.id}`, { method: 'PATCH', body: d }); toast('Jadwal diperbarui'); muat(); } });
      if (a === 'hapus') {
        if (!confirm(`Hapus jadwal "${r.judul}"?`)) return;
        try { await api(`/jadwal-latihan/${r.id}`, { method: 'DELETE' }); toast('Jadwal dihapus'); muat(); } catch (e) { toast(e.pesan, true); }
      }
      if (a === 'cuaca') {
        const m = modal(`<h3>Cuaca: ${esc(r.lokasi)}</h3><div id="isi">Memuat dari Open-Meteo (via server)…</div><div class="aksi-form"><button class="btn garis" data-tutup>Tutup</button></div>`, 640);
        $('[data-tutup]', m.el).onclick = m.tutup;
        try {
          const j = await api(`/jadwal-latihan/${r.id}/cuaca`), d = j.data, p = d.prakiraan_jadwal;
          const hari = h => `<div class="${p && h.tanggal === p.tanggal ? 'pilih' : ''}"><b>${esc(h.tanggal)}</b><br>${esc(h.kondisi)}<br>${esc(h.suhu_min_c)}-${esc(h.suhu_maks_c)}°C<br>Hujan ${esc(h.peluang_hujan_persen)}%</div>`;
          $('#isi', m.el).innerHTML = (j.basi ? '<div class="alert warn">Layanan cuaca sedang gagal, menampilkan data cadangan (cache) yang mungkin sudah lama.</div>' : '')
            + (p ? `<p><b>${esc(r.tanggal)}</b>: ${esc(p.kondisi)}, ${esc(p.suhu_min_c)}-${esc(p.suhu_maks_c)}°C, peluang hujan ${esc(p.peluang_hujan_persen)}%, angin maks ${esc(p.angin_maks_kmh)} km/j</p><div class="alert info">💡 ${esc(d.saran)}</div>`
                   : `<div class="alert warn">${esc(d.keterangan)}</div>`)
            + `<b>Prakiraan 7 hari</b><div class="cuaca-hari">${d.prakiraan_7_hari.map(hari).join('')}</div>`
            + `<div class="help" style="margin-top:10px">${esc(j.pesan)} · Sumber: <a href="${esc(j.sumber.url)}" target="_blank" rel="noopener">${esc(j.sumber.nama)}</a> (${esc(j.sumber.lisensi)})</div>`;
        } catch (e) { $('#isi', m.el).innerHTML = `<div class="alert warn">${esc(e.pesan)}</div>`; }
      }
    },
  });
}

// ---------- Pengguna (admin) ----------
function viewPengguna() {
  viewDaftar({
    judul: 'Pengguna & Role', endpoint: '/users', sort: 'id', cari: true,
    filter: [{ k: 'role', label: 'Role', opsi: ['admin', 'pelatih', 'atlet'] }],
    kolom: [{ k: 'id', label: 'ID', urut: 'id' }, { k: 'nama', label: 'Nama', urut: 'nama' }, { k: 'username', label: 'Username', urut: 'username' },
      { k: 'email', label: 'Email', urut: 'email' }, { label: 'Role', urut: 'role', fmt: r => badge(r.role) }, { k: 'created_at', label: 'Terdaftar', urut: 'created_at' }],
    aksi: () => [{ k: 'role', label: 'Ubah role' }],
    onAksi(a, r, muat) {
      formModal({ judul: `Ubah role: ${r.username}`, nilai: r, tombol: 'Ubah role',
        fields: [{ k: 'role', label: 'Role', type: 'select', lebar: true, opsi: ['admin', 'pelatih', 'atlet'].map(x => ({ v: x, t: x })) }],
        simpan: async d => { await api(`/users/${r.id}/role`, { method: 'PATCH', body: { role: d.role } }); toast('Role diubah'); muat(); } });
    },
  });
}

// ---------- Log (admin) ----------
function viewLog() {
  viewDaftar({
    judul: 'Log Aktivitas API', endpoint: '/logs', sort: '-id', limit: 20, info: 'Mencakup setiap request ke API dan panggilan server ke API pihak ketiga. Password dan token tidak dicatat.',
    filter: [{ k: 'status', label: 'Status (mis. 403)', type: 'number' }, { k: 'username', label: 'Username' }, { k: 'jenis', label: 'Jenis', opsi: ['request', 'pihak_ketiga'] }],
    kolom: [{ k: 'waktu', label: 'Waktu', urut: 'waktu' }, { label: 'Jenis', fmt: r => badge(r.jenis) }, { label: 'Method', fmt: r => `<span class="pill m-${esc(String(r.method).toLowerCase())}">${esc(r.method)}</span>` },
      { label: 'Path', fmt: r => `<span class="mono">${esc(r.path)}</span>` }, { label: 'Status', urut: 'status', fmt: r => badgeStatus(r.status) },
      { k: 'username', label: 'Username', urut: 'username' }, { k: 'ip', label: 'IP' }, { k: 'durasi_ms', label: 'Durasi (ms)', urut: 'durasi_ms' }, { k: 'pesan', label: 'Pesan' }],
    onAksi() {},
  });
}

// ---------- Router & menu ----------
const MENU = [
  { h: 'beranda', t: 'Beranda', role: ['admin', 'pelatih', 'atlet'], v: viewBeranda },
  { h: 'atlet', t: 'Atlet', role: ['admin', 'pelatih', 'atlet'], v: viewAtlet },
  { h: 'jadwal', t: 'Jadwal Latihan', role: ['admin', 'pelatih', 'atlet'], v: viewJadwal },
  { h: 'pengguna', t: 'Pengguna', role: ['admin'], v: viewPengguna },
  { h: 'log', t: 'Log aktivitas', role: ['admin'], v: viewLog },
];
function render() {
  const rute = (location.hash.replace(/^#\//, '') || '').split('?')[0], u = sesi.user, tamu = ['login', 'daftar'].includes(rute);
  $('#viewTamu').hidden = !!u; $('#viewApp').hidden = !u;
  if (!u && !tamu) { location.hash = '#/login'; return; }
  if (u && (tamu || !rute)) { location.hash = '#/beranda'; return; }
  clearInterval(timerToken); app.onclick = null;
  if (!u) { return rute === 'daftar' ? viewDaftarAkun() : viewLogin(); }
  $('#meAv').textContent = inisial(u.nama || u.username);
  $('#userName').textContent = u.nama || u.username;
  const rb = $('#roleBadge'); rb.textContent = u.role; rb.className = 'badge ' + u.role;
  const boleh = MENU.filter(m => m.role.includes(u.role));
  $('#menu').innerHTML = boleh.map(m => `<a href="#/${m.h}" class="tab ${m.h === rute ? 'on' : ''}">${IKON[m.h]}${esc(m.t)}</a>`).join('')
    + `<a class="tab" href="../docs/" target="_blank" rel="noopener">${IKON.docs}Dokumentasi API</a>`;
  const m = boleh.find(x => x.h === rute);
  if (!m) { app.innerHTML = `<div class="panel"><h2>403 - Akses ditolak</h2><p>Halaman ini tidak tersedia untuk role ${esc(u.role)}.</p><a href="#/beranda">Kembali ke beranda</a></div>`; return; }
  m.v();
}
$('#btnKeluar').onclick = () => { sesi.hapus(); clearInterval(timerToken); location.hash = '#/login'; render(); };
window.addEventListener('hashchange', render);
render();

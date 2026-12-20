const API = 'api/';
const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const state = { user: null, inventory: [], available: [], cart: [] };
const fmtDate = value => new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);

async function request(path, options = {}) {
  const response = await fetch(API + path, {
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', ...(options.headers || {}) },
    ...options,
  });
  let result;
  try { result = await response.json(); } catch { throw new Error('Respons server tidak dapat dibaca.'); }
  if (!response.ok || !result.success) throw new Error(result.message || 'Permintaan gagal.');
  return result;
}

function notify(message, type = 'success') {
  const box = $('#notice');
  box.textContent = message;
  box.className = `notice ${type === 'error' ? 'error' : type === 'warning' ? 'warning' : ''}`;
  window.clearTimeout(notify.timeout);
  notify.timeout = window.setTimeout(() => box.classList.add('hidden'), 6000);
}

function showApp(user) {
  state.user = user;
  $('#staffName').textContent = user.nama || 'Petugas';
  $('#loginScreen').classList.add('hidden');
  $('#appShell').classList.remove('hidden');
  const now = new Date();
  $('#todayLabel').textContent = now.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
  loadMonitor();
  loadInventory();
}

async function loadMonitor() {
  try {
    const { data } = await request('sewa.php');
    $('#activeCount').textContent = data.length;
    const late = data.filter(row => Number(row.terlambat) === 1).length;
    $('#lateCount').textContent = late;
    $('#watchCount').textContent = data.length;
    $('#pendingBadge').textContent = data.length;
    $('#monitorEmpty').classList.toggle('hidden', data.length !== 0);
    $('#monitorRows').innerHTML = data.map(row => {
      const lateRow = Number(row.terlambat) === 1;
      const status = lateRow ? '<span class="badge late">Terlambat</span>' : `<span class="badge ${row.status === 'Dipesan' ? 'booked' : 'taken'}">${escapeHtml(row.status)}</span>`;
      const actions = row.status === 'Dipesan'
        ? `<button class="mini-button" data-status="Diambil" data-id="${row.id}">Tandai diambil</button><button class="mini-button danger" data-status="Batal" data-id="${row.id}">Batalkan</button>`
        : `<button class="mini-button" data-status="Kembali" data-id="${row.id}">Tandai kembali</button><button class="mini-button danger" data-status="Batal" data-id="${row.id}">Batalkan</button>`;
      return `<tr><td><div class="person-cell"><b>${escapeHtml(row.nama_penyewa)}</b><small>${escapeHtml(row.no_hp)}</small></div></td><td>${escapeHtml(row.items || '—')}</td><td class="date-cell">${fmtDate(row.tanggal_ambil)}<small>sampai ${fmtDate(row.tanggal_kembali)}</small></td><td class="date-cell">${fmtDate(row.tanggal_kembali)}</td><td>${status}</td><td><div class="row-actions">${actions}</div></td></tr>`;
    }).join('');
  } catch (error) { notify(error.message, 'error'); }
}

async function loadInventory() {
  try {
    const { data } = await request('alat.php');
    state.inventory = data;
    $('#inventoryGrid').innerHTML = data.map(item => `<article class="inventory-card"><div class="inventory-card-top"><span class="equipment-type">${escapeHtml(item.jenis)}</span><span class="badge returned">Tersedia</span></div><h3>${escapeHtml(item.nama_alat)}</h3><p>${escapeHtml(item.kapasitas || 'Perlengkapan camping')}</p><div class="inventory-stock"><span>Stok total</span><b>${item.stok_total} unit</b></div></article>`).join('');
  } catch (error) { notify(error.message, 'error'); }
}

function setTab(tab) {
  $$('.nav-link').forEach(button => button.classList.toggle('active', button.dataset.tab === tab));
  $$('.tab-panel').forEach(panel => panel.classList.toggle('active', panel.id === `tab-${tab}`));
  const titles = { pantauan: 'Pantauan harian', transaksi: 'Transaksi baru', alat: 'Data alat', riwayat: 'Riwayat penyewa' };
  $('#pageTitle').textContent = titles[tab];
  if (tab === 'alat') loadInventory();
}

function rentalDates() {
  return {
    pickup: $('input[name="tanggal_ambil"]', $('#rentalForm')).value,
    returned: $('input[name="tanggal_kembali"]', $('#rentalForm')).value,
  };
}

async function refreshAvailable() {
  const { pickup, returned } = rentalDates();
  if (!pickup || !returned) {
    state.available = [];
    $('#equipmentSelect').innerHTML = '<option value="">Pilih tanggal dahulu</option>';
    $('#availabilityHint').textContent = 'Pilih tanggal ambil dan kembali untuk melihat stok yang tersedia.';
    return;
  }
  if (returned < pickup) {
    state.available = [];
    $('#equipmentSelect').innerHTML = '<option value="">Rentang tanggal tidak valid</option>';
    $('#availabilityHint').textContent = 'Tanggal kembali harus sama atau setelah tanggal ambil.';
    return;
  }
  try {
    const query = new URLSearchParams({ tanggal_ambil: pickup, tanggal_kembali: returned });
    const { data } = await request(`alat.php?${query}`);
    state.available = data.filter(item => Number(item.stok_tersedia) > 0);
    $('#equipmentSelect').innerHTML = state.available.length
      ? `<option value="">Pilih alat</option>${state.available.map(item => `<option value="${item.id}">${escapeHtml(item.nama_alat)} — ${item.stok_tersedia} tersedia</option>`).join('')}`
      : '<option value="">Tidak ada stok tersedia</option>';
    $('#availabilityHint').textContent = `${state.available.length} jenis alat tersedia untuk rentang tanggal ini.`;
    renderCart();
  } catch (error) { notify(error.message, 'error'); }
}

function renderCart() {
  $('#cartEmpty').classList.toggle('hidden', state.cart.length > 0);
  $('#cartRows').innerHTML = state.cart.map((item, index) => `<tr><td><b>${escapeHtml(item.nama_alat)}</b></td><td>${item.stok_tersedia}</td><td><input class="cart-quantity" aria-label="Jumlah ${escapeHtml(item.nama_alat)}" type="number" min="1" max="${item.stok_tersedia}" value="${item.jumlah}" data-cart-quantity="${index}"></td><td><input aria-label="Alasan ${escapeHtml(item.nama_alat)}" value="${escapeHtml(item.alasan || '')}" placeholder="—" data-cart-reason="${index}"></td><td><button class="remove-button" type="button" aria-label="Hapus ${escapeHtml(item.nama_alat)}" data-remove="${index}">×</button></td></tr>`).join('');
}

async function searchHistory(phone) {
  const query = new URLSearchParams({ no_hp: phone });
  const { data } = await request(`riwayat.php?${query}`);
  const summary = data.ringkasan;
  $('#historyTotal').textContent = summary.total_transaksi;
  $('#historyLate').textContent = summary.total_terlambat;
  $('#historyCancelled').textContent = summary.total_batal;
  $('#historyRows').innerHTML = data.riwayat.map(row => `<tr><td class="date-cell">${fmtDate(row.tanggal_ambil)}<small>sampai ${fmtDate(row.tanggal_kembali)}</small></td><td>${escapeHtml(row.items || '—')}</td><td><span class="badge ${row.status === 'Batal' ? 'cancelled' : row.status === 'Kembali' ? 'returned' : row.status === 'Diambil' ? 'taken' : 'booked'}">${escapeHtml(row.status)}${Number(row.terlambat) ? ' · Terlambat' : ''}</span></td><td>${escapeHtml(row.catatan || '—')}</td></tr>`).join('');
  $('#historyEmpty').classList.toggle('hidden', data.riwayat.length !== 0);
  $('#historyResults').classList.remove('hidden');
}

$('#loginForm').addEventListener('submit', async event => {
  event.preventDefault();
  $('#loginError').textContent = '';
  const form = new FormData(event.currentTarget);
  try {
    const { data } = await request('login.php', { method: 'POST', body: JSON.stringify({ username: form.get('username'), password: form.get('password') }) });
    showApp(data);
  } catch (error) { $('#loginError').textContent = error.message; }
});

$('#logoutButton').addEventListener('click', async () => {
  try {
    await request('logout.php', { method: 'POST', body: '{}' });
    window.location.reload();
  } catch (error) { notify(error.message, 'error'); }
});

$$('.nav-link').forEach(button => button.addEventListener('click', () => setTab(button.dataset.tab)));
$$('[data-go]').forEach(button => button.addEventListener('click', () => setTab(button.dataset.go)));
$('#refreshButton').addEventListener('click', loadMonitor);
$('#monitorRows').addEventListener('click', async event => {
  const button = event.target.closest('[data-status]');
  if (!button) return;
  const status = button.dataset.status;
  if (status === 'Batal' && !window.confirm('Batalkan transaksi ini? Riwayat tetap tersimpan dan alat kembali tersedia.')) return;
  try {
    await request('sewa_status.php', { method: 'PUT', body: JSON.stringify({ id: Number(button.dataset.id), status }) });
    notify(`Status transaksi diperbarui menjadi ${status}.`);
    loadMonitor();
  } catch (error) { notify(error.message, 'error'); }
});

$('#rentalForm').addEventListener('change', event => {
  if (event.target.name === 'tanggal_ambil' || event.target.name === 'tanggal_kembali') refreshAvailable();
});
$('#addItemButton').addEventListener('click', () => {
  const id = Number($('#equipmentSelect').value);
  const item = state.available.find(entry => Number(entry.id) === id);
  const quantity = Number($('#itemQuantity').value);
  if (!item) return notify('Pilih alat yang tersedia terlebih dahulu.', 'warning');
  if (!Number.isInteger(quantity) || quantity < 1 || quantity > Number(item.stok_tersedia)) return notify('Jumlah harus positif dan tidak melebihi stok tersedia.', 'warning');
  const existing = state.cart.find(entry => Number(entry.alat_id) === id);
  if (existing) {
    if (existing.jumlah + quantity > Number(item.stok_tersedia)) return notify('Jumlah di keranjang melebihi stok tersedia.', 'warning');
    existing.jumlah += quantity;
  } else {
    state.cart.push({ alat_id: id, nama_alat: item.nama_alat, jumlah: quantity, stok_tersedia: Number(item.stok_tersedia), alasan: '' });
  }
  renderCart();
});
$('#cartRows').addEventListener('input', event => {
  const quantityIndex = event.target.dataset.cartQuantity;
  const reasonIndex = event.target.dataset.cartReason;
  if (quantityIndex !== undefined) {
    const entry = state.cart[Number(quantityIndex)];
    entry.jumlah = Math.max(1, Math.min(Number(event.target.max), Number(event.target.value) || 1));
    event.target.value = entry.jumlah;
  }
  if (reasonIndex !== undefined) state.cart[Number(reasonIndex)].alasan = event.target.value;
});
$('#cartRows').addEventListener('click', event => {
  const button = event.target.closest('[data-remove]');
  if (!button) return;
  state.cart.splice(Number(button.dataset.remove), 1);
  renderCart();
});

$('#aiButton').addEventListener('click', async event => {
  const { pickup, returned } = rentalDates();
  if (!pickup || !returned || returned < pickup) return notify('Isi rentang tanggal sewa yang valid terlebih dahulu.', 'warning');
  const button = event.currentTarget;
  button.disabled = true;
  button.textContent = 'Meminta saran…';
  try {
    const { data } = await request('ai_rekomendasi.php', { method: 'POST', body: JSON.stringify({ kebutuhan: $('#aiStory').value, tanggal_ambil: pickup, tanggal_kembali: returned }) });
    for (const recommendation of data.rekomendasi) {
      const available = state.available.find(item => Number(item.id) === Number(recommendation.alat_id));
      if (!available) continue;
      const alreadyAdded = state.cart.find(item => Number(item.alat_id) === Number(recommendation.alat_id));
      const quantity = Number(recommendation.jumlah);
      if (alreadyAdded) alreadyAdded.jumlah = Math.min(available.stok_tersedia, alreadyAdded.jumlah + quantity);
      else state.cart.push({ ...recommendation, stok_tersedia: available.stok_tersedia });
    }
    renderCart();
    notify(data.catatan || (data.rekomendasi.length ? 'Saran AI ditambahkan. Periksa dan ubah keranjang sebelum disimpan.' : 'AI tidak memberi item; silakan pilih alat manual.'), data.rekomendasi.length ? 'success' : 'warning');
  } catch (error) {
    notify(`${error.message} Anda tetap dapat memilih alat secara manual.`, 'warning');
  } finally {
    button.disabled = false;
    button.innerHTML = '✳ Minta saran';
  }
});

$('#rentalForm').addEventListener('submit', async event => {
  event.preventDefault();
  if (state.cart.length === 0) return notify('Tambahkan minimal satu alat ke transaksi.', 'warning');
  const form = new FormData(event.currentTarget);
  const body = Object.fromEntries(form.entries());
  body.items = state.cart.map(({ alat_id, jumlah }) => ({ alat_id, jumlah }));
  try {
    await request('sewa.php', { method: 'POST', body: JSON.stringify(body) });
    notify('Transaksi berhasil disimpan dan stok sudah dicadangkan.');
    event.currentTarget.reset();
    state.cart = [];
    renderCart();
    refreshAvailable();
    setTab('pantauan');
    loadMonitor();
  } catch (error) { notify(error.message, 'error'); }
});

$('#equipmentForm').addEventListener('change', event => {
  if (event.target.name === 'jenis') {
    const required = ['tenda', 'tas'].includes(event.target.value);
    $('#capacityField').classList.toggle('hidden', !required);
    $('#capacityField input').required = required;
  }
});
$('#equipmentForm').addEventListener('submit', async event => {
  event.preventDefault();
  const form = new FormData(event.currentTarget);
  const body = Object.fromEntries(form.entries());
  body.stok_total = Number(body.stok_total);
  try {
    await request('alat.php', { method: 'POST', body: JSON.stringify(body) });
    notify('Data alat berhasil ditambahkan.');
    event.currentTarget.reset();
    event.currentTarget.elements.jenis.value = 'tenda';
    event.currentTarget.elements.stok_total.value = 1;
    $('#capacityField').classList.remove('hidden');
    loadInventory();
  } catch (error) { notify(error.message, 'error'); }
});

$('#historyForm').addEventListener('submit', async event => {
  event.preventDefault();
  const phone = new FormData(event.currentTarget).get('no_hp');
  try { await searchHistory(phone); } catch (error) { notify(error.message, 'error'); }
});

$('#capacityField').classList.remove('hidden');
$('#capacityField input').required = true;
request('sewa.php').then(() => showApp({ nama: 'Petugas' })).catch(error => {
  if (!error.message.includes('login')) notify(error.message, 'error');
});

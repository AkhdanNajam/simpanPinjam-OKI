<?php
$page_title = "Ajukan Peminjaman";
$wajib_login = ['oki'];
include __DIR__ . '/../../includes/header.php';
$flash = get_flash();
$old = $_SESSION['old'] ?? []; unset($_SESSION['old']);

$pre = [
    'tgl_pinjam' => tgl_valid(get_str('dari')) ? get_str('dari') : '',
    'tgl_kembali' => tgl_valid(get_str('sampai')) ? get_str('sampai') : ''
];

$b = get_barang((int)($_GET['id'] ?? 0));
if (!$b || $b['status'] !== 'tersedia' || $b['org'] === $user['org'] || $b['org_verif'] !== 'terverifikasi') {
    set_flash('error', ($b && ($b['status'] ?? '') === 'dipinjam')
        ? 'Barang sedang dipinjam dan belum dapat diajukan hingga dikembalikan.'
        : 'Barang tidak tersedia untuk dipinjam.');
    redirect('katalog/list.php');
}

/*
- Pilihan barang = semua unit berstatus tersedia milik OKI pemilik yang sama.
- Barang yang sedang dipinjam tidak dapat diajukan sampai dikembalikan.
- Pengecekan final per rentang tanggal tetap dilakukan di kalender dan saat pengajuan dikirim.
 */
$hari_ini = hari_ini();
$opsi_barang = array_values(array_filter(
    cari_barang(['kecuali_org' => 0], true),
    fn($r) => (int)$r['org'] === (int)$b['org'] && ($r['status'] ?? '') === 'tersedia'
));

$ada_b = false;
foreach ($opsi_barang as $o) {
    if ((int)$o['id'] === (int)$b['id']) { $ada_b = true; break; }
}
if (!$ada_b) {
    set_flash('error', 'Barang "' . $b['nama'] . ' (' . $b['kode'] . ')" tidak tersedia untuk dipinjam.');
    redirect('katalog/list.php');
}
// unit dari katalog ditaruh paling atas
usort($opsi_barang, fn($x, $y) => ((int)$y['id'] === (int)$b['id']) <=> ((int)$x['id'] === (int)$b['id']));

$data_js = array_map(function ($o) {
    $foto = $o['foto_url'] ?? null;
    if (!$foto && function_exists('url_foto_barang')) {
        $foto = url_foto_barang($o['foto_raw'] ?? $o['url_foto'] ?? null);
    }
    return [
        'id' => (int)$o['id'],
        'kode' => (string)$o['kode'],
        'nama' => (string)$o['nama'],
        'maks' => (int)($o['maks'] ?? 0),   // 0 = tanpa batas
        'kondisi' => str_replace('_', ' ', (string)($o['kondisi'] ?? '')),
        'tersedia' => (int)($o['tersedia'] ?? 0),
        'foto' => (string)($foto ?: "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='125' height='125' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='1.5'%3E%3Crect x='3' y='3' width='18' height='18' rx='3'/%3E%3Ccircle cx='8.5' cy='8.5' r='1.5'/%3E%3Cpath d='M3 17l5-5 4 4 3-3 6 6'/%3E%3C/svg%3E"),
    ];
}, $opsi_barang);

// Tanggal yang sudah dipakai tiap unit sampai 6 bulan ke depan (dipakai untuk menandai kalender)
$horizon = (new DateTime($hari_ini))->modify('+6 months')->format('Y-m-d');
$pakai_js = [];
foreach ($opsi_barang as $o) {
    $peta = terpakai_per_hari((int)$o['id'], $hari_ini, $horizon);
    $pakai_js[(int)$o['id']] = array_keys(array_filter($peta));
}

// Bila tanggal prefill dari URL katalog kebetulan bentrok pada barang utama, kosongkan agar user memilih tanggal kosong di kalender
if (empty($old) && $pre['tgl_pinjam'] !== '') {
    $terpakaiUtama = array_flip($pakai_js[(int)$b['id']] ?? []);
    $akhirPre = $pre['tgl_kembali'] !== '' ? $pre['tgl_kembali'] : $pre['tgl_pinjam'];
    $bentrokPre = ($pre['tgl_pinjam'] < $hari_ini) || ($akhirPre < $pre['tgl_pinjam']);
    if (!$bentrokPre && !empty($b['maks']) && jumlah_hari($pre['tgl_pinjam'], $akhirPre) > (int)$b['maks']) {
        $bentrokPre = true;
    }
    for ($dPre = $pre['tgl_pinjam']; !$bentrokPre && $dPre <= $akhirPre; $dPre = date('Y-m-d', strtotime($dPre . ' +1 day'))) {
        if (isset($terpakaiUtama[$dPre])) {
            $bentrokPre = true;
        }
    }
    if ($bentrokPre) {
        $pre['tgl_pinjam'] = '';
        $pre['tgl_kembali'] = '';
    }
}

$awal_ids = array_values(array_map('intval', $old['barang'] ?? [(int)$b['id']]));
$tgl_pinjam = $old['tgl_pinjam'] ?? $pre['tgl_pinjam'];
$tgl_kembali = $old['tgl_kembali'] ?? $pre['tgl_kembali'];
?>
<style>
/* Pemilih tanggal berbentuk kalender (memakai tampilan tabel.kalender yang sama dengan halaman kalender) */
.kal-pilih td.bisa { cursor: pointer; }
.kal-pilih td.bisa:hover { outline: 2px solid #94a3b8; outline-offset: -2px; }
.kal-pilih td.dis { cursor: not-allowed; }
.kal-pilih td.di-luar { opacity: .45; }
.kal-pilih table.kalender td.kal-rentang { background: #dbeafe; }
.kal-pilih table.kalender td.kal-ujung { background: #1d4ed8; color: #fff; }
.kal-pilih table.kalender td.kal-ujung .tgl,
.kal-pilih table.kalender td.kal-ujung .sisa { color: #fff; }
.tgl-ringkas { display: flex; gap: 24px; flex-wrap: wrap; margin: 12px 0; }
.tgl-ringkas span { display: block; font-size: 13px; color: #64748b; }
.tgl-ringkas strong { font-size: 15px; }

/* Tanggal dipilih lewat jendela kalender */
.tgl-pilih { display: flex; flex-wrap: wrap; align-items: stretch; gap: 12px; margin: 12px 0; }
.tgl-pilih .tgl-ringkas { flex: 1 1 360px; display: flex; flex-wrap: wrap; gap: 12px; margin: 0; }
.tgl-pilih .tgl-ringkas > div { flex: 1 1 160px; background: #fff; border: 1px solid #b9c1ce; border-radius: 8px; padding: 8px 14px; }
.tgl-pilih .tgl-ringkas strong { display: block; font-size: 15px; }
.tgl-pilih .btn-pilih-tgl { flex: 0 0 auto; justify-content: center; }
.btn-pilih-tgl { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 1.1rem; }
.dlg-kal { width: min(520px, 94vw); }
.dlg-kal .dlg-list { padding: .75rem 1.1rem; }
.dlg-kal .kal-nav { margin: .5rem 0; }
.dlg-kal table.kalender td { height: 56px; padding: .15rem; }
.dlg-kal table.kalender td .sisa { font-size: .65rem; line-height: 1.2; }
.dlg-kal .dlg-foot { flex-wrap: wrap; gap: .5rem; }
.dlg-kal .dlg-foot > div { display: flex; gap: .5rem; }
.dlg-kal .dlg-foot button { min-height: 44px; }
.dlg-kal #kal-terapkan:disabled { background: #8a96ad; cursor: not-allowed; }

/* Thumbnail foto barang di form ajukan & dialog pilih barang */
.ajukan-item-flex { display: flex; align-items: center; gap: 12px; }
.ajukan-thumb {
  width: 125px;
  height: 125px;
  object-fit: cover;
  border-radius: 10px;
  border: 1px solid #e2e8f0;
  background: #f8fafc;
  flex-shrink: 0;
}
.dlg-thumb {
  width: 44px;
  height: 44px;
  object-fit: cover;
  border-radius: 8px;
  border: 1px solid #e2e8f0;
  background: #f8fafc;
  flex-shrink: 0;
}
@media (max-width: 520px) {
  .ajukan-thumb { width: 76px; height: 76px; }
  .dlg-item { grid-template-columns: 44px minmax(0, 1fr); }
  .dlg-pilih { grid-column: 1 / -1; width: 100%; justify-content: center; }
}
</style>

<section class="ajukan-page">
  <h2>Ajukan Peminjaman</h2>

  <?php if ($flash): ?>
    <p class="flash flash-<?php echo e($flash['type']); ?>"><?php echo e($flash['pesan']); ?></p>
  <?php endif; ?>

  <div class="info-pemilik">
    <strong>Pemilik: <?php echo e($b['org_nama']); ?></strong>
    <span class="catatan">Semua barang dalam satu pengajuan harus berasal dari OKI ini.</span>
  </div>

  <form method="post" action="proses_ajukan.php" id="form-ajukan">
    <?php echo csrf_field(); ?>

    <h3>Barang yang dipinjam</h3>

    <div id="item-list"></div>

    <div class="item-footer">
      <button type="button" class="btn-tambah-item" id="item-tambah">
        <i class="bi bi-plus-lg"></i> Tambah barang
      </button>
      <span class="catatan" id="item-ringkas"></span>
    </div>

    <h3>Waktu peminjaman</h3>

    <div class="tgl-pilih">
      <div class="tgl-ringkas">
        <div><span>Tanggal pinjam</span><strong id="tp-teks">-</strong></div>
        <div><span>Tanggal kembali</span><strong id="tk-teks">-</strong></div>
      </div>
      <button type="button" class="btn-pilih-tgl" id="kal-buka">
        <i class="bi bi-calendar-event"></i> <span id="kal-buka-teks">Pilih tanggal</span>
      </button>
    </div>
    <input type="hidden" name="tgl_pinjam" id="tgl_pinjam" value="">
    <input type="hidden" name="tgl_kembali" id="tgl_kembali" value="">

    <div class="rentang" id="rentang"></div>

    <h3>Penanggung jawab peminjaman</h3>

    <label for="pj_nama">Nama penanggung jawab</label>
    <input type="text" id="pj_nama" name="pj_nama" maxlength="100"
           value="<?php echo e($old['pj_nama'] ?? ($user['nama_user'] ?? '')); ?>" required>

    <label for="pj_telp">No. telepon penanggung jawab</label>
    <input type="tel" id="pj_telp" name="pj_telp" maxlength="20" placeholder="mis. 081234567890"
           value="<?php echo e($old['pj_telp'] ?? ''); ?>" required>

    <label for="keperluan">Keperluan</label>
    <input type="text" id="keperluan" name="keperluan" value="<?php echo e($old['keperluan'] ?? ''); ?>" required>

    <label for="catatan">Catatan (opsional)</label>
    <input type="text" id="catatan" name="catatan" value="<?php echo e($old['catatan'] ?? ''); ?>">

    <button type="submit">Ajukan</button>
    <span class="pesan-error" id="pesan-form" role="alert"></span>
  </form>
</section>

<!-- Jendela pilih barang milik OKI pemilik -->
<dialog id="dlg-barang" class="dlg-barang" aria-labelledby="dlg-judul">
  <div class="dlg-head">
    <strong id="dlg-judul">Barang milik <?php echo e($b['org_nama']); ?></strong>
    <button type="button" class="dlg-x" id="dlg-tutup" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
  </div>
  <div class="dlg-cari"><input type="search" id="dlg-q" placeholder="Cari nama atau kode barang"></div>
  <div class="dlg-list" id="dlg-list"></div>
  <div class="dlg-foot">
    <span class="catatan" id="dlg-hitung"></span>
    <button type="button" id="dlg-selesai">Selesai</button>
  </div>
</dialog>

<!-- Jendela kalender pilih tanggal -->
<dialog id="dlg-kal" class="dlg-barang dlg-kal" aria-labelledby="dlg-kal-judul">
  <div class="dlg-head">
    <strong id="dlg-kal-judul">Pilih tanggal peminjaman</strong>
    <button type="button" class="dlg-x" id="kal-tutup" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
  </div>
  <div class="dlg-list kal-pilih">
    <p class="catatan" id="kal-petunjuk"></p>
    <div class="kal-nav">
      <button type="button" class="btn" id="kal-prev" aria-label="Bulan sebelumnya">&larr;</button>
      <strong id="kal-judul"></strong>
      <button type="button" class="btn" id="kal-next" aria-label="Bulan berikutnya">&rarr;</button>
    </div>
    <div class="table-responsive">
      <table class="kalender">
        <thead><tr><th>Sen</th><th>Sel</th><th>Rab</th><th>Kam</th><th>Jum</th><th>Sab</th><th>Min</th></tr></thead>
        <tbody id="kal-body"></tbody>
      </table>
    </div>
    <p class="catatan">
      <span class="legend lega">Bebas</span>
      <span class="legend penuh">Dipakai</span>
      Biru = rentang dipilih. Tanggal yang sudah dipakai barang terpilih tidak bisa dipilih.
    </p>
  </div>
  <div class="dlg-foot">
    <span class="catatan" id="kal-ringkas"></span>
    <div>
      <button type="button" class="btn-outline" id="kal-batal">Batal</button>
      <button type="button" id="kal-terapkan" disabled>Terapkan</button>
    </div>
  </div>
</dialog>

<script>
(function () {
  var OPSI = <?php echo json_encode($data_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  var PAKAI = <?php echo json_encode((object)$pakai_js, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  var AWAL = <?php echo json_encode($awal_ids, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  var HARI_INI = <?php echo json_encode($hari_ini); ?>;
  var HORIZON = <?php echo json_encode($horizon); ?>;
  var BULAN = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
  var BULAN_PANJANG = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

  var $ = function (id) { return document.getElementById(id); };
  var list = $('item-list'), dlg = $('dlg-barang');
  var pilih = [];            // id unit yang dipilih, berurutan
  var start = <?php echo json_encode($tgl_pinjam); ?>;   // tanggal pinjam (YYYY-MM-DD) atau ''
  var end = <?php echo json_encode($tgl_kembali); ?>;    // tanggal kembali atau ''
  var aStart = '', aEnd = '';  // tanggal yang sudah diterapkan (start/end = pilihan sementara di jendela kalender)
  var pesanReset = '';
  var bulan = null;          // tanggal 1 bulan yang sedang ditampilkan

  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function cari(id) { return OPSI.filter(function (o) { return o.id == id; })[0]; }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function D(s) { return new Date(s + 'T00:00:00'); }
  function addDays(s, n) { var d = D(s); d.setDate(d.getDate() + n); return iso(d); }
  function hari(a, b) { return Math.round((D(b) - D(a)) / 86400000) + 1; }
  function fmt(s) { var d = D(s); return d.getDate() + ' ' + BULAN[d.getMonth()] + ' ' + d.getFullYear(); }

  function tambah(id) { if (pilih.indexOf(id) < 0 && cari(id)) pilih.push(id); }
  function hapus(id) { pilih = pilih.filter(function (x) { return x != id; }); }

  // Batas hari terpendek di antara unit yang dipilih (0 = tanpa batas)
  function batasMaks() {
    var m = 0;
    pilih.forEach(function (id) {
      var x = cari(id).maks;
      if (x > 0 && (m === 0 || x < m)) m = x;
    });
    return m;
  }

  // Himpunan tanggal yang dipakai oleh salah satu unit terpilih
  function terpakai() {
    var s = {};
    pilih.forEach(function (id) { (PAKAI[id] || []).forEach(function (t) { s[t] = true; }); });
    return s;
  }

  // Tanggal kembali paling akhir yang masih boleh dipilih bila tanggal pinjam = a
  function batasAkhir(a) {
    var m = batasMaks(), lim = HORIZON, occ = terpakai();
    if (m > 0) { var l = addDays(a, m - 1); if (l < lim) lim = l; }
    for (var d = addDays(a, 1); d <= lim; d = addDays(d, 1)) {
      if (occ[d]) return addDays(d, -1);
    }
    return lim;
  }

  // Setelah daftar barang berubah: kosongkan tanggal bila sudah tidak cocok
  function periksa() {
    var occ = terpakai(), m = batasMaks(), salah = false;
    if (start && (start < HARI_INI || occ[start])) salah = true;
    if (!salah && start && end) {
      if (end < start || (m > 0 && hari(start, end) > m)) salah = true;
      for (var d = start; !salah && d <= end; d = addDays(d, 1)) if (occ[d]) salah = true;
    }
    if (salah) {
      start = ''; end = ''; aStart = ''; aEnd = '';
      pesanReset = 'Tanggal dikosongkan karena tidak cocok dengan barang yang dipilih (bentrok jadwal atau melebihi batas hari). Pilih ulang.';
    }
  }

  function ringkasan() {
    $('tp-teks').textContent = aStart ? fmt(aStart) : '-';
    $('tk-teks').textContent = aEnd ? fmt(aEnd) : '-';
    $('tgl_pinjam').value = aStart;
    $('tgl_kembali').value = aEnd;
    $('kal-buka-teks').textContent = aStart ? 'Ubah tanggal' : 'Pilih tanggal';

    var m = batasMaks(), h = '';
    if (aStart && aEnd) {
      h = '<span>Rentang pengajuan</span><strong>' + fmt(aStart) + ' – ' + fmt(aEnd) + ' (' + hari(aStart, aEnd) + ' hari)</strong>' +
          '<div class="catatan rentang-info">Seluruh barang dicatat dipinjam selama rentang ini.</div>';
    } else if (aStart) {
      h = '<div class="catatan rentang-info">Klik "Ubah tanggal" untuk memilih tanggal kembali' +
          (m > 0 ? ' (maksimal ' + m + ' hari).' : '.') + '</div>';
    }
    if (pesanReset) h += '<div class="pesan-error rentang-info">' + esc(pesanReset) + '</div>';
    $('rentang').innerHTML = h;
  }

  // Teks petunjuk, ringkasan, dan tombol Terapkan di dalam jendela kalender
  function infoModal() {
    var m = batasMaks();
    $('kal-petunjuk').textContent = !start ? 'Klik tanggal pinjam.'
      : (!end ? 'Sekarang klik tanggal kembali' + (m > 0 ? ' (maksimal ' + m + ' hari).' : '.')
              : 'Klik tanggal lain untuk memilih ulang.');
    $('kal-ringkas').textContent = !start ? 'Belum ada tanggal dipilih'
      : (!end ? 'Pinjam ' + fmt(start) + ' – pilih tanggal kembali'
              : fmt(start) + ' – ' + fmt(end) + ' (' + hari(start, end) + ' hari)');
    $('kal-terapkan').disabled = !(start && end);
  }

  function gambarKalender() {
    var y = bulan.getFullYear(), m = bulan.getMonth();
    $('kal-judul').textContent = BULAN_PANJANG[m] + ' ' + y;

    var jml = new Date(y, m + 1, 0).getDate();
    var offset = (new Date(y, m, 1).getDay() + 6) % 7;     // Senin = 0
    var occ = terpakai(), batas = (start && !end) ? batasAkhir(start) : '';
    var h = '<tr>', sel = 0, i, d;

    for (i = 0; i < offset; i++) { h += '<td class="kosong-sel"></td>'; sel++; }
    for (d = 1; d <= jml; d++) {
      var t = y + '-' + pad(m + 1) + '-' + pad(d);
      var kelas = [], bisa = true, ket = '';

      if (t < HARI_INI) { kelas.push('lalu'); bisa = false; }
      else if (occ[t]) { kelas.push('penuh'); bisa = false; ket = 'Dipakai'; }
      else { kelas.push('lega'); }
      if (t === HARI_INI) kelas.push('hari-ini');
      if (bisa && ((batas && t > start && t > batas) || t > HORIZON)) { kelas.push('di-luar'); bisa = false; }

      if (t === start || t === end) {
        kelas.push('kal-ujung');
        if (start && end) ket = (start === end) ? 'Pinjam & kembali' : (t === start ? 'Pinjam' : 'Kembali');
        else ket = 'Pinjam';
      } else if (start && end && t > start && t < end) {
        kelas.push('kal-rentang');
      }

      kelas.push(bisa ? 'bisa' : 'dis');
      h += '<td class="' + kelas.join(' ') + '"' + (bisa ? ' data-t="' + t + '" tabindex="0"' : '') + '>' +
           '<span class="tgl">' + d + '</span><span class="sisa">' + ket + '</span></td>';
      sel++;
      if (sel % 7 === 0 && d < jml) h += '</tr><tr>';
    }
    while (sel % 7 !== 0) { h += '<td class="kosong-sel"></td>'; sel++; }
    h += '</tr>';
    $('kal-body').innerHTML = h;

    var ini = D(HARI_INI), tujuan = D(HORIZON);
    $('kal-prev').disabled = (y * 12 + m) <= (ini.getFullYear() * 12 + ini.getMonth());
    $('kal-next').disabled = (y * 12 + m) >= (tujuan.getFullYear() * 12 + tujuan.getMonth());
  }

  function gambar() {
    var h = '';
    pilih.forEach(function (id) {
      var o = cari(id);
      h += '<div class="item-card"><div class="item-card-head"><div class="ajukan-item-flex">' +
        '<img src="' + esc(o.foto || '') + '" alt="' + esc(o.nama) + '" class="ajukan-thumb">' +
        '<div><strong>' + esc(o.nama) + '</strong> <code>' + esc(o.kode) + '</code>' +
        '<div class="catatan">' + (o.kondisi ? esc(o.kondisi) + ' · ' : '') + (o.maks > 0 ? 'maks ' + o.maks + ' hari' : 'tanpa batas hari') + '</div></div></div>' +
        '<button type="button" class="btn-icon btn-hapus" data-hapus="' + id + '" aria-label="Hapus ' + esc(o.nama) + '"' + (pilih.length === 1 ? ' hidden' : '') + '><i class="bi bi-trash"></i></button></div>' +
        '<input type="hidden" name="barang[]" value="' + id + '"></div>';
    });
    list.innerHTML = h;
    $('item-ringkas').textContent = pilih.length + ' unit barang dipilih';

    periksa();
    ringkasan();
    gambarKalender();
  }

  function gambarDialog() {
    var q = $('dlg-q').value.toLowerCase(), h = '';
    OPSI.forEach(function (o) {
      if ((o.nama + ' ' + o.kode).toLowerCase().indexOf(q) < 0) return;
      var on = pilih.indexOf(o.id) >= 0;
      h += '<div class="dlg-item">' +
        '<img src="' + esc(o.foto || '') + '" alt="' + esc(o.nama) + '" class="dlg-thumb">' +
        '<div class="dlg-info"><strong>' + esc(o.nama) + '</strong> <code>' + esc(o.kode) + '</code>' +
        (o.tersedia ? '<span class="tag tag-hijau">Tersedia hari ini</span>' : '<span class="tag">Dipakai hari ini</span>') +
        (o.kondisi ? '<span class="tag">' + esc(o.kondisi) + '</span>' : '') +
        '<span class="tag">' + (o.maks > 0 ? 'maks ' + o.maks + ' hari' : 'tanpa batas') + '</span></div>' +
        '<button type="button" class="dlg-pilih' + (on ? ' ok' : '') + '" data-pilih="' + o.id + '">' +
        (on ? '<i class="bi bi-check-lg"></i> Ditambahkan' : '<i class="bi bi-plus-lg"></i> Tambah') + '</button></div>';
    });
    $('dlg-list').innerHTML = h || '<p class="catatan">' + (OPSI.length < 2 && !q
      ? 'Tidak ada barang lain milik OKI ini yang tersedia untuk dipinjam.'
      : 'Barang tidak ditemukan.') + '</p>';
    $('dlg-hitung').textContent = pilih.length + ' barang dipilih';
  }

  function pilihTanggal(t) {
    pesanReset = '';
    if (!start || (start && end)) { start = t; end = ''; }   // mulai pilihan baru
    else if (t < start) { start = t; }                        // klik lebih awal: geser tanggal pinjam
    else { end = t; }                                         // tanggal kembali (boleh hari yang sama)
    infoModal();
    gambarKalender();
  }

  $('item-tambah').onclick = function () { $('dlg-q').value = ''; gambarDialog(); dlg.showModal(); };
  $('dlg-tutup').onclick = $('dlg-selesai').onclick = function () { dlg.close(); gambar(); };
  dlg.addEventListener('close', gambar);
  $('dlg-q').oninput = gambarDialog;
  $('dlg-list').onclick = function (e) {
    var b = e.target.closest('[data-pilih]'); if (!b) return;
    var id = parseInt(b.dataset.pilih, 10);
    if (pilih.indexOf(id) >= 0) { if (pilih.length > 1) hapus(id); } else tambah(id);
    gambarDialog();
  };
  list.onclick = function (e) {
    var b = e.target.closest('[data-hapus]');
    if (b && pilih.length > 1) { hapus(b.dataset.hapus); gambar(); }
  };

  $('kal-body').addEventListener('click', function (e) {
    var td = e.target.closest('td[data-t]');
    if (td) pilihTanggal(td.dataset.t);
  });
  $('kal-body').addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    var td = e.target.closest('td[data-t]');
    if (td) { e.preventDefault(); pilihTanggal(td.dataset.t); }
  });
  var dlgKal = $('dlg-kal');
  $('kal-buka').onclick = function () {
    start = aStart; end = aEnd;                               // mulai dari tanggal yang sudah diterapkan
    bulan = D(((start && start >= HARI_INI) ? start : HARI_INI).slice(0, 7) + '-01');
    gambarKalender(); infoModal();
    dlgKal.showModal();
  };
  $('kal-tutup').onclick = $('kal-batal').onclick = function () { dlgKal.close(); };
  $('kal-terapkan').onclick = function () {
    if (!(start && end)) return;
    aStart = start; aEnd = end; pesanReset = '';
    dlgKal.close();
    ringkasan();
  };
  dlgKal.addEventListener('close', function () { start = aStart; end = aEnd; });   // batal = buang pilihan sementara
  $('kal-prev').onclick = function () { bulan = new Date(bulan.getFullYear(), bulan.getMonth() - 1, 1); gambarKalender(); };
  $('kal-next').onclick = function () { bulan = new Date(bulan.getFullYear(), bulan.getMonth() + 1, 1); gambarKalender(); };

  $('form-ajukan').addEventListener('submit', function (e) {
    var galat = '';
    if (!pilih.length) galat = 'Pilih minimal satu barang.';
    else if (!aStart || !aEnd) galat = 'Pilih tanggal pinjam dan tanggal kembali lewat tombol "Pilih tanggal".';
    $('pesan-form').textContent = galat;
    if (galat) e.preventDefault();
  });

  AWAL.forEach(tambah);
  if (end && !start) end = '';
  aStart = start; aEnd = end;
  bulan = D(((start && start >= HARI_INI) ? start : HARI_INI).slice(0, 7) + '-01');
  gambar();
})();
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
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
if (!$b || !in_array($b['status'], ['tersedia', 'dipinjam'], true) || $b['org'] === $user['org'] || $b['org_verif'] !== 'terverifikasi') {
    set_flash('error', 'Barang tidak tersedia untuk dipinjam.');
    redirect('katalog/list.php');
}

/*
 * Pilihan barang = unit milik OKI pemilik yang sama dan MASIH TERSEDIA HARI INI.
 * Unit yang sedang dipinjam, sudah disetujui untuk hari ini, atau terlambat (belum dikembalikan)
 * otomatis tidak muncul. Pengecekan final per rentang tanggal tetap dilakukan saat pengajuan dikirim.
 */
$hari_ini = hari_ini();
$opsi_barang = barang_aktif_org((int)$b['org'], $hari_ini);

// unit dari katalog harus ikut tersedia hari ini
$ada_b = false;
foreach ($opsi_barang as $o) {
    if ((int)$o['id'] === (int)$b['id']) { $ada_b = true; break; }
}
if (!$ada_b) {
    set_flash('error', 'Barang "' . $b['nama'] . ' (' . $b['kode'] . ')" sedang dipinjam atau belum dikembalikan, sehingga belum bisa diajukan.');
    redirect('katalog/list.php');
}
// unit dari katalog ditaruh paling atas
usort($opsi_barang, fn($x, $y) => ((int)$y['id'] === (int)$b['id']) <=> ((int)$x['id'] === (int)$b['id']));

$data_js = array_map(function ($o) {
    return [
        'id' => (int)$o['id'],
        'kode' => (string)$o['kode'],
        'nama' => (string)$o['nama'],
        'maks' => (int)($o['maks'] ?? 0),   // 0 = tanpa batas
        'kondisi' => str_replace('_', ' ', (string)($o['kondisi'] ?? '')),
    ];
}, $opsi_barang);

$awal_ids = array_values(array_map('intval', $old['barang'] ?? [(int)$b['id']]));
$tgl_pinjam = $old['tgl_pinjam'] ?? $pre['tgl_pinjam'];
$tgl_kembali = $old['tgl_kembali'] ?? $pre['tgl_kembali'];
?>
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

    <label for="tgl_pinjam">Tanggal pinjam</label>
    <input type="date" id="tgl_pinjam" name="tgl_pinjam" min="<?php echo e($hari_ini); ?>" value="<?php echo e($tgl_pinjam); ?>" required>

    <label for="tgl_kembali">Tanggal kembali</label>
    <input type="date" id="tgl_kembali" name="tgl_kembali" min="<?php echo e($hari_ini); ?>" value="<?php echo e($tgl_kembali); ?>" required>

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

<script>
(function () {
  var OPSI = <?php echo json_encode($data_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  var AWAL = <?php echo json_encode($awal_ids, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  var BULAN = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
  var HARI_INI = '<?php echo e($hari_ini); ?>';

  var $ = function (id) { return document.getElementById(id); };
  var list = $('item-list'), dlg = $('dlg-barang');
  var pilih = [];      // id unit yang dipilih, berurutan
  var salah = false;   // true bila tanggal belum valid

  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function cari(id) { return OPSI.filter(function (o) { return o.id == id; })[0]; }
  function D(s) { return new Date(s + 'T00:00:00'); }
  function fmt(s) { var d = D(s); return d.getDate() + ' ' + BULAN[d.getMonth()] + ' ' + d.getFullYear(); }
  function hari(a, b) { return Math.round((D(b) - D(a)) / 86400000) + 1; }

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

  function cekTanggal() {
    var a = $('tgl_pinjam').value, b = $('tgl_kembali').value;
    if (!a || !b) return { ok: false, t: 'Isi tanggal pinjam dan tanggal kembali.' };
    if (a < HARI_INI) return { ok: false, t: 'Tanggal pinjam sudah lewat.' };
    var n = hari(a, b);
    if (n < 1) return { ok: false, t: 'Tanggal kembali sebelum tanggal pinjam.' };
    var m = batasMaks();
    if (m > 0 && n > m) return { ok: false, n: n, t: 'Rentang ' + n + ' hari melebihi batas ' + m + ' hari milik barang dengan batas terpendek. Persempit tanggalnya.' };
    return { ok: true, n: n };
  }

  function gambar() {
    var h = '';
    pilih.forEach(function (id) {
      var o = cari(id);
      h += '<div class="item-card"><div class="item-card-head"><div>' +
        '<strong>' + esc(o.nama) + '</strong> <code>' + esc(o.kode) + '</code>' +
        '<span class="catatan">' + (o.kondisi ? esc(o.kondisi) + ' · ' : '') + (o.maks > 0 ? 'maks ' + o.maks + ' hari' : 'tanpa batas hari') + '</span></div>' +
        '<button type="button" class="btn-icon btn-hapus" data-hapus="' + id + '" aria-label="Hapus ' + esc(o.nama) + '"' + (pilih.length === 1 ? ' hidden' : '') + '><i class="bi bi-trash"></i></button></div>' +
        '<input type="hidden" name="barang[]" value="' + id + '"></div>';
    });
    list.innerHTML = h;
    $('item-ringkas').textContent = pilih.length + ' unit barang dipilih';

    var s = cekTanggal();
    salah = !s.ok;
    var a = $('tgl_pinjam').value, b = $('tgl_kembali').value;
    $('rentang').innerHTML = (a && b && s.n)
      ? '<span>Rentang pengajuan</span><strong>' + fmt(a) + ' – ' + fmt(b) + ' (' + s.n + ' hari)</strong>' +
        (s.ok ? '<div class="catatan rentang-info">Seluruh barang dicatat dipinjam selama rentang ini.</div>'
              : '<div class="pesan-error rentang-info">' + esc(s.t) + '</div>')
      : '';
  }

  function gambarDialog() {
    var q = $('dlg-q').value.toLowerCase(), h = '';
    OPSI.forEach(function (o) {
      if ((o.nama + ' ' + o.kode).toLowerCase().indexOf(q) < 0) return;
      var on = pilih.indexOf(o.id) >= 0;
      h += '<div class="dlg-item"><div class="dlg-ikon"><i class="bi bi-box-seam"></i></div>' +
        '<div class="dlg-info"><strong>' + esc(o.nama) + '</strong> <code>' + esc(o.kode) + '</code>' +
        '<span class="tag tag-hijau">Tersedia</span>' +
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
  $('tgl_pinjam').addEventListener('change', function () {
    // tanggal kembali ikut menyesuaikan bila lebih awal dari tanggal pinjam
    var k = $('tgl_kembali');
    if (this.value) { k.min = this.value; if (!k.value || k.value < this.value) k.value = this.value; }
    gambar();
  });
  $('tgl_kembali').addEventListener('change', gambar);
  $('form-ajukan').addEventListener('submit', function (e) {
    var s = cekTanggal();
    $('pesan-form').textContent = !pilih.length ? 'Pilih minimal satu barang.' : (s.ok ? '' : s.t);
    if (!pilih.length || !s.ok) e.preventDefault();
  });

  AWAL.forEach(tambah);
  gambar();
})();
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
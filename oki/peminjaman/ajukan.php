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
if (!$b || $b['status'] !== 'aktif' || $b['org'] === $user['org'] || $b['org_verif'] !== 'terverifikasi') {
    set_flash('error', 'Barang tidak tersedia untuk dipinjam.');
    redirect('katalog/list.php');
}

/*
 * Pilihan barang = barang aktif milik OKI pemilik yang sama dan MASIH TERSEDIA HARI INI.
 * Barang yang sedang dipinjam OKI lain, sudah disetujui untuk hari ini, atau terlambat
 * (belum dikembalikan) otomatis tidak muncul karena stok dihitung dengan HITUNG_STOK.
 * Pengecekan final per rentang tanggal tetap dilakukan buat_peminjaman().
 */
$hari_ini = date('Y-m-d');
$opsi_barang = barang_aktif_org((int)$b['org'], $hari_ini);

// barang dari katalog harus ikut tersedia hari ini, dan ditaruh paling atas
$ada_b = false;
foreach ($opsi_barang as $i => $o) {
    if ((int)$o['id'] === (int)$b['id']) { $ada_b = true; unset($opsi_barang[$i]); array_unshift($opsi_barang, $o); break; }
}
if (!$ada_b) {
    set_flash('error', 'Barang "' . $b['nama'] . '" sedang dipinjam atau belum dikembalikan, sehingga belum bisa diajukan.');
    redirect('katalog/list.php');
}
$opsi_barang = array_values($opsi_barang);

$data_js = array_map(function ($o) {
    return [
        'id' => (int)$o['id'],
        'nama' => (string)$o['nama'],
        'total' => (int)$o['tersedia'],   // batas jumlah yang bisa diajukan (tersedia hari ini)
        'stok' => (int)$o['total'],       // stok keseluruhan
        'maks' => (int)$o['maks'],
        'kondisi' => (string)($o['kondisi'] ?? ''),
    ];
}, $opsi_barang);

/* Baris awal: dari data lama (jika validasi gagal) atau barang dari katalog */
$awal = $old['items'] ?? [[
    'barang' => (int)$b['id'],
    'jumlah' => 1,
    'tgl_pinjam' => $pre['tgl_pinjam'],
    'tgl_kembali' => $pre['tgl_kembali'],
]];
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

    <div class="rentang" id="rentang"></div>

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
  <div class="dlg-cari"><input type="search" id="dlg-q" placeholder="Cari barang"></div>
  <div class="dlg-list" id="dlg-list"></div>
  <div class="dlg-foot">
    <span class="catatan" id="dlg-hitung"></span>
    <button type="button" id="dlg-selesai">Selesai</button>
  </div>
</dialog>

<script>
(function () {
  var OPSI = <?php echo json_encode($data_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  var AWAL = <?php echo json_encode($awal, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  var BULAN = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
  var HARI_INI = '<?php echo date('Y-m-d'); ?>';

  var $ = function (id) { return document.getElementById(id); };
  var list = $('item-list'), dlg = $('dlg-barang');
  var pilih = {};      // id barang -> {q, a, b}
  var urutan = [];     // urutan barang dipilih
  var rSalah = 0;      // batas hari terpendek bila rentang melebihinya

  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function cari(id) { return OPSI.filter(function (o) { return o.id == id; })[0]; }
  function D(s) { return new Date(s + 'T00:00:00'); }
  function fmt(s) { var d = D(s); return d.getDate() + ' ' + BULAN[d.getMonth()] + ' ' + d.getFullYear(); }
  function hari(a, b) { return Math.round((D(b) - D(a)) / 86400000) + 1; }

  function cek(o, p) {
    if (!p.a || !p.b) return { ok: false, t: 'Isi tanggal pinjam dan kembali' };
    if (p.a < HARI_INI) return { ok: false, t: 'Tanggal pinjam sudah lewat' };
    var n = hari(p.a, p.b);
    if (n < 1) return { ok: false, t: 'Tanggal kembali sebelum tanggal pinjam' };
    if (n > o.maks) return { ok: false, t: 'Melebihi batas ' + o.maks + ' hari untuk ' + o.nama, n: n };
    return { ok: true, n: n };
  }

  function tambah(id, q, a, b) {
    if (pilih[id]) return;
    var acuan = urutan.length ? pilih[urutan[0]] : { a: '', b: '' };   // barang baru meniru tanggal barang pertama
    pilih[id] = { q: q || 1, a: a || acuan.a, b: b || acuan.b };
    urutan.push(id);
  }
  function hapus(id) {
    delete pilih[id];
    urutan = urutan.filter(function (x) { return x != id; });
  }

  function gambar() {
    var h = '', n = 0, t = 0, mn = '', mx = '';
    urutan.forEach(function (id, i) {
      var o = cari(id), p = pilih[id], s = cek(o, p);
      n++; t += p.q;
      if (p.a && (!mn || p.a < mn)) mn = p.a;
      if (p.b && (!mx || p.b > mx)) mx = p.b;
      var nm = 'items[' + i + ']';
      h += '<div class="item-card' + (s.ok ? '' : ' salah') + '">' +
        '<div class="item-card-head"><div><strong>' + esc(o.nama) + '</strong>' +
        '<span class="catatan">Tersedia ' + o.total + ' dari ' + o.stok + (o.kondisi ? ' · ' + esc(o.kondisi) : '') + ' · maks ' + o.maks + ' hari</span></div>' +
        '<button type="button" class="btn-icon btn-hapus" data-hapus="' + id + '" aria-label="Hapus ' + esc(o.nama) + '"' + (urutan.length === 1 ? ' hidden' : '') + '><i class="bi bi-trash"></i></button></div>' +
        '<input type="hidden" name="' + nm + '[barang]" value="' + id + '">' +
        '<div class="item-card-grid">' +
        '<div><label>Jumlah</label><input type="number" name="' + nm + '[jumlah]" min="1" max="' + o.total + '" value="' + p.q + '" data-id="' + id + '" data-f="q" required></div>' +
        '<div><label>Tanggal pinjam</label><input type="date" name="' + nm + '[tgl_pinjam]" min="' + HARI_INI + '" value="' + p.a + '" data-id="' + id + '" data-f="a" required></div>' +
        '<div><label>Tanggal kembali</label><input type="date" name="' + nm + '[tgl_kembali]" value="' + p.b + '" data-id="' + id + '" data-f="b" required></div>' +
        '<span class="durasi' + (s.ok ? '' : ' salah') + '">' + (s.n ? s.n + ' hari' : '-') + '</span></div>' +
        (s.ok ? '' : '<div class="pesan-error">' + esc(s.t) + '</div>') + '</div>';
    });
    list.innerHTML = h;
    $('item-ringkas').textContent = n + ' jenis barang, total ' + t + ' unit';
    var mm = Infinity;
    urutan.forEach(function (id) { mm = Math.min(mm, cari(id).maks); });
    rSalah = (mn && mx && isFinite(mm) && hari(mn, mx) > mm) ? mm : 0;
    $('rentang').innerHTML = (n && mn && mx)
      ? '<span>Rentang pengajuan</span><strong>' + fmt(mn) + ' – ' + fmt(mx) + ' (' + hari(mn, mx) + ' hari)</strong>' +
        (rSalah
          ? '<div class="pesan-error rentang-info">Rentang melebihi batas ' + rSalah + ' hari milik barang dengan batas terpendek. Persempit tanggalnya.</div>'
          : '<div class="catatan rentang-info">Seluruh barang dicatat dipinjam selama rentang ini.</div>')
      : '';
  }

  function gambarDialog() {
    var q = $('dlg-q').value.toLowerCase(), h = '';
    OPSI.forEach(function (o) {
      if (o.nama.toLowerCase().indexOf(q) < 0) return;
      var on = !!pilih[o.id];
      h += '<div class="dlg-item"><div class="dlg-ikon"><i class="bi bi-box-seam"></i></div>' +
        '<div class="dlg-info"><strong>' + esc(o.nama) + '</strong>' +
        '<span class="tag tag-hijau">Tersedia ' + o.total + ' dari ' + o.stok + '</span>' +
        (o.kondisi ? '<span class="tag">' + esc(o.kondisi) + '</span>' : '') +
        '<span class="tag">maks ' + o.maks + ' hari</span></div>' +
        '<button type="button" class="dlg-pilih' + (on ? ' ok' : '') + '" data-pilih="' + o.id + '">' +
        (on ? '<i class="bi bi-check-lg"></i> Ditambahkan' : '<i class="bi bi-plus-lg"></i> Tambah') + '</button></div>';
    });
    $('dlg-list').innerHTML = h || '<p class="catatan">' + (OPSI.length < 2 && !q
      ? 'Tidak ada barang lain milik OKI ini yang tersedia untuk dipinjam.'
      : 'Barang tidak ditemukan.') + '</p>';
    $('dlg-hitung').textContent = urutan.length + ' barang dipilih';
  }

  $('item-tambah').onclick = function () { $('dlg-q').value = ''; gambarDialog(); dlg.showModal(); };
  $('dlg-tutup').onclick = $('dlg-selesai').onclick = function () { dlg.close(); gambar(); };
  dlg.addEventListener('close', gambar);
  $('dlg-q').oninput = gambarDialog;
  $('dlg-list').onclick = function (e) {
    var b = e.target.closest('[data-pilih]'); if (!b) return;
    var id = b.dataset.pilih;
    if (pilih[id]) { if (urutan.length > 1) hapus(id); } else tambah(id);
    gambarDialog();
  };
  list.onclick = function (e) {
    var b = e.target.closest('[data-hapus]');
    if (b && urutan.length > 1) { hapus(b.dataset.hapus); gambar(); }
  };
  list.onchange = function (e) {
    var t = e.target, id = t.dataset.id, f = t.dataset.f; if (!id) return;
    if (f === 'q') { var o = cari(id); pilih[id].q = Math.max(1, Math.min(o.total, parseInt(t.value) || 1)); }
    else pilih[id][f] = t.value;
    gambar();
  };
  $('form-ajukan').addEventListener('submit', function (e) {
    var salah = rSalah > 0 || urutan.some(function (id) { return !cek(cari(id), pilih[id]).ok; });
    $('pesan-form').textContent = salah ? 'Perbaiki tanggal yang ditandai merah.' : '';
    if (salah) e.preventDefault();
  });

  AWAL.forEach(function (r) {
    if (cari(r.barang)) tambah(r.barang, parseInt(r.jumlah) || 1, r.tgl_pinjam, r.tgl_kembali);
  });
  gambar();
})();
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
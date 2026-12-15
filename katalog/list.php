<?php
$page_title = "Katalog Barang";
// $wajib_login sengaja TIDAK didefinisikan: katalog bersifat publik, tamu boleh melihatnya.
include __DIR__ . '/../includes/header.php';
$flash = get_flash();
$admin = $user && $user['role'] === 'admin';
$oki = $user && $user['role'] === 'oki';

// Filter pencarian (GET): nama/kode/deskripsi, kategori, jenis OKI pemilik, rentang tanggal, hanya yang tersedia.
$hari = hari_ini();
$dari = get_str('dari');
$sampai = get_str('sampai');
if (!tgl_valid($dari)) $dari = $hari;
if (!tgl_valid($sampai) || $sampai < $dari) $sampai = $dari;
$jenis = get_str('jenis');
if (!in_array($jenis, $JENIS_OKI, true)) $jenis = '';
$f = ['q' => get_str('q'), 'kategori' => (int)get_str('kategori'), 'jenis' => $jenis,
      'dari' => $dari, 'sampai' => $sampai, 'ada' => get_str('ada') === '1'];
// Katalog hanya menampilkan barang OKI lain; barang milik sendiri ada di menu Barang Saya.
if ($oki) $f['kecuali_org'] = (int)$user['org'];
$katalog = cari_barang($f, !$admin);
$pgKatalog = paginate_array($katalog, 10);
$rentang = $dari === $sampai ? tgl_id($dari) : tgl_id($dari) . ' – ' . tgl_id($sampai);
$colspanKosong = $admin ? 8 : 7;
?>
<section>
 <div class="judul-bar">
  <h2>Katalog Barang</h2>
 </div>

 <?php if ($flash): ?>
 <p class="flash flash-<?php echo e($flash['type']); ?>"><?php echo e($flash['pesan']); ?></p>
 <?php endif; ?>

 <form method="get" action="list.php" class="filter-bar filter-katalog">
  <div><label for="q">Nama / kode / deskripsi</label>
  <input type="text" id="q" name="q" value="<?php echo e($f['q']); ?>" placeholder="mis. proyektor atau HMTI-PRY-001"></div>

  <div><label for="kategori">Kategori</label>
  <select id="kategori" name="kategori">
   <option value="0">Semua</option>
   <?php foreach (daftar_kategori() as $k): ?>
   <option value="<?php echo (int)$k['id']; ?>" <?php echo $f['kategori'] === (int)$k['id'] ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
   <?php endforeach; ?>
  </select></div>

  <div><label for="jenis">Jenis OKI pemilik</label>
  <select id="jenis" name="jenis">
   <option value="">Semua</option>
   <?php foreach ($JENIS_OKI as $j): ?>
   <option value="<?php echo e($j); ?>" <?php echo $jenis === $j ? 'selected' : ''; ?>><?php echo e($j); ?></option>
   <?php endforeach; ?>
  </select></div>

  <div><label for="dari">Cek ketersediaan dari</label>
  <input type="date" id="dari" name="dari" value="<?php echo e($dari); ?>"></div>

  <div><label for="sampai">sampai</label>
  <input type="date" id="sampai" name="sampai" value="<?php echo e($sampai); ?>"></div>

    <div class="filter-aksi">
    <button type="submit" class="btn-icon btn-cari" title="Cari" aria-label="Cari"><i class="bi bi-search"></i></button>
    <a href="list.php" class="btn-icon btn-reset" title="Reset" aria-label="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
  </div>

  <div class="filter-cek"><label><input type="checkbox" name="ada" value="1" <?php echo $f['ada'] ? 'checked' : ''; ?>> Hanya yang tersedia</label></div>
 </form>

 <p class="catatan">Total <?php echo $pgKatalog['total']; ?> unit barang. Ketersediaan dihitung untuk <?php echo e($rentang); ?>.<?php if ($oki): ?> Barang milik OKI Anda tidak ditampilkan di sini, lihat di menu <a href="<?php echo $base; ?>oki/barang/saya.php">Barang Saya</a>.<?php endif; ?><?php if (!$user): ?> <a href="../login.php">Login</a> untuk mengajukan peminjaman.<?php endif; ?></p>

 <div class="table-responsive">
 <table class="tabel-katalog">
   <colgroup>
   <col style="width:<?php echo $admin ? 15 : 16; ?>%">
   <col style="width:<?php echo $admin ? 24 : 28; ?>%">
   <col style="width:<?php echo $admin ? 15 : 17; ?>%">
   <col style="width:<?php echo $admin ? 12 : 13; ?>%">
   <col style="width:<?php echo $admin ? 7 : 8; ?>%">
   <col style="width:<?php echo $admin ? 10 : 11; ?>%">
   <?php if ($admin): ?><col style="width:10%"><?php endif; ?>
   <col style="width:7%">
  </colgroup>
  <thead>
   <tr>
    <th>Kode</th>
    <th>Nama Barang</th>
    <th>Pemilik</th>
    <th class="tengah">Ketersediaan</th>
    <th class="tengah">Maks. hari</th>
    <th>Kondisi</th>
    <?php if ($admin): ?><th>Status</th><?php endif; ?>
    <th class="tengah">Aksi</th>
   </tr>
  </thead>
  <tbody>
  <?php if (empty($pgKatalog['rows'])): ?>
   <tr class="baris-kosong"><td colspan="<?php echo $colspanKosong; ?>">Tidak ada barang yang cocok.</td></tr>
  <?php else: foreach ($pgKatalog['rows'] as $b): ?>
   <?php
    // Setiap baris = satu unit fisik. 'tersedia' (0/1) sudah memperhitungkan status unit dan jadwal pada rentang tanggal.
    $aktif = $b['status'] !== 'nonaktif';
    $bisa = (int)$b['tersedia'] === 1;
    $bisaBooking = in_array($b['status'], ['tersedia', 'dipinjam'], true);
    $lbl = $aktif ? 'Nonaktifkan' : 'Aktifkan';
    // Unit bebas pada rentang tanggal -> tersedia; bentrok pada hari ini & sedang dibawa -> dipinjam; bentrok jadwal lain -> terjadwal.
    $ket = $bisa ? 'tersedia' : ($b['status'] === 'dipinjam' && $dari <= $hari ? 'dipinjam' : ($bisaBooking ? 'terjadwal' : $b['status']));
   ?>
   <tr>
    <td data-label="Kode"><span class="nilai-katalog"><code><?php echo e($b['kode']); ?></code></span></td>
    <td data-label="Nama Barang">
     <span class="nilai-katalog">
     <?php echo e($b['nama']); ?>
     <?php if (!empty($b['deskripsi'])): ?><small class="catatan"><?php echo e($b['deskripsi']); ?></small><?php endif; ?>
     <!-- <?php if (!empty($b['lokasi'])): ?><small class="catatan">Lokasi: <?php echo e($b['lokasi']); ?></small><?php endif; ?> -->
     </span>
    </td>
    <td data-label="Pemilik"><span class="nilai-katalog"><?php echo e($b['org_nama']); ?></span></td>
    <td data-label="Ketersediaan" class="tengah"><span class="nilai-katalog"><?php echo badge($ket); ?></span></td>
    <td data-label="Maks. hari" class="tengah"><span class="nilai-katalog"><?php echo !empty($b['maks']) ? (int)$b['maks'] : '–'; ?></span></td>
    <td data-label="Kondisi"><span class="nilai-katalog"><?php echo e(ucfirst(str_replace('_', ' ', $b['kondisi']))); ?></span></td>
    <?php if ($admin): ?><td data-label="Status"><span class="nilai-katalog"><?php echo badge($b['status']); ?></span></td><?php endif; ?>
    <td data-label="Aksi" class="kolom-aksi tengah">
     <div class="nilai-katalog">
     <div class="menu-titik">
      <button type="button" class="btn-titik" title="Aksi" aria-label="Aksi untuk <?php echo e($b['nama']); ?>" aria-haspopup="true" aria-expanded="false"><i class="bi bi-three-dots-vertical"></i></button>

      <div class="menu-titik-list" role="menu" hidden>
       <a role="menuitem" href="detail.php?id=<?php echo (int)$b['id']; ?>"><i class="bi bi-info-circle"></i> Detail</a>
       <a role="menuitem" href="kalender.php?id=<?php echo (int)$b['id']; ?>"><i class="bi bi-calendar-event"></i> Kalender</a>

       <?php if ($oki && $user['org'] !== $b['org'] && $bisaBooking): ?>
        <?php $qsPinjam = $bisa ? '&amp;dari=' . e($dari) . '&amp;sampai=' . e($sampai) : ''; ?>
        <a role="menuitem" href="../oki/peminjaman/ajukan.php?id=<?php echo (int)$b['id']; ?><?php echo $qsPinjam; ?>"><i class="bi bi-box-arrow-in-right"></i> <?php echo $bisa ? 'Ajukan pinjam' : 'Pilih jadwal lain'; ?></a>
       <?php elseif (!$user && $bisaBooking): ?>
        <a role="menuitem" href="../login.php"><i class="bi bi-box-arrow-in-right"></i> Login untuk meminjam</a>
       <?php elseif ($admin): ?>
        <form method="post" action="<?php echo $base; ?>admin/barang/proses_aksi.php" class="inline" data-konfirmasi="<?php echo $lbl; ?> barang ini?"><?php echo csrf_field(); ?>
         <input type="hidden" name="aksi" value="toggle"><input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
         <button type="submit" role="menuitem">
          <i class="bi <?php echo $aktif ? 'bi-slash-circle' : 'bi-check-circle'; ?>"></i> <?php echo $lbl; ?>
         </button>
        </form>
       <?php endif; ?>
      </div>
     </div>
     </div>
    </td>
   </tr>
  <?php endforeach; endif; ?>
  </tbody>
 </table>
 </div>
 <?php echo render_pagination($pgKatalog, 'unit barang'); ?>
</section>
<style>
/* Menu aksi titik tiga (dropdown posisi fixed agar tidak terpotong oleh .table-responsive) */
.menu-titik { display: inline-block; }
.menu-titik .btn-titik {
    cursor: pointer; background: transparent; border: 0; box-shadow: none;
    color: #475569; padding: 6px 8px; border-radius: 6px; font-size: 18px; line-height: 1;
}
.menu-titik .btn-titik:hover,
.menu-titik .btn-titik[aria-expanded="true"] { background: #f1f5f9; color: #1e293b; }
.menu-titik-list {
 position: fixed; z-index: 1000; min-width: 190px; padding: 4px;
 background: #fff; border: 1px solid #e2e8f0; border-radius: 8px;
 box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
}
.menu-titik-list[hidden] { display: none; }
.menu-titik-list form { margin: 0; }
.menu-titik-list a,
.menu-titik-list button {
 display: flex; align-items: center; gap: 8px; width: 100%; box-sizing: border-box;
 padding: 8px 12px; background: none; border: 0; border-radius: 6px;
 color: #1e293b; font: inherit; text-align: left; text-decoration: none; cursor: pointer;
}
.menu-titik-list a:hover,
.menu-titik-list button:hover { background: #f1f5f9; }
.tabel-katalog td code { white-space: nowrap; }

/* Filter-bar katalog: semua kotak seragam ukuran & tinggi */
.filter-bar.filter-katalog {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: .85rem 1rem;
    align-items: end;
}
.filter-bar.filter-katalog > div {
    min-width: 0;
}
.filter-bar.filter-katalog input:not([type="checkbox"]),
.filter-bar.filter-katalog select {
    width: 100%;
    height: 44px;
    box-sizing: border-box;
}
.filter-bar.filter-katalog .filter-aksi {
    display: flex;
    align-items: center;
    gap: .5rem;
    width: 100%;
}
.filter-bar.filter-katalog .btn-cari {
    flex: 1;
    width: auto;
    height: 44px;
    gap: 6px;
    padding: 0 1rem;
    font-weight: 600;
}
.filter-bar.filter-katalog .btn-cari::after {
    content: "Cari Barang";
    font-size: .9rem;
}
.filter-bar.filter-katalog .btn-reset {
    flex: 0 0 44px;
    width: 44px;
    height: 44px;
}
.filter-bar.filter-katalog .filter-cek {
    grid-column: 1 / -1;
    height: auto;
    padding-top: .1rem;
}

@media (max-width: 700px) {
    .filter-bar.filter-katalog {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .7rem;
    }
    .filter-bar.filter-katalog > div:first-child {
        grid-column: 1 / -1;
    }
    /* Filter katalog rapi di layar HP */
    .filter-bar.filter-katalog .filter-cek {
        order: 6;
        height: auto;
        padding: .15rem 0;
    }
    .filter-bar.filter-katalog .filter-aksi {
        order: 7;
        grid-column: 1 / -1;
        display: flex;
        width: 100%;
        gap: .5rem;
    }
    .filter-bar.filter-katalog .btn-cari {
        height: 44px;
    }
    .filter-bar.filter-katalog .btn-reset {
        height: 44px;
    }

    /* Kartu barang mobile */
    .tabel-katalog colgroup { display: none; }
    .tabel-katalog tbody tr:not(.baris-kosong) {
        display: flex;
        flex-direction: column;
        margin-bottom: .9rem;
        padding: .95rem 1rem;
        border: 1px solid #d8e0ec;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
    }
    .tabel-katalog tbody td {
        grid-template-columns: 6.8rem minmax(0, 1fr);
        align-items: center;
        padding: .35rem 0;
        border-top: 1px dashed #eef2f7;
    }
    /* Judul nama barang ditaruh paling atas kartu */
    .tabel-katalog tbody td[data-label="Nama Barang"] {
        order: -2;
        display: block;
        padding: 0 0 .5rem;
        margin-bottom: .15rem;
        border-top: 0;
    }
    .tabel-katalog tbody td[data-label="Nama Barang"]::before {
        display: none;
    }
    .tabel-katalog tbody td[data-label="Nama Barang"] > .nilai-katalog {
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--biru-tua);
        line-height: 1.35;
    }
    .tabel-katalog tbody td[data-label="Nama Barang"] small.catatan {
        font-size: .83rem;
        font-weight: 400;
        color: var(--tinta-2);
        margin-top: .2rem;
    }
    .tabel-katalog tbody td[data-label="Kode"] {
        order: -1;
    }
    .tabel-katalog tbody tr.baris-kosong td {
        display: block;
        border-top: 0;
        padding: 1rem 0;
        text-align: center !important;
        color: var(--tinta-2);
    }

    /* Tombol aksi langsung tampil rapi di bagian bawah kartu (tanpa perlu klik titik tiga) */
    .tabel-katalog tbody td.kolom-aksi {
        order: 10;
        display: block;
        padding: .65rem 0 0;
        margin-top: .35rem;
        border-top: 1px solid var(--garis);
    }
    .tabel-katalog tbody td.kolom-aksi::before {
        display: none;
    }
    .tabel-katalog .menu-titik {
        display: block;
        width: 100%;
    }
    .tabel-katalog .btn-titik {
        display: none !important;
    }
    .tabel-katalog .menu-titik-list,
    .tabel-katalog .menu-titik-list[hidden] {
        display: flex !important;
        position: static !important;
        top: auto !important;
        left: auto !important;
        flex-wrap: wrap;
        gap: .5rem;
        min-width: 0;
        width: 100%;
        padding: 0;
        background: transparent;
        border: 0;
        border-radius: 0;
        box-shadow: none;
    }
    .tabel-katalog .menu-titik-list > a {
        flex: 1 1 calc(50% - .5rem);
        justify-content: center;
        padding: .52rem .75rem;
        background: #f3f6fb;
        border: 1px solid #d0d9e8;
        border-radius: 8px;
        font-size: .85rem;
        font-weight: 600;
        color: var(--biru-tua);
    }
    .tabel-katalog .menu-titik-list > a:nth-child(3) {
        flex: 1 1 100%;
        background: var(--biru);
        border-color: var(--biru);
        color: #fff;
    }
    .tabel-katalog .menu-titik-list > a:nth-child(3):hover {
        background: var(--biru-tua);
    }
    .tabel-katalog .menu-titik-list > form {
        flex: 1 1 100%;
        display: flex;
    }
    .tabel-katalog .menu-titik-list > form button {
        justify-content: center;
        padding: .52rem .75rem;
        background: #fff7ed;
        border: 1px solid #fed7aa;
        border-radius: 8px;
        font-size: .85rem;
        font-weight: 600;
        color: #9a3412;
    }
}

@media (max-width: 480px) {
    /* Input tanggal dibuat 1 kolom penuh di layar HP sempit agar format tanggal tidak terpotong */
    .filter-bar > div:nth-child(4),
    .filter-bar > div:nth-child(5) {
        grid-column: 1 / -1;
    }
}
</style>
<script>
(function () {
 var terbuka = null;

 function tutup() {
  if (!terbuka) return;
  terbuka.list.hidden = true;
  terbuka.btn.setAttribute('aria-expanded', 'false');
  terbuka = null;
 }

 document.addEventListener('click', function (e) {
  var btn = e.target.closest('.btn-titik');

  if (btn) {
   var list = btn.closest('.menu-titik').querySelector('.menu-titik-list');
   var sama = terbuka && terbuka.list === list;
   tutup();
   if (sama) return;

   list.hidden = false;
   btn.setAttribute('aria-expanded', 'true');

   var r = btn.getBoundingClientRect();
   var tinggi = list.offsetHeight, lebar = list.offsetWidth;
   var atas = r.bottom + 4;
   if (atas + tinggi > window.innerHeight - 8) atas = Math.max(8, r.top - tinggi - 4);
   var kiri = Math.max(8, Math.min(r.right - lebar, window.innerWidth - lebar - 8));
   list.style.top = atas + 'px';
   list.style.left = kiri + 'px';

   terbuka = { btn: btn, list: list };
   return;
  }

  if (!e.target.closest('.menu-titik-list')) tutup();
 });

 document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(); });
 window.addEventListener('scroll', tutup, true);
 window.addEventListener('resize', tutup);
})();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
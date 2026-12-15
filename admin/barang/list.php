<?php
$page_title = "Moderasi Barang";
$wajib_login = ['admin'];
include __DIR__ . '/../../includes/header.php';
$flash = get_flash();

$hari = date('Y-m-d');
$dari = get_str('dari');
$sampai = get_str('sampai');
if (!tgl_valid($dari)) $dari = $hari;
if (!tgl_valid($sampai) || $sampai < $dari) $sampai = $dari;
$jenis = get_str('jenis');
if (!in_array($jenis, $JENIS_OKI, true)) $jenis = '';
$f = ['q' => get_str('q'), 'kategori' => (int)get_str('kategori'), 'jenis' => $jenis,
      'dari' => $dari, 'sampai' => $sampai, 'ada' => get_str('ada') === '1'];
$katalog = cari_barang($f, false);   // admin melihat semua barang, termasuk yang nonaktif
$pgBarang = paginate_array($katalog, 10);
?>
<style>
@media (max-width: 700px) {
    .filter-moderasi .filter-aksi {
        grid-column: 1 / -1;
        display: flex;
        width: 100%;
        gap: .5rem;
    }
    .filter-moderasi .btn-cari {
        flex: 1;
        width: auto;
        height: 42px;
        gap: 6px;
        padding: 0 1rem;
        font-weight: 600;
    }
    .filter-moderasi .btn-cari::after {
        content: "Cari Barang";
        font-size: .9rem;
    }
    .filter-moderasi .btn-reset {
        flex: 0 0 44px;
        width: 44px;
        height: 42px;
    }

    .tabel-moderasi { table-layout: auto; min-width: 0 !important; }
    .tabel-moderasi colgroup,
    .tabel-moderasi thead { display: none; }
    .tabel-moderasi,
    .tabel-moderasi tbody,
    .tabel-moderasi tbody tr,
    .tabel-moderasi tbody td { display: block; }

    .tabel-moderasi tbody tr:not(.baris-kosong) {
        display: flex;
        flex-direction: column;
        margin-bottom: .9rem;
        padding: .95rem 1rem;
        border: 1px solid #d8e0ec;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
    }
    .tabel-moderasi tbody td {
        display: grid;
        grid-template-columns: 7rem minmax(0, 1fr);
        align-items: center;
        gap: .5rem;
        padding: .35rem 0;
        border-bottom: 0;
        border-top: 1px dashed #eef2f7;
        text-align: left !important;
        overflow-wrap: anywhere;
    }
    .tabel-moderasi tbody td[data-label]::before {
        content: attr(data-label);
        color: var(--tinta-2);
        font-size: .8rem;
        font-weight: 700;
    }
    .tabel-moderasi tbody td[data-label="Nama Barang"] {
        order: -3;
        display: block;
        padding: 0 0 .5rem;
        margin-bottom: .1rem;
        border-top: 0;
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--biru-tua);
        line-height: 1.35;
    }
    .tabel-moderasi tbody td[data-label="Nama Barang"]::before { display: none; }
    .tabel-moderasi tbody td[data-label="Nama Barang"] small.catatan {
        font-size: .82rem;
        font-weight: 400;
        color: var(--tinta-2);
        margin-top: .2rem;
    }
    .tabel-moderasi tbody td[data-label="Status"] { order: -2; }
    .tabel-moderasi tbody td[data-label="Ketersediaan"] { order: -1; }

    .tabel-moderasi tbody tr.baris-kosong td {
        display: block;
        border-top: 0;
        padding: 1rem 0;
        text-align: center !important;
        color: var(--tinta-2);
    }

    .tabel-moderasi tbody td.kolom-aksi {
        order: 10;
        display: block;
        padding: .65rem 0 0;
        margin-top: .35rem;
        border-top: 1px solid var(--garis);
    }
    .tabel-moderasi tbody td.kolom-aksi::before { display: none; }
    .tabel-moderasi .aksi-grup {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: .5rem;
        width: 100%;
    }
    .tabel-moderasi .aksi-grup form.inline {
        display: flex;
        width: 100%;
    }
    .tabel-moderasi .aksi-grup .btn-icon {
        flex: 1 1 auto;
        width: 100%;
        min-width: 0;
        height: 38px;
        padding: 0 .75rem;
        gap: 6px;
        font-size: .95rem;
    }
    .tabel-moderasi .aksi-grup .btn-icon::after {
        content: attr(title);
        font-size: .84rem;
        font-weight: 600;
    }
}
</style>
<section>
 <h2>Moderasi Barang</h2>
 <?php if ($flash): ?>
 <p class="flash flash-<?php echo e($flash['type']); ?>"><?php echo e($flash['pesan']); ?></p>
 <?php endif; ?>

 <form method="get" action="list.php" class="filter-bar filter-moderasi">
  <div><label for="q">Nama / deskripsi</label>
  <input type="text" id="q" name="q" value="<?php echo e($f['q']); ?>" placeholder="mis. proyektor"></div>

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

  <div class="filter-aksi">
   <button type="submit" class="btn-icon btn-cari" title="Cari" aria-label="Cari"><i class="bi bi-search"></i></button>
   <a href="list.php" class="btn-icon btn-reset" title="Reset" aria-label="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
  </div>
 </form>

 <p class="catatan">Total <?php echo $pgBarang['total']; ?> barang.</p>
 <div class="table-responsive">
 <table class="tabel-moderasi">
  <colgroup>
   <col style="width:24%"><col style="width:13%"><col style="width:12%">
   <col style="width:9%"><col style="width:9%"><col style="width:12%">
   <col style="width:10%"><col style="width:11%">
  </colgroup>
  <thead>
   <tr>
    <th>Nama Barang</th><th>Kategori</th><th>Pemilik</th>
    <th class="tengah">Ketersediaan</th><th class="tengah">Maks. hari</th>
    <th>Kondisi</th><th>Status</th><th>Aksi</th>
   </tr>
  </thead>
  <tbody>
  <?php if (empty($pgBarang['rows'])): ?>
   <tr class="baris-kosong"><td colspan="8">Tidak ada barang yang cocok.</td></tr>
  <?php else: foreach ($pgBarang['rows'] as $b): ?>
   <?php
    $aktif = $b['status'] !== 'nonaktif';
    $bisa = (int)$b['tersedia'] === 1;
    $lbl = $aktif ? 'Nonaktifkan' : 'Aktifkan';
    $ket = $bisa ? 'tersedia' : ($b['status'] === 'tersedia' ? 'terjadwal' : $b['status']);
   ?>
   <tr>
    <td data-label="Nama Barang">
     <span><?php echo e($b['nama']); ?></span>
     <?php if ($b['deskripsi'] !== ''): ?><small class="catatan"><?php echo e($b['deskripsi']); ?></small><?php endif; ?>
    </td>
    <td data-label="Kategori"><span><?php echo e($b['kategori']); ?></span></td>
    <td data-label="Pemilik"><span><?php echo e($b['org_nama']); ?></span></td>
    <td data-label="Ketersediaan" class="tengah"><span><?php echo badge($ket); ?></span></td>
    <td data-label="Maks. hari" class="tengah"><span><?php echo !empty($b['maks']) ? (int)$b['maks'] . ' hari' : '–'; ?></span></td>
    <td data-label="Kondisi"><span><?php echo e(ucfirst(str_replace('_', ' ', $b['kondisi']))); ?></span></td>
    <td data-label="Status"><span><?php echo badge($b['status']); ?></span></td>
    <td data-label="Aksi" class="kolom-aksi">
     <div class="aksi-grup">
      <a href="<?php echo $base; ?>katalog/kalender.php?id=<?php echo (int)$b['id']; ?>" class="btn-icon btn-kalender" title="Kalender" aria-label="Kalender"><i class="bi bi-calendar-event"></i></a>
      <form method="post" action="proses_aksi.php" class="inline" data-konfirmasi="<?php echo $lbl; ?> barang ini?"><?php echo csrf_field(); ?>
       <input type="hidden" name="aksi" value="toggle"><input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
       <button type="submit" class="btn-icon <?php echo $aktif ? 'btn-nonaktif-barang' : 'btn-verif'; ?>" title="<?php echo $lbl; ?>" aria-label="<?php echo $lbl; ?>">
        <i class="bi <?php echo $aktif ? 'bi-slash-circle' : 'bi-check-circle'; ?>"></i>
       </button>
      </form>
     </div>
    </td>
   </tr>
  <?php endforeach; endif; ?>
  </tbody>
 </table>
 </div>
 <?php echo render_pagination($pgBarang, 'barang'); ?>
</section>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
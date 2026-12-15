<?php
$page_title = "Kategori Barang";
$wajib_login = ['admin'];
include __DIR__ . '/../../includes/header.php';
$flash = get_flash();
$old = $_SESSION['old'] ?? []; unset($_SESSION['old']);
$daftar = kategori_dengan_jumlah();
$pgKat = paginate_array($daftar, 10);
?>
<style>
@media (max-width: 700px) {
    form.inline.form-tambah {
        flex-wrap: wrap;
        width: 100%;
    }
    form.inline.form-tambah input[type="text"] {
        flex: 1 1 100%;
        width: 100%;
        min-width: 0;
        height: 42px;
    }
    form.inline.form-tambah button {
        flex: 1 1 100%;
        width: 100%;
        height: 42px;
    }

    .tabel-kategori { table-layout: auto; min-width: 0 !important; }
    .tabel-kategori colgroup,
    .tabel-kategori thead { display: none; }
    .tabel-kategori,
    .tabel-kategori tbody,
    .tabel-kategori tbody tr,
    .tabel-kategori tbody td { display: block; }

    .tabel-kategori tbody tr:not(.baris-kosong) {
        display: flex;
        flex-direction: column;
        margin-bottom: .85rem;
        padding: .9rem 1rem;
        border: 1px solid #d8e0ec;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
    }
    .tabel-kategori tbody tr.baris-kosong td {
        display: block;
        border-top: 0;
        padding: 1rem 0 !important;
        text-align: center !important;
        color: var(--tinta-2);
    }
    .tabel-kategori tbody td {
        display: grid;
        grid-template-columns: 7.5rem minmax(0, 1fr);
        align-items: center;
        gap: .5rem;
        padding: .35rem 0 !important;
        border-bottom: 0;
        border-top: 1px dashed #eef2f7;
        text-align: left !important;
    }
    .tabel-kategori tbody td[data-label]::before {
        content: attr(data-label);
        color: var(--tinta-2);
        font-size: .8rem;
        font-weight: 700;
    }
    .tabel-kategori tbody td[data-label="Nama Kategori"] {
        order: -1;
        display: block;
        padding: 0 0 .55rem !important;
        margin-bottom: .1rem;
        border-top: 0;
    }
    .tabel-kategori tbody td[data-label="Nama Kategori"]::before {
        display: block;
        margin-bottom: .3rem;
    }
    .tabel-kategori form.inline.form-ubah {
        width: 100%;
    }
    .tabel-kategori form.inline.form-ubah input[type="text"] {
        max-width: none;
        flex: 1;
        min-width: 0;
        height: 42px;
    }
    .tabel-kategori form.inline.form-ubah button {
        width: auto;
        height: 42px;
        padding: 0 14px;
        font-size: 1rem;
        flex-shrink: 0;
    }
    .tabel-kategori form.inline.form-ubah button::after {
        content: "Simpan";
        font-size: .84rem;
        font-weight: 600;
    }

    .tabel-kategori tbody td.kolom-aksi:has(form) {
        display: block;
        padding: .6rem 0 0 !important;
        margin-top: .25rem;
        border-top: 1px solid var(--garis);
    }
    .tabel-kategori tbody td.kolom-aksi:has(form)::before {
        display: none;
    }
    .tabel-kategori tbody td.kolom-aksi form.inline {
        width: 100%;
    }
    .tabel-kategori tbody td.kolom-aksi form.inline button.btn-hapus {
        width: 100%;
        height: 38px;
        padding: 0 12px;
        font-size: .95rem;
    }
    .tabel-kategori tbody td.kolom-aksi form.inline button.btn-hapus::after {
        content: "Hapus Kategori";
        font-size: .84rem;
        font-weight: 600;
    }
}
</style>
 <section>
 <h2>Kategori Barang</h2>
 <?php if ($flash): ?>
 <p class="flash flash-<?php echo e($flash['type']); ?>"><?php echo e($flash['pesan']); ?></p>
 <?php endif; ?>

 <form method="post" action="proses_aksi.php" class="inline form-tambah"><?php echo csrf_field(); ?>
 <input type="hidden" name="aksi" value="tambah">
 <input type="text" name="nama" maxlength="100" placeholder="Nama kategori baru" value="<?php echo e($old['nama'] ?? ''); ?>" required>
 <button type="submit" class="btn-icon btn-tambah" title="Tambah Kategori" aria-label="Tambah Kategori"><i class="bi bi-plus-lg"></i> Tambah Kategori</button>
 </form>

 <div class="table-responsive">
 <table class="tabel-kategori">
 <colgroup><col style="width:8%"><col style="width:50%"><col style="width:20%"><col style="width:22%"></colgroup>
 <thead><tr><th>#</th><th>Nama Kategori</th><th class="tengah">Jumlah Barang</th><th>Aksi</th></tr></thead>
 <tbody>
 <?php if (empty($pgKat['rows'])): ?>
 <tr class="baris-kosong"><td colspan="4">Belum ada kategori barang.</td></tr>
 <?php else: foreach ($pgKat['rows'] as $k): ?>
 <tr>
 <td data-label="ID"><span>#<?php echo (int)$k['id']; ?></span></td>
 <td data-label="Nama Kategori">
 <form method="post" action="proses_aksi.php" class="inline form-ubah"><?php echo csrf_field(); ?>
 <input type="hidden" name="aksi" value="ubah"><input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>">
 <input type="text" name="nama" maxlength="100" value="<?php echo e($k['nama']); ?>" required>
 <button type="submit" class="btn-icon btn-simpan" title="Simpan" aria-label="Simpan"><i class="bi bi-check-lg"></i></button>
 </form>
 </td>
 <td data-label="Jumlah Barang" class="tengah"><span><?php echo (int)$k['jumlah']; ?> barang</span></td>
 <td data-label="Status" class="kolom-aksi">
 <?php if ((int)$k['jumlah'] === 0): ?>
 <form method="post" action="proses_aksi.php" class="inline" data-konfirmasi="Hapus kategori ini?"><?php echo csrf_field(); ?>
 <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>">
 <button type="submit" class="btn-icon btn-hapus" title="Hapus" aria-label="Hapus"><i class="bi bi-trash"></i></button>
 </form>
 <?php else: ?><small class="catatan">Dipakai oleh barang</small><?php endif; ?>
 </td>
 </tr>
 <?php endforeach; endif; ?>
 </tbody>
 </table>
 </div>
 <?php echo render_pagination($pgKat, 'kategori'); ?>
 </section>
<?php include __DIR__ . '/../../includes/footer.php'; ?>

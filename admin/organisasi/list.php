<?php
$page_title = "Daftar OKI";
$wajib_login = ['admin'];
include __DIR__ . '/../../includes/header.php';
$flash = get_flash();
$admin = true;
$cari = get_str('q');
$daftar = daftar_org(false);   // semua OKI (aktif dan nonaktif)
if ($cari !== '') {
    $qLow = strtolower($cari);
    $daftar = array_values(array_filter($daftar, static function ($o) use ($qLow) {
        $teks = strtolower(($o['nama'] ?? '') . ' ' . ($o['jenis'] ?? '') . ' ' . ($o['email'] ?? '') . ' ' . ($o['kontak'] ?? ''));
        return strpos($teks, $qLow) !== false;
    }));
}
$pgOki = paginate_array($daftar, 10);
function aksi_oki(string $aksi, int $id, string $label, string $icon, string $kelas = '', string $konfirmasi = '', string $extra = ''): void {
    echo '<form method="post" action="proses_aksi.php" class="inline"' . ($konfirmasi !== '' ? ' data-konfirmasi="' . e($konfirmasi) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="aksi" value="' . e($aksi) . '"><input type="hidden" name="id" value="' . $id . '">'
        . $extra
        . '<button type="submit" class="btn-icon ' . e($kelas) . '" title="' . e($label) . '" aria-label="' . e($label) . '"><i class="bi ' . e($icon) . '"></i></button></form> ';
}
?>
<style>
.bar-admin-oki {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}
.bar-admin-oki h2 { margin: 0; }
.search-oki-row {
    display: flex;
    align-items: center;
    gap: .5rem;
}
.search-oki-row input {
    flex: 1;
    min-width: 0;
}

@media (max-width: 700px) {
    .bar-admin-oki {
        flex-direction: column;
        align-items: stretch;
        gap: .65rem;
    }
    .bar-admin-oki .btn {
        width: 100%;
        text-align: center;
    }

    .tabel-oki { table-layout: auto; min-width: 0 !important; }
    .tabel-oki thead { display: none; }
    .tabel-oki,
    .tabel-oki tbody,
    .tabel-oki tbody tr,
    .tabel-oki tbody td { display: block; }

    .tabel-oki tbody tr:not(.baris-kosong) {
        display: flex;
        flex-direction: column;
        margin-bottom: .9rem;
        padding: .95rem 1rem;
        border: 1px solid #d8e0ec;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 2px 8px rgba(15, 23, 42, .04);
    }
    .tabel-oki tbody tr.baris-kosong td {
        display: block;
        border-top: 0;
        padding: 1rem 0;
        text-align: center !important;
        color: var(--tinta-2);
    }
    .tabel-oki tbody td {
        display: grid;
        grid-template-columns: 6.5rem minmax(0, 1fr);
        align-items: center;
        gap: .5rem;
        padding: .35rem 0;
        border-bottom: 0;
        border-top: 1px dashed #eef2f7;
        text-align: left !important;
        overflow-wrap: anywhere;
    }
    .tabel-oki tbody td[data-label]::before {
        content: attr(data-label);
        color: var(--tinta-2);
        font-size: .8rem;
        font-weight: 700;
    }
    .tabel-oki tbody td[data-label="Nama"] {
        order: -2;
        display: block;
        padding: 0 0 .5rem;
        margin-bottom: .1rem;
        border-top: 0;
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--biru-tua);
        line-height: 1.35;
    }
    .tabel-oki tbody td[data-label="Nama"]::before { display: none; }
    .tabel-oki tbody td[data-label="Status"] { order: -1; }

    .tabel-oki tbody td.kolom-aksi {
        order: 10;
        display: block;
        padding: .65rem 0 0;
        margin-top: .35rem;
        border-top: 1px solid var(--garis);
    }
    .tabel-oki tbody td.kolom-aksi::before { display: none; }
    .tabel-oki .aksi-grup {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        width: 100%;
    }
    .tabel-oki .aksi-grup form.inline {
        flex: 1 1 auto;
        display: flex;
    }
    .tabel-oki .aksi-grup .btn-icon {
        flex: 1 1 auto;
        width: 100%;
        min-width: 0;
        height: 38px;
        padding: 0 .75rem;
        gap: 6px;
        font-size: .95rem;
    }
    .tabel-oki .aksi-grup .btn-icon::after {
        content: attr(title);
        font-size: .84rem;
        font-weight: 600;
    }
}
</style>
<section>
 <div class="bar-admin-oki">
 <h2>Daftar OKI</h2>
 <?php if ($admin): ?>
 <a href="tambah_oki.php" class="btn">+ Tambah OKI</a>
 <?php endif; ?>
 </div>
 <?php if ($flash): ?>
 <p class="flash flash-<?php echo e($flash['type']); ?>"><?php echo e($flash['pesan']); ?></p>
 <?php endif; ?>
 <form method="get" action="list.php" class="search-box">
 <label for="search-input">Cari Nama OKI</label>
 <div class="search-oki-row">
  <input type="text" id="search-input" name="q" value="<?php echo e($cari); ?>" placeholder="Ketik nama organisasi...">
  <button type="submit" class="btn-icon btn-cari" title="Cari" aria-label="Cari"><i class="bi bi-search"></i></button>
  <?php if ($cari !== ''): ?>
  <a href="list.php" class="btn-icon btn-reset" title="Reset" aria-label="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
  <?php endif; ?>
 </div>
 </form>
 <div class="table-responsive">
 <table class="tabel-oki">
 <thead>
 <tr><th>Nama</th><th>Jenis</th><th>Kontak</th><?php if ($admin): ?><th>Email</th><th>Status</th><th>Aksi</th><?php endif; ?></tr>
 </thead>
 <tbody>
 <?php if (empty($pgOki['rows'])): ?>
 <tr class="baris-kosong"><td colspan="<?php echo $admin ? 6 : 3; ?>">Tidak ada OKI yang cocok.</td></tr>
 <?php else: foreach ($pgOki['rows'] as $o): $a = $o['akun_id'] ? $o : null; $aktif = (int)($o['aktif'] ?? 0) === 1; ?>
 <tr>
 <td data-label="Nama"><?php echo e($o['nama']); ?></td>
 <td data-label="Jenis"><span><?php echo e($o['jenis']); ?></span></td>
 <td data-label="Kontak"><span><?php echo e($o['kontak'] ?: '-'); ?></span></td>
 <?php if ($admin): ?>
 <td data-label="Email"><span><?php echo e($a['email'] ?? '-'); ?></span></td>
 <td data-label="Status"><span><?php echo badge($aktif ? 'aktif' : 'nonaktif'); ?></span></td>
 <td data-label="Aksi" class="kolom-aksi">
<div class="aksi-grup">
<?php if ($aktif) {
    aksi_oki('nonaktif', (int)$o['id'], 'Nonaktifkan', 'bi-slash-circle', 'btn-nonaktif-barang', 'Nonaktifkan akun OKI ini? OKI tidak dapat login dan barangnya tidak tampil di katalog.');
} else {
    aksi_oki('aktif', (int)$o['id'], 'Aktifkan', 'bi-check-circle', 'btn-verif', 'Aktifkan kembali akun OKI ini?');
}
aksi_oki('hapus', (int)$o['id'], 'Hapus', 'bi-trash', 'btn-hapus', 'Hapus OKI ini beserta akun dan barangnya? Hanya bisa jika belum punya riwayat peminjaman.'); ?>
</div>
</td>
 <?php endif; ?>
 </tr>
 <?php endforeach; endif; ?>
 </tbody>
 </table>
 </div>
 <?php echo render_pagination($pgOki, 'OKI'); ?>
 </section>
<?php include __DIR__ . '/../../includes/footer.php'; ?>

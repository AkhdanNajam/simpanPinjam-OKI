<?php
session_start();
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/data.php';
$user = require_login(['admin', 'oki']);
$admin = $user['role'] === 'admin';
$org_id = $user['org'] ?? ($user['id_organisasi'] ?? ($_SESSION['org'] ?? 0));
$orgFilter = $admin ? 0 : (int)$org_id;

$jenis = get_str('jenis');
if (!in_array($jenis, $JENIS_OKI, true)) $jenis = '';
$kat = (int)get_str('kategori');
$rows = inventaris($kat, $orgFilter, $jenis);

$totalUnit = $keluar = $tersedia = $telat = 0;
$perKategori = [];
$jenisUnikGlobal = [];
$jenisUnikKategori = [];

foreach ($rows as &$r) {
    $pantau = status_pantau($r);
    if ($pantau === 'tersedia' && (int)($r['tersedia'] ?? 0) === 0) {
        $pantau = 'terjadwal';
    }
    $r['pantau'] = $pantau;

    $totalUnit += 1;
    $keluar    += (int)$r['keluar'];
    $tersedia  += (int)$r['tersedia'];
    $telat     += (int)$r['terlambat'];

    $katNama = $r['kategori'] ?? '-';
    $kunciJenis = mb_strtolower(trim((string)($r['nama'] ?? '')));
    if ($kunciJenis !== '') {
        $jenisUnikGlobal[$kunciJenis] = true;
        $jenisUnikKategori[$katNama][$kunciJenis] = true;
    }

    $x = $perKategori[$katNama] ?? ['jenis' => 0, 'unit' => 0, 'dipinjam' => 0, 'tersedia' => 0];
    $x['unit']     += 1;
    $x['dipinjam'] += (int)$r['keluar'];
    $x['tersedia'] += (int)$r['tersedia'];
    $x['jenis']     = isset($jenisUnikKategori[$katNama]) ? count($jenisUnikKategori[$katNama]) : 0;
    $perKategori[$katNama] = $x;
}
unset($r);
ksort($perKategori);

if (get_str('format') === 'csv') {
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            $r['kode'] ?? '-',
            $r['nama'] ?? '-',
            $r['kategori'] ?? '-',
            $r['org_nama'] ?? '-',
            $r['jenis'] ?? '-',
            label_kondisi($r['kondisi'] ?? null),
            $r['lokasi'] ?: '-',
            ucfirst($r['pantau']),
            $r['peminjam_nama'] ?: '-',
            $r['tanggal_pinjam'] ?? '',
            $r['tanggal_kembali'] ?? '',
            $r['tanggal_kembali_aktual'] ?? '',
        ];
    }
    kirim_csv(
        'laporan-inventaris-' . date('Y-m-d') . '.csv',
        ['Kode Barang', 'Nama Barang', 'Kategori', 'OKI Pemilik', 'Jenis OKI', 'Kondisi', 'Lokasi', 'Status Pemantauan', 'Peminjam Terakhir', 'Tgl Pinjam', 'Rencana Kembali', 'Aktual Kembali'],
        $out
    );
}

$page_title = "Laporan Inventaris Aktif";
$wajib_login = ['admin', 'oki'];
include __DIR__ . '/../includes/header.php';
$qs = http_build_query(['jenis' => $jenis, 'kategori' => $kat]);
$pgInv = paginate_array($rows, 10);
?>
<style>
.st-terjadwal, .st-pemeliharaan { background: #fff1c2; color: #6e4d00; }
</style>
<section>
 <h2>Laporan Ringkasan Inventaris Aktif</h2>
 <div class="no-print tab-laporan" role="tablist" aria-label="Jenis Laporan">
  <a href="peminjaman.php"><i class="bi bi-clock-history"></i> Riwayat Peminjaman</a>
  <a href="inventaris.php" class="aktif" aria-current="page"><i class="bi bi-box-seam"></i> Ringkasan Inventaris Aktif</a>
 </div>
 <form method="get" action="inventaris.php" class="filter-bar filter-laporan no-print">
 <?php if ($admin): ?>
 <div><label for="jenis">Jenis OKI pemilik</label>
 <select id="jenis" name="jenis"><option value="">Semua</option>
 <?php foreach ($JENIS_OKI as $j): ?><option value="<?php echo e($j); ?>" <?php echo $jenis === $j ? 'selected' : ''; ?>><?php echo e($j); ?></option><?php endforeach; ?>
 </select></div>
 <?php endif; ?>
 <div><label for="kategori">Kategori</label>
 <select id="kategori" name="kategori"><option value="0">Semua</option>
 <?php foreach (daftar_kategori() as $k): ?><option value="<?php echo (int)$k['id']; ?>" <?php echo $kat === (int)$k['id'] ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option><?php endforeach; ?>
 </select></div>
 <div class="filter-aksi">
  <button type="submit"><i class="bi bi-funnel"></i> Tampilkan</button>
  <a class="btn btn-outline" href="inventaris.php?<?php echo e($qs); ?>&amp;format=csv"><i class="bi bi-download"></i> Unduh CSV</a>
  <button type="button" class="btn-outline" onclick="window.print()"><i class="bi bi-printer"></i> Cetak</button>
 </div>
 </form>

 <p><strong>Per tanggal <?php echo date('d/m/Y'); ?></strong><?php if (!$admin): ?> &middot; barang aktif milik OKI Anda<?php endif; ?></p>
 <div class="stat-grid">
 <div class="stat"><strong><?php echo count($jenisUnikGlobal); ?></strong><span>Jenis barang aktif</span></div>
 <div class="stat"><strong><?php echo $totalUnit; ?></strong><span>Total unit</span></div>
 <div class="stat"><strong><?php echo $keluar; ?></strong><span>Sedang dipinjam</span></div>
 <div class="stat"><strong><?php echo $tersedia; ?></strong><span>Tersedia hari ini</span></div>
 <div class="stat"><strong><?php echo $telat; ?></strong><span>Unit terlambat</span></div>
 </div>

 <h3>Rekap per kategori</h3>
 <div class="table-responsive">
 <table class="tabel-rekap-kat"><thead><tr><th>Kategori</th><th>Jenis barang</th><th>Total unit</th><th>Sedang dipinjam</th><th>Tersedia hari ini</th></tr></thead><tbody>
 <?php if (!$perKategori): ?><tr><td colspan="5">-</td></tr><?php endif; ?>
 <?php foreach ($perKategori as $k => $x): ?>
 <tr><td><?php echo e($k); ?></td><td><?php echo (int)$x['jenis']; ?></td><td><?php echo (int)$x['unit']; ?></td><td><?php echo (int)$x['dipinjam']; ?></td><td><?php echo (int)$x['tersedia']; ?></td></tr>
 <?php endforeach; ?>
 </tbody></table>
 </div>

 <h3>Rincian Unit &amp; Peminjaman Terakhir</h3>
 <div class="table-responsive">
    <table class="tabel-laporan">
        <thead>
            <tr>
                <th>#</th>
                <?php if ($admin): ?>
                    <th>OKI</th>
                    <th>Jenis OKI</th>
                <?php endif; ?>
                <th>Kode</th>
                <th>Barang</th>
                <th>Kondisi</th>
                <th>Peminjam Terakhir</th>
                <th>Tgl Pinjam</th>
                <th>Rencana Kembali</th>
                <th>Aktual Kembali</th>
                <th>Pemantauan</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$pgInv['rows']): ?>
                <tr class="baris-kosong">
                    <td colspan="<?php echo $admin ? 11 : 9; ?>">
                        Tidak ada barang aktif.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($pgInv['rows'] as $i => $r): ?>
                    <tr>
                        <td data-label="#"><?php echo $pgInv['mulai'] + $i; ?></td>

                        <?php if ($admin): ?>
                            <td data-label="OKI"><span><?php echo e($r['org_nama'] ?? '-'); ?></span></td>
                            <td data-label="Jenis OKI"><span><?php echo e($r['jenis'] ?? '-'); ?></span></td>
                        <?php endif; ?>

                        <td data-label="Kode"><span><code><?php echo e($r['kode'] ?? '-'); ?></code></span></td>
                        <td data-label="Barang">
                            <span><?php echo e($r['nama'] ?? '-'); ?></span>
                            <?php if (!empty($r['kategori'])): ?><br><small class="catatan"><?php echo e($r['kategori']); ?></small><?php endif; ?>
                        </td>
                        <td data-label="Kondisi"><span><?php echo e(label_kondisi($r['kondisi'] ?? null)); ?></span></td>
                        <td data-label="Peminjam"><span><?php echo e($r['peminjam_nama'] ?: '-'); ?></span></td>
                        <td data-label="Tgl Pinjam"><span><?php echo tgl_id($r['tanggal_pinjam'] ?? null); ?></span></td>
                        <td data-label="Rencana Kembali"><span><?php echo tgl_id($r['tanggal_kembali'] ?? null); ?></span></td>
                        <td data-label="Aktual Kembali"><span><?php echo tgl_id($r['tanggal_kembali_aktual'] ?? null); ?></span></td>
                        <td data-label="Pemantauan"><span><?php echo badge($r['pantau']); ?></span></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
 </div>
 <?php echo render_pagination($pgInv, 'unit barang'); ?>

 <p class="catatan">
    Dicetak <?php echo date('d/m/Y H:i'); ?> oleh <?php echo e($user['nama']); ?>.
 </p>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>

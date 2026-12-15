<?php
$page_title = "Kalender Ketersediaan";
// $wajib_login sengaja TIDAK didefinisikan: kalender bisa dilihat tamu (sama seperti katalog).
include __DIR__ . '/../includes/header.php';
$b = get_barang((int)($_GET['id'] ?? 0));
$boleh = $b && (
    ($user && $user['role'] === 'admin') ||
    ($user && $b['org'] === $user['org']) ||
    ($b['status'] !== 'nonaktif' && $b['org_verif'] === 'terverifikasi')
);
if (!$boleh) { set_flash('error', 'Barang tidak ditemukan.'); redirect('katalog/list.php'); }

$hariIni = hari_ini();
$bulan = get_str('bulan');
if (!bulan_valid($bulan)) $bulan = substr($hariIni, 0, 7);
$awal = new DateTime($bulan . '-01');
$akhir = (clone $awal)->modify('last day of this month');
$prev = (clone $awal)->modify('-1 month')->format('Y-m');
$next = (clone $awal)->modify('+1 month')->format('Y-m');

// Satu barang = satu unit fisik, jadi tiap tanggal hanya bernilai 0 (bebas) atau 1 (dipakai)
$pakai = terpakai_per_hari($b['id'], $awal->format('Y-m-d'), $akhir->format('Y-m-d'));
$jadwal = jadwal_barang($b['id'], $awal->format('Y-m-d'), $akhir->format('Y-m-d'));
$offset = (int)$awal->format('N') - 1;      // Senin = 0
$jmlHari = (int)$akhir->format('j');

$milikSendiri = $user && $user['role'] === 'oki' && $b['org'] === $user['org'];
$bisaPinjam = $user && $user['role'] === 'oki' && !$milikSendiri
    && in_array($b['status'], ['tersedia', 'dipinjam'], true)
    && $b['org_verif'] === 'terverifikasi' && terverifikasi($user);
?>
 <style>
 .kal-info-grid {
     display: grid;
     grid-template-columns: 180px minmax(0, 1fr);
     gap: 4px 8px;
     line-height: 1.6;
 }
 .kal-info-grid > span { overflow-wrap: anywhere; }
 @media (max-width: 600px) {
     .kal-info-grid {
         grid-template-columns: 125px minmax(0, 1fr);
         font-size: .88rem;
     }
 }
 </style>
 <section>
 <h2>Kalender Ketersediaan: <?php echo e($b['nama']); ?></h2>
<div class="kal-info-grid">
    <span><strong>KODE BARANG</strong></span><span>: <?php echo e($b['kode']); ?></span>
    <span><strong>MILIK</strong></span><span>: <?php echo strtoupper(e($b['org_nama'])); ?></span>
    <span><strong>KATEGORI</strong></span><span>: <?php echo strtoupper(e($b['kategori'])); ?></span>
    <span><strong>PENANGGUNG JAWAB</strong></span><span>: <?php echo e($b['pj_nama']); ?> (<?php echo e($b['pj_telp']); ?>)</span>
    <span><strong>MAKS PEMINJAMAN</strong></span><span>: <?php echo !empty($b['maks']) ? (int)$b['maks'] . ' Hari' : '–'; ?></span>
    <span><strong>KONDISI</strong></span><span>: <?php echo strtoupper(e(label_kondisi($b['kondisi']))); ?></span>
</div>
<?php if ($b['status'] !== 'tersedia') echo '<div style="margin-top: 6px;">' . badge($b['status']) . '</div>'; ?>
 <?php if (!empty($b['deskripsi'])): ?><p class="catatan"><?php echo e($b['deskripsi']); ?></p><?php endif; ?>

 <div class="kal-nav">
 <a class="btn" href="?id=<?php echo (int)$b['id']; ?>&amp;bulan=<?php echo e($prev); ?>">&larr;</a>
 <strong><?php echo e(nama_bulan((int)$awal->format('n')) . ' ' . $awal->format('Y')); ?></strong>
 <a class="btn" href="?id=<?php echo (int)$b['id']; ?>&amp;bulan=<?php echo e($next); ?>">&rarr;</a>
 </div>
 <div class="table-responsive">
 <table class="kalender">
 <thead><tr><th>Sen</th><th>Sel</th><th>Rab</th><th>Kam</th><th>Jum</th><th>Sab</th><th>Min</th></tr></thead>
 <tbody>
 <?php
 $sel = 0;
 echo '<tr>';
 for ($i = 0; $i < $offset; $i++) { echo '<td class="kosong-sel"></td>'; $sel++; }
 for ($d = 1; $d <= $jmlHari; $d++) {
     $tgl = $bulan . '-' . sprintf('%02d', $d);
     $dipakai = ($pakai[$tgl] ?? 0) > 0;
     $kelas = $dipakai ? 'penuh' : 'lega';
     if ($tgl < $hariIni) $kelas .= ' lalu';
     if ($tgl === $hariIni) $kelas .= ' hari-ini';
     echo '<td class="' . $kelas . '"><span class="tgl">' . $d . '</span><span class="sisa">' . ($dipakai ? 'Dipakai' : 'Bebas') . '</span></td>';
     $sel++;
     if ($sel % 7 === 0 && $d < $jmlHari) echo '</tr><tr>';
 }
 while ($sel % 7 !== 0) { echo '<td class="kosong-sel"></td>'; $sel++; }
 echo '</tr>';
 ?>
 </tbody>
 </table>
 </div>
 <p class="catatan">Setiap tanggal menunjukkan apakah unit ini sedang dipakai atau bebas.
 <span class="legend lega">Bebas</span> <span class="legend penuh">Dipakai</span></p>

 <h3>Jadwal terpakai bulan ini</h3>
 <div class="table-responsive">
 <table>
 <thead><tr><th>#</th><th>Peminjam</th><th>Penanggung jawab</th><th>Tanggal</th><th>Status</th><th>Keperluan</th></tr></thead>
 <tbody>
 <?php if (!$jadwal): ?>
 <tr><td colspan="6">Belum ada jadwal pada bulan ini.</td></tr>
 <?php else: foreach ($jadwal as $j): ?>
 <tr>
 <td><?php echo (int)$j['id']; ?></td>
 <td><?php echo e($j['peminjam']); ?></td>
 <td><?php echo e($j['pj_nama']); ?> <small class="catatan"><?php echo e($j['pj_telp']); ?></small></td>
 <td><?php echo tgl_id($j['tgl_pinjam']); ?> – <?php echo tgl_id($j['tgl_rencana']); ?></td>
 <td><?php echo badge(status_tampil($j)); ?></td>
 <td><?php echo e($j['keperluan']); ?></td>
 </tr>
 <?php endforeach; endif; ?>
 </tbody>
 </table>
 </div>
 <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 1.25rem;">
 <?php if ($bisaPinjam): ?><a class="btn" href="../oki/peminjaman/ajukan.php?id=<?php echo (int)$b['id']; ?>">Ajukan Pinjam</a><?php endif; ?>
 <a class="btn btn-outline" href="<?php echo $milikSendiri ? '../oki/barang/saya.php' : 'list.php'; ?>">&larr; Kembali</a>
 </div>
 </section>
<?php include __DIR__ . '/../includes/footer.php'; ?>
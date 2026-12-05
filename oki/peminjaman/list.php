<?php
$page_title = "Peminjaman";
$wajib_login = ['admin', 'oki'];
include __DIR__ . '/../../includes/header.php';
$flash = get_flash();

$org_id = (int)$user['org'];
const BATAS_TAMPIL = 5; // jumlah baris di halaman utama

function id_pinjam(array $p): int {
    return (int)($p['id_peminjaman'] ?? $p['id'] ?? 0);
}

// Terbaru di atas (ID terbesar = pengajuan paling baru)
function urut_terbaru(array $rows): array {
    usort($rows, fn($a, $b) => id_pinjam($b) <=> id_pinjam($a));
    return $rows;
}

function durasi_hari($mulai, $selesai): string {
    $a = strtotime((string)$mulai);
    $b = strtotime((string)$selesai);
    if (!$a || !$b || $b < $a) return '';
    return (int)(round(($b - $a) / 86400) + 1) . ' hari';
}

$masuk  = urut_terbaru(daftar_peminjaman('masuk', $org_id));
$keluar = urut_terbaru(daftar_peminjaman('keluar', $org_id));

$jml_menunggu = count(array_filter($masuk, fn($p) => ($p['status'] ?? '') === 'menunggu'));
$jml_dipinjam = count(array_filter(array_merge($masuk, $keluar), fn($p) => in_array($p['status'] ?? '', ['dipinjam', 'sedang-dipinjam'], true)));

function aksi_form(string $aksi, int $id, string $label, string $extra = '', string $kelas = ''): void {
    echo '<form method="post" action="proses_aksi.php" class="inline">' . csrf_field()
        . '<input type="hidden" name="aksi" value="' . e($aksi) . '"><input type="hidden" name="id" value="' . $id . '">'
        . $extra . '<button type="submit" class="' . e($kelas) . '">' . e($label) . '</button></form>';
}

function tabel_pinjam(array $rows, string $mode): void {
    $kolom = $mode === 'masuk' ? 'Peminjam' : 'Pemilik'; ?>
    <table class="tabel-pj">
        <thead><tr>
            <th>Barang</th><th><?php echo $kolom; ?></th><th>Tanggal</th><th>Status</th><th>Aksi</th>
        </tr></thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="5" class="pj-kosong">Belum ada data.</td></tr>
        <?php else: foreach ($rows as $p):
            $id     = id_pinjam($p);
            $status = (string)status_tampil($p);
            $tgl_k  = $p['tgl_kembali_rencana'] ?? $p['tgl_rencana'] ?? '';
            $alasan = $p['alasan_penolakan'] ?? $p['alasan'] ?? '';
            $nama   = $mode === 'masuk' ? ($p['peminjam_nama'] ?? '') : ($p['pemilik_nama'] ?? ''); ?>
            <tr data-status="<?php echo e($status); ?>">
                <td class="pj-barang">
                    <strong><?php echo e($p['item_teks']); ?></strong>
                    <small><?php echo e($p['keperluan']); ?></small>
                </td>
                <td><?php echo e($nama); ?></td>
                <td class="pj-tgl">
                    <?php echo tgl_id($p['tgl_pinjam']); ?> – <?php echo tgl_id($tgl_k); ?>
                    <?php if ($d = durasi_hari($p['tgl_pinjam'], $tgl_k)): ?><br><small><?php echo e($d); ?></small><?php endif; ?>
                </td>
                <td>
                    <?php echo badge($status); ?>
                    <?php if (!empty($alasan)): ?><span class="pj-alasan"><?php echo e($alasan); ?></span><?php endif; ?>
                </td>
                <td>
                    <div class="pj-aksi">
                        <a href="detail.php?id=<?php echo $id; ?>" class="btn btn-sm">Detail</a>
                        <?php if ($mode === 'keluar' && ($p['status'] ?? '') === 'menunggu') {
                            aksi_form('batal', $id, 'Batalkan', '', 'btn-hapus btn-sm');
                        } ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
<?php }

// Kartu ringkas (5 terbaru) + jendela "Lihat semua"
function kartu_pinjam(string $mode, array $rows, string $judul, string $sub): void {
    $total   = count($rows);
    $dlg_id  = 'dlg-' . $mode;
    $statuss = array_values(array_unique(array_map(fn($p) => (string)status_tampil($p), $rows))); ?>
    <div class="pj-card">
        <div class="pj-card-head">
            <div><h3><?php echo e($judul); ?></h3><p class="catatan"><?php echo e($sub); ?></p></div>
        </div>
        <div class="table-responsive"><?php tabel_pinjam(array_slice($rows, 0, BATAS_TAMPIL), $mode); ?></div>
        <div class="pj-foot">
            <span class="catatan">Menampilkan <?php echo min(BATAS_TAMPIL, $total); ?> dari <?php echo $total; ?> pengajuan</span>
            <?php if ($total > BATAS_TAMPIL): ?>
                <button type="button" class="btn btn-outline btn-sm" data-buka="<?php echo $dlg_id; ?>">Lihat semua (<?php echo $total; ?>)</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($total > BATAS_TAMPIL): ?>
    <dialog class="dlg-pinjam" id="<?php echo $dlg_id; ?>">
        <div class="dlg-head">
            <h3>Semua <?php echo e($judul); ?></h3>
            <button type="button" class="dlg-x" data-tutup aria-label="Tutup">✕</button>
        </div>
        <div class="chip-filter">
            <button type="button" data-f="semua" aria-pressed="true">Semua</button>
            <?php foreach ($statuss as $s): ?>
                <button type="button" data-f="<?php echo e($s); ?>" aria-pressed="false"><?php echo e(ucfirst(str_replace('-', ' ', $s))); ?></button>
            <?php endforeach; ?>
        </div>
        <div class="dlg-body"><div class="table-responsive"><?php tabel_pinjam($rows, $mode); ?></div></div>
        <div class="dlg-foot">
            <span class="catatan dlg-info"><?php echo $total; ?> pengajuan</span>
            <button type="button" class="btn btn-outline" data-tutup>Tutup</button>
        </div>
    </dialog>
    <?php endif;
} ?>

<section class="pj-wrap">
    <div class="pj-top">
        <div>
            <h2>Peminjaman</h2>
            <p>Pantau pengajuan masuk dan pengajuan Anda. Hanya <?php echo BATAS_TAMPIL; ?> terbaru yang ditampilkan di sini.</p>
        </div>
        <div class="pj-ringkas">
            <div><strong><?php echo $jml_menunggu; ?></strong><span>Menunggu keputusan</span></div>
            <div><strong><?php echo $jml_dipinjam; ?></strong><span>Sedang dipinjam</span></div>
        </div>
    </div>

    <?php if ($flash): ?>
        <p class="flash flash-<?php echo e($flash['type']); ?>" style="margin:0"><?php echo e($flash['pesan']); ?></p>
    <?php endif; ?>

    <?php kartu_pinjam('masuk',  $masuk,  'Pengajuan Masuk', 'Barang milik OKI Anda'); ?>
    <?php kartu_pinjam('keluar', $keluar, 'Pengajuan Saya',  'Barang yang Anda ajukan'); ?>
</section>

<script>
(function () {
    function saring(d, s) {
        var n = 0;
        d.querySelectorAll('tbody tr[data-status]').forEach(function (tr) {
            var ok = s === 'semua' || tr.dataset.status === s;
            tr.hidden = !ok;
            if (ok) n++;
        });
        d.querySelectorAll('[data-f]').forEach(function (c) {
            c.setAttribute('aria-pressed', c.dataset.f === s ? 'true' : 'false');
        });
        d.querySelector('.dlg-info').textContent = n + ' pengajuan';
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-buka]');
        if (b) { var d = document.getElementById(b.dataset.buka); saring(d, 'semua'); d.showModal(); return; }
        var f = e.target.closest('[data-f]');
        if (f) { saring(f.closest('dialog'), f.dataset.f); return; }
        var t = e.target.closest('[data-tutup]');
        if (t) { t.closest('dialog').close(); return; }
        if (e.target.tagName === 'DIALOG') e.target.close();
    });
})();
</script>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
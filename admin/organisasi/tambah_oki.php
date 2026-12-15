<?php
$page_title = "Tambah OKI";
$wajib_login = ['admin'];
include __DIR__ . '/../../includes/header.php';

$flash = get_flash();
$old = $_SESSION['old'] ?? [];
unset($_SESSION['old']);
?>

<style>
.pwd-wrap {
    position: relative;
}
.pwd-wrap input {
    padding-right: 44px !important;
}
.pwd-eye {
    position: absolute;
    top: 50%;
    right: 6px;
    transform: translateY(-50%);
    width: 34px;
    height: 34px;
    margin: 0;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: #475569;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.05rem;
    cursor: pointer;
}
.pwd-eye:hover {
    background: #eef2ff;
    color: #1f3a8a;
}
.tambah-oki-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}
.tambah-oki-head h2 {
    margin: 0;
}
</style>

<section>
    <div class="tambah-oki-head">
        <h2>Tambah Data &amp; Akun Login OKI</h2>
        <a href="list.php" class="btn btn-outline">&larr; Kembali</a>
    </div>

    <?php if ($flash): ?>
        <div class="catatan" style="margin: 14px 0; padding: 12px 16px; border-radius: 6px; border: 1px solid #cbd5e1; background: <?php echo ($flash['type'] ?? '') === 'success' ? '#ecfdf5' : '#fef2f2'; ?>;">
            <?php echo e($flash['pesan'] ?? ''); ?>
        </div>
    <?php endif; ?>

    <form method="post" action="proses_tambah_oki.php" style="margin-top: 16px;">
        <?php if (function_exists('csrf_field')) echo csrf_field(); ?>

        <fieldset style="border: 1px solid #d1d5db; border-radius: 8px; padding: 18px; margin-bottom: 18px;">
            <legend style="font-weight: 600; padding: 0 8px;">Data Organisasi OKI</legend>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px;">
                <div>
                    <label for="nama" style="display: block; font-weight: 600; margin-bottom: 5px;">Nama OKI</label>
                    <input type="text" id="nama" name="nama" maxlength="100" value="<?php echo e($old['nama'] ?? ''); ?>" placeholder="Contoh: BEM / HMTI / UKM PP" required style="width: 100%; padding: 9px; border: 1px solid #cbd5e1; border-radius: 6px;">
                </div>

                <div>
                    <label for="jenis" style="display: block; font-weight: 600; margin-bottom: 5px;">Jenis</label>
                    <select id="jenis" name="jenis" required style="width: 100%; padding: 9px; border: 1px solid #cbd5e1; border-radius: 6px;">
                        <option value="">-- Pilih Jenis --</option>
                        <?php foreach ($JENIS_OKI as $j): ?>
                            <option value="<?php echo e($j); ?>" <?php echo ($old['jenis'] ?? '') === $j ? 'selected' : ''; ?>><?php echo e($j); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="kontak" style="display: block; font-weight: 600; margin-bottom: 5px;">Kontak</label>
                    <input type="text" id="kontak" name="kontak" maxlength="20" value="<?php echo e($old['kontak'] ?? ''); ?>" placeholder="Contoh: 081200000001" required style="width: 100%; padding: 9px; border: 1px solid #cbd5e1; border-radius: 6px;">
                </div>

                <div>
                    <label for="status_verifikasi" style="display: block; font-weight: 600; margin-bottom: 5px;">Status Verifikasi</label>
                    <select id="status_verifikasi" name="status_verifikasi" style="width: 100%; padding: 9px; border: 1px solid #cbd5e1; border-radius: 6px;">
                        <option value="terverifikasi" <?php echo ($old['statusVerifikasi'] ?? 'terverifikasi') === 'terverifikasi' ? 'selected' : ''; ?>>terverifikasi</option>
                        <option value="menunggu" <?php echo ($old['statusVerifikasi'] ?? '') === 'menunggu' ? 'selected' : ''; ?>>menunggu</option>
                    </select>
                </div>
            </div>
        </fieldset>

        <fieldset style="border: 1px solid #d1d5db; border-radius: 8px; padding: 18px; margin-bottom: 18px;">
            <legend style="font-weight: 600; padding: 0 8px;">Data Akun Login OKI</legend>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px;">
                <div>
                    <label for="pengurus" style="display: block; font-weight: 600; margin-bottom: 5px;">Nama Pengurus Akun (opsional)</label>
                    <input type="text" id="pengurus" name="pengurus" maxlength="100" value="<?php echo e($old['pengurus'] ?? ''); ?>" placeholder="Default: Perwakilan [Nama OKI]" style="width: 100%; padding: 9px; border: 1px solid #cbd5e1; border-radius: 6px;">
                </div>

                <div>
                    <label for="email" style="display: block; font-weight: 600; margin-bottom: 5px;">Email Login</label>
                    <input type="email" id="email" name="email" maxlength="100" value="<?php echo e($old['email'] ?? ''); ?>" placeholder="Contoh: bem@okipolinema.ac.id" required style="width: 100%; padding: 9px; border: 1px solid #cbd5e1; border-radius: 6px;">
                </div>

                <div>
                    <label for="password" style="display: block; font-weight: 600; margin-bottom: 5px;">Password Awal</label>
                    <div class="pwd-wrap">
                        <input type="password" id="password" name="password" placeholder="Minimal 6 karakter" minlength="6" required style="width: 100%; padding: 9px; border: 1px solid #cbd5e1; border-radius: 6px; margin-top: 0;">
                        <button type="button" class="pwd-eye" id="toggle-pwd-oki" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>
            </div>
        </fieldset>

        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="submit" class="btn" style="margin-top: 0;">Simpan OKI &amp; Akun</button>
            <a href="list.php" class="btn btn-outline">Batal</a>
        </div>
    </form>
</section>

<script>
(function () {
    var btn = document.getElementById('toggle-pwd-oki');
    var inp = document.getElementById('password');
    if (!btn || !inp) return;
    btn.addEventListener('click', function () {
        var tampil = inp.type === 'password';
        inp.type = tampil ? 'text' : 'password';
        btn.setAttribute('aria-pressed', tampil ? 'true' : 'false');
        btn.setAttribute('aria-label', tampil ? 'Sembunyikan password' : 'Tampilkan password');
        btn.setAttribute('title', tampil ? 'Sembunyikan password' : 'Tampilkan password');
        var icon = btn.querySelector('i');
        if (icon) icon.className = tampil ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
})();
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
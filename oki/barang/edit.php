<?php
$page_title = "Ubah Barang";
$wajib_login = ['oki'];
include __DIR__ . '/../../includes/header.php';

$flash = get_flash();
$b = get_barang((int)($_GET['id'] ?? 0));

if (!$b || $b['org'] !== $user['org']) {
    set_flash('error', 'Barang tidak ditemukan.');
    redirect('oki/barang/saya.php');
}

$old = $_SESSION['old'] ?? [];
unset($_SESSION['old']);

$v = fn(string $k, $default) => $old[$k] ?? $default;
?>

<section>
    <h2>Ubah Barang</h2>

    <?php if ($flash): ?>
        <p class="flash flash-<?php echo e($flash['type']); ?>">
            <?php echo e($flash['pesan']); ?>
        </p>
    <?php endif; ?>

    <form method="post" action="proses_edit.php"
          enctype="multipart/form-data">

        <?php echo csrf_field(); ?>

        <input type="hidden" name="id"
               value="<?php echo (int)$b['id']; ?>">

        <label for="kode">Kode Barang</label>
        <input type="text" id="kode" name="kode"
               maxlength="50"
               value="<?php echo e($v('kode', $b['kode'])); ?>"
               required>

        <label for="nama">Nama Barang</label>
        <input type="text" id="nama" name="nama"
               maxlength="100"
               value="<?php echo e($v('nama', $b['nama'])); ?>"
               required>

        <label for="deskripsi">Deskripsi (opsional)</label>
        <textarea id="deskripsi" name="deskripsi"
                  rows="3" maxlength="500"><?php
            echo e($v('deskripsi', $b['deskripsi'] ?? ''));
        ?></textarea>

        <label for="kategori">Kategori</label>
        <select id="kategori" name="kategori" required>
            <?php foreach (daftar_kategori() as $k): ?>
                <option value="<?php echo (int)$k['id']; ?>"
                    <?php echo (string)$v('kategori', $b['kat_id']) ===
                    (string)$k['id'] ? 'selected' : ''; ?>>
                    <?php echo e($k['nama']); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="pj_nama">Nama Penanggung Jawab Barang</label>
        <input type="text" id="pj_nama" name="pj_nama"
               maxlength="100"
               value="<?php echo e($v('pj_nama', $b['pj_nama'])); ?>"
               required>

        <label for="pj_telp">No. Telepon Penanggung Jawab</label>
        <input type="tel" id="pj_telp" name="pj_telp"
               maxlength="20"
               value="<?php echo e($v('pj_telp', $b['pj_telp'])); ?>"
               required>

        <label for="maks">Maksimal Durasi Pinjam (hari)</label>
        <input type="number" id="maks" name="maks"
               min="1"
               value="<?php echo e($v('maks', $b['maks'] ?? '')); ?>"
               required>

        <label for="kondisi">Kondisi</label>
        <select id="kondisi" name="kondisi" required>
            <?php foreach ($KONDISI as $k): ?>
                <option value="<?php echo e($k); ?>"
                    <?php echo $v('kondisi', $b['kondisi']) === $k
                    ? 'selected' : ''; ?>>
                    <?php echo e(ucfirst(str_replace('_', ' ', $k))); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="lokasi">Lokasi Penyimpanan</label>
        <input type="text" id="lokasi" name="lokasi"
               maxlength="150"
               value="<?php echo e($v('lokasi', $b['lokasi'] ?? '')); ?>">

        <label for="foto">Foto Barang (opsional, maks. 2 MB)</label>

        <?php if (!empty($b['foto_url'])): ?>
            <p>Foto saat ini:</p>
            <img
                src="<?php echo e($b['foto_url']); ?>"
                alt="<?php echo e($b['nama']); ?>"
                style="width:200px;height:150px;object-fit:cover;border-radius:8px;"
            >
        <?php endif; ?>

        <input type="file" id="foto" name="foto"
               accept="image/jpeg,image/png,image/webp">

        <div id="preview-container"
             style="display:none;margin-top:10px;">
            <p>Preview Foto Baru:</p>
            <img id="preview-foto" src=""
                 alt="Preview Barang"
                 style="width:200px;height:150px;object-fit:cover;border-radius:8px;">
        </div>

        <div class="edit-aksi" style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 1.25rem;">
            <button type="submit" style="margin: 0; min-height: 42px; flex: 1 1 160px;">Simpan Perubahan</button>
            <a href="saya.php" class="btn btn-hapus" style="margin: 0; min-height: 42px; flex: 1 1 120px; display: inline-flex; align-items: center; justify-content: center; text-align: center;">Batal</a>
        </div>
    </form>
</section>

<script>
document.getElementById('foto').addEventListener('change', function () {
    const file = this.files[0];
    const preview = document.getElementById('preview-foto');
    const container = document.getElementById('preview-container');

    if (!file) {
        container.style.display = 'none';
        return;
    }

    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        alert('Format foto harus JPG, PNG, atau WEBP!');
        this.value = '';
        container.style.display = 'none';
        return;
    }

    if (file.size > 2 * 1024 * 1024) {
        alert('Ukuran foto maksimal 2 MB!');
        this.value = '';
        container.style.display = 'none';
        return;
    }

    preview.src = URL.createObjectURL(file);
    container.style.display = 'block';
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
-- SIPINJAM OKI Polinema - Data demo awal
-- Disinkronkan dengan skema database aktif dan daftar akun demo di login.php.
-- Password seluruh akun demo: "password123"

BEGIN;

TRUNCATE notifikasi, log_status, foto_barang, detail_pengembalian, pengembalian,
         detail_peminjaman, peminjaman, barang, kategori, users, organisasi
    RESTART IDENTITY CASCADE;

INSERT INTO organisasi (id_organisasi, nama_organisasi, jenis_oki, kontak, status_verifikasi) VALUES
    (1, 'BEM',    'LT',  '081200000001', 'terverifikasi'),
    (2, 'HMTI',   'HMJ', '081200000002', 'terverifikasi'),
    (3, 'HME',    'HMJ', '081200000003', 'terverifikasi'),
    (4, 'UKM PP', 'UKM', '081200000004', 'terverifikasi'),
    (5, 'HMS',    'HMJ', '085568123446', 'menunggu');

INSERT INTO users (id_user, id_organisasi, nama, email, password, role) VALUES
    (1, NULL, 'Admin OKI',         'admin@polinema.ac.id',    '$2a$06$FJcRj1orTiIgrvdEgWka9e7BuHIOtZ8zhLp4BExUkCMg4rOmU6vgq', 'admin'),
    (2, 1,    'Perwakilan BEM',    'bem@okipolinema.ac.id',   '$2a$06$8Jp8lEj3rinNTauVf4MEyOzHonOrX8PVRvXdghTalnDJBVgOkcP12', 'oki'),
    (3, 2,    'Perwakilan HMTI',   'hmti@okipolinema.ac.id',  '$2a$06$GH6bjWZ4w2uPbDg9fD6XG.KzW2xDnQMF.kpXEIaQhvwC6KH.cMTZC', 'oki'),
    (4, 3,    'Perwakilan HME',    'hme@okipolinema.ac.id',   '$2a$06$zdFCNt7DTNYFKkc7Sap8E.IVcEnpf2kfv73/JZqEWvo86XlblN8LC', 'oki'),
    (5, 4,    'Perwakilan UKM PP', 'ukmpp@okipolinema.ac.id', '$2a$06$BM1t0iU5atOCUjFvfTNJyOejIJgmeWczDvFhBHMF0vyftRJFLuQ/e', 'oki'),
    (6, 5,    'Perwakilan HMS',    'hms@okipolinema.ac.id',   '$2a$06$mXMkfKoMfoFg4PJKnvWfReOkOASKf9RtpkaZCPCUPKIWEtzQuURHW', 'oki');

INSERT INTO kategori (id_kategori, nama_kategori, deskripsi) VALUES
    (1, 'Elektronik', NULL),
    (2, 'Audio Visual', NULL),
    (3, 'Dokumentasi', NULL),
    (4, 'Perlengkapan Acara', NULL),
    (5, 'Furnitur', NULL);

INSERT INTO barang (id_barang, id_organisasi, id_kategori, kode_barang, nama_barang, deskripsi, nama_penanggung_jawab, no_telp_penanggung_jawab, kondisi, status, lokasi, maks_hari) VALUES
    (1,  1, 4, 'BEM-TND-001',  'Tenda Lipat',       'Tenda lipat ukuran 3x3 meter',                             'Andi Saputra',  '081200000011', 'baik',         'tersedia',     'Sekretariat BEM', 3),
    (2,  1, 4, 'BEM-TND-002',  'Tenda Lipat',       'Tenda lipat ukuran 3x3 meter',                             'Andi Saputra',  '081200000011', 'baik',         'tersedia',     'Sekretariat BEM', 3),
    (3,  1, 5, 'BEM-MJL-001',  'Meja Lipat',        'Meja lipat plastik',                                       'Andi Saputra',  '081200000011', 'baik',         'tersedia',     'Sekretariat BEM', 7),
    (4,  2, 1, 'HMTI-PRY-001', 'Proyektor',         'Proyektor LCD 3500 lumens, port HDMI dan VGA',             'Bella Rahma',   '081200000022', 'baik',         'tersedia',     'Lab HMTI',        3),
    (5,  2, 3, 'HMTI-KAM-001', 'Kamera DSLR',       'Kamera DSLR dengan lensa kit 18-55mm',                     'Bella Rahma',   '081200000022', 'rusak_ringan', 'dipinjam',     'Lab HMTI',        3),
    (6,  2, 3, 'HMTI-TRP-001', 'Tripod',            'Tripod aluminium, tinggi maksimal 160 cm',                 'Bella Rahma',   '081200000022', 'baik',         'dipinjam',     'Lab HMTI',        3),
    (7,  3, 1, 'HME-KBL-001',  'Kabel Roll',        'Terminal kabel roll 10 meter',                             'Citra Lestari', '081200000033', 'baik',         'tersedia',     'Sekretariat HME', 3),
    (8,  3, 1, 'HME-KBL-002',  'Kabel Roll',        'Terminal kabel roll 10 meter',                             'Citra Lestari', '081200000033', 'baik',         'tersedia',     'Sekretariat HME', 3),
    (9,  4, 2, 'PP-SND-001',   'Sound System',      'Sound system portable 2 speaker aktif beserta mixer',      'Dimas Pratama', '081200000044', 'baik',         'dipinjam',     'Ruang UKM PP',    7),
    (10, 4, 2, 'PP-MIC-001',   'Mikrofon Wireless', 'Mikrofon wireless handheld',                               'Dimas Pratama', '081200000044', 'baik',         'dipinjam',     'Ruang UKM PP',    7),
    (11, 4, 2, 'PP-MIC-002',   'Mikrofon Wireless', 'Mikrofon wireless handheld',                               'Dimas Pratama', '081200000044', 'rusak_ringan', 'pemeliharaan', 'Ruang UKM PP',    7);

INSERT INTO foto_barang (id_foto, id_barang, url_foto, is_utama) VALUES
    (1,  1,  'uploads/barang/28bd9491f8de17c0eaeed7643d35e06e.webp', true),
    (2,  2,  'uploads/barang/28bd9491f8de17c0eaeed7643d35e06e.webp', true),
    (3,  3,  'uploads/barang/1e34d2c1ad377cff4d501f1e367a0640.webp', true),
    (4,  4,  'uploads/barang/3ad4cbf5ee7c020b023d5f1e3dce8d94.webp', true),
    (5,  5,  'uploads/barang/kamera-dslr.jpg',                       true),
    (6,  6,  'uploads/barang/tripod.jpg',                            true),
    (7,  7,  'uploads/barang/kabel-roll.jpg',                        true),
    (8,  8,  'uploads/barang/kabel-roll.jpg',                        true),
    (9,  9,  'uploads/barang/84a1aba29200e453832214315055589f.jpg',  true),
    (10, 10, 'uploads/barang/1d4e2c051305dcdee81570f27e2bfbfa.jpg',  true),
    (11, 11, 'uploads/barang/1d4e2c051305dcdee81570f27e2bfbfa.jpg',  true);

INSERT INTO peminjaman (id_peminjaman, id_user_peminjam, id_organisasi_pemilik, nama_penanggung_jawab, no_telp_penanggung_jawab, tgl_pengajuan, tgl_pinjam, tgl_kembali, keperluan, catatan, status) VALUES
    (1, 3, 1, 'Eko Wijaya',   '081300000001', '2026-10-28 01:00:00+00', '2026-11-01', '2026-11-03', 'Bazar Kampus',             NULL,                         'selesai'),
    (2, 2, 2, 'Fajar Nugroho','081300000002', '2026-10-12 06:30:00+00', '2026-10-14', '2026-10-16', 'Dokumentasi Dies Natalis', 'Mohon dijaga kebersihan lensa','selesai'),
    (3, 4, 4, 'Gita Anjani',  '081300000003', '2026-12-01 02:00:00+00', '2026-12-03', '2026-12-08', 'Pentas Seni',              NULL,                         'dipinjam'),
    (4, 5, 1, 'Hadi Santoso', '081300000004', '2026-12-04 03:15:00+00', '2026-12-10', '2026-12-12', 'Pelatihan Kepemimpinan',   NULL,                         'menunggu'),
    (5, 3, 3, 'Eko Wijaya',   '081300000001', '2026-11-28 04:00:00+00', '2026-12-01', '2026-12-02', 'Seminar Nasional',         NULL,                         'ditolak');

INSERT INTO detail_peminjaman (id_detail, id_peminjaman, id_barang, id_organisasi_pemilik, status_persetujuan, alasan_penolakan, kondisi_keluar) VALUES
    (1, 1, 1,  1, 'disetujui', NULL, 'baik'),
    (2, 1, 2,  1, 'disetujui', NULL, 'baik'),
    (3, 2, 5,  2, 'disetujui', NULL, 'baik'),
    (4, 2, 6,  2, 'disetujui', NULL, 'baik'),
    (5, 3, 9,  4, 'disetujui', NULL, 'baik'),
    (6, 3, 10, 4, 'disetujui', NULL, 'baik'),
    (7, 3, 11, 4, 'ditolak',   'Mikrofon sedang dalam perbaikan', NULL),
    (8, 4, 3,  1, 'menunggu',  NULL, NULL),
    (9, 5, 7,  3, 'ditolak',   'Kabel roll dipakai untuk kegiatan internal HME', NULL);

INSERT INTO pengembalian (id_pengembalian, id_peminjaman, id_user_peminjam, id_user_penerima, tgl_pengembalian) VALUES
    (1, 1, 3, 2, '2026-11-03 03:00:00+00'),
    (2, 2, 2, 3, '2026-10-16 02:00:00+00'),
    (3, 2, 2, 3, '2026-10-17 07:00:00+00');

INSERT INTO detail_pengembalian (id_detail_pengembalian, id_pengembalian, id_peminjaman, id_detail, kondisi_kembali, catatan_kerusakan) VALUES
    (1, 1, 1, 1, 'baik',         NULL),
    (2, 1, 1, 2, 'baik',         NULL),
    (3, 2, 2, 4, 'baik',         NULL),
    (4, 3, 2, 3, 'rusak_ringan', 'Lensa tergores tipis');

INSERT INTO log_status (id_log, id_peminjaman, id_user, status_sebelumnya, status_baru, keterangan, created_at) VALUES
    (1,  1, 3, NULL,        'menunggu',  'Pengajuan dibuat',        '2026-10-28 01:00:00+00'),
    (2,  1, 2, 'menunggu',  'disetujui', NULL,                      '2026-10-29 02:00:00+00'),
    (3,  1, 2, 'disetujui', 'dipinjam',  'Barang diserahkan',       '2026-11-01 01:30:00+00'),
    (4,  1, 2, 'dipinjam',  'selesai',   'Semua barang dikembalikan','2026-11-03 03:00:00+00'),
    (5,  3, 4, NULL,        'menunggu',  'Pengajuan dibuat',        '2026-12-01 02:00:00+00'),
    (6,  3, 5, 'menunggu',  'disetujui', '1 barang ditolak',        '2026-12-02 03:00:00+00'),
    (7,  3, 5, 'disetujui', 'dipinjam',  'Barang diserahkan',       '2026-12-03 01:00:00+00'),
    (8,  4, 5, NULL,        'menunggu',  'Pengajuan dibuat',        '2026-12-04 03:15:00+00'),
    (9,  5, 3, NULL,        'menunggu',  'Pengajuan dibuat',        '2026-11-28 04:00:00+00'),
    (10, 5, 4, 'menunggu',  'ditolak',   NULL,                      '2026-11-29 02:00:00+00');

INSERT INTO notifikasi (id_notifikasi, id_user, id_peminjaman, judul, pesan, is_read) VALUES
    (1, 2, 4, 'Pengajuan baru',       'UKM PP (Hadi Santoso) mengajukan peminjaman Meja Lipat.', true),
    (2, 4, 3, 'Peminjaman disetujui', 'Pengajuan Pentas Seni disetujui, 1 barang ditolak.', true),
    (3, 3, 5, 'Peminjaman ditolak',   'Pengajuan Seminar Nasional ditolak oleh HME.', true),
    (4, 2, 1, 'Pengembalian diterima','Semua barang pada peminjaman Bazar Kampus sudah kembali.', true);

SELECT setval(pg_get_serial_sequence('organisasi',          'id_organisasi'),          (SELECT COALESCE(MAX(id_organisasi), 1) FROM organisasi));
SELECT setval(pg_get_serial_sequence('users',               'id_user'),                (SELECT COALESCE(MAX(id_user), 1) FROM users));
SELECT setval(pg_get_serial_sequence('kategori',            'id_kategori'),            (SELECT COALESCE(MAX(id_kategori), 1) FROM kategori));
SELECT setval(pg_get_serial_sequence('barang',              'id_barang'),              (SELECT COALESCE(MAX(id_barang), 1) FROM barang));
SELECT setval(pg_get_serial_sequence('foto_barang',         'id_foto'),                (SELECT COALESCE(MAX(id_foto), 1) FROM foto_barang));
SELECT setval(pg_get_serial_sequence('peminjaman',          'id_peminjaman'),          (SELECT COALESCE(MAX(id_peminjaman), 1) FROM peminjaman));
SELECT setval(pg_get_serial_sequence('detail_peminjaman',   'id_detail'),              (SELECT COALESCE(MAX(id_detail), 1) FROM detail_peminjaman));
SELECT setval(pg_get_serial_sequence('pengembalian',        'id_pengembalian'),        (SELECT COALESCE(MAX(id_pengembalian), 1) FROM pengembalian));
SELECT setval(pg_get_serial_sequence('detail_pengembalian', 'id_detail_pengembalian'), (SELECT COALESCE(MAX(id_detail_pengembalian), 1) FROM detail_pengembalian));
SELECT setval(pg_get_serial_sequence('log_status',          'id_log'),                 (SELECT COALESCE(MAX(id_log), 1) FROM log_status));
SELECT setval(pg_get_serial_sequence('notifikasi',          'id_notifikasi'),          (SELECT COALESCE(MAX(id_notifikasi), 1) FROM notifikasi));

COMMIT;


<?php

// ==========================================
// KONFIGURASI HALAMAN
// ==========================================

$page_title = "Beranda";
$page_css = "assets/css/beranda.css";

// Memanggil konfigurasi dan data
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/data.php';

// Memanggil header
include __DIR__ . '/includes/header.php';

?>

<!-- ======================================
     KONTEN UTAMA BERANDA
====================================== -->

<main class="home-page">

    <!-- HERO SECTION -->
    <section class="home-hero">

        <div class="hero-content">

            <span class="hero-label">
                SIPINJAM OKI POLINEMA
            </span>

            <h2>
                Selamat Datang di Sistem Peminjaman Barang OKI Polinema
            </h2>

            <p>
                Platform peminjaman barang antar Organisasi
                Kemahasiswaan untuk mempermudah pengelolaan
                inventaris, pencarian barang, dan proses
                peminjaman secara terstruktur.
            </p>

            <div class="hero-buttons">

                <a href="katalog/list.php"
                   class="home-btn home-btn-primary">
                    Lihat Katalog Barang
                    <span>&rarr;</span>
                </a>

                <a href="login.php"
                   class="home-btn home-btn-outline">
                    Login ke Sistem
                </a>

            </div>

        </div>

        <!-- ILUSTRASI -->
        <div class="hero-visual">

            <div class="visual-card">

                <div class="visual-icon">
                    📦
                </div>

                <strong>
                    Kelola Peminjaman
                </strong>

                <span>
                    Lebih mudah dan terorganisir
                </span>

            </div>

        </div>

    </section>


    <!-- FITUR SIPINJAM -->
    <section class="home-section">

        <div class="home-section-heading">

            <h3>
                Layanan SIPINJAM
            </h3>

            <p>
                Berbagai kemudahan dalam pengelolaan dan
                peminjaman inventaris antar OKI Polinema.
            </p>

        </div>


        <div class="home-features">

            <!-- FITUR 1 -->
            <article class="home-feature">

                <div class="feature-icon">
                    📋
                </div>

                <h4>
                    Katalog Barang
                </h4>

                <p>
                    Temukan berbagai barang inventaris dari
                    organisasi kemahasiswaan yang tersedia
                    untuk dipinjam.
                </p>

            </article>


            <!-- FITUR 2 -->
            <article class="home-feature">

                <div class="feature-icon">
                    🤝
                </div>

                <h4>
                    Peminjaman Barang
                </h4>

                <p>
                    Ajukan peminjaman barang dengan proses
                    yang lebih terstruktur dan mudah dipantau.
                </p>

            </article>


            <!-- FITUR 3 -->
            <article class="home-feature">

                <div class="feature-icon">
                    📊
                </div>

                <h4>
                    Monitoring Peminjaman
                </h4>

                <p>
                    Pantau status pengajuan, jadwal peminjaman,
                    dan riwayat transaksi melalui sistem.
                </p>

            </article>

        </div>

    </section>


    <!-- INFORMASI LOGIN -->
    <section class="home-information">

        <div class="information-content">

            <h4>
                Mulai Gunakan SIPINJAM OKI
            </h4>

            <p>
                Masuk ke akun organisasi Anda untuk menikmati
                layanan peminjaman barang.
            </p>

        </div>

        <a href="login.php">
            Masuk Sekarang &rarr;
        </a>

    </section>

</main>


<!-- ======================================
     FOOTER
====================================== -->

<?php include __DIR__ . '/includes/footer.php'; ?>

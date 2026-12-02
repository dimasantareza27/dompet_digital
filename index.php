<?php
// Memuat file konfigurasi utama (koneksi database, session, dan variabel dasar seperti $base_path)
require_once 'config.php';

// Mengecek apakah user sudah login (ditandai dengan adanya 'user_id' di session)
if (isset($_SESSION['user_id'])) {
    // Jika rolenya 'admin', arahkan ke halaman dashboard admin
    if ($_SESSION['role'] === 'admin') {
        header("Location: {$base_path}/admin/dashboard.php");
    } else {
        // Jika bukan admin (misalnya mahasiswa), arahkan ke halaman dashboard mahasiswa
        header("Location: {$base_path}/mahasiswa/dashboard.php");
    }
} else {
    // Jika belum login, arahkan ke halaman login
    header("Location: {$base_path}/login.php");
}
// Menghentikan eksekusi skrip setelah perintah redirect dikirim
exit;
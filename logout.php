<?php
// Memuat file konfigurasi utama (koneksi database, session, dan variabel dasar seperti $base_path)
require_once 'config.php';
// Menghapus/mengakhiri seluruh data session pengguna yang sedang aktif (proses logout)
session_destroy();
// Mengarahkan pengguna kembali ke halaman login setelah logout
header("Location: {$base_path}/login.php");
// Menghentikan eksekusi skrip agar kode di bawahnya tidak dijalankan
exit;
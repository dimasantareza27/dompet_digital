<?php
// Memuat file konfigurasi utama (koneksi database, session, dll.)
require_once '../config.php';
// Memastikan pengguna sudah login dan memiliki hak akses sebagai 'mahasiswa'
cek_login('mahasiswa');

// Mengambil ID pengguna yang sedang login lalu memastikannya bertipe integer
$userId = (int) $_SESSION['user_id'];
// Menyiapkan variabel untuk pesan notifikasi sukses dan pesan error
$pesan = '';
$error = '';
// Menyiapkan nilai awal kosong untuk isian form tambah/edit target
$form = [
    'id' => '',
    'nama_target' => '',
    'target_nominal' => '',
    'tenggat_tanggal' => '',
];

// Daftar pesan sukses yang boleh ditampilkan berdasarkan parameter di URL (?pesan=...)
$pesanValid = [
    'ditambahkan' => 'Target tabungan berhasil ditambahkan.',
    'diperbarui' => 'Target tabungan berhasil diperbarui.',
    'dihapus' => 'Target tabungan berhasil dihapus.',
    'setoran' => 'Setoran berhasil ditambahkan.',
];
// Mengambil nilai parameter 'pesan' dari URL jika ada, kalau tidak ada isinya string kosong
$pesanQuery = $_GET['pesan'] ?? '';
// Jika parameter 'pesan' berupa teks dan terdaftar di $pesanValid, simpan teks pesannya
if (is_string($pesanQuery) && isset($pesanValid[$pesanQuery])) {
    $pesan = $pesanValid[$pesanQuery];
}

// Mengecek apakah ada permintaan hapus target lewat URL (?hapus=...)
if (isset($_GET['hapus'])) {
    // Memastikan nilai 'hapus' berupa string angka bulat valid, jika bukan maka bernilai false
    $idHapus = is_string($_GET['hapus'])
        ? filter_var($_GET['hapus'], FILTER_VALIDATE_INT)
        : false;
    // Jika ID tidak valid atau kurang dari 1, tampilkan pesan error
    if ($idHapus === false || $idHapus < 1) {
        $error = 'Target yang akan dihapus tidak valid.';
    } else {
        // Menyiapkan query hapus data sesuai ID target dan ID pemilik akun
        $stmt = mysqli_prepare(
            $koneksi,
            'DELETE FROM target_tabungan WHERE id = ? AND user_id = ?'
        );
        // Mengikat parameter ke query ('ii' artinya dua integer: $idHapus dan $userId)
        mysqli_stmt_bind_param($stmt, 'ii', $idHapus, $userId);
        // Menjalankan query hapus ke database
        mysqli_stmt_execute($stmt);
        // Mengecek apakah ada baris data yang benar-benar terhapus
        $berhasilDihapus = mysqli_stmt_affected_rows($stmt) > 0;
        // Menutup statement query
        mysqli_stmt_close($stmt);

        // Jika berhasil dihapus, alihkan halaman ke tabungan.php sambil membawa pesan sukses
        if ($berhasilDihapus) {
            header('Location: tabungan.php?pesan=dihapus');
            exit;
        }

        // Jika tidak ada data terhapus (mungkin sudah tidak ada atau bukan milik user ini)
        $error = 'Target tidak ditemukan atau bukan milik akun Anda.';
    }
}

// Mengecek apakah form dikirim menggunakan metode POST (tambah, edit, atau setor)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Mengambil jenis aksi yang dikirim dari input tersembunyi 'aksi'
    $aksiInput = $_POST['aksi'] ?? '';
    // Mengambil ID target dari input tersembunyi 'id'
    $idInput = $_POST['id'] ?? '';

    // Pastikan 'aksi' dan 'id' bertipe string
    if (!is_string($aksiInput) || !is_string($idInput)) {
        $error = 'Data permintaan tidak valid.';
    } elseif ($aksiInput === 'setoran') {
        // Jika aksinya adalah menambah setoran ke target tabungan
        $idTarget = filter_var($idInput, FILTER_VALIDATE_INT);
        $nominalInput = $_POST['nominal_setoran'] ?? '';

        // Validasi ID target dan tipe data nominal setoran
        if ($idTarget === false || $idTarget < 1 || !is_string($nominalInput)) {
            $error = 'Data setoran tidak valid.';
        } elseif (!preg_match('/\A\d{1,13}(?:\.\d{1,2})?\z/', $nominalInput) || (float) $nominalInput < 1) {
            // Validasi format angka: maksimal 13 digit depan, maksimal 2 angka di belakang koma, dan minimal 1
            $error = 'Nominal setoran harus minimal 1 dan maksimal memiliki dua angka desimal.';
        } else {
            // Menyiapkan query update untuk menambah nominal terkumpul dan otomatis ubah status jadi 'tercapai' jika sudah cukup
            $stmt = mysqli_prepare(
                $koneksi,
                "UPDATE target_tabungan
                 SET status = IF(terkumpul_nominal + ? >= target_nominal, 'tercapai', 'berjalan'),
                     terkumpul_nominal = terkumpul_nominal + ?
                 WHERE id = ? AND user_id = ? AND status = 'berjalan'"
            );
            // Mengikat parameter ('ssii': dua string nominal, dua integer ID target dan user)
            mysqli_stmt_bind_param(
                $stmt,
                'ssii',
                $nominalInput,
                $nominalInput,
                $idTarget,
                $userId
            );
            // Menjalankan query update
            mysqli_stmt_execute($stmt);
            // Mengecek apakah proses update setoran berhasil
            $berhasilSetor = mysqli_stmt_affected_rows($stmt) > 0;
            mysqli_stmt_close($stmt);

            // Jika berhasil setor, redirect ke tabungan.php dengan pesan sukses setoran
            if ($berhasilSetor) {
                header('Location: tabungan.php?pesan=setoran');
                exit;
            }

            // Jika gagal (misalnya target tidak ditemukan, bukan milik user, atau statusnya sudah 'tercapai')
            $error = 'Target tidak ditemukan, bukan milik akun Anda, atau sudah tercapai.';
        }
    } elseif ($aksiInput === 'tambah' || $aksiInput === 'edit') {
        // Jika aksinya adalah menambah target baru atau mengedit target yang sudah ada
        $namaInput = $_POST['nama_target'] ?? '';
        $targetInput = $_POST['target_nominal'] ?? '';
        $tenggatInput = $_POST['tenggat_tanggal'] ?? '';
        // Menyimpan input ke array $form agar tetap tampil jika terjadi error validasi
        $form = [
            'id' => $idInput,
            'nama_target' => is_string($namaInput) ? trim($namaInput) : '',
            'target_nominal' => is_string($targetInput) ? trim($targetInput) : '',
            'tenggat_tanggal' => is_string($tenggatInput) ? $tenggatInput : '',
        ];

        // Memastikan semua input bertipe string
        if (!is_string($namaInput) || !is_string($targetInput) || !is_string($tenggatInput)) {
            $error = 'Data target tidak valid.';
        } elseif ($form['nama_target'] === '' || strlen($form['nama_target']) > 100) {
            // Nama target tidak boleh kosong dan tidak boleh lebih dari 100 karakter
            $error = 'Nama target wajib diisi dan maksimal 100 karakter.';
        } elseif (
            !preg_match('/\A\d{1,13}(?:\.\d{1,2})?\z/', $form['target_nominal'])
            || (float) $form['target_nominal'] < 1
        ) {
            // Target nominal minimal 1 dan maksimal 2 angka desimal
            $error = 'Target nominal harus minimal 1 dan maksimal memiliki dua angka desimal.';
        } else {
            // Secara default tenggat tanggal bernilai null (kosong/opsional)
            $tenggat = null;
            // Jika pengguna mengisi tanggal tenggat, cek apakah format tanggalnya valid (YYYY-MM-DD)
            if ($form['tenggat_tanggal'] !== '') {
                $tanggalObj = DateTime::createFromFormat('!Y-m-d', $form['tenggat_tanggal']);
                if (!$tanggalObj || $tanggalObj->format('Y-m-d') !== $form['tenggat_tanggal']) {
                    $error = 'Tanggal tenggat tidak valid.';
                } else {
                    $tenggat = $form['tenggat_tanggal'];
                }
            }
        }

        // Jika tidak ada error dan aksinya 'tambah', simpan target baru ke database
        if ($error === '' && $aksiInput === 'tambah') {
            $stmt = mysqli_prepare(
                $koneksi,
                "INSERT INTO target_tabungan (user_id, nama_target, target_nominal, tenggat_tanggal)
                 VALUES (?, ?, ?, ?)"
            );
            // Mengikat parameter ('isss': integer userId, string nama, string target, string/null tenggat)
            mysqli_stmt_bind_param(
                $stmt,
                'isss',
                $userId,
                $form['nama_target'],
                $form['target_nominal'],
                $tenggat
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            // Redirect ke tabungan.php dengan pesan sukses ditambahkan
            header('Location: tabungan.php?pesan=ditambahkan');
            exit;
        }

        // Jika tidak ada error dan aksinya 'edit', perbarui data target yang dipilih
        if ($error === '' && $aksiInput === 'edit') {
            $idTarget = filter_var($idInput, FILTER_VALIDATE_INT);
            if ($idTarget === false || $idTarget < 1) {
                $error = 'Target yang akan diperbarui tidak valid.';
            } else {
                // Cek dulu apakah target dengan ID tersebut ada dan memang milik pengguna ini
                $stmt = mysqli_prepare(
                    $koneksi,
                    'SELECT id FROM target_tabungan WHERE id = ? AND user_id = ?'
                );
                mysqli_stmt_bind_param($stmt, 'ii', $idTarget, $userId);
                mysqli_stmt_execute($stmt);
                $targetDitemukan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                // Jika target ditemukan, lakukan update data dan sesuaikan statusnya
                if ($targetDitemukan) {
                    $stmt = mysqli_prepare(
                        $koneksi,
                        'UPDATE target_tabungan
                         SET status = IF(terkumpul_nominal >= ?, \'tercapai\', \'berjalan\'),
                             nama_target = ?, target_nominal = ?, tenggat_tanggal = ?
                         WHERE id = ? AND user_id = ?'
                    );
                    mysqli_stmt_bind_param(
                        $stmt,
                        'ssssii',
                        $form['target_nominal'],
                        $form['nama_target'],
                        $form['target_nominal'],
                        $tenggat,
                        $idTarget,
                        $userId
                    );
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    // Redirect ke tabungan.php dengan pesan sukses diperbarui
                    header('Location: tabungan.php?pesan=diperbarui');
                    exit;
                }

                $error = 'Target tidak ditemukan atau bukan milik akun Anda.';
            }
        }
    } else {
        // Jika nilai 'aksi' bukan 'setoran', 'tambah', atau 'edit'
        $error = 'Aksi tidak dikenali.';
    }
}

// Jika halaman dibuka lewat GET (bukan POST) dan ada parameter ?edit=..., muat data target ke dalam form
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    $idEdit = is_string($_GET['edit'])
        ? filter_var($_GET['edit'], FILTER_VALIDATE_INT)
        : false;
    if ($idEdit === false || $idEdit < 1) {
        $error = 'Target yang akan diedit tidak valid.';
    } else {
        // Mengambil data target yang akan diedit milik pengguna saat ini
        $stmt = mysqli_prepare(
            $koneksi,
            'SELECT id, nama_target, target_nominal, tenggat_tanggal
             FROM target_tabungan
             WHERE id = ? AND user_id = ?'
        );
        mysqli_stmt_bind_param($stmt, 'ii', $idEdit, $userId);
        mysqli_stmt_execute($stmt);
        $targetEdit = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$targetEdit) {
            $error = 'Target tidak ditemukan atau bukan milik akun Anda.';
        } else {
            // Mengisi array $form dengan data target lama agar muncul di kolom input form
            $form = [
                'id' => (string) $targetEdit['id'],
                'nama_target' => $targetEdit['nama_target'],
                'target_nominal' => (string) $targetEdit['target_nominal'],
                'tenggat_tanggal' => $targetEdit['tenggat_tanggal'] ?? '',
            ];
        }
    }
}

// Mengambil seluruh daftar target tabungan milik pengguna untuk ditampilkan di halaman, diurutkan dari terbaru
$stmt = mysqli_prepare(
    $koneksi,
    'SELECT id, nama_target, target_nominal, terkumpul_nominal, tenggat_tanggal, status
     FROM target_tabungan
     WHERE user_id = ?
     ORDER BY id DESC'
);
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$targetList = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <!-- Pengaturan karakter dan tampilan responsif di layar HP/desktop -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Target Tabungan - Keuangan Mahasiswa</title>
    <!-- Memuat font Google dan ikon Material Symbols -->
    <link
        href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;700&amp;family=Plus+Jakarta+Sans:wght@400;500;600;700&amp;family=Space+Mono:wght@400;700&amp;display=swap"
        rel="stylesheet">
    <link
        href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=block"
        rel="stylesheet">
    <!-- Memuat file CSS utama aplikasi -->
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body>
    <div class="page-shell nb-grid-bg">
        <div class="page-container">

            <!-- Top Navigation Bar (Shared Shell) / Menu navigasi bagian atas -->
            <header class="top-header nb-shadow-lg">
                <!-- Logo dan nama aplikasi yang mengarah ke dashboard -->
                <a href="dashboard.php" class="brand-link">
                    <div class="brand-icon nb-shadow-sm">
                        <span class="material-symbols-outlined icon-22" aria-hidden="true">account_balance_wallet</span>
                    </div>
                    <div class="brand-text">
                        <span class="font-headline text-headline-md leading-none">KEUANGAN.MHS</span>
                        <span class="font-label text-label-sm uppercase text-muted">PORTAL MAHASISWA</span>
                    </div>
                </a>

                <!-- Daftar menu halaman utama -->
                <nav aria-label="Navigasi utama" class="main-nav">
                    <a href="dashboard.php" class="nav-link font-label text-label-lg">
                        <span class="font-label text-label-lg">Dashboard</span>
                    </a>
                    <a href="transaksi.php" class="nav-link font-label text-label-lg">
                        <span class="font-label text-label-lg">Transaksi</span>
                    </a>
                    <a href="budget.php" class="nav-link font-label text-label-lg">
                        <span class="font-label text-label-lg">Budget</span>
                    </a>
                    <!-- Menu Target Tabungan ditandai aktif karena sedang berada di halaman ini -->
                    <a href="tabungan.php" aria-current="page" class="nav-link nav-link--active font-label text-label-lg">
                        <span class="font-label text-label-lg">Target Tabungan</span>
                    </a>
                    <a href="laporan.php" class="nav-link font-label text-label-lg">
                        <span class="font-label text-label-lg">Laporan</span>
                    </a>
                </nav>

                <!-- Tombol keluar akun -->
                <div class="header-actions">
                    <a href="../logout.php" class="btn btn--card nb-shadow nb-press font-label text-label-lg">
                        <span class="material-symbols-outlined icon-18" aria-hidden="true">logout</span>
                        <span class="font-label text-label-lg">Keluar</span>
                    </a>
                </div>
            </header>

            <!-- Judul utama halaman -->
            <h1 class="font-display text-display-responsive">Target Tabungan</h1>

            <!-- Toast / Alerts: Menampilkan pesan notifikasi sukses atau pesan error jika ada -->
            <?php if ($pesan !== ''): ?>
                <div role="status" class="toast-item toast-fixed nb-shadow bg-secondary" style="display:flex; align-items:center; gap:8px;">
                    <span class="material-symbols-outlined icon-18" aria-hidden="true">check_circle</span>
                    <span class="font-label text-label-lg"><?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div role="alert" class="toast-item toast-fixed nb-shadow bg-error" style="display:flex; align-items:center; gap:8px;">
                    <span class="material-symbols-outlined icon-18" aria-hidden="true">error</span>
                    <span class="font-label text-label-lg"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <!-- Form Tambah / Edit Target -->
            <section class="panel-card nb-shadow-lg">
                <header class="panel-header-lime">
                    <!-- Judul form berubah sesuai apakah sedang menambah target baru atau mengedit -->
                    <h2 class="font-headline text-headline-md">
                        <?= $form['id'] === '' ? 'Tambah Target Baru' : 'Edit Target Tabungan' ?>
                    </h2>
                </header>

                <!-- Formulir pengiriman data target ke tabungan.php -->
                <form class="target-form" method="post" action="tabungan.php">
                    <!-- Penanda aksi: 'tambah' jika id kosong, 'edit' jika id sudah terisi -->
                    <input type="hidden" name="aksi" value="<?= $form['id'] === '' ? 'tambah' : 'edit' ?>">
                    <!-- Menyimpan ID target saat mode edit -->
                    <input type="hidden" name="id" value="<?= htmlspecialchars($form['id'], ENT_QUOTES, 'UTF-8') ?>">

                    <!-- Input nama target tabungan -->
                    <div class="col-md-5 form-field">
                        <label for="nama_target" class="font-label text-label-lg">Nama Target</label>
                        <input
                            id="nama_target"
                            name="nama_target"
                            type="text"
                            maxlength="100"
                            placeholder="Contoh: Laptop Kuliah Baru"
                            value="<?= htmlspecialchars($form['nama_target'], ENT_QUOTES, 'UTF-8') ?>"
                            required
                            class="form-control nb-shadow-sm font-body text-body-md"
                        >
                    </div>

                    <!-- Input nominal target dalam Rupiah -->
                    <div class="col-md-3 form-field">
                        <label for="target_nominal" class="font-label text-label-lg">Target Nominal (Rp)</label>
                        <input
                            id="target_nominal"
                            name="target_nominal"
                            type="number"
                            min="1"
                            step="0.01"
                            placeholder="12000000"
                            value="<?= htmlspecialchars($form['target_nominal'], ENT_QUOTES, 'UTF-8') ?>"
                            required
                            class="form-control nb-shadow-sm font-body text-body-md tabular-nums"
                        >
                    </div>

                    <!-- Input tanggal tenggat (boleh dikosongkan) -->
                    <div class="col-md-2 form-field">
                        <label for="tenggat_tanggal" class="font-label text-label-lg">Tenggat (Opsional)</label>
                        <input
                            id="tenggat_tanggal"
                            name="tenggat_tanggal"
                            type="date"
                            value="<?= htmlspecialchars($form['tenggat_tanggal'], ENT_QUOTES, 'UTF-8') ?>"
                            class="form-control nb-shadow-sm font-body text-body-md"
                        >
                    </div>

                    <!-- Tombol Batal (muncul saat edit) dan tombol submit form -->
                    <div class="col-md-2" style="display:flex; flex-direction:column; gap:6px;">
                        <?php if ($form['id'] !== ''): ?>
                            <a href="tabungan.php" class="btn btn--card nb-shadow-sm nb-press font-label text-label-sm" style="text-align:center;">Batal</a>
                        <?php endif; ?>
                        <button type="submit" class="btn btn--full btn--primary nb-shadow nb-press font-label text-label-lg">
                            <span class="font-label text-label-lg"><?= $form['id'] === '' ? 'Tambah Target' : 'Simpan' ?></span>
                        </button>
                    </div>
                </form>
            </section>

            <!-- Daftar Target Tabungan -->
            <section aria-label="Daftar target tabungan">
                <!-- Jika belum ada target tabungan sama sekali, tampilkan kartu kosong -->
                <?php if (!$targetList): ?>
                    <div class="empty-state-card nb-shadow-lg" style="background-color: var(--light-surface-card); border: 2px solid var(--outline); border-radius: var(--radius-md); padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; gap: 12px;">
                        <span class="material-symbols-outlined icon-32 text-muted" aria-hidden="true" style="font-size: 48px;">savings</span>
                        <h2 class="font-headline text-headline-md">Belum ada target tabungan.</h2>
                        <p class="font-body text-body-md text-muted">Gunakan formulir di atas untuk menambahkan target tabungan pertama Anda.</p>
                    </div>
                <?php else: ?>
                    <!-- Jika ada target tabungan, tampilkan satu per satu dalam bentuk kartu -->
                    <div style="display: flex; flex-direction: column; gap: 20px;">
                        <?php foreach ($targetList as $target): ?>
                            <?php
                            // Menghitung nilai target, uang terkumpul, sisa yang dibutuhkan, dan persentase progres
                            $targetNominal = (float) $target['target_nominal'];
                            $terkumpul = (float) $target['terkumpul_nominal'];
                            $sisa = max(0, $targetNominal - $terkumpul);
                            $persentase = $targetNominal > 0
                                ? min(100, max(0, ($terkumpul / $targetNominal) * 100))
                                : 0;
                            // Menentukan label status yang ramah dibaca
                            $statusTampil = $target['status'] === 'tercapai' ? 'Tercapai' : 'Berjalan';
                            ?>
                            <article class="panel-card nb-shadow-lg">
                                <!-- Header kartu: nama target, status, serta tombol Edit dan Hapus -->
                                <header class="panel-header-beige" style="display: flex; align-items: center; justify-content: space-between;">
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <h2 class="font-headline text-headline-md"><?= htmlspecialchars($target['nama_target'], ENT_QUOTES, 'UTF-8') ?></h2>
                                        <span class="badge-status font-label text-label-sm uppercase <?= $target['status'] === 'tercapai' ? 'bg-secondary' : 'bg-primary' ?>">
                                            <?= htmlspecialchars($statusTampil, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </div>
                                    <div style="display: inline-flex; gap: 8px;">
                                        <a href="tabungan.php?edit=<?= (int) $target['id'] ?>" class="btn btn--card nb-shadow-sm nb-press font-label text-label-sm" style="min-height: 36px; padding: 4px 12px;">Edit</a>
                                        <a
                                            href="tabungan.php?hapus=<?= (int) $target['id'] ?>"
                                            onclick="return confirm('Yakin ingin menghapus data ini?')"
                                            class="btn btn--error nb-shadow-sm nb-press font-label text-label-sm"
                                            style="min-height: 36px; padding: 4px 12px;"
                                        >Hapus</a>
                                    </div>
                                </header>

                                <!-- Isi kartu: ringkasan nominal, progress bar, dan form setor -->
                                <div style="padding: 24px; display: flex; flex-direction: column; gap: 20px;">
                                    <!-- Kotak statistik target, terkumpul, dan sisa -->
                                    <div class="stat-grid">
                                        <div class="stat-box">
                                            <span class="font-label text-label-sm uppercase text-muted">TARGET NOMINAL</span>
                                            <span class="font-headline text-headline-md tabular-nums"><?= format_rupiah($target['target_nominal']) ?></span>
                                        </div>
                                        <div class="stat-box">
                                            <span class="font-label text-label-sm uppercase text-muted">TERKUMPUL</span>
                                            <span class="font-headline text-headline-md tabular-nums"><?= format_rupiah($target['terkumpul_nominal']) ?></span>
                                        </div>
                                        <div class="stat-box">
                                            <span class="font-label text-label-sm uppercase text-muted">SISA</span>
                                            <span class="font-headline text-headline-md tabular-nums"><?= format_rupiah($sisa) ?></span>
                                        </div>
                                    </div>

                                    <!-- Bagian persentase kemajuan, tenggat tanggal, dan bilah progress -->
                                    <div class="progress-section">
                                        <div class="progress-header">
                                            <span class="font-headline text-title-md">Progress: <?= round($persentase, 2) ?>%</span>
                                            <?php if ($target['tenggat_tanggal'] !== null): ?>
                                                <span class="font-label text-label-sm uppercase text-muted">Tenggat: <?= htmlspecialchars($target['tenggat_tanggal'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div role="progressbar" aria-label="Progress <?= htmlspecialchars($target['nama_target'], ENT_QUOTES, 'UTF-8') ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= round($persentase, 2) ?>" class="progress-track">
                                            <div class="progress-fill <?= $target['status'] === 'tercapai' ? 'bg-secondary' : 'bg-primary' ?>" style="width: <?= round($persentase, 2) ?>%;"></div>
                                        </div>
                                    </div>

                                    <!-- Form tambah setoran hanya muncul jika target masih berstatus 'berjalan' -->
                                    <?php if ($target['status'] === 'berjalan'): ?>
                                        <div style="padding-top: 16px; border-top: 2px solid var(--outline);">
                                            <form method="post" action="tabungan.php" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center;">
                                                <!-- Menandai bahwa form ini untuk aksi 'setoran' pada ID target ini -->
                                                <input type="hidden" name="aksi" value="setoran">
                                                <input type="hidden" name="id" value="<?= (int) $target['id'] ?>">
                                                <label for="setoran_<?= (int) $target['id'] ?>" class="font-label text-label-lg">Tambah Setoran (Rp):</label>
                                                <input
                                                    id="setoran_<?= (int) $target['id'] ?>"
                                                    type="number"
                                                    name="nominal_setoran"
                                                    min="1"
                                                    step="0.01"
                                                    placeholder="Contoh: 50000"
                                                    required
                                                    class="form-control nb-shadow-sm font-body text-body-md tabular-nums"
                                                    style="max-width: 260px; min-height: 40px;"
                                                >
                                                <button type="submit" class="btn btn--lime nb-shadow nb-press font-label text-label-lg" style="min-height: 40px;">
                                                    <span class="material-symbols-outlined icon-18" aria-hidden="true">add_circle</span>
                                                    <span>Setor</span>
                                                </button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>

    <!-- Global Toast Notification Stack / Wadah notifikasi global -->
    <div id="nb-toast-stack" class="hidden toast-stack"></div>

    <!-- Memuat file JavaScript pendukung -->
    <script src="../assets/app.js"></script>
</body>

</html>
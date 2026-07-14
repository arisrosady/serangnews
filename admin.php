<?php
session_start();
include 'koneksi.php';
include 'helpers.php';

ensure_schema($conn);
require_admin_login();

$notif_error = '';
$notif_ok = '';
$menu = isset($_GET['menu']) ? trim((string)$_GET['menu']) : 'postingan';
if ($menu !== 'tambah' && $menu !== 'postingan' && $menu !== 'akun') {
    $menu = 'postingan';
}
$status_filter = isset($_GET['status']) ? trim((string)$_GET['status']) : 'published';
if (!in_array($status_filter, array('published', 'draft', 'all'), true)) {
    $status_filter = 'published';
}
$list_redirect = 'admin.php?menu=postingan&status=' . rawurlencode($status_filter);

if (isset($_GET['pesan'])) {
    if ($_GET['pesan'] === 'berhasil') {
        $notif_ok = 'Postingan berhasil ditambahkan.';
    } elseif ($_GET['pesan'] === 'terhapus') {
        $notif_ok = 'Postingan berhasil dihapus.';
    } elseif ($_GET['pesan'] === 'backup_ok') {
        $notif_ok = 'Backup manual berhasil dijalankan.';
    }
}

$backup_status = run_daily_backup($host, $user, $pass, $db);

if (isset($_GET['run_backup']) && $_GET['run_backup'] === '1') {
    $manual_backup = run_daily_backup($host, $user, $pass, $db);
    if ($manual_backup['ok']) {
        header('Location: ' . $list_redirect . '&pesan=backup_ok');
        exit;
    }
    $notif_error = $manual_backup['message'];
}

if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    if ($id > 0) {
        $stmt_gambar = $conn->prepare("SELECT gambar FROM berita WHERE id = ? LIMIT 1");
        $stmt_gambar->bind_param('i', $id);
        $stmt_gambar->execute();
        $row_gambar = $stmt_gambar->get_result()->fetch_assoc();
        $stmt_gambar->close();

        if ($row_gambar) {
            delete_uploaded_image($row_gambar['gambar']);
            $stmt_delete = $conn->prepare("DELETE FROM berita WHERE id = ?");
            $stmt_delete->bind_param('i', $id);
            $stmt_delete->execute();
            $stmt_delete->close();
            header("Location: " . $list_redirect . "&pesan=terhapus");
            exit;
        }
    }
}

if (isset($_GET['posting'])) {
    $id = (int)$_GET['posting'];
    if ($id > 0) {
        $stmt_publish = $conn->prepare("UPDATE berita SET status = 'published', updated_at = NOW() WHERE id = ? AND status = 'draft'");
        $stmt_publish->bind_param('i', $id);
        $stmt_publish->execute();
        $stmt_publish->close();
        header("Location: " . $list_redirect);
        exit;
    }
}

if (isset($_POST['upload'])) {
    $judul = trim((string)($_POST['judul'] ?? ''));
    $kat = trim((string)($_POST['kategori'] ?? ''));
    $isi = trim((string)($_POST['isi'] ?? ''));
    $status = trim((string)($_POST['status'] ?? 'published'));

    if ($status !== 'draft' && $status !== 'published') {
        $status = 'published';
    }

    $kategori_allowed = array('BANTEN', 'EKONOMI', 'SPORT', 'POPULER');
    if (!in_array($kat, $kategori_allowed, true)) {
        $kat = 'BANTEN';
    }

    if ($judul === '' || $isi === '') {
        $notif_error = 'Judul dan isi berita wajib diisi.';
    } elseif (!isset($_FILES['gambar']) || ($_FILES['gambar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $notif_error = 'Gambar utama wajib diunggah.';
    } else {
        $upload_error = '';
        $nama_gambar = save_uploaded_image($_FILES['gambar'], $upload_error);

        if ($nama_gambar === false) {
            $notif_error = $upload_error;
        } else {
            $slug = generate_unique_slug($conn, $judul, 0);
            $stmt_insert = $conn->prepare("INSERT INTO berita (judul, kategori, gambar, isi, updated_at, slug, status) VALUES (?, ?, ?, ?, NULL, ?, ?)");
            $stmt_insert->bind_param('ssssss', $judul, $kat, $nama_gambar, $isi, $slug, $status);
            if ($stmt_insert->execute()) {
                $stmt_insert->close();
                header("Location: admin.php?menu=tambah&pesan=berhasil");
                exit;
            }
            $stmt_insert->close();
            delete_uploaded_image($nama_gambar);
            $notif_error = 'Gagal menyimpan berita.';
        }
    }
}

$admin_username = isset($_SESSION['admin_user']) ? trim((string)$_SESSION['admin_user']) : 'admin';
if (isset($_POST['ganti_password'])) {
    $pass_lama = (string)($_POST['password_lama'] ?? '');
    $pass_baru = (string)($_POST['password_baru'] ?? '');
    $pass_konfirmasi = (string)($_POST['password_konfirmasi'] ?? '');

    if ($pass_lama === '' || $pass_baru === '' || $pass_konfirmasi === '') {
        $notif_error = 'Semua kolom password wajib diisi.';
    } elseif ($pass_baru !== $pass_konfirmasi) {
        $notif_error = 'Konfirmasi password baru tidak sama.';
    } elseif (strlen($pass_baru) < 6) {
        $notif_error = 'Password baru minimal 6 karakter.';
    } else {
        $stmt_admin = $conn->prepare("SELECT id, password_hash FROM admins WHERE username = ? LIMIT 1");
        $stmt_admin->bind_param('s', $admin_username);
        $stmt_admin->execute();
        $admin_row = $stmt_admin->get_result()->fetch_assoc();
        $stmt_admin->close();

        if (!$admin_row || !password_verify($pass_lama, $admin_row['password_hash'])) {
            $notif_error = 'Password lama tidak sesuai.';
        } else {
            $new_hash = password_hash($pass_baru, PASSWORD_DEFAULT);
            $admin_id = (int)$admin_row['id'];
            $stmt_update_pass = $conn->prepare("UPDATE admins SET password_hash = ? WHERE id = ?");
            $stmt_update_pass->bind_param('si', $new_hash, $admin_id);
            $stmt_update_pass->execute();
            $stmt_update_pass->close();
            $notif_ok = 'Password berhasil diubah.';
            $menu = 'akun';
        }
    }
}

if ($status_filter === 'all') {
    $stmt_daftar = $conn->prepare("
        SELECT b.id, b.judul, b.kategori, b.tanggal, b.updated_at, b.status, b.slug, COALESCE(v.total_views, 0) AS total_views
        FROM berita b
        LEFT JOIN (
            SELECT berita_id, COUNT(*) AS total_views
            FROM berita_views
            GROUP BY berita_id
        ) v ON b.id = v.berita_id
        ORDER BY b.id DESC
    ");
} else {
    $stmt_daftar = $conn->prepare("
        SELECT b.id, b.judul, b.kategori, b.tanggal, b.updated_at, b.status, b.slug, COALESCE(v.total_views, 0) AS total_views
        FROM berita b
        LEFT JOIN (
            SELECT berita_id, COUNT(*) AS total_views
            FROM berita_views
            GROUP BY berita_id
        ) v ON b.id = v.berita_id
        WHERE b.status = ?
        ORDER BY b.id DESC
    ");
    $stmt_daftar->bind_param('s', $status_filter);
}
$stmt_daftar->execute();
$daftar_berita = $stmt_daftar->get_result();

// Hitung statistik untuk dashboard widget
$res_total_berita = mysqli_query($conn, "SELECT COUNT(*) AS total FROM berita");
$total_berita = mysqli_fetch_assoc($res_total_berita)['total'] ?? 0;

$res_total_views = mysqli_query($conn, "SELECT COUNT(*) AS total FROM berita_views");
$total_views = mysqli_fetch_assoc($res_total_views)['total'] ?? 0;

$res_total_shares = mysqli_query($conn, "SELECT COUNT(*) AS total FROM berita_shares");
$total_shares = mysqli_fetch_assoc($res_total_shares)['total'] ?? 0;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin SerangNews</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 p-4 md:p-8">
    <div class="max-w-6xl mx-auto space-y-8">
        <div class="bg-white p-6 rounded-xl shadow-sm border flex flex-col md:flex-row md:justify-between md:items-center gap-4">
            <div>
                <h2 class="text-2xl font-extrabold text-gray-900">Admin Dashboard</h2>
                <p class="text-sm text-gray-500 mt-1">Kelola konten berita, status tayang, dan backup harian.</p>
                <p class="text-xs mt-2 <?php echo $backup_status['ok'] ? 'text-green-700' : 'text-amber-700'; ?>">
                    <?php echo h($backup_status['message']); ?>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="index.php?insight=1" class="px-4 py-2 rounded-lg bg-green-100 text-green-700 text-sm font-semibold hover:bg-green-200">Insight Trafik</a>
                <a href="<?php echo $list_redirect; ?>&run_backup=1" class="px-4 py-2 rounded-lg bg-purple-100 text-purple-700 text-sm font-semibold hover:bg-purple-200">Backup Manual</a>
                <a href="index.php" class="px-4 py-2 rounded-lg bg-red-100 text-red-700 text-sm font-semibold hover:bg-red-200">Lihat Situs</a>
                <a href="logout.php" class="px-4 py-2 rounded-lg bg-gray-800 text-white text-sm font-semibold hover:bg-black">Logout</a>
            </div>
        </div>

        <!-- Widgets Statistik -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-white p-6 rounded-xl shadow-sm border border-l-4 border-l-red-600 flex items-center justify-between">
                <div>
                    <p class="text-xs uppercase font-bold text-gray-500">Total Berita</p>
                    <p class="text-2xl font-extrabold mt-1 text-gray-900"><?php echo $total_berita; ?></p>
                </div>
                <div class="bg-red-100 p-3 rounded-full text-red-600">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                </div>
            </div>
            
            <div class="bg-white p-6 rounded-xl shadow-sm border border-l-4 border-l-emerald-600 flex items-center justify-between">
                <div>
                    <p class="text-xs uppercase font-bold text-gray-500">Total Kunjungan (Views)</p>
                    <p class="text-2xl font-extrabold mt-1 text-gray-900"><?php echo number_format($total_views); ?></p>
                </div>
                <div class="bg-emerald-100 p-3 rounded-full text-emerald-600">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                    </svg>
                </div>
            </div>

            <div class="bg-white p-6 rounded-xl shadow-sm border border-l-4 border-l-indigo-600 flex items-center justify-between">
                <div>
                    <p class="text-xs uppercase font-bold text-gray-500">Total Dibagikan (Shares)</p>
                    <p class="text-2xl font-extrabold mt-1 text-gray-900"><?php echo number_format($total_shares); ?></p>
                </div>
                <div class="bg-indigo-100 p-3 rounded-full text-indigo-600">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 10.742l4.985-2.492m0 0a3 3 0 10-4.528-3.003L4.15 7.608a3 3 0 100 8.784l5.015-2.507m0 0a3 3 0 104.528-3.003l-4.985 2.492" />
                    </svg>
                </div>
            </div>
        </div>

        <div class="bg-white p-3 rounded-xl border shadow-sm flex flex-wrap gap-2">
            <a href="admin.php?menu=postingan&status=published" class="px-4 py-2 rounded-lg text-sm font-semibold <?php echo $menu === 'postingan' ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-700'; ?>">Postingan</a>
            <a href="admin.php?menu=tambah" class="px-4 py-2 rounded-lg text-sm font-semibold <?php echo $menu === 'tambah' ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-700'; ?>">Tambah Postingan</a>
            <a href="admin.php?menu=akun" class="px-4 py-2 rounded-lg text-sm font-semibold <?php echo $menu === 'akun' ? 'bg-red-600 text-white' : 'bg-gray-100 text-gray-700'; ?>">Akun</a>
        </div>

        <?php if ($notif_ok !== '') : ?>
            <div class="bg-green-50 text-green-700 border border-green-200 rounded-lg px-4 py-3 text-sm"><?php echo h($notif_ok); ?></div>
        <?php endif; ?>
        <?php if ($notif_error !== '') : ?>
            <div class="bg-red-50 text-red-700 border border-red-200 rounded-lg px-4 py-3 text-sm"><?php echo h($notif_error); ?></div>
        <?php endif; ?>

        <?php if ($menu === 'tambah') : ?>
        <form id="tambah" method="POST" enctype="multipart/form-data" class="bg-white p-6 md:p-8 rounded-xl shadow-sm border">
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-lg md:text-xl font-bold text-gray-900">Tambah Postingan</h3>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-3 border rounded-xl p-4 bg-gray-50">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Judul Berita</label>
                    <input type="text" name="judul" placeholder="Masukkan judul berita..." class="w-full px-3 py-2.5 border rounded-lg focus:outline-none focus:ring-2 focus:ring-red-200" required>
                </div>
                <div class="border rounded-xl p-4 bg-gray-50">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Kategori</label>
                    <select name="kategori" class="w-full px-3 py-2.5 border rounded-lg focus:outline-none focus:ring-2 focus:ring-red-200">
                        <option value="BANTEN">Lokal</option>
                        <option value="EKONOMI">Ekonomi</option>
                        <option value="SPORT">Sport</option>
                        <option value="POPULER">Populer</option>
                    </select>
                </div>
                <div class="border rounded-xl p-4 bg-gray-50">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Status</label>
                    <select name="status" class="w-full px-3 py-2.5 border rounded-lg focus:outline-none focus:ring-2 focus:ring-red-200">
                        <option value="published">Published (Tayang)</option>
                        <option value="draft">Draft (Belum Tayang)</option>
                    </select>
                </div>
                <div class="border rounded-xl p-4 bg-gray-50">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Gambar Utama</label>
                    <input type="file" name="gambar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="w-full px-3 py-2 border rounded-lg bg-white" required>
                </div>
                <div class="md:col-span-3 border rounded-xl p-4 bg-gray-50">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Isi Berita</label>
                    <textarea id="isi-berita" name="isi" placeholder="Tulis isi berita..." class="w-full px-3 py-2.5 border rounded-lg h-48 focus:outline-none focus:ring-2 focus:ring-red-200" required></textarea>
                </div>
                <div class="md:col-span-3 text-xs text-gray-500 bg-gray-50 border rounded-lg px-3 py-2">
                    Tanggal dibuat dan diedit tercatat otomatis untuk admin.
                </div>
            </div>
            <div class="mt-6 flex justify-end">
                <button name="upload" class="px-6 py-3 rounded-lg bg-red-600 text-white font-bold hover:bg-red-700">Publikasikan</button>
            </div>
        </form>
        <?php endif; ?>

        <?php if ($menu === 'postingan') : ?>
        <div class="bg-white p-6 md:p-8 rounded-xl shadow-sm border">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">
                <h3 class="font-bold text-gray-900">Daftar Postingan</h3>
                <div class="flex gap-2">
                    <a href="admin.php?menu=postingan&status=published" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?php echo $status_filter === 'published' ? 'bg-green-600 text-white' : 'bg-gray-100 text-gray-700'; ?>">Published</a>
                    <a href="admin.php?menu=postingan&status=draft" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?php echo $status_filter === 'draft' ? 'bg-amber-600 text-white' : 'bg-gray-100 text-gray-700'; ?>">Draft</a>
                    <a href="admin.php?menu=postingan&status=all" class="px-3 py-1.5 rounded-lg text-xs font-semibold <?php echo $status_filter === 'all' ? 'bg-gray-800 text-white' : 'bg-gray-100 text-gray-700'; ?>">Semua</a>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b text-gray-700">
                            <th class="p-3">Judul</th>
                            <th class="p-3 text-center">Kategori</th>
                            <th class="p-3 text-center">Status</th>
                            <th class="p-3 text-center">Dilihat</th>
                            <th class="p-3">Dibuat</th>
                            <th class="p-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($daftar_berita && $daftar_berita->num_rows > 0) : ?>
                            <?php while($row = $daftar_berita->fetch_assoc()) : ?>
                            <tr class="border-b hover:bg-gray-50">
                                <td class="p-3 text-sm">
                                    <a href="detail.php?id=<?php echo $row['id']; ?>&slug=<?php echo h($row['slug']); ?>" target="_blank" class="font-semibold text-red-600 hover:underline"><?php echo h($row['judul']); ?></a>
                                    <p class="text-xs text-gray-500">Slug: <?php echo h($row['slug']); ?></p>
                                </td>
                                <td class="p-3 text-center text-xs font-semibold text-gray-500 uppercase"><?php echo h($row['kategori']); ?></td>
                                <td class="p-3 text-center text-xs">
                                    <?php if ($row['status'] === 'draft') : ?>
                                        <span class="px-2 py-1 rounded-full bg-amber-100 text-amber-700 font-semibold">Draft</span>
                                    <?php else : ?>
                                        <span class="px-2 py-1 rounded-full bg-green-100 text-green-700 font-semibold">Published</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-3 text-center text-sm font-bold text-gray-700"><?php echo number_format($row['total_views']); ?></td>
                                <td class="p-3 text-xs text-gray-600"><?php echo date('d M Y H:i', strtotime($row['tanggal'])); ?></td>
                                <td class="p-3 text-xs text-gray-600">
                                    <?php echo !empty($row['updated_at']) ? date('d M Y H:i', strtotime($row['updated_at'])) : 'Belum pernah'; ?>
                                </td>
                                <td class="p-3 text-center space-x-2">
                                    <?php if ($row['status'] === 'draft') : ?>
                                        <a href="<?php echo $list_redirect; ?>&posting=<?php echo (int)$row['id']; ?>" onclick="return confirm('Postingkan berita ini sekarang?')" class="bg-green-600 text-white px-3 py-1 rounded text-xs">Postingkan</a>
                                    <?php endif; ?>
                                    <a href="edit.php?id=<?php echo (int)$row['id']; ?>" class="bg-yellow-500 text-white px-3 py-1 rounded text-xs">Edit</a>
                                    <a href="<?php echo $list_redirect; ?>&hapus=<?php echo (int)$row['id']; ?>" onclick="return confirm('Hapus berita ini?')" class="bg-red-500 text-white px-3 py-1 rounded text-xs">Hapus</a>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else : ?>
                            <tr>
                                <td colspan="5" class="p-4 text-sm text-gray-500 italic">Belum ada berita.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($menu === 'akun') : ?>
        <div class="bg-white p-6 md:p-8 rounded-xl shadow-sm border max-w-2xl">
            <h3 class="text-lg md:text-xl font-bold text-gray-900 mb-1">Ubah Password Admin</h3>
            <p class="text-sm text-gray-500 mb-6">Akun aktif: <span class="font-semibold"><?php echo h($admin_username); ?></span></p>
            <form method="POST" class="space-y-4">
                <div class="border rounded-xl p-4 bg-gray-50">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Password Lama</label>
                    <input type="password" name="password_lama" class="w-full px-3 py-2.5 border rounded-lg focus:outline-none focus:ring-2 focus:ring-red-200" required>
                </div>
                <div class="border rounded-xl p-4 bg-gray-50">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Password Baru</label>
                    <input type="password" name="password_baru" minlength="6" class="w-full px-3 py-2.5 border rounded-lg focus:outline-none focus:ring-2 focus:ring-red-200" required>
                </div>
                <div class="border rounded-xl p-4 bg-gray-50">
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Konfirmasi Password Baru</label>
                    <input type="password" name="password_konfirmasi" minlength="6" class="w-full px-3 py-2.5 border rounded-lg focus:outline-none focus:ring-2 focus:ring-red-200" required>
                </div>
                <div class="flex justify-end">
                    <button type="submit" name="ganti_password" class="px-6 py-3 rounded-lg bg-gray-800 text-white font-bold hover:bg-black">Simpan Password Baru</button>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>

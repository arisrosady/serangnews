<?php
session_start();
include 'koneksi.php';
include 'helpers.php';

ensure_schema($conn);
require_admin_login();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: admin.php');
    exit;
}

$notif_error = '';

$stmt = $conn->prepare("SELECT id, judul, kategori, gambar, isi, tanggal, updated_at, status, slug FROM berita WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$data) {
    header('Location: admin.php');
    exit;
}

if (isset($_POST['update'])) {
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
    } else {
        $file_simpan = $data['gambar'];

        if (isset($_FILES['gambar']) && ($_FILES['gambar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $upload_error = '';
            $gambar_baru = save_uploaded_image($_FILES['gambar'], $upload_error);
            if ($gambar_baru === false) {
                $notif_error = $upload_error;
            } else {
                delete_uploaded_image($data['gambar']);
                $file_simpan = $gambar_baru;
            }
        }

        if ($notif_error === '') {
            $new_slug = generate_unique_slug($conn, $judul, $id);
            $stmt_update = $conn->prepare("UPDATE berita SET judul = ?, kategori = ?, isi = ?, gambar = ?, status = ?, slug = ?, updated_at = NOW() WHERE id = ?");
            $stmt_update->bind_param('ssssssi', $judul, $kat, $isi, $file_simpan, $status, $new_slug, $id);
            $stmt_update->execute();
            $stmt_update->close();
            header('Location: admin.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Berita</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 p-8">
    <form method="POST" enctype="multipart/form-data" class="max-w-3xl mx-auto bg-white p-8 rounded shadow">
        <h2 class="text-2xl font-bold mb-6">Edit Berita</h2>
        <?php if ($notif_error !== '') : ?>
            <div class="mb-4 text-sm text-red-700 bg-red-50 border border-red-100 rounded px-3 py-2"><?php echo h($notif_error); ?></div>
        <?php endif; ?>
        <div class="mb-4 text-xs text-gray-500 bg-gray-50 border rounded p-3 space-y-1">
            <p>Dibuat: <?php echo date('d M Y H:i', strtotime($data['tanggal'])); ?></p>
            <p>Diedit: <?php echo !empty($data['updated_at']) ? date('d M Y H:i', strtotime($data['updated_at'])) : 'Belum pernah'; ?></p>
            <p>Slug saat ini: <?php echo h($data['slug']); ?></p>
        </div>
        <label class="block text-sm font-semibold text-gray-700 mb-1">Judul</label>
        <input type="text" name="judul" value="<?php echo h($data['judul']); ?>" class="w-full p-2 mb-4 border rounded" required>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Kategori</label>
                <select name="kategori" class="w-full p-2 border rounded">
                    <option value="BANTEN" <?php if($data['kategori']=='BANTEN') echo 'selected'; ?>>Lokal</option>
                    <option value="EKONOMI" <?php if($data['kategori']=='EKONOMI') echo 'selected'; ?>>Ekonomi</option>
                    <option value="SPORT" <?php if($data['kategori']=='SPORT') echo 'selected'; ?>>Sport</option>
                    <option value="POPULER" <?php if($data['kategori']=='POPULER') echo 'selected'; ?>>Populer</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Status</label>
                <select name="status" class="w-full p-2 border rounded">
                    <option value="published" <?php if($data['status']=='published') echo 'selected'; ?>>Published</option>
                    <option value="draft" <?php if($data['status']=='draft') echo 'selected'; ?>>Draft</option>
                </select>
            </div>
        </div>
        <p class="text-xs text-gray-500 mb-2">Gambar saat ini: <?php echo h($data['gambar']); ?></p>
        <input type="file" name="gambar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="w-full p-2 mb-4 border rounded">
        <label class="block text-sm font-semibold text-gray-700 mb-1">Isi Berita</label>
        <textarea id="isi-berita" name="isi" class="w-full p-2 mb-6 border rounded h-48" required><?php echo h($data['isi']); ?></textarea>
        <button name="update" class="w-full bg-green-600 text-white p-3 rounded font-bold">SIMPAN PERUBAHAN</button>
    </form>
</body>
</html>

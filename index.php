<?php
session_start();
include 'koneksi.php';
include 'helpers.php';

ensure_schema($conn);
$is_admin = is_admin_logged_in();

$kategori_filter = trim((string)($_GET['kat'] ?? ''));
$cari = trim((string)($_GET['cari'] ?? ''));
$show_insight = $is_admin && isset($_GET['insight']) && $_GET['insight'] === '1';

$kategori_allowed = array('EKONOMI', 'SPORT', 'POPULER', 'BANTEN');
if ($kategori_filter !== '' && !in_array($kategori_filter, $kategori_allowed, true)) {
    $kategori_filter = '';
}

$sql = "SELECT id, judul, kategori, gambar, isi, tanggal, slug, status FROM berita WHERE 1=1";
$types = '';
$params = array();

if (!$is_admin) {
    $sql .= " AND status = 'published'";
}
if ($kategori_filter !== '') {
    $sql .= " AND kategori = ?";
    $types .= 's';
    $params[] = $kategori_filter;
}
if ($cari !== '') {
    $sql .= " AND (judul LIKE ? OR isi LIKE ?)";
    $types .= 'ss';
    $like = '%' . $cari . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY id DESC";
$stmt_berita = $conn->prepare($sql);
if ($types !== '') {
    $bind = array($types);
    foreach ($params as $k => $v) {
        $bind[] = &$params[$k];
    }
    call_user_func_array(array($stmt_berita, 'bind_param'), $bind);
}
$stmt_berita->execute();
$ambil_berita = $stmt_berita->get_result();

$insight_data = null;
$summary = array('total_berita' => 0, 'total_views' => 0, 'total_shares' => 0);
$date_from = validate_date_ymd($_GET['dari'] ?? '');
$date_to = validate_date_ymd($_GET['sampai'] ?? '');

if ($date_from && $date_to && strtotime($date_from) > strtotime($date_to)) {
    $tmp = $date_from;
    $date_from = $date_to;
    $date_to = $tmp;
}

if ($show_insight) {
    $view_cond = '';
    $share_cond = '';
    $filter_types = '';
    $filter_params = array();

    if ($date_from) {
        $view_cond .= " AND viewed_at >= CONCAT(?, ' 00:00:00')";
        $share_cond .= " AND shared_at >= CONCAT(?, ' 00:00:00')";
        $filter_types .= 'ss';
        $filter_params[] = $date_from;
        $filter_params[] = $date_from;
    }
    if ($date_to) {
        $view_cond .= " AND viewed_at <= CONCAT(?, ' 23:59:59')";
        $share_cond .= " AND shared_at <= CONCAT(?, ' 23:59:59')";
        $filter_types .= 'ss';
        $filter_params[] = $date_to;
        $filter_params[] = $date_to;
    }

    $summary_sql = "
        SELECT
            (SELECT COUNT(*) FROM berita) AS total_berita,
            (SELECT COUNT(*) FROM berita_views WHERE 1=1 $view_cond) AS total_views,
            (SELECT COUNT(*) FROM berita_shares WHERE 1=1 $share_cond) AS total_shares
    ";
    $stmt_summary = $conn->prepare($summary_sql);
    if ($filter_types !== '') {
        $bind = array($filter_types);
        foreach ($filter_params as $k => $v) {
            $bind[] = &$filter_params[$k];
        }
        call_user_func_array(array($stmt_summary, 'bind_param'), $bind);
    }
    $stmt_summary->execute();
    $summary_row = $stmt_summary->get_result()->fetch_assoc();
    $stmt_summary->close();
    if ($summary_row) {
        $summary = $summary_row;
    }

    $insight_sql = "
        SELECT b.id, b.judul, b.slug,
               COALESCE(v.total_views, 0) AS total_views,
               v.terakhir_dibuka,
               COALESCE(s.total_shares, 0) AS total_shares
        FROM berita b
        LEFT JOIN (
            SELECT berita_id, COUNT(*) AS total_views, MAX(viewed_at) AS terakhir_dibuka
            FROM berita_views
            WHERE 1=1 $view_cond
            GROUP BY berita_id
        ) v ON b.id = v.berita_id
        LEFT JOIN (
            SELECT berita_id, COUNT(*) AS total_shares
            FROM berita_shares
            WHERE 1=1 $share_cond
            GROUP BY berita_id
        ) s ON b.id = s.berita_id
        ORDER BY total_views DESC, total_shares DESC, b.id DESC
        LIMIT 10
    ";
    $stmt_insight = $conn->prepare($insight_sql);
    if ($filter_types !== '') {
        $bind = array($filter_types);
        foreach ($filter_params as $k => $v) {
            $bind[] = &$filter_params[$k];
        }
        call_user_func_array(array($stmt_insight, 'bind_param'), $bind);
    }
    $stmt_insight->execute();
    $insight_data = $stmt_insight->get_result();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SerangNews - Portal Berita Terkini</title>
    <meta name="description" content="Portal berita SerangNews berisi berita lokal, ekonomi, sport, dan artikel populer terbaru.">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 font-sans">
    <header class="bg-red-600 border-b sticky top-0 z-50 shadow-sm">
        <div class="container mx-auto px-4 py-4 flex justify-between items-center">
            <h1 class="text-3xl font-black italic text-white" style="-webkit-text-stroke: 0.6px rgba(0,0,0,0.25);">SERANG<span class="text-gray-900">NEWS</span></h1>
            <?php if ($is_admin) : ?>
                <div class="flex items-center gap-4">
                    <a href="index.php?insight=1" class="text-xs font-semibold text-white/90 hover:text-white px-2.5 py-1.5 rounded bg-red-700 hover:bg-red-800 transition-colors">Insight Trafik</a>
                    <a href="admin.php" class="flex items-center gap-2 px-3 py-1.5 border border-white/20 rounded-full bg-white/10 hover:bg-white/20 text-white transition-all" title="Admin Panel">
                        <svg class="w-5 h-5 rounded-full bg-white text-red-600 p-0.5" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"></path>
                        </svg>
                        <span class="text-sm font-bold">Admin</span>
                    </a>
                    <a href="logout.php" class="text-xs text-white/70 hover:text-white hover:underline">Logout</a>
                </div>
            <?php else : ?>
                <a href="login.php" class="text-xs text-white/80 hover:text-white hover:underline">Login Admin</a>
            <?php endif; ?>
        </div>
        <div class="bg-gray-800 text-white">
            <div class="container mx-auto px-4">
                <nav class="flex space-x-6 overflow-x-auto py-3 text-sm font-bold uppercase">
                    <a href="index.php" class="hover:text-red-500">Semua</a>
                    <a href="index.php?kat=EKONOMI" class="hover:text-red-500">Ekonomi</a>
                    <a href="index.php?kat=SPORT" class="hover:text-red-500">Sport</a>
                    <a href="index.php?kat=POPULER" class="hover:text-red-500">Populer</a>
                    <a href="index.php?kat=BANTEN" class="hover:text-red-500">Lokal</a>
                </nav>
            </div>
        </div>
    </header>

    <div class="bg-gray-100 py-4 border-b">
        <form action="index.php" method="GET" class="flex max-w-md mx-auto px-4">
            <input type="text" name="cari" value="<?php echo h($cari); ?>" placeholder="Cari berita..." class="w-full p-2 rounded-l-lg border">
            <button class="bg-red-600 text-white px-6 rounded-r-lg font-bold">CARI</button>
        </form>
    </div>

    <?php if ($show_insight) : ?>
    <section class="container mx-auto px-4 py-6 max-w-5xl">
        <div class="bg-white border rounded-xl shadow-sm p-6 space-y-6">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold text-gray-900">Insight Trafik Pembaca</h2>
                    <p class="text-sm text-gray-500">Ringkasan performa artikel berdasarkan kunjungan dan aktivitas berbagi.</p>
                </div>
                <a href="admin.php#tambah" class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-red-600 text-white text-sm font-semibold hover:bg-red-700">+ Tambah Postingan</a>
            </div>

            <form method="GET" action="index.php" class="grid grid-cols-1 md:grid-cols-4 gap-3 border rounded-xl p-4 bg-gray-50">
                <input type="hidden" name="insight" value="1">
                <div>
                    <label class="block text-xs text-gray-600 mb-1">Dari Tanggal</label>
                    <input type="date" name="dari" value="<?php echo h($date_from); ?>" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs text-gray-600 mb-1">Sampai Tanggal</label>
                    <input type="date" name="sampai" value="<?php echo h($date_to); ?>" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div class="md:col-span-2 flex items-end gap-2">
                    <button class="px-4 py-2 rounded-lg bg-gray-800 text-white text-sm font-semibold">Filter</button>
                    <a href="index.php?insight=1" class="px-4 py-2 rounded-lg bg-white border text-sm font-semibold text-gray-700">Reset</a>
                </div>
            </form>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="border rounded-xl p-4 bg-gray-50">
                    <p class="text-xs uppercase tracking-wide text-gray-500 font-semibold">Total Berita</p>
                    <p class="text-2xl font-extrabold text-gray-900 mt-1"><?php echo (int)($summary['total_berita'] ?? 0); ?></p>
                </div>
                <div class="border rounded-xl p-4 bg-emerald-50">
                    <p class="text-xs uppercase tracking-wide text-emerald-600 font-semibold">Total Dilihat</p>
                    <p class="text-2xl font-extrabold text-emerald-700 mt-1"><?php echo (int)($summary['total_views'] ?? 0); ?></p>
                </div>
                <div class="border rounded-xl p-4 bg-red-50">
                    <p class="text-xs uppercase tracking-wide text-red-600 font-semibold">Total Dibagikan</p>
                    <p class="text-2xl font-extrabold text-red-700 mt-1"><?php echo (int)($summary['total_shares'] ?? 0); ?></p>
                </div>
            </div>

            <div class="overflow-x-auto border rounded-xl">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-left bg-gray-100">
                            <th class="p-3">Judul Berita</th>
                            <th class="p-3">Total Dilihat</th>
                            <th class="p-3">Total Dibagikan</th>
                            <th class="p-3">Terakhir Dibuka</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($insight_data && $insight_data->num_rows > 0) : ?>
                            <?php while ($ins = $insight_data->fetch_assoc()) : ?>
                                <tr class="border-b hover:bg-gray-50">
                                    <td class="p-3">
                                        <a href="detail.php?id=<?php echo (int)$ins['id']; ?>&slug=<?php echo rawurlencode($ins['slug']); ?>" class="hover:text-red-600">
                                            <?php echo h($ins['judul']); ?>
                                        </a>
                                    </td>
                                    <td class="p-3"><span class="px-2 py-1 rounded-full bg-emerald-100 text-emerald-700 text-xs font-semibold"><?php echo (int)$ins['total_views']; ?> kali</span></td>
                                    <td class="p-3"><span class="px-2 py-1 rounded-full bg-red-100 text-red-700 text-xs font-semibold"><?php echo (int)$ins['total_shares']; ?> kali</span></td>
                                    <td class="p-3"><?php echo $ins['terakhir_dibuka'] ? date('d M Y H:i', strtotime($ins['terakhir_dibuka'])) : '-'; ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else : ?>
                            <tr>
                                <td class="p-3 text-gray-500 italic" colspan="4">Belum ada data trafik.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <main class="container mx-auto px-4 py-8 max-w-5xl">
        <div class="grid gap-6">
            <?php if ($ambil_berita && $ambil_berita->num_rows > 0) : ?>
                <?php while($row = $ambil_berita->fetch_assoc()) : ?>
                    <article class="group bg-white rounded-xl shadow-sm overflow-hidden flex flex-col md:flex-row border">
                        <div class="md:w-1/3 h-48 md:h-auto overflow-hidden">
                            <a href="detail.php?id=<?php echo (int)$row['id']; ?>&slug=<?php echo rawurlencode($row['slug']); ?>">
                                <img src="uploads/<?php echo h($row['gambar']); ?>" alt="<?php echo h($row['judul']); ?>" class="w-full h-full object-cover transition-transform duration-500 ease-in-out group-hover:scale-110">
                            </a>
                        </div>
                        <div class="p-6 md:w-2/3">
                            <span class="text-xs font-bold text-red-600 uppercase"><?php echo h($row['kategori']); ?></span>
                            <?php if ($is_admin && $row['status'] === 'draft') : ?>
                                <span class="ml-2 text-xs px-2 py-1 rounded-full bg-amber-100 text-amber-700 font-semibold">Draft</span>
                            <?php endif; ?>
                            <h3 class="text-xl font-bold mt-2">
                                <a href="detail.php?id=<?php echo (int)$row['id']; ?>&slug=<?php echo rawurlencode($row['slug']); ?>" class="transition-colors duration-300 group-hover:text-red-600 hover:text-red-600">
                                    <?php echo h($row['judul']); ?>
                                </a>
                            </h3>
                            <p class="text-gray-500 text-sm mt-3 line-clamp-2"><?php echo h(excerpt_text($row['isi'], 150)); ?>...</p>
                            <p class="mt-4 text-xs text-gray-400"><?php echo date('d M Y', strtotime($row['tanggal'])); ?></p>
                        </div>
                    </article>
                <?php endwhile; ?>
            <?php else : ?>
                <p class="text-center text-gray-500 py-20 italic">Berita tidak ditemukan.</p>
            <?php endif; ?>
        </div>
    </main>

    <footer class="mt-12 bg-gradient-to-r from-gray-900 via-gray-800 to-gray-900 text-white">
        <div class="container mx-auto px-4 py-10 max-w-6xl grid grid-cols-1 md:grid-cols-3 gap-8 text-sm">
            <div class="md:col-span-2">
                <h4 class="font-extrabold tracking-wide text-lg">SERANGNEWS</h4>
                <p class="mt-4 text-gray-300">Email redaksi: redaksi@serangnews.local</p>
            </div>
            <div>
                <div>
                    <h5 class="font-bold text-2xl">MEDIA SOSIAL</h5>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                        <a href="#" class="px-3 py-1.5 rounded-full border border-white/30 hover:bg-white hover:text-gray-900">Instagram</a>
                        <a href="#" class="px-3 py-1.5 rounded-full border border-white/30 hover:bg-white hover:text-gray-900">X</a>
                        <a href="#" class="px-3 py-1.5 rounded-full border border-white/30 hover:bg-white hover:text-gray-900">Facebook</a>
                        <a href="#" class="px-3 py-1.5 rounded-full border border-white/30 hover:bg-white hover:text-gray-900">TikTok</a>
                    </div>
                </div>
            </div>
        </div>
    </footer>
</body>
</html>

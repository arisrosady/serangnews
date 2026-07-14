<?php
session_start();
include 'koneksi.php';
include 'helpers.php';

ensure_schema($conn);
$is_admin = is_admin_logged_in();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$slug_param = trim((string)($_GET['slug'] ?? ''));

if ($id <= 0 && $slug_param === '') {
    header("Location: index.php");
    exit;
}

if (isset($_GET['track_share']) && $_GET['track_share'] === '1') {
    header('Content-Type: application/json');
    $platform = trim((string)($_GET['platform'] ?? ''));
    $allowed_platforms = array('whatsapp', 'facebook', 'x', 'copy');

    if ($id > 0 && in_array($platform, $allowed_platforms, true)) {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : '';
        $stmt_share = $conn->prepare("INSERT INTO berita_shares (berita_id, platform, shared_at, ip_address, user_agent) VALUES (?, ?, NOW(), ?, ?)");
        $stmt_share->bind_param('isss', $id, $platform, $ip, $ua);
        $stmt_share->execute();
        $stmt_share->close();
        echo json_encode(array('ok' => true));
        exit;
    }

    http_response_code(400);
    echo json_encode(array('ok' => false));
    exit;
}

if ($id > 0) {
    $query = "SELECT id, judul, kategori, gambar, isi, tanggal, slug, status FROM berita WHERE id = ?";
    if (!$is_admin) {
        $query .= " AND status = 'published'";
    }
    $query .= " LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $id);
} else {
    $query = "SELECT id, judul, kategori, gambar, isi, tanggal, slug, status FROM berita WHERE slug = ?";
    if (!$is_admin) {
        $query .= " AND status = 'published'";
    }
    $query .= " LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('s', $slug_param);
}

$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$data) {
    header("Location: index.php");
    exit;
}

$id = (int)$data['id'];

if (!$is_admin && $slug_param !== '' && $slug_param !== $data['slug']) {
    header('Location: detail.php?id=' . $id . '&slug=' . rawurlencode($data['slug']));
    exit;
}

$ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
$ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : '';
$stmt_view = $conn->prepare("INSERT INTO berita_views (berita_id, viewed_at, ip_address, user_agent) VALUES (?, NOW(), ?, ?)");
$stmt_view->bind_param('iss', $id, $ip, $ua);
$stmt_view->execute();
$stmt_view->close();

$stmt_count = $conn->prepare("SELECT COUNT(*) AS total FROM berita_views WHERE berita_id = ?");
$stmt_count->bind_param('i', $id);
$stmt_count->execute();
$count_row = $stmt_count->get_result()->fetch_assoc();
$stmt_count->close();
$view_count = $count_row ? (int)$count_row['total'] : 0;

$article_url = build_article_url($id, $data['slug']);
$encoded_url = rawurlencode($article_url);
$encoded_title = rawurlencode($data['judul']);
$meta_description = excerpt_text($data['isi'], 160);

$stmt_saran = $conn->prepare("SELECT id, judul, gambar, slug FROM berita WHERE id != ? AND status = 'published' ORDER BY RAND() LIMIT 3");
$stmt_saran->bind_param('i', $id);
$stmt_saran->execute();
$saran = $stmt_saran->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo h($data['judul']); ?> - SerangNews</title>
    <meta name="description" content="<?php echo h($meta_description); ?>">
    <link rel="canonical" href="<?php echo h($article_url); ?>">
    <meta property="og:type" content="article">
    <meta property="og:title" content="<?php echo h($data['judul']); ?>">
    <meta property="og:description" content="<?php echo h($meta_description); ?>">
    <meta property="og:url" content="<?php echo h($article_url); ?>">
    <meta property="og:image" content="<?php echo h('uploads/' . $data['gambar']); ?>">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-white">
    <header class="bg-red-600 border-b sticky top-0 z-50 shadow-sm">
        <div class="container mx-auto px-4 py-4 flex justify-between items-center">
            <a href="index.php">
                <h1 class="text-3xl font-black italic text-white transition-all duration-300 hover:scale-105 hover:tracking-wide cursor-pointer" style="-webkit-text-stroke: 0.6px rgba(0,0,0,0.25);">SERANG<span class="text-gray-900 hover:text-white">NEWS</span></h1>
            </a>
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

    <article class="container mx-auto px-4 py-10 max-w-3xl">
        <span class="text-red-600 font-bold uppercase text-xs"><?php echo h($data['kategori']); ?></span>
        <?php if ($is_admin && $data['status'] === 'draft') : ?>
            <span class="ml-2 text-xs px-2 py-1 rounded-full bg-amber-100 text-amber-700 font-semibold">Draft</span>
        <?php endif; ?>
        <h1 class="text-4xl font-extrabold my-4"><?php echo h($data['judul']); ?></h1>
        <p class="text-gray-400 text-sm mb-6">
            <?php echo date('d M Y H:i', strtotime($data['tanggal'])); ?>
            <?php if ($is_admin) : ?>
                | Dilihat <?php echo $view_count; ?> kali
            <?php endif; ?>
        </p>
        <img src="uploads/<?php echo h($data['gambar']); ?>" alt="<?php echo h($data['judul']); ?>" class="w-full rounded-xl mb-8">
        <div class="text-lg leading-relaxed text-gray-700"><?php echo nl2br(h($data['isi'])); ?></div>
        <div class="mt-8 p-4 border rounded-xl bg-gray-50">
            <p class="text-sm font-semibold text-gray-700 mb-3">Bagikan Artikel</p>
            <div class="flex flex-wrap gap-2">
                <a href="https://wa.me/?text=<?php echo $encoded_title; ?>%20<?php echo $encoded_url; ?>" target="_blank" rel="noopener noreferrer" onclick="trackShare('whatsapp')" class="px-3 py-2 text-sm rounded bg-green-600 text-white">WhatsApp</a>
                <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo $encoded_url; ?>" target="_blank" rel="noopener noreferrer" onclick="trackShare('facebook')" class="px-3 py-2 text-sm rounded bg-red-600 text-white">Facebook</a>
                <a href="https://twitter.com/intent/tweet?text=<?php echo $encoded_title; ?>&url=<?php echo $encoded_url; ?>" target="_blank" rel="noopener noreferrer" onclick="trackShare('x')" class="px-3 py-2 text-sm rounded bg-black text-white">X</a>
                <button type="button" onclick="copyLink()" class="px-3 py-2 text-sm rounded bg-gray-800 text-white">Salin Link</button>
            </div>
            <p id="copy-status" class="text-xs text-gray-500 mt-2"></p>
        </div>

        <div class="mt-16 border-t pt-8">
            <h3 class="font-bold mb-6 italic text-red-600 uppercase">Saran Berita:</h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <?php while($s = $saran->fetch_assoc()) : ?>
                <a href="detail.php?id=<?php echo (int)$s['id']; ?>&slug=<?php echo rawurlencode($s['slug']); ?>" class="group">
                    <img src="uploads/<?php echo h($s['gambar']); ?>" alt="<?php echo h($s['judul']); ?>" class="h-32 w-full object-cover rounded-lg mb-2">
                    <h4 class="font-bold text-sm group-hover:text-red-600"><?php echo h($s['judul']); ?></h4>
                </a>
                <?php endwhile; ?>
            </div>
        </div>
    </article>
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
    <script>
        function trackShare(platform) {
            const url = `detail.php?id=<?php echo $id; ?>&track_share=1&platform=${encodeURIComponent(platform)}`;
            if (navigator.sendBeacon) {
                navigator.sendBeacon(url);
                return;
            }
            fetch(url, { method: 'GET', keepalive: true }).catch(() => {});
        }

        function copyLink() {
            const articleUrl = '<?php echo h($article_url); ?>';
            const statusEl = document.getElementById('copy-status');
            const onSuccess = () => {
                trackShare('copy');
                statusEl.textContent = 'Link berhasil disalin.';
            };
            const onError = () => {
                statusEl.textContent = 'Gagal menyalin link.';
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(articleUrl).then(onSuccess).catch(onError);
                return;
            }

            const tempInput = document.createElement('input');
            tempInput.value = articleUrl;
            document.body.appendChild(tempInput);
            tempInput.select();
            try {
                document.execCommand('copy');
                onSuccess();
            } catch (e) {
                onError();
            }
            document.body.removeChild(tempInput);
        }
    </script>
</body>
</html>
<?php
$stmt_saran->close();
?>

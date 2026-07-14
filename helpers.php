<?php

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function is_admin_logged_in() {
    return isset($_SESSION['admin']) && $_SESSION['admin'] === true;
}

function require_admin_login() {
    if (!is_admin_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function slugify($text) {
    $text = strtolower(trim((string)$text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim((string)$text, '-');
    return $text !== '' ? $text : 'artikel';
}

function generate_unique_slug($conn, $title, $exclude_id = 0) {
    $base = slugify($title);
    $slug = $base;
    $i = 1;

    do {
        if ($exclude_id > 0) {
            $stmt = $conn->prepare("SELECT id FROM berita WHERE slug = ? AND id != ? LIMIT 1");
            $stmt->bind_param('si', $slug, $exclude_id);
        } else {
            $stmt = $conn->prepare("SELECT id FROM berita WHERE slug = ? LIMIT 1");
            $stmt->bind_param('s', $slug);
        }
        $stmt->execute();
        $exists = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$exists) {
            return $slug;
        }
        $i++;
        $slug = $base . '-' . $i;
    } while (true);
}

function validate_date_ymd($value) {
    if (!is_string($value)) {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $parts = explode('-', $value);
    if (count($parts) !== 3) {
        return null;
    }
    if (!checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
        return null;
    }
    return $value;
}

function validate_image_upload($file, &$error) {
    $error = '';
    if (!isset($file['name']) || !isset($file['tmp_name']) || !isset($file['size'])) {
        $error = 'File tidak valid.';
        return false;
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        $error = 'Upload file tidak terdeteksi.';
        return false;
    }

    if ($file['size'] <= 0 || $file['size'] > 2 * 1024 * 1024) {
        $error = 'Ukuran gambar maksimal 2MB.';
        return false;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowed = array(
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    );

    if (!isset($allowed[$mime])) {
        $error = 'Format gambar harus JPG, PNG, atau WEBP.';
        return false;
    }

    return $allowed[$mime];
}

function save_uploaded_image($file, &$error) {
    $ext = validate_image_upload($file, $error);
    if ($ext === false) {
        return false;
    }

    if (!is_dir(__DIR__ . '/uploads')) {
        mkdir(__DIR__ . '/uploads', 0755, true);
    }

    $file_name = date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = __DIR__ . '/uploads/' . $file_name;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        $error = 'Gagal menyimpan gambar.';
        return false;
    }

    return $file_name;
}

function delete_uploaded_image($file_name) {
    if (!$file_name) {
        return;
    }
    $path = __DIR__ . '/uploads/' . basename($file_name);
    if (file_exists($path)) {
        unlink($path);
    }
}

function ensure_schema($conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS berita_views (
        id INT AUTO_INCREMENT PRIMARY KEY,
        berita_id INT NOT NULL,
        viewed_at DATETIME NOT NULL,
        ip_address VARCHAR(45) DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        INDEX (berita_id),
        INDEX (viewed_at)
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS berita_shares (
        id INT AUTO_INCREMENT PRIMARY KEY,
        berita_id INT NOT NULL,
        platform VARCHAR(30) NOT NULL,
        shared_at DATETIME NOT NULL,
        ip_address VARCHAR(45) DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        INDEX (berita_id),
        INDEX (platform),
        INDEX (shared_at)
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");

    $result_updated_at = $conn->query("SHOW COLUMNS FROM berita LIKE 'updated_at'");
    if ($result_updated_at && $result_updated_at->num_rows === 0) {
        $conn->query("ALTER TABLE berita ADD COLUMN updated_at DATETIME NULL DEFAULT NULL");
    }

    $result_slug = $conn->query("SHOW COLUMNS FROM berita LIKE 'slug'");
    if ($result_slug && $result_slug->num_rows === 0) {
        $conn->query("ALTER TABLE berita ADD COLUMN slug VARCHAR(255) NULL");
    }

    $result_status = $conn->query("SHOW COLUMNS FROM berita LIKE 'status'");
    if ($result_status && $result_status->num_rows === 0) {
        $conn->query("ALTER TABLE berita ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'published'");
    }

    $conn->query("UPDATE berita SET status='published' WHERE status IS NULL OR status=''");

    $stmt = $conn->prepare("SELECT id, judul FROM berita WHERE slug IS NULL OR slug = ''");
    $stmt->execute();
    $rows = $stmt->get_result();
    while ($row = $rows->fetch_assoc()) {
        $new_slug = generate_unique_slug($conn, $row['judul'], (int)$row['id']);
        $update = $conn->prepare("UPDATE berita SET slug = ? WHERE id = ?");
        $id = (int)$row['id'];
        $update->bind_param('si', $new_slug, $id);
        $update->execute();
        $update->close();
    }
    $stmt->close();

    $seen = array();
    $all_slug_stmt = $conn->prepare("SELECT id, judul, slug FROM berita ORDER BY id ASC");
    $all_slug_stmt->execute();
    $all_rows = $all_slug_stmt->get_result();
    while ($row = $all_rows->fetch_assoc()) {
        $current_slug = (string)$row['slug'];
        $id = (int)$row['id'];
        if ($current_slug === '' || isset($seen[$current_slug])) {
            $new_slug = generate_unique_slug($conn, $row['judul'], $id);
            $update_dup = $conn->prepare("UPDATE berita SET slug = ? WHERE id = ?");
            $update_dup->bind_param('si', $new_slug, $id);
            $update_dup->execute();
            $update_dup->close();
            $seen[$new_slug] = true;
        } else {
            $seen[$current_slug] = true;
        }
    }
    $all_slug_stmt->close();

    $index_slug = $conn->query("SHOW INDEX FROM berita WHERE Key_name = 'uniq_slug'");
    if ($index_slug && $index_slug->num_rows === 0) {
        $conn->query("ALTER TABLE berita ADD UNIQUE INDEX uniq_slug (slug)");
    }

    $admin_count = $conn->query("SELECT COUNT(*) AS total FROM admins");
    $admin_row = $admin_count ? $admin_count->fetch_assoc() : array('total' => 0);
    if ((int)$admin_row['total'] === 0) {
        $default_user = 'admin';
        $default_hash = password_hash('12345', PASSWORD_DEFAULT);
        $insert = $conn->prepare("INSERT INTO admins (username, password_hash) VALUES (?, ?)");
        $insert->bind_param('ss', $default_user, $default_hash);
        $insert->execute();
        $insert->close();
    }
}

function run_daily_backup($host, $user, $pass, $db_name) {
    $backup_dir = __DIR__ . '/backups';
    if (!is_dir($backup_dir)) {
        mkdir($backup_dir, 0755, true);
    }

    $today = date('Y-m-d');
    $backup_file = $backup_dir . '/' . $db_name . '-' . $today . '.sql';
    if (file_exists($backup_file)) {
        return array(
            'ok' => true,
            'message' => 'Backup harian sudah tersedia: ' . basename($backup_file),
            'file' => $backup_file
        );
    }

    $candidates = array(
        'C:\\xampp\\mysql\\bin\\mysqldump.exe',
        'mysqldump'
    );

    foreach ($candidates as $dump_bin) {
        $quoted_bin = strpos($dump_bin, ' ') !== false || strpos($dump_bin, '\\') !== false ? '"' . $dump_bin . '"' : $dump_bin;
        $quote = function ($arg) {
            return '"' . str_replace('"', '\\"', (string)$arg) . '"';
        };

        $cmd = $quoted_bin . ' --default-character-set=utf8mb4 --host=' . $quote($host) . ' --user=' . $quote($user);
        if ($pass !== '') {
            $cmd .= ' --password=' . $quote($pass);
        }
        $cmd .= ' ' . $quote($db_name) . ' > ' . $quote($backup_file) . ' 2>&1';

        exec($cmd, $output, $code);
        if ($code === 0 && file_exists($backup_file) && filesize($backup_file) > 0) {
            return array(
                'ok' => true,
                'message' => 'Backup otomatis berhasil: ' . basename($backup_file),
                'file' => $backup_file
            );
        }
    }

    if (file_exists($backup_file) && filesize($backup_file) === 0) {
        unlink($backup_file);
    }

    return array(
        'ok' => false,
        'message' => 'Backup otomatis gagal. Pastikan mysqldump tersedia.'
    );
}

function build_article_url($id, $slug = '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $base_path = rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'])), '/');
    $url = $scheme . '://' . $host . ($base_path ? $base_path : '') . '/detail.php?id=' . (int)$id;
    if ($slug !== '') {
        $url .= '&slug=' . rawurlencode($slug);
    }
    return $url;
}

function excerpt_text($text, $length = 160) {
    $clean = strip_tags((string)$text);
    if (function_exists('mb_substr')) {
        return mb_substr($clean, 0, $length);
    }
    return substr($clean, 0, $length);
}

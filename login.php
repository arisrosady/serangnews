<?php
session_start();
if (isset($_POST['login'])) {
    if ($_POST['user'] == 'admin' && $_POST['pass'] == '12345') {
        $_SESSION['admin'] = true;
        header("Location: index.php");
        exit;
    } else { $error = "Salah!"; }
}
?>
<!DOCTYPE html>
<html>
<head><script src="https://cdn.tailwindcss.com"></script></head>
<body class="bg-gray-200 h-screen flex items-center justify-center">
    <form method="POST" class="bg-white p-8 rounded shadow w-96">
        <h2 class="text-center font-bold mb-6 text-red-600">LOGIN ADMIN</h2>
        <?php if (isset($error)): ?><p class="text-red-500 text-xs mb-4 text-center"><?php echo $error; ?></p><?php endif; ?>
        <input type="text" name="user" placeholder="User" class="w-full p-2 mb-4 border rounded" required>
        <input type="password" name="pass" placeholder="Pass" class="w-full p-2 mb-4 border rounded" required>
        <button name="login" class="w-full bg-red-600 text-white p-2 rounded">MASUK</button>
    </form>
</body>
</html>

<?php

require_once __DIR__ . '/lib/Auth.php';

Auth::start();

if (Auth::isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$redirect = Auth::sanitizeRedirect($_GET['redirect'] ?? null);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $redirect = Auth::sanitizeRedirect($_POST['redirect'] ?? $redirect);

    if (Auth::login((string) $username, (string) $password)) {
        header('Location: ' . $redirect);
        exit;
    }

    $error = 'Kullanici adi veya sifre hatali.';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giris - DESKMAP</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body class="login-body">
    <main class="login-page">
        <section class="login-card" aria-label="Giris">
            <div class="login-brand">
                <img class="login-logo" src="assets/uploads/DESKMAP400200.png" alt="DESKMAP Logo">
                <div class="login-title">DESKMAP</div>
                <div class="login-subtitle muted">Departman masa ve envanter takip sistemi</div>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-error" role="alert">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" class="login-form" autocomplete="off">
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
                <div class="form-control">
                    <label for="username">Kullanici Adi</label>
                    <input type="text" id="username" name="username" required autofocus>
                </div>
                <div class="form-control">
                    <label for="password">Sifre</label>
                    <input type="password" id="password" name="password" required>
                </div>
                <button type="submit" class="primary-btn">Giris Yap</button>
            </form>
        </section>
    </main>
</body>
</html>

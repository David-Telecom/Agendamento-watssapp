<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/functions.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: painel.php');
    exit;
}

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $username = trim((string) ($_POST['usuario'] ?? ''));
    $password = (string) ($_POST['senha'] ?? '');
    $statement = $pdo->prepare('SELECT id, usuario, senha_hash FROM admin WHERE usuario = :usuario LIMIT 1');
    $statement->execute([':usuario' => $username]);
    $admin = $statement->fetch();
    if ($admin && password_verify($password, $admin['senha_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_usuario'] = $admin['usuario'];
        header('Location: painel.php');
        exit;
    }
    $error = 'Usuário ou senha incorretos.';
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acesso administrativo | AgendaFácil Pro</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="flex min-h-screen items-center justify-center bg-stone-100 px-4 py-10 text-stone-800">
<main class="w-full max-w-md rounded-3xl bg-white p-7 shadow-xl shadow-stone-200/70 sm:p-9">
    <a href="index.php" class="text-sm font-semibold text-fuchsia-700">← Voltar ao site</a>
    <div class="mt-8"><?php
        $storeStatement = $pdo->prepare('SELECT * FROM config_loja ORDER BY id LIMIT 1');
        $storeStatement->execute();
        $store = $storeStatement->fetch();
        include __DIR__ . '/includes/marca.php';
    ?></div>
    <h1 class="mt-2 text-3xl font-black">Acesso administrativo</h1>
    <p class="mt-2 text-sm text-stone-600">Entre para gerenciar sua agenda e seu negócio.</p>
    <?php if ($error !== ''): ?>
        <p role="alert" class="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" class="mt-6 space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label class="block">
            <span class="mb-1.5 block text-sm font-semibold">Usuário</span>
            <input name="usuario" value="<?= e($username) ?>" autocomplete="username" required class="w-full rounded-xl border border-stone-300 px-3 py-3 outline-none focus:border-fuchsia-600 focus:ring-2 focus:ring-fuchsia-200">
        </label>
        <label class="block">
            <span class="mb-1.5 block text-sm font-semibold">Senha</span>
            <input type="password" name="senha" autocomplete="current-password" required class="w-full rounded-xl border border-stone-300 px-3 py-3 outline-none focus:border-fuchsia-600 focus:ring-2 focus:ring-fuchsia-200">
        </label>
        <button class="w-full rounded-xl bg-fuchsia-700 px-5 py-3.5 font-bold text-white transition hover:bg-fuchsia-800">Entrar no painel</button>
    </form>
</main>
</body>
</html>

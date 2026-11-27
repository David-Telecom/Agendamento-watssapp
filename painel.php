<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/functions.php';
require_admin();

$allowedStatuses = ['Pendente', 'Confirmado', 'Concluído', 'Cancelado'];
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
$activeTab = (string) ($_GET['aba'] ?? 'agenda');
if (!in_array($activeTab, ['agenda', 'servicos', 'negocio'], true)) {
    $activeTab = 'agenda';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'status') {
            $appointmentId = filter_var($_POST['agendamento_id'] ?? null, FILTER_VALIDATE_INT);
            $status = (string) ($_POST['status'] ?? '');
            if (!$appointmentId || !in_array($status, $allowedStatuses, true)) {
                throw new InvalidArgumentException('Ação de agendamento inválida.');
            }
            $statement = $pdo->prepare('UPDATE agendamentos SET status = :status WHERE id = :id');
            $statement->execute([':status' => $status, ':id' => $appointmentId]);
            $flash = 'Status do agendamento atualizado.';
        } elseif ($action === 'adicionar_servico') {
            $name = trim((string) ($_POST['nome'] ?? ''));
            $description = trim((string) ($_POST['descricao'] ?? ''));
            $price = filter_var($_POST['preco'] ?? null, FILTER_VALIDATE_FLOAT);
            $duration = filter_var($_POST['duracao_min'] ?? null, FILTER_VALIDATE_INT);
            if ($name === '' || mb_strlen($name) > 100 || mb_strlen($description) > 500 ||
                $price === false || $price < 0 || $price > 1000000 ||
                $duration === false || $duration < 15 || $duration > 1440) {
                throw new InvalidArgumentException('Confira o nome, a descrição, o preço e a duração informados.');
            }
            $statement = $pdo->prepare(
                'INSERT INTO servicos (nome, descricao, duracao_min, preco, ativo)
                 VALUES (:nome, :descricao, :duracao, :preco, 1)'
            );
            $statement->execute([
                ':nome' => $name,
                ':descricao' => $description,
                ':duracao' => $duration,
                ':preco' => $price,
            ]);
            $activeTab = 'servicos';
            $flash = 'Serviço adicionado com sucesso.';
        } elseif ($action === 'alternar_servico') {
            $serviceId = filter_var($_POST['servico_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$serviceId) {
                throw new InvalidArgumentException('Serviço inválido.');
            }
            $statement = $pdo->prepare('UPDATE servicos SET ativo = CASE WHEN ativo = 1 THEN 0 ELSE 1 END WHERE id = :id');
            $statement->execute([':id' => $serviceId]);
            $activeTab = 'servicos';
            $flash = 'Disponibilidade do serviço atualizada.';
        } elseif ($action === 'excluir_servico') {
            $serviceId = filter_var($_POST['servico_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$serviceId) {
                throw new InvalidArgumentException('Serviço inválido.');
            }
            $statement = $pdo->prepare('DELETE FROM servicos WHERE id = :id');
            $statement->execute([':id' => $serviceId]);
            $activeTab = 'servicos';
            $flash = 'Serviço removido. Os agendamentos anteriores foram preservados.';
        } elseif ($action === 'atualizar_negocio') {
            $name = trim((string) ($_POST['nome_empresa'] ?? ''));
            $subtitle = trim((string) ($_POST['subtitulo'] ?? ''));
            $whatsapp = trim((string) ($_POST['whatsapp'] ?? ''));
            $address = trim((string) ($_POST['endereco'] ?? ''));
            $color = trim((string) ($_POST['cor_primaria'] ?? '#c026d3'));
            if ($name === '' || mb_strlen($name) > 120 || mb_strlen($subtitle) > 240 ||
                mb_strlen($address) > 240 || !preg_match('/^[0-9+().\-\s]{8,25}$/', $whatsapp) ||
                strlen(whatsapp_digits($whatsapp)) < 10 || !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                throw new InvalidArgumentException('Confira os dados do negócio e o WhatsApp com DDD.');
            }
            $statement = $pdo->prepare(
                'UPDATE config_loja
                 SET nome_empresa = :nome, subtitulo = :subtitulo, whatsapp = :whatsapp,
                     endereco = :endereco, cor_primaria = :cor
                 WHERE id = (SELECT id FROM config_loja ORDER BY id LIMIT 1)'
            );
            $statement->execute([
                ':nome' => $name,
                ':subtitulo' => $subtitle,
                ':whatsapp' => whatsapp_digits($whatsapp),
                ':endereco' => $address,
                ':cor' => $color,
            ]);
            $activeTab = 'negocio';
            $flash = 'Dados do negócio atualizados.';
        } elseif ($action === 'enviar_logo') {
            $upload = $_FILES['logo_personalizada'] ?? null;
            if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
                !isset($upload['tmp_name'], $upload['size']) || !is_uploaded_file($upload['tmp_name'])) {
                throw new InvalidArgumentException('Selecione um arquivo PNG ou JPG válido.');
            }
            if ((int) $upload['size'] < 1 || (int) $upload['size'] > 3 * 1024 * 1024) {
                throw new InvalidArgumentException('A logo deve ter no máximo 3 MB.');
            }
            $imageInfo = getimagesize($upload['tmp_name']);
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $fileInfo->file($upload['tmp_name']);
            if ($imageInfo === false || !in_array($mimeType, ['image/png', 'image/jpeg'], true) ||
                !in_array($imageInfo[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true) ||
                $imageInfo[0] > 3000 || $imageInfo[1] > 3000) {
                throw new InvalidArgumentException('Envie uma imagem PNG ou JPG válida de até 3000 × 3000 pixels.');
            }
            $uploadDirectory = __DIR__ . '/uploads';
            if (!is_dir($uploadDirectory) &&
                !mkdir($uploadDirectory, 0755, true) &&
                !is_dir($uploadDirectory)) {
                throw new RuntimeException('Não foi possível criar a pasta de uploads.');
            }
            if (!move_uploaded_file($upload['tmp_name'], $uploadDirectory . '/logo_custom.png')) {
                throw new RuntimeException('Não foi possível salvar a logo enviada.');
            }
            $activeTab = 'negocio';
            $flash = 'Logo personalizada atualizada.';
        } elseif ($action === 'remover_logo') {
            $customLogo = __DIR__ . '/uploads/logo_custom.png';
            if (is_file($customLogo) && !unlink($customLogo)) {
                throw new RuntimeException('Não foi possível remover a logo personalizada.');
            }
            $activeTab = 'negocio';
            $flash = 'Logo personalizada removida. A logo gerada automaticamente está ativa.';
        } else {
            throw new InvalidArgumentException('Ação não reconhecida.');
        }
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $flash = $exception->getMessage();
        $activeTab = match ($action) {
            'adicionar_servico', 'alternar_servico', 'excluir_servico' => 'servicos',
            'atualizar_negocio', 'enviar_logo', 'remover_logo' => 'negocio',
            default => 'agenda',
        };
    }

    $_SESSION['flash'] = $flash;
    header('Location: painel.php?aba=' . rawurlencode($activeTab));
    exit;
}

$storeStatement = $pdo->prepare('SELECT * FROM config_loja ORDER BY id LIMIT 1');
$storeStatement->execute();
$store = $storeStatement->fetch();
$today = date('Y-m-d');
$statement = $pdo->prepare(
    'SELECT
        SUM(CASE WHEN status = :pendente THEN 1 ELSE 0 END) AS pendentes,
        SUM(CASE WHEN status = :concluido THEN 1 ELSE 0 END) AS concluidos,
        SUM(CASE WHEN status != :cancelado THEN COALESCE(preco, 0) ELSE 0 END) AS faturamento
     FROM agendamentos a
     LEFT JOIN servicos s ON s.id = a.servico_id
     WHERE data_agendamento = :data'
);
$statement->execute([
    ':pendente' => 'Pendente',
    ':concluido' => 'Concluído',
    ':cancelado' => 'Cancelado',
    ':data' => $today,
]);
$summary = $statement->fetch() ?: ['pendentes' => 0, 'concluidos' => 0, 'faturamento' => 0];
$statement = $pdo->prepare(
    'SELECT a.*, s.nome AS servico_nome, s.preco AS servico_preco
     FROM agendamentos a LEFT JOIN servicos s ON s.id = a.servico_id
     ORDER BY a.data_agendamento ASC, a.horario_agendamento ASC'
);
$statement->execute();
$appointments = $statement->fetchAll();
$statement = $pdo->prepare('SELECT * FROM servicos ORDER BY ativo DESC, nome ASC');
$statement->execute();
$services = $statement->fetchAll();
$statement = $pdo->prepare('SELECT COUNT(*) FROM agendamentos WHERE data_agendamento = :data');
$statement->execute([':data' => $today]);
$todayCount = (int) $statement->fetchColumn();

$tabs = [
    'agenda' => 'Agenda de Clientes',
    'servicos' => 'Gerenciar Serviços',
    'negocio' => 'Personalizar Negócio',
];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="<?= e($store['cor_primaria']) ?>">
    <title>Painel | <?= e($store['nome_empresa']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>:root { --brand: <?= e($store['cor_primaria']) ?>; }.brand-bg { background-color: var(--brand); }.brand-text { color: var(--brand); }</style>
</head>
<body class="min-h-screen bg-stone-100 text-stone-800 antialiased">
<header class="bg-white shadow-sm">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
        <div class="text-stone-800"><?php include __DIR__ . '/includes/marca.php'; ?></div>
        <div class="flex items-center gap-3">
            <span class="hidden text-sm text-stone-500 sm:inline">Olá, <?= e($_SESSION['admin_usuario'] ?? 'admin') ?></span>
            <a href="logout.php" class="rounded-lg border border-stone-300 px-3 py-2 text-sm font-semibold hover:bg-stone-50">Sair</a>
        </div>
    </div>
</header>
<main class="mx-auto max-w-7xl px-4 py-7 sm:px-6 lg:px-8">
    <?php if ($flash !== ''): ?>
        <div role="status" class="mb-6 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900"><?= e($flash) ?></div>
    <?php endif; ?>
    <section aria-label="Resumo de hoje" class="grid gap-4 sm:grid-cols-3">
        <article class="rounded-2xl bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-stone-500">Agendamentos de hoje</p>
            <p class="mt-2 text-3xl font-black"><?= e($todayCount) ?></p>
        </article>
        <article class="rounded-2xl bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-stone-500">Pendentes · hoje</p>
            <p class="mt-2 text-3xl font-black text-amber-600"><?= e((int) ($summary['pendentes'] ?? 0)) ?></p>
        </article>
        <article class="rounded-2xl bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-stone-500">Concluídos · hoje</p>
            <p class="mt-2 text-3xl font-black text-emerald-700"><?= e((int) ($summary['concluidos'] ?? 0)) ?></p>
            <p class="mt-1 text-sm text-stone-500">Faturamento estimado: <?= e(format_brl($summary['faturamento'] ?? 0)) ?></p>
        </article>
    </section>

    <nav aria-label="Seções do painel" class="mt-7 flex gap-2 overflow-x-auto border-b border-stone-200">
        <?php foreach ($tabs as $tabKey => $tabLabel): ?>
            <a href="painel.php?aba=<?= e($tabKey) ?>" class="whitespace-nowrap border-b-2 px-4 py-3 text-sm font-semibold <?= $activeTab === $tabKey ? 'border-fuchsia-700 text-fuchsia-800' : 'border-transparent text-stone-500 hover:text-stone-800' ?>">
                <?= e($tabLabel) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if ($activeTab === 'agenda'): ?>
        <section class="mt-6">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="text-2xl font-bold">Agenda de Clientes</h2>
                    <p class="mt-1 text-sm text-stone-500">Todos os horários, em ordem cronológica.</p>
                </div>
            </div>
            <?php if ($appointments === []): ?>
                <div class="rounded-2xl border border-dashed border-stone-300 bg-white p-10 text-center text-stone-500">Ainda não há agendamentos.</div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($appointments as $appointment): ?>
                        <?php
                        $statusStyle = match ($appointment['status']) {
                            'Confirmado' => 'bg-blue-100 text-blue-800',
                            'Concluído' => 'bg-emerald-100 text-emerald-800',
                            'Cancelado' => 'bg-rose-100 text-rose-800',
                            default => 'bg-amber-100 text-amber-800',
                        };
                        ?>
                        <article class="rounded-2xl bg-white p-5 shadow-sm">
                            <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="font-bold"><?= e($appointment['cliente_nome']) ?></h3>
                                        <span class="rounded-full px-2.5 py-1 text-xs font-bold <?= e($statusStyle) ?>"><?= e($appointment['status']) ?></span>
                                    </div>
                                    <p class="mt-1 text-sm text-stone-600">
                                        <?= e($appointment['servico_nome'] ?? 'Serviço removido') ?>
                                        · <?= e(date('d/m/Y', strtotime($appointment['data_agendamento']))) ?>
                                        às <?= e($appointment['horario_agendamento']) ?>
                                        <?php if ($appointment['servico_preco'] !== null): ?> · <?= e(format_brl($appointment['servico_preco'])) ?><?php endif; ?>
                                    </p>
                                    <p class="mt-1 text-sm text-stone-500"><?= e($appointment['cliente_whatsapp']) ?></p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <?php foreach (['Confirmado', 'Concluído', 'Cancelado'] as $nextStatus): ?>
                                        <?php if ($appointment['status'] !== $nextStatus): ?>
                                            <form method="post">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="status">
                                                <input type="hidden" name="agendamento_id" value="<?= e($appointment['id']) ?>">
                                                <input type="hidden" name="status" value="<?= e($nextStatus) ?>">
                                                <button class="rounded-lg border border-stone-300 px-3 py-2 text-xs font-semibold hover:bg-stone-50"><?= e($nextStatus) ?></button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <a class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-bold text-white hover:bg-emerald-700"
                                       href="https://wa.me/<?= e(whatsapp_digits((string) $appointment['cliente_whatsapp'])) ?>" target="_blank" rel="noopener noreferrer">
                                        Chamar no WhatsApp
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php elseif ($activeTab === 'servicos'): ?>
        <section class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(280px,.7fr)]">
            <div>
                <h2 class="mb-4 text-2xl font-bold">Seus serviços</h2>
                <div class="space-y-3">
                    <?php foreach ($services as $service): ?>
                        <article class="flex flex-col justify-between gap-4 rounded-2xl bg-white p-5 shadow-sm sm:flex-row sm:items-center">
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="font-bold"><?= e($service['nome']) ?></h3>
                                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold <?= (int) $service['ativo'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-stone-100 text-stone-600' ?>">
                                        <?= (int) $service['ativo'] === 1 ? 'Ativo' : 'Inativo' ?>
                                    </span>
                                </div>
                                <p class="mt-1 text-sm text-stone-500"><?= e($service['descricao']) ?></p>
                                <p class="mt-2 text-sm font-semibold"><?= e(format_brl($service['preco'])) ?> · <?= e($service['duracao_min']) ?> min</p>
                            </div>
                            <div class="flex gap-2">
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="alternar_servico">
                                    <input type="hidden" name="servico_id" value="<?= e($service['id']) ?>">
                                    <button class="rounded-lg border border-stone-300 px-3 py-2 text-sm font-semibold hover:bg-stone-50"><?= (int) $service['ativo'] === 1 ? 'Desativar' : 'Ativar' ?></button>
                                </form>
                                <form method="post" onsubmit="return confirm('Excluir este serviço? Os agendamentos existentes serão mantidos.');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="excluir_servico">
                                    <input type="hidden" name="servico_id" value="<?= e($service['id']) ?>">
                                    <button class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Excluir</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
            <aside class="h-fit rounded-2xl bg-white p-5 shadow-sm">
                <h2 class="text-xl font-bold">Adicionar serviço</h2>
                <form method="post" class="mt-4 space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="adicionar_servico">
                    <label class="block">
                        <span class="mb-1 block text-sm font-semibold">Nome</span>
                        <input name="nome" maxlength="100" required class="w-full rounded-lg border border-stone-300 px-3 py-2.5">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-semibold">Descrição</span>
                        <textarea name="descricao" maxlength="500" rows="3" class="w-full rounded-lg border border-stone-300 px-3 py-2.5"></textarea>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="block">
                            <span class="mb-1 block text-sm font-semibold">Preço (R$)</span>
                            <input name="preco" type="number" min="0" max="1000000" step="0.01" required class="w-full rounded-lg border border-stone-300 px-3 py-2.5">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-sm font-semibold">Duração (min)</span>
                            <input name="duracao_min" type="number" min="15" max="1440" step="15" value="60" required class="w-full rounded-lg border border-stone-300 px-3 py-2.5">
                        </label>
                    </div>
                    <button class="w-full rounded-xl bg-fuchsia-700 px-4 py-3 font-bold text-white hover:bg-fuchsia-800">Salvar serviço</button>
                </form>
            </aside>
        </section>
    <?php else: ?>
        <section class="mt-6 max-w-2xl rounded-2xl bg-white p-6 shadow-sm sm:p-8">
            <h2 class="text-2xl font-bold">Personalizar seu negócio</h2>
            <p class="mt-1 text-sm text-stone-500">Adapte a página pública para sua marca e seu segmento.</p>
            <div class="mt-5 flex items-center gap-4 rounded-xl bg-stone-50 p-4">
                <img src="logo.php?v=<?= e(time()) ?>" alt="Prévia da logo" class="h-16 w-56 rounded-lg bg-white object-contain p-1 shadow-sm">
                <div>
                    <p class="font-semibold"><?= is_file(__DIR__ . '/uploads/logo_custom.png') ? 'Logo personalizada ativa' : 'Logo gerada automaticamente' ?></p>
                    <p class="mt-1 text-sm text-stone-500">PNG ou JPG · até 3 MB · máximo 3000 × 3000 px</p>
                </div>
            </div>
            <form method="post" enctype="multipart/form-data" class="mt-4 rounded-xl border border-stone-200 p-4">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="enviar_logo">
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">Enviar uma logo personalizada</span>
                    <input type="file" name="logo_personalizada" accept="image/png,image/jpeg" required class="block w-full text-sm text-stone-600 file:mr-3 file:rounded-lg file:border-0 file:bg-fuchsia-50 file:px-3 file:py-2 file:font-semibold file:text-fuchsia-800">
                </label>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button class="rounded-lg bg-fuchsia-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-fuchsia-800">Enviar logo</button>
                </div>
            </form>
            <?php if (is_file(__DIR__ . '/uploads/logo_custom.png')): ?>
                <form method="post" class="mt-3">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="remover_logo">
                    <button class="rounded-lg border border-rose-200 px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-50">Remover logo personalizada</button>
                </form>
            <?php endif; ?>
            <form method="post" class="mt-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="atualizar_negocio">
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">Nome da empresa</span>
                    <input name="nome_empresa" maxlength="120" value="<?= e($store['nome_empresa']) ?>" required class="w-full rounded-xl border border-stone-300 px-3 py-3">
                </label>
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">Subtítulo / descrição</span>
                    <input name="subtitulo" maxlength="240" value="<?= e($store['subtitulo']) ?>" class="w-full rounded-xl border border-stone-300 px-3 py-3">
                </label>
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">WhatsApp da empresa com DDD e código do país</span>
                    <input name="whatsapp" maxlength="25" value="<?= e($store['whatsapp']) ?>" required class="w-full rounded-xl border border-stone-300 px-3 py-3" placeholder="5511999999999">
                </label>
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">Endereço</span>
                    <input name="endereco" maxlength="240" value="<?= e($store['endereco']) ?>" class="w-full rounded-xl border border-stone-300 px-3 py-3">
                </label>
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">Cor principal</span>
                    <input name="cor_primaria" type="color" value="<?= e($store['cor_primaria']) ?>" class="h-12 w-full rounded-xl border border-stone-300 bg-white p-1">
                </label>
                <button class="w-full rounded-xl bg-fuchsia-700 px-5 py-3.5 font-bold text-white transition hover:bg-fuchsia-800">Salvar personalização</button>
            </form>
        </section>
    <?php endif; ?>
    <p class="mt-8 text-center text-sm text-stone-500"><a href="index.php" class="font-semibold text-fuchsia-700 hover:underline">Ver página pública</a></p>
</main>
</body>
</html>

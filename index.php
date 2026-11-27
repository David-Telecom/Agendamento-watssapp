<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/functions.php';

$storeStatement = $pdo->prepare('SELECT * FROM config_loja ORDER BY id LIMIT 1');
$storeStatement->execute();
$store = $storeStatement->fetch();
$serviceStatement = $pdo->prepare('SELECT * FROM servicos WHERE ativo = 1 ORDER BY nome');
$serviceStatement->execute();
$services = $serviceStatement->fetchAll();

$message = '';
$confirmation = null;
$selectedServiceId = '';
$selectedDate = '';
$selectedTime = '';
$clientName = '';
$clientWhatsapp = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $selectedServiceId = trim((string) ($_POST['servico_id'] ?? ''));
    $selectedDate = trim((string) ($_POST['data_agendamento'] ?? ''));
    $selectedTime = trim((string) ($_POST['horario_agendamento'] ?? ''));
    $clientName = trim((string) ($_POST['cliente_nome'] ?? ''));
    $clientWhatsapp = trim((string) ($_POST['cliente_whatsapp'] ?? ''));
    $service = null;

    if (ctype_digit($selectedServiceId)) {
        $statement = $pdo->prepare('SELECT id, nome, duracao_min, preco FROM servicos WHERE id = :id AND ativo = 1');
        $statement->execute([':id' => (int) $selectedServiceId]);
        $service = $statement->fetch() ?: null;
    }

    $validTime = preg_match('/^(?:09|1[0-7]):(?:00|30)$/', $selectedTime) === 1;
    $validPhone = preg_match('/^[0-9+().\-\s]{8,25}$/', $clientWhatsapp) === 1;
    $errors = [];
    if ($service === null) {
        $errors[] = 'Escolha um serviço disponível.';
    }
    if ($clientName === '' || mb_strlen($clientName) > 100) {
        $errors[] = 'Informe seu nome (até 100 caracteres).';
    }
    if (!$validPhone || strlen(whatsapp_digits($clientWhatsapp)) < 10) {
        $errors[] = 'Informe um número de WhatsApp válido com DDD.';
    }
    if (!is_valid_date($selectedDate) || $selectedDate < date('Y-m-d')) {
        $errors[] = 'Escolha uma data válida a partir de hoje.';
    }
    if (!$validTime) {
        $errors[] = 'Escolha um horário entre 09:00 e 17:30, em intervalos de 30 minutos.';
    }

    if ($service !== null && is_valid_date($selectedDate) && $validTime) {
        $requestedStart = strtotime($selectedDate . ' ' . $selectedTime);
        $requestedEnd = $requestedStart + (int) $service['duracao_min'] * 60;
        $closingTime = strtotime($selectedDate . ' 18:00');
        if ($requestedStart < strtotime($selectedDate . ' 09:00') || $requestedEnd > $closingTime) {
            $errors[] = 'O serviço precisa terminar até as 18:00.';
        }
        if ($selectedDate === date('Y-m-d') && $requestedStart < time()) {
            $errors[] = 'Escolha um horário futuro.';
        }
        $statement = $pdo->prepare(
            'SELECT a.horario_agendamento, s.duracao_min
             FROM agendamentos a
             LEFT JOIN servicos s ON s.id = a.servico_id
             WHERE a.data_agendamento = :data AND a.status != :cancelado'
        );
        $statement->execute([':data' => $selectedDate, ':cancelado' => 'Cancelado']);
        foreach ($statement->fetchAll() as $existing) {
            $existingStart = strtotime($selectedDate . ' ' . $existing['horario_agendamento']);
            $existingEnd = $existingStart + max(30, (int) ($existing['duracao_min'] ?? 30)) * 60;
            if ($requestedStart < $existingEnd && $requestedEnd > $existingStart) {
                $errors[] = 'Esse horário acabou de ser reservado. Escolha outro horário.';
                break;
            }
        }
    }

    if ($errors === []) {
        $statement = $pdo->prepare(
            'INSERT INTO agendamentos
                (cliente_nome, cliente_whatsapp, servico_id, data_agendamento, horario_agendamento, status)
             VALUES (:nome, :whatsapp, :servico, :data, :horario, :status)'
        );
        $statement->execute([
            ':nome' => $clientName,
            ':whatsapp' => whatsapp_digits($clientWhatsapp),
            ':servico' => (int) $service['id'],
            ':data' => $selectedDate,
            ':horario' => $selectedTime,
            ':status' => 'Pendente',
        ]);
        $confirmation = [
            'nome' => $clientName,
            'servico' => $service['nome'],
            'data' => date('d/m/Y', strtotime($selectedDate)),
            'horario' => $selectedTime,
            'preco' => format_brl($service['preco']),
        ];
        $message = 'Agendamento solicitado com sucesso!';
        $selectedServiceId = $selectedDate = $selectedTime = $clientName = $clientWhatsapp = '';
    } else {
        $message = implode(' ', $errors);
    }
}

$businessWhatsapp = whatsapp_digits((string) $store['whatsapp']);
$receiptText = $confirmation === null ? '' : sprintf(
    'Olá! Acabei de solicitar um agendamento na %s.\\nServiço: %s\\nData: %s às %s\\nNome: %s\\nValor: %s',
    $store['nome_empresa'],
    $confirmation['servico'],
    $confirmation['data'],
    $confirmation['horario'],
    $confirmation['nome'],
    $confirmation['preco']
);
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="<?= e($store['cor_primaria']) ?>">
    <title><?= e($store['nome_empresa']) ?> | Agende online</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        :root { --brand: <?= e($store['cor_primaria']) ?>; }
        .brand-bg { background-color: var(--brand); }
        .brand-text { color: var(--brand); }
        .brand-ring:focus { --tw-ring-color: var(--brand); }
    </style>
</head>
<body class="min-h-screen bg-stone-50 text-stone-800 antialiased">
<header class="relative overflow-hidden text-white" style="background: linear-gradient(135deg, <?= e($store['cor_primaria']) ?>, #7c3aed)">
    <div class="mx-auto max-w-5xl px-5 pb-16 pt-12 sm:px-8 sm:pb-20 sm:pt-16">
        <span class="inline-flex rounded-full bg-white/15 px-3 py-1 text-xs font-semibold tracking-wide">AGENDE ONLINE</span>
        <div class="mt-5"><?php include __DIR__ . '/includes/marca.php'; ?></div>
        <h1 class="mt-5 text-2xl font-black tracking-tight sm:text-3xl">Seu próximo momento de cuidado começa aqui</h1>
        <div class="mt-6 flex flex-col gap-2 text-sm text-white/85 sm:flex-row sm:gap-6">
            <p><?= e($store['endereco']) ?></p>
            <p><?= e($store['horario_funcionamento']) ?></p>
        </div>
    </div>
</header>

<main class="mx-auto -mt-7 max-w-5xl px-4 pb-14 sm:px-8">
    <?php if ($message !== ''): ?>
        <div role="status" class="mb-5 rounded-2xl border px-5 py-4 text-sm <?= $confirmation !== null ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-rose-200 bg-rose-50 text-rose-800' ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($confirmation !== null): ?>
        <section class="mb-8 rounded-3xl bg-white p-6 shadow-lg shadow-stone-200/60 sm:p-8">
            <div class="flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-2xl text-emerald-700" aria-hidden="true">✓</div>
            <h2 class="mt-4 text-2xl font-bold">Seu pedido está feito!</h2>
            <p class="mt-1 text-stone-600">Confira os detalhes e fale com a gente para confirmar.</p>
            <div class="mt-5 grid gap-3 rounded-2xl bg-stone-50 p-4 text-sm sm:grid-cols-2">
                <p><strong>Serviço:</strong> <?= e($confirmation['servico']) ?></p>
                <p><strong>Data:</strong> <?= e($confirmation['data']) ?> às <?= e($confirmation['horario']) ?></p>
                <p><strong>Nome:</strong> <?= e($confirmation['nome']) ?></p>
                <p><strong>Valor:</strong> <?= e($confirmation['preco']) ?></p>
            </div>
            <a class="brand-bg mt-5 inline-flex w-full items-center justify-center rounded-xl px-5 py-3 font-semibold text-white transition hover:opacity-90 sm:w-auto"
               href="https://wa.me/<?= e($businessWhatsapp) ?>?text=<?= e(rawurlencode($receiptText)) ?>" target="_blank" rel="noopener noreferrer">
                Enviar Comprovante no WhatsApp
            </a>
        </section>
    <?php endif; ?>

    <div class="grid gap-8 lg:grid-cols-[1fr_1.05fr]">
        <section>
            <div class="mb-4">
                <p class="brand-text text-sm font-bold uppercase tracking-wider">Feito para você</p>
                <h2 class="mt-1 text-2xl font-bold">Nossos serviços</h2>
            </div>
            <div class="space-y-3">
                <?php foreach ($services as $service): ?>
                    <article class="rounded-2xl border border-stone-200 bg-white p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 class="font-bold"><?= e($service['nome']) ?></h3>
                                <p class="mt-1 text-sm leading-6 text-stone-600"><?= e($service['descricao']) ?></p>
                                <p class="mt-3 text-xs font-medium text-stone-500"><?= e($service['duracao_min']) ?> min</p>
                            </div>
                            <span class="brand-text shrink-0 font-bold"><?= e(format_brl($service['preco'])) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php if ($services === []): ?>
                    <p class="rounded-2xl border border-dashed border-stone-300 p-5 text-sm text-stone-600">Novos serviços em breve. Fale conosco pelo WhatsApp.</p>
                <?php endif; ?>
            </div>
        </section>

        <section id="agendar" class="rounded-3xl bg-white p-6 shadow-lg shadow-stone-200/60 sm:p-8">
            <p class="brand-text text-sm font-bold uppercase tracking-wider">É rápido e fácil</p>
            <h2 class="mt-1 text-2xl font-bold">Agende seu horário</h2>
            <p class="mt-2 text-sm text-stone-600">Escolha o serviço e o melhor horário para você.</p>
            <form method="post" class="mt-6 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">Serviço</span>
                    <select name="servico_id" required class="brand-ring w-full rounded-xl border border-stone-300 bg-white px-3 py-3 outline-none focus:ring-2">
                        <option value="">Selecione um serviço</option>
                        <?php foreach ($services as $service): ?>
                            <option value="<?= e($service['id']) ?>" <?= $selectedServiceId === (string) $service['id'] ? 'selected' : '' ?>>
                                <?= e($service['nome']) ?> — <?= e(format_brl($service['preco'])) ?> (<?= e($service['duracao_min']) ?> min)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-semibold">Data</span>
                        <input type="date" name="data_agendamento" min="<?= e(date('Y-m-d')) ?>" value="<?= e($selectedDate) ?>" required class="brand-ring w-full rounded-xl border border-stone-300 px-3 py-3 outline-none focus:ring-2">
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-semibold">Horário</span>
                        <select name="horario_agendamento" required class="brand-ring w-full rounded-xl border border-stone-300 bg-white px-3 py-3 outline-none focus:ring-2">
                            <option value="">Selecione</option>
                            <?php for ($hour = 9; $hour < 18; $hour++): ?>
                                <?php foreach (['00', '30'] as $minute): $timeOption = sprintf('%02d:%s', $hour, $minute); ?>
                                    <option value="<?= e($timeOption) ?>" <?= $selectedTime === $timeOption ? 'selected' : '' ?>><?= e($timeOption) ?></option>
                                <?php endforeach; ?>
                            <?php endfor; ?>
                        </select>
                    </label>
                </div>
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">Seu nome</span>
                    <input type="text" name="cliente_nome" maxlength="100" autocomplete="name" value="<?= e($clientName) ?>" required class="brand-ring w-full rounded-xl border border-stone-300 px-3 py-3 outline-none focus:ring-2" placeholder="Como podemos chamar você?">
                </label>
                <label class="block">
                    <span class="mb-1.5 block text-sm font-semibold">WhatsApp com DDD</span>
                    <input type="tel" name="cliente_whatsapp" maxlength="25" autocomplete="tel" value="<?= e($clientWhatsapp) ?>" required class="brand-ring w-full rounded-xl border border-stone-300 px-3 py-3 outline-none focus:ring-2" placeholder="(11) 99999-9999">
                </label>
                <button type="submit" class="brand-bg w-full rounded-xl px-5 py-3.5 font-bold text-white transition hover:opacity-90">Solicitar agendamento</button>
                <p class="text-center text-xs text-stone-500">Seu horário será confirmado diretamente pelo WhatsApp.</p>
            </form>
        </section>
    </div>
</main>
<footer class="border-t border-stone-200 bg-white px-4 py-6 text-center text-sm text-stone-500">
    <div class="mb-4 flex justify-center text-stone-800"><?php include __DIR__ . '/includes/marca.php'; ?></div>
    <p>© <?= e(date('Y')) ?> <?= e($store['nome_empresa']) ?>. Todos os direitos reservados.</p>
    <a href="login.php" class="mt-2 inline-block text-xs text-stone-400 hover:text-stone-700">Acesso Administrativo</a>
</footer>
</body>
</html>

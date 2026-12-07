<?php
/**
 * api/remocao.php — POST (formulário): registra um pedido de remoção do áudio.
 *
 * Qualquer visitante ou usuário logado pode pedir, informando o motivo e um
 * contato opcional. O pedido fica registrado (tabela remocao_pedidos) para o
 * admin avaliar em admin/remocoes.php — nada é apagado automaticamente.
 * Depois de registrar, volta para a página do ponto com ?remocao=enviado.
 * Pedido duplicado (mesmo usuário logado, ou mesmo contato, com pedido
 * pendente para o mesmo ponto) volta com ?remocao=ja-existe.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    die('Método não permitido.');
}

if (!csrf_check($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    die('Sessão expirada. Recarregue a página do ponto e tente de novo.');
}

$id = (int) ($_POST['ponto_id'] ?? 0);
$motivo = trim((string) ($_POST['motivo'] ?? ''));
$contato = trim((string) ($_POST['contato'] ?? ''));
$voltar_erro = u('ponto.php?id=' . $id . '&remocao=erro#remocao');

if ($id <= 0 || $motivo === '' || mb_strlen($motivo, 'UTF-8') > 2000) {
    header('Location: ' . $voltar_erro);
    exit;
}
if (mb_strlen($contato, 'UTF-8') > 190) {
    $contato = mb_substr($contato, 0, 190, 'UTF-8');
}

$ponto = buscar_ponto($id);
if ($ponto === null || !ponto_visivel_para($ponto, $user)) {
    http_response_code(404);
    die('Ponto não encontrado.');
}

// Pedido duplicado: mesmo usuário (ou mesmo contato) já com pedido pendente.
try {
    if ($user !== null) {
        $stmt = db()->prepare(
            'SELECT 1 FROM remocao_pedidos WHERE ponto_id = ? AND user_id = ? AND status = ? LIMIT 1'
        );
        $stmt->execute([$id, (int) $user['id'], 'pendente']);
    } elseif ($contato !== '') {
        $stmt = db()->prepare(
            'SELECT 1 FROM remocao_pedidos WHERE ponto_id = ? AND contato = ? AND status = ? LIMIT 1'
        );
        $stmt->execute([$id, $contato, 'pendente']);
    } else {
        $stmt = null;
    }
    if ($stmt !== null && $stmt->fetch()) {
        header('Location: ' . u('ponto.php?id=' . $id . '&remocao=ja-existe#remocao'));
        exit;
    }

    $stmt = db()->prepare(
        'INSERT INTO remocao_pedidos (ponto_id, user_id, motivo, contato) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$id, $user !== null ? (int) $user['id'] : null, $motivo, $contato !== '' ? $contato : null]);
} catch (PDOException $e) {
    // Tabela ainda sem a migration 003.
    header('Location: ' . $voltar_erro);
    exit;
}

header('Location: ' . u('ponto.php?id=' . $id . '&remocao=enviado#remocao'));
exit;

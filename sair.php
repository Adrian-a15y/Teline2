
<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

$tokenRecebido = $_POST['token_sair'] ?? '';

if (
    !is_string($tokenRecebido) ||
    empty($_SESSION['token_sair']) ||
    !hash_equals($_SESSION['token_sair'], $tokenRecebido)
) {
    http_response_code(403);
    exit('Não foi possível realizar esta operação.');
}

/*
 * Encerra os dados da conta na sessão.
 */
unset(
    $_SESSION['cliente_id'],
    $_SESSION['cliente_nome'],
    $_SESSION['cliente_email'],
    $_SESSION['cliente_carrinho_carregado'],
    $_SESSION['token_sair']
);

/*
 * Remove da sessão a cópia do carrinho da conta.
 * O carrinho continua salvo no banco de dados.
 */
$_SESSION['carrinho'] = [];

session_regenerate_id(true);

header('Location: login.php?saiu=1');
exit;

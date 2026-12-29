
<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function pagamentoEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/*
 * Verifica o login.
 */
$clienteId = !empty($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

if ($clienteId <= 0) {
    header('Location: login.php?destino=dados_pessoais.php');
    exit;
}

/*
 * Verifica as etapas anteriores.
 */
if (
    empty($_SESSION['checkout']) ||
    (int) ($_SESSION['checkout']['cliente_id'] ?? 0) !== $clienteId
) {
    header('Location: dados_pessoais.php');
    exit;
}

$checkout = $_SESSION['checkout'];

$camposObrigatorios = [
    'nome_cliente',
    'email_cliente',
    'telefone_cliente',
    'tipo_entrega'
];

foreach ($camposObrigatorios as $campo) {
    if (empty($checkout[$campo])) {
        header('Location: dados_pessoais.php');
        exit;
    }
}

if (!in_array($checkout['tipo_entrega'], ['entrega', 'retirada'], true)) {
    header('Location: endereco.php');
    exit;
}

if ($checkout['tipo_entrega'] === 'entrega') {

    $camposEndereco = [
        'cep',
        'endereco',
        'numero',
        'bairro',
        'cidade',
        'estado'
    ];

    foreach ($camposEndereco as $campo) {

        if (empty($checkout[$campo])) {
            header('Location: endereco.php');
            exit;
        }
    }
}

/*
 * Confirma que a conta continua ativa.
 */
try {

    $consultaCliente = $conexao->prepare("
        SELECT id
        FROM clientes
        WHERE id = :id
          AND ativo = 1
        LIMIT 1
    ");

    $consultaCliente->execute([
        ':id' => $clienteId
    ]);

    if (!$consultaCliente->fetch()) {
        header('Location: sair.php');
        exit;
    }

    /*
     * Localiza o carrinho.
     */
    $consultaCarrinho = $conexao->prepare("
        SELECT id
        FROM carrinhos
        WHERE cliente_id = :cliente_id
        LIMIT 1
    ");

    $consultaCarrinho->execute([
        ':cliente_id' => $clienteId
    ]);

    $carrinhoId = (int) $consultaCarrinho->fetchColumn();

    if ($carrinhoId <= 0) {
        header('Location: carrinho.php');
        exit;
    }

    /*
     * Busca os produtos diretamente do banco.
     */
    $consultaItens = $conexao->prepare("
        SELECT
            p.id AS produto_id,
            p.nome,
            p.preco,
            t.id AS tecido_id,
            t.nome AS tecido_nome,
            ic.tamanho,
            ic.quantidade

        FROM itens_carrinho ic

        INNER JOIN produtos p
            ON p.id = ic.produto_id

        INNER JOIN tecidos t
            ON t.id = ic.tecido_id

        INNER JOIN produto_tecidos pt
            ON pt.produto_id = ic.produto_id
           AND pt.tecido_id = ic.tecido_id

        WHERE ic.carrinho_id = :carrinho_id
          AND p.ativo = 1
          AND t.disponivel = 1
    ");

    $consultaItens->execute([
        ':carrinho_id' => $carrinhoId
    ]);

    $itens = $consultaItens->fetchAll();

    if (empty($itens)) {
        header('Location: carrinho.php');
        exit;
    }

} catch (PDOException $erroBanco) {

    error_log($erroBanco->getMessage());

    http_response_code(500);
    die('Não foi possível carregar as informações do pagamento.');
}

/*
 * Token de segurança.
 */
if (empty($_SESSION['token_pagamento'])) {
    $_SESSION['token_pagamento'] = bin2hex(random_bytes(32));
}

$erro = '';

$metodoSelecionado = $_SESSION['checkout']['metodo_pagamento'] ?? '';

$metodosPermitidos = [
    'pix',
    'cartao_credito',
    'cartao_debito'
];

/*
 * Processamento do formulário.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token_pagamento'] ?? '';
    $metodo = $_POST['metodo_pagamento'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['token_pagamento'], $token)
    ) {

        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';

    } elseif (!is_string($metodo) || !in_array($metodo, $metodosPermitidos, true)) {

        $erro = 'Selecione uma forma de pagamento válida.';

    } else {

        /*
         * Salva a escolha temporariamente na sessão.
         */
        $_SESSION['checkout']['cliente_id'] = $clienteId;
        $_SESSION['checkout']['metodo_pagamento'] = $metodo;

        header('Location: revisao.php');
        exit;
    }
}

/*
 * Resumo dos produtos.
 */
$subtotal = 0;
$quantidadeItens = 0;

foreach ($itens as $item) {

    $totalItem = (float) $item['preco'] * (int) $item['quantidade'];

    $subtotal += $totalItem;

    $quantidadeItens += (int) $item['quantidade'];
}

$subtotalFormatado = 'R$ ' . number_format(
    $subtotal,
    2,
    ',',
    '.'
);

$nomesMetodos = [
    'pix' => 'Pix',
    'cartao_credito' => 'Cartão de crédito',
    'cartao_debito' => 'Cartão de débito'
];

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Escolha a forma de pagamento do seu pedido na TELINE.">

    <title>Pagamento | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/checkout.css">

</head>

<body class="pagina-checkout">

<header class="site-header">

    <nav class="navbar" aria-label="Navegação principal">

        <a href="index.php" class="logo-link">
            <img src="assets/imagens/logo_telaine.png" alt="TELINE" class="logo">
        </a>

        <ul class="menu">

            <li><a href="index.php">Início</a></li>
            <li><a href="catalogo.php">Catálogo</a></li>
            <li><a href="minha-conta.php">Minha conta</a></li>
            <li><a href="carrinho.php">Carrinho</a></li>

        </ul>

    </nav>

</header>

<main>

    <div class="checkout-container">

        <div class="checkout-cabecalho">

            <span class="eyebrow">TELINE · FINALIZAÇÃO DA COMPRA</span>

            <h1>Forma de <em>pagamento.</em></h1>

            <p>
                Escolha como deseja realizar o pagamento do seu pedido.
            </p>

        </div>

        <div class="checkout-progresso">

            <span class="checkout-etapa concluida">
                <strong>01</strong>
                Dados pessoais
            </span>

            <span class="checkout-etapa concluida">
                <strong>02</strong>
                Entrega
            </span>

            <span class="checkout-etapa ativa">
                <strong>03</strong>
                Pagamento
            </span>

            <span class="checkout-etapa">
                <strong>04</strong>
                Revisão
            </span>

        </div>

        <div class="checkout-layout">

            <section class="checkout-formulario-container">

                <span class="eyebrow">ETAPA 03</span>

                <h2>Como deseja pagar?</h2>

                <p class="checkout-descricao">
                    Selecione uma das opções disponíveis.
                </p>

                <?php if ($erro !== ''): ?>

                    <div class="checkout-erro" role="alert">
                        <?= pagamentoEscapar($erro) ?>
                    </div>

                <?php endif; ?>

                <form
                    method="POST"
                    action="pagamento.php"
                    class="checkout-formulario"
                >

                    <input
                        type="hidden"
                        name="token_pagamento"
                        value="<?= pagamentoEscapar($_SESSION['token_pagamento']) ?>"
                    >

                    <fieldset class="checkout-pagamento-opcoes">

                        <legend>Formas de pagamento</legend>

                        <label class="checkout-pagamento-opcao">

                            <input
                                type="radio"
                                name="metodo_pagamento"
                                value="pix"
                                <?= $metodoSelecionado === 'pix' ? 'checked' : '' ?>
                                required
                            >

                            <span class="checkout-pagamento-icone">
                                <svg viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="1.6"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    aria-hidden="true">
                                    <path d="M7 7l5-5 5 5-5 5-5-5Z"></path>
                                    <path d="M7 17l5-5 5 5-5 5-5-5Z"></path>
                                    <path d="M2 12l5-5 5 5-5 5-5-5Z"></path>
                                    <path d="M12 12l5-5 5 5-5 5-5-5Z"></path>
                                </svg>
                            </span>

                            <span class="checkout-pagamento-texto">

                                <strong>Pix</strong>

                                <small>
                                    Pagamento por transferência instantânea.
                                </small>

                            </span>

                        </label>

                        <label class="checkout-pagamento-opcao">

                            <input
                                type="radio"
                                name="metodo_pagamento"
                                value="cartao_credito"
                                <?= $metodoSelecionado === 'cartao_credito' ? 'checked' : '' ?>
                                required
                            >

                            <span class="checkout-pagamento-icone">

                                <svg viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="1.6"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    aria-hidden="true">
                                    <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                                    <path d="M2 10h20"></path>
                                    <path d="M6 15h4"></path>
                                </svg>

                            </span>

                            <span class="checkout-pagamento-texto">

                                <strong>Cartão de crédito</strong>

                                <small>
                                    Pagamento com cartão de crédito.
                                </small>

                            </span>

                        </label>

                        <label class="checkout-pagamento-opcao">

                            <input
                                type="radio"
                                name="metodo_pagamento"
                                value="cartao_debito"
                                <?= $metodoSelecionado === 'cartao_debito' ? 'checked' : '' ?>
                                required
                            >

                            <span class="checkout-pagamento-icone">

                                <svg viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="1.6"
                                    stroke-linecap="round" stroke-linejoin="round"
                                    aria-hidden="true">
                                    <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                                    <path d="M2 10h20"></path>
                                    <path d="M6 15h4"></path>
                                    <path d="M15 15h3"></path>
                                </svg>

                            </span>

                            <span class="checkout-pagamento-texto">

                                <strong>Cartão de débito</strong>

                                <small>
                                    Pagamento com cartão de débito.
                                </small>

                            </span>

                        </label>

                    </fieldset>

                    <div class="checkout-pagamento-aviso">

                        <span>✳</span>

                        <p>
                            Os dados financeiros não serão solicitados
                            nem armazenados nesta página. O processamento
                            do pagamento será realizado por um serviço
                            externo seguro, quando integrado.
                        </p>

                    </div>

                    <div class="checkout-acoes">

                        <a href="endereco.php" class="checkout-voltar">
                            ← Voltar
                        </a>

                        <button type="submit" class="checkout-continuar">
                            Continuar <span>→</span>
                        </button>

                    </div>

                </form>

            </section>

            <aside class="checkout-resumo">

                <span class="eyebrow">SEU PEDIDO</span>

                <h2>Resumo da compra</h2>

                <?php foreach ($itens as $item): ?>

                    <?php
                    $totalItem = (float) $item['preco'] *
                        (int) $item['quantidade'];
                    ?>

                    <div class="checkout-resumo-item">

                        <div>

                            <strong>
                                <?= pagamentoEscapar($item['nome']) ?>
                            </strong>

                            <span>
                                Tecido: <?= pagamentoEscapar($item['tecido_nome']) ?>
                            </span>

                            <span>
                                Quantidade: <?= (int) $item['quantidade'] ?>
                            </span>

                        </div>

                        <strong>
                            R$ <?= number_format($totalItem, 2, ',', '.') ?>
                        </strong>

                    </div>

                <?php endforeach; ?>

                <div class="checkout-resumo-linha">

                    <span>Quantidade de itens</span>

                    <strong><?= $quantidadeItens ?></strong>

                </div>

                <div class="checkout-resumo-total">

                    <span>Subtotal</span>

                    <strong><?= $subtotalFormatado ?></strong>

                </div>

                <p class="checkout-resumo-aviso">

                    <?php if ($checkout['tipo_entrega'] === 'retirada'): ?>

                        Retirada presencial sem cobrança de frete.

                    <?php else: ?>

                        O valor da entrega será confirmado antes
                        da finalização do pedido.

                    <?php endif; ?>

                </p>

            </aside>

        </div>

    </div>

</main>

<footer class="footer">

    <div class="footer-main">

        <div class="footer-brand">

            <a href="index.php">
                <img src="assets/imagens/logo_telaine.png" alt="TELINE">
            </a>

            <p>Reaproveitar, criar e transformar.</p>

        </div>

        <div class="footer-links">

            <h2>NAVEGAR</h2>

            <a href="index.php">Início</a>
            <a href="catalogo.php">Catálogo</a>
            <a href="sobre.php">Sobre</a>
            <a href="contato.php">Contato</a>

        </div>

        <div class="footer-about">

            <h2>UMA MARCA COM PROPÓSITO</h2>

            <p>
                Novas possibilidades para tecidos que ainda têm muito a oferecer.
            </p>

        </div>

    </div>

    <div class="footer-bottom">

        <span>© 2026 TELINE</span>

        <span>REAPROVEITAR · CRIAR · TRANSFORMAR</span>

    </div>

</footer>

</body>
</html>


<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function revisaoEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function revisaoMoeda($valor): string
{
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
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
 * Verifica os dados do checkout.
 */
if (
    empty($_SESSION['checkout']) ||
    !is_array($_SESSION['checkout']) ||
    (int) ($_SESSION['checkout']['cliente_id'] ?? 0) !== $clienteId
) {
    header('Location: dados_pessoais.php');
    exit;
}

$checkout = $_SESSION['checkout'];

$metodosPermitidos = [
    'pix',
    'cartao_credito',
    'cartao_debito'
];

if (
    empty($checkout['nome_cliente']) ||
    empty($checkout['email_cliente']) ||
    empty($checkout['telefone_cliente']) ||
    !filter_var($checkout['email_cliente'], FILTER_VALIDATE_EMAIL)
) {
    header('Location: dados_pessoais.php');
    exit;
}

if (
    !in_array($checkout['tipo_entrega'] ?? '', ['entrega', 'retirada'], true)
) {
    header('Location: endereco.php');
    exit;
}

if (
    !in_array($checkout['metodo_pagamento'] ?? '', $metodosPermitidos, true)
) {
    header('Location: pagamento.php');
    exit;
}

/*
 * Valida o endereço de entrega.
 */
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

        if (
            !isset($checkout[$campo]) ||
            !is_string($checkout[$campo]) ||
            trim($checkout[$campo]) === ''
        ) {
            header('Location: endereco.php');
            exit;
        }
    }
}

/*
 * Confirma que a conta continua ativa
 * e carrega o carrinho diretamente do banco.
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

        unset(
            $_SESSION['cliente_id'],
            $_SESSION['cliente_nome'],
            $_SESSION['cliente_email'],
            $_SESSION['cliente_carrinho_carregado'],
            $_SESSION['token_sair'],
            $_SESSION['checkout']
        );

        $_SESSION['carrinho'] = [];

        header('Location: login.php');
        exit;
    }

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

    $consultaItens = $conexao->prepare("
        SELECT
            p.id AS produto_id,
            p.nome,
            p.preco,

            (
                SELECT ip.caminho
                FROM imagens_produtos ip
                WHERE ip.produto_id = p.id
                ORDER BY ip.principal DESC, ip.ordem ASC, ip.id ASC
                LIMIT 1
            ) AS imagem,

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

        ORDER BY p.nome ASC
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

    die('Não foi possível carregar a revisão do pedido.');
}

/*
 * Calcula os valores usando os preços atuais do banco.
 */
$subtotal = 0;
$quantidadeItens = 0;

foreach ($itens as $item) {

    $quantidade = (int) $item['quantidade'];
    $preco = (float) $item['preco'];

    $subtotal += $preco * $quantidade;
    $quantidadeItens += $quantidade;
}

/*
 * Define o frete.
 */
if ($checkout['tipo_entrega'] === 'retirada') {

    $frete = 0.00;

} else {

    $freteSessao = $checkout['valor_frete'] ?? null;

$frete = (
    is_numeric($freteSessao) &&
    (float) $freteSessao >= 0
) ? (float) $freteSessao : null;
}

$total = $frete !== null
    ? $subtotal + $frete
    : null;

/*
 * Nomes apresentados na revisão.
 */
$metodosPagamento = [
    'pix' => 'Pix',
    'cartao_credito' => 'Cartão de crédito',
    'cartao_debito' => 'Cartão de débito'
];

$nomeEntrega = [
    'entrega' => 'Entrega',
    'retirada' => 'Retirada presencial'
];

if (empty($_SESSION['token_revisao'])) {
    $_SESSION['token_revisao'] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Confira os dados e produtos do seu pedido antes de finalizar a compra na TELINE.">

    <title>Revisão do Pedido | TELINE</title>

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

            <h1>Revise seu <em>pedido.</em></h1>

            <p>
                Confira todas as informações antes de confirmar sua compra.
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

            <span class="checkout-etapa concluida">
                <strong>03</strong>
                Pagamento
            </span>

            <span class="checkout-etapa ativa">
                <strong>04</strong>
                Revisão
            </span>

        </div>

        <div class="revisao-layout">

            <section class="revisao-conteudo">

                <article class="revisao-secao">

                    <div class="revisao-secao-cabecalho">

                        <div>
                            <span class="eyebrow">01 · COMPRADOR</span>
                            <h2>Dados pessoais</h2>
                        </div>

                        <a href="dados_pessoais.php">
                            Editar
                        </a>

                    </div>

                    <div class="revisao-dados">

                        <div>
                            <span>Nome completo</span>
                            <strong>
                                <?= revisaoEscapar($checkout['nome_cliente']) ?>
                            </strong>
                        </div>

                        <div>
                            <span>E-mail</span>
                            <strong>
                                <?= revisaoEscapar($checkout['email_cliente']) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Telefone</span>
                            <strong>
                                <?= revisaoEscapar($checkout['telefone_cliente']) ?>
                            </strong>
                        </div>

                    </div>

                </article>

                <article class="revisao-secao">

                    <div class="revisao-secao-cabecalho">

                        <div>
                            <span class="eyebrow">02 · RECEBIMENTO</span>
                            <h2>Entrega ou retirada</h2>
                        </div>

                        <a href="endereco.php">
                            Editar
                        </a>

                    </div>

                    <div class="revisao-dados">

                        <div>
                            <span>Forma de recebimento</span>

                            <strong>
                                <?= revisaoEscapar(
                                    $nomeEntrega[$checkout['tipo_entrega']]
                                ) ?>
                            </strong>
                        </div>

                        <?php if ($checkout['tipo_entrega'] === 'entrega'): ?>

                            <div>
                                <span>CEP</span>
                                <strong>
                                    <?= revisaoEscapar($checkout['cep']) ?>
                                </strong>
                            </div>

                            <div>
                                <span>Endereço</span>
                                <strong>
                                    <?= revisaoEscapar($checkout['endereco']) ?>,
                                    <?= revisaoEscapar($checkout['numero']) ?>
                                </strong>
                            </div>

                            <?php if (!empty($checkout['complemento'])): ?>

                                <div>
                                    <span>Complemento</span>
                                    <strong>
                                        <?= revisaoEscapar($checkout['complemento']) ?>
                                    </strong>
                                </div>

                            <?php endif; ?>

                            <div>
                                <span>Bairro</span>
                                <strong>
                                    <?= revisaoEscapar($checkout['bairro']) ?>
                                </strong>
                            </div>

                            <div>
                                <span>Cidade / Estado</span>
                                <strong>
                                    <?= revisaoEscapar($checkout['cidade']) ?>
                                    / <?= revisaoEscapar($checkout['estado']) ?>
                                </strong>
                            </div>

                        <?php else: ?>

                            <p class="revisao-retirada">
                                A retirada será combinada com a TELINE
                                quando o pedido estiver pronto.
                            </p>

                        <?php endif; ?>

                    </div>

                </article>

                <article class="revisao-secao">

                    <div class="revisao-secao-cabecalho">

                        <div>
                            <span class="eyebrow">03 · PAGAMENTO</span>
                            <h2>Forma de pagamento</h2>
                        </div>

                        <a href="pagamento.php">
                            Editar
                        </a>

                    </div>

                    <div class="revisao-dados">

                        <div>
                            <span>Pagamento escolhido</span>
                            <strong>
                                <?= revisaoEscapar(
                                    $metodosPagamento[$checkout['metodo_pagamento']]
                                ) ?>
                            </strong>
                        </div>

                    </div>

                    <p class="revisao-pagamento-aviso">
                        A cobrança será processada conforme a integração
                        de pagamento disponível.
                    </p>

                </article>

                <article class="revisao-secao">

                    <div class="revisao-secao-cabecalho">

                        <div>
                            <span class="eyebrow">04 · PRODUTOS</span>
                            <h2>Itens do pedido</h2>
                        </div>

                        <a href="carrinho.php">
                            Editar
                        </a>

                    </div>

                    <div class="revisao-produtos">

                        <?php foreach ($itens as $item): ?>

                            <?php

                            $totalItem =
                                (float) $item['preco'] *
                                (int) $item['quantidade'];

                            ?>

                            <article class="revisao-produto">

                                <div class="revisao-produto-imagem">

                                    <?php if (!empty($item['imagem'])): ?>

                                        <?php

                                        $imagemLocal = !preg_match(
                                            '~^https?://~i',
                                            $item['imagem']
                                        );

                                        $imagemValida = !$imagemLocal || is_file(
                                            __DIR__ . '/' . ltrim($item['imagem'], '/')
                                        );

                                        ?>

                                        <?php if ($imagemValida): ?>

                                            <img
                                                src="<?= revisaoEscapar($item['imagem']) ?>"
                                                alt="<?= revisaoEscapar($item['nome']) ?>"
                                                loading="lazy"
                                            >

                                        <?php else: ?>

                                            <span>TELINE</span>

                                        <?php endif; ?>

                                    <?php else: ?>

                                        <span>TELINE</span>

                                    <?php endif; ?>

                                </div>

                                <div class="revisao-produto-informacoes">

                                    <strong>
                                        <?= revisaoEscapar($item['nome']) ?>
                                    </strong>

                                    <span>
                                        Tecido: <?= revisaoEscapar($item['tecido_nome']) ?>
                                    </span>

                                    <span>
                                        Tamanho: <?= revisaoEscapar($item['tamanho']) ?>
                                    </span>

                                    <span>
                                        Quantidade: <?= (int) $item['quantidade'] ?>
                                    </span>

                                    <small>
                                        Valor unitário:
                                        <?= revisaoMoeda($item['preco']) ?>
                                    </small>

                                </div>

                                <strong class="revisao-produto-total">
                                    <?= revisaoMoeda($totalItem) ?>
                                </strong>

                            </article>

                        <?php endforeach; ?>

                    </div>

                </article>

            </section>

            <aside class="revisao-resumo">

                <span class="eyebrow">RESUMO FINAL</span>

                <h2>Seu pedido</h2>

                <div class="revisao-resumo-linha">

                    <span>Quantidade de itens</span>
                    <strong><?= $quantidadeItens ?></strong>

                </div>

                <div class="revisao-resumo-linha">

                    <span>Subtotal dos produtos</span>
                    <strong><?= revisaoMoeda($subtotal) ?></strong>

                </div>

                <div class="revisao-resumo-linha">

                    <span>Entrega / retirada</span>

                    <strong>
                        <?= $frete !== null
                            ? revisaoMoeda($frete)
                            : 'A definir' ?>
                    </strong>

                </div>

                <div class="revisao-resumo-total">

                    <span>Total da compra</span>

                    <strong>
                        <?= $total !== null
                            ? revisaoMoeda($total)
                            : 'A definir' ?>
                    </strong>

                </div>

                <?php if ($frete === null): ?>

                    <div class="revisao-alerta">
                        <span>✳</span>

                        <p>
                            O valor da entrega ainda precisa ser definido
                            pela TELINE. A confirmação ficará disponível
                            depois que esse valor for informado.
                        </p>
                    </div>

                <?php endif; ?>

                <div class="revisao-resumo-nota">

                    <span>✳</span>

                    <p>
                        Suas peças serão produzidas por encomenda,
                        de acordo com a disponibilidade dos tecidos.
                    </p>

                </div>

                <form
                    method="POST"
                    action="finalizar-pedido.php"
                    class="revisao-formulario"
                >

                    <input
                        type="hidden"
                        name="token_revisao"
                        value="<?= revisaoEscapar($_SESSION['token_revisao']) ?>"
                    >

                    <button
                        type="submit"
                        class="revisao-confirmar"
                        <?= $frete === null ? 'disabled' : '' ?>
                    >

                        Confirmar pedido <span>→</span>

                    </button>

                </form>

                <?php if ($frete === null): ?>

                    <p class="revisao-bloqueio">
                        A confirmação estará disponível após a definição do frete.
                    </p>

                <?php else: ?>

                    <p class="revisao-observacao">
                        Revise todas as informações antes de confirmar.
                    </p>

                <?php endif; ?>

                <a href="pagamento.php" class="revisao-voltar">
                    ← Voltar ao pagamento
                </a>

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


<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function confirmadoEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function confirmadoStatus($status): string
{
    $legendas = [
        'aguardando_pagamento' => 'Aguardando pagamento',
        'pagamento_aprovado' => 'Pagamento aprovado',
        'em_producao' => 'Em produção',
        'pronto' => 'Pedido pronto',
        'enviado' => 'Enviado',
        'em_transporte' => 'Em transporte',
        'entregue' => 'Entregue',
        'cancelado' => 'Cancelado'
    ];

    return $legendas[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

$clienteId = !empty($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

if ($clienteId <= 0) {
    header('Location: login.php');
    exit;
}

$pedidoSessao = $_SESSION['pedido_finalizado'] ?? null;

if (
    !is_array($pedidoSessao) ||
    empty($pedidoSessao['id']) ||
    empty($pedidoSessao['codigo'])
) {
    header('Location: minha-conta.php');
    exit;
}

try {

    $consultaPedido = $conexao->prepare("
        SELECT
            id,
            codigo,
            nome_cliente,
            email_cliente,
            tipo_entrega,
            cep,
            endereco,
            numero,
            complemento,
            bairro,
            cidade,
            estado,
            valor_frete,
            valor_total,
            status,
            criado_em

        FROM pedidos

        WHERE id = :id
          AND codigo = :codigo
          AND cliente_id = :cliente_id

        LIMIT 1
    ");

    $consultaPedido->execute([
        ':id' => (int) $pedidoSessao['id'],
        ':codigo' => $pedidoSessao['codigo'],
        ':cliente_id' => $clienteId
    ]);

    $pedido = $consultaPedido->fetch();

    if (!$pedido) {
        header('Location: minha-conta.php');
        exit;
    }

    $consultaItens = $conexao->prepare("
        SELECT
            nome_produto,
            nome_tecido,
            quantidade,
            preco_unitario,
            subtotal,
            observacoes

        FROM itens_pedido

        WHERE pedido_id = :pedido_id

        ORDER BY id ASC
    ");

    $consultaItens->execute([
        ':pedido_id' => $pedido['id']
    ]);

    $itens = $consultaItens->fetchAll();

    $consultaPagamento = $conexao->prepare("
        SELECT metodo, valor, status
        FROM pagamentos
        WHERE pedido_id = :pedido_id
        ORDER BY id DESC
        LIMIT 1
    ");

    $consultaPagamento->execute([
        ':pedido_id' => $pedido['id']
    ]);

    $pagamento = $consultaPagamento->fetch();

} catch (PDOException $erroBanco) {

    error_log($erroBanco->getMessage());

    http_response_code(500);
    die('Não foi possível carregar a confirmação do pedido.');
}

$metodosPagamento = [
    'pix' => 'Pix',
    'cartao_credito' => 'Cartão de crédito',
    'cartao_debito' => 'Cartão de débito'
];

$quantidadeItens = 0;

foreach ($itens as $item) {
    $quantidadeItens += (int) $item['quantidade'];
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Confira a confirmação do seu pedido na TELINE.">

    <title>Pedido Registrado | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/checkout.css">
    <link rel="stylesheet" href="assets/css/pedido-confirmado.css">

</head>

<body class="pagina-pedido-confirmado">

<header class="site-header">

    <nav class="navbar" aria-label="Navegação principal">

        <a href="index.php" class="logo-link">
            <img src="assets/imagens/logo_telaine.png" alt="TELINE" class="logo">
        </a>

        <ul class="menu">
            <li><a href="index.php">Início</a></li>
            <li><a href="catalogo.php">Catálogo</a></li>
            <li><a href="minha-conta.php">Minha conta</a></li>
        </ul>

    </nav>

</header>

<main>

    <div class="pedido-confirmado-container">

        <section class="pedido-confirmado-cabecalho">

            <span class="pedido-confirmado-simbolo">
                ✓
            </span>

            <span class="eyebrow">TELINE · PEDIDO REGISTRADO</span>

            <h1>Seu pedido foi <em>registrado.</em></h1>

            <p>
                Obrigado pela compra, <?= confirmadoEscapar($pedido['nome_cliente']) ?>.
                Seu pedido foi recebido pela TELINE.
            </p>

            <div class="pedido-confirmado-codigo">

                <span>CÓDIGO DO PEDIDO</span>

                <strong>
                    <?= confirmadoEscapar($pedido['codigo']) ?>
                </strong>

                <button
                    type="button"
                    id="copiar-codigo"
                    data-codigo="<?= confirmadoEscapar($pedido['codigo']) ?>"
                >
                    Copiar código
                </button>

            </div>

            <p class="pedido-confirmado-aviso" id="mensagem-copia">
                Guarde esse código para consultar seu pedido.
            </p>

        </section>

        <section class="pedido-confirmado-conteudo">

            <div class="pedido-confirmado-status">

                <div>
                    <span class="eyebrow">SITUAÇÃO ATUAL</span>

                    <h2>
                        <?= confirmadoEscapar(
                            confirmadoStatus($pedido['status'])
                        ) ?>
                    </h2>
                </div>

                <span class="pedido-confirmado-etiqueta">
                    <?= confirmadoEscapar($pedido['codigo']) ?>
                </span>

            </div>

            <div class="pedido-confirmado-dados">

                <article>

                    <span class="eyebrow">COMPRADOR</span>

                    <h3>Dados pessoais</h3>

                    <p>
                        <?= confirmadoEscapar($pedido['nome_cliente']) ?>
                    </p>

                    <p>
                        <?= confirmadoEscapar($pedido['email_cliente']) ?>
                    </p>

                </article>

                <article>

                    <span class="eyebrow">RECEBIMENTO</span>

                    <h3>Forma de recebimento</h3>

                    <?php if ($pedido['tipo_entrega'] === 'entrega'): ?>

                        <p>
                            <?= confirmadoEscapar($pedido['endereco']) ?>,
                            <?= confirmadoEscapar($pedido['numero']) ?>
                        </p>

                        <p>
                            <?= confirmadoEscapar($pedido['bairro']) ?> —
                            <?= confirmadoEscapar($pedido['cidade']) ?>/<?= confirmadoEscapar($pedido['estado']) ?>
                        </p>

                        <p>
                            CEP: <?= confirmadoEscapar($pedido['cep']) ?>
                        </p>

                    <?php else: ?>

                        <p>Retirada presencial.</p>

                        <p>A retirada será combinada com a TELINE.</p>

                    <?php endif; ?>

                </article>

            </div>

            <div class="pedido-confirmado-produtos">

                <span class="eyebrow">SEU PEDIDO</span>

                <h2>Produtos registrados</h2>

                <?php foreach ($itens as $item): ?>

                    <article class="pedido-confirmado-item">

                        <div>

                            <strong>
                                <?= confirmadoEscapar($item['nome_produto']) ?>
                            </strong>

                            <span>
                                Tecido:
                                <?= confirmadoEscapar($item['nome_tecido'] ?? 'Não informado') ?>
                            </span>

                            <?php if (!empty($item['observacoes'])): ?>

                                <span>
                                    <?= confirmadoEscapar($item['observacoes']) ?>
                                </span>

                            <?php endif; ?>

                            <span>
                                Quantidade:
                                <?= (int) $item['quantidade'] ?>
                            </span>

                        </div>

                        <strong>
                            R$ <?= number_format(
                                (float) $item['subtotal'],
                                2,
                                ',',
                                '.'
                            ) ?>
                        </strong>

                    </article>

                <?php endforeach; ?>

            </div>

            <div class="pedido-confirmado-pagamento">

                <span class="eyebrow">PAGAMENTO</span>

                <div>
                    <span>Forma escolhida</span>

                    <strong>
                        <?= confirmadoEscapar(
                            $metodosPagamento[$pagamento['metodo'] ?? '']
                                ?? 'Não informado'
                        ) ?>
                    </strong>
                </div>

                <div>
                    <span>Situação</span>

                    <strong>
                        <?= confirmadoEscapar(
                            ucfirst($pagamento['status'] ?? 'Pendente')
                        ) ?>
                    </strong>
                </div>

            </div>

            <div class="pedido-confirmado-total">

                <div>
                    <span>Quantidade de itens</span>
                    <strong><?= $quantidadeItens ?></strong>
                </div>

                <div>
                    <span>Frete</span>

                    <strong>
                        R$ <?= number_format(
                            (float) $pedido['valor_frete'],
                            2,
                            ',',
                            '.'
                        ) ?>
                    </strong>
                </div>

                <div class="pedido-confirmado-valor-final">
                    <span>Total do pedido</span>

                    <strong>
                        R$ <?= number_format(
                            (float) $pedido['valor_total'],
                            2,
                            ',',
                            '.'
                        ) ?>
                    </strong>
                </div>

            </div>

        </section>

        <div class="pedido-confirmado-acoes">

            <a href="minha-conta.php" class="pedido-confirmado-principal">
                Acompanhar minhas compras <span>→</span>
            </a>

            <a href="catalogo.php" class="pedido-confirmado-secundario">
                Voltar ao catálogo
            </a>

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

<script>

const botaoCopiar = document.getElementById('copiar-codigo');
const mensagemCopia = document.getElementById('mensagem-copia');

botaoCopiar.addEventListener('click', async () => {

    const codigo = botaoCopiar.dataset.codigo;

    try {

        await navigator.clipboard.writeText(codigo);

        mensagemCopia.textContent = 'Código copiado com sucesso!';
        botaoCopiar.textContent = 'Copiado!';

    } catch (erro) {

        mensagemCopia.textContent =
            'Não foi possível copiar automaticamente. Selecione o código manualmente.';
    }

});

</script>

</body>
</html>

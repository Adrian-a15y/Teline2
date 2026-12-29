```php
<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function contaEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function contaStatusPedido($status): string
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

    return $legendas[$status]
        ?? ucfirst(str_replace('_', ' ', (string) $status));
}

function contaStatusEncomenda($status): string
{
    $legendas = [
        'recebida' => 'Solicitação recebida',
        'em_analise' => 'Em análise',
        'aguardando_cliente' => 'Aguardando resposta',
        'aprovada' => 'Aprovada',
        'em_producao' => 'Em produção',
        'concluida' => 'Concluída',
        'recusada' => 'Não aprovada',
        'cancelada' => 'Cancelada'
    ];

    return $legendas[$status]
        ?? ucfirst(str_replace('_', ' ', (string) $status));
}

if (empty($_SESSION['cliente_id'])) {
    header('Location: login.php');
    exit;
}

$clienteId = (int) $_SESSION['cliente_id'];

if (empty($_SESSION['token_sair'])) {
    $_SESSION['token_sair'] = bin2hex(random_bytes(32));
}

$erroConta = '';
$pedidos = [];
$encomendas = [];

try {

    $consulta = $conexao->prepare("
        SELECT id, nome, email, telefone
        FROM clientes
        WHERE id = :id
          AND ativo = 1
        LIMIT 1
    ");

    $consulta->execute([
        ':id' => $clienteId
    ]);

    $cliente = $consulta->fetch();

    if (!$cliente) {

        unset(
            $_SESSION['cliente_id'],
            $_SESSION['cliente_nome'],
            $_SESSION['cliente_email'],
            $_SESSION['cliente_carrinho_carregado'],
            $_SESSION['token_sair'],
            $_SESSION['checkout']
        );

        $_SESSION['carrinho'] = [];

        session_regenerate_id(true);

        header('Location: login.php');
        exit;
    }

    $consultaPedidos = $conexao->prepare("
        SELECT
            id,
            codigo,
            valor_total,
            status,
            tipo_entrega,
            criado_em
        FROM pedidos
        WHERE cliente_id = :cliente_id
        ORDER BY criado_em DESC
    ");

    $consultaPedidos->execute([
        ':cliente_id' => $clienteId
    ]);

    $pedidos = $consultaPedidos->fetchAll();

    $consultaEncomendas = $conexao->prepare("
        SELECT
            id,
            tipo_produto,
            tecido_preferido,
            dimensoes,
            status,
            criado_em
        FROM encomendas_personalizadas
        WHERE cliente_id = :cliente_id
        ORDER BY criado_em DESC
    ");

    $consultaEncomendas->execute([
        ':cliente_id' => $clienteId
    ]);

    $encomendas = $consultaEncomendas->fetchAll();

} catch (PDOException $erro) {

    error_log('Erro ao carregar área do cliente TELINE: ' . $erro->getMessage());

    $erroConta = 'Não foi possível carregar todas as suas informações. Tente novamente.';

}

$quantidadePedidos = count($pedidos);
$quantidadeEncomendas = count($encomendas);

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Consulte seus dados, compras e encomendas personalizadas na TELINE.">

    <title>Minha Conta | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/minha-conta.css">

</head>

<body class="pagina-minha-conta">

<header class="site-header">

    <nav class="navbar" aria-label="Navegação principal">

        <a href="index.php" class="logo-link" aria-label="TELINE — página inicial">
            <img src="assets/imagens/logo_telaine.png" alt="TELINE" class="logo">
        </a>

        <button
            class="menu-toggle"
            type="button"
            aria-label="Abrir menu"
            aria-expanded="false"
            aria-controls="menu-principal"
        >
            <span></span>
            <span></span>
        </button>

        <ul class="menu" id="menu-principal">

            <li><a href="index.php">Início</a></li>
            <li><a href="catalogo.php">Catálogo</a></li>
            <li><a href="sobre.php">Sobre</a></li>
            <li><a href="contato.php">Contato</a></li>
            <li><a href="carrinho.php">Carrinho</a></li>
            <li><a href="minha-conta.php" class="ativo">Minha conta</a></li>

        </ul>

    </nav>

</header>

<main>

    <div class="minha-conta-container">

        <section class="minha-conta-cabecalho">

            <div>

                <span class="eyebrow">TELINE · ÁREA DO CLIENTE</span>

                <h1>Minha <em>conta.</em></h1>

                <p>
                    Olá, <?= contaEscapar($cliente['nome']) ?>.
                    Consulte suas compras e acompanhe suas encomendas.
                </p>

            </div>

            <form method="POST" action="sair.php">

                <input
                    type="hidden"
                    name="token_sair"
                    value="<?= contaEscapar($_SESSION['token_sair']) ?>"
                >

                <button type="submit" class="minha-conta-sair">
                    Sair da conta
                </button>

            </form>

        </section>

        <?php if ($erroConta !== ''): ?>

            <div class="conta-erro" role="alert">
                <?= contaEscapar($erroConta) ?>
            </div>

        <?php endif; ?>

        <div class="minha-conta-layout">

            <aside class="minha-conta-perfil">

                <span class="eyebrow">MEUS DADOS</span>

                <h2>Informações pessoais</h2>

                <div class="minha-conta-dado">

                    <span>Nome completo</span>

                    <strong>
                        <?= contaEscapar($cliente['nome']) ?>
                    </strong>

                </div>

                <div class="minha-conta-dado">

                    <span>E-mail</span>

                    <strong>
                        <?= contaEscapar($cliente['email']) ?>
                    </strong>

                </div>

                <div class="minha-conta-dado">

                    <span>Telefone</span>

                    <strong>
                        <?= !empty($cliente['telefone'])
                            ? contaEscapar($cliente['telefone'])
                            : 'Não informado' ?>
                    </strong>

                    <a href="editar-dados.php" class="minha-conta-botao">
    Editar meus dados <span>→</span>
</a>

                </div>

                <div class="minha-conta-observacao">

                    <span>✳</span>

                    <p>
                        Seus dados são utilizados para facilitar
                        suas compras e solicitações na TELINE.
                    </p>

                </div>

            </aside>

            <div class="minha-conta-conteudo">

                <section class="minha-conta-pedidos">

                    <div class="minha-conta-pedidos-cabecalho">

                        <div>

                            <span class="eyebrow">SEU HISTÓRICO</span>

                            <h2>Minhas compras</h2>

                        </div>

                        <span class="minha-conta-total">
                            <?= $quantidadePedidos ?>
                            <?= $quantidadePedidos === 1 ? 'pedido' : 'pedidos' ?>
                        </span>

                    </div>

                    <?php if (empty($pedidos)): ?>

                        <div class="minha-conta-vazio">

                            <span>TELINE</span>

                            <h3>Você ainda não possui compras.</h3>

                            <p>
                                Quando finalizar seu primeiro pedido,
                                ele aparecerá aqui para você acompanhar.
                            </p>

                            <a href="catalogo.php" class="minha-conta-botao">
                                Explorar catálogo <span>→</span>
                            </a>

                        </div>

                    <?php else: ?>

                        <div class="minha-conta-lista">

                            <?php foreach ($pedidos as $pedido): ?>

                                <article class="minha-conta-pedido">

                                    <div class="minha-conta-pedido-topo">

                                        <div>

                                            <span>CÓDIGO DO PEDIDO</span>

                                            <strong>
                                                <?= contaEscapar($pedido['codigo']) ?>
                                            </strong>

                                        </div>

                                        <span class="minha-conta-status">
                                            <?= contaEscapar(
                                                contaStatusPedido($pedido['status'])
                                            ) ?>
                                        </span>

                                    </div>

                                    <div class="minha-conta-pedido-detalhes">

                                        <div>

                                            <span>Data da compra</span>

                                            <strong>
                                                <?= date(
                                                    'd/m/Y',
                                                    strtotime($pedido['criado_em'])
                                                ) ?>
                                            </strong>

                                        </div>

                                        <div>

                                            <span>Recebimento</span>

                                            <strong>
                                                <?= $pedido['tipo_entrega'] === 'retirada'
                                                    ? 'Retirada presencial'
                                                    : 'Entrega' ?>
                                            </strong>

                                        </div>

                                        <div>

                                            <span>Valor total</span>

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

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </section>

                <section class="minha-conta-encomendas">

                    <div class="minha-conta-encomendas-cabecalho">

                        <div>

                            <span class="eyebrow">CRIAÇÕES PERSONALIZADAS</span>

                            <h2>Minhas encomendas</h2>

                        </div>

                        <span class="minha-conta-total">
                            <?= $quantidadeEncomendas ?>
                            <?= $quantidadeEncomendas === 1
                                ? 'solicitação'
                                : 'solicitações' ?>
                        </span>

                    </div>

                    <?php if (empty($encomendas)): ?>

                        <div class="minha-conta-vazio">

                            <span>TELINE</span>

                            <h3>Você ainda não possui encomendas.</h3>

                            <p>
                                Tem uma ideia diferente? Envie sua proposta
                                para a equipe da TELINE.
                            </p>

                            <a href="encomenda.php" class="minha-conta-botao">
                                Fazer uma encomenda <span>→</span>
                            </a>

                        </div>

                    <?php else: ?>

                        <div class="minha-conta-lista">

                            <?php foreach ($encomendas as $encomenda): ?>

                                <article class="minha-conta-encomenda">

                                    <div class="minha-conta-encomenda-topo">

                                        <div>

                                            <span>NÚMERO DA SOLICITAÇÃO</span>

                                            <strong>
                                                #<?= (int) $encomenda['id'] ?>
                                            </strong>

                                        </div>

                                        <span class="minha-conta-status encomenda-status">
                                            <?= contaEscapar(
                                                contaStatusEncomenda($encomenda['status'])
                                            ) ?>
                                        </span>

                                    </div>

                                    <div class="minha-conta-encomenda-informacoes">

                                        <div>

                                            <span>Produto desejado</span>

                                            <strong>
                                                <?= contaEscapar($encomenda['tipo_produto']) ?>
                                            </strong>

                                        </div>

                                        <div>

                                            <span>Data da solicitação</span>

                                            <strong>
                                                <?= date(
                                                    'd/m/Y',
                                                    strtotime($encomenda['criado_em'])
                                                ) ?>
                                            </strong>

                                        </div>

                                        <?php if (!empty($encomenda['tecido_preferido'])): ?>

                                            <div>

                                                <span>Tecido de preferência</span>

                                                <strong>
                                                    <?= contaEscapar($encomenda['tecido_preferido']) ?>
                                                </strong>

                                            </div>

                                        <?php endif; ?>

                                        <?php if (!empty($encomenda['dimensoes'])): ?>

                                            <div>

                                                <span>Dimensões</span>

                                                <strong>
                                                    <?= contaEscapar($encomenda['dimensoes']) ?>
                                                </strong>

                                            </div>

                                        <?php endif; ?>

                                    </div>

                                    <div class="minha-conta-encomenda-acao">

                                        <a href="encomenda-detalhes.php?id=<?= (int) $encomenda['id'] ?>">
                                            Ver detalhes da solicitação <span>→</span>
                                        </a>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                    <div class="minha-conta-encomenda-acao">

                        <a href="encomenda.php">
                            Solicitar outra peça personalizada
                            <span>→</span>
                        </a>

                    </div>

                </section>

            </div>

        </div>

        <div class="minha-conta-voltar">
            <a href="catalogo.php">
                Continuar comprando <span>→</span>
            </a>
        </div>

    </div>

</main>

<footer class="footer">

    <div class="footer-main">

        <div class="footer-brand">

            <a href="index.php" aria-label="TELINE — página inicial">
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

const menuToggle = document.querySelector('.menu-toggle');
const menu = document.querySelector('.menu');

menuToggle.addEventListener('click', () => {

    const aberto = menu.classList.toggle('aberto');

    menuToggle.setAttribute('aria-expanded', aberto);

    menuToggle.setAttribute(
        'aria-label',
        aberto ? 'Fechar menu' : 'Abrir menu'
    );

});

menu.querySelectorAll('a').forEach(link => {

    link.addEventListener('click', () => {

        menu.classList.remove('aberto');

        menuToggle.setAttribute('aria-expanded', 'false');
        menuToggle.setAttribute('aria-label', 'Abrir menu');

    });

});

</script>

</body>
</html>
```
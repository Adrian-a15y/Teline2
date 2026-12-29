
<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function carrinhoEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function carrinhoImagemExiste(?string $caminho): bool
{
    if (empty($caminho)) {
        return false;
    }

    if (preg_match('~^https?://~i', $caminho)) {
        return true;
    }

    return is_file(__DIR__ . '/' . ltrim($caminho, '/'));
}

function carrinhoObterId(PDO $conexao, int $clienteId): int
{
    $consulta = $conexao->prepare("
        INSERT INTO carrinhos (cliente_id)
        VALUES (:cliente_id)
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)
    ");

    $consulta->execute([
        ':cliente_id' => $clienteId
    ]);

    $id = (int) $conexao->lastInsertId();

    if ($id <= 0) {

        $consulta = $conexao->prepare("
            SELECT id
            FROM carrinhos
            WHERE cliente_id = :cliente_id
            LIMIT 1
        ");

        $consulta->execute([
            ':cliente_id' => $clienteId
        ]);

        $id = (int) $consulta->fetchColumn();
    }

    if ($id <= 0) {
        throw new RuntimeException('Não foi possível localizar o carrinho.');
    }

    return $id;
}

function carrinhoImportarSessao(
    PDO $conexao,
    int $carrinhoId,
    array $itens
): void {

    if (empty($itens)) {
        return;
    }

    $consulta = $conexao->prepare("
        INSERT INTO itens_carrinho (
            carrinho_id,
            produto_id,
            tecido_id,
            tamanho,
            quantidade
        ) VALUES (
            :carrinho_id,
            :produto_id,
            :tecido_id,
            :tamanho,
            :quantidade
        )
        ON DUPLICATE KEY UPDATE
            quantidade = LEAST(
                quantidade + VALUES(quantidade),
                99
            )
    ");

    foreach ($itens as $item) {

        $produtoId = (int) ($item['produto_id'] ?? 0);
        $tecidoId = (int) ($item['tecido_id'] ?? 0);
        $quantidade = (int) ($item['quantidade'] ?? 0);
        $tamanho = $item['tamanho'] ?? 'Único';

        if (
            $produtoId <= 0 ||
            $tecidoId <= 0 ||
            $quantidade <= 0 ||
            !is_string($tamanho) ||
            strlen($tamanho) > 30
        ) {
            continue;
        }

        $consulta->execute([
            ':carrinho_id' => $carrinhoId,
            ':produto_id' => $produtoId,
            ':tecido_id' => $tecidoId,
            ':tamanho' => $tamanho,
            ':quantidade' => min($quantidade, 99)
        ]);
    }
}

function carrinhoCarregarBanco(
    PDO $conexao,
    int $carrinhoId
): array {

    $consulta = $conexao->prepare("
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

        WHERE ic.carrinho_id = :carrinho_id
    ");

    $consulta->execute([
        ':carrinho_id' => $carrinhoId
    ]);

    $itensBanco = $consulta->fetchAll();

    $carrinho = [];

    foreach ($itensBanco as $item) {

        $chave = implode('-', [
            (int) $item['produto_id'],
            (int) $item['tecido_id'],
            $item['tamanho']
        ]);

        $carrinho[$chave] = [
            'produto_id' => (int) $item['produto_id'],
            'nome' => $item['nome'],
            'preco' => (float) $item['preco'],
            'imagem' => $item['imagem'],
            'tecido_id' => (int) $item['tecido_id'],
            'tecido_nome' => $item['tecido_nome'],
            'tamanho' => $item['tamanho'],
            'quantidade' => (int) $item['quantidade']
        ];
    }

    return $carrinho;
}

/*
 * Inicialização da sessão.
 */

if (!isset($_SESSION['carrinho']) || !is_array($_SESSION['carrinho'])) {
    $_SESSION['carrinho'] = [];
}

if (empty($_SESSION['token_carrinho'])) {
    $_SESSION['token_carrinho'] = bin2hex(random_bytes(32));
}

$erroCarrinho = '';

$clienteId = !empty($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

$carrinhoBancoId = null;

/*
 * Cliente conectado:
 * carrega e sincroniza o carrinho com o banco.
 */

if ($clienteId > 0) {

    try {

        $carrinhoBancoId = carrinhoObterId(
            $conexao,
            $clienteId
        );

        if (empty($_SESSION['cliente_carrinho_carregado'])) {

            $conexao->beginTransaction();

            try {

                carrinhoImportarSessao(
                    $conexao,
                    $carrinhoBancoId,
                    $_SESSION['carrinho']
                );

                $conexao->commit();

                $_SESSION['cliente_carrinho_carregado'] = true;

            } catch (Throwable $erro) {

                if ($conexao->inTransaction()) {
                    $conexao->rollBack();
                }

                throw $erro;
            }
        }

        $_SESSION['carrinho'] = carrinhoCarregarBanco(
            $conexao,
            $carrinhoBancoId
        );

    } catch (Throwable $erro) {

        error_log($erro->getMessage());

        $erroCarrinho = 'Não foi possível carregar seu carrinho. Tente novamente.';
    }
}

/*
 * Atualização de quantidade ou remoção.
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($erroCarrinho)) {

    $tokenRecebido = $_POST['token_carrinho'] ?? '';
    $acao = $_POST['acao'] ?? '';
    $chave = $_POST['chave'] ?? '';

    if (
        !is_string($tokenRecebido) ||
        !hash_equals($_SESSION['token_carrinho'], $tokenRecebido)
    ) {

        $erroCarrinho = 'Sua sessão expirou. Atualize a página e tente novamente.';

    } elseif (
        !is_string($chave) ||
        !isset($_SESSION['carrinho'][$chave])
    ) {

        $erroCarrinho = 'Não foi possível localizar este produto no carrinho.';

    } elseif ($acao === 'atualizar') {

        $quantidadeRecebida = $_POST['quantidade'] ?? '';

        $quantidade = is_scalar($quantidadeRecebida)
            ? filter_var($quantidadeRecebida, FILTER_VALIDATE_INT)
            : false;

        if (
            $quantidade === false ||
            $quantidade < 0 ||
            $quantidade > 99
        ) {

            $erroCarrinho = 'Escolha uma quantidade entre 0 e 99.';

        } else {

            $item = $_SESSION['carrinho'][$chave];

            if ($clienteId > 0) {

                try {

                    if ($quantidade === 0) {

                        $consulta = $conexao->prepare("
                            DELETE FROM itens_carrinho
                            WHERE carrinho_id = :carrinho_id
                              AND produto_id = :produto_id
                              AND tecido_id = :tecido_id
                              AND tamanho = :tamanho
                        ");

                    } else {

                        $consulta = $conexao->prepare("
                            UPDATE itens_carrinho
                            SET quantidade = :quantidade
                            WHERE carrinho_id = :carrinho_id
                              AND produto_id = :produto_id
                              AND tecido_id = :tecido_id
                              AND tamanho = :tamanho
                        ");
                    }

                    $parametros = [
                        ':carrinho_id' => $carrinhoBancoId,
                        ':produto_id' => (int) $item['produto_id'],
                        ':tecido_id' => (int) $item['tecido_id'],
                        ':tamanho' => $item['tamanho']
                    ];

                    if ($quantidade > 0) {
                        $parametros[':quantidade'] = $quantidade;
                    }

                    $consulta->execute($parametros);

                    $_SESSION['carrinho'] = carrinhoCarregarBanco(
                        $conexao,
                        $carrinhoBancoId
                    );

                } catch (Throwable $erro) {

                    error_log($erro->getMessage());

                    $erroCarrinho = 'Não foi possível atualizar seu carrinho.';
                }

            } else {

                if ($quantidade === 0) {

                    unset($_SESSION['carrinho'][$chave]);

                } else {

                    $_SESSION['carrinho'][$chave]['quantidade'] = $quantidade;
                }
            }

            if (empty($erroCarrinho)) {

                header(
                    'Location: carrinho.php?' .
                    ($quantidade === 0 ? 'removido=1' : 'atualizado=1')
                );

                exit;
            }
        }

    } else {

        $erroCarrinho = 'Não foi possível realizar esta operação.';
    }
}

/*
 * Cálculo dos valores.
 */

$carrinho = $_SESSION['carrinho'];

$subtotal = 0;
$quantidadeItens = 0;

foreach ($carrinho as $item) {

    $quantidade = (int) ($item['quantidade'] ?? 0);

    $preco = is_numeric($item['preco'] ?? null)
        ? (float) $item['preco']
        : 0;

    $subtotal += $preco * $quantidade;
    $quantidadeItens += $quantidade;
}

$subtotalFormatado = 'R$ ' . number_format(
    $subtotal,
    2,
    ',',
    '.'
);

$quantidadeCarrinho = $quantidadeItens;

/*
 * Visitantes precisam entrar na conta.
 * Ao voltar do login, passam novamente pelo carrinho
 * para sincronizar os produtos antes do checkout.
 */

$linkFinalizarCompra = $clienteId > 0
    ? 'dados_pessoais.php'
    : 'login.php?destino=carrinho.php';

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Confira seus produtos escolhidos e organize seu pedido na TELINE.">

    <title>Meu Carrinho | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/carrinho.css">
</head>

<body class="pagina-carrinho">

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

            <li>
                <a
                    href="carrinho.php"
                    class="menu-carrinho ativo"
                    aria-label="Carrinho com <?= $quantidadeCarrinho ?> itens"
                >

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.6"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M5 8h14l1 13H4L5 8Z"></path>
                        <path d="M9 8a3 3 0 0 1 6 0"></path>
                    </svg>

                    <?php if ($quantidadeCarrinho > 0): ?>

                        <span class="menu-carrinho-contador">
                            <?= $quantidadeCarrinho ?>
                        </span>

                    <?php endif; ?>

                </a>
            </li>

            <?php if ($clienteId > 0): ?>

                <li>
                    <a href="minha-conta.php">Minha conta</a>
                </li>

            <?php else: ?>

                <li>
                    <a href="login.php">Entrar</a>
                </li>

            <?php endif; ?>

        </ul>

    </nav>

</header>

<main>

    <div class="carrinho-container">

        <div class="carrinho-cabecalho">

            <div>

                <span class="eyebrow">TELINE · SEU PEDIDO</span>

                <h1>Meu <em>carrinho.</em></h1>

                <p>
                    Confira suas escolhas antes de continuar.
                </p>

            </div>

            <a href="catalogo.php" class="carrinho-continuar">
                Continuar comprando <span>→</span>
            </a>

        </div>

        <div class="carrinho-progresso">

            <span class="progresso-ativo">
                01 <small>Carrinho</small>
            </span>

            <span>
                02 <small>Dados pessoais</small>
            </span>

            <span>
                03 <small>Pagamento</small>
            </span>

        </div>

        <?php if (isset($_GET['atualizado'])): ?>

            <div class="carrinho-feedback" role="status">
                Quantidade atualizada com sucesso.
            </div>

        <?php endif; ?>

        <?php if (isset($_GET['removido'])): ?>

            <div class="carrinho-feedback" role="status">
                Produto removido do carrinho.
            </div>

        <?php endif; ?>

        <?php if ($erroCarrinho): ?>

            <div class="carrinho-feedback carrinho-feedback-erro" role="alert">
                <?= carrinhoEscapar($erroCarrinho) ?>
            </div>

        <?php endif; ?>

        <?php if (empty($carrinho)): ?>

            <section class="carrinho-vazio">

                <span class="carrinho-vazio-numero">TELINE</span>

                <h2>Seu carrinho está vazio.</h2>

                <p>
                    Parece que você ainda não escolheu nenhuma peça.
                    Explore nosso catálogo e encontre seu próximo produto.
                </p>

                <a href="catalogo.php" class="carrinho-botao-principal">
                    Explorar catálogo <span>→</span>
                </a>

            </section>

        <?php else: ?>

            <div class="carrinho-layout">

                <section class="carrinho-lista">

                    <div class="carrinho-lista-cabecalho">

                        <h2>Produtos selecionados</h2>

                        <span>
                            <?= $quantidadeItens ?>
                            <?= $quantidadeItens === 1 ? 'item' : 'itens' ?>
                        </span>

                    </div>

                    <?php foreach ($carrinho as $chave => $item): ?>

                        <?php

                        $nome = $item['nome'] ?? 'Produto';
                        $tecido = $item['tecido_nome'] ?? 'Não informado';
                        $tamanho = $item['tamanho'] ?? 'Único';

                        $quantidade = (int) ($item['quantidade'] ?? 1);

                        $preco = is_numeric($item['preco'] ?? null)
                            ? (float) $item['preco']
                            : 0;

                        $imagem = $item['imagem'] ?? null;

                        $totalItem = $preco * $quantidade;

                        ?>

                        <article class="carrinho-item">

                            <div class="carrinho-item-imagem">

                                <?php if (carrinhoImagemExiste($imagem)): ?>

                                    <img
                                        src="<?= carrinhoEscapar($imagem) ?>"
                                        alt="<?= carrinhoEscapar($nome) ?>"
                                    >

                                <?php else: ?>

                                    <div class="carrinho-imagem-placeholder">
                                        <span>TELINE</span>
                                        <small>IMAGEM EM BREVE</small>
                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="carrinho-item-conteudo">

                                <div class="carrinho-item-topo">

                                    <div>

                                        <span class="carrinho-item-marca">
                                            PRODUZIDO POR ENCOMENDA
                                        </span>

                                        <h3>
                                            <?= carrinhoEscapar($nome) ?>
                                        </h3>

                                    </div>

                                    <strong class="carrinho-item-preco">
                                        R$ <?= number_format($totalItem, 2, ',', '.') ?>
                                    </strong>

                                </div>

                                <div class="carrinho-item-detalhes">

                                    <p>
                                        <span>Tecido:</span>
                                        <?= carrinhoEscapar($tecido) ?>
                                    </p>

                                    <p>
                                        <span>Tamanho:</span>
                                        <?= carrinhoEscapar($tamanho) ?>
                                    </p>

                                    <p>
                                        <span>Valor unitário:</span>
                                        R$ <?= number_format($preco, 2, ',', '.') ?>
                                    </p>

                                </div>

                                <div class="carrinho-item-acoes">

                                    <form
                                        method="POST"
                                        action="carrinho.php"
                                        class="carrinho-formulario"
                                    >

                                        <input
                                            type="hidden"
                                            name="token_carrinho"
                                            value="<?= carrinhoEscapar($_SESSION['token_carrinho']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="chave"
                                            value="<?= carrinhoEscapar($chave) ?>"
                                        >

                                        <label for="quantidade-<?= carrinhoEscapar($chave) ?>">
                                            Quantidade
                                        </label>

                                        <input
                                            type="number"
                                            id="quantidade-<?= carrinhoEscapar($chave) ?>"
                                            name="quantidade"
                                            value="<?= $quantidade ?>"
                                            min="0"
                                            max="99"
                                            required
                                        >

                                        <button
                                            type="submit"
                                            name="acao"
                                            value="atualizar"
                                            class="carrinho-atualizar"
                                        >
                                            Atualizar
                                        </button>

                                    </form>

                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </section>

                <aside class="carrinho-resumo">

                    <span class="eyebrow">RESUMO DO PEDIDO</span>

                    <h2>Seu pedido</h2>

                    <div class="carrinho-resumo-linha">

                        <span>Quantidade de itens</span>

                        <strong><?= $quantidadeItens ?></strong>

                    </div>

                    <div class="carrinho-resumo-linha">

                        <span>Subtotal</span>

                        <strong><?= $subtotalFormatado ?></strong>

                    </div>

                    <div class="carrinho-resumo-linha">

                        <span>Entrega ou retirada</span>

                        <strong>A definir</strong>

                    </div>

                    <div class="carrinho-resumo-total">

                        <span>Total dos produtos</span>

                        <strong><?= $subtotalFormatado ?></strong>

                    </div>

                    <p class="carrinho-resumo-aviso">
                        Os valores apresentados correspondem aos preços
                        base dos modelos. A entrega ou retirada será
                        definida na próxima etapa.
                    </p>

                    <div class="carrinho-resumo-nota">

                        <span>✳</span>

                        <p>
                            Suas peças serão produzidas por encomenda,
                            conforme a disponibilidade dos tecidos.
                        </p>

                    </div>

                    <?php if ($clienteId <= 0): ?>

                        <p class="carrinho-login-aviso">
                            Para finalizar sua compra, entre na sua conta
                            ou faça seu cadastro.
                        </p>

                    <?php endif; ?>

                    <a
                        href="<?= carrinhoEscapar($linkFinalizarCompra) ?>"
                        class="carrinho-finalizar"
                    >

                        <?= $clienteId > 0
                            ? 'Finalizar compra'
                            : 'Entrar para finalizar compra' ?>

                        <span>→</span>

                    </a>

                </aside>

            </div>

        <?php endif; ?>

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


<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function dadosEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/*
 * Somente clientes conectados podem acessar o checkout.
 */
$clienteId = isset($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

if ($clienteId <= 0) {
    header('Location: login.php?destino=dados_pessoais.php');
    exit;
}

if (empty($_SESSION['token_dados_pessoais'])) {
    $_SESSION['token_dados_pessoais'] = bin2hex(random_bytes(32));
}

$erro = '';

try {

    /*
     * Busca os dados da conta.
     */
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
            $_SESSION['token_sair']
        );

        $_SESSION['carrinho'] = [];

        header('Location: login.php');
        exit;
    }

    /*
     * Confere o carrinho salvo na conta.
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
            ic.produto_id,
            p.nome,
            p.preco,
            ic.tecido_id,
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

    die('Não foi possível carregar os dados da compra.');
}

/*
 * Valores iniciais.
 */
$nome = $_SESSION['checkout']['nome_cliente'] ?? $cliente['nome'];
$email = $_SESSION['checkout']['email_cliente'] ?? $cliente['email'];
$telefone = $_SESSION['checkout']['telefone_cliente'] ?? $cliente['telefone'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token_dados_pessoais'] ?? '';

    $nomeRecebido = $_POST['nome'] ?? '';
    $emailRecebido = $_POST['email'] ?? '';
    $telefoneRecebido = $_POST['telefone'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['token_dados_pessoais'], $token)
    ) {

        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';

    } elseif (
        !is_string($nomeRecebido) ||
        !is_string($emailRecebido) ||
        !is_string($telefoneRecebido)
    ) {

        $erro = 'Preencha os campos corretamente.';

    } else {

        $nome = trim($nomeRecebido);
        $email = strtolower(trim($emailRecebido));
        $telefone = trim($telefoneRecebido);

        if ($nome === '' || strlen($nome) > 150) {

            $erro = 'Informe um nome válido.';

        } elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150
        ) {

            $erro = 'Informe um endereço de e-mail válido.';

        } elseif (
            $telefone === '' ||
            strlen($telefone) > 20 ||
            !preg_match('/^[0-9()+\-\s]+$/', $telefone)
        ) {

            $erro = 'Informe um telefone válido.';

        } else {

            $_SESSION['checkout']['nome_cliente'] = $nome;
            $_SESSION['checkout']['email_cliente'] = $email;
            $_SESSION['checkout']['telefone_cliente'] = $telefone;

            $_SESSION['checkout']['cliente_id'] = $clienteId;

            header('Location: endereco.php');
            exit;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Informe seus dados para continuar sua compra na TELINE.">

    <title>Dados Pessoais | TELINE</title>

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

            <h1>Seus dados <em>pessoais.</em></h1>

            <p>
                Confirme as informações que serão utilizadas
                no seu pedido.
            </p>

        </div>

        <div class="checkout-progresso">

            <span class="checkout-etapa ativa">
                <strong>01</strong>
                Dados pessoais
            </span>

            <span class="checkout-etapa">
                <strong>02</strong>
                Entrega
            </span>

            <span class="checkout-etapa">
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

                <span class="eyebrow">ETAPA 01</span>

                <h2>Informações do comprador</h2>

                <p class="checkout-descricao">
                    Seus dados serão associados ao pedido e utilizados
                    para contato sobre a compra.
                </p>

                <?php if ($erro !== ''): ?>

                    <div class="checkout-erro" role="alert">
                        <?= dadosEscapar($erro) ?>
                    </div>

                <?php endif; ?>

                <form method="POST" action="dados_pessoais.php" class="checkout-formulario">

                    <input
                        type="hidden"
                        name="token_dados_pessoais"
                        value="<?= dadosEscapar($_SESSION['token_dados_pessoais']) ?>"
                    >

                    <div class="checkout-campo">

                        <label for="nome">Nome completo</label>

                        <input
                            type="text"
                            id="nome"
                            name="nome"
                            value="<?= dadosEscapar($nome) ?>"
                            maxlength="150"
                            autocomplete="name"
                            required
                        >

                    </div>

                    <div class="checkout-campo">

                        <label for="email">E-mail</label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?= dadosEscapar($email) ?>"
                            maxlength="150"
                            autocomplete="email"
                            required
                        >

                    </div>

                    <div class="checkout-campo">

                        <label for="telefone">Telefone</label>

                        <input
                            type="tel"
                            id="telefone"
                            name="telefone"
                            value="<?= dadosEscapar($telefone) ?>"
                            maxlength="20"
                            autocomplete="tel"
                            placeholder="(00) 00000-0000"
                            required
                        >

                    </div>

                    <div class="checkout-acoes">

                        <a href="carrinho.php" class="checkout-voltar">
                            ← Voltar ao carrinho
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

                <?php

                $subtotal = 0;
                $quantidadeItens = 0;

                foreach ($itens as $item):

                    $totalItem = (float) $item['preco'] * (int) $item['quantidade'];

                    $subtotal += $totalItem;
                    $quantidadeItens += (int) $item['quantidade'];

                ?>

                    <div class="checkout-resumo-item">

                        <div>

                            <strong>
                                <?= dadosEscapar($item['nome']) ?>
                            </strong>

                            <span>
                                Tecido: <?= dadosEscapar($item['tecido_nome']) ?>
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

                    <strong>
                        R$ <?= number_format($subtotal, 2, ',', '.') ?>
                    </strong>

                </div>

                <p class="checkout-resumo-aviso">
                    O valor de entrega ou retirada será definido na próxima etapa.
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

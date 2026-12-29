<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function editarEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function editarTamanho($valor): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($valor, 'UTF-8')
        : strlen($valor);
}

if (empty($_SESSION['cliente_id'])) {
    header('Location: login.php');
    exit;
}

$clienteId = (int) $_SESSION['cliente_id'];

if (empty($_SESSION['token_editar_dados'])) {
    $_SESSION['token_editar_dados'] = bin2hex(random_bytes(32));
}

$erros = [];
$mensagemSucesso = $_SESSION['editar_dados_sucesso'] ?? '';

unset($_SESSION['editar_dados_sucesso']);

$cliente = null;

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

} catch (PDOException $erro) {

    error_log('Erro ao consultar cliente TELINE: ' . $erro->getMessage());

    $erros[] = 'Não foi possível carregar seus dados. Tente novamente.';

}

$dadosFormulario = [
    'nome' => $cliente['nome'] ?? '',
    'email' => $cliente['email'] ?? '',
    'telefone' => $cliente['telefone'] ?? ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cliente) {

    $tokenRecebido = $_POST['token_csrf'] ?? '';

    if (
        !is_string($tokenRecebido) ||
        !hash_equals($_SESSION['token_editar_dados'], $tokenRecebido)
    ) {

        $erros[] = 'Não foi possível validar a solicitação. Atualize a página e tente novamente.';

    } else {

        $nome = trim(
            is_string($_POST['nome'] ?? null)
                ? $_POST['nome']
                : ''
        );

        $email = trim(
            is_string($_POST['email'] ?? null)
                ? $_POST['email']
                : ''
        );

        $telefone = trim(
            is_string($_POST['telefone'] ?? null)
                ? $_POST['telefone']
                : ''
        );

        $dadosFormulario = [
            'nome' => $nome,
            'email' => $email,
            'telefone' => $telefone
        ];

        if ($nome === '') {
            $erros[] = 'Informe seu nome.';
        } elseif (editarTamanho($nome) > 150) {
            $erros[] = 'O nome deve possuir no máximo 150 caracteres.';
        }

        if ($email === '') {
            $erros[] = 'Informe seu e-mail.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'Informe um endereço de e-mail válido.';
        } elseif (editarTamanho($email) > 150) {
            $erros[] = 'O e-mail deve possuir no máximo 150 caracteres.';
        }

        if (editarTamanho($telefone) > 20) {
            $erros[] = 'O telefone deve possuir no máximo 20 caracteres.';
        } elseif (
            $telefone !== '' &&
            !preg_match('/^[0-9()\s.+-]+$/', $telefone)
        ) {
            $erros[] = 'Informe um telefone válido.';
        }

        if (empty($erros)) {

            try {

                $consultaEmail = $conexao->prepare("
                    SELECT id
                    FROM clientes
                    WHERE email = :email
                      AND id <> :id
                    LIMIT 1
                ");

                $consultaEmail->execute([
                    ':email' => $email,
                    ':id' => $clienteId
                ]);

                if ($consultaEmail->fetch()) {

                    $erros[] = 'Este e-mail já está sendo utilizado por outra conta.';

                } else {

                    $atualizar = $conexao->prepare("
                        UPDATE clientes
                        SET
                            nome = :nome,
                            email = :email,
                            telefone = :telefone
                        WHERE id = :id
                          AND ativo = 1
                    ");

                    $atualizar->execute([
                        ':nome' => $nome,
                        ':email' => $email,
                        ':telefone' => $telefone !== ''
                            ? $telefone
                            : null,
                        ':id' => $clienteId
                    ]);

                    $_SESSION['cliente_nome'] = $nome;
                    $_SESSION['cliente_email'] = $email;

                    $_SESSION['token_editar_dados'] = bin2hex(random_bytes(32));

                    $_SESSION['editar_dados_sucesso'] =
                        'Seus dados foram atualizados com sucesso!';

                    header('Location: editar-dados.php');
                    exit;

                }

            } catch (PDOException $erro) {

                error_log('Erro ao atualizar dados do cliente TELINE: ' . $erro->getMessage());

                if ($erro->getCode() === '23000') {
                    $erros[] = 'Este e-mail já está sendo utilizado por outra conta.';
                } else {
                    $erros[] = 'Não foi possível atualizar seus dados. Tente novamente.';
                }

            }

        }

    }

}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Atualize seus dados pessoais na TELINE.">

    <title>Editar dados | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/editar-dados.css">

</head>

<body class="pagina-editar-dados">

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

    <div class="editar-dados-container">

        <section class="editar-dados-cabecalho">

            <span class="eyebrow">TELINE · ÁREA DO CLIENTE</span>

            <h1>Editar dados <em>pessoais.</em></h1>

            <p>
                Mantenha suas informações atualizadas para facilitar
                suas compras e solicitações na TELINE.
            </p>

        </section>

        <section class="editar-dados-conteudo">

            <div class="editar-dados-titulo">

                <h2>Suas informações</h2>

                <p>
                    Altere os campos que deseja atualizar.
                </p>

            </div>

            <?php if ($mensagemSucesso !== ''): ?>

                <div class="editar-dados-sucesso" role="status">
                    <?= editarEscapar($mensagemSucesso) ?>
                </div>

            <?php endif; ?>

            <?php if (!empty($erros)): ?>

                <div class="editar-dados-erros" role="alert">

                    <?php foreach ($erros as $erro): ?>

                        <p><?= editarEscapar($erro) ?></p>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <form method="POST" action="editar-dados.php" class="editar-dados-form">

                <input
                    type="hidden"
                    name="token_csrf"
                    value="<?= editarEscapar($_SESSION['token_editar_dados']) ?>"
                >

                <div class="editar-dados-campo">

                    <label for="nome">Nome completo</label>

                    <input
                        type="text"
                        id="nome"
                        name="nome"
                        maxlength="150"
                        value="<?= editarEscapar($dadosFormulario['nome']) ?>"
                        autocomplete="name"
                        required
                    >

                </div>

                <div class="editar-dados-campo">

                    <label for="email">E-mail</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="150"
                        value="<?= editarEscapar($dadosFormulario['email']) ?>"
                        autocomplete="email"
                        required
                    >

                </div>

                <div class="editar-dados-campo">

                    <label for="telefone">Telefone</label>

                    <input
                        type="tel"
                        id="telefone"
                        name="telefone"
                        maxlength="20"
                        value="<?= editarEscapar($dadosFormulario['telefone']) ?>"
                        placeholder="(00) 00000-0000"
                        autocomplete="tel"
                    >

                </div>

                <div class="editar-dados-acoes">

                    <button type="submit" class="editar-dados-salvar">
                        Salvar alterações
                    </button>

                    <a href="minha-conta.php" class="editar-dados-voltar">
                        Voltar para minha conta
                    </a>

                </div>

            </form>

        </section>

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
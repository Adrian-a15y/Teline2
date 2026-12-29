
<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function loginEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function loginDestinoValido($destino): string
{
    $destinosPermitidos = [
        'dados_pessoais.php',
        'carrinho.php',
        'minha-conta.php', 
        'encomenda.php'
    ];

    if (
        is_string($destino) &&
        in_array($destino, $destinosPermitidos, true)
    ) {
        return $destino;
    }

    return 'index.php';
}

if (empty($_SESSION['token_login'])) {
    $_SESSION['token_login'] = bin2hex(random_bytes(32));
}

$erro = '';
$email = '';

$destino = loginDestinoValido(
    $_POST['destino'] ?? $_GET['destino'] ?? null
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token_login'] ?? '';
    $emailRecebido = $_POST['email'] ?? '';
    $senha = $_POST['senha'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['token_login'], $token)
    ) {

        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';

    } elseif (
        !is_string($emailRecebido) ||
        !is_string($senha)
    ) {

        $erro = 'Preencha os campos corretamente.';

    } else {

        $email = strtolower(trim($emailRecebido));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $erro = 'Informe um e-mail válido.';

        } elseif ($senha === '') {

            $erro = 'Informe sua senha.';

        } else {

            try {

                $consulta = $conexao->prepare("
                    SELECT id, nome, email, senha, ativo
                    FROM clientes
                    WHERE email = :email
                    LIMIT 1
                ");

                $consulta->execute([
                    ':email' => $email
                ]);

                $cliente = $consulta->fetch();

                if (
                    !$cliente ||
                    !password_verify($senha, $cliente['senha']) ||
                    !(int) $cliente['ativo']
                ) {

                    $erro = 'E-mail ou senha incorretos.';

                } else {

                    if (
                        password_needs_rehash(
                            $cliente['senha'],
                            PASSWORD_DEFAULT
                        )
                    ) {

                        $novaSenha = password_hash(
                            $senha,
                            PASSWORD_DEFAULT
                        );

                        $atualizarSenha = $conexao->prepare("
                            UPDATE clientes
                            SET senha = :senha
                            WHERE id = :id
                        ");

                        $atualizarSenha->execute([
                            ':senha' => $novaSenha,
                            ':id' => $cliente['id']
                        ]);
                    }

                    session_regenerate_id(true);

                    $_SESSION['cliente_id'] = (int) $cliente['id'];
                    $_SESSION['cliente_nome'] = $cliente['nome'];
                    $_SESSION['cliente_email'] = $cliente['email'];

                    $_SESSION['token_sair'] = bin2hex(random_bytes(32));

                    /*
                     * Permite sincronizar o carrinho de visitante
                     * com o carrinho salvo na conta.
                     */
                    unset($_SESSION['cliente_carrinho_carregado']);

                    $_SESSION['token_login'] = bin2hex(random_bytes(32));

                    if ($destino === 'index.php') {

                        header('Location: index.php?login=sucesso');

                    } else {

                        header('Location: ' . $destino);
                    }

                    exit;
                }

            } catch (PDOException $erroBanco) {

                error_log($erroBanco->getMessage());

                $erro = 'Não foi possível realizar o login. Tente novamente.';
            }
        }
    }
}

$destinoCadastro = 'cadastro.php';

if ($destino !== 'index.php') {
    $destinoCadastro .= '?destino=' . rawurlencode($destino);
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Entre na sua conta TELINE.">

    <title>Entrar | TELINE</title>

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/conta.css">
</head>

<body class="pagina-conta">

<main class="conta-container">

    <a href="index.php" class="conta-logo">
        <img src="assets/imagens/logo_telaine.png" alt="TELINE">
    </a>

    <section class="conta-card">

        <span class="eyebrow">TELINE · ÁREA DO CLIENTE</span>

        <h1>Bem-vindo <em>de volta.</em></h1>

        <p class="conta-descricao">
            Entre na sua conta para acompanhar seus pedidos
            e consultar suas compras.
        </p>

        <?php if ($erro !== ''): ?>

            <div class="conta-erro" role="alert">
                <?= loginEscapar($erro) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php" class="conta-formulario">

            <input
                type="hidden"
                name="token_login"
                value="<?= loginEscapar($_SESSION['token_login']) ?>"
            >

            <input
                type="hidden"
                name="destino"
                value="<?= loginEscapar($destino) ?>"
            >

            <div class="campo-conta">

                <label for="email">E-mail</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= loginEscapar($email) ?>"
                    maxlength="150"
                    autocomplete="email"
                    required
                >

            </div>

            <div class="campo-conta">

                <label for="senha">Senha</label>

                <input
                    type="password"
                    id="senha"
                    name="senha"
                    autocomplete="current-password"
                    required
                >

            </div>

            <button type="submit" class="conta-botao">
                Entrar na minha conta <span>→</span>
            </button>

        </form>

        <p class="conta-alternativa">
            Ainda não possui uma conta?
            <a href="<?= loginEscapar($destinoCadastro) ?>">Cadastre-se</a>
        </p>

        <a href="index.php" class="conta-voltar">
            Voltar para a página inicial
        </a>

    </section>

</main>

</body>
</html>
       

<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function cadastroEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function cadastroDestinoValido($destino): string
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

if (empty($_SESSION['token_cadastro'])) {
    $_SESSION['token_cadastro'] = bin2hex(random_bytes(32));
}

$destino = cadastroDestinoValido(
    $_POST['destino'] ?? $_GET['destino'] ?? null
);

$erro = '';
$nome = '';
$email = '';
$telefone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token_cadastro'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['token_cadastro'], $token)
    ) {

        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';

    } else {

        $nomeRecebido = $_POST['nome'] ?? '';
        $emailRecebido = $_POST['email'] ?? '';
        $telefoneRecebido = $_POST['telefone'] ?? '';

        $senha = $_POST['senha'] ?? '';
        $confirmarSenha = $_POST['confirmar_senha'] ?? '';

        if (
            !is_string($nomeRecebido) ||
            !is_string($emailRecebido) ||
            !is_string($telefoneRecebido) ||
            !is_string($senha) ||
            !is_string($confirmarSenha)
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

            } elseif ($telefone !== '' && (
                strlen($telefone) > 20 ||
                !preg_match('/^[0-9()+\-\s]+$/', $telefone)
            )) {

                $erro = 'Informe um telefone válido.';

            } elseif (strlen($senha) < 8) {

                $erro = 'A senha precisa ter pelo menos 8 caracteres.';

            } elseif ($senha !== $confirmarSenha) {

                $erro = 'As senhas não coincidem.';

            } else {

                try {

                    $consulta = $conexao->prepare("
                        SELECT id
                        FROM clientes
                        WHERE email = :email
                        LIMIT 1
                    ");

                    $consulta->execute([
                        ':email' => $email
                    ]);

                    if ($consulta->fetch()) {

                        $erro = 'Este e-mail já possui uma conta.';

                    } else {

                        $senhaHash = password_hash(
                            $senha,
                            PASSWORD_DEFAULT
                        );

                        $inserir = $conexao->prepare("
                            INSERT INTO clientes (
                                nome,
                                email,
                                telefone,
                                senha
                            ) VALUES (
                                :nome,
                                :email,
                                :telefone,
                                :senha
                            )
                        ");

                        $inserir->execute([
                            ':nome' => $nome,
                            ':email' => $email,
                            ':telefone' => $telefone !== ''
                                ? $telefone
                                : null,
                            ':senha' => $senhaHash
                        ]);

                        $clienteId = (int) $conexao->lastInsertId();

                        session_regenerate_id(true);

                        $_SESSION['cliente_id'] = $clienteId;
                        $_SESSION['cliente_nome'] = $nome;
                        $_SESSION['cliente_email'] = $email;

                        $_SESSION['token_sair'] = bin2hex(
                            random_bytes(32)
                        );

                        /*
                         * Permite importar o carrinho de visitante
                         * para a nova conta.
                         */
                        unset($_SESSION['cliente_carrinho_carregado']);

                        $_SESSION['token_cadastro'] = bin2hex(
                            random_bytes(32)
                        );

                        if ($destino === 'index.php') {

                            header('Location: index.php?cadastro=sucesso');

                        } else {

                            header('Location: ' . $destino);
                        }

                        exit;
                    }

                } catch (PDOException $erroBanco) {

                    error_log($erroBanco->getMessage());

                    $erro = 'Não foi possível criar sua conta. Tente novamente.';
                }
            }
        }
    }
}

/*
 * Preserva o destino caso o cliente já possua uma conta
 * e queira entrar em vez de se cadastrar.
 */
$destinoLogin = 'login.php';

if ($destino !== 'index.php') {
    $destinoLogin .= '?destino=' . rawurlencode($destino);
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Criar Conta | TELINE</title>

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

        <h1>Crie sua <em>conta.</em></h1>

        <p class="conta-descricao">
            Cadastre-se para acompanhar seus pedidos e consultar seu histórico de compras.
        </p>

        <?php if ($erro !== ''): ?>

            <div class="conta-erro" role="alert">
                <?= cadastroEscapar($erro) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="cadastro.php" class="conta-formulario">

            <input
                type="hidden"
                name="token_cadastro"
                value="<?= cadastroEscapar($_SESSION['token_cadastro']) ?>"
            >

            <input
                type="hidden"
                name="destino"
                value="<?= cadastroEscapar($destino) ?>"
            >

            <div class="campo-conta">

                <label for="nome">Nome completo</label>

                <input
                    type="text"
                    id="nome"
                    name="nome"
                    value="<?= cadastroEscapar($nome) ?>"
                    maxlength="150"
                    autocomplete="name"
                    required
                >

            </div>

            <div class="campo-conta">

                <label for="email">E-mail</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= cadastroEscapar($email) ?>"
                    maxlength="150"
                    autocomplete="email"
                    required
                >

            </div>

            <div class="campo-conta">

                <label for="telefone">Telefone</label>

                <input
                    type="tel"
                    id="telefone"
                    name="telefone"
                    value="<?= cadastroEscapar($telefone) ?>"
                    maxlength="20"
                    autocomplete="tel"
                >

            </div>

            <div class="campo-conta">

                <label for="senha">Senha</label>

                <input
                    type="password"
                    id="senha"
                    name="senha"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <small>A senha precisa ter pelo menos 8 caracteres.</small>

            </div>

            <div class="campo-conta">

                <label for="confirmar_senha">Confirmar senha</label>

                <input
                    type="password"
                    id="confirmar_senha"
                    name="confirmar_senha"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

            </div>

            <button type="submit" class="conta-botao">
                Criar minha conta <span>→</span>
            </button>

        </form>

        <p class="conta-alternativa">
            Já tem uma conta?
            <a href="<?= cadastroEscapar($destinoLogin) ?>">Entrar</a>
        </p>

        <a href="index.php" class="conta-voltar">
            Voltar para a página inicial
        </a>

    </section>

</main>

</body>
</html>

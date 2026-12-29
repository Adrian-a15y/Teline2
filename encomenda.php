
<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function encomendaEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/*
 * Envia o e-mail da solicitação usando a mesma configuração
 * SMTP utilizada pelo formulário de contato.
 */
function encomendaEnviarEmail(array $dados, array $imagens): void
{
    $autoload = __DIR__ . '/vendor/autoload.php';
    $arquivoConfiguracao = __DIR__ . '/config/email.php';

    if (!is_file($autoload)) {
        throw new RuntimeException('PHPMailer não está instalado.');
    }

    if (!is_file($arquivoConfiguracao)) {
        throw new RuntimeException('Configuração de e-mail não encontrada.');
    }

    require_once $autoload;

    $config = require $arquivoConfiguracao;

    if (!is_array($config)) {
        throw new RuntimeException('Configuração de e-mail inválida.');
    }

    $camposObrigatorios = [
        'host',
        'port',
        'username',
        'password',
        'to_email',
        'from_name'
    ];

    foreach ($camposObrigatorios as $campo) {

        if (
            !isset($config[$campo]) ||
            trim((string) $config[$campo]) === ''
        ) {
            throw new RuntimeException(
                'Falta preencher a configuração SMTP: ' . $campo
            );
        }
    }

    if (str_contains((string) $config['password'], 'COLOQUE_')) {
        throw new RuntimeException('Senha de aplicativo não configurada.');
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

    $mail->CharSet = 'UTF-8';
    $mail->isSMTP();
    $mail->Host = (string) $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = (string) $config['username'];
    $mail->Password = (string) $config['password'];
    $mail->Port = (int) $config['port'];
    $mail->SMTPSecure =
        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;

    $mail->SMTPDebug = 0;
    $mail->Timeout = 20;

    $remetente = (string) (
        $config['from_email'] ?? $config['username']
    );

    $mail->setFrom(
        $remetente,
        (string) $config['from_name']
    );

    $mail->addAddress((string) $config['to_email']);

    $mail->addReplyTo(
        $dados['email'],
        $dados['nome']
    );

    /*
     * Anexa as imagens enviadas pelo cliente.
     */
    foreach ($imagens as $indice => $imagem) {

        if (is_file($imagem)) {

            $extensao = strtolower(
                pathinfo($imagem, PATHINFO_EXTENSION)
            );

            $mail->addAttachment(
                $imagem,
                'imagem_referencia_' . ($indice + 1) . '.' . $extensao
            );
        }
    }

    $mail->isHTML(true);

    $mail->Subject =
        'Nova encomenda personalizada #' . $dados['id'] . ' - TELINE';

    $nome = encomendaEscapar($dados['nome']);
    $email = encomendaEscapar($dados['email']);
    $telefone = encomendaEscapar($dados['telefone']);
    $tipoProduto = encomendaEscapar($dados['tipo_produto']);

    $tecido = encomendaEscapar(
        $dados['tecido_preferido'] ?: 'Não informado'
    );

    $dimensoes = encomendaEscapar(
        $dados['dimensoes'] ?: 'Não informadas'
    );

    $descricao = nl2br(
        encomendaEscapar($dados['descricao'])
    );

    $mail->Body = '
        <div style="
            font-family:Arial,sans-serif;
            color:#202020;
            line-height:1.7;
            max-width:680px;
        ">

            <h2 style="font-weight:600;">
                Nova encomenda personalizada - TELINE
            </h2>

            <p>
                Uma nova solicitação foi enviada pelo site.
            </p>

            <div style="
                margin:20px 0;
                padding:18px;
                background:#f5f2f2;
                border-left:3px solid #9c777a;
            ">
                <strong>Número da solicitação:</strong>
                <span>#' . (int) $dados['id'] . '</span>
            </div>

            <h3>Dados do cliente</h3>

            <p><strong>Nome:</strong> ' . $nome . '</p>

            <p><strong>E-mail:</strong> ' . $email . '</p>

            <p><strong>Telefone:</strong> ' . $telefone . '</p>

            <hr style="border:none;border-top:1px solid #ddd;">

            <h3>Informações da encomenda</h3>

            <p><strong>Produto desejado:</strong> ' . $tipoProduto . '</p>

            <p><strong>Tecido de preferência:</strong> ' . $tecido . '</p>

            <p><strong>Dimensões:</strong> ' . $dimensoes . '</p>

            <div style="
                margin-top:20px;
                padding:20px;
                background:#f5f2f2;
                border-left:3px solid #9c777a;
            ">

                <strong>Descrição da ideia</strong>

                <p>' . $descricao . '</p>

            </div>

            <p style="
                margin-top:25px;
                color:#777;
                font-size:12px;
            ">
                As imagens de referência enviadas pelo cliente
                estão anexadas a este e-mail.
            </p>

            <p style="color:#777;font-size:12px;">
                Solicitação recebida pelo site da TELINE.
            </p>

        </div>
    ';

    $mail->AltBody =
        "Nova encomenda personalizada - TELINE\n\n" .
        "Número: #" . $dados['id'] . "\n\n" .
        "Cliente: " . $dados['nome'] . "\n" .
        "E-mail: " . $dados['email'] . "\n" .
        "Telefone: " . $dados['telefone'] . "\n\n" .
        "Produto: " . $dados['tipo_produto'] . "\n" .
        "Tecido: " . ($dados['tecido_preferido'] ?: 'Não informado') . "\n" .
        "Dimensões: " . ($dados['dimensoes'] ?: 'Não informadas') . "\n\n" .
        "Descrição:\n" . $dados['descricao'];

    $mail->send();
}

/*
 * Verifica o login.
 */
$clienteId = !empty($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

if ($clienteId <= 0) {
    header('Location: login.php?destino=encomenda.php');
    exit;
}

/*
 * Busca os dados do cliente.
 */
try {

    $consultaCliente = $conexao->prepare("
        SELECT id, nome, email, telefone
        FROM clientes
        WHERE id = :id
          AND ativo = 1
        LIMIT 1
    ");

    $consultaCliente->execute([
        ':id' => $clienteId
    ]);

    $cliente = $consultaCliente->fetch();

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

        header('Location: login.php');
        exit;
    }

} catch (PDOException $erroBanco) {

    error_log($erroBanco->getMessage());

    http_response_code(500);
    die('Não foi possível carregar seus dados.');

}

/*
 * Token de segurança.
 */
if (empty($_SESSION['token_encomenda'])) {
    $_SESSION['token_encomenda'] = bin2hex(random_bytes(32));
}

/*
 * Valores iniciais.
 */
$nome = $cliente['nome'];
$email = $cliente['email'];
$telefone = $cliente['telefone'] ?? '';

$tipoProduto = '';
$tecidoPreferido = '';
$dimensoes = '';
$descricao = '';

$erro = '';

$solicitacaoEnviada = false;
$numeroEncomenda = null;
$emailEnviado = false;

/*
 * Recupera a confirmação após o redirecionamento.
 */
if (
    isset($_GET['enviada']) &&
    isset($_SESSION['encomenda_sucesso'])
) {

    $solicitacaoEnviada = true;

    $numeroEncomenda = (int) $_SESSION['encomenda_sucesso'];

    $emailEnviado = !empty(
        $_SESSION['encomenda_email_enviado']
    );

    unset(
        $_SESSION['encomenda_sucesso'],
        $_SESSION['encomenda_email_enviado']
    );
}

/*
 * Processamento do formulário.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token_encomenda'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['token_encomenda'], $token)
    ) {

        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';

    } else {

        $telefoneRecebido = $_POST['telefone'] ?? '';
        $tipoRecebido = $_POST['tipo_produto'] ?? '';
        $tecidoRecebido = $_POST['tecido_preferido'] ?? '';
        $dimensoesRecebidas = $_POST['dimensoes'] ?? '';
        $descricaoRecebida = $_POST['descricao'] ?? '';

        if (
            !is_string($telefoneRecebido) ||
            !is_string($tipoRecebido) ||
            !is_string($tecidoRecebido) ||
            !is_string($dimensoesRecebidas) ||
            !is_string($descricaoRecebida)
        ) {

            $erro = 'Preencha os campos corretamente.';

        } else {

            $telefone = trim($telefoneRecebido);
            $tipoProduto = trim($tipoRecebido);
            $tecidoPreferido = trim($tecidoRecebido);
            $dimensoes = trim($dimensoesRecebidas);
            $descricao = trim($descricaoRecebida);

            if (
                $telefone === '' ||
                strlen($telefone) > 20 ||
                !preg_match('/^[0-9()+\-\s]+$/', $telefone)
            ) {

                $erro = 'Informe um telefone válido.';

            } elseif (
                $tipoProduto === '' ||
                mb_strlen($tipoProduto) > 100
            ) {

                $erro = 'Informe qual produto deseja personalizar.';

            } elseif (mb_strlen($tecidoPreferido) > 150) {

                $erro = 'A preferência de tecido deve ter até 150 caracteres.';

            } elseif (mb_strlen($dimensoes) > 150) {

                $erro = 'As dimensões devem ter até 150 caracteres.';

            } elseif (
                $descricao === '' ||
                mb_strlen($descricao) > 10000
            ) {

                $erro = 'Escreva uma descrição da peça com até 10.000 caracteres.';
            }
        }

        /*
         * Validação das imagens.
         */
        $arquivosValidos = [];

        if (empty($erro) && isset($_FILES['imagens'])) {

            $arquivos = $_FILES['imagens'];

            if (
                !is_array($arquivos) ||
                !isset(
                    $arquivos['name'],
                    $arquivos['tmp_name'],
                    $arquivos['error'],
                    $arquivos['size']
                ) ||
                !is_array($arquivos['name']) ||
                !is_array($arquivos['tmp_name']) ||
                !is_array($arquivos['error']) ||
                !is_array($arquivos['size'])
            ) {

                $erro = 'Não foi possível processar as imagens enviadas.';

            } elseif (count($arquivos['name']) > 4) {

                $erro = 'Você pode enviar no máximo 4 imagens.';

            } else {

                $finfo = new finfo(FILEINFO_MIME_TYPE);

                $formatosPermitidos = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                foreach ($arquivos['name'] as $indice => $nomeArquivo) {

                    $erroUpload = $arquivos['error'][$indice] ?? UPLOAD_ERR_NO_FILE;

                    if ($erroUpload === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    if ($erroUpload !== UPLOAD_ERR_OK) {

                        $erro = 'Uma das imagens não pôde ser enviada. Tente novamente.';
                        break;
                    }

                    $arquivoTemporario = $arquivos['tmp_name'][$indice];

                    if (
                        !is_string($arquivoTemporario) ||
                        !is_uploaded_file($arquivoTemporario)
                    ) {

                        $erro = 'Uma das imagens enviadas é inválida.';
                        break;
                    }

                    $tamanhoArquivo = filesize($arquivoTemporario);

                    if (
                        $tamanhoArquivo === false ||
                        $tamanhoArquivo <= 0 ||
                        $tamanhoArquivo > 5 * 1024 * 1024
                    ) {

                        $erro = 'Cada imagem pode ter no máximo 5 MB.';
                        break;
                    }

                    $mime = $finfo->file($arquivoTemporario);

                    if (!isset($formatosPermitidos[$mime])) {

                        $erro = 'Envie somente imagens JPG, PNG ou WEBP.';
                        break;
                    }

                    if (@getimagesize($arquivoTemporario) === false) {

                        $erro = 'Uma das imagens enviadas não é válida.';
                        break;
                    }

                    $arquivosValidos[] = [
                        'temporario' => $arquivoTemporario,
                        'extensao' => $formatosPermitidos[$mime]
                    ];
                }
            }
        }

        /*
         * Salva a solicitação e as imagens.
         */
        if (empty($erro)) {

            $arquivosSalvos = [];
            $encomendaId = 0;

            try {

                $diretorioUploads = __DIR__ . '/uploads/encomendas';

                if (!empty($arquivosValidos)) {

                    if (
                        !is_dir($diretorioUploads) &&
                        !mkdir($diretorioUploads, 0755, true)
                    ) {
                        throw new RuntimeException(
                            'Não foi possível criar a pasta de imagens.'
                        );
                    }

                    if (!is_writable($diretorioUploads)) {
                        throw new RuntimeException(
                            'A pasta de imagens não permite gravação.'
                        );
                    }

                    /*
                     * Impede listagem e execução de PHP na pasta.
                     */
                    $arquivoProtecao = $diretorioUploads . '/.htaccess';

                    if (!is_file($arquivoProtecao)) {

                        $protecao =
                            "Options -Indexes\n" .
                            "<FilesMatch \"\\.(php|phtml|phar|php[0-9]*)$\">\n" .
                            "Require all denied\n" .
                            "</FilesMatch>\n";

                        if (file_put_contents(
                            $arquivoProtecao,
                            $protecao
                        ) === false) {

                            throw new RuntimeException(
                                'Não foi possível proteger a pasta de imagens.'
                            );
                        }
                    }
                }

                $conexao->beginTransaction();

                /*
                 * Registra a solicitação.
                 */
                $inserir = $conexao->prepare("
                    INSERT INTO encomendas_personalizadas (
                        cliente_id,
                        nome_cliente,
                        email_cliente,
                        telefone_cliente,
                        tipo_produto,
                        tecido_preferido,
                        dimensoes,
                        descricao,
                        status
                    ) VALUES (
                        :cliente_id,
                        :nome_cliente,
                        :email_cliente,
                        :telefone_cliente,
                        :tipo_produto,
                        :tecido_preferido,
                        :dimensoes,
                        :descricao,
                        :status
                    )
                ");

                $inserir->execute([
                    ':cliente_id' => $clienteId,
                    ':nome_cliente' => $cliente['nome'],
                    ':email_cliente' => $cliente['email'],
                    ':telefone_cliente' => $telefone,
                    ':tipo_produto' => $tipoProduto,
                    ':tecido_preferido' => $tecidoPreferido !== ''
                        ? $tecidoPreferido
                        : null,
                    ':dimensoes' => $dimensoes !== ''
                        ? $dimensoes
                        : null,
                    ':descricao' => $descricao,
                    ':status' => 'recebida'
                ]);

                $encomendaId = (int) $conexao->lastInsertId();

                /*
                 * Registra as imagens no banco.
                 */
                $inserirImagem = $conexao->prepare("
                    INSERT INTO imagens_encomendas (
                        encomenda_id,
                        caminho
                    ) VALUES (
                        :encomenda_id,
                        :caminho
                    )
                ");

                foreach ($arquivosValidos as $arquivo) {

                    $nomeSeguro = bin2hex(random_bytes(16))
                        . '.'
                        . $arquivo['extensao'];

                    $destinoAbsoluto = $diretorioUploads
                        . '/'
                        . $nomeSeguro;

                    $destinoRelativo = 'uploads/encomendas/'
                        . $nomeSeguro;

                    if (!move_uploaded_file(
                        $arquivo['temporario'],
                        $destinoAbsoluto
                    )) {

                        throw new RuntimeException(
                            'Não foi possível salvar uma das imagens.'
                        );
                    }

                    $arquivosSalvos[] = $destinoAbsoluto;

                    $inserirImagem->execute([
                        ':encomenda_id' => $encomendaId,
                        ':caminho' => $destinoRelativo
                    ]);
                }

                /*
                 * Confirma o registro no banco.
                 */
                $conexao->commit();

            } catch (Throwable $erroBanco) {

                if ($conexao->inTransaction()) {
                    $conexao->rollBack();
                }

                /*
                 * Remove os arquivos se o registro falhar.
                 */
                foreach ($arquivosSalvos as $arquivoSalvo) {

                    if (is_file($arquivoSalvo)) {
                        unlink($arquivoSalvo);
                    }
                }

                error_log(
                    'Erro ao registrar encomenda TELINE: ' .
                    $erroBanco->getMessage()
                );

                $erro = 'Não foi possível registrar sua solicitação. Tente novamente.';
            }

            /*
             * Envia o e-mail somente depois que o banco
             * confirmar o registro.
             */
            if (empty($erro)) {

                $emailEnviado = false;

                try {

                    encomendaEnviarEmail([
                        'id' => $encomendaId,
                        'nome' => $cliente['nome'],
                        'email' => $cliente['email'],
                        'telefone' => $telefone,
                        'tipo_produto' => $tipoProduto,
                        'tecido_preferido' => $tecidoPreferido,
                        'dimensoes' => $dimensoes,
                        'descricao' => $descricao
                    ], $arquivosSalvos);

                    $emailEnviado = true;

                } catch (Throwable $erroEmail) {

                    error_log(
                        'Erro ao enviar e-mail de encomenda TELINE: ' .
                        $erroEmail->getMessage()
                    );
                }

                /*
                 * Guarda a confirmação para exibir após o redirecionamento.
                 */
                $_SESSION['encomenda_sucesso'] = $encomendaId;
                $_SESSION['encomenda_email_enviado'] = $emailEnviado;

                $_SESSION['token_encomenda'] = bin2hex(random_bytes(32));

                header('Location: encomenda.php?enviada=1');
                exit;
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

    <meta name="description" content="Solicite uma peça personalizada na TELINE.">

    <title>Encomenda Personalizada | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/encomenda.css">

</head>

<body class="pagina-encomenda">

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
            <li><a href="minha-conta.php">Minha conta</a></li>

        </ul>

    </nav>

</header>

<main>

    <div class="encomenda-container">

        <section class="encomenda-cabecalho">

            <span class="eyebrow">TELINE · CRIAÇÃO PERSONALIZADA</span>

            <h1>Uma peça <em>do seu jeito.</em></h1>

            <p>
                Tem uma ideia diferente ou deseja uma peça que não encontrou
                no catálogo? Conte para nós o que imaginou.
            </p>

        </section>

        <?php if ($solicitacaoEnviada): ?>

            <section class="encomenda-sucesso">

                <span class="encomenda-sucesso-simbolo">✓</span>

                <span class="eyebrow">SOLICITAÇÃO RECEBIDA</span>

                <h2>Sua ideia chegou até nós.</h2>

                <p>
                    Sua solicitação foi registrada e será analisada pela equipe
                    da TELINE. Entraremos em contato pelos dados informados.
                </p>

                <div class="encomenda-numero">

                    <span>NÚMERO DA SOLICITAÇÃO</span>

                    <strong>#<?= (int) $numeroEncomenda ?></strong>

                </div>

                <?php if ($emailEnviado): ?>

                    <p class="encomenda-email-sucesso">
                        A solicitação também foi encaminhada ao e-mail da equipe TELINE.
                    </p>

                <?php else: ?>

                    <div class="encomenda-erro" role="status">

                        A solicitação foi salva no sistema, mas não conseguimos
                        encaminhar o e-mail neste momento. A equipe poderá
                        consultar sua solicitação pelo painel.

                    </div>

                <?php endif; ?>

                <div class="encomenda-sucesso-acoes">

                    <a href="minha-conta.php">
                        Minha conta <span>→</span>
                    </a>

                    <a href="catalogo.php">
                        Explorar catálogo
                    </a>

                </div>

            </section>

        <?php else: ?>

            <section class="encomenda-formulario-container">

                <div class="encomenda-introducao">

                    <span class="eyebrow">SUA SOLICITAÇÃO</span>

                    <h2>Conte sua ideia.</h2>

                    <p>
                        Preencha as informações abaixo para que possamos
                        entender melhor o que deseja criar.
                    </p>

                </div>

                <?php if ($erro !== ''): ?>

                    <div class="encomenda-erro" role="alert">
                        <?= encomendaEscapar($erro) ?>
                    </div>

                <?php endif; ?>

                <form
                    method="POST"
                    action="encomenda.php"
                    enctype="multipart/form-data"
                    class="encomenda-formulario"
                >

                    <input
                        type="hidden"
                        name="token_encomenda"
                        value="<?= encomendaEscapar($_SESSION['token_encomenda']) ?>"
                    >

                    <div class="encomenda-grupo">

                        <h3>Seus dados</h3>

                        <p>
                            Utilizaremos essas informações para entrar em contato.
                        </p>

                        <div class="encomenda-campo">

                            <label for="nome">Nome completo</label>

                            <input
                                type="text"
                                id="nome"
                                value="<?= encomendaEscapar($nome) ?>"
                                readonly
                            >

                        </div>

                        <div class="encomenda-campo">

                            <label for="email">E-mail</label>

                            <input
                                type="email"
                                id="email"
                                value="<?= encomendaEscapar($email) ?>"
                                readonly
                            >

                        </div>

                        <div class="encomenda-campo">

                            <label for="telefone">Telefone para contato</label>

                            <input
                                type="tel"
                                id="telefone"
                                name="telefone"
                                value="<?= encomendaEscapar($telefone) ?>"
                                maxlength="20"
                                autocomplete="tel"
                                placeholder="(00) 00000-0000"
                                required
                            >

                        </div>

                    </div>

                    <div class="encomenda-grupo">

                        <h3>Sobre a peça</h3>

                        <p>
                            Explique o que deseja encomendar.
                        </p>

                        <div class="encomenda-campo">

                            <label for="tipo_produto">
                                Que tipo de produto deseja?
                            </label>

                            <input
                                type="text"
                                id="tipo_produto"
                                name="tipo_produto"
                                value="<?= encomendaEscapar($tipoProduto) ?>"
                                maxlength="100"
                                placeholder="Ex.: Bolsa, almofada, nécessaire..."
                                required
                            >

                        </div>

                        <div class="encomenda-campo">

                            <label for="tecido_preferido">
                                Tecido ou estampa de preferência
                            </label>

                            <input
                                type="text"
                                id="tecido_preferido"
                                name="tecido_preferido"
                                value="<?= encomendaEscapar($tecidoPreferido) ?>"
                                maxlength="150"
                                placeholder="Ex.: Floral rosa, jeans, tecido liso..."
                            >

                            <small>Campo opcional.</small>

                        </div>

                        <div class="encomenda-campo">

                            <label for="dimensoes">
                                Dimensões aproximadas
                            </label>

                            <input
                                type="text"
                                id="dimensoes"
                                name="dimensoes"
                                value="<?= encomendaEscapar($dimensoes) ?>"
                                maxlength="150"
                                placeholder="Ex.: 30 cm de largura por 25 cm de altura"
                            >

                            <small>Campo opcional.</small>

                        </div>

                        <div class="encomenda-campo">

                            <label for="descricao">Descreva sua ideia</label>

                            <textarea
                                id="descricao"
                                name="descricao"
                                rows="7"
                                maxlength="10000"
                                placeholder="Conte como imagina a peça, quais características deseja e outros detalhes importantes..."
                                required
                            ><?= encomendaEscapar($descricao) ?></textarea>

                        </div>

                    </div>

                    <div class="encomenda-grupo">

                        <h3>Imagens de referência</h3>

                        <p>
                            Envie imagens que ajudem a demonstrar o modelo
                            ou a aparência que imaginou.
                        </p>

                        <div class="encomenda-upload">

                            <label for="imagens">

                                <span class="encomenda-upload-icone">

                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="1.5"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        aria-hidden="true"
                                    >
                                        <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                                        <circle cx="8.5" cy="8.5" r="1.5"></circle>
                                        <path d="m21 15-5-5L5 21"></path>
                                    </svg>

                                </span>

                                <strong>Escolher imagens</strong>

                                <small>
                                    JPG, PNG ou WEBP. Até 4 imagens de 5 MB cada.
                                </small>

                            </label>

                            <input
                                type="file"
                                id="imagens"
                                name="imagens[]"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                multiple
                            >

                            <div
                                id="imagens-selecionadas"
                                class="encomenda-imagens-selecionadas"
                            >
                                Nenhuma imagem selecionada.
                            </div>

                        </div>

                    </div>

                    <div class="encomenda-aviso">

                        <span>✳</span>

                        <p>
                            O envio desta solicitação não representa a confirmação
                            de uma compra. A equipe da TELINE analisará sua ideia
                            e entrará em contato para conversar sobre
                            disponibilidade, valores e prazo de produção.
                        </p>

                    </div>

                    <div class="encomenda-acoes">

                        <a href="catalogo.php" class="encomenda-voltar">
                            ← Voltar ao catálogo
                        </a>

                        <button type="submit" class="encomenda-enviar">
                            Enviar solicitação <span>→</span>
                        </button>

                    </div>

                </form>

            </section>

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

if (menuToggle && menu) {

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

}

/*
 * Mostra os nomes dos arquivos selecionados.
 */
const campoImagens = document.getElementById('imagens');

const imagensSelecionadas = document.getElementById(
    'imagens-selecionadas'
);

if (campoImagens && imagensSelecionadas) {

    campoImagens.addEventListener('change', () => {

        const arquivos = Array.from(campoImagens.files);

        if (arquivos.length === 0) {

            imagensSelecionadas.textContent =
                'Nenhuma imagem selecionada.';

            return;
        }

        if (arquivos.length > 4) {

            imagensSelecionadas.textContent =
                'Selecione no máximo 4 imagens.';

            campoImagens.value = '';

            return;
        }

        const lista = arquivos.map(arquivo => arquivo.name);

        imagensSelecionadas.textContent = lista.join(', ');

    });

}

</script>

</body>
</html>

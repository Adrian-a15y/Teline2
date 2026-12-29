<?php
session_start();

if (empty($_SESSION['csrf_contato'])) {
    $_SESSION['csrf_contato'] = bin2hex(random_bytes(32));
}

$formulario = [
    'nome' => '',
    'email' => '',
    'assunto' => '',
    'mensagem' => ''
];

$erros = [];
$sucesso = !empty($_SESSION['contato_sucesso']);
$avisoEmail = !empty($_SESSION['contato_aviso_email']);
unset($_SESSION['contato_sucesso'], $_SESSION['contato_aviso_email']);

function contatoEscapar(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
}

function contatoEnviarEmail(array $formulario): void
{
    $autoload = __DIR__ . '/vendor/autoload.php';
    $arquivoConfiguracao = __DIR__ . '/config/email.php';

    if (!is_file($autoload)) {
        throw new RuntimeException('PHPMailer não está instalado. Execute composer require phpmailer/phpmailer na pasta do projeto.');
    }

    if (!is_file($arquivoConfiguracao)) {
        throw new RuntimeException('O arquivo config/email.php não foi criado.');
    }

    require_once $autoload;
    $config = require $arquivoConfiguracao;

    if (!is_array($config)) {
        throw new RuntimeException('A configuração de e-mail é inválida.');
    }

    $camposObrigatorios = ['host', 'port', 'username', 'password', 'to_email', 'from_name'];

    foreach ($camposObrigatorios as $campo) {
        if (!isset($config[$campo]) || trim((string) $config[$campo]) === '') {
            throw new RuntimeException('Falta preencher a configuração SMTP: ' . $campo);
        }
    }

    if (str_contains((string) $config['password'], 'COLOQUE_')) {
        throw new RuntimeException('A senha de app do Gmail ainda não foi configurada.');
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->isSMTP();
    $mail->Host = (string) $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = (string) $config['username'];
    $mail->Password = (string) $config['password'];
    $mail->Port = (int) $config['port'];
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPDebug = 0;
    $mail->Timeout = 20;

    $remetente = (string) ($config['from_email'] ?? $config['username']);
    $mail->setFrom($remetente, (string) $config['from_name']);
    $mail->addAddress((string) $config['to_email']);
    $mail->addReplyTo($formulario['email'], $formulario['nome']);

    $mail->isHTML(true);
    $mail->Subject = 'Nova mensagem pelo site TELINE: ' . $formulario['assunto'];

    $nome = nl2br(contatoEscapar($formulario['nome']));
    $email = contatoEscapar($formulario['email']);
    $assunto = contatoEscapar($formulario['assunto']);
    $mensagem = nl2br(contatoEscapar($formulario['mensagem']));

    $mail->Body = '
        <div style="font-family:Arial,sans-serif;color:#202020;line-height:1.6;max-width:680px">
            <h2 style="font-weight:600">Nova mensagem recebida pelo site da TELINE</h2>
            <p><strong>Nome:</strong> ' . $nome . '</p>
            <p><strong>E-mail:</strong> ' . $email . '</p>
            <p><strong>Assunto:</strong> ' . $assunto . '</p>
            <div style="margin-top:24px;padding:20px;background:#f5f2f2;border-left:3px solid #9c777a">
                <strong>Mensagem</strong>
                <p>' . $mensagem . '</p>
            </div>
            <p style="color:#777;font-size:12px;margin-top:24px">Mensagem enviada pelo formulário de contato do site TELINE.</p>
        </div>
    ';

    $mail->AltBody =
        "Nova mensagem recebida pelo site da TELINE\n\n" .
        "Nome: " . $formulario['nome'] . "\n" .
        "E-mail: " . $formulario['email'] . "\n" .
        "Assunto: " . $formulario['assunto'] . "\n\n" .
        "Mensagem:\n" . $formulario['mensagem'];

    $mail->send();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($formulario as $campo => $valor) {
        $formulario[$campo] = trim((string) ($_POST[$campo] ?? ''));
    }

    $tokenRecebido = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_contato'], $tokenRecebido)) {
        $erros[] = 'Não foi possível validar o envio. Atualize a página e tente novamente.';
    }

    // Campo-armadilha simples para reduzir envios automatizados.
    if (!empty($_POST['site'])) {
        $erros[] = 'Não foi possível enviar sua mensagem.';
    }

    if ($formulario['nome'] === '' || mb_strlen($formulario['nome']) > 120) {
        $erros[] = 'Informe seu nome (até 120 caracteres).';
    }

    if (!filter_var($formulario['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($formulario['email']) > 190) {
        $erros[] = 'Informe um endereço de e-mail válido.';
    }

    $assuntosPermitidos = [
        'Dúvida sobre um produto',
        'Disponibilidade de tecidos',
        'Encomenda especial',
        'Pedido ou prazo de produção',
        'Outro assunto'
    ];

    if (!in_array($formulario['assunto'], $assuntosPermitidos, true)) {
        $erros[] = 'Selecione o assunto da mensagem.';
    }

    $tamanhoMensagem = mb_strlen($formulario['mensagem']);

    if ($tamanhoMensagem < 10 || $tamanhoMensagem > 3000) {
        $erros[] = 'A mensagem deve ter entre 10 e 3.000 caracteres.';
    }

    if (empty($erros)) {
        $emailEnviado = false;

        try {
            contatoEnviarEmail($formulario);
            $emailEnviado = true;
        } catch (Throwable $erro) {
            // O detalhe fica no log do PHP; nunca mostrar credenciais ou detalhes SMTP ao visitante.
            error_log('Erro ao enviar e-mail do formulário TELINE: ' . $erro->getMessage());
        }

        $mensagemSalva = false;

        try {
            require_once __DIR__ . '/config/conexao.php';

            $sql = "
                INSERT INTO mensagens_contato
                    (nome, email, assunto, mensagem, status, criado_em)
                VALUES
                    (:nome, :email, :assunto, :mensagem, 'novo', CURRENT_TIMESTAMP)
            ";

            $consulta = $conexao->prepare($sql);
            $consulta->execute([
                ':nome' => $formulario['nome'],
                ':email' => $formulario['email'],
                ':assunto' => $formulario['assunto'],
                ':mensagem' => $formulario['mensagem']
            ]);

            $mensagemSalva = true;

        } catch (Throwable $erro) {
            error_log('Erro ao salvar mensagem de contato: ' . $erro->getMessage());
        }

        if ($emailEnviado) {
            $_SESSION['contato_sucesso'] = true;
            $_SESSION['csrf_contato'] = bin2hex(random_bytes(32));
            header('Location: contato.php');
            exit;
        }

        if ($mensagemSalva) {
            // A mensagem fica guardada no banco, mas o visitante é informado de que o e-mail falhou.
            $_SESSION['contato_aviso_email'] = true;
            $_SESSION['csrf_contato'] = bin2hex(random_bytes(32));
            header('Location: contato.php');
            exit;
        }

        $erros[] = 'Não foi possível enviar nem registrar sua mensagem. Tente novamente mais tarde.';
    }
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$quantidadeCarrinho = 0;

foreach ($_SESSION['carrinho'] ?? [] as $item) {
    $quantidadeCarrinho += (int) ($item['quantidade'] ?? 0);
}
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Entre em contato com a TELINE para tirar dúvidas sobre produtos, tecidos e encomendas especiais.">

    <title>TELINE | Contato</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/contato.css">
</head>

<body class="pagina-contato">

<header class="site-header">
    <nav class="navbar" aria-label="Navegação principal">

        <a href="index.php" class="logo-link" aria-label="TELINE — página inicial">
            <img src="assets/imagens/logo_telaine.png" alt="TELINE" class="logo">
        </a>

        <button class="menu-toggle" type="button" aria-label="Abrir menu" aria-expanded="false" aria-controls="menu-principal">
            <span></span>
            <span></span>
        </button>

        <ul class="menu" id="menu-principal">
            <li><a href="index.php" class="ativo">Início</a></li>
            <li><a href="catalogo.php">Catálogo</a></li>
            <li><a href="sobre.php">Sobre</a></li>
            <li><a href="contato.php">Contato</a></li>

            <li>
                <a href="carrinho.php"
                   class="menu-carrinho"
                   aria-label="Carrinho com <?= $quantidadeCarrinho ?> itens">

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"
                         aria-hidden="true">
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
        </ul>

    </nav>
</header>

    <main>
        <section class="contact-section">
            <div class="contact-intro">
                <span class="eyebrow">CONTATO · FALE COM A TELINE</span>
                <h1>Uma ideia, uma dúvida ou uma nova <em>possibilidade?</em></h1>
                <p>
                    Quer saber mais sobre nossos modelos, tecidos disponíveis ou
                    encomendas especiais? Conte para nós o que você está procurando.
                </p>

                <div class="contact-note">
                    <span class="contact-note-line" aria-hidden="true"></span>
                    <p>Queremos entender o que você imaginou para ajudar a transformar sua ideia em uma peça.</p>
                </div>

                <div class="contact-topics">
                    <span class="eyebrow">PODEMOS CONVERSAR SOBRE</span>
                    <div class="contact-topic"><span>01</span><p>Modelos e valores dos produtos</p></div>
                    <div class="contact-topic"><span>02</span><p>Tecidos e combinações disponíveis</p></div>
                    <div class="contact-topic"><span>03</span><p>Encomendas personalizadas</p></div>
                </div>
            </div>

            <div class="contact-form-panel">
                <div class="contact-form-heading">
                    <span class="eyebrow">ENVIE SUA MENSAGEM</span>
                    <h2>Vamos começar <em>por aqui.</em></h2>
                    <p>Preencha os campos abaixo. Sua mensagem será encaminhada para o e-mail da equipe TELINE.</p>
                </div>

                <?php if ($sucesso): ?>
                    <div class="contact-alert contact-alert-success" role="status">
                        Sua mensagem foi enviada para a equipe da TELINE. Obrigado pelo contato!
                    </div>
                <?php endif; ?>

                <?php if ($avisoEmail): ?>
                    <div class="contact-alert contact-alert-error" role="status">
                        Sua mensagem foi registrada, mas não conseguimos encaminhá-la por e-mail neste momento. A equipe poderá consultar o registro no sistema.
                    </div>
                <?php endif; ?>

                <?php if (!empty($erros)): ?>
                    <div class="contact-alert contact-alert-error" role="alert">
                        <p>Não foi possível concluir o envio:</p>
                        <ul>
                            <?php foreach ($erros as $erro): ?>
                                <li><?= contatoEscapar($erro) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form class="contact-form" action="contato.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?= contatoEscapar($_SESSION['csrf_contato']) ?>">

                    <div class="contact-honeypot" aria-hidden="true">
                        <label for="site">Não preencha este campo</label>
                        <input type="text" name="site" id="site" tabindex="-1" autocomplete="off">
                    </div>

                    <div class="contact-form-row">
                        <div class="form-field">
                            <label for="nome">Seu nome</label>
                            <input type="text" id="nome" name="nome" maxlength="120" autocomplete="name" placeholder="Como podemos chamar você?" value="<?= contatoEscapar($formulario['nome']) ?>" required>
                        </div>

                        <div class="form-field">
                            <label for="email">E-mail</label>
                            <input type="email" id="email" name="email" maxlength="190" autocomplete="email" placeholder="voce@exemplo.com" value="<?= contatoEscapar($formulario['email']) ?>" required>
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="assunto">Sobre o que deseja conversar?</label>
                        <select id="assunto" name="assunto" required>
                            <option value="" disabled <?= $formulario['assunto'] === '' ? 'selected' : '' ?>>Selecione um assunto</option>
                            <?php foreach ([
                                'Dúvida sobre um produto',
                                'Disponibilidade de tecidos',
                                'Encomenda especial',
                                'Pedido ou prazo de produção',
                                'Outro assunto'
                            ] as $assunto): ?>
                                <option value="<?= contatoEscapar($assunto) ?>" <?= $formulario['assunto'] === $assunto ? 'selected' : '' ?>><?= contatoEscapar($assunto) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="mensagem">Sua mensagem</label>
                        <textarea id="mensagem" name="mensagem" rows="6" minlength="10" maxlength="3000" placeholder="Escreva aqui os detalhes da sua dúvida ou ideia..." required><?= contatoEscapar($formulario['mensagem']) ?></textarea>
                        <span class="field-help">De 10 a 3.000 caracteres.</span>
                    </div>

                    <button type="submit" class="button button-dark contact-submit">
                        Enviar mensagem <span aria-hidden="true">↗</span>
                    </button>

                    <p class="contact-privacy-note">Envie apenas as informações necessárias para que possamos entender e responder à sua solicitação.</p>
                </form>
            </div>
        </section>

        <section class="contact-bottom">
            <div>
                <span class="eyebrow">AINDA ESCOLHENDO?</span>
                <h2>Descubra os modelos e encontre sua <em>combinação.</em></h2>
            </div>
            <a href="catalogo.php" class="button button-light">Explorar catálogo <span aria-hidden="true">↗</span></a>
        </section>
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
                <p>Novas possibilidades para tecidos que ainda têm muito a oferecer.</p>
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
            menuToggle.setAttribute('aria-label', aberto ? 'Fechar menu' : 'Abrir menu');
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


<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function produtoEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function produtoImagemExiste(?string $caminho): bool
{
    if (empty($caminho)) {
        return false;
    }

    if (preg_match('~^https?://~i', $caminho)) {
        return true;
    }

    return is_file(__DIR__ . '/' . ltrim($caminho, '/'));
}

$produtoId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$produtoId) {
    http_response_code(404);
    die('Produto não encontrado. <a href="catalogo.php">Voltar ao catálogo</a>.');
}

try {
    $sql = "
        SELECT
            p.id,
            p.nome,
            p.descricao,
            p.preco,
            p.prazo_producao_dias,
            c.nome AS categoria_nome,
            c.slug AS categoria_slug

        FROM produtos p

        INNER JOIN categorias c
            ON c.id = p.categoria_id

        WHERE p.id = :id
          AND p.ativo = 1
          AND c.ativo = 1

        LIMIT 1
    ";

    $consulta = $conexao->prepare($sql);
    $consulta->execute(['id' => $produtoId]);

    $produto = $consulta->fetch();

    if (!$produto) {
        http_response_code(404);
        die('Produto não encontrado. <a href="catalogo.php">Voltar ao catálogo</a>.');
    }

    $sqlImagens = "
        SELECT caminho
        FROM imagens_produtos
        WHERE produto_id = :produto_id
        ORDER BY principal DESC, ordem ASC, id ASC
    ";

    $consulta = $conexao->prepare($sqlImagens);
    $consulta->execute(['produto_id' => $produtoId]);

    $imagens = $consulta->fetchAll(PDO::FETCH_COLUMN);

    $imagens = array_values(array_filter(
        $imagens,
        'produtoImagemExiste'
    ));

    $sqlTecidos = "
        SELECT
            t.id,
            t.nome,
            t.descricao,

            COALESCE(
                (
                    SELECT it.caminho
                    FROM imagens_tecidos it
                    WHERE it.tecido_id = t.id
                    ORDER BY it.principal DESC, it.id ASC
                    LIMIT 1
                ),
                t.imagem
            ) AS imagem

        FROM produto_tecidos pt

        INNER JOIN tecidos t
            ON t.id = pt.tecido_id

        WHERE pt.produto_id = :produto_id
          AND t.disponivel = 1

        ORDER BY t.nome ASC
    ";

    $consulta = $conexao->prepare($sqlTecidos);
    $consulta->execute(['produto_id' => $produtoId]);

    $tecidos = $consulta->fetchAll();

} catch (PDOException $erro) {
    error_log($erro->getMessage());

    http_response_code(500);
    die('Não foi possível carregar este produto neste momento.');
}


$tamanhos = [
    '40x40' => '40 × 40 cm',
    '45x45' => '45 × 45 cm',
    '50x50' => '50 × 50 cm'
];

$erroFormulario = '';
$tecidoSelecionado = null;
$tamanhoSelecionado = '40x40';
$quantidadeSelecionada = 1;

if (empty($_SESSION['carrinho']) || !is_array($_SESSION['carrinho'])) {
    $_SESSION['carrinho'] = [];
}

function produtoSincronizarCarrinhoBanco(PDO $conexao, int $clienteId): int
{
    $criarCarrinho = $conexao->prepare("
        INSERT INTO carrinhos (cliente_id)
        VALUES (:cliente_id)
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)
    ");

    $criarCarrinho->execute([
        ':cliente_id' => $clienteId
    ]);

    $carrinhoId = (int) $conexao->lastInsertId();

    if ($carrinhoId <= 0) {
        $consultaId = $conexao->prepare("
            SELECT id
            FROM carrinhos
            WHERE cliente_id = :cliente_id
            LIMIT 1
        ");

        $consultaId->execute([
            ':cliente_id' => $clienteId
        ]);

        $carrinhoId = (int) $consultaId->fetchColumn();
    }

    if ($carrinhoId <= 0) {
        throw new RuntimeException('Não foi possível localizar o carrinho.');
    }

    /*
     * Na primeira sincronização, incorpora os produtos
     * que estavam no carrinho de visitante.
     */
    if (empty($_SESSION['cliente_carrinho_carregado'])) {

        $itensSessao = $_SESSION['carrinho'];

        if (is_array($itensSessao) && !empty($itensSessao)) {

            $importar = $conexao->prepare("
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

            foreach ($itensSessao as $item) {

                $produtoId = (int) ($item['produto_id'] ?? 0);
                $tecidoId = (int) ($item['tecido_id'] ?? 0);
                $quantidade = (int) ($item['quantidade'] ?? 0);
                $tamanho = $item['tamanho'] ?? 'Único';

                if (
                    $produtoId <= 0 ||
                    $tecidoId <= 0 ||
                    $quantidade <= 0 ||
                    !is_string($tamanho) ||
                    $tamanho === '' ||
                    strlen($tamanho) > 30
                ) {
                    continue;
                }

                $importar->execute([
                    ':carrinho_id' => $carrinhoId,
                    ':produto_id' => $produtoId,
                    ':tecido_id' => $tecidoId,
                    ':tamanho' => $tamanho,
                    ':quantidade' => min($quantidade, 99)
                ]);
            }
        }
    }

    /*
     * Busca os dados atualizados diretamente do banco.
     */
    $consulta = $conexao->prepare("
        SELECT
            ic.produto_id,
            p.nome,
            p.preco,

            (
                SELECT ip.caminho
                FROM imagens_produtos ip
                WHERE ip.produto_id = p.id
                ORDER BY ip.principal DESC, ip.ordem ASC, ip.id ASC
                LIMIT 1
            ) AS imagem,

            ic.tecido_id,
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

    $_SESSION['carrinho'] = [];

    foreach ($itensBanco as $item) {

        $chave = implode('-', [
            (int) $item['produto_id'],
            (int) $item['tecido_id'],
            $item['tamanho']
        ]);

        $_SESSION['carrinho'][$chave] = [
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

    $_SESSION['cliente_carrinho_carregado'] = true;

    return $carrinhoId;
}

if (empty($_SESSION['token_produto'])) {
    $_SESSION['token_produto'] = bin2hex(random_bytes(32));
}

/*
 * Identifica se existe um cliente conectado.
 */
$clienteId = !empty($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

$carrinhoBancoId = null;

/*
 * Se estiver conectado, carrega o carrinho salvo no banco.
 */
if ($clienteId > 0) {

    try {

        $carrinhoBancoId = produtoSincronizarCarrinhoBanco(
            $conexao,
            $clienteId
        );

    } catch (Throwable $erro) {

        error_log($erro->getMessage());

        $erroFormulario = 'Não foi possível carregar seu carrinho. Tente novamente.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $tokenRecebido = $_POST['token_produto'] ?? '';

    $tecidoRecebido = $_POST['tecido_id'] ?? '';
    $quantidadeRecebida = $_POST['quantidade'] ?? '';

    $tecidoId = is_scalar($tecidoRecebido)
        ? filter_var($tecidoRecebido, FILTER_VALIDATE_INT)
        : false;

    $quantidade = is_scalar($quantidadeRecebida)
        ? filter_var($quantidadeRecebida, FILTER_VALIDATE_INT)
        : false;

    $quantidadeSelecionada = (
        $quantidade !== false && $quantidade !== null
    ) ? (int) $quantidade : 1;

    if (
        !is_string($tokenRecebido) ||
        !hash_equals($_SESSION['token_produto'], $tokenRecebido)
    ) {

        $erroFormulario = 'Sua sessão expirou. Atualize a página e tente novamente.';

    } elseif (!$tecidoId) {

        $erroFormulario = 'Selecione um tecido para continuar.';

    } elseif (!$quantidade || $quantidade < 1 || $quantidade > 20) {

        $erroFormulario = 'Selecione uma quantidade entre 1 e 20.';

    } else {

        foreach ($tecidos as $tecido) {

            if ((int) $tecido['id'] === (int) $tecidoId) {

                $tecidoSelecionado = $tecido;
                break;
            }
        }

        if (!$tecidoSelecionado) {
            $erroFormulario = 'O tecido selecionado não está disponível para este produto.';
        }
    }

    if (empty($erroFormulario)) {

        if ($produto['categoria_slug'] === 'almofadas') {

            $tamanhoRecebido = $_POST['tamanho'] ?? '';

            if (
                !is_string($tamanhoRecebido) ||
                !array_key_exists($tamanhoRecebido, $tamanhos)
            ) {
                $erroFormulario = 'Selecione um tamanho válido.';
            } else {
                $tamanhoSelecionado = $tamanhoRecebido;
            }

        } else {

            $tamanhoSelecionado = 'Único';
        }
    }

    if (empty($erroFormulario)) {

        $imagemProduto = $imagens[0] ?? null;

        /*
         * Cliente conectado: salva no banco.
         */
        if ($clienteId > 0) {

            if ($carrinhoBancoId === null) {

                $erroFormulario = 'Não foi possível acessar seu carrinho. Tente novamente.';

            } else {

                try {

                    $salvarItem = $conexao->prepare("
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

                    $salvarItem->execute([
                        ':carrinho_id' => $carrinhoBancoId,
                        ':produto_id' => (int) $produto['id'],
                        ':tecido_id' => (int) $tecidoSelecionado['id'],
                        ':tamanho' => $tamanhoSelecionado,
                        ':quantidade' => $quantidadeSelecionada
                    ]);

                    /*
                     * Atualiza a sessão com o conteúdo do banco.
                     */
                    produtoSincronizarCarrinhoBanco(
                        $conexao,
                        $clienteId
                    );

                } catch (Throwable $erro) {

                    error_log($erro->getMessage());

                    $erroFormulario = 'Não foi possível adicionar o produto ao carrinho.';
                }
            }

        } else {

            /*
             * Visitante: continua utilizando somente a sessão.
             */
            $chaveCarrinho = implode('-', [
                $produto['id'],
                $tecidoSelecionado['id'],
                $tamanhoSelecionado
            ]);

            if (isset($_SESSION['carrinho'][$chaveCarrinho])) {

                $_SESSION['carrinho'][$chaveCarrinho]['quantidade'] +=
                    $quantidadeSelecionada;

            } else {

                $_SESSION['carrinho'][$chaveCarrinho] = [
                    'produto_id' => (int) $produto['id'],
                    'nome' => $produto['nome'],
                    'preco' => (float) $produto['preco'],
                    'imagem' => $imagemProduto,
                    'tecido_id' => (int) $tecidoSelecionado['id'],
                    'tecido_nome' => $tecidoSelecionado['nome'],
                    'tamanho' => $tamanhoSelecionado,
                    'quantidade' => $quantidadeSelecionada
                ];
            }
        }

        if (empty($erroFormulario)) {

            header(
                'Location: produto.php?id=' .
                (int) $produto['id'] .
                '&adicionado=1'
            );

            exit;
        }
    }
}

$mensagemAdicionado = isset($_GET['adicionado']);

$precoFormatado = 'R$ ' . number_format(
    (float) $produto['preco'],
    2,
    ',',
    '.'
);

$quantidadeCarrinho = 0;

foreach ($_SESSION['carrinho'] as $item) {

    $quantidadeCarrinho += (int) ($item['quantidade'] ?? 0);
}
?>


<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="<?= produtoEscapar($produto['nome']) ?> — conheça o modelo e escolha seu tecido na TELINE.">

    <title><?= produtoEscapar($produto['nome']) ?> | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/produto.css">
</head>

<body class="pagina-produto">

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

        <div class="produto-container">

            <nav class="produto-breadcrumb" aria-label="Caminho de navegação">
                <a href="index.php">Início</a>
                <span>/</span>
                <a href="catalogo.php">Catálogo</a>
                <span>/</span>
                <span><?= produtoEscapar($produto['categoria_nome']) ?></span>
                <span>/</span>
                <strong><?= produtoEscapar($produto['nome']) ?></strong>
            </nav>

            <?php if ($mensagemAdicionado): ?>
                <div class="produto-feedback" role="status">
                    Produto adicionado ao carrinho com sucesso.
                </div>
            <?php endif; ?>

            <section class="produto-principal">

                <div class="produto-galeria">

                    <div class="produto-imagem-principal">

                        <?php if (!empty($imagens)): ?>

                            <img
                                src="<?= produtoEscapar($imagens[0]) ?>"
                                alt="<?= produtoEscapar($produto['nome']) ?>"
                                id="produto-imagem-principal"
                            >

                        <?php else: ?>

                            <div class="produto-imagem-placeholder">
                                <span>TELINE</span>
                                <small>IMAGEM EM BREVE</small>
                            </div>

                        <?php endif; ?>

                    </div>

                    <?php if (count($imagens) > 1): ?>

                        <div class="produto-miniaturas">

                            <?php foreach ($imagens as $indice => $imagem): ?>

                                <button
                                    type="button"
                                    class="produto-miniatura <?= $indice === 0 ? 'selecionada' : '' ?>"
                                    data-imagem="<?= produtoEscapar($imagem) ?>"
                                    aria-label="Ver imagem <?= $indice + 1 ?>"
                                >
                                    <img
                                        src="<?= produtoEscapar($imagem) ?>"
                                        alt=""
                                        loading="lazy"
                                    >
                                </button>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </div>

                <div class="produto-informacoes">

                    <span class="produto-categoria">
                        <?= produtoEscapar($produto['categoria_nome']) ?>
                    </span>

                    <h1><?= produtoEscapar($produto['nome']) ?></h1>

                    <div class="produto-preco">
                        <?= $precoFormatado ?>
                    </div>

                    <span class="produto-preco-legenda">
                        Valor base do modelo
                    </span>

                    <p class="produto-descricao-resumo">
                        <?= !empty($produto['descricao'])
                            ? nl2br(produtoEscapar($produto['descricao']))
                            : 'Uma peça produzida por encomenda, com tecidos reaproveitados e atenção a cada detalhe.' ?>
                    </p>

                    <div class="produto-aviso">
                        <span>✳</span>
                        <p>
                            Este produto é feito por encomenda. Escolha seu tecido
                            entre as opções disponíveis para este modelo.
                        </p>
                    </div>

                    <?php if ($erroFormulario): ?>

                        <div class="produto-feedback produto-feedback-erro" role="alert">
                            <?= produtoEscapar($erroFormulario) ?>
                        </div>

                    <?php endif; ?>

                    <?php if (!empty($tecidos)): ?>

                        <form method="POST" action="produto.php?id=<?= (int) $produto['id'] ?>" class="produto-formulario">

                            <input
                                type="hidden"
                                name="token_produto"
                                value="<?= produtoEscapar($_SESSION['token_produto']) ?>"
                            >

                            <fieldset class="produto-opcoes">
                                <legend>Escolha o tecido</legend>

                                <p class="produto-opcao-legenda">
                                    Selecione uma das opções disponíveis para este modelo.
                                </p>

                                <div class="produto-tecidos">

                                    <?php foreach ($tecidos as $tecido): ?>

                                        <label class="produto-tecido">

                                            <input
                                                type="radio"
                                                name="tecido_id"
                                                value="<?= (int) $tecido['id'] ?>"
                                                required
                                                <?= (
                                                    isset($_POST['tecido_id']) &&
                                                    (int) $_POST['tecido_id'] === (int) $tecido['id']
                                                ) ? 'checked' : '' ?>
                                            >

                                            <span class="produto-tecido-conteudo">

                                                <?php if (produtoImagemExiste($tecido['imagem'])): ?>

                                                    <img
                                                        src="<?= produtoEscapar($tecido['imagem']) ?>"
                                                        alt=""
                                                        loading="lazy"
                                                    >

                                                <?php else: ?>

                                                    <span class="produto-tecido-placeholder">TELINE</span>

                                                <?php endif; ?>

                                                <span class="produto-tecido-nome">
                                                    <?= produtoEscapar($tecido['nome']) ?>
                                                </span>

                                            </span>

                                        </label>

                                    <?php endforeach; ?>

                                </div>
                            </fieldset>

                            <?php if ($produto['categoria_slug'] === 'almofadas'): ?>

                                <fieldset class="produto-opcoes">

                                    <legend>Escolha o tamanho</legend>

                                    <div class="produto-tamanhos">

                                        <?php foreach ($tamanhos as $valor => $nome): ?>

                                            <label class="produto-tamanho">

                                                <input
                                                    type="radio"
                                                    name="tamanho"
                                                    value="<?= produtoEscapar($valor) ?>"
                                                    required
                                                    <?= $tamanhoSelecionado === $valor ? 'checked' : '' ?>
                                                >

                                                <span><?= produtoEscapar($nome) ?></span>

                                            </label>

                                        <?php endforeach; ?>

                                    </div>

                                </fieldset>

                            <?php endif; ?>

                            <div class="produto-quantidade">

                                <label for="quantidade">Quantidade</label>

                                <input
                                    type="number"
                                    id="quantidade"
                                    name="quantidade"
                                    value="<?= (int) $quantidadeSelecionada ?>"
                                    min="1"
                                    max="20"
                                    required
                                >

                            </div>

                            <button type="submit" class="produto-botao-adicionar">
                                Adicionar ao carrinho <span aria-hidden="true">→</span>
                            </button>

                        </form>

                    <?php else: ?>

                        <div class="produto-sem-tecidos">
                            <p>
                                No momento, não há tecidos disponíveis cadastrados
                                para este modelo.
                            </p>

                            <a href="contato.php" class="produto-botao-contato">
                                Consultar disponibilidade
                            </a>
                        </div>

                    <?php endif; ?>

                    <?php if (!empty($produto['prazo_producao_dias'])): ?>

                        <div class="produto-prazo">
                            <span>Prazo estimado de produção</span>
                            <strong>
                                <?= (int) $produto['prazo_producao_dias'] ?> dias
                            </strong>
                        </div>

                    <?php endif; ?>

                </div>

            </section>

            <section class="produto-detalhes">

                <nav class="produto-detalhes-menu" aria-label="Informações do produto">
                    <a href="#descricao">Descrição</a>
                    <a href="#detalhes">Detalhes</a>
                    <a href="#cuidados">Cuidados</a>
                </nav>

                <div class="produto-detalhes-conteudo">

                    <article id="descricao">
                        <h2>Sobre o modelo</h2>

                        <p>
                            <?= !empty($produto['descricao'])
                                ? nl2br(produtoEscapar($produto['descricao']))
                                : 'Cada modelo da TELINE é desenvolvido para dar novos usos aos tecidos reaproveitados, unindo criatividade e funcionalidade.' ?>
                        </p>
                    </article>

                    <article id="detalhes">
                        <h2>Detalhes do produto</h2>

                        <p>
                            Categoria: <?= produtoEscapar($produto['categoria_nome']) ?>
                        </p>

                        <p>
                            Produção: sob encomenda, conforme a disponibilidade dos tecidos.
                        </p>

                        <p>
                            O valor apresentado é o valor base cadastrado para este modelo.
                            Eventuais alterações de valor devem ser confirmadas antes da produção.
                        </p>
                    </article>

                    <article id="cuidados">
                        <h2>Cuidados com a peça</h2>

                        <p>
                            Os cuidados podem variar de acordo com o tecido escolhido.
                            Antes de lavar ou realizar qualquer limpeza, consulte as
                            orientações fornecidas pela TELINE para o material utilizado.
                        </p>
                    </article>

                </div>

            </section>

            <section class="produto-chamada">
                <span class="eyebrow">TELINE · FEITO POR ENCOMENDA</span>
                <h2>Uma nova história<br><em>começa com um tecido.</em></h2>
                <p>
                    Escolha sua combinação e transforme um material que já existe
                    em uma peça com uma nova finalidade.
                </p>
                <a href="contato.php" class="produto-link-contato">
                    Fale conosco <span aria-hidden="true">↗</span>
                </a>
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

        const imagemPrincipal = document.getElementById('produto-imagem-principal');

        document.querySelectorAll('.produto-miniatura').forEach(botao => {

            botao.addEventListener('click', () => {

                if (!imagemPrincipal) {
                    return;
                }

                imagemPrincipal.src = botao.dataset.imagem;

                document.querySelectorAll('.produto-miniatura').forEach(miniatura => {
                    miniatura.classList.remove('selecionada');
                });

                botao.classList.add('selecionada');
            });

        });
    </script>

</body>
</html>

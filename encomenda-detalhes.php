
<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function detalhesEncomendaEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function detalhesEncomendaStatus($status): string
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

/*
 * Verifica o login.
 */
$clienteId = !empty($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

if ($clienteId <= 0) {
    header('Location: login.php');
    exit;
}

/*
 * Valida o identificador da encomenda.
 */
$encomendaId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$encomendaId || $encomendaId <= 0) {
    http_response_code(404);
    die('Encomenda não encontrada.');
}

try {

    /*
     * Busca a encomenda garantindo que pertence ao cliente conectado.
     */
    $consulta = $conexao->prepare("
        SELECT
            id,
            nome_cliente,
            email_cliente,
            telefone_cliente,
            tipo_produto,
            tecido_preferido,
            dimensoes,
            descricao,
            valor_orcamento,
            status,
            criado_em,
            atualizado_em

        FROM encomendas_personalizadas

        WHERE id = :id
          AND cliente_id = :cliente_id

        LIMIT 1
    ");

    $consulta->execute([
        ':id' => $encomendaId,
        ':cliente_id' => $clienteId
    ]);

    $encomenda = $consulta->fetch();

    if (!$encomenda) {
        http_response_code(404);
        die('Encomenda não encontrada.');
    }

    /*
     * Busca as imagens da solicitação.
     */
    $consultaImagens = $conexao->prepare("
        SELECT id, caminho, criado_em
        FROM imagens_encomendas
        WHERE encomenda_id = :encomenda_id
        ORDER BY id ASC
    ");

    $consultaImagens->execute([
        ':encomenda_id' => $encomendaId
    ]);

    $imagens = $consultaImagens->fetchAll();

    /*
     * Valida os caminhos das imagens armazenadas.
     */
    $diretorioUploads = realpath(
        __DIR__ . '/uploads/encomendas'
    );

    $imagensValidas = [];

    foreach ($imagens as $imagem) {

        $caminhoRelativo = $imagem['caminho'];

        if (
            !is_string($caminhoRelativo) ||
            strpos($caminhoRelativo, 'uploads/encomendas/') !== 0 ||
            strpos($caminhoRelativo, '..') !== false ||
            !$diretorioUploads
        ) {
            continue;
        }

        $caminhoReal = realpath(
            __DIR__ . '/' . $caminhoRelativo
        );

        if (
            !$caminhoReal ||
            !is_file($caminhoReal) ||
            !str_starts_with(
                $caminhoReal,
                $diretorioUploads . DIRECTORY_SEPARATOR
            )
        ) {
            continue;
        }

        $imagensValidas[] = $imagem;
    }

    /*
     * Busca as atualizações registradas pela equipe.
     */
    $consultaHistorico = $conexao->prepare("
        SELECT
            status_anterior,
            status_novo,
            observacao,
            criado_em

        FROM historico_encomendas

        WHERE encomenda_id = :encomenda_id

        ORDER BY criado_em DESC, id DESC
    ");

    $consultaHistorico->execute([
        ':encomenda_id' => $encomendaId
    ]);

    $historico = $consultaHistorico->fetchAll();

} catch (PDOException $erroBanco) {

    error_log(
        'Erro ao carregar detalhes da encomenda: ' .
        $erroBanco->getMessage()
    );

    http_response_code(500);
    die('Não foi possível carregar os detalhes da encomenda.');

}

$dataCriacao = strtotime($encomenda['criado_em']);
$dataAtualizacao = strtotime($encomenda['atualizado_em']);

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Consulte os detalhes da sua encomenda personalizada na TELINE.">

    <title>Detalhes da Encomenda | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/encomenda-detalhes.css">

</head>

<body class="pagina-encomenda-detalhes">

<header class="site-header">

    <nav class="navbar" aria-label="Navegação principal">

        <a href="index.php" class="logo-link">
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

    <div class="detalhes-encomenda-container">

        <a href="minha-conta.php" class="detalhes-encomenda-voltar">
            ← Voltar para minha conta
        </a>

        <section class="detalhes-encomenda-cabecalho">

            <span class="eyebrow">TELINE · ENCOMENDA PERSONALIZADA</span>

            <h1>Detalhes da sua <em>encomenda.</em></h1>

            <div class="detalhes-encomenda-identificacao">

                <div>

                    <span>NÚMERO DA SOLICITAÇÃO</span>

                    <strong>
                        #<?= (int) $encomenda['id'] ?>
                    </strong>

                </div>

                <span class="detalhes-encomenda-status">
                    <?= detalhesEncomendaEscapar(
                        detalhesEncomendaStatus($encomenda['status'])
                    ) ?>
                </span>

            </div>

        </section>

        <div class="detalhes-encomenda-layout">

            <div class="detalhes-encomenda-conteudo">

                <section class="detalhes-encomenda-secao">

                    <span class="eyebrow">01 · SOLICITAÇÃO</span>

                    <h2>Informações da peça</h2>

                    <div class="detalhes-encomenda-dados">

                        <div>
                            <span>Produto desejado</span>

                            <strong>
                                <?= detalhesEncomendaEscapar(
                                    $encomenda['tipo_produto']
                                ) ?>
                            </strong>
                        </div>

                        <div>
                            <span>Tecido de preferência</span>

                            <strong>
                                <?= !empty($encomenda['tecido_preferido'])
                                    ? detalhesEncomendaEscapar(
                                        $encomenda['tecido_preferido']
                                    )
                                    : 'Não informado' ?>
                            </strong>
                        </div>

                        <div>
                            <span>Dimensões</span>

                            <strong>
                                <?= !empty($encomenda['dimensoes'])
                                    ? detalhesEncomendaEscapar(
                                        $encomenda['dimensoes']
                                    )
                                    : 'Não informadas' ?>
                            </strong>
                        </div>

                        <div>
                            <span>Data da solicitação</span>

                            <strong>
                                <?= $dataCriacao
                                    ? date('d/m/Y H:i', $dataCriacao)
                                    : 'Não informada' ?>
                            </strong>
                        </div>

                    </div>

                    <div class="detalhes-encomenda-descricao">

                        <span>Descrição da sua ideia</span>

                        <p>
                            <?= nl2br(
                                detalhesEncomendaEscapar(
                                    $encomenda['descricao']
                                )
                            ) ?>
                        </p>

                    </div>

                </section>

                <section class="detalhes-encomenda-secao">

                    <span class="eyebrow">02 · REFERÊNCIAS</span>

                    <h2>Imagens enviadas</h2>

                    <?php if (empty($imagensValidas)): ?>

                        <p class="detalhes-encomenda-sem-imagens">
                            Nenhuma imagem foi anexada a esta solicitação.
                        </p>

                    <?php else: ?>

                        <div class="detalhes-encomenda-imagens">

                            <?php foreach ($imagensValidas as $indice => $imagem): ?>

                                <a
                                    href="<?= detalhesEncomendaEscapar($imagem['caminho']) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="detalhes-encomenda-imagem"
                                    aria-label="Abrir imagem de referência <?= $indice + 1 ?>"
                                >

                                    <img
                                        src="<?= detalhesEncomendaEscapar($imagem['caminho']) ?>"
                                        alt="Imagem de referência <?= $indice + 1 ?>"
                                        loading="lazy"
                                    >

                                </a>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </section>

                <section class="detalhes-encomenda-secao">

                    <span class="eyebrow">03 · ACOMPANHAMENTO</span>

                    <h2>Atualizações da equipe</h2>

                    <div class="detalhes-encomenda-historico">

                        <article class="detalhes-encomenda-evento">

                            <span class="detalhes-evento-ponto"></span>

                            <div>

                                <span class="detalhes-evento-data">
                                    <?= $dataCriacao
                                        ? date('d/m/Y H:i', $dataCriacao)
                                        : '' ?>
                                </span>

                                <h3>Solicitação recebida</h3>

                                <p>
                                    Sua solicitação foi registrada
                                    no sistema da TELINE.
                                </p>

                            </div>

                        </article>

                        <?php foreach ($historico as $evento): ?>

                            <article class="detalhes-encomenda-evento">

                                <span class="detalhes-evento-ponto"></span>

                                <div>

                                    <span class="detalhes-evento-data">
                                        <?= date(
                                            'd/m/Y H:i',
                                            strtotime($evento['criado_em'])
                                        ) ?>
                                    </span>

                                    <h3>
                                        <?= detalhesEncomendaEscapar(
                                            detalhesEncomendaStatus(
                                                $evento['status_novo']
                                            )
                                        ) ?>
                                    </h3>

                                    <?php if (!empty($evento['observacao'])): ?>

                                        <p>
                                            <?= nl2br(
                                                detalhesEncomendaEscapar(
                                                    $evento['observacao']
                                                )
                                            ) ?>
                                        </p>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                    <p class="detalhes-encomenda-atualizacao">
                        Última atualização registrada:
                        <?= $dataAtualizacao
                            ? date('d/m/Y H:i', $dataAtualizacao)
                            : 'Não informada' ?>
                    </p>

                </section>

            </div>

            <aside class="detalhes-encomenda-lateral">

                <span class="eyebrow">RESUMO</span>

                <h2>Sua solicitação</h2>

                <div class="detalhes-lateral-item">

                    <span>Situação atual</span>

                    <strong>
                        <?= detalhesEncomendaEscapar(
                            detalhesEncomendaStatus($encomenda['status'])
                        ) ?>
                    </strong>

                </div>

                <div class="detalhes-lateral-item">

                    <span>Valor do orçamento</span>

                    <strong>

                        <?php if ($encomenda['valor_orcamento'] !== null): ?>

                            R$ <?= number_format(
                                (float) $encomenda['valor_orcamento'],
                                2,
                                ',',
                                '.'
                            ) ?>

                        <?php else: ?>

                            Ainda não definido

                        <?php endif; ?>

                    </strong>

                </div>

                <div class="detalhes-lateral-item">

                    <span>Contato</span>

                    <strong>
                        <?= detalhesEncomendaEscapar(
                            $encomenda['email_cliente']
                        ) ?>
                    </strong>

                </div>

                <div class="detalhes-lateral-item">

                    <span>Telefone</span>

                    <strong>
                        <?= detalhesEncomendaEscapar(
                            $encomenda['telefone_cliente']
                        ) ?>
                    </strong>

                </div>

                <div class="detalhes-encomenda-aviso">

                    <span>✳</span>

                    <p>
                        Sua solicitação ainda não representa uma compra
                        confirmada. A equipe da TELINE entrará em contato
                        para conversar sobre valores, materiais e produção.
                    </p>

                </div>

                <a href="contato.php" class="detalhes-encomenda-contato">
                    Falar com a TELINE <span>→</span>
                </a>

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

</script>

</body>
</html>

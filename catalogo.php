<?php

require_once __DIR__ . '/config/conexao.php';

function catalogoEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function catalogoImagemExiste(?string $caminho): bool
{
    if (empty($caminho)) {
        return false;
    }

    if (preg_match('~^https?://~i', $caminho)) {
        return true;
    }

    return is_file(__DIR__ . '/' . ltrim($caminho, '/'));
}

$configuracaoCategorias = [
    'bolsas' => [
        'numero' => '01',
        'tipo' => 'ACESSÓRIOS',
        'imagem' => 'assets/imagens/imagem2.jpg',
        'resumo' => 'Modelos para acompanhar a rotina, feitos com combinações de tecidos reaproveitados.',
        'observacao' => 'PARA A ROTINA'
    ],
    'almofadas' => [
        'numero' => '02',
        'tipo' => 'CASA E DECORAÇÃO',
        'imagem' => 'assets/imagens/imagem3.jpg',
        'resumo' => 'Peças que acrescentam conforto, textura e personalidade aos espaços.',
        'observacao' => 'PARA A CASA'
    ],
    'necessaires' => [
        'numero' => '03',
        'tipo' => 'ORGANIZAÇÃO',
        'imagem' => 'assets/imagens/imagem4.jpg',
        'resumo' => 'Praticidade para guardar pequenos itens e levar com você no dia a dia.',
        'observacao' => 'PARA ORGANIZAR'
    ],
    'lacos' => [
        'numero' => '04',
        'tipo' => 'ACESSÓRIOS',
        'imagem' => 'assets/imagens/imagem5.jpg',
        'resumo' => 'Pequenos detalhes que aproveitam os tecidos de um jeito delicado e criativo.',
        'observacao' => 'PARA COMPLETAR'
    ]
];

$categorias = [];
$produtos = array_fill_keys(array_keys($configuracaoCategorias), []);
$erroCatalogo = false;

try {
    $sql = "
        SELECT
            c.id AS categoria_id,
            c.nome AS categoria_nome,
            c.slug AS categoria_slug,
            c.descricao AS categoria_descricao,

            p.id AS produto_id,
            p.nome AS produto_nome,
            p.descricao AS produto_descricao,
            p.preco AS produto_preco,

            (
                SELECT ip.caminho
                FROM imagens_produtos ip
                WHERE ip.produto_id = p.id
                ORDER BY
                    ip.principal DESC,
                    ip.ordem ASC,
                    ip.id ASC
                LIMIT 1
            ) AS imagem

        FROM categorias c

        LEFT JOIN produtos p
            ON p.categoria_id = c.id
            AND p.ativo = 1

        WHERE c.ativo = 1
          AND c.slug IN ('bolsas', 'almofadas', 'necessaires', 'lacos')

        ORDER BY
            FIELD(c.slug, 'bolsas', 'almofadas', 'necessaires', 'lacos'),
            p.id ASC
    ";

    $consulta = $conexao->prepare($sql);
    $consulta->execute();
    $resultados = $consulta->fetchAll();

    foreach ($resultados as $linha) {
        $slug = (string) $linha['categoria_slug'];

        if (!isset($configuracaoCategorias[$slug])) {
            continue;
        }

        $categorias[$slug] = [
            'id' => $linha['categoria_id'],
            'nome' => $linha['categoria_nome'],
            'descricao' => $linha['categoria_descricao']
        ];

        if ($linha['produto_id'] !== null) {
            $produtos[$slug][] = [
                'id' => $linha['produto_id'],
                'nome' => $linha['produto_nome'],
                'descricao' => $linha['produto_descricao'],
                'preco' => 'R$ ' . number_format(
                    (float) $linha['produto_preco'],
                    2,
                    ',',
                    '.'
                ),
                'imagem' => $linha['imagem']
            ];
        }
    }
} catch (PDOException $erro) {
    error_log($erro->getMessage());
    $erroCatalogo = true;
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

    <meta name="description" content="Explore o catálogo da TELINE: bolsas, almofadas, nécessaires e laços feitos por encomenda com tecidos reaproveitados.">

    <title>TELINE | Catálogo</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/catalogo.css">
</head>

<body class="pagina-catalogo">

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

        <!-- APRESENTAÇÃO DO CATÁLOGO -->
        <section class="catalog-hero">
            <div class="catalog-hero-copy">
                <span class="eyebrow">COLEÇÃO TELINE · MODELOS AUTORAIS</span>
                <h1>Escolha uma peça.<br><em>Imagine as possibilidades.</em></h1>
                <p>
                    Explore nossos modelos e descubra como tecidos reaproveitados
                    podem ganhar novas formas, cores e funções.
                </p>

                <a href="#categorias" class="button button-dark">
                    Explorar categorias <span aria-hidden="true">↓</span>
                </a>

                <div class="catalog-hero-note">
                    <span class="catalog-hero-line"></span>
                    <span>As peças são produzidas por encomenda, conforme os tecidos disponíveis.</span>
                </div>
            </div>

            <div class="catalog-hero-visual">
                <?php if (catalogoImagemExiste('assets/imagens/imagem1.jpg')): ?>
                    <img src="assets/imagens/imagem1.jpg" alt="Peças e tecidos reaproveitados da TELINE">
                <?php else: ?>
                    <div class="catalog-hero-placeholder" aria-label="Imagem da coleção TELINE">
                        <span>TELINE</span>
                        <small>TECIDO · CRIATIVIDADE · NOVOS CAMINHOS</small>
                    </div>
                <?php endif; ?>
                <div class="catalog-hero-stamp">
                    <span>FEITO</span>
                    <span>POR</span>
                    <span>ENCOMENDA</span>
                </div>
                <span class="catalog-hero-caption">UMA NOVA HISTÓRIA PARA CADA TECIDO.</span>
            </div>
        </section>

        <!-- CATEGORIAS -->
        <section class="catalog-categories" id="categorias">
            <div class="catalog-section-heading">
                <div>
                    <span class="eyebrow">ENCONTRE SEU PRÓXIMO FAVORITO</span>
                    <h2>Feito para o dia a dia.<br><em>Pensado para durar.</em></h2>
                </div>
                <p>
                    Escolha uma categoria para conhecer os modelos disponíveis.
                    Cada peça pode ganhar uma combinação diferente de tecido.
                </p>
            </div>

            <?php if ($erroCatalogo): ?>
                <div class="catalog-message catalog-message-error" role="alert">
                    Não foi possível carregar os produtos neste momento. Tente novamente mais tarde.
                </div>
            <?php elseif (empty($categorias)): ?>
                <div class="catalog-message" role="status">
                    Nenhuma categoria está disponível no momento.
                </div>
            <?php else: ?>
                <div class="catalog-category-grid">
                    <?php foreach ($configuracaoCategorias as $slug => $config): ?>
                        <?php if (!isset($categorias[$slug])) { continue; } ?>

                        <?php
                            $nomeCategoria = $categorias[$slug]['nome'];
                            $quantidadeProdutos = count($produtos[$slug]);
                            $imagemCategoria = null;

                            if (!empty($produtos[$slug][0]['imagem']) && catalogoImagemExiste($produtos[$slug][0]['imagem'])) {
                                $imagemCategoria = $produtos[$slug][0]['imagem'];
                            } elseif (catalogoImagemExiste($config['imagem'])) {
                                $imagemCategoria = $config['imagem'];
                            }

                            $descricaoCategoria = !empty($categorias[$slug]['descricao'])
                                ? $categorias[$slug]['descricao']
                                : $config['resumo'];
                        ?>

                        <article class="catalog-category-card">
                            <button class="catalog-category-image" type="button" data-open-modal="<?= catalogoEscapar($slug) ?>" aria-label="Ver modelos de <?= catalogoEscapar($nomeCategoria) ?>">
                                <?php if ($imagemCategoria !== null): ?>
                                    <img src="<?= catalogoEscapar($imagemCategoria) ?>" alt="Modelos da categoria <?= catalogoEscapar($nomeCategoria) ?>" loading="lazy">
                                <?php else: ?>
                                    <span class="catalog-image-placeholder">
                                        <span>TELINE</span>
                                        <small><?= catalogoEscapar($config['tipo']) ?></small>
                                    </span>
                                <?php endif; ?>
                                <span class="catalog-card-number"><?= catalogoEscapar($config['numero']) ?></span>
                                <span class="catalog-image-action" aria-hidden="true">↗</span>
                            </button>

                            <div class="catalog-category-info">
                                <span class="catalog-category-type"><?= catalogoEscapar($config['tipo']) ?></span>
                                <div class="catalog-category-title-row">
                                    <h3><?= catalogoEscapar($nomeCategoria) ?></h3>
                                    <span class="catalog-product-count">
                                        <?= $quantidadeProdutos ?> <?= $quantidadeProdutos === 1 ? 'modelo' : 'modelos' ?>
                                    </span>
                                </div>
                                <p><?= catalogoEscapar($descricaoCategoria) ?></p>
                                <button class="catalog-category-link" type="button" data-open-modal="<?= catalogoEscapar($slug) ?>" aria-haspopup="dialog" aria-controls="modal-<?= catalogoEscapar($slug) ?>">
                                    Conhecer modelos <span aria-hidden="true">→</span>
                                </button>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- INFORMAÇÃO SOBRE A PRODUÇÃO -->
        <section class="catalog-order-note">
            <div class="catalog-order-number">01 / 03</div>
            <div class="catalog-order-copy">
                <span class="eyebrow">UM DETALHE IMPORTANTE</span>
                <h2>Seu modelo.<br><em>Uma combinação só sua.</em></h2>
                <p>
                    A TELINE trabalha com produção por encomenda. A disponibilidade
                    dos tecidos pode variar, por isso as opções são confirmadas
                    durante o atendimento de cada pedido.
                </p>
            </div>
            <a href="sobre.php" class="text-link">Entenda nossa proposta <span aria-hidden="true">↗</span></a>
        </section>

        <!-- CHAMADA FINAL -->
        <section class="catalog-cta">
            <span class="eyebrow">VAMOS CRIAR ALGO NOVO?</span>
            <h2>Uma peça pode ser<br><em>o começo de outra história.</em></h2>
            <p>Fale com a TELINE para conhecer as possibilidades de encomenda.</p>
            <a href="encomenda.php" class="button button-light">Fale conosco <span aria-hidden="true">↗</span></a>
        </section>

    </main>

    <!-- MODAIS COM OS MODELOS CADASTRADOS NO BANCO -->
    <?php foreach ($configuracaoCategorias as $slug => $config): ?>
        <?php if (!isset($categorias[$slug])) { continue; } ?>

        <div class="catalog-modal" id="modal-<?= catalogoEscapar($slug) ?>" aria-hidden="true">
            <div class="catalog-modal-panel" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-<?= catalogoEscapar($slug) ?>" tabindex="-1">
                <button class="catalog-modal-close" type="button" data-close-modal aria-label="Fechar janela">×</button>

                <div class="catalog-modal-heading">
                    <span class="eyebrow"><?= catalogoEscapar($config['tipo']) ?></span>
                    <h2 id="titulo-modal-<?= catalogoEscapar($slug) ?>"><?= catalogoEscapar($categorias[$slug]['nome']) ?></h2>
                    <p>Modelos cadastrados no catálogo. Consulte a disponibilidade de tecidos no momento da encomenda.</p>
                </div>

                <?php if (!empty($produtos[$slug])): ?>
                    <div class="catalog-modal-products">
                        <?php foreach ($produtos[$slug] as $produto): ?>
                            <article class="catalog-product-card">
                                <div class="catalog-product-photo">
                                    <?php if (!empty($produto['imagem']) && catalogoImagemExiste($produto['imagem'])): ?>
                                        <img src="<?= catalogoEscapar($produto['imagem']) ?>" alt="<?= catalogoEscapar($produto['nome']) ?>" loading="lazy">
                                    <?php else: ?>
                                        <div class="catalog-product-placeholder">
                                            <span>TELINE</span>
                                            <small>IMAGEM EM BREVE</small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="catalog-product-details">
                                    <div class="catalog-product-title-row">
                                        <h3><?= catalogoEscapar($produto['nome']) ?></h3>
                                        <strong><?= catalogoEscapar($produto['preco']) ?></strong>
                                    </div>
                                    <p>
                                        <?= !empty($produto['descricao'])
                                            ? catalogoEscapar($produto['descricao'])
                                            : 'Modelo produzido por encomenda com tecidos reaproveitados.' ?>
                                    </p>

                                    <a href="produto.php?id=<?= (int) $produto['id'] ?>" class="catalog-product-view"> Ver produto <span aria-hidden="true">→</span>
</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="catalog-message" role="status">
                        Ainda não há modelos cadastrados nesta categoria.
                    </div>
                <?php endif; ?>

                <div class="catalog-modal-footer">
                    <span>PEÇAS PRODUZIDAS POR ENCOMENDA</span>
                    <a href="contato.php" class="text-link">Conversar sobre uma encomenda <span aria-hidden="true">↗</span></a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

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

        let modalAnterior = null;

        function abrirModal(slug, botaoOrigem) {
            const modal = document.getElementById('modal-' + slug);

            if (!modal) {
                return;
            }

            modalAnterior = botaoOrigem || document.activeElement;
            modal.classList.add('aberto');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('modal-aberto');

            const painel = modal.querySelector('.catalog-modal-panel');
            const botaoFechar = modal.querySelector('[data-close-modal]');

            if (botaoFechar) {
                botaoFechar.focus();
            } else if (painel) {
                painel.focus();
            }
        }

        function fecharModal(modal) {
            if (!modal) {
                return;
            }

            modal.classList.remove('aberto');
            modal.setAttribute('aria-hidden', 'true');

            if (!document.querySelector('.catalog-modal.aberto')) {
                document.body.classList.remove('modal-aberto');
            }

            if (modalAnterior && typeof modalAnterior.focus === 'function') {
                modalAnterior.focus();
            }
        }

        document.querySelectorAll('[data-open-modal]').forEach(botao => {
            botao.addEventListener('click', () => {
                abrirModal(botao.dataset.openModal, botao);
            });
        });

        document.querySelectorAll('.catalog-modal').forEach(modal => {
            const botaoFechar = modal.querySelector('[data-close-modal]');

            botaoFechar.addEventListener('click', () => fecharModal(modal));

            modal.addEventListener('click', evento => {
                if (evento.target === modal) {
                    fecharModal(modal);
                }
            });
        });

        document.addEventListener('keydown', evento => {
            if (evento.key === 'Escape') {
                const modalAberto = document.querySelector('.catalog-modal.aberto');
                if (modalAberto) {
                    fecharModal(modalAberto);
                }
            }
        });
    </script>

</body>
</html>

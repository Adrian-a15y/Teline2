<?php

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

    <meta name="description"
        content="TELINE — peças criadas a partir do reaproveitamento de tecidos. Escolha seu modelo e personalize com os tecidos disponíveis.">

    <title>TELINE | Tecidos com uma nova história</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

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

        <!-- APRESENTAÇÃO -->
        <section class="hero">
            <div class="hero-conteudo">
                <span class="eyebrow">REAPROVEITAR · CRIAR · TRANSFORMAR</span>

                <h1>Um novo começo<br>para cada <em>tecido.</em></h1>

                <p>
                    Retalhos que ganham novas formas. Criamos bolsas, almofadas,
                    nécessaires e acessórios a partir de tecidos reaproveitados.
                </p>

                <div class="hero-acoes">
                    <a href="catalogo.php" class="button button-dark">Explorar catálogo <span aria-hidden="true">↗</span></a>
                    <a href="sobre.php" class="text-link">Conheça a TELINE</a>
                </div>

                <div class="hero-nota">
                    <span class="hero-nota-linha"></span>
                    <span>Peças feitas por encomenda, com escolhas que têm a sua cara.</span>
                </div>
            </div>

            <div class="hero-visual">
                <div class="hero-foto">
                    <img src="assets/imagens/imagem1.jpg" alt="Criações da TELINE feitas com tecidos reaproveitados">
                </div>
                <div class="hero-selo">
                    <span>TECIDO</span>
                    <span>REINVENTADO</span>
                </div>
                <span class="hero-legenda">NOVAS POSSIBILIDADES, A PARTIR DO QUE JÁ EXISTE.</span>
            </div>
        </section>

        <!-- MANIFESTO -->
        <section class="manifesto">
            <div class="section-index">
                <span>01</span>
                <span>O NOSSO OLHAR</span>
            </div>

            <div class="manifesto-conteudo">
                <h2>Nem todo fim é descarte.<br>Às vezes, é um <em>começo.</em></h2>
                <div class="manifesto-texto">
                    <p>
                        A TELINE nasceu da vontade de enxergar possibilidades em tecidos
                        que poderiam ser deixados de lado. Com criatividade e cuidado,
                        transformamos retalhos de cortinas em peças úteis para o dia a dia.
                    </p>
                    <a href="sobre.php" class="text-link">A história por trás da marca <span aria-hidden="true">→</span></a>
                </div>
            </div>
        </section>

        <!-- CATEGORIAS -->
        <section class="categorias" id="categorias">
            <div class="section-heading">
                <div>
                    <span class="eyebrow">FEITAS PARA FAZER PARTE DO DIA A DIA</span>
                    <h2>O que podemos <em>criar.</em></h2>
                </div>
                <a href="catalogo.php" class="text-link">Ver todos os modelos <span aria-hidden="true">↗</span></a>
            </div>

            <div class="categorias-grid">
                <a href="catalogo.php" class="categoria-card">
                    <div class="categoria-foto">
                        <img src="assets/imagens/imagem2.jpg" alt="Bolsa feita com tecido reaproveitado" loading="lazy">
                        <span class="categoria-numero">01</span>
                    </div>
                    <div class="categoria-info">
                        <div>
                            <span>PARA A ROTINA</span>
                            <h3>Bolsas</h3>
                        </div>
                        <span class="categoria-seta" aria-hidden="true">↗</span>
                    </div>
                </a>

                <a href="catalogo.php" class="categoria-card">
                    <div class="categoria-foto">
                        <img src="assets/imagens/imagem3.jpg" alt="Almofada produzida pela TELINE" loading="lazy">
                        <span class="categoria-numero">02</span>
                    </div>
                    <div class="categoria-info">
                        <div>
                            <span>PARA A CASA</span>
                            <h3>Almofadas</h3>
                        </div>
                        <span class="categoria-seta" aria-hidden="true">↗</span>
                    </div>
                </a>

                <a href="catalogo.php" class="categoria-card">
                    <div class="categoria-foto">
                        <img src="assets/imagens/imagem4.jpg" alt="Nécessaire feita com tecido reaproveitado" loading="lazy">
                        <span class="categoria-numero">03</span>
                    </div>
                    <div class="categoria-info">
                        <div>
                            <span>PARA ORGANIZAR</span>
                            <h3>Nécessaires</h3>
                        </div>
                        <span class="categoria-seta" aria-hidden="true">↗</span>
                    </div>
                </a>

                <a href="catalogo.php" class="categoria-card categoria-card-texto">
                    <div class="categoria-foto categoria-foto-lacos">
                        <span class="lacos-marca">TELINE</span>
                        <span class="categoria-numero">04</span>
                        <span class="lacos-nota">PEQUENOS DETALHES,<br>FEITOS COM INTENÇÃO.</span>
                    </div>
                    <div class="categoria-info">
                        <div>
                            <span>PARA COMPLETAR</span>
                            <h3>Laços</h3>
                        </div>
                        <span class="categoria-seta" aria-hidden="true">↗</span>
                    </div>
                </a>
            </div>
        </section>

        <!-- ENCOMENDA -->
        <section class="encomenda">
            <div class="encomenda-intro">
                <span class="eyebrow">DO SEU JEITO</span>
                <h2>Você escolhe.<br><em>A TELINE cria.</em></h2>
                <p>
                    Nossas peças são produzidas por encomenda. Assim, você escolhe
                    um modelo e confere os tecidos disponíveis para criar uma combinação sua.
                </p>
                <a href="catalogo.php" class="button button-outline">Escolher uma peça <span aria-hidden="true">↗</span></a>
            </div>

            <div class="encomenda-etapas">
                <article class="etapa">
                    <span class="etapa-numero">01</span>
                    <div>
                        <h3>Escolha o modelo</h3>
                        <p>Encontre no catálogo a peça que combina com o que você procura.</p>
                    </div>
                    <span class="etapa-sinal" aria-hidden="true">＋</span>
                </article>
                <article class="etapa">
                    <span class="etapa-numero">02</span>
                    <div>
                        <h3>Selecione o tecido</h3>
                        <p>Veja as opções disponíveis para aquele modelo e escolha sua favorita.</p>
                    </div>
                    <span class="etapa-sinal" aria-hidden="true">＋</span>
                </article>
                <article class="etapa">
                    <span class="etapa-numero">03</span>
                    <div>
                        <h3>Faça sua encomenda</h3>
                        <p>Confira os detalhes e envie seu pedido para produção.</p>
                    </div>
                    <span class="etapa-sinal" aria-hidden="true">↗</span>
                </article>
            </div>
        </section>

        <!-- CHAMADA FINAL -->
        <section class="cta">
            <span class="eyebrow">UMA NOVA HISTÓRIA COMEÇA AQUI</span>
            <h2>O tecido muda.<br><em>A possibilidade continua.</em></h2>
            <p>Descubra os modelos e encontre uma combinação que tenha a sua cara.</p>
            <a href="catalogo.php" class="button button-light">Conheça o catálogo <span aria-hidden="true">↗</span></a>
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

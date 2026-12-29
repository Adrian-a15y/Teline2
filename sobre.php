<?php
function sobreImagemDisponivel(string $caminho): bool
{
    $caminhoLocal = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $caminho);
    return is_file(__DIR__ . DIRECTORY_SEPARATOR . $caminhoLocal);
}

$imagemApresentacao = 'assets/imagens/imagem1.jpg';
$imagemHistoria = 'assets/imagens/imagem2.jpg';
$imagemEquipe = 'assets/imagens/foto_integrantes.jpg';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$quantidadeCarrinho = 0;

foreach ($_SESSION['carrinho'] ?? [] as $item) {
    $quantidadeCarrinho += (int) ($item['quantidade'] ?? 0);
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

    <meta name="description" content="Conheça a história da TELINE, um projeto que transforma retalhos de cortinas em novas possibilidades por meio da criatividade e do reaproveitamento.">

    <title>TELINE | Nossa história</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/sobre.css">
</head>

<body class="pagina-sobre">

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
        <section class="about-hero">
            <div class="about-hero-copy">
                <span class="eyebrow">SOBRE A TELINE · NOSSA HISTÓRIA</span>
                <h1>O valor de um tecido não termina na sua <em>primeira história.</em></h1>
                <p>
                    A TELINE é um projeto de marca que parte de uma ideia simples:
                    transformar retalhos de cortinas que seriam descartados em
                    produtos úteis, criativos e cheios de possibilidades.
                </p>
                <a href="#nossa-ideia" class="button button-dark">
                    Conheça nossa ideia <span aria-hidden="true">↓</span>
                </a>
                <div class="about-hero-note">
                    <span></span>
                    <small>REAPROVEITAR MATERIAIS. CRIAR NOVOS CAMINHOS.</small>
                </div>
            </div>

            <div class="about-hero-visual">
                <?php if (sobreImagemDisponivel($imagemApresentacao)): ?>
                    <img src="<?= htmlspecialchars($imagemApresentacao, ENT_QUOTES, 'UTF-8') ?>" alt="Criações da TELINE feitas com tecidos reaproveitados">
                <?php else: ?>
                    <div class="about-image-placeholder">
                        <span>TELINE</span>
                        <small>TECIDO · CRIATIVIDADE · REAPROVEITAMENTO</small>
                    </div>
                <?php endif; ?>
                <div class="about-hero-stamp">
                    <span>UMA NOVA</span>
                    <span>VIDA PARA</span>
                    <span>CADA TECIDO</span>
                </div>
                <span class="about-hero-caption">FEITO COM PROPÓSITO</span>
            </div>
        </section>

        <!-- NOSSA IDEIA -->
        <section class="about-story" id="nossa-ideia">
            <div class="about-story-visual">
                <?php if (sobreImagemDisponivel($imagemHistoria)): ?>
                    <img src="<?= htmlspecialchars($imagemHistoria, ENT_QUOTES, 'UTF-8') ?>" alt="Produto confeccionado com tecido reaproveitado" loading="lazy">
                <?php else: ?>
                    <div class="about-story-placeholder">
                        <span>RECRIAR</span>
                        <small>UM NOVO OLHAR SOBRE OS TECIDOS</small>
                    </div>
                <?php endif; ?>
                <span class="about-image-index">01 / A IDEIA</span>
            </div>

            <div class="about-story-copy">
                <span class="eyebrow">DE ONDE TUDO COMEÇA</span>
                <h2>Uma ideia que começa ao enxergar <em>além do descarte.</em></h2>
                <p>
                    A proposta da TELINE surgiu ao perceber que retalhos de cortinas
                    ainda podem ter muito a oferecer. Em vez de tratar esses materiais
                    como sobras sem utilidade, decidimos olhar para suas cores,
                    texturas e possibilidades.
                </p>
                <p>
                    A partir deles, pensamos em peças para diferentes momentos do dia
                    a dia, como bolsas, almofadas, nécessaires e laços. Cada modelo
                    mostra uma maneira de aproveitar melhor o que já existe.
                </p>
                <a href="catalogo.php" class="text-link">Conheça os modelos <span aria-hidden="true">↗</span></a>
            </div>
        </section>

        <!-- MANIFESTO -->
        <section class="about-manifesto">
            <div class="about-manifesto-index">
                <span>02</span>
                <span>O NOSSO OLHAR</span>
            </div>
            <div class="about-manifesto-content">
                <h2>Não é só sobre criar algo novo. É sobre descobrir o que ainda pode <em>existir.</em></h2>
                <p>
                    Acreditamos que criatividade também é reconhecer valor no que já temos.
                    Por isso, o reaproveitamento está no centro da proposta da TELINE.
                </p>
            </div>
        </section>

        <!-- EQUIPE -->
        <section class="about-team">
            <div class="about-team-heading">
                <div>
                    <span class="eyebrow">POR TRÁS DO PROJETO</span>
                    <h2>Uma ideia construída <em>em equipe.</em></h2>
                </div>
                <p>
                    A TELINE foi desenvolvida por alunos do 2º ano do Curso Integrado
                    em Informática do Instituto Federal da Bahia — Campus Brumado.
                    O projeto reúne identidade de marca, tecnologia e sustentabilidade.
                </p>
            </div>

            <div class="about-team-layout">
                <div class="about-team-photo">
                    <?php if (sobreImagemDisponivel($imagemEquipe)): ?>
                        <img src="<?= htmlspecialchars($imagemEquipe, ENT_QUOTES, 'UTF-8') ?>" alt="Equipe responsável pelo projeto TELINE" loading="lazy">
                    <?php else: ?>
                        <div class="about-team-placeholder">
                            <span class="about-team-wordmark">TELINE</span>
                            <span class="about-team-placeholder-line"></span>
                            <strong>CRIATIVIDADE EM CONJUNTO</strong>
                            <small>IFBA · CAMPUS BRUMADO · 2026</small>
                            <p>Este espaço fica reservado para a foto da equipe.</p>
                        </div>
                    <?php endif; ?>
                    <span class="about-team-photo-caption">A EQUIPE POR TRÁS DA IDEIA</span>
                </div>

                <div class="about-team-details">
                    <div class="about-team-details-top">
                        <span class="eyebrow">QUEM FAZ PARTE</span>
                        <p>Cinco pessoas, diferentes ideias e um projeto em comum.</p>
                    </div>

                    <div class="about-member-list">
                        <div class="about-member"><span>01</span><p>Adrian</p></div>
                        <div class="about-member"><span>02</span><p>Ícaro</p></div>
                        <div class="about-member"><span>03</span><p>Ketlem</p></div>
                        <div class="about-member"><span>04</span><p>Marcos</p></div>
                        <div class="about-member"><span>05</span><p>Thavinny</p></div>
                    </div>

                    <div class="about-project-info">
                        <div>
                            <span>CURSO</span>
                            <p>Integrado em Informática · 2º ano</p>
                        </div>
                        <div>
                            <span>INSTITUIÇÃO</span>
                            <p>IFBA · Campus Brumado</p>
                        </div>
                        <div>
                            <span>ANO DO PROJETO</span>
                            <p>2026</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- PRINCÍPIOS -->
        <section class="about-principles">
            <div class="about-principles-heading">
                <span class="eyebrow">O QUE NOS ORIENTA</span>
                <h2>Propósito em cada <em>escolha.</em></h2>
                <p>Os princípios que dão direção à proposta da TELINE.</p>
            </div>

            <div class="about-principles-grid">
                <article class="about-principle">
                    <span class="about-principle-number">01 / MISSÃO</span>
                    <h3>Dar novos usos aos tecidos.</h3>
                    <p>
                        Transformar retalhos de cortinas em produtos úteis,
                        criativos e bem-acabados, valorizando o reaproveitamento
                        e o cuidado em cada peça.
                    </p>
                </article>

                <article class="about-principle">
                    <span class="about-principle-number">02 / VISÃO</span>
                    <h3>Ampliar as possibilidades.</h3>
                    <p>
                        Ser reconhecida pela criatividade, pela qualidade e pelo
                        compromisso com o reaproveitamento de materiais.
                    </p>
                </article>

                <article class="about-principle about-principle-values">
                    <span class="about-principle-number">03 / VALORES</span>
                    <h3>O que guia nossas decisões.</h3>
                    <ul>
                        <li>Sustentabilidade</li>
                        <li>Criatividade</li>
                        <li>Qualidade</li>
                        <li>Responsabilidade</li>
                        <li>Inovação</li>
                    </ul>
                </article>
            </div>
        </section>

        <!-- CHAMADA FINAL -->
        <section class="about-cta">
            <span class="eyebrow">DESCUBRA AS POSSIBILIDADES</span>
            <h2>Todo tecido pode ganhar uma nova <em>história.</em></h2>
            <p>Conheça os modelos da TELINE e imagine novas combinações de tecidos.</p>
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

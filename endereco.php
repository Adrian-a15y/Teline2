
<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function enderecoEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

/*
 * Verifica se o cliente está conectado.
 */
$clienteId = !empty($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

if ($clienteId <= 0) {
    header('Location: login.php?destino=dados_pessoais.php');
    exit;
}

/*
 * Verifica se os dados pessoais foram preenchidos.
 */
if (
    empty($_SESSION['checkout']) ||
    (int) ($_SESSION['checkout']['cliente_id'] ?? 0) !== $clienteId
) {
    header('Location: dados_pessoais.php');
    exit;
}

$erro = '';

try {

    $consultaCliente = $conexao->prepare("
        SELECT id
        FROM clientes
        WHERE id = :id
          AND ativo = 1
        LIMIT 1
    ");

    $consultaCliente->execute([
        ':id' => $clienteId
    ]);

    if (!$consultaCliente->fetch()) {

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

    /*
     * Localiza o carrinho.
     */
    $consultaCarrinho = $conexao->prepare("
        SELECT id
        FROM carrinhos
        WHERE cliente_id = :cliente_id
        LIMIT 1
    ");

    $consultaCarrinho->execute([
        ':cliente_id' => $clienteId
    ]);

    $carrinhoId = (int) $consultaCarrinho->fetchColumn();

    if ($carrinhoId <= 0) {
        header('Location: carrinho.php');
        exit;
    }

    /*
     * Busca os produtos do carrinho.
     */
    $consultaItens = $conexao->prepare("
        SELECT
            p.id AS produto_id,
            p.nome,
            p.preco,
            t.id AS tecido_id,
            t.nome AS tecido_nome,
            ic.tamanho,
            ic.quantidade

        FROM itens_carrinho ic

        INNER JOIN produtos p
            ON p.id = ic.produto_id

        INNER JOIN tecidos t
            ON t.id = ic.tecido_id

        INNER JOIN produto_tecidos pt
            ON pt.produto_id = ic.produto_id
           AND pt.tecido_id = ic.tecido_id

        WHERE ic.carrinho_id = :carrinho_id
          AND p.ativo = 1
          AND t.disponivel = 1
    ");

    $consultaItens->execute([
        ':carrinho_id' => $carrinhoId
    ]);

    $itens = $consultaItens->fetchAll();

    if (empty($itens)) {
        header('Location: carrinho.php');
        exit;
    }

} catch (PDOException $erroBanco) {

    error_log($erroBanco->getMessage());

    http_response_code(500);
    die('Não foi possível carregar as informações da entrega.');
}

/*
 * Token de segurança.
 */
if (empty($_SESSION['token_endereco'])) {
    $_SESSION['token_endereco'] = bin2hex(random_bytes(32));
}

/*
 * Recupera os dados preenchidos anteriormente.
 */
$checkout = $_SESSION['checkout'];

$tipoEntrega = $checkout['tipo_entrega'] ?? 'entrega';

if (!in_array($tipoEntrega, ['entrega', 'retirada'], true)) {
    $tipoEntrega = 'entrega';
}

$cep = $checkout['cep'] ?? '';
$endereco = $checkout['endereco'] ?? '';
$numero = $checkout['numero'] ?? '';
$complemento = $checkout['complemento'] ?? '';
$bairro = $checkout['bairro'] ?? '';
$cidade = $checkout['cidade'] ?? '';
$estado = $checkout['estado'] ?? '';

/*
 * Processamento do formulário.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token_endereco'] ?? '';
    $tipoRecebido = $_POST['tipo_entrega'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['token_endereco'], $token)
    ) {

        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';

    } elseif (!is_string($tipoRecebido)) {

        $erro = 'Escolha uma forma de recebimento válida.';

    } elseif (!in_array($tipoRecebido, ['entrega', 'retirada'], true)) {

        $erro = 'Escolha uma forma de recebimento válida.';

    } else {

        $tipoEntrega = $tipoRecebido;

        if ($tipoEntrega === 'entrega') {

            $campos = [
                'cep' => $_POST['cep'] ?? '',
                'endereco' => $_POST['endereco'] ?? '',
                'numero' => $_POST['numero'] ?? '',
                'complemento' => $_POST['complemento'] ?? '',
                'bairro' => $_POST['bairro'] ?? '',
                'cidade' => $_POST['cidade'] ?? '',
                'estado' => $_POST['estado'] ?? ''
            ];

            foreach ($campos as $valor) {

                if (!is_string($valor)) {
                    $erro = 'Preencha os campos corretamente.';
                    break;
                }
            }

            if (empty($erro)) {

                $cep = trim($campos['cep']);
                $endereco = trim($campos['endereco']);
                $numero = trim($campos['numero']);
                $complemento = trim($campos['complemento']);
                $bairro = trim($campos['bairro']);
                $cidade = trim($campos['cidade']);
                $estado = strtoupper(trim($campos['estado']));

                $cepNumerico = preg_replace('/\D/', '', $cep);

                if (strlen($cepNumerico) !== 8) {

                    $erro = 'Informe um CEP válido.';

                } elseif ($endereco === '' || strlen($endereco) > 150) {

                    $erro = 'Informe um endereço válido.';

                } elseif ($numero === '' || strlen($numero) > 20) {

                    $erro = 'Informe o número do endereço.';

                } elseif (strlen($complemento) > 100) {

                    $erro = 'O complemento deve ter até 100 caracteres.';

                } elseif ($bairro === '' || strlen($bairro) > 100) {

                    $erro = 'Informe um bairro válido.';

                } elseif ($cidade === '' || strlen($cidade) > 100) {

                    $erro = 'Informe uma cidade válida.';

                } elseif (!preg_match('/^[A-Z]{2}$/', $estado)) {

                    $erro = 'Informe uma sigla de estado válida.';

                }
            }

        } else {

            $cep = '';
            $endereco = '';
            $numero = '';
            $complemento = '';
            $bairro = '';
            $cidade = '';
            $estado = '';
        }

        if (empty($erro)) {

            $_SESSION['checkout']['tipo_entrega'] = $tipoEntrega;

            $_SESSION['checkout']['cep'] = $cep ?: null;
            $_SESSION['checkout']['endereco'] = $endereco ?: null;
            $_SESSION['checkout']['numero'] = $numero ?: null;
            $_SESSION['checkout']['complemento'] = $complemento ?: null;
            $_SESSION['checkout']['bairro'] = $bairro ?: null;
            $_SESSION['checkout']['cidade'] = $cidade ?: null;
            $_SESSION['checkout']['estado'] = $estado ?: null;

            $_SESSION['checkout']['valor_frete'] =
                $tipoEntrega === 'retirada' ? 0.00 : null;

            header('Location: pagamento.php');
            exit;
        }
    }
}

/*
 * Resumo dos produtos.
 */
$subtotal = 0;
$quantidadeItens = 0;

foreach ($itens as $item) {

    $subtotal += (float) $item['preco'] * (int) $item['quantidade'];

    $quantidadeItens += (int) $item['quantidade'];
}

$subtotalFormatado = 'R$ ' . number_format(
    $subtotal,
    2,
    ',',
    '.'
);

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description" content="Escolha como receber seu pedido da TELINE.">

    <title>Endereço e Entrega | TELINE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/checkout.css">

    <style>
        .checkout-cep-status {
            display: block;
            margin-top: -3px;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.5;
        }

        .checkout-cep-status.carregando {
            color: var(--muted);
        }

        .checkout-cep-status.sucesso {
            color: #477A52;
        }

        .checkout-cep-status.erro {
            color: #B34B4B;
        }
    </style>

</head>

<body class="pagina-checkout">

<header class="site-header">

    <nav class="navbar" aria-label="Navegação principal">

        <a href="index.php" class="logo-link">
            <img src="assets/imagens/logo_telaine.png" alt="TELINE" class="logo">
        </a>

        <ul class="menu">
            <li><a href="index.php">Início</a></li>
            <li><a href="catalogo.php">Catálogo</a></li>
            <li><a href="minha-conta.php">Minha conta</a></li>
            <li><a href="carrinho.php">Carrinho</a></li>
        </ul>

    </nav>

</header>

<main>

    <div class="checkout-container">

        <div class="checkout-cabecalho">

            <span class="eyebrow">TELINE · FINALIZAÇÃO DA COMPRA</span>

            <h1>Entrega ou <em>retirada.</em></h1>

            <p>
                Escolha como deseja receber suas peças.
            </p>

        </div>

        <div class="checkout-progresso">

            <span class="checkout-etapa concluida">
                <strong>01</strong>
                Dados pessoais
            </span>

            <span class="checkout-etapa ativa">
                <strong>02</strong>
                Entrega
            </span>

            <span class="checkout-etapa">
                <strong>03</strong>
                Pagamento
            </span>

            <span class="checkout-etapa">
                <strong>04</strong>
                Revisão
            </span>

        </div>

        <div class="checkout-layout">

            <section class="checkout-formulario-container">

                <span class="eyebrow">ETAPA 02</span>

                <h2>Como deseja receber?</h2>

                <p class="checkout-descricao">
                    Selecione uma das opções abaixo.
                </p>

                <?php if ($erro !== ''): ?>

                    <div class="checkout-erro" role="alert">
                        <?= enderecoEscapar($erro) ?>
                    </div>

                <?php endif; ?>

                <form
                    method="POST"
                    action="endereco.php"
                    class="checkout-formulario"
                    id="formulario-endereco"
                >

                    <input
                        type="hidden"
                        name="token_endereco"
                        value="<?= enderecoEscapar($_SESSION['token_endereco']) ?>"
                    >

                    <fieldset class="checkout-entrega-opcoes">

                        <legend>Forma de recebimento</legend>

                        <label class="checkout-entrega-opcao">

                            <input
                                type="radio"
                                name="tipo_entrega"
                                value="entrega"
                                <?= $tipoEntrega === 'entrega' ? 'checked' : '' ?>
                                required
                            >

                            <span>
                                <strong>Entrega</strong>
                                <small>Receba seu pedido no endereço informado.</small>
                            </span>

                        </label>

                        <label class="checkout-entrega-opcao">

                            <input
                                type="radio"
                                name="tipo_entrega"
                                value="retirada"
                                <?= $tipoEntrega === 'retirada' ? 'checked' : '' ?>
                                required
                            >

                            <span>
                                <strong>Retirada presencial</strong>
                                <small>Combine a retirada do pedido com a TELINE.</small>
                            </span>

                        </label>

                    </fieldset>

                    <div
                        class="checkout-endereco-campos"
                        id="campos-entrega"
                        <?= $tipoEntrega !== 'entrega' ? 'hidden' : '' ?>
                    >

                        <h3>Endereço de entrega</h3>

                        <div class="checkout-campo">

                            <label for="cep">CEP</label>

                            <input
                                type="text"
                                id="cep"
                                name="cep"
                                value="<?= enderecoEscapar($cep) ?>"
                                placeholder="00000-000"
                                maxlength="9"
                                inputmode="numeric"
                                autocomplete="postal-code"
                            >

                            <small
                                id="cep-status"
                                class="checkout-cep-status"
                            >
                                Digite seu CEP para preencher o endereço automaticamente.
                            </small>

                        </div>

                        <div class="checkout-campo">

                            <label for="endereco">Rua ou avenida</label>

                            <input
                                type="text"
                                id="endereco"
                                name="endereco"
                                value="<?= enderecoEscapar($endereco) ?>"
                                maxlength="150"
                                autocomplete="street-address"
                            >

                        </div>

                        <div class="checkout-campo checkout-campo-duplo">

                            <div>

                                <label for="numero">Número</label>

                                <input
                                    type="text"
                                    id="numero"
                                    name="numero"
                                    value="<?= enderecoEscapar($numero) ?>"
                                    maxlength="20"
                                >

                            </div>

                            <div>

                                <label for="complemento">Complemento</label>

                                <input
                                    type="text"
                                    id="complemento"
                                    name="complemento"
                                    value="<?= enderecoEscapar($complemento) ?>"
                                    maxlength="100"
                                >

                            </div>

                        </div>

                        <div class="checkout-campo">

                            <label for="bairro">Bairro</label>

                            <input
                                type="text"
                                id="bairro"
                                name="bairro"
                                value="<?= enderecoEscapar($bairro) ?>"
                                maxlength="100"
                                autocomplete="address-level3"
                            >

                        </div>

                        <div class="checkout-campo checkout-campo-duplo">

                            <div>

                                <label for="cidade">Cidade</label>

                                <input
                                    type="text"
                                    id="cidade"
                                    name="cidade"
                                    value="<?= enderecoEscapar($cidade) ?>"
                                    maxlength="100"
                                    autocomplete="address-level2"
                                >

                            </div>

                            <div>

                                <label for="estado">Estado</label>

                                <input
                                    type="text"
                                    id="estado"
                                    name="estado"
                                    value="<?= enderecoEscapar($estado) ?>"
                                    maxlength="2"
                                    placeholder="BA"
                                    autocomplete="address-level1"
                                >

                            </div>

                        </div>

                    </div>

                    <div
                        class="checkout-retirada-aviso"
                        id="aviso-retirada"
                        <?= $tipoEntrega !== 'retirada' ? 'hidden' : '' ?>
                    >

                        <span>✳</span>

                        <p>
                            Ao escolher a retirada presencial, a TELINE
                            combinará com você as informações para retirar
                            o pedido quando ele estiver pronto.
                        </p>

                    </div>

                    <div class="checkout-acoes">

                        <a href="dados_pessoais.php" class="checkout-voltar">
                            ← Voltar
                        </a>

                        <button type="submit" class="checkout-continuar">
                            Continuar <span>→</span>
                        </button>

                    </div>

                </form>

            </section>

            <aside class="checkout-resumo">

                <span class="eyebrow">SEU PEDIDO</span>

                <h2>Resumo da compra</h2>

                <?php foreach ($itens as $item): ?>

                    <?php

                    $totalItem = (float) $item['preco'] *
                        (int) $item['quantidade'];

                    ?>

                    <div class="checkout-resumo-item">

                        <div>

                            <strong>
                                <?= enderecoEscapar($item['nome']) ?>
                            </strong>

                            <span>
                                Tecido: <?= enderecoEscapar($item['tecido_nome']) ?>
                            </span>

                            <span>
                                Quantidade: <?= (int) $item['quantidade'] ?>
                            </span>

                        </div>

                        <strong>
                            R$ <?= number_format($totalItem, 2, ',', '.') ?>
                        </strong>

                    </div>

                <?php endforeach; ?>

                <div class="checkout-resumo-linha">

                    <span>Quantidade de itens</span>

                    <strong><?= $quantidadeItens ?></strong>

                </div>

                <div class="checkout-resumo-total">

                    <span>Subtotal</span>

                    <strong><?= $subtotalFormatado ?></strong>

                </div>

                <p class="checkout-resumo-aviso">
                    O valor da entrega será informado antes da confirmação
                    da compra. A retirada presencial não possui frete.
                </p>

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

/*
 * Alternância entre entrega e retirada.
 */

const opcoesEntrega = document.querySelectorAll(
    'input[name="tipo_entrega"]'
);

const camposEntrega = document.getElementById('campos-entrega');
const avisoRetirada = document.getElementById('aviso-retirada');

const camposObrigatorios = [
    'cep',
    'endereco',
    'numero',
    'bairro',
    'cidade',
    'estado'
];

function atualizarFormaRecebimento() {

    const selecionado = document.querySelector(
        'input[name="tipo_entrega"]:checked'
    );

    const entrega = selecionado &&
        selecionado.value === 'entrega';

    camposEntrega.hidden = !entrega;
    avisoRetirada.hidden = entrega;

    camposObrigatorios.forEach(id => {

        document.getElementById(id).required = entrega;

    });
}

opcoesEntrega.forEach(opcao => {

    opcao.addEventListener('change', atualizarFormaRecebimento);

});

atualizarFormaRecebimento();

/*
 * Consulta automática do CEP pelo ViaCEP.
 */

const campoCep = document.getElementById('cep');
const statusCep = document.getElementById('cep-status');

let temporizadorCep;
let consultaAtual = 0;

async function consultarCep() {

    const cep = campoCep.value.replace(/\D/g, '');

    if (cep.length !== 8) {

        statusCep.textContent = 'Digite os oito números do CEP.';
        statusCep.className = 'checkout-cep-status erro';

        return;
    }

    const consultaId = ++consultaAtual;

    statusCep.textContent = 'Consultando CEP...';
    statusCep.className = 'checkout-cep-status carregando';

    try {

        const resposta = await fetch(
            'https://viacep.com.br/ws/' + cep + '/json/'
        );

        if (!resposta.ok) {
            throw new Error('Falha na consulta.');
        }

        const dados = await resposta.json();

        if (consultaId !== consultaAtual) {
            return;
        }

        if (dados.erro) {

            statusCep.textContent =
                'CEP não encontrado. Confira o número.';

            statusCep.className = 'checkout-cep-status erro';

            return;
        }

        document.getElementById('endereco').value =
            dados.logradouro || '';

        document.getElementById('bairro').value =
            dados.bairro || '';

        document.getElementById('cidade').value =
            dados.localidade || '';

        document.getElementById('estado').value =
            dados.uf || '';

        const campoComplemento = document.getElementById('complemento');

        if (
            dados.complemento &&
            !campoComplemento.value.trim()
        ) {
            campoComplemento.value = dados.complemento;
        }

        statusCep.textContent =
            'Endereço encontrado! Confira os dados antes de continuar.';

        statusCep.className = 'checkout-cep-status sucesso';

        document.getElementById('numero').focus();

    } catch (erro) {

        if (consultaId !== consultaAtual) {
            return;
        }

        statusCep.textContent =
            'Não foi possível consultar o CEP. Preencha o endereço manualmente.';

        statusCep.className = 'checkout-cep-status erro';

    }
}

campoCep.addEventListener('input', () => {

    clearTimeout(temporizadorCep);

    consultaAtual++;

    let numeros = campoCep.value.replace(/\D/g, '');

    numeros = numeros.substring(0, 8);

    if (numeros.length > 5) {

        campoCep.value =
            numeros.substring(0, 5) + '-' + numeros.substring(5);

    } else {

        campoCep.value = numeros;
    }

    if (numeros.length === 8) {

        temporizadorCep = setTimeout(() => {
            consultarCep();
        }, 350);

    } else {

        statusCep.textContent =
            'Digite seu CEP para preencher o endereço automaticamente.';

        statusCep.className = 'checkout-cep-status';
    }

});

</script>

</body>
</html>



<?php

session_start();

require_once __DIR__ . '/config/conexao.php';

function finalizacaoEscapar($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function finalizacaoErro(string $mensagem, int $status = 400): void
{
    http_response_code($status);

    ?>
    <!DOCTYPE html>
    <html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Não foi possível finalizar | TELINE</title>
        <link rel="stylesheet" href="assets/css/style.css">
        <link rel="stylesheet" href="assets/css/checkout.css">
    </head>
    <body class="pagina-checkout">
        <main class="checkout-container">
            <section class="checkout-formulario-container">
                <span class="eyebrow">TELINE · FINALIZAÇÃO DA COMPRA</span>
                <h1>Não foi possível <em>finalizar.</em></h1>
                <p class="checkout-descricao">
                    <?= finalizacaoEscapar($mensagem) ?>
                </p>
                <a href="revisao.php" class="checkout-voltar">
                    Voltar à revisão do pedido
                </a>
            </section>
        </main>
    </body>
    </html>
    <?php

    exit;
}

/*
 * Somente POST é permitido.
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

/*
 * Verifica o login.
 */
$clienteId = !empty($_SESSION['cliente_id'])
    ? (int) $_SESSION['cliente_id']
    : 0;

if ($clienteId <= 0) {
    header('Location: login.php?destino=dados_pessoais.php');
    exit;
}

/*
 * Confere o token de segurança.
 */
$tokenRecebido = $_POST['token_revisao'] ?? '';

if (
    !is_string($tokenRecebido) ||
    empty($_SESSION['token_revisao']) ||
    !hash_equals($_SESSION['token_revisao'], $tokenRecebido)
) {
    finalizacaoErro('Sua sessão expirou. Atualize a página e revise o pedido novamente.', 403);
}

/*
 * Confere os dados do checkout.
 */
if (
    empty($_SESSION['checkout']) ||
    !is_array($_SESSION['checkout']) ||
    (int) ($_SESSION['checkout']['cliente_id'] ?? 0) !== $clienteId
) {
    header('Location: dados_pessoais.php');
    exit;
}

$checkout = $_SESSION['checkout'];

$metodosPermitidos = [
    'pix',
    'cartao_credito',
    'cartao_debito'
];

if (
    empty($checkout['nome_cliente']) ||
    strlen($checkout['nome_cliente']) > 150 ||
    empty($checkout['email_cliente']) ||
    strlen($checkout['email_cliente']) > 150 ||
    !filter_var($checkout['email_cliente'], FILTER_VALIDATE_EMAIL) ||
    empty($checkout['telefone_cliente']) ||
    strlen($checkout['telefone_cliente']) > 20
) {
    header('Location: dados_pessoais.php');
    exit;
}

if (
    !in_array($checkout['tipo_entrega'] ?? '', ['entrega', 'retirada'], true)
) {
    header('Location: endereco.php');
    exit;
}

if (
    !in_array($checkout['metodo_pagamento'] ?? '', $metodosPermitidos, true)
) {
    header('Location: pagamento.php');
    exit;
}

/*
 * Valida o endereço.
 */
if ($checkout['tipo_entrega'] === 'entrega') {

    $camposEndereco = [
        'cep' => 10,
        'endereco' => 150,
        'numero' => 20,
        'complemento' => 100,
        'bairro' => 100,
        'cidade' => 100,
        'estado' => 2
    ];

    foreach ($camposEndereco as $campo => $limite) {

        if (
            !isset($checkout[$campo]) ||
            !is_string($checkout[$campo]) ||
            trim($checkout[$campo]) === '' ||
            strlen($checkout[$campo]) > $limite
        ) {
            header('Location: endereco.php');
            exit;
        }
    }

    $cepNumerico = preg_replace('/\D/', '', $checkout['cep']);

    if (
        strlen($cepNumerico) !== 8 ||
        !preg_match('/^[A-Z]{2}$/', $checkout['estado'])
    ) {
        header('Location: endereco.php');
        exit;
    }

    /*
     * Não permite finalizar entrega sem frete definido.
     */
    $freteSessao = $checkout['valor_frete'] ?? null;

    if (
        !is_numeric($freteSessao) ||
        (float) $freteSessao < 0
    ) {
        finalizacaoErro(
            'O valor da entrega ainda não foi definido. A TELINE precisa configurar o frete antes de confirmar este pedido.'
        );
    }

    $frete = (float) $freteSessao;

} else {

    $frete = 0.00;
}

/*
 * Confirma o cadastro ativo antes da transação.
 */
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
        finalizacaoErro('Sua conta não está disponível. Entre novamente.');
    }

} catch (PDOException $erroBanco) {

    error_log($erroBanco->getMessage());

    finalizacaoErro('Não foi possível verificar sua conta.');
}

/*
 * Registra a compra em uma única transação.
 */
try {

    $conexao->beginTransaction();

    /*
     * Bloqueia o carrinho durante o registro.
     */
    $consultaCarrinho = $conexao->prepare("
        SELECT id
        FROM carrinhos
        WHERE cliente_id = :cliente_id
        LIMIT 1
        FOR UPDATE
    ");

    $consultaCarrinho->execute([
        ':cliente_id' => $clienteId
    ]);

    $carrinhoId = (int) $consultaCarrinho->fetchColumn();

    if ($carrinhoId <= 0) {
        throw new RuntimeException('Carrinho não encontrado.');
    }

    /*
     * Conta todos os itens para verificar se nenhum
     * produto está indisponível ou sem associação.
     */
    $consultaQuantidade = $conexao->prepare("
        SELECT COUNT(*)
        FROM itens_carrinho
        WHERE carrinho_id = :carrinho_id
    ");

    $consultaQuantidade->execute([
        ':carrinho_id' => $carrinhoId
    ]);

    $totalRegistros = (int) $consultaQuantidade->fetchColumn();

    if ($totalRegistros <= 0) {
        throw new RuntimeException('Seu carrinho está vazio.');
    }

    /*
     * Busca os produtos e preços atuais do banco.
     */
    $consultaItens = $conexao->prepare("
        SELECT
            p.id AS produto_id,
            p.nome AS nome_produto,
            p.preco,

            t.id AS tecido_id,
            t.nome AS nome_tecido,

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

        ORDER BY p.nome ASC

        FOR UPDATE
    ");

    $consultaItens->execute([
        ':carrinho_id' => $carrinhoId
    ]);

    $itens = $consultaItens->fetchAll();

    if (count($itens) !== $totalRegistros) {
        throw new RuntimeException(
            'Um ou mais produtos ou tecidos não estão mais disponíveis. Volte ao carrinho e confira suas escolhas.'
        );
    }

    /*
     * Recalcula o total usando os preços do banco.
     */
    $subtotal = 0;
    $quantidadeTotal = 0;

    foreach ($itens as $item) {

        $quantidade = (int) $item['quantidade'];
        $preco = (float) $item['preco'];

        if (
            $quantidade < 1 ||
            $quantidade > 99 ||
            $preco < 0
        ) {
            throw new RuntimeException('Um dos itens possui dados inválidos.');
        }

        $subtotal += $preco * $quantidade;
        $quantidadeTotal += $quantidade;
    }

    if ($quantidadeTotal <= 0 || $subtotal <= 0) {
        throw new RuntimeException('Não foi possível calcular o total do pedido.');
    }

    $valorTotal = $subtotal + $frete;

    /*
     * Gera um código único para o pedido.
     */
    do {

        $codigo = 'TEL' .
            date('ymd') .
            '-' .
            strtoupper(bin2hex(random_bytes(5)));

        $consultaCodigo = $conexao->prepare("
            SELECT id
            FROM pedidos
            WHERE codigo = :codigo
            LIMIT 1
        ");

        $consultaCodigo->execute([
            ':codigo' => $codigo
        ]);

        $codigoExiste = $consultaCodigo->fetch();

    } while ($codigoExiste);

    /*
     * Cria o pedido.
     */
    $inserirPedido = $conexao->prepare("
        INSERT INTO pedidos (
            cliente_id,
            codigo,
            nome_cliente,
            email_cliente,
            telefone_cliente,
            tipo_entrega,
            cep,
            endereco,
            numero,
            complemento,
            bairro,
            cidade,
            estado,
            valor_frete,
            valor_total,
            status
        ) VALUES (
            :cliente_id,
            :codigo,
            :nome_cliente,
            :email_cliente,
            :telefone_cliente,
            :tipo_entrega,
            :cep,
            :endereco,
            :numero,
            :complemento,
            :bairro,
            :cidade,
            :estado,
            :valor_frete,
            :valor_total,
            :status
        )
    ");

    $inserirPedido->execute([
        ':cliente_id' => $clienteId,
        ':codigo' => $codigo,
        ':nome_cliente' => trim($checkout['nome_cliente']),
        ':email_cliente' => trim($checkout['email_cliente']),
        ':telefone_cliente' => trim($checkout['telefone_cliente']),
        ':tipo_entrega' => $checkout['tipo_entrega'],
        ':cep' => $checkout['tipo_entrega'] === 'entrega'
            ? $checkout['cep']
            : null,
        ':endereco' => $checkout['tipo_entrega'] === 'entrega'
            ? $checkout['endereco']
            : null,
        ':numero' => $checkout['tipo_entrega'] === 'entrega'
            ? $checkout['numero']
            : null,
        ':complemento' => $checkout['tipo_entrega'] === 'entrega'
            ? ($checkout['complemento'] ?: null)
            : null,
        ':bairro' => $checkout['tipo_entrega'] === 'entrega'
            ? $checkout['bairro']
            : null,
        ':cidade' => $checkout['tipo_entrega'] === 'entrega'
            ? $checkout['cidade']
            : null,
        ':estado' => $checkout['tipo_entrega'] === 'entrega'
            ? $checkout['estado']
            : null,
        ':valor_frete' => $frete,
        ':valor_total' => $valorTotal,
        ':status' => 'aguardando_pagamento'
    ]);

    $pedidoId = (int) $conexao->lastInsertId();

    /*
     * Registra os produtos do pedido.
     */
    $inserirItem = $conexao->prepare("
        INSERT INTO itens_pedido (
            pedido_id,
            produto_id,
            tecido_id,
            nome_produto,
            nome_tecido,
            quantidade,
            preco_unitario,
            subtotal,
            observacoes
        ) VALUES (
            :pedido_id,
            :produto_id,
            :tecido_id,
            :nome_produto,
            :nome_tecido,
            :quantidade,
            :preco_unitario,
            :subtotal,
            :observacoes
        )
    ");

    foreach ($itens as $item) {

        $quantidade = (int) $item['quantidade'];
        $preco = (float) $item['preco'];
        $subtotalItem = $preco * $quantidade;

        $observacoes = $item['tamanho'] !== 'Único'
            ? 'Tamanho: ' . $item['tamanho']
            : null;

        $inserirItem->execute([
            ':pedido_id' => $pedidoId,
            ':produto_id' => (int) $item['produto_id'],
            ':tecido_id' => (int) $item['tecido_id'],
            ':nome_produto' => $item['nome_produto'],
            ':nome_tecido' => $item['nome_tecido'],
            ':quantidade' => $quantidade,
            ':preco_unitario' => $preco,
            ':subtotal' => $subtotalItem,
            ':observacoes' => $observacoes
        ]);
    }

    /*
     * Registra a forma de pagamento escolhida.
     * O status permanece pendente até a integração
     * com um serviço de pagamento.
     */
    $inserirPagamento = $conexao->prepare("
        INSERT INTO pagamentos (
            pedido_id,
            metodo,
            gateway,
            codigo_transacao,
            valor,
            status
        ) VALUES (
            :pedido_id,
            :metodo,
            NULL,
            NULL,
            :valor,
            :status
        )
    ");

    $inserirPagamento->execute([
        ':pedido_id' => $pedidoId,
        ':metodo' => $checkout['metodo_pagamento'],
        ':valor' => $valorTotal,
        ':status' => 'pendente'
    ]);

    /*
     * Registra o histórico inicial do pedido.
     */
    $inserirHistorico = $conexao->prepare("
        INSERT INTO historico_pedidos (
            pedido_id,
            status_anterior,
            status_novo,
            observacao
        ) VALUES (
            :pedido_id,
            NULL,
            :status_novo,
            :observacao
        )
    ");

    $inserirHistorico->execute([
        ':pedido_id' => $pedidoId,
        ':status_novo' => 'aguardando_pagamento',
        ':observacao' => 'Pedido registrado pelo cliente.'
    ]);

    /*
     * Limpa o carrinho somente depois de registrar tudo.
     */
    $limparCarrinho = $conexao->prepare("
        DELETE FROM itens_carrinho
        WHERE carrinho_id = :carrinho_id
    ");

    $limparCarrinho->execute([
        ':carrinho_id' => $carrinhoId
    ]);

    /*
     * Confirma todas as operações.
     */
    $conexao->commit();

    /*
     * Guarda a identificação do pedido na sessão
     * para exibir a confirmação.
     */
    $_SESSION['pedido_finalizado'] = [
        'id' => $pedidoId,
        'codigo' => $codigo
    ];

    $_SESSION['carrinho'] = [];
    $_SESSION['cliente_carrinho_carregado'] = true;

    unset(
        $_SESSION['checkout'],
        $_SESSION['token_revisao'],
        $_SESSION['token_dados_pessoais'],
        $_SESSION['token_endereco'],
        $_SESSION['token_pagamento']
    );

    header('Location: pedido-confirmado.php');
    exit;

} catch (Throwable $erro) {

    if ($conexao->inTransaction()) {
        $conexao->rollBack();
    }

    error_log($erro->getMessage());

    finalizacaoErro(
        'Não foi possível registrar seu pedido. Nenhuma cobrança foi realizada. Confira seu carrinho e tente novamente.'
    );
}

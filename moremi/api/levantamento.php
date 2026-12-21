<?php
declare(strict_types=1);

require_once __DIR__ . '/email-config.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

$accept = strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
$contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
$querJson = str_contains($accept, 'application/json') || str_contains($contentType, 'application/json');

$escaparHtml = static function (string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$responder = static function (int $status, bool $ok, string $erro, string $idioma) use ($querJson, $escaparHtml): void {
    http_response_code($status);

    if ($querJson) {
        header('Content-Type: application/json; charset=utf-8');
        $payload = $ok ? ['ok' => true] : ['ok' => false, 'erro' => $erro];
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    $ehEn = $idioma === 'en';
    $langAttr = $ehEn ? 'en' : 'pt-PT';
    $voltarUrl = $ehEn ? '/en/discovery' : '/levantamento';
    $inicioUrl = $ehEn ? '/en/home' : '/home';

    if ($ok) {
        $titulo = $ehEn ? 'Discovery answers received | moremi' : 'Respostas recebidas | moremi';
        $cabecalho = $ehEn ? 'We received your discovery answers' : 'Recebemos as suas respostas';
        $mensagem = $ehEn
            ? 'moremi will review the information you shared and get in touch by email with the next step.'
            : 'A moremi vai analisar a informação que partilhou e entrará em contacto por e-mail com o próximo passo.';
        $botaoTexto = $ehEn ? 'Back to moremi home' : 'Voltar à página inicial da moremi';
        $botaoUrl = $inicioUrl;
    } else {
        $titulo = $ehEn ? 'Could not submit | moremi' : 'Não foi possível enviar | moremi';
        $cabecalho = $ehEn ? 'Please review your submission' : 'Verifique os dados enviados';
        $mensagensErro = $ehEn
            ? [
                'metodo_nao_permitido' => 'Invalid request method.',
                'pedido_demasiado_grande' => 'The submitted data is too large. Please shorten your answers and try again.',
                'muitos_pedidos' => 'Too many submissions in a short period. Please wait a few minutes and try again.',
                'envio_muito_rapido' => 'That submission was too fast. Please wait a few seconds and try again.',
                'consentimento_obrigatorio' => 'Please tick the consent box before submitting.',
                'campos_invalidos' => 'Please complete all required fields (name, valid email, website status, Section 1 and consent).',
                'falha_envio' => 'We could not process your submission right now. Please write directly to moremi.app@gmail.com.',
            ]
            : [
                'metodo_nao_permitido' => 'Método de pedido inválido.',
                'pedido_demasiado_grande' => 'Os dados enviados ultrapassam o limite permitido. Encurte as respostas e tente novamente.',
                'muitos_pedidos' => 'Foram feitos demasiados envios num curto espaço de tempo. Aguarde alguns minutos e tente novamente.',
                'envio_muito_rapido' => 'O envio foi demasiado rápido. Aguarde alguns segundos e tente novamente.',
                'consentimento_obrigatorio' => 'É necessário marcar a caixa de consentimento antes de enviar.',
                'campos_invalidos' => 'Preencha os campos obrigatórios (nome, e-mail válido, indicação de site atual, Bloco 1 e consentimento).',
                'falha_envio' => 'Não foi possível processar o envio neste momento. Por favor escreva diretamente para moremi.app@gmail.com.',
            ];
        $mensagem = $mensagensErro[$erro] ?? $mensagensErro['falha_envio'];
        $botaoTexto = $ehEn ? 'Return to discovery form' : 'Voltar ao formulário de levantamento';
        $botaoUrl = $voltarUrl;
    }

    $corDestaque = $ok ? '#047857' : '#b91c1c';
    $fundoDestaque = $ok ? '#ecfdf5' : '#fef2f2';
    $bordaDestaque = $ok ? '#a7f3d0' : '#fecaca';

    echo '<!doctype html><html lang="' . $langAttr . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow">'
        . '<title>' . $escaparHtml($titulo) . '</title>'
        . '<style>body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f8fafc;color:#0b0f14;line-height:1.6;padding:2rem 1rem;}'
        . '.caixa{max-width:36rem;margin:3rem auto;background:#fff;border:1px solid #e2e8f0;border-radius:8px;padding:1.75rem;}'
        . '.marca{font-weight:700;letter-spacing:-0.02em;margin:0 0 1rem;color:#0b0f14;}'
        . '.aviso{padding:0.9rem 1rem;border-radius:8px;background:' . $fundoDestaque . ';border:1px solid ' . $bordaDestaque . ';color:' . $corDestaque . ';margin:0 0 1.25rem;}'
        . 'h1{font-size:1.45rem;margin:0 0 0.75rem;}'
        . 'a.btn{display:inline-block;padding:0.65rem 1.2rem;border-radius:8px;background:#047857;color:#fff;text-decoration:none;font-weight:600;}'
        . 'a.btn:hover{background:#065f46;}</style></head><body><main class="caixa">'
        . '<p class="marca">moremi</p>'
        . '<h1>' . $escaparHtml($cabecalho) . '</h1>'
        . '<p class="aviso">' . $escaparHtml($mensagem) . '</p>'
        . '<p><a class="btn" href="' . $escaparHtml($botaoUrl) . '">' . $escaparHtml($botaoTexto) . '</a></p>'
        . '</main></body></html>';
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $responder(405, false, 'metodo_nao_permitido', 'pt');
}

$raw = file_get_contents('php://input', false, null, 0, 32769);
if ($raw === false || strlen($raw) > 32768) {
    $responder(413, false, 'pedido_demasiado_grande', 'pt');
}

$dados = [];
if (str_contains($contentType, 'application/json')) {
    $dec = json_decode($raw, true);
    if (is_array($dec)) {
        $dados = $dec;
    }
} else {
    $dados = $_POST;
    if (empty($dados) && $raw !== '') {
        parse_str($raw, $dados);
    }
}

$idioma = (($dados['idioma'] ?? 'pt') === 'en') ? 'en' : 'pt';

$limparLinha = static function (mixed $v, int $max): string {
    $s = is_string($v) ? $v : '';
    $s = preg_replace('/[\r\n\0]+/', ' ', $s) ?? '';
    $s = trim($s);
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
};

$limparBloco = static function (mixed $v, int $max): string {
    $s = is_string($v) ? $v : '';
    $s = str_replace(["\r\n", "\r", "\0"], "\n", $s);
    $s = trim($s);
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
};

$filtrarOpcao = static function (mixed $v, array $permitidos): string {
    if (!is_string($v)) {
        return '';
    }
    $k = trim($v);
    return array_key_exists($k, $permitidos) ? $k : '';
};

$filtrarLista = static function (mixed $v, array $permitidos): array {
    if (is_string($v)) {
        $v = [$v];
    }
    if (!is_array($v)) {
        return [];
    }
    $res = [];
    foreach ($v as $item) {
        if (!is_string($item)) {
            continue;
        }
        $k = trim($item);
        if (array_key_exists($k, $permitidos) && !in_array($k, $res, true)) {
            $res[] = $k;
        }
    }
    return $res;
};

// 1) Honeypot anti-spam: bots preenchem o campo "website"; devolve sucesso silencioso.
if ($limparLinha($dados['website'] ?? '', 120) !== '') {
    $responder(200, true, '', $idioma);
}

// 2) Anti-spam por tempo mínimo de preenchimento (rejeitar envios rápidos demais, sem depender de relógio cliente vs servidor).
$agora = time();
$minSegundos = 5;
$tempoRaw = $limparLinha($dados['tempo_preenchimento'] ?? '', 20);
if ($tempoRaw !== '') {
    if (!ctype_digit($tempoRaw) || (int) $tempoRaw < $minSegundos) {
        $responder(400, false, 'envio_muito_rapido', $idioma);
    }
} elseif ($querJson) {
    // Pedidos via JSON (JS) têm de incluir o tempo de preenchimento.
    $responder(400, false, 'envio_muito_rapido', $idioma);
}

// 3) Rate limit básico por hash de IP (5 envios / 15 min) em diretório temporário do sistema.
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$rlFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'moremi-rl-lev-' . hash('sha256', $ip) . '.json';
$janela = 900;
$tentativas = [];
if (is_file($rlFile)) {
    $lido = json_decode((string) @file_get_contents($rlFile), true);
    if (is_array($lido)) {
        $tentativas = array_values(array_filter($lido, static fn($t) => is_int($t) && ($agora - $t) < $janela));
    }
}
if (count($tentativas) >= 5) {
    $responder(429, false, 'muitos_pedidos', $idioma);
}

// Mapas de opções permitidas
$mapSimNao = ['sim' => 'Sim', 'nao' => 'Nao'];
$mapSimNaoSei = ['sim' => 'Sim', 'nao' => 'Nao', 'nao-sei' => 'Nao sei'];
$mapSimEmParteNao = ['sim' => 'Sim', 'em-parte' => 'Em parte', 'nao' => 'Nao'];
$mapEntregas = ['sim' => 'Sim', 'nao' => 'Nao', 'as-vezes' => 'As vezes'];

$mapJornadas = [
    'restauracao' => 'A: Restauracao',
    'marcacoes' => 'B: Marcacoes',
    'folhas' => 'C: Folhas de calculo',
    'alojamento' => 'D: Alojamento local',
    'estrangeiro' => 'E: Estrangeiro/EN',
    'indicacao' => 'F: Indicacao',
    'outro' => 'Outro ramo',
];

$mapClientesTipo = [
    'particulares' => 'Particulares',
    'empresas' => 'Empresas',
    'ambos' => 'Ambos (particulares e empresas)',
    'outro' => 'Outro',
];

$mapObjetivos = [
    'ser-encontrado' => 'Ser encontrado',
    'receber-pedidos' => 'Receber pedidos',
    'mostrar-servicos' => 'Mostrar servicos ou catalogo',
    'marcar' => 'Marcar (agendamentos ou reservas)',
    'gerir-operacao' => 'Gerir a operacao interna',
    'outro' => 'Outro',
];

$mapQuando = [
    'ate-1-mes' => 'Ate 1 mes',
    '1-a-3-meses' => '1 a 3 meses',
    'sem-data' => 'Sem data definida',
];

$mapOrcamento = [
    'site-essencial' => 'Site Essencial (desde 290 EUR + IVA)',
    'site-negocio' => 'Site Negocio (desde 490 EUR + IVA)',
    'a-medida' => 'A medida (sob orcamento)',
    'nao-sei' => 'Nao sei',
];

$mapPedidosCanais = [
    'telefone' => 'Telefone',
    'whatsapp' => 'WhatsApp',
    'plataforma' => 'Plataforma de entregas',
    'balcao' => 'Balcao',
    'outro' => 'Outro',
];

$mapMarcacoesComo = [
    'telefone' => 'Telefone',
    'email' => 'E-mail',
    'plataforma' => 'Plataforma online',
    'papel-excel' => 'Agenda em papel ou Excel',
    'outro' => 'Outro',
];

$mapPessoas = [
    '1' => '1 pessoa',
    '2-a-5' => '2 a 5 pessoas',
    'mais-de-5' => 'Mais de 5 pessoas',
];

$mapPlataformas = [
    'airbnb' => 'Airbnb',
    'booking' => 'Booking',
    'outras' => 'Outras',
    'nenhuma' => 'Nenhuma',
];

$mapAlojamentosQtd = [
    '1' => '1 alojamento',
    '2-a-5' => '2 a 5 alojamentos',
    'mais-de-5' => 'Mais de 5 alojamentos',
];

$mapIdiomasSite = [
    'pt' => 'Portugues',
    'en' => 'Ingles',
    'ambos' => 'Os dois (PT e EN)',
];

$mapMoeda = [
    'eur' => 'EUR',
    'outra' => 'Outra',
];

// Leitura e limpeza: Bloco 0
$nome = $limparLinha($dados['nome'] ?? '', 120);
$email = $limparLinha($dados['email'] ?? '', 180);
$empresa = $limparLinha($dados['empresa'] ?? '', 140);
$jornadas = $filtrarLista($dados['jornadas'] ?? [], $mapJornadas);
$ramoOutro = $limparLinha($dados['ramo_outro'] ?? '', 140);
$temSite = $filtrarOpcao($dados['tem_site'] ?? '', $mapSimNao);

// Leitura e limpeza: Bloco 1 (obrigatórios + subcampos opcionais)
$negocioDescricao = $limparBloco($dados['negocio_descricao'] ?? '', 600);
$clientesTipo = $filtrarOpcao($dados['clientes_tipo'] ?? '', $mapClientesTipo);
$clientesOutro = $limparLinha($dados['clientes_outro'] ?? '', 200);
$clientesEstrangeiros = (($dados['clientes_estrangeiros'] ?? '') === 'sim') ? 'sim' : 'nao';
$objetivos = $filtrarLista($dados['objetivos'] ?? [], $mapObjetivos);
$objetivosOutro = $limparLinha($dados['objetivos_outro'] ?? '', 250);
$maisPaginas = $filtrarOpcao($dados['mais_paginas'] ?? '', $mapSimNaoSei);
$seccoesDesejadas = $maisPaginas === 'sim' ? $limparBloco($dados['seccoes_desejadas'] ?? '', 500) : '';
$temMarca = $filtrarOpcao($dados['tem_marca'] ?? '', $mapSimEmParteNao);
$quandoAvancar = $filtrarOpcao($dados['quando_avancar'] ?? '', $mapQuando);
$orcamentoEsperado = $filtrarOpcao($dados['orcamento_esperado'] ?? '', $mapOrcamento);
$interessePrototipo = $filtrarOpcao($dados['interesse_prototipo'] ?? '', $mapSimNaoSei);

// Leitura e limpeza: Bloco 2 (todos opcionais)
$aEmenta = $filtrarOpcao($dados['a_ementa'] ?? '', $mapSimNao);
$aPedidosCanais = $filtrarLista($dados['a_pedidos_canais'] ?? [], $mapPedidosCanais);
$aPedidosOutro = $limparLinha($dados['a_pedidos_outro'] ?? '', 160);
$aEntregas = $filtrarOpcao($dados['a_entregas'] ?? '', $mapEntregas);
$aEntregasDetalhe = ($aEntregas === 'sim' || $aEntregas === 'as-vezes')
    ? $limparBloco($dados['a_entregas_detalhe'] ?? '', 500)
    : '';

$bMarcacoesComo = $filtrarLista($dados['b_marcacoes_como'] ?? [], $mapMarcacoesComo);
$bMarcacoesOutro = $limparLinha($dados['b_marcacoes_outro'] ?? '', 160);
$bMarcarSozinhos = $filtrarOpcao($dados['b_marcar_sozinhos'] ?? '', $mapSimNaoSei);
$bLembretes = $filtrarOpcao($dados['b_lembretes'] ?? '', $mapSimNaoSei);

$cFerramentas = $limparBloco($dados['c_ferramentas'] ?? '', 600);
$cPessoas = $filtrarOpcao($dados['c_pessoas'] ?? '', $mapPessoas);
$cProblema = $limparBloco($dados['c_problema'] ?? '', 500);

$dPlataformas = $filtrarLista($dados['d_plataformas'] ?? [], $mapPlataformas);
$dPlataformasOutras = $limparLinha($dados['d_plataformas_outras'] ?? '', 160);
$dQuantidade = $filtrarOpcao($dados['d_quantidade'] ?? '', $mapAlojamentosQtd);
$dCentralizar = $filtrarOpcao($dados['d_centralizar'] ?? '', $mapSimNaoSei);

$eIdiomas = $filtrarOpcao($dados['e_idiomas'] ?? '', $mapIdiomasSite);
$eMoeda = $filtrarOpcao($dados['e_moeda'] ?? '', $mapMoeda);
$eMoedaOutra = $eMoeda === 'outra' ? $limparLinha($dados['e_moeda_outra'] ?? '', 60) : '';
$eLocalizacao = $limparLinha($dados['e_localizacao'] ?? '', 250);

$fQuemIndicou = $limparLinha($dados['f_quem_indicou'] ?? '', 140);

// Leitura e limpeza: Bloco 3 (Site atual)
$siteEndereco = $temSite === 'sim' ? $limparLinha($dados['site_endereco'] ?? '', 250) : '';
$siteFeedback = $temSite === 'sim' ? $limparBloco($dados['site_feedback'] ?? '', 1500) : '';
$siteManter = $temSite === 'sim' ? $filtrarOpcao($dados['site_manter'] ?? '', $mapSimEmParteNao) : '';

// Leitura e limpeza: Bloco 4 (Fecho e consentimento)
$observacoes = $limparBloco($dados['observacoes'] ?? '', 1500);
$consentimentoRaw = strtolower($limparLinha($dados['consentimento'] ?? '', 10));
$consentimento = in_array($consentimentoRaw, ['sim', '1', 'on', 'true', 'yes'], true);

if (!$consentimento) {
    $responder(400, false, 'consentimento_obrigatorio', $idioma);
}

if (
    $nome === ''
    || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || $temSite === ''
    || $negocioDescricao === ''
    || $clientesTipo === ''
    || count($objetivos) === 0
    || $maisPaginas === ''
    || $temMarca === ''
    || $quandoAvancar === ''
    || $orcamentoEsperado === ''
) {
    $responder(400, false, 'campos_invalidos', $idioma);
}

// Regista tentativa no rate limit
$tentativas[] = $agora;
@file_put_contents($rlFile, json_encode($tentativas), LOCK_EX);

// Deteção de jornada(s)
$temA = in_array('restauracao', $jornadas, true)
    || $aEmenta !== '' || count($aPedidosCanais) > 0 || $aEntregas !== '' || $aEntregasDetalhe !== '';
$temB = in_array('marcacoes', $jornadas, true)
    || count($bMarcacoesComo) > 0 || $bMarcarSozinhos !== '' || $bLembretes !== '';
$temC = in_array('folhas', $jornadas, true)
    || $cFerramentas !== '' || $cPessoas !== '' || $cProblema !== '';
$temD = in_array('alojamento', $jornadas, true)
    || count($dPlataformas) > 0 || $dQuantidade !== '' || $dCentralizar !== '';
$temE = $idioma === 'en'
    || in_array('estrangeiro', $jornadas, true)
    || $clientesEstrangeiros === 'sim'
    || $eIdiomas !== '' || $eMoeda !== '' || $eLocalizacao !== '';
$temF = in_array('indicacao', $jornadas, true)
    || $fQuemIndicou !== '';

$jornadasDetetadas = [];
if ($temA) { $jornadasDetetadas[] = 'A: Restauracao'; }
if ($temB) { $jornadasDetetadas[] = 'B: Marcacoes'; }
if ($temC) { $jornadasDetetadas[] = 'C: Folhas de calculo'; }
if ($temD) { $jornadasDetetadas[] = 'D: Alojamento local'; }
if ($temE) { $jornadasDetetadas[] = 'E: Estrangeiro/EN'; }
if ($temF) { $jornadasDetetadas[] = 'F: Indicacao'; }
if (count($jornadasDetetadas) === 0) {
    $jornadasDetetadas[] = 'Outro / Geral';
}

$rotular = static function (string $chave, array $mapa): string {
    return $chave !== '' && isset($mapa[$chave]) ? $mapa[$chave] : '-';
};

$rotularLista = static function (array $chaves, array $mapa, string $extra = ''): string {
    $itens = [];
    foreach ($chaves as $k) {
        if (isset($mapa[$k])) {
            $itens[] = $mapa[$k];
        }
    }
    if ($extra !== '') {
        $itens[] = 'Detalhe: ' . $extra;
    }
    return count($itens) > 0 ? implode(', ', $itens) : '-';
};

$dataUtc = gmdate('c');

$registo = [
    'dataUtc' => $dataUtc,
    'idioma' => $idioma,
    'jornadasDetetadas' => $jornadasDetetadas,
    'bloco0' => [
        'nome' => $nome,
        'email' => $email,
        'empresa' => $empresa,
        'jornadasSelecionadas' => $jornadas,
        'ramoOutro' => $ramoOutro,
        'temSite' => $temSite,
    ],
    'bloco1' => [
        'negocioDescricao' => $negocioDescricao,
        'clientesTipo' => $clientesTipo,
        'clientesOutro' => $clientesOutro,
        'clientesEstrangeiros' => $clientesEstrangeiros,
        'objetivos' => $objetivos,
        'objetivosOutro' => $objetivosOutro,
        'maisPaginas' => $maisPaginas,
        'seccoesDesejadas' => $seccoesDesejadas,
        'temMarca' => $temMarca,
        'quandoAvancar' => $quandoAvancar,
        'orcamentoEsperado' => $orcamentoEsperado,
        'interessePrototipo' => $interessePrototipo,
    ],
    'bloco2' => [
        'A' => $temA ? [
            'ementa' => $aEmenta,
            'pedidosCanais' => $aPedidosCanais,
            'pedidosOutro' => $aPedidosOutro,
            'entregas' => $aEntregas,
            'entregasDetalhe' => $aEntregasDetalhe,
        ] : null,
        'B' => $temB ? [
            'marcacoesComo' => $bMarcacoesComo,
            'marcacoesOutro' => $bMarcacoesOutro,
            'marcarSozinhos' => $bMarcarSozinhos,
            'lembretes' => $bLembretes,
        ] : null,
        'C' => $temC ? [
            'ferramentas' => $cFerramentas,
            'pessoas' => $cPessoas,
            'problema' => $cProblema,
        ] : null,
        'D' => $temD ? [
            'plataformas' => $dPlataformas,
            'plataformasOutras' => $dPlataformasOutras,
            'quantidade' => $dQuantidade,
            'centralizar' => $dCentralizar,
        ] : null,
        'E' => $temE ? [
            'idiomas' => $eIdiomas,
            'moeda' => $eMoeda,
            'moedaOutra' => $eMoedaOutra,
            'localizacao' => $eLocalizacao,
        ] : null,
        'F' => $temF ? [
            'quemIndicou' => $fQuemIndicou,
        ] : null,
    ],
    'bloco3' => $temSite === 'sim' ? [
        'siteEndereco' => $siteEndereco,
        'siteFeedback' => $siteFeedback,
        'siteManter' => $siteManter,
    ] : null,
    'bloco4' => [
        'observacoes' => $observacoes,
        'consentimento' => true,
        'consentimentoUtc' => $dataUtc,
    ],
];

// Cópia privada fora de public_html (mesmo padrão de reuniao.php)
$registado = false;
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
if ($docRoot !== false) {
    $pai = dirname($docRoot);
    if ($pai !== '' && is_dir($pai) && is_writable($pai)) {
        $dirPrivado = $pai . DIRECTORY_SEPARATOR . 'moremi-pedidos';
        if (is_dir($dirPrivado) || @mkdir($dirPrivado, 0750, true)) {
            $linha = json_encode($registo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
            $registado = @file_put_contents($dirPrivado . DIRECTORY_SEPARATOR . 'levantamentos.jsonl', $linha, FILE_APPEND | LOCK_EX) !== false;
        }
    }
}

// ---------------------------------------------------------------------------
// E-mail interno (estruturado por blocos)
// ---------------------------------------------------------------------------
$destino = MOREMI_EMAIL_DESTINO;
$jornadasResumo = implode(', ', $jornadasDetetadas);
$identificacaoAssunto = $empresa !== '' ? sprintf('%s (%s)', $nome, $empresa) : $nome;
$assuntoInternoTexto = sprintf('[moremi %s] Levantamento (%s) — %s', strtoupper($idioma), $jornadasResumo, $identificacaoAssunto);
$assuntoInterno = function_exists('mb_encode_mimeheader')
    ? mb_encode_mimeheader($assuntoInternoTexto, 'UTF-8', 'B')
    : $assuntoInternoTexto;

$linhas = [
    'Novo levantamento de projeto (Passo 2)',
    '======================================',
    'Data (UTC): ' . $dataUtc,
    'Idioma da pagina: ' . strtoupper($idioma),
    'Jornada(s) detetada(s): ' . $jornadasResumo,
    'Prototipo (130 EUR + IVA em promocao; habitual 150 EUR + IVA, pago antes e descontado na proposta se adjudicar): disponivel em todas as jornadas',
    'Interesse no Prototipo indicado pelo cliente: ' . $rotular($interessePrototipo, $mapSimNaoSei),
    'Prototipo recomendado (decisao moremi): [ ] Sim  [ ] Nao',
    '',
    'BLOCO 0 — Identificacao e enquadramento',
    '---------------------------------------',
    'Nome: ' . $nome,
    'E-mail: ' . $email,
    'Empresa / projeto: ' . ($empresa !== '' ? $empresa : '-'),
    'Ramo(s) / enquadramento selecionado(s): ' . $rotularLista($jornadas, $mapJornadas, $ramoOutro),
    'Tem site atualmente: ' . $rotular($temSite, $mapSimNao),
    '',
    'BLOCO 1 — Base (todos)',
    '----------------------',
    '1. O que faz o negocio: ' . $negocioDescricao,
    '2. Quem sao os clientes: ' . $rotular($clientesTipo, $mapClientesTipo) . ($clientesOutro !== '' ? ' (' . $clientesOutro . ')' : ''),
    '   Inclui clientes estrangeiros / ingles: ' . ($clientesEstrangeiros === 'sim' ? 'Sim' : 'Nao'),
    '3. O que quer que o site ou a app faca: ' . $rotularLista($objetivos, $mapObjetivos, $objetivosOutro),
    '4. Precisa de mais do que uma pagina: ' . $rotular($maisPaginas, $mapSimNaoSei),
    '   Seccoes desejadas: ' . ($seccoesDesejadas !== '' ? $seccoesDesejadas : '-'),
    '5. Tem marca (logo, cores): ' . $rotular($temMarca, $mapSimEmParteNao),
    '6. Quando quer avancar: ' . $rotular($quandoAvancar, $mapQuando),
    '7. Expectativa de investimento: ' . $rotular($orcamentoEsperado, $mapOrcamento),
    '   Interesse no Prototipo (130 EUR + IVA em promocao; habitual 150 EUR + IVA): ' . $rotular($interessePrototipo, $mapSimNaoSei),
];

$linhas[] = '';
$linhas[] = 'BLOCO 2 — Jornadas';
$linhas[] = '------------------';

$algumaJornadaImpressa = false;

if ($temA) {
    $algumaJornadaImpressa = true;
    $linhas[] = '[A. Restaurante, cafe, take-away]';
    $linhas[] = '- Ementa/cardapio online: ' . $rotular($aEmenta, $mapSimNao);
    $linhas[] = '- Canais de pedidos: ' . $rotularLista($aPedidosCanais, $mapPedidosCanais, $aPedidosOutro);
    $linhas[] = '- Faz entregas: ' . $rotular($aEntregas, $mapEntregas);
    $linhas[] = '- Organizacao das entregas: ' . ($aEntregasDetalhe !== '' ? $aEntregasDetalhe : '-');
    $linhas[] = '';
}

if ($temB) {
    $algumaJornadaImpressa = true;
    $linhas[] = '[B. Clinica, consultorio, servicos com marcacoes]';
    $linhas[] = '- Como sao feitas as marcacoes: ' . $rotularLista($bMarcacoesComo, $mapMarcacoesComo, $bMarcacoesOutro);
    $linhas[] = '- Clientes marcarem sozinhos: ' . $rotular($bMarcarSozinhos, $mapSimNaoSei);
    $linhas[] = '- Lembretes de consulta: ' . $rotular($bLembretes, $mapSimNaoSei);
    $linhas[] = '';
}

if ($temC) {
    $algumaJornadaImpressa = true;
    $linhas[] = '[C. Servicos em folha de calculo]';
    $linhas[] = '- Folhas ou ferramentas atuais: ' . ($cFerramentas !== '' ? $cFerramentas : '-');
    $linhas[] = '- Quantas pessoas usam: ' . $rotular($cPessoas, $mapPessoas);
    $linhas[] = '- Maior problema nessa gestao: ' . ($cProblema !== '' ? $cProblema : '-');
    $linhas[] = '';
}

if ($temD) {
    $algumaJornadaImpressa = true;
    $linhas[] = '[D. Alojamento local]';
    $linhas[] = '- Plataformas: ' . $rotularLista($dPlataformas, $mapPlataformas, $dPlataformasOutras);
    $linhas[] = '- Quantidade de alojamentos: ' . $rotular($dQuantidade, $mapAlojamentosQtd);
    $linhas[] = '- Ver reservas e precos num so sitio: ' . $rotular($dCentralizar, $mapSimNaoSei);
    $linhas[] = '';
}

if ($temE) {
    $algumaJornadaImpressa = true;
    $linhas[] = '[E. Cliente estrangeiro ou negocio em ingles]';
    $linhas[] = '- Idioma pretendido do site: ' . $rotular($eIdiomas, $mapIdiomasSite);
    $linhas[] = '- Moeda de faturacao: ' . $rotular($eMoeda, $mapMoeda) . ($eMoedaOutra !== '' ? ' (' . $eMoedaOutra . ')' : '');
    $linhas[] = '- Localizacao do negocio: ' . ($eLocalizacao !== '' ? $eLocalizacao : '-');
    $linhas[] = '';
}

if ($temF) {
    $algumaJornadaImpressa = true;
    $linhas[] = '[F. Indicado por contabilista ou parceiro]';
    $linhas[] = '- Nome de quem indicou: ' . ($fQuemIndicou !== '' ? $fQuemIndicou : '-');
    $linhas[] = '';
}

if (!$algumaJornadaImpressa) {
    $linhas[] = 'Sem bloco setorial (ramo "Outro") — responder por e-mail para ' . $email . '.';
    $linhas[] = '';
}

if ($temSite === 'sim') {
    $linhas[] = 'BLOCO 3 — Site atual';
    $linhas[] = '--------------------';
    $linhas[] = '- Endereco do site atual: ' . ($siteEndereco !== '' ? $siteEndereco : '-');
    $linhas[] = '- O que gosta e o que nao funciona: ' . ($siteFeedback !== '' ? $siteFeedback : '-');
    $linhas[] = '- Quer manter endereco e conteudos: ' . $rotular($siteManter, $mapSimEmParteNao);
    $linhas[] = '';
}

$linhas[] = 'BLOCO 4 — Fecho e consentimento';
$linhas[] = '-------------------------------';
$linhas[] = '- Observacoes finais: ' . ($observacoes !== '' ? $observacoes : '-');
$linhas[] = '- Consentimento explicito confirmado: Sim (' . $dataUtc . ')';
$linhas[] = '- Folha de leads: atualizar estado para "levantamento feito" manualmente.';

$corpoInterno = implode("\n", $linhas);

$headersInterno = implode("\r\n", [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . MOREMI_EMAIL_REMETENTE,
    'Reply-To: ' . MOREMI_EMAIL_REPLY_TO,
]);

$enviadoInterno = @mail($destino, $assuntoInterno, $corpoInterno, $headersInterno);

if (!$enviadoInterno && !$registado) {
    $responder(500, false, 'falha_envio', $idioma);
}

// ---------------------------------------------------------------------------
// Confirmação curta ao cliente (PT ou EN, sem prazos nem preços não publicados)
// ---------------------------------------------------------------------------
if ($idioma === 'en') {
    $assuntoClienteTexto = 'We received your discovery answers — moremi';
    $corpoCliente = implode("\n", [
        'Hello ' . $nome . ',',
        '',
        'We have received your discovery answers at moremi.',
        '',
        'Next step: we will review the details you shared and get in touch by email with the recommended next step — either moving directly to a written proposal or validating the solution first with a Prototype (€130 + VAT launch offer, regular €150 + VAT, paid upfront and deducted from the proposal if you proceed).',
        '',
        'If you would like to add anything in the meantime, simply reply to this email or write to moremi.app@gmail.com.',
        '',
        'Best regards,',
        'moremi',
        'https://moremiweb.com',
    ]);
} else {
    $assuntoClienteTexto = 'Recebemos o seu levantamento — moremi';
    $corpoCliente = implode("\n", [
        'Olá ' . $nome . ',',
        '',
        'Recebemos as suas respostas do levantamento na moremi.',
        '',
        'Próximo passo: vamos analisar os detalhes que partilhou e entraremos em contacto por e-mail com o enquadramento mais adequado — seja avançar diretamente para uma proposta escrita ou validar primeiro a solução com um Protótipo (130 € + IVA em promoção; habitual 150 € + IVA, pago antes e descontado na proposta se adjudicar).',
        '',
        'Se quiser acrescentar algum detalhe entretanto, basta responder a este e-mail ou escrever para moremi.app@gmail.com.',
        '',
        'Cumprimentos,',
        'moremi',
        'https://moremiweb.com',
    ]);
}

$assuntoCliente = function_exists('mb_encode_mimeheader')
    ? mb_encode_mimeheader($assuntoClienteTexto, 'UTF-8', 'B')
    : $assuntoClienteTexto;

$headersCliente = implode("\r\n", [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . MOREMI_EMAIL_REMETENTE,
    'Reply-To: ' . MOREMI_EMAIL_REPLY_TO,
]);

@mail($email, $assuntoCliente, $corpoCliente, $headersCliente);

$responder(200, true, '', $idioma);

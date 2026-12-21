<?php
declare(strict_types=1);

require_once __DIR__ . '/email-config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erro' => 'metodo_nao_permitido']);
    exit;
}

$raw = file_get_contents('php://input', false, null, 0, 16385);
if ($raw === false || strlen($raw) > 16384) {
    http_response_code(413);
    echo json_encode(['ok' => false, 'erro' => 'pedido_demasiado_grande']);
    exit;
}

$contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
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

// Honeypot anti-spam: bots preenchem; devolve sucesso silencioso sem enviar email.
if ($limparLinha($dados['website_confirm'] ?? '', 120) !== '') {
    echo json_encode(['ok' => true]);
    exit;
}

// Rate limit básico por hash de IP (5 pedidos / 15 min) em diretório temporário do sistema.
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$rlFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'moremi-rl-' . hash('sha256', $ip) . '.json';
$agora = time();
$janela = 900;
$tentativas = [];
if (is_file($rlFile)) {
    $lido = json_decode((string) @file_get_contents($rlFile), true);
    if (is_array($lido)) {
        $tentativas = array_values(array_filter($lido, static fn($t) => is_int($t) && ($agora - $t) < $janela));
    }
}
if (count($tentativas) >= 5) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'erro' => 'muitos_pedidos']);
    exit;
}

$idioma = ($dados['idioma'] ?? 'pt') === 'en' ? 'en' : 'pt';
$interessesPermitidos = [
    'nao-sei' => 'Ainda nao sei',
    'site' => 'Criar ou renovar um site',
    'prototipo' => 'Prototipo',
    'aplicacao' => 'Aplicacao a medida',
    'diagnostico' => 'Diagnostico de um site existente',
    'geral' => 'Ainda nao sei',
];
$interesseRaw = $limparLinha($dados['interesse'] ?? 'nao-sei', 32);
$interesse = array_key_exists($interesseRaw, $interessesPermitidos) ? $interesseRaw : 'nao-sei';
$interesseLabel = $interessesPermitidos[$interesse];

$nome = $limparLinha($dados['nome'] ?? '', 120);
$email = $limparLinha($dados['email'] ?? '', 180);
$temEmpresa = ($dados['temEmpresa'] ?? '') === 'sim' ? 'sim' : (($dados['temEmpresa'] ?? '') === 'nao' ? 'nao' : '');
$nomeEmpresa = $temEmpresa === 'sim' ? $limparLinha($dados['nomeEmpresa'] ?? '', 140) : '';
$ramo = $temEmpresa === 'sim' ? $limparLinha($dados['ramo'] ?? '', 140) : '';
$temSite = ($dados['temSite'] ?? '') === 'sim' ? 'sim' : (($dados['temSite'] ?? '') === 'nao' ? 'nao' : '');
$siteAtual = $temSite === 'sim' ? $limparLinha($dados['siteAtual'] ?? '', 250) : '';
$objetivo = $limparBloco($dados['objetivo'] ?? '', 1500);
$outraPresenca = $limparBloco($dados['outraPresenca'] ?? '', 1500);
$comoConheceuRaw = $limparLinha($dados['comoConheceu'] ?? '', 140);
$comoConheceuMapa = [
    'recomendacao' => 'Recomendacao de alguem',
    'pesquisa' => 'Pesquisa no Google',
    'linkedin' => 'LinkedIn',
    'redes-sociais' => 'Outras redes sociais',
    'contacto-direto' => 'Contacto direto ou e-mail',
    'outro' => 'Outro',
];
$comoConheceu = $comoConheceuMapa[$comoConheceuRaw] ?? $comoConheceuRaw;

if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $objetivo === '' || $temEmpresa === '' || $temSite === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erro' => 'campos_invalidos']);
    exit;
}

$tentativas[] = $agora;
@file_put_contents($rlFile, json_encode($tentativas), LOCK_EX);

$registo = [
    'dataUtc' => gmdate('c'),
    'idioma' => $idioma,
    'interesse' => $interesse,
    'nome' => $nome,
    'email' => $email,
    'temEmpresa' => $temEmpresa,
    'nomeEmpresa' => $nomeEmpresa,
    'ramo' => $ramo,
    'temSite' => $temSite,
    'siteAtual' => $siteAtual,
    'objetivo' => $objetivo,
    'outraPresenca' => $outraPresenca,
    'comoConheceu' => $comoConheceu,
];

// Cópia privada opcional fora de public_html (nunca dentro da pasta pública web).
$registado = false;
$docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
if ($docRoot !== false) {
    $pai = dirname($docRoot);
    if ($pai !== '' && is_dir($pai) && is_writable($pai)) {
        $dirPrivado = $pai . DIRECTORY_SEPARATOR . 'moremi-pedidos';
        if (is_dir($dirPrivado) || @mkdir($dirPrivado, 0750, true)) {
            $linha = json_encode($registo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
            $registado = @file_put_contents($dirPrivado . DIRECTORY_SEPARATOR . 'pedidos.jsonl', $linha, FILE_APPEND | LOCK_EX) !== false;
        }
    }
}

$destino = MOREMI_EMAIL_DESTINO;
$assuntoEtiqueta = $interesse === 'prototipo' ? ' (Prototipo)' : '';
$assuntoTexto = sprintf('[moremi %s] Novo pedido de reuniao gratis%s: %s', strtoupper($idioma), $assuntoEtiqueta, $nome);
$assunto = function_exists('mb_encode_mimeheader')
    ? mb_encode_mimeheader($assuntoTexto, 'UTF-8', 'B')
    : $assuntoTexto;

$corpo = implode("\n", [
    'Novo pedido de reuniao gratis (30 minutos)',
    '-----------------------------------------',
    'Data (UTC): ' . $registo['dataUtc'],
    'Idioma: ' . strtoupper($idioma),
    'Assunto / Interesse: ' . $interesseLabel,
    'Nome: ' . $nome,
    'E-mail: ' . $email,
    'Ja tem empresa: ' . ($temEmpresa === 'sim' ? 'Sim' : 'Nao'),
    'Nome da empresa: ' . ($nomeEmpresa !== '' ? $nomeEmpresa : '-'),
    'Ramo de atividade: ' . ($ramo !== '' ? $ramo : '-'),
    'Tem site atualmente: ' . ($temSite === 'sim' ? 'Sim' : 'Nao'),
    'Site atual: ' . ($siteAtual !== '' ? $siteAtual : '-'),
    'O que gostaria de resolver: ' . ($objetivo !== '' ? $objetivo : '-'),
    'Outra presenca online (links): ' . ($outraPresenca !== '' ? $outraPresenca : '-'),
    'Como nos conheceu: ' . ($comoConheceu !== '' ? $comoConheceu : '-'),
]);

$headers = implode("\r\n", [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . MOREMI_EMAIL_REMETENTE,
    'Reply-To: ' . MOREMI_EMAIL_REPLY_TO,
]);

$enviado = @mail($destino, $assunto, $corpo, $headers);

if (!$enviado && !$registado) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'erro' => 'falha_envio']);
    exit;
}

echo json_encode(['ok' => true]);

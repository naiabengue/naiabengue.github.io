<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

const MOREMI_EMAIL_REMETENTE = 'moremi <noreply@naiabengue.com>';
const MOREMI_EMAIL_REPLY_TO = 'moremi.app@gmail.com';
const MOREMI_EMAIL_DESTINO = 'moremi.app@gmail.com, naiabengue@gmail.com';

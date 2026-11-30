<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

// test_email.php - Script de teste de e-mail

use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mime\Email;

require_once __DIR__ . '/vendor/autoload.php';

$dotenv = new \Symfony\Component\Dotenv\Dotenv();
$dotenv->load(__DIR__ . '/.env');

echo "Configurando envio de e-mail de teste.\n";

try {
    $transport = Transport::fromDsn(getenv('MAILER_DSN'));
    $mailer = new Mailer($transport);

    $email = (new Email())
        ->from(getenv('MAILER_FROM_EMAIL'))
        ->to('seu-email-teste@exemplo.com')
        ->subject('Teste de e-mail - WazeBR')
        ->text('Se recebeu este e-mail, o envio está funcionando!');

    $mailer->send($email);
    echo "E-mail enviado com sucesso!\n";
} catch (\Exception $e) {
    echo "ERRO: " . $e->getMessage() . "\n";
}

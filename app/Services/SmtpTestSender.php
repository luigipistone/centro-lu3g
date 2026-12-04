<?php
namespace App\Services;

use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

class SmtpTestSender
{
    public function send(string $mailbox, string $password, string $recipient): string
    {
        $transport = new EsmtpTransport('pro-smtp.lu3g.com', 465, true);
        $transport->setUsername($mailbox);
        $transport->setPassword($password);
        $transport->getStream()->setTimeout(20);
        $email = (new Email())->from($mailbox)->to($recipient)->subject('Prova SMTP Centro - '.$mailbox)
            ->text("Email di prova richiesta da un superadmin del Centro.\n\nControllare SPF, DKIM e DMARC nelle intestazioni originali del messaggio ricevuto.\nL'accettazione SMTP non certifica la consegna o l'arrivo in posta in arrivo.\n\nNessuna password e nessun allegato inclusi.\n");
        try {
            return $transport->send($email)->getMessageId();
        } catch (\Throwable $e) {
            // Never propagate transport debug output: it may contain authentication exchanges.
            throw new \RuntimeException('Esito SMTP non confermato. Nessun reinvio automatico.', (int) $e->getCode());
        }
    }
}

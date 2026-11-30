<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Posta;

use App\Services\PDF\CartaDiStampa;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * «La posta dell'hosting»: il messaggio composto dalla libreria parte con la funzione mail() di PHP, per gli hosting condivisi (Altervista e simili)
 * che chiudono le porte dei server di posta esterni e spengono proc_open, così che né SMTP né Sendmail possono partire.
 *
 * - Il messaggio si divide in intestazioni e corpo; `To` e `Subject` si tolgono dalle intestazioni e vanno a mail() a parte, perché li scrive lei.
 *   Le altre intestazioni restano come le ha scritte la libreria, separate da CRLF.
 * - Nessun quinto parametro (`-f`): la busta resta quella dell'hosting (su Altervista è ignorato).
 * - Il destinatario e l'oggetto non possono contenere un a capo: la libreria li codifica, e se uno restasse il messaggio non parte. Così nessuna
 *   intestazione si aggiunge da un nome o da un oggetto scritti da altri.
 * - Le risposte vanno allo studio (Reply-To con l'email delle impostazioni di stampa), se è un indirizzo e il messaggio non ne ha già una.
 * - La funzione spenta si riconosce da `disable_functions`: su Altervista `function_exists()` risponde sì anche per le funzioni spente.
 * - mail() dice solo se l'hosting ha preso il messaggio, non se è arrivato.
 *
 * La funzione mail() e la lettura di `disable_functions` si possono passare al costruttore: le prove ne passano due finte.
 */
class TrasportoPostaDellHosting extends AbstractTransport
{
    /** Il testo dell'errore, che il registro delle email conserva e {@see ErroreDellaPec::motivo()} riconosce. */
    public const RIFIUTATA = 'mail() returned false: the hosting did not accept the message';

    public const SPENTA = 'mail() is listed in disable_functions';

    /** @var callable(string, string, string, string): bool */
    private $mail;

    /** @var callable(): string */
    private $funzioniSpente;

    public function __construct(?callable $mail = null, ?callable $funzioniSpente = null)
    {
        parent::__construct();
        $this->mail = $mail ?? static fn (string $a, string $oggetto, string $corpo, string $intestazioni): bool => \mail($a, $oggetto, $corpo, $intestazioni);
        $this->funzioniSpente = $funzioniSpente ?? static fn (): string => (string) ini_get('disable_functions');
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if ($message instanceof Email && $message->getReplyTo() === []) {
            $risposta = self::rispostaAlloStudio();
            if ($risposta !== null) {
                $message = (clone $message)->replyTo($risposta);
            }
        }

        return parent::send($message, $envelope);
    }

    protected function doSend(SentMessage $message): void
    {
        if ($this->spenta()) {
            throw new TransportException(self::SPENTA);
        }

        [$intestazioni, $corpo] = self::dividi($message->toString());
        $a = null;
        $oggetto = '';
        $altre = [];
        foreach ($intestazioni as $intestazione) {
            $nome = strtolower(strstr($intestazione, ':', true) ?: '');
            $valore = ltrim(substr($intestazione, strlen($nome) + 1));
            match ($nome) {
                'to' => $a = self::suUnaRiga($valore),
                'subject' => $oggetto = self::suUnaRiga($valore),
                'bcc' => null,
                default => $altre[] = $intestazione,
            };
        }
        if ($a === null || $a === '') {
            throw new TransportException('The message has no "To" header');
        }

        if (! ($this->mail)($a, $oggetto, $corpo, implode("\r\n", $altre))) {
            throw new TransportException(self::RIFIUTATA);
        }
    }

    public function __toString(): string
    {
        return 'phpmail://default';
    }

    private function spenta(): bool
    {
        $spente = array_map(static fn (string $f) => strtolower(trim($f)), explode(',', (string) ($this->funzioniSpente)()));

        return in_array('mail', $spente, true);
    }

    /**
     * Le intestazioni (ognuna con le sue righe di continuazione) e il corpo, separati dalla prima riga vuota.
     *
     * @return array{0: list<string>, 1: string}
     */
    private static function dividi(string $messaggio): array
    {
        $messaggio = str_replace(["\r\n", "\r"], "\n", $messaggio);
        [$testa, $corpo] = array_pad(explode("\n\n", $messaggio, 2), 2, '');
        $intestazioni = [];
        foreach (explode("\n", $testa) as $riga) {
            if ($riga !== '' && ($riga[0] === ' ' || $riga[0] === "\t") && $intestazioni !== []) {
                $intestazioni[array_key_last($intestazioni)] .= "\r\n" . $riga;
            } elseif ($riga !== '') {
                $intestazioni[] = $riga;
            }
        }

        return [$intestazioni, str_replace("\n", "\r\n", $corpo)];
    }

    /** Un valore che va a capo si ricompone su una riga; se dentro resta un a capo o un carattere nullo, il messaggio non parte. */
    private static function suUnaRiga(string $valore): string
    {
        $valore = preg_replace("/\r\n([ \t])/", '$1', $valore);
        if (preg_match('/[\r\n\0]/', $valore) === 1) {
            throw new TransportException('A header contains a line break');
        }

        return $valore;
    }

    private static function rispostaAlloStudio(): ?Address
    {
        try {
            $studio = CartaDiStampa::studio();
        } catch (\Throwable) {
            return null;
        }
        if ($studio['email'] === null || filter_var($studio['email'], FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return new Address($studio['email'], (string) ($studio['nome'] ?? ''));
    }
}

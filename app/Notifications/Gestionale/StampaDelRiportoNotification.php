<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Notifications\Gestionale;

use App\Models\Documento;
use App\Models\Gestionale\RegistroInvio;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Notifications\LocalizedNotification;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\Lettere\EmissioneLettere;
use App\Services\Gestionale\Lettere\TestiLettere;
use App\Services\Gestionale\Ricevute\EmissioneRicevute;
use App\Services\Gestionale\Ricevute\ErroreDiPosta;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * La stampa del riporto per email: un messaggio a un indirizzo, con la pagina della persona in PDF. Segue il disegno del foglio del conguaglio
 * ({@see FoglioConguaglioNotification}): la riga del registro porta un gettone, che è l'identificativo della notifica, e il registro delle email la porta a
 * «inviata» quando il server accetta il messaggio; se parte con errore la riga è «non partita», con l'errore.
 *
 * - **Il PDF** è quello conservato all'invio, sempre lo stesso a ogni tentativo.
 * - **Il testo** è l'oggetto e il testo scritti nella finestra, con i campi riempiti; poi, fuori dal testo che si cambia, la riga con il giorno e l'ora in cui
 *   il foglio è stato preparato (la rata e la scadenza, quando ci sono, sono quelle di quel giorno). La chiusura dice chi scrive: lo studio, amministratore
 *   del condominio. La risposta va all'email dello studio, se c'è nelle impostazioni di stampa.
 * - Senza un server di posta il messaggio non parte.
 */
class StampaDelRiportoNotification extends LocalizedNotification implements ShouldQueue
{
    use Queueable;
    use TestoScrittoDaAltri;

    /** @param  array<int, int>  $invii  la riga del registro che il messaggio porta */
    public function __construct(public array $invii = [])
    {
        parent::__construct();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        if (EmissioneRicevute::senzaServerPosta()) {
            RegistroInvio::whereIn('id', $this->invii ?: [0])->update(['stato' => RegistroInvio::STATO_NON_PARTITA, 'errore' => EmissioneRicevute::NON_PARTITO_SENZA_SERVER]);

            return false;
        }
        $this->invii = RegistroInvio::whereIn('id', $this->invii ?: [0])->where('stato', RegistroInvio::STATO_IN_CODA)->pluck('id')->all();

        return $this->invii !== [];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $riga = RegistroInvio::with('condominio')->findOrFail($this->invii[0]);
        $dati = (array) $riga->dati;
        $testo = self::testo((string) $riga->condominio?->nome, (string) ($dati['persona']['nome'] ?? ''), $dati);
        $messaggio = (new MailMessage)->subject($testo['oggetto'])->greeting($testo['saluto']);
        foreach ($testo['righe'] as $r) {
            $messaggio->line($r);
        }
        $studio = EmissioneLettere::studio();
        if ($studio['email'] !== null && filter_var($studio['email'], FILTER_VALIDATE_EMAIL) !== false) {
            $messaggio->replyTo($studio['email'], $studio['nome']);
        }

        return $messaggio->salutation($testo['chiusura'])
            ->attachData($this->pdfDellaRiga($riga), (string) ($dati['allegato'] ?? 'riporto.pdf'), ['mime' => 'application/pdf']);
    }

    /**
     * Il messaggio: l'oggetto, il saluto, le righe del testo, la riga del giorno in cui il foglio è stato preparato, la chiusura. Il foglio sta nel PDF.
     *
     * @param  array{oggetto?: string, testo?: string, preparata_il?: ?string}  $dati
     * @return array{oggetto: string, saluto: string, righe: list<string>, chiusura: string}
     */
    public static function testo(string $condominio, string $nome, array $dati): array
    {
        $studio = EmissioneLettere::studio();
        // Le righe del testo senza i segni di un blocco di codice (l'accento grave, una riga che comincia con «~~~»): un blocco aperto nel testo
        // prenderebbe la riga fissa, che viene dopo.
        $righe = array_values(array_filter(array_map(fn ($r) => preg_match('/^\s*~~~/u', $r) === 1 ? '' : self::testoComeTesto(str_replace('`', '', $r)),
            explode("\n", (string) ($dati['testo'] ?? ''))), fn ($r) => $r !== ''));

        return [
            'oggetto'  => trim((string) preg_replace('/\s+/u', ' ', (string) ($dati['oggetto'] ?? ''))),
            'saluto'   => trim($nome) !== '' ? 'Gentile ' . self::nomeComeTesto($nome) . ',' : 'Buongiorno,',
            'righe'    => [...$righe, self::rigaDelFoglio((string) ($dati['preparata_il'] ?? ''))],
            'chiusura' => 'Cordiali saluti, ' . self::testoComeTesto(($studio['nome'] !== null ? $studio['nome'] . ', amministratore' : 'l\'amministratore')
                . ' del ' . TestiLettere::condominioConNome($condominio, 'condominio')),
        ];
    }

    /** La riga fissa: quando il foglio è stato preparato, e che la rata e la scadenza, se ci sono, sono di quel giorno. */
    public static function rigaDelFoglio(string $preparataIl): string
    {
        return 'Il foglio in allegato è stato preparato il ' . $preparataIl . ': la rata e la scadenza, se ci sono, sono quelle di quel giorno.';
    }

    /** Il PDF conservato all'invio: lo stesso a ogni tentativo. */
    private function pdfDellaRiga(RegistroInvio $riga): string
    {
        $documento = isset($riga->dati['documento_id']) ? Documento::find((int) $riga->dati['documento_id']) : null;
        $contenuto = $documento === null ? null : app(ArchivioDocumenti::class)->leggi($documento->path);
        if ($contenuto === null) {
            throw new \RuntimeException('Il PDF conservato della stampa del riporto non si trova sul disco dei documenti.');
        }

        return $contenuto;
    }

    public function failed(\Throwable $e): void
    {
        RegistroInvio::whereIn('id', $this->invii ?: [0])->where('stato', RegistroInvio::STATO_IN_CODA)->update([
            'stato'  => RegistroInvio::STATO_NON_PARTITA,
            'errore' => ErroreDiPosta::daEccezione($e),
        ]);
    }
}

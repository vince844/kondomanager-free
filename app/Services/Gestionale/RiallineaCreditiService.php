<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Helpers\DateHelper;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Exceptions\Gestionale\ContoPassateGestioniMancanteException;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Immobile;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Riparto\DettaglioRiparto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Il riallineamento dei crediti che la 1.9 e la 1.10 possono aver scritto male (decisioni 75.1 e 76.1, voce P9 della
 * 1.11.0-beta.49): il comando `kondomanager:riallinea-crediti` e la card «Crediti da riallineare» della pagina «Incassi rate».
 * Il rilevamento è per posizione, non per versione: trova anche i dati delle beta della 1.11 che avevano lo stesso prelievo e lo
 * stesso salto nell'emissione.
 * Sul modello di `RiallineaFondiService` (1.10.0-beta.19): rilevamento in sola lettura, anteprima, conferma esplicita, solo
 * scritture in aggiunta. Mai una migrazione dati automatica sul libro giornale: correggere è una decisione dell'amministratore.
 *
 * Che cosa scrive, e solo questo (76.1):
 * - **la rettifica di DC1**: una compensazione che ha preso il credito riportato da una quota a credito ancora senza scrittura e
 *   lo ha prelevato da «Crediti verso condomini», dove l'emissione non l'aveva mai scritto. La si riconosce dalla posizione, non
 *   dalla storia: la quota è ancora senza scrittura e su «Crediti» resta, per la sua persona, rata e unità, un netto aperto fra
 *   la compensazione e le sue rettifiche. AVERE «Crediti verso condomini» / DARE «Passate gestioni», a nome della persona, nella
 *   data e nell'esercizio della compensazione, **figlia della compensazione**: lo storno dell'incasso la rovescia insieme a lei
 *   (`StornoIncassoRateAction`, contrasto 3 del progetto);
 * - **la quota a credito rimasta fuori da una rata mista** già a giornale (DC2-b), con le regole dell'emissione nuova
 *   (`RataQuote::scritturaDiEmissione`, il credito già uscito letto dal giornale): una scrittura d'emissione legata alla quota,
 *   nella data, nell'esercizio e nella gestione dell'emissione che la rata ha già. Se l'emissione si annulla, se ne va con lei.
 *
 * Che cosa non scrive: le rate di soli crediti che la 1.9 e la 1.10 hanno segnato «emesse» senza righe le elenca (`da_emettere`,
 * con il collegamento alla pagina del piano) e le emette l'amministratore, con la data e l'avviso che sceglie lui (76.1); solo
 * quelle che l'emissione porterebbe davvero a giornale (rilievo LDA-3 della Fase 1-bis).
 * Restano come sono, e lo si dice (`restano`): le scritture in un esercizio chiuso (un bilancio chiuso non si tocca); le quote a
 * credito, o a zero, senza il dettaglio del calcolo (piani della 1.7.x: non si indovina quanta parte è spesa e quanta credito,
 * decisione 76.3, ritoccata l'11/10/2026: l'emissione le ferma da sole); le rate «emesse» senza righe che l'emissione non
 * porterebbe a giornale, perché il loro credito è già uscito tutto; la quota a credito rimasta fuori con una spesa ad personam che lo
 * storno della fattura o una nota di credito delle versioni di prima hanno già tolto dall'unità (Coda 313, decisione 160, limite L1:
 * `RataQuote::quoteFuoriConSpesaTolta`). La card le mostra in sola lettura, anche quando sono le sole
 * voci (rilievo LDA-8). Restano fuori in silenzio le quote gemelle (decisione 25, dati delle sole beta della 1.11) e la rata
 * «emessa» senza righe che un passaggio della .41 ha preso nel conguaglio (W1, 75.2: la ferma l'emissione).
 *
 * Una compensazione è DC1 solo per la parte riportata del credito (rilievo K2): la spesa negativa delle entrate dell'anno sta fra
 * i crediti verso condomini, e prelevata da lì era giusta anche con la 1.10.
 *
 * - **la chiusura dell'anticipazione ad personam** delle emissioni già scritte con la spesa di una sola unità addebitata due volte
 *   (Coda 313, `ad_personam`, per rata e unità): DARE «Gestione rate», AVERE «Crediti verso condomini» con l'unità e la rata, senza
 *   persona, figlia dell'emissione (l'annullamento dell'emissione la porta via). Nell'esercizio dell'emissione, alla sua data, se è
 *   aperto; se è chiuso, nell'esercizio aperto che contiene la data di oggi, con la data di oggi e la nota che dice da quale esercizio
 *   viene (decisioni 734 (2) e 736: l'esercizio chiuso non si riscrive). Senza un esercizio aperto alla data di oggi la voce resta
 *   elencata, con il perché. Il debito di nessun condòmino cambia: la rettifica non ha persona.
 *
 * Che cosa elenca soltanto: i piani senza il registro del riparto per i quali la cifra della spesa ad personam addebitata due volte
 * non si può calcolare (`ad_personam_non_calcolabili`).
 */
class RiallineaCreditiService
{
    /**
     * Nella causale delle scritture del comando: le riconoscono lo storno (la famiglia) e l'estratto conto (che le tiene fuori).
     * Resta nel libro giornale per sempre, quindi dice la versione senza la beta (Vincenzo, 11/10/2026). Non si cambia più: una
     * scrittura con il marcatore vecchio non verrebbe più riconosciuta.
     */
    public const MARCATORE = 'Riallineamento crediti (1.11)';

    /**
     * Sola lettura.
     *
     * @return array{
     *     compensazioni: list<array{scrittura_id: int, protocollo: ?string, data: ?string, quota_id: int, rata_id: int, numero_rata: int, anagrafica_id: int, persona: string, immobile_id: ?int, importo: int, importo_formattato: string}>,
     *     rate: list<array<string, mixed>>,
     *     da_emettere: list<array{rata_id: int, numero_rata: int, piano: string, url: string}>,
     *     restano: list<array{rata_id?: int, scrittura_id?: int, motivo: string}>,
     *     ad_personam: list<array{rata_id: int, numero_rata: int, piano_id: int, piano: string, immobile_id: int, unita: string, data: ?string, esercizio: ?string, esercizio_aperto: bool, importo: int, importo_formattato: string, azione: 'scrivi'|'resta', nell_esercizio: ?string, data_rettifica: ?string, motivo: ?string}>,
     *     ad_personam_non_calcolabili: list<array{piano_id: int, piano: string, motivo: string}>
     * }
     */
    public function rileva(Condominio $condominio): array
    {
        [$compensazioni, $restanoC] = $this->compensazioni($condominio);
        $inArrivo = [];
        foreach ($compensazioni as $c) {
            $chiave = $c['rata_id'] . '|' . $c['anagrafica_id'] . '|' . ($c['immobile_id'] ?? '');
            $inArrivo[$chiave] = ($inArrivo[$chiave] ?? 0) + $c['importo'];
        }
        [$rate, $daEmettere, $restanoR] = $this->rate($condominio, $inArrivo);
        [$adPersonam, $nonCalcolabili] = $this->adPersonam($condominio);

        return ['compensazioni' => $compensazioni, 'rate' => $rate, 'da_emettere' => $daEmettere, 'restano' => [...$restanoC, ...$restanoR],
            'ad_personam' => $adPersonam, 'ad_personam_non_calcolabili' => $nonCalcolabili];
    }

    /**
     * Niente da scrivere, niente da emettere e niente da dire: la card non compare. Le voci che restano come sono la tengono accesa,
     * in sola lettura (rilievo LDA-8 della Fase 1-bis e 76.3 ritoccata): che un credito resti com'è in un bilancio chiuso, o che una
     * quota della 1.7.x sia rimasta fuori dall'emissione, lo deve dire la pagina, non solo il terminale. Così le emissioni con la
     * spesa ad personam addebitata due volte e i piani per cui non si può calcolare (Coda 313).
     */
    public function vuoto(array $rilevato): bool
    {
        return $this->daScrivere($rilevato) === 0 && $rilevato['da_emettere'] === [] && $rilevato['restano'] === []
            && ($rilevato['ad_personam'] ?? []) === [] && ($rilevato['ad_personam_non_calcolabili'] ?? []) === [];
    }

    /** Quante scritture il comando scriverebbe adesso. */
    public function daScrivere(array $rilevato): int
    {
        return count($rilevato['compensazioni']) + collect($rilevato['rate'])->where('azione', 'scrivi')->count()
            + collect($rilevato['ad_personam'] ?? [])->where('azione', 'scrivi')->count();
    }

    /**
     * Scrive, ogni voce nella sua transazione, rileggendo lo stato sotto blocco: prima le rettifiche di DC1, poi le quote delle rate
     * miste (il credito già uscito si legge dopo le rettifiche). Senza il conto «Passate gestioni» non scrive niente.
     *
     * Per ultime le chiusure dell'anticipazione ad personam (Coda 313), ognuna riletta sotto blocco: le chiusure già scritte, anche
     * quelle delle quote rimaste fuori appena portate a giornale, si sottraggono, così una seconda conferma non scrive niente. In
     * `ad_personam` tornano le voci che restano come sono (`azione` «resta»), perché la conferma lo dica.
     *
     * @return array{rettifiche: list<string>, emissioni: list<string>, chiusure: list<string>, restano: list<array<string, mixed>>, ad_personam: list<array<string, mixed>>, ad_personam_non_calcolabili: list<array<string, mixed>>}
     *
     * @throws ContoPassateGestioniMancanteException
     */
    public function esegui(Condominio $condominio, ?int $utenteId = null): array
    {
        // Decisione 548 e P11 del registro delle modifiche: una riga sola per condominio, dalla pagina e dal terminale, con l'autore del contesto.
        return RegistroModifiche::durantePiuTransazioni(GestiDelRegistro::riallineamento($condominio, 'i crediti'), fn () => $this->riallinea($condominio, $utenteId));
    }

    /** @return array<string, mixed> */
    private function riallinea(Condominio $condominio, ?int $utenteId): array
    {
        $rilevato = $this->rileva($condominio);
        $fatto = ['rettifiche' => [], 'emissioni' => [], 'chiusure' => [], 'restano' => $rilevato['restano'],
            'ad_personam' => array_values(array_filter($rilevato['ad_personam'], fn (array $v) => $v['azione'] !== 'scrivi')),
            'ad_personam_non_calcolabili' => $rilevato['ad_personam_non_calcolabili']];
        if ($this->daScrivere($rilevato) === 0) {
            return $fatto;
        }

        $crediti = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'crediti_condomini')->firstOrFail();
        $passate = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'passate_gestioni')->whereNull('deleted_at')->first();
        // «Passate gestioni» serve alle rettifiche delle compensazioni e alle quote rimaste fuori; le chiusure ad personam non la toccano.
        if ($passate === null && ($rilevato['compensazioni'] !== [] || collect($rilevato['rate'])->where('azione', 'scrivi')->isNotEmpty())) {
            throw new ContoPassateGestioniMancanteException();
        }
        $gestioneRate = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'gestione_rate')->first();

        // L'incasso padre di ogni compensazione, letto fuori dalle transazioni: dentro, la prima lettura deve essere il blocco.
        $padri = ScritturaContabile::whereIn('id', collect($rilevato['compensazioni'])->pluck('scrittura_id'))->pluck('scrittura_padre_id', 'id');

        foreach ($rilevato['compensazioni'] as $voce) {
            DB::transaction(function () use ($voce, $condominio, $crediti, $passate, $utenteId, $padri, &$fatto) {
                // Prima l'incasso padre, la riga che blocca anche lo storno (`StornoIncassoRateAction`), poi la compensazione: così
                // riallineamento e storno dello stesso incasso si mettono in fila (rilievo S2 della Fase 1-bis). Bloccata solo la
                // compensazione, lo storno poteva leggere la famiglia senza la rettifica appena scritta e lasciarla senza specchio.
                // Il blocco è la prima lettura della transazione: su MySQL l'istantanea delle letture semplici nasce alla prima
                // lettura senza blocco, e nata prima del blocco non vedrebbe lo storno appena confermato.
                $padreId = $padri[$voce['scrittura_id']] ?? null;
                // B9 (1.13.0-beta.2): stornato anche con l'originale «registrata» in un anno approvato o bloccato (decisione 1081): si salta, come l'annullata,
                // invece di arrivare alla guardia dell'anno chiuso.
                if ($padreId !== null && ScritturaContabile::whereKey($padreId)->lockForUpdate()->exists() && \App\Actions\Gestionale\Movimenti\StornoIncassoRateAction::giaStornata((int) $padreId)) {
                    return;
                }
                $compensazione = ScritturaContabile::whereKey($voce['scrittura_id'])->lockForUpdate()->firstOrFail();
                if (\App\Actions\Gestionale\Movimenti\StornoIncassoRateAction::giaStornata((int) $compensazione->id)) {
                    return;
                }
                [$ancora] = $this->compensazioni($condominio);
                $ancora = collect($ancora)->first(fn (array $x) => $x['scrittura_id'] === $voce['scrittura_id'] && $x['quota_id'] === $voce['quota_id']);
                if ($ancora === null) {
                    return;
                }
                $rettifica = ScritturaContabile::create([
                    'condominio_id'      => $condominio->id,
                    'esercizio_id'       => $compensazione->esercizio_id,
                    'gestione_id'        => $compensazione->gestione_id,
                    'scrittura_padre_id' => $compensazione->id,
                    'data_registrazione' => DateHelper::oggiUtente(),
                    'data_competenza'    => $compensazione->data_competenza->toDateString(),
                    'causale'            => self::MARCATORE . " — rettifica prot. {$compensazione->numero_protocollo}",
                    'tipo_movimento'     => 'rettifica',
                    'stato'              => 'registrata',
                    'created_by'         => $utenteId,
                    'note'               => 'Il credito usato era riportato da un esercizio precedente e non era ancora a giornale: esce da «Passate gestioni», non da «Crediti verso condomini».',
                ]);
                foreach ([[$crediti, 'avere'], [$passate, 'dare']] as [$conto, $verso]) {
                    $rettifica->righe()->create([
                        'conto_contabile_id' => $conto->id,
                        'anagrafica_id'      => $ancora['anagrafica_id'],
                        'rata_id'            => $ancora['rata_id'],
                        'immobile_id'        => $ancora['immobile_id'],
                        'tipo_riga'          => $verso,
                        'importo'            => $ancora['importo'],
                        'note'               => 'Riallineamento del credito riportato usato in compensazione',
                    ]);
                }
                DoubleEntryValidator::validateOrFail($rettifica->id);
                $fatto['rettifiche'][] = (string) $rettifica->numero_protocollo;
            });
        }

        foreach ($rilevato['rate'] as $voce) {
            if ($voce['azione'] !== 'scrivi') {
                continue;
            }
            DB::transaction(function () use ($voce, $condominio, $crediti, $passate, $gestioneRate, $utenteId, &$fatto) {
                DB::table('rate_quote')->where('rata_id', $voce['rata_id'])->lockForUpdate()->pluck('id');
                $rata = Rata::with('rateQuote')->findOrFail($voce['rata_id']);
                $quote = $rata->rateQuote->whereIn('id', $voce['quote'])->whereNull('scrittura_contabile_id')->values();
                // Coda 313 (decisione 160, limite L1): riletto sotto blocco, dopo le scritture delle voci di prima sulla stessa unità.
                $tolte = RataQuote::quoteFuoriConSpesaTolta($rata, $quote, (int) $passate->id);
                foreach ($tolte as $motivo) {
                    $fatto['restano'][] = ['rata_id' => (int) $rata->id, 'motivo' => $motivo];
                }
                $quote = $quote->reject(fn (RataQuote $q) => isset($tolte[(int) $q->id]))->values();
                // Ricalcolate qui, dopo le rettifiche: il credito già uscito da «Passate gestioni» è cambiato.
                $perQuota = array_filter(RataQuote::scritturaDiEmissione($quote, (int) $passate->id), fn (array $x) => self::daPortare($x));
                if ($perQuota === []) {
                    return;
                }
                $emissione = ScritturaContabile::create([
                    'condominio_id'      => $condominio->id,
                    'esercizio_id'       => $voce['esercizio_id'],
                    'gestione_id'        => $voce['gestione_id'],
                    'data_registrazione' => DateHelper::oggiUtente(),
                    'data_competenza'    => $voce['data'],
                    'causale'            => self::MARCATORE . ' — emissione ' . $rata->descrizione,
                    'tipo_movimento'     => 'emissione_rata',
                    'stato'              => 'registrata',
                    'created_by'         => $utenteId,
                    // La nota resta nel libro giornale per sempre: niente versione, che invecchia il giorno dopo la stabile.
                    'note'               => 'La quota a credito era rimasta fuori dall\'emissione della sua rata: va a giornale con la spesa e il credito riportato, come la scrive oggi l\'emissione.',
                ]);
                $gestione = 0;
                $pregresso = 0;
                foreach ($quote as $quota) {
                    if (! isset($perQuota[(int) $quota->id])) {
                        continue;
                    }
                    foreach ($perQuota[(int) $quota->id]['righe'] as $i => [$verso, $importo]) {
                        $emissione->righe()->create([
                            'conto_contabile_id' => $crediti->id,
                            'anagrafica_id'      => $quota->anagrafica_id,
                            'immobile_id'        => $quota->immobile_id,
                            'rata_id'            => $rata->id,
                            'tipo_riga'          => $verso,
                            'importo'            => $importo,
                            'note'               => $quota->notaDiEmissione($i, $verso, (string) $rata->descrizione),
                        ]);
                    }
                    $quota->update(['scrittura_contabile_id' => $emissione->id]);
                    $gestione += $perQuota[(int) $quota->id]['gestione'];
                    $pregresso += $perQuota[(int) $quota->id]['pregresso'];
                }
                foreach ([[$gestioneRate, $gestione, 'Totale emissione ' . $rata->descrizione], [$passate, $pregresso, 'Riporto esercizi precedenti — ' . $rata->descrizione]] as [$conto, $totale, $nota]) {
                    if ($totale === 0) {
                        continue;
                    }
                    $emissione->righe()->create(['conto_contabile_id' => $conto->id, 'tipo_riga' => $totale > 0 ? 'avere' : 'dare', 'importo' => abs($totale), 'note' => $nota]);
                }
                // Coda 313: la parte ad personam della quota chiude l'anticipazione della fattura, come nell'emissione (una riga per
                // unità, con la rata e senza persona), invece di andare su «Gestione rate».
                foreach (RataQuote::righeDiChiusura($perQuota, $quote, (int) $crediti->id, (int) $rata->id, (string) $rata->descrizione) as $riga) {
                    $emissione->righe()->create($riga);
                }
                DoubleEntryValidator::validateOrFail($emissione->id);
                $fatto['emissioni'][] = (string) $emissione->numero_protocollo;
            });
        }

        foreach ($rilevato['ad_personam'] as $voce) {
            if ($voce['azione'] !== 'scrivi') {
                continue;
            }
            DB::transaction(function () use ($voce, $condominio, $crediti, $gestioneRate, $utenteId, &$fatto) {
                // Come per le quote rimaste fuori: prima il blocco sulle quote della rata, poi la cifra riletta (le chiusure scritte nel
                // frattempo, anche dal passo di sopra, si sottraggono).
                DB::table('rate_quote')->where('rata_id', $voce['rata_id'])->lockForUpdate()->pluck('id');
                [$ancora] = $this->adPersonam($condominio, (int) $voce['piano_id']);
                $ancora = collect($ancora)->first(fn (array $x) => $x['rata_id'] === $voce['rata_id'] && $x['immobile_id'] === $voce['immobile_id'] && $x['azione'] === 'scrivi');
                if ($ancora === null) {
                    return;
                }
                if ($gestioneRate === null) {
                    $fatto['restano'][] = ['rata_id' => (int) $voce['rata_id'], 'motivo' => 'manca il conto «Gestione rate» del condominio: la spesa ad personam addebitata due volte sulla rata '
                        . $voce['numero_rata'] . ' non si può chiudere'];

                    return;
                }
                $rettifica = ScritturaContabile::create([
                    'condominio_id'      => $condominio->id,
                    'esercizio_id'       => $ancora['esercizio_id_rettifica'],
                    'gestione_id'        => $ancora['gestione_id_rettifica'],
                    'scrittura_padre_id' => $ancora['emissione_id'],
                    'data_registrazione' => DateHelper::oggiUtente(),
                    'data_competenza'    => $ancora['data_competenza_rettifica'],
                    'causale'            => self::MARCATORE . " — chiusura anticipazione ad personam, rata {$ancora['numero_rata']} ({$ancora['piano']})",
                    // Figlia dell'emissione e dello stesso tipo: l'annullamento dell'emissione la porta via con sé, e la nuova emissione
                    // scrive la chiusura una volta sola.
                    'tipo_movimento'     => 'emissione_rata',
                    'stato'              => 'registrata',
                    'created_by'         => $utenteId,
                    'note'               => self::notaDellaChiusura($ancora),
                ]);
                $descrizione = (string) Rata::whereKey($ancora['rata_id'])->value('descrizione');
                $rettifica->righe()->create(['conto_contabile_id' => $gestioneRate->id, 'tipo_riga' => 'dare', 'importo' => $ancora['importo'],
                    'note' => 'Spesa ad personam tolta dalle entrate — ' . $descrizione]);
                $rettifica->righe()->create(['conto_contabile_id' => $crediti->id, 'immobile_id' => $ancora['immobile_id'], 'rata_id' => $ancora['rata_id'],
                    'tipo_riga' => 'avere', 'importo' => $ancora['importo'], 'note' => RataQuote::NOTA_CHIUSURA_ANTICIPAZIONE . $descrizione]);
                DoubleEntryValidator::validateOrFail($rettifica->id);
                $fatto['chiusure'][] = (string) $rettifica->numero_protocollo;
            });
        }

        return $fatto;
    }

    /**
     * La nota della chiusura dell'anticipazione ad personam: la cifra, l'unità, la rata e il piano, e, se l'emissione è in un esercizio
     * chiuso, da quale esercizio viene e perché si scrive in quello aperto (decisione 734 (2)). Resta nel libro giornale per sempre.
     *
     * @param array<string, mixed> $voce
     */
    private static function notaDellaChiusura(array $voce): string
    {
        $nota = sprintf('La spesa ad personam di %s su %s era stata chiesta due volte dall\'emissione della rata %d del piano «%s» (la fattura l\'aveva già scritta '
            . 'su «Crediti verso condomini» con l\'unità): si chiude l\'anticipazione e si toglie dalle entrate di «Gestione rate». Il debito dei condòmini non cambia.',
            $voce['importo_formattato'], $voce['unita'], $voce['numero_rata'], $voce['piano']);
        if (! $voce['esercizio_aperto']) {
            $nota .= sprintf(' Viene dall\'esercizio «%s», chiuso: la correzione si scrive in questo esercizio, con la data di oggi, e l\'esercizio chiuso resta com\'è.', $voce['esercizio'] ?? '—');
        }

        return $nota;
    }

    /**
     * DC1: per ogni coppia (compensazione, quota a credito ancora senza scrittura) il netto che resta aperto su «Crediti verso
     * condomini» per la persona, la rata e l'unità della quota, sommando la compensazione e le sue rettifiche (lo storno, una
     * rettifica già fatta). Una quota strapagata (importo positivo) non c'entra: quel credito è denaro entrato e scritto su
     * «Crediti» dall'incasso, e il prelievo da lì è giusto. Neanche la spesa negativa delle entrate dell'anno (rilievo K2 della
     * Fase 1-bis): sta fra i crediti verso condomini. DC1 è solo il riporto a credito della quota, e la rettifica è al più il
     * riporto non ancora uscito da «Passate gestioni», contato una volta sola fra le compensazioni della stessa quota.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} [da scrivere, restano]
     */
    private function compensazioni(Condominio $condominio): array
    {
        $crediti = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'crediti_condomini')->value('id');
        if (! $crediti) {
            return [[], []];
        }
        $coppie = DB::table('quota_scrittura as qs')
            ->join('scritture_contabili as s', 's.id', '=', 'qs.scrittura_contabile_id')
            ->join('rate_quote as q', 'q.id', '=', 'qs.rate_quota_id')
            ->join('rate as r', 'r.id', '=', 'q.rata_id')
            ->leftJoin('anagrafiche as a', 'a.id', '=', 'q.anagrafica_id')
            ->where('s.condominio_id', $condominio->id)->where('s.tipo_movimento', 'storno_credito')->whereNull('s.deleted_at')
            ->where('q.importo', '<', 0)->whereNull('q.scrittura_contabile_id')
            ->select('s.id as s_id', 's.numero_protocollo', 's.data_competenza', 's.esercizio_id', 'q.id as q_id', 'q.rata_id', 'r.numero_rata',
                'q.anagrafica_id', 'a.nome as persona', 'q.immobile_id')
            ->distinct()->orderBy('s.id')->orderBy('q.id')->get();

        $passate = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'passate_gestioni')->whereNull('deleted_at')->value('id');
        $esito = [];
        $restano = [];
        $riportoDaRettificare = [];
        foreach ($coppie as $c) {
            $immobileId = $c->immobile_id === null ? null : (int) $c->immobile_id;
            if (self::gemelle((int) $c->rata_id, (int) $c->anagrafica_id, $immobileId) > 1) {
                continue; // decisione 25: due quote della stessa persona sulla stessa rata e unità, dati delle sole beta 1.11
            }
            if (! array_key_exists((int) $c->q_id, $riportoDaRettificare)) {
                $quota = RataQuote::find((int) $c->q_id);
                $riporto = $quota === null ? 0 : $quota->componenti()['riporto'];
                $riportoDaRettificare[(int) $c->q_id] = $riporto >= 0 ? 0
                    : max(0, -$riporto - ($passate ? $quota->creditoUscitoDaPassate((int) $passate) : 0));
            }
            $ids = DB::table('scritture_contabili')->where('scrittura_padre_id', $c->s_id)->where('tipo_movimento', 'rettifica')->whereNull('deleted_at')
                ->pluck('id')->push($c->s_id)->all();
            $netto = (int) DB::table('righe_scritture')->whereIn('scrittura_id', $ids)->where('conto_contabile_id', $crediti)
                ->where('rata_id', $c->rata_id)->where('anagrafica_id', $c->anagrafica_id)
                ->where(fn ($w) => $immobileId === null ? $w->whereNull('immobile_id') : $w->where('immobile_id', $immobileId))
                ->selectRaw("COALESCE(SUM(CASE WHEN tipo_riga = 'dare' THEN importo ELSE -importo END), 0) as n")->value('n');
            $netto = min($netto, $riportoDaRettificare[(int) $c->q_id]);
            if ($netto <= 0) {
                continue;
            }
            $riportoDaRettificare[(int) $c->q_id] -= $netto;
            $voce = [
                'scrittura_id'       => (int) $c->s_id,
                'protocollo'         => $c->numero_protocollo,
                'data'               => $c->data_competenza ? \Illuminate\Support\Carbon::parse($c->data_competenza)->format('d/m/Y') : null,
                'quota_id'           => (int) $c->q_id,
                'rata_id'            => (int) $c->rata_id,
                'numero_rata'        => (int) $c->numero_rata,
                'anagrafica_id'      => (int) $c->anagrafica_id,
                'persona'            => (string) $c->persona,
                'immobile_id'        => $immobileId,
                'importo'            => $netto,
                'importo_formattato' => MoneyHelper::format($netto),
            ];
            // G23 (1.13.0-beta.2): nel terminato si scrive come nell'in corso; restano le compensazioni di un anno approvato o bloccato.
            $statoDellaCompensazione = DB::table('esercizi')->where('id', $c->esercizio_id)->value('stato');
            if (! \App\Models\Esercizio::statoScrivibile($statoDellaCompensazione)) {
                $restano[] = ['scrittura_id' => (int) $c->s_id, 'motivo' => "la compensazione prot. {$c->numero_protocollo} di {$voce['persona']} ({$voce['importo_formattato']} sulla rata {$voce['numero_rata']}) è in un esercizio {$statoDellaCompensazione}"];

                continue;
            }
            $esito[] = $voce;
        }

        return [$esito, $restano];
    }

    /**
     * DC2-b e le rate «emesse» senza righe. Una rata a giornale (almeno una quota ha la scrittura: si guarda il giornale, non lo
     * stato) con una quota a credito, o a zero, ancora fuori: la quota si scrive nell'emissione che la rata ha già. Una rata
     * «emessa» senza nessuna scrittura e fatta di sole quote a credito: la elenca la card, la emette l'amministratore — se
     * l'emissione la porterebbe a giornale (rilievo LDA-3 della Fase 1-bis). Non la porterebbe se ha solo quote senza il dettaglio
     * del calcolo, che l'emissione ferma, o se il suo credito è già uscito tutto (le rettifiche di DC1 in arrivo comprese): allora
     * resta com'è, e la card lo dice. Una quota a credito, o a zero, senza il dettaglio (1.7.x) resta com'è in tutti e due i casi.
     *
     * @param array<string, int> $inArrivo il credito che le rettifiche di DC1 faranno uscire da «Passate gestioni», per persona, rata e unità
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>} [rate, da emettere, restano]
     */
    private function rate(Condominio $condominio, array $inArrivo): array
    {
        $rate = Rata::where(fn ($w) => $w->where('stato', 'emessa')->orWhereExists(Rata::aGiornale('rate.id')))
            ->whereHas('pianoRate', fn ($p) => $p->where('condominio_id', $condominio->id))
            ->whereHas('rateQuote', fn ($q) => $q->whereNull('scrittura_contabile_id')->where('importo', '<=', 0))
            ->with(['rateQuote.anagrafica:id,nome', 'pianoRate'])->orderBy('id')->get();
        $passate = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'passate_gestioni')->whereNull('deleted_at')->value('id');

        $esito = [];
        $daEmettere = [];
        $restano = [];
        foreach ($rate as $rata) {
            $aGiornale = $rata->rateQuote->whereNotNull('scrittura_contabile_id');
            $fuori = $rata->rateQuote->filter(fn (RataQuote $q) => $q->scrittura_contabile_id === null && (int) $q->importo <= 0)
                ->reject(fn (RataQuote $q) => self::gemelle((int) $q->rata_id, (int) $q->anagrafica_id, $q->immobile_id === null ? null : (int) $q->immobile_id) > 1)
                ->values();

            // Rilievo K6: anche una quota a zero senza il dettaglio (un credito pari alla spesa: la 1.7.0 non creava quote vuote).
            $senzaDettaglio = $fuori->filter(fn (RataQuote $q) => $q->fermaSenzaDettaglio());
            // Giro stretto sulle correzioni della Fase 1-bis: la quota a zero non ha un credito da usare (LT-3 e G3), e il motivo dice la
            // strada (LT-6), il ricalcolo; emettere la rata non la porta a giornale.
            foreach ($senzaDettaglio as $q) {
                $restano[] = ['rata_id' => (int) $rata->id, 'motivo' => sprintf('la quota %s di %s sulla rata %d (%s) non ha il dettaglio del calcolo (piano generato prima della 1.8.0): non si sa quanta parte è spesa e quanta credito riportato, e resta fuori dal giornale %s; per portarla a giornale si ricalcola il piano, come dice la guida della pagina del piano: emettere la rata non basta',
                    (int) $q->importo === 0 ? 'a zero' : 'a credito', $q->anagrafica?->nome ?? 'una persona', $rata->numero_rata, $rata->pianoRate?->nome ?? 'piano',
                    (int) $q->importo === 0
                        ? 'insieme alla spesa che il credito riportato paga per intero (non c\'è un credito da usare né da rimborsare)'
                        : 'con il suo credito, da usare o rimborsare')];
            }
            $conDettaglio = $fuori->filter(fn (RataQuote $q) => $q->componenti()['dettaglio'])->values();
            $calcolo = $this->conIlCreditoInArrivo($conDettaglio, $passate === null ? null : (int) $passate, $inArrivo);
            $daScrivere = $conDettaglio->filter(fn (RataQuote $q) => isset($calcolo[(int) $q->id]) && self::daPortare($calcolo[(int) $q->id]))->values();

            if ($aGiornale->isNotEmpty()) {
                if ($daScrivere->isEmpty()) {
                    continue;
                }
                // Coda 313 (decisione 160, limite L1): la quota con una spesa ad personam che lo storno della fattura o una nota di credito,
                // passati con le versioni di prima, hanno già tolto dall'unità resta fuori, e la card dice perché e la strada.
                $tolte = RataQuote::quoteFuoriConSpesaTolta($rata, $daScrivere, $passate === null ? null : (int) $passate);
                foreach ($tolte as $motivo) {
                    $restano[] = ['rata_id' => (int) $rata->id, 'motivo' => $motivo];
                }
                $daScrivere = $daScrivere->reject(fn (RataQuote $q) => isset($tolte[(int) $q->id]))->values();
                if ($daScrivere->isEmpty()) {
                    continue;
                }
                $sorella = ScritturaContabile::find($aGiornale->first()->scrittura_contabile_id);
                $voce = [
                    'forma'       => 'mista',
                    'rata_id'     => (int) $rata->id,
                    'numero_rata' => (int) $rata->numero_rata,
                    'piano'       => (string) $rata->pianoRate?->nome,
                    'quote'       => $daScrivere->pluck('id')->map(fn ($id) => (int) $id)->all(),
                    // Le righe che il comando scriverebbe per la persona: la spesa (DARE), negativa se è una quota delle entrate
                    // dell'anno (una voce di tipo «entrata», rilievo K2: la sua riga in AVERE), e il credito riportato (AVERE).
                    'persone'     => $daScrivere->map(function (RataQuote $q) use ($calcolo) {
                        $righe = collect($calcolo[(int) $q->id]['righe']);
                        $entrate = max(0, -$q->componenti()['spesa']);

                        $adPersonam = (int) ($calcolo[(int) $q->id]['anticipazione'] ?? 0);

                        return [
                            'nome'    => (string) $q->anagrafica?->nome,
                            'spesa'   => (int) $righe->where(0, 'dare')->sum(1) - $entrate,
                            'credito' => (int) $righe->where(0, 'avere')->sum(1) - $entrate,
                        ] + ($adPersonam > 0 && $righe->isEmpty()
                            // La parte ad personam che la scrittura chiude sull'unità: l'unica cifra di una quota a zero (Coda 426).
                            ? ['ad_personam' => $adPersonam] : []);
                    })->all(),
                ];
                // G24 (1.13.0-beta.2): nel terminato si scrive, con la stessa rata e la stessa data della sorella.
                if (! \App\Models\Esercizio::statoScrivibile($sorella?->esercizio?->stato)) {
                    $restano[] = ['rata_id' => (int) $rata->id, 'motivo' => "la rata {$rata->numero_rata} ({$voce['piano']}) è emessa in un esercizio ".($sorella?->esercizio?->stato ?? 'chiuso alla scrittura')];
                    $esito[] = $voce + ['azione' => 'esercizio_chiuso'];

                    continue;
                }
                $esito[] = $voce + ['azione' => 'scrivi', 'esercizio_id' => (int) $sorella->esercizio_id, 'gestione_id' => $sorella->gestione_id,
                    'data' => $sorella->data_competenza?->toDateString()];

                continue;
            }

            $piano = $rata->pianoRate;
            // «Emessa» senza scritture con una quota da pagare: non l'ha scritta la 1.9 né la 1.10. W1, decisione 75.2: la ferma
            // l'emissione. Tutte e due restano fuori in silenzio, anche le quote senza dettaglio messe sopra fra quelle che restano.
            if ($rata->rateQuote->contains(fn (RataQuote $q) => (int) $q->importo > 0)
                || collect($piano->passaggiCheLoHannoConguagliato())->contains(fn ($s) => $piano->presoSoloInParteDa($s))) {
                $restano = array_values(array_filter($restano, fn (array $r) => ($r['rata_id'] ?? null) !== (int) $rata->id));

                continue;
            }
            // Rilievo LDA-3: solo se l'emissione la porterebbe a giornale. Le quote senza dettaglio le ferma (sono già in `restano`,
            // sopra); se il credito è già uscito tutto non scriverebbe niente, e la rata resterebbe in bozza.
            if ($daScrivere->isEmpty()) {
                if ($senzaDettaglio->isEmpty()) {
                    // La strada (giro stretto sulle correzioni della Fase 1-bis, LT-6): emessa dalla pagina del piano, la rata resta in
                    // bozza e lo stato «emessa» senza scritture se ne va, con questa voce (decisione 34). Se il credito esce tutto solo
                    // con le rettifiche di DC1 ancora da scrivere, prima le rettifiche: emessa adesso, la rata porterebbe il credito.
                    $conRettifiche = $fuori->contains(fn (RataQuote $q) => ($inArrivo[$q->rata_id . '|' . $q->anagrafica_id . '|' . ($q->immobile_id ?? '')] ?? 0) > 0);
                    $strada = ($conRettifiche ? 'dopo le rettifiche delle compensazioni, ' : '')
                        . 'se la emetti dalla pagina del piano resta in bozza, e questa voce non compare più';
                    $restano[] = ['rata_id' => (int) $rata->id, 'motivo' => $fuori->contains(fn (RataQuote $q) => (int) $q->importo < 0)
                        ? sprintf('la rata %d (%s) è segnata «emessa» senza scritture, e il suo credito è già uscito tutto (usato o rimborsato): a giornale non c\'è niente da portare, e la pagina del piano la mostra in bozza; %s', $rata->numero_rata, $piano->nome, $strada)
                        : sprintf('la rata %d (%s) è segnata «emessa» senza scritture e non ha quote da pagare: a giornale non c\'è niente da portare, e la pagina del piano la mostra in bozza; %s', $rata->numero_rata, $piano->nome, $strada)];
                }

                continue;
            }
            $esercizioId = $piano->esercizio_id ?? app(CompetenzaDelPiano::class)->esercizioDelPiano($piano)?->id;
            $daEmettere[] = [
                'rata_id'     => (int) $rata->id,
                'numero_rata' => (int) $rata->numero_rata,
                'piano'       => (string) $piano->nome,
                'url'         => route('admin.gestionale.esercizi.piani-rate.show', ['condominio' => $condominio->id, 'esercizio' => $esercizioId, 'pianoRate' => $piano->id]),
            ];
        }

        return [$esito, $daEmettere, $restano];
    }

    /**
     * Le righe dell'emissione delle quote come le scriverà il comando, contando anche il credito che le rettifiche di DC1 faranno
     * uscire da «Passate gestioni» prima (l'anteprima della card dice quello che il comando farà).
     *
     * @param Collection<int, RataQuote> $quote
     * @param array<string, int> $inArrivo
     * @return array<int, array{righe: list<array{0: string, 1: int}>, gestione: int, pregresso: int}>
     */
    private function conIlCreditoInArrivo(Collection $quote, ?int $passate, array $inArrivo): array
    {
        $calcolo = RataQuote::scritturaDiEmissione($quote, $passate);
        foreach ($quote as $quota) {
            $chiave = $quota->rata_id . '|' . $quota->anagrafica_id . '|' . ($quota->immobile_id ?? '');
            if (($inArrivo[$chiave] ?? 0) <= 0) {
                continue;
            }
            $giaUscito = ($passate === null ? 0 : $quota->creditoUscitoDaPassate($passate)) + $inArrivo[$chiave];
            $calcolo[(int) $quota->id]['righe'] = $quota->righeDiEmissione($giaUscito);
        }

        return $calcolo;
    }

    /**
     * Coda 313: le emissioni già scritte con la spesa ad personam addebitata due volte, in sola lettura. La fattura con una riga su una
     * sola unità ha scritto DARE «Crediti verso condomini» con l'unità; le emissioni fino alla 1.11.0-beta.58 (e quelle della 1.9 e
     * della 1.10) hanno scritto di nuovo DARE a nome della persona per la quota intera e la spesa intera su «Gestione rate», senza
     * chiudere l'anticipazione.
     *
     * Per rata e unità: la parte ad personam delle quote a giornale (`RataQuote::partiAdPersonam`) meno le chiusure già scritte (le righe
     * su «Crediti verso condomini» con l'unità e la rata, senza persona, AVERE meno DARE, in qualunque scrittura: l'emissione, una sua
     * figlia, la correzione che verrà). Una voce se resta qualcosa. La data e l'esercizio sono quelli dell'emissione della rata.
     *
     * Da dove viene la parte ad personam: la chiave dello snapshot o il registro del riparto (`righe_riparto`). Un piano straordinario
     * senza il registro (generato prima della 1.11.0-beta.29: le stabili 1.9 e 1.10) con una riga ad personam fra le sue fatture si
     * ricostruisce (`DettaglioRiparto::perPiano`, con le titolarità di oggi) e si usa solo se la ricostruzione torna con le quote
     * registrate, soggetto per soggetto (l'invariante di `RigaRiparto`); altrimenti il piano sta fra quelli che non si possono
     * calcolare, con il perché.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array{piano_id: int, piano: string, motivo: string}>} [voci, piani che non si possono calcolare]
     */
    private function adPersonam(Condominio $condominio, ?int $soloPiano = null): array
    {
        $crediti = ContoContabile::where('condominio_id', $condominio->id)->where('ruolo', 'crediti_condomini')->value('id');
        if (! $crediti) {
            return [[], []];
        }
        $piani = PianoRate::where('condominio_id', $condominio->id)->when($soloPiano !== null, fn ($q) => $q->whereKey($soloPiano))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('rate')->join('rate_quote', 'rate_quote.rata_id', '=', 'rate.id')
                ->whereColumn('rate.piano_rate_id', 'piani_rate.id')->whereNotNull('rate_quote.scrittura_contabile_id'))
            ->orderBy('id')->get();
        if ($piani->isEmpty()) {
            return [[], []];
        }
        $conRegistro = DB::table('righe_riparto')->whereIn('piano_rate_id', $piani->pluck('id'))->distinct()->pluck('piano_rate_id')->map(fn ($id) => (int) $id)->flip()->all();
        $registro = RataQuote::registroAdPersonam($piani->pluck('id')->map(fn ($id) => (int) $id)->all());

        $voci = [];
        $nonCalcolabili = [];
        $apertoOggi = self::esercizioApertoDiOggi((int) $condominio->id);
        foreach ($piani as $piano) {
            $prefisso = $piano->id . '|';
            if (isset($conRegistro[(int) $piano->id])) {
                $suo = array_filter($registro, fn (string $k) => str_starts_with($k, $prefisso), ARRAY_FILTER_USE_KEY);
            } elseif ($piano->tipo === 'straordinario' && DB::table('piano_rate_fatture as prf')
                ->join('righe_fattura as rf', 'rf.fattura_passiva_id', '=', 'prf.fattura_passiva_id')
                ->where('prf.piano_rate_id', $piano->id)->whereNotNull('rf.immobile_id')->exists()) {
                $suo = RataQuote::registroRicostruito($piano);
                if ($suo === null) {
                    $nonCalcolabili[] = ['piano_id' => (int) $piano->id, 'piano' => (string) $piano->nome, 'motivo' => sprintf(
                        'il piano «%s» non ha il registro del riparto (lo scrivono le versioni dalla 1.11), e la ricostruzione con i '
                        . 'titolari di oggi non torna con le sue quote: quanta parte delle sue emissioni è spesa ad personam addebitata due volte '
                        . 'non si può calcolare. Si controlla nel libro giornale, sulle righe «Anticipazione spesa ad personam (Art. 63)» delle sue '
                        . 'fatture e sulle emissioni delle sue rate', $piano->nome)];

                    continue;
                }
            } else {
                continue;
            }
            if ($suo === []) {
                continue;
            }
            array_push($voci, ...$this->doppiDelPiano($piano, $suo, (int) $crediti, $apertoOggi));
        }

        return [self::conIlPavimentoDellUnita($voci, (int) $crediti), $nonCalcolabili];
    }

    /**
     * Le voci di un piano: per ogni rata con quote a giornale e unità, la parte ad personam a giornale meno le chiusure già scritte.
     *
     * Ogni voce dice anche dove si scrive la chiusura (`azione`, `nell_esercizio`, `data_rettifica`): nell'esercizio dell'emissione, alla
     * sua data, se è aperto; altrimenti nell'esercizio aperto alla data di oggi (`$apertoOggi`), con la data di oggi; senza, resta.
     *
     * @param array<string, int> $registro piano|persona|unità => centesimi
     * @return list<array<string, mixed>>
     */
    private function doppiDelPiano(PianoRate $piano, array $registro, int $crediti, ?\App\Models\Esercizio $apertoOggi): array
    {
        $rate = Rata::where('piano_rate_id', $piano->id)->whereHas('rateQuote', fn ($q) => $q->whereNotNull('scrittura_contabile_id'))
            ->with(['rateQuote' => fn ($q) => $q->whereNotNull('scrittura_contabile_id')])->orderBy('numero_rata')->get();
        $parti = RataQuote::partiAdPersonam($rate->flatMap(fn (Rata $r) => $r->rateQuote), $registro);

        $voci = [];
        foreach ($rate as $rata) {
            $perUnita = [];
            foreach ($rata->rateQuote as $quota) {
                if (($parti[(int) $quota->id] ?? 0) > 0) {
                    $perUnita[(int) $quota->immobile_id] = ($perUnita[(int) $quota->immobile_id] ?? 0) + $parti[(int) $quota->id];
                }
            }
            if ($perUnita === []) {
                continue;
            }
            $chiuse = DB::table('righe_scritture')->join('scritture_contabili as s', 's.id', '=', 'righe_scritture.scrittura_id')->whereNull('s.deleted_at')
                ->where('righe_scritture.conto_contabile_id', $crediti)->where('righe_scritture.rata_id', $rata->id)
                ->whereNull('righe_scritture.anagrafica_id')->whereNotNull('righe_scritture.immobile_id')
                ->groupBy('righe_scritture.immobile_id')
                ->selectRaw("righe_scritture.immobile_id as unita, SUM(CASE WHEN righe_scritture.tipo_riga = 'avere' THEN righe_scritture.importo ELSE -righe_scritture.importo END) as n")
                ->pluck('n', 'unita')->map(fn ($n) => (int) $n)->all();
            $emissione = ScritturaContabile::with('esercizio')->whereIn('id', $rata->rateQuote->pluck('scrittura_contabile_id')->unique()->values())->orderBy('id')->first();
            $unita = Immobile::whereIn('id', array_keys($perUnita))->get()->keyBy('id');
            ksort($perUnita);
            foreach ($perUnita as $immobileId => $parte) {
                $doppio = $parte - ($chiuse[$immobileId] ?? 0);
                if ($doppio <= 0) {
                    continue;
                }
                $voci[] = [
                    'rata_id'            => (int) $rata->id,
                    'numero_rata'        => (int) $rata->numero_rata,
                    'piano_id'           => (int) $piano->id,
                    'piano'              => (string) $piano->nome,
                    'immobile_id'        => (int) $immobileId,
                    'unita'              => (string) ($unita->get($immobileId)?->etichetta ?? ''),
                    'data'               => $emissione?->data_competenza?->format('d/m/Y'),
                    'esercizio'          => $emissione?->esercizio?->nome,
                    'esercizio_aperto'   => \App\Models\Esercizio::statoScrivibile($emissione?->esercizio?->stato),
                    'importo'            => $doppio,
                    'importo_formattato' => MoneyHelper::format($doppio),
                ] + self::doveSiScrive($emissione, $apertoOggi);
            }
        }

        return $voci;
    }

    /**
     * Dove si scrive la chiusura di una voce della spesa ad personam addebitata due volte (decisioni 734 (2) e 736): nell'esercizio
     * dell'emissione, alla data dell'emissione, se è aperto; se è chiuso, nell'esercizio aperto che contiene la data di oggi, con la
     * data di oggi, e la gestione dell'emissione solo se è collegata a quell'esercizio. Senza un esercizio aperto alla data di oggi la
     * voce resta, con il perché: in un esercizio chiuso non si scrive.
     *
     * @return array{azione: 'scrivi'|'resta', emissione_id: ?int, esercizio_id_rettifica: ?int, gestione_id_rettifica: ?int, data_competenza_rettifica: ?string, nell_esercizio: ?string, data_rettifica: ?string, motivo: ?string}
     */
    private static function doveSiScrive(?ScritturaContabile $emissione, ?\App\Models\Esercizio $apertoOggi): array
    {
        $resta = fn (string $motivo) => ['azione' => 'resta', 'emissione_id' => $emissione?->id, 'esercizio_id_rettifica' => null, 'gestione_id_rettifica' => null,
            'data_competenza_rettifica' => null, 'nell_esercizio' => null, 'data_rettifica' => null, 'motivo' => $motivo];
        if ($emissione === null) {
            return $resta('l\'emissione della rata non si trova');
        }
        // G25 (1.13.0-beta.2): con l'emissione nel terminato la chiusura si scrive lì, alla data dell'emissione, come nell'in corso.
        if (\App\Models\Esercizio::statoScrivibile($emissione->esercizio?->stato)) {
            return ['azione' => 'scrivi', 'emissione_id' => (int) $emissione->id, 'esercizio_id_rettifica' => (int) $emissione->esercizio_id,
                'gestione_id_rettifica' => $emissione->gestione_id === null ? null : (int) $emissione->gestione_id,
                'data_competenza_rettifica' => $emissione->data_competenza?->toDateString(), 'nell_esercizio' => $emissione->esercizio?->nome,
                'data_rettifica' => $emissione->data_competenza?->format('d/m/Y'), 'motivo' => null];
        }
        if ($apertoOggi === null) {
            return $resta(sprintf('l\'esercizio «%s» dell\'emissione è chiuso e nessun esercizio aperto contiene la data di oggi: la correzione si scrive '
                . 'nell\'esercizio aperto, con la data di oggi, quando ci sarà', $emissione->esercizio?->nome ?? '—'));
        }
        $oggi = DateHelper::oggiUtente();
        $gestione = $emissione->gestione_id !== null && DB::table('esercizio_gestione')->where('esercizio_id', $apertoOggi->id)->where('gestione_id', $emissione->gestione_id)->exists()
            ? (int) $emissione->gestione_id : null;

        return ['azione' => 'scrivi', 'emissione_id' => (int) $emissione->id, 'esercizio_id_rettifica' => (int) $apertoOggi->id, 'gestione_id_rettifica' => $gestione,
            'data_competenza_rettifica' => $oggi, 'nell_esercizio' => $apertoOggi->nome, 'data_rettifica' => \Illuminate\Support\Carbon::parse($oggi)->format('d/m/Y'), 'motivo' => null];
    }

    /**
     * Il pavimento dell'unità, come per l'emissione (`RataQuote::motivoBloccoEmissioneAdPersonam`, controllo (c)): le chiusure da scrivere su
     * un'unità, sommate nell'ordine delle voci, non superano l'anticipazione ancora aperta («Crediti verso condomini» con l'unità e senza
     * persona, su tutto il giornale). Se la supererebbero, lo storno della fattura o una nota di credito l'hanno già tolta: la chiusura la
     * toglierebbe una seconda volta e lascerebbe l'unità a credito senza persona. La voce resta, con il perché.
     *
     * @param list<array<string, mixed>> $voci
     * @return list<array<string, mixed>>
     */
    private static function conIlPavimentoDellUnita(array $voci, int $crediti): array
    {
        $unita = array_values(array_unique(array_map(fn (array $v) => (int) $v['immobile_id'], array_filter($voci, fn (array $v) => $v['azione'] === 'scrivi'))));
        if ($unita === []) {
            return $voci;
        }
        $aperta = DB::table('righe_scritture')->join('scritture_contabili as s', 's.id', '=', 'righe_scritture.scrittura_id')->whereNull('s.deleted_at')
            ->where('righe_scritture.conto_contabile_id', $crediti)->whereIn('righe_scritture.immobile_id', $unita)->whereNull('righe_scritture.anagrafica_id')
            ->groupBy('righe_scritture.immobile_id')
            ->selectRaw("righe_scritture.immobile_id as unita, SUM(CASE WHEN righe_scritture.tipo_riga = 'dare' THEN righe_scritture.importo ELSE -righe_scritture.importo END) as n")
            ->pluck('n', 'unita')->map(fn ($n) => (int) $n)->all();
        foreach ($voci as $i => $v) {
            if ($v['azione'] !== 'scrivi') {
                continue;
            }
            $resta = $aperta[(int) $v['immobile_id']] ?? 0;
            if ($v['importo'] <= $resta) {
                $aperta[(int) $v['immobile_id']] = $resta - $v['importo'];

                continue;
            }
            $voci[$i] = array_merge($v, ['azione' => 'resta', 'esercizio_id_rettifica' => null, 'gestione_id_rettifica' => null, 'data_competenza_rettifica' => null,
                'nell_esercizio' => null, 'data_rettifica' => null,
                'motivo' => sprintf('su %s l\'anticipazione ancora aperta è %s, meno della cifra: lo storno della fattura o una nota di credito l\'hanno già tolta, '
                    . 'e la chiusura la toglierebbe una seconda volta; si controlla nel libro giornale, sulle righe dell\'unità senza persona', $v['unita'], MoneyHelper::format(max(0, $resta)))]);
        }

        return $voci;
    }

    /** L'esercizio aperto del condominio che contiene la data di oggi (il più recente, se ce n'è più d'uno), o null. */
    private static function esercizioApertoDiOggi(int $condominioId): ?\App\Models\Esercizio
    {
        $oggi = DateHelper::oggiUtente();

        return \App\Models\Esercizio::where('condominio_id', $condominioId)->where('stato', 'aperto')
            ->whereDate('data_inizio', '<=', $oggi)->whereDate('data_fine', '>=', $oggi)
            ->orderByDesc('data_inizio')->orderByDesc('id')->first();
    }

    /**
     * Se l'emissione porta a giornale la quota: con righe a nome della persona, o, a zero, con la sola parte ad personam da chiudere
     * sull'unità (Coda 426). La stessa regola di `ScritturaDiEmissione::scrivi`.
     *
     * @param array{righe: list<array{0: string, 1: int}>, anticipazione?: int} $calcolo
     */
    private static function daPortare(array $calcolo): bool
    {
        return $calcolo['righe'] !== [] || ($calcolo['anticipazione'] ?? 0) > 0;
    }

    private static function gemelle(int $rataId, int $anagraficaId, ?int $immobileId): int
    {
        return DB::table('rate_quote')->where('rata_id', $rataId)->where('anagrafica_id', $anagraficaId)
            ->where(fn ($w) => $immobileId === null ? $w->whereNull('immobile_id') : $w->where('immobile_id', $immobileId))->count();
    }
}

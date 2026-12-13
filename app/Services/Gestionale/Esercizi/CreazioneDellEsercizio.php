<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Exceptions\Gestionale\AnnoPassatoNonSiCreaException;
use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Exceptions\Gestionale\EsercizioSovrappostoException;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestione;
use App\Services\CondominioService;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\Gestionale\MillesimiDellEsercizio;
use App\Services\RegistroModifiche\RegistroModifiche;
use Illuminate\Support\Facades\DB;

/**
 * La porta sola da cui nasce un esercizio (1.13.0-beta.2, tappa 4a; G2-02 delle cascate; decisioni 1081, 1104, 1120, 1123).
 *
 * Tre punti di codice creano un esercizio, e tutti passano da qui (la pagina «Nuovo esercizio», il quarto, non c'è più: decisione 1216):
 * - i percorsi senza pagina (`CondominioService::createEsercizioForCondominio`: creazione del condominio, installer, seeder, `EnsureCondominioHasEsercizio`);
 * - l'importazione (`LivelloEsercizi`): un anno passato nasce terminato;
 * - il clic dell'apertura (`AperturaDellEsercizio::apri`), che è l'unica strada per un anno dopo quello in corso e per questo dichiara il suo stato.
 *
 * Che cosa fa, sempre nello stesso ordine:
 * 1. sceglie lo stato ({@see self::statoPer()}), sotto il lucchetto del condominio, salvo che il chiamante lo dichiari;
 * 2. tiene l'invariante di un solo esercizio in corso: un secondo in corso non nasce mai, da nessuna porta;
 * 3. scrive l'esercizio (la sua riga del registro delle modifiche la scrive il modello);
 * 4. aggancia l'ordinaria con le date dell'esercizio, e il legame di una gestione che c'era già va nel registro.
 */
final class CreazioneDellEsercizio
{
    /**
     * Lo stato di un esercizio che comincia il `$dal`: la regola di `StatoDellEsercizioNuovo`, che la creazione del condominio e l'importazione condividono.
     *
     * @throws EsercizioDaAprireException se l'esercizio viene dopo quello in corso (1125)
     */
    public static function statoPer(int $condominioId, string $dal): string
    {
        return StatoDellEsercizioNuovo::per($condominioId, $dal);
    }

    /**
     * Crea l'esercizio.
     *
     * @param  array<string, mixed>  $dati  nome, descrizione, data_inizio, data_fine, note; `condominio_id` e `stato` li mette la funzione
     * @param  string|null  $stato  null: lo sceglie {@see self::statoPer()}; il clic dell'apertura dichiara `Esercizio::IN_CORSO`
     * @param  Gestione|null  $ordinaria  l'ordinaria da agganciare, se chi chiama l'ha già scelta (l'apertura prende quella dell'uscente)
     * @param  bool  $creaLOrdinaria  senza ordinaria agganciabile, ne nasce una (come per un condominio nuovo); l'apertura lo spegne
     * @param  bool  $rifiutaSovrapposizioni  le date che toccano un esercizio si rifiutano, sotto il lucchetto (i percorsi senza pagina); l'importazione
     *                                        le segnala con i suoi avvisi, e il clic dell'apertura comincia il giorno dopo l'uscente
     *
     * @param  bool  $annoPassato  solo l'importazione (1104) crea un anno che viene prima di un esercizio che c'è già, terminato o bloccato; per gli altri è un rifiuto
     *
     * @throws AnnoPassatoNonSiCreaException se l'anno viene prima di un esercizio che c'è già e chi chiama non è l'importazione
     * @throws EsercizioSovrappostoException se `$rifiutaSovrapposizioni` e le date toccano un esercizio

     * @throws EsercizioDaAprireException se lo stato non è dichiarato e l'esercizio viene dopo quello in corso
     * @throws \LogicException se chi chiama dichiara «in corso» e il condominio ne ha già uno
     */
    public function crea(Condominio $condominio, array $dati, ?string $stato = null, ?Gestione $ordinaria = null, bool $creaLOrdinaria = true, bool $rifiutaSovrapposizioni = false, bool $annoPassato = false): EsercizioCreato
    {
        return DB::transaction(function () use ($condominio, $dati, $stato, $ordinaria, $creaLOrdinaria, $rifiutaSovrapposizioni, $annoPassato) {
            // Il lucchetto per condominio, lo stesso del clic dell'apertura: due richieste insieme passano una alla volta, e la seconda rilegge gli esercizi.
            Condominio::query()->whereKey($condominio->id)->lockForUpdate()->first();

            // Sotto il lucchetto: le sovrapposizioni e lo stato si leggono qui, mai dalla validazione di prima.
            if ($rifiutaSovrapposizioni) {
                $altro = Esercizio::where('condominio_id', $condominio->id)
                    ->whereDate('data_inizio', '<=', (string) $dati['data_fine'])->whereDate('data_fine', '>=', (string) $dati['data_inizio'])
                    ->orderBy('data_inizio')->orderBy('id')->first();
                if ($altro !== null) {
                    throw new EsercizioSovrappostoException($altro);
                }
            }

            $stato ??= self::statoPer((int) $condominio->id, (string) ($dati['data_inizio'] ?? ''));

            if (! $annoPassato && $stato !== Esercizio::IN_CORSO && ($dopo = AnnoPassatoNonSiCreaException::esercizioDopo((int) $condominio->id, (string) $dati['data_inizio'])) !== null) {
                throw AnnoPassatoNonSiCreaException::per($dopo, (string) ($dati['nome'] ?? ''), (string) $dati['data_inizio'], (string) $dati['data_fine']);
            }

            if ($stato === Esercizio::IN_CORSO && Esercizio::where('condominio_id', $condominio->id)->where('stato', Esercizio::IN_CORSO)->exists()) {
                throw new \LogicException("Il condominio «{$condominio->nome}» ha già un esercizio in corso: un secondo non nasce.");
            }

            $esercizio = Esercizio::create(['condominio_id' => $condominio->id] + $dati + ['stato' => $stato]);

            // L'ordinaria da agganciare: quella che chi chiama ha scelto, altrimenti la prima attiva del condominio (`gestioneDaAgganciare`), altrimenti ne
            // nasce una, come per un condominio nuovo. Senza ordinaria e con `$creaLOrdinaria` spento (la creazione del condominio la aggancia dopo) nessuna.
            $servizio = app(CondominioService::class);
            $gestione = $ordinaria ?? ($creaLOrdinaria ? $servizio->gestioneDaAgganciare($condominio) ?? $servizio->createDefaultGestione($condominio, $esercizio) : null);

            // L'ordinaria porta le date dell'esercizio: le sue sono quelle del primo anno, e l'intersezione sarebbe vuota. Il legame di una gestione che
            // c'era già va nel registro delle modifiche, come dalla pagina della gestione; una gestione nuova scrive la sua «Creata».
            if ($gestione !== null) {
                $periodo = ['attiva' => true, 'data_inizio' => $esercizio->data_inizio, 'data_fine' => $esercizio->data_fine];
                RegistroModifiche::legame($gestione, 'esercizi', 'Esercizi', function () use ($gestione, $esercizio, $periodo) {
                    $gestione->esercizi()->syncWithoutDetaching([$esercizio->id => $periodo]);
                });
            }

            // Un esercizio che nasce senza essere in corso ha una copia ferma del preventivo di oggi (decisione 1122): una fattura tardiva non tocca il
            // preventivo dell'in corso, e il suo residuo è quello che il programma leggeva già.
            if ($stato !== Esercizio::IN_CORSO) {
                ImportoDellaVoce::fotografaOggi($esercizio);
                // Lo stesso per i millesimi (Coda 956): ciò che c'è oggi di tabelle e voci. Se le tabelle arrivano dopo (l'importazione), le fotografa la
                // chiusura dell'importazione (`LivelloEsercizi`); quelle nate dopo la fotografia non ci sono, e si leggono come oggi.
                MillesimiDellEsercizio::scattaCioCheManca($esercizio, MillesimiDellEsercizio::IMPORTAZIONE);
            }

            return new EsercizioCreato($esercizio, $gestione);
        });
    }
}

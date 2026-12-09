<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use Illuminate\Validation\ValidationException;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Enums\TipoMovimentoContabile;
use App\Models\Condominio;
use App\Models\Gestionale\Cassa;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\ScritturaContabile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Riallineamento delle scritture storiche sui fondi (beta.19).
 *
 * Prima della beta.19 la registrazione di una fattura con copertura da fondo
 * scriveva righe direttamente sul conto del fondo, in convenzione passiva
 * (DARE = utilizzo). Con la lettura unificata da attivo quelle righe risultano
 * AUMENTI del fondo: vanno neutralizzate. Il giornale è append-only, quindi la
 * correzione è una scrittura di RETTIFICA per ogni scrittura storica coinvolta:
 *
 *  - ogni riga storica sul conto del fondo viene specchiata (DARE ↔ AVERE);
 *  - le righe gemelle su sopravvenienze passive (la vecchia coppia dello sforo,
 *    stesso importo e segno opposto) vengono specchiate anch'esse;
 *  - l'eventuale sbilancio residuo si chiude su passate gestioni — è il conto
 *    su cui il pregresso con copertura fondo scrive oggi.
 *
 * Nessun automatismo: il rilevamento alimenta una card nella pagina Giroconti
 * (visibile SOLO se ci sono scritture da riallineare) e l'esecuzione parte da
 * una conferma esplicita dell'amministratore — o dal comando artisan
 * kondomanager:riallinea-fondi, che avvolge questo stesso service.
 */
class RiallineaFondiService
{
    /**
     * Il principio della causale di ogni rettifica di questo servizio: le scritture nuove la scrivono così, e si riconoscono
     * con `like MARKER%`. Prima della stabile il marcatore finiva con «(beta.19)»: le rettifiche già nel giornale cominciano
     * con le stesse parole e il `like` le riconosce ancora. Non si riscrivono: il giornale non si riscrive.
     */
    private const CAUSALE_MARKER = 'Riallineamento fondi';

    /** I tipi di movimento del ciclo passivo che, nel vecchio regime, toccavano i fondi. */
    private const TIPI_STORICI = ['fattura_acquisto', 'storno_fattura'];

    /**
     * Scritture storiche che toccano i conti dei fondi e non sono ancora state
     * rettificate.
     *
     * @return Collection<int, array{scrittura_id:int,protocollo:?string,data:?string,causale:?string,righe_fondo:array,importo_netto_fondo:int}>
     */
    public function rileva(Condominio $condominio): Collection
    {
        $contiFondo = Cassa::where('condominio_id', $condominio->id)
            ->where('tipo', 'fondo')
            ->whereNotNull('conto_contabile_id')
            ->pluck('conto_contabile_id');

        if ($contiFondo->isEmpty()) {
            return collect();
        }

        $giaRettificate = ScritturaContabile::where('condominio_id', $condominio->id)
            ->where('tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)
            ->where('causale', 'like', self::CAUSALE_MARKER.'%')
            ->whereNotNull('scrittura_padre_id')
            ->pluck('scrittura_padre_id');

        return ScritturaContabile::where('condominio_id', $condominio->id)
            ->whereIn('tipo_movimento', self::TIPI_STORICI)
            ->whereNotIn('id', $giaRettificate)
            ->whereHas('righe', fn ($q) => $q->whereIn('conto_contabile_id', $contiFondo))
            ->with(['righe' => fn ($q) => $q->whereIn('conto_contabile_id', $contiFondo), 'righe.contoContabile:id,nome'])
            ->orderBy('data_competenza')
            ->get()
            ->map(function (ScritturaContabile $s) {
                $netto = $s->righe->sum(fn ($r) => $r->tipo_riga === 'dare' ? $r->importo : -$r->importo);

                return [
                    'scrittura_id' => $s->id,
                    'protocollo' => $s->numero_protocollo,
                    'data' => $s->data_competenza?->format('d/m/Y'),
                    'causale' => $s->causale,
                    'righe_fondo' => $s->righe->map(fn ($r) => [
                        'conto' => $r->contoContabile?->nome ?? '—',
                        'tipo_riga' => $r->tipo_riga,
                        'importo' => (int) $r->importo,
                    ])->values()->all(),
                    'importo_netto_fondo' => (int) $netto,
                ];
            })
            ->values();
    }

    /**
     * Genera le scritture di rettifica per tutte le scritture rilevate.
     * Ritorna i protocolli delle rettifiche create.
     *
     * @return array{rettificate:int, protocolli:array<string>}
     */
    public function esegui(Condominio $condominio, ?int $esercizioId = null): array
    {
        // Decisione 548 e P11 del registro delle modifiche: una riga sola per condominio, dalla pagina e dal terminale, con l'autore del contesto.
        return RegistroModifiche::durantePiuTransazioni(GestiDelRegistro::riallineamento($condominio, 'i fondi'), fn () => $this->riallinea($condominio, $esercizioId));
    }

    /** @return array{rettificate: int, protocolli: list<string>} */
    private function riallinea(Condominio $condominio, ?int $esercizioId): array
    {
        $daRiallineare = $this->rileva($condominio);

        if ($daRiallineare->isEmpty()) {
            return ['rettificate' => 0, 'protocolli' => []];
        }

        // La rettifica ha la data di oggi: l'esercizio lo dice la data (tabella stato × azione, riga G26; regola della tappa 2). Senza un in corso, o con oggi
        // oltre la sua fine, il rifiuto del servizio arriva alla pagina con la sua frase (1095, 1121 (e)), non più un 404. Un esercizio chiesto che non è
        // quello della data si rifiuta con la frase che lo dice.
        $esito = EsercizioDellaData::oggi((int) $condominio->id);
        $esercizio = $esito->esercizio;
        if ($esercizioId !== null && (int) $esercizioId !== (int) $esercizio->id) {
            $chiesto = \App\Models\Esercizio::query()->where('condominio_id', $condominio->id)->find($esercizioId);
            throw ValidationException::withMessages(['esercizio_id' => 'La rettifica dei fondi ha la data di oggi e va nell\'esercizio ' . $esercizio->nomeEStato()
                . ($chiesto === null ? ': l\'esercizio scelto non è di questo condominio.' : ', non in ' . $chiesto->nomeEStato() . '.')]);
        }
        $oggi = $esito->dataNelGiornale;

        $contiFondo = Cassa::where('condominio_id', $condominio->id)
            ->where('tipo', 'fondo')
            ->whereNotNull('conto_contabile_id')
            ->pluck('conto_contabile_id');

        $contoSopravvenienze = ContoContabile::where('condominio_id', $condominio->id)
            ->where('ruolo', 'sopravvenienze_passive')
            ->first();

        // Serve solo se una rettifica lascia uno sbilancio residuo (caso pregresso):
        // per le coppie complete dello sforo la rettifica quadra da sola.
        $contoPassateGestioni = ContoContabile::where('condominio_id', $condominio->id)
            ->where('ruolo', 'passate_gestioni')
            ->first();

        $protocolli = [];

        foreach ($daRiallineare as $item) {
            $originale = ScritturaContabile::with('righe')->findOrFail($item['scrittura_id']);

            DB::transaction(function () use ($originale, $condominio, $esercizio, $oggi, $contiFondo, $contoSopravvenienze, $contoPassateGestioni, &$protocolli) {

                // Anti doppia esecuzione (card web + artisan simultanei, doppio POST):
                // lock sull'originale e ricontrollo del marker DENTRO la transazione.
                // Senza, due esecuzioni concorrenti rileverebbero entrambe la stessa
                // scrittura e il fondo verrebbe sovra-corretto.
                ScritturaContabile::whereKey($originale->id)->lockForUpdate()->first();

                $giaRettificata = ScritturaContabile::where('scrittura_padre_id', $originale->id)
                    ->where('tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)
                    ->where('causale', 'like', self::CAUSALE_MARKER.'%')
                    ->exists();

                if ($giaRettificata) {
                    return;
                }

                $righeFondo = $originale->righe->filter(
                    fn ($r) => $contiFondo->contains($r->conto_contabile_id)
                );

                // Le gemelle della vecchia coppia sforo: righe su sopravvenienze
                // passive con segno opposto e importo uguale a una riga fondo.
                $righeSopravvenienze = collect();
                if ($contoSopravvenienze) {
                    $candidate = $originale->righe
                        ->where('conto_contabile_id', $contoSopravvenienze->id)
                        ->values();

                    foreach ($righeFondo as $rigaFondo) {
                        $gemella = $candidate->first(
                            fn ($r) => (int) $r->importo === (int) $rigaFondo->importo
                                && $r->tipo_riga !== $rigaFondo->tipo_riga
                                && ! $righeSopravvenienze->contains('id', $r->id)
                        );
                        if ($gemella) {
                            $righeSopravvenienze->push($gemella);
                        }
                    }
                }

                $rettifica = ScritturaContabile::create([
                    'condominio_id' => $condominio->id,
                    'esercizio_id' => $esercizio->id,
                    'gestione_id' => $originale->gestione_id,
                    'scrittura_padre_id' => $originale->id,
                    'data_registrazione' => $oggi,
                    'data_competenza' => $oggi,
                    'causale' => mb_substr(
                        self::CAUSALE_MARKER." — rettifica {$originale->numero_protocollo}",
                        0, 255
                    ),
                    'tipo_movimento' => TipoMovimentoContabile::RETTIFICA,
                    'stato' => 'registrata',
                    'created_by' => auth()->id(),
                    'note' => 'Neutralizza le righe storiche sul fondo scritte prima della 1.10.0 '
                        .'(convenzione passiva): dalla 1.10.0 i fondi si muovono solo via giroconto.',
                ]);

                $sbilancio = 0; // dare − avere della rettifica, da chiudere su passate gestioni

                foreach ($righeFondo->merge($righeSopravvenienze) as $riga) {
                    $tipoInverso = $riga->tipo_riga === 'dare' ? 'avere' : 'dare';

                    $rettifica->righe()->create([
                        'conto_contabile_id' => $riga->conto_contabile_id,
                        'cassa_id' => $riga->cassa_id,
                        'tipo_riga' => $tipoInverso,
                        'importo' => $riga->importo,
                        'note' => 'Rettifica riga storica — '.($riga->note ?: $originale->causale),
                    ]);

                    $sbilancio += $tipoInverso === 'dare' ? $riga->importo : -$riga->importo;
                }

                if ($sbilancio !== 0) {
                    if (! $contoPassateGestioni) {
                        throw new \DomainException(
                            "La rettifica di {$originale->numero_protocollo} richiede il conto "
                            .'«Passate gestioni», assente nel piano dei conti di questo condominio: '
                            .'aprire il gestionale del condominio una volta (il piano dei conti si '
                            .'completa da solo) e rilanciare il riallineamento.'
                        );
                    }

                    $rettifica->righe()->create([
                        'conto_contabile_id' => $contoPassateGestioni->id,
                        'tipo_riga' => $sbilancio < 0 ? 'dare' : 'avere',
                        'importo' => abs($sbilancio),
                        'note' => 'Chiusura rettifica su passate gestioni',
                    ]);
                }

                DoubleEntryValidator::validateOrFail($rettifica->id);

                $protocolli[] = $rettifica->numero_protocollo;
            });
        }

        return ['rettificate' => count($protocolli), 'protocolli' => $protocolli];
    }
}

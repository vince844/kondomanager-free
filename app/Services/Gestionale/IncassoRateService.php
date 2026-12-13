<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\TipoMovimentoContabile;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Gestionale\RigaScrittura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Services\Riparto\RisolutoreTitolari;

class IncassoRateService
{
    /**
     * Recupera la query per gli incassi con filtri ed Eager Loading
     */
    public function getIncassiQuery(Condominio $condominio, ?string $search = null, ?string $stato = null, ?string $dataDa = null, ?string $dataA = null): Builder
    {
        $query = ScritturaContabile::query()
            ->where('condominio_id', $condominio->id)
            ->where('tipo_movimento', 'incasso_rata')
            ->with([
                'gestione', 
                ...GestioniDellaScrittura::RELAZIONI, // le gestioni delle rate pagate: il badge dice tutte quelle dell'incasso
                'righe.anagrafica', 
                'righe.cassa',
                'righe.riferimento', // Coda 167: chi ha versato per conto della posizione
                // EAGER LOADING: Carichiamo le quote e le rate padre in un colpo solo
                'quotePagate.rata.pianoRate.gestione', // la gestione di ogni rata pagata, nel dettaglio della riga
                'quotePagate.immobile',  // ← aggiungi
                'figlie.quotePagate.rata.pianoRate.gestione',     // ← aggiungi per credito
                'figlie.quotePagate.immobile', // ← aggiungi per credito
                'figlie.righe.anagrafica',     // ← pagante su compensazioni a cassa zero
            ]);

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('numero_protocollo', 'like', "%{$search}%")
                  ->orWhere('causale', 'like', "%{$search}%")
                  ->orWhereHas('righe', function($qr) use ($search) {
                      $qr->whereHas('anagrafica', function($qa) use ($search) {
                             $qa->where('nome', 'like', "%{$search}%");
                         });
                  })
                  // Coda 167 (reperto R7 della Fase 1-bis): l'elenco scrive «versato da …», e chi cerca quel nome deve
                  // trovare l'incasso — anche quando non c'è parte in più, cioè nessuna riga intestata a chi ha versato.
                  ->orWhereHas('righe', fn ($qr) => $qr->whereHasMorph(
                      'riferimento',
                      [\App\Models\Anagrafica::class],
                      fn ($qa) => $qa->where('nome', 'like', "%{$search}%")
                  ));
            });
        }

        // «Fuori ordine, non dichiarata» (1.12.0-beta.3) è una scelta in più del filtro dello stato: gli incassi che non seguono l'ordine
        // delle scadenze senza che nessuno abbia detto perché, ancora in piedi (uno stornato non c'è più da guardare).
        // Lo stornato si legge con il predicato dello storno, non con lo stato (1.13.0-beta.2): in un esercizio approvato o bloccato
        // l'originale resta «registrata» e il segno è la rettifica figlia (decisione 1081). «Stornata» (annullata) lo trova; gli altri stati no.
        $stornata = \App\Actions\Gestionale\Movimenti\StornoIncassoRateAction::stornataSql('scritture_contabili.id', 'scritture_contabili.stato');
        if ($stato === \App\Services\Gestionale\Incassi\OrdineImputazione::FUORI_ORDINE) {
            $query->where('imputazione', \App\Services\Gestionale\Incassi\OrdineImputazione::FUORI_ORDINE)->whereRaw('NOT ' . $stornata);
        } elseif ($stato === 'annullata') {
            $query->whereRaw($stornata);
        } elseif ($stato) {
            $query->where('stato', $stato)->whereRaw('NOT ' . $stornata);
        }

        // L'elenco è per data del versamento (`data_competenza`), come il registro di contabilità: un versamento del 20/12 registrato il 10/01 è
        // di dicembre. La data della registrazione resta scritta nella riga.
        $query
            ->when($dataDa, fn ($q, $v) => $q->whereDate('data_competenza', '>=', $v))
            ->when($dataA, fn ($q, $v) => $q->whereDate('data_competenza', '<=', $v));

        return $query->orderByDesc('data_competenza')
            ->orderByDesc('numero_protocollo');
    }

    /**
     * L'acconto ancora in piedi delle persone dei versamenti-acconto di una pagina, letto una volta per pagina (Coda 1078): il saldo per persona e
     * gestione, e le gestioni in cui la persona ha quote, per dire «Senza quote». Senza acconti nella pagina non legge niente.
     *
     * @param  iterable<ScritturaContabile>  $movimenti  con le righe caricate
     * @return array{saldi: array<int, array<int, array<string, mixed>>>, con_quote: array<int, list<int>>}
     */
    public function accontiDellaPagina(int $condominioId, iterable $movimenti): array
    {
        $persone = [];
        foreach ($movimenti as $movimento) {
            $persona = $this->personaDellAcconto($movimento);
            if ($persona !== null) {
                $persone[$persona] = $persona;
            }
        }
        if ($persone === []) {
            return ['saldi' => [], 'con_quote' => []];
        }
        $acconti = app(\App\Services\Gestionale\AccontiDellePersone::class);

        return ['saldi' => $acconti->saldi($condominioId, array_values($persone)), 'con_quote' => $acconti->gestioniConQuote($condominioId, array_values($persone))];
    }

    /** La persona di un versamento-acconto: l'intestataria dell'AVERE sul conto degli anticipi. Nessuna se l'incasso non è un acconto. */
    private function personaDellAcconto(ScritturaContabile $movimento): ?int
    {
        if (! \App\Services\Gestionale\AccontiDellePersone::eUnAcconto($movimento)) {
            return null;
        }
        $conti = \App\Services\Gestionale\AccontiDellePersone::contiDegliAnticipi((int) $movimento->condominio_id);
        $riga = $movimento->righe->first(fn ($r) => $r->tipo_riga === 'avere' && $r->anagrafica_id !== null && in_array((int) $r->conto_contabile_id, $conti, true));

        return $riga === null ? null : (int) $riga->anagrafica_id;
    }

    /**
     * Trasforma un movimento in array per il frontend.
     *
     * @param  array{saldi: array<int, array<int, array<string, mixed>>>, con_quote: array<int, list<int>>}|null  $accontiDellaPagina  {@see accontiDellaPagina()}; senza, si legge per questo solo movimento
     */
    public function formatMovimentoForFrontend(ScritturaContabile $movimento, ?array $accontiDellaPagina = null): array
    {
        // La riga del denaro è quella con la cassa. Un incasso pagato col solo credito che chiude anche gli interessi ha in dare la sola riga di «Accessori da
        // incassare», e l'elenco la diceva versata (Coda 1059): € 10,00 dove non è entrato niente.
        $rigaCassa = $movimento->righe->first(fn ($r) => $r->tipo_riga === 'dare' && $r->cassa_id !== null);

        // Righe su cui cercare il pagante: quelle della scrittura padre, più quelle
        // delle scritture figlie (storno_credito). Una compensazione a cassa zero
        // (importo versato € 0, saldata interamente col credito) non crea alcuna
        // riga sul padre: senza questo fallback il pagante risultava "Sconosciuto"
        // pur essendo perfettamente noto sulla scrittura figlia.
        // Coda 167, beta.40: la posizione resta «il soggetto»; chi ha versato davvero, se è un'altra persona, sta nel
        // `riferimento` delle righe che chiudono il debito (solo sulla scrittura padre: il credito è della posizione).
        $rigaVersatoDa = $movimento->righe
            ->first(fn ($r) => $r->riferimento_type === \App\Models\Anagrafica::class && $r->riferimento_id);
        $versatoDaId = $rigaVersatoDa?->riferimento_id;
        $versatoDa = $rigaVersatoDa?->riferimento?->nome;

        // La riga della parte in più è intestata a chi ha versato, ma non lo fa diventare un secondo pagante: il soggetto
        // resta la posizione, e la parte in più si mostra sulla sua rata come «credito di» (reperto R6 della Fase 1-bis).
        $righeAvereConAnagrafica = $movimento->righe
            ->where('tipo_riga', 'avere')
            ->whereNotNull('anagrafica_id')
            ->reject(fn ($r) => $versatoDaId && (int) $r->anagrafica_id === (int) $versatoDaId);

        if ($righeAvereConAnagrafica->isEmpty()) {
            $righeAvereConAnagrafica = $movimento->figlie
                ->flatMap(fn($figlia) => $figlia->righe)
                ->where('tipo_riga', 'avere')
                ->whereNotNull('anagrafica_id');
        }

        $rigaPagantePrinc = $righeAvereConAnagrafica->first();

        $gestioniRighe = GestioniDellaScrittura::di($movimento);
        $nomiGestioni = $gestioniRighe !== null ? array_column($gestioniRighe, 'nome') : [$movimento->gestione?->nome ?? 'Generica'];
        // Le gestioni coperte solo dal credito: la compensazione è una scrittura figlia, e le righe dell'incasso non le dicono.
        $dettagliRate = $this->getDettagliRate($movimento, $versatoDaId ? (int) $versatoDaId : null, $versatoDa);
        $nomiGestioni = array_values(array_unique([...$nomiGestioni, ...array_filter(array_column(array_filter($dettagliRate, fn (array $d) => $d['tipo'] === 'credito'), 'gestione'))]));

        $nomiPaganti = $righeAvereConAnagrafica
            ->map(fn($r) => $r->anagrafica->nome ?? null)
            ->filter()
            ->unique()
            ->values();

        return [
            'id'                       => $movimento->id,
            'numero_protocollo'        => $movimento->numero_protocollo,
            'data_competenza'          => $movimento->data_competenza?->format('Y-m-d'),
            'data_registrazione'       => $movimento->data_registrazione?->format('Y-m-d'),
            'causale'                  => $movimento->causale,
            
            // Passiamo l'oggetto intero, non l'ID, per usare i dati in memoria
            'dettagli_rate'            => $dettagliRate,
            
            'importo_totale_raw'       => $rigaCassa ? $rigaCassa->importo / 100 : 0,
            // I centesimi interi della riga di cassa, per chi deve fare i conti o formattare (la conferma dello storno): dagli euro
            // qui sopra la pagina li rimoltiplicava per 100, una seconda conversione in virgola mobile (€ 19,99 → 1998,99…).
            'importo_totale_cents'     => (int) ($rigaCassa?->importo ?? 0),
            'importo_totale_formatted' => MoneyHelper::format($rigaCassa?->importo ?? 0),
            'stato'                    => $movimento->stato,
            'pagante' => [
                'principale'     => $nomiPaganti->first() ?? 'Sconosciuto',
                'altri_count'    => max(0, $nomiPaganti->count() - 1),
                'lista_completa' => $nomiPaganti->join(', '),
                'ruolo'          => $this->getRuoloPagante($rigaPagantePrinc),
                'versato_da'     => $versatoDa,
            ],
            'cassa_nome'               => $rigaCassa?->cassa?->nome ?? 'N/D',
            'cassa_tipo_label'         => $this->getTipoRisorsaLabel($rigaCassa),
            // Le gestioni delle rate che l'incasso paga, poi l'intestazione per le righe senza rata (`GestioniDellaScrittura`): con due gestioni il badge le dice tutte.
            'gestione_nome'            => implode(', ', $nomiGestioni),
            'gestioni_nomi'            => count($nomiGestioni) > 1 ? $nomiGestioni : [],
            'anagrafica_id_principale' => $rigaPagantePrinc?->anagrafica_id,
            // Decisione 1311: il versamento di chi non aveva ancora una rata nella gestione, registrato come acconto: nessuna rata pagata, e un AVERE sugli anticipi.
            'acconto'                  => $dettagliRate === [] && \App\Services\Gestionale\AccontiDellePersone::eUnAcconto($movimento),
        ] + $this->dellAcconto($movimento, $dettagliRate === [], $accontiDellaPagina);
    }

    /**
     * Coda 1078: di un versamento-acconto, la gestione, la persona, se non ha quote nella gestione e il saldo dell'acconto ancora in piedi (centesimi),
     * per «Sposta l'acconto…» e «Rimborsa l'acconto…». Dopo uno scalo, uno spostamento o un rimborso il saldo non è più l'importo dell'incasso.
     *
     * @param  array{saldi: array<int, array<int, array<string, mixed>>>, con_quote: array<int, list<int>>}|null  $accontiDellaPagina
     * @return array{gestione_id: int|null, acconto_anagrafica_id: int|null, senza_quote: bool, acconto_saldo: int}
     */
    private function dellAcconto(ScritturaContabile $movimento, bool $senzaRate, ?array $accontiDellaPagina): array
    {
        $vuoto = ['gestione_id' => $movimento->gestione_id === null ? null : (int) $movimento->gestione_id, 'acconto_anagrafica_id' => null, 'senza_quote' => false, 'acconto_saldo' => 0];
        $persona = $senzaRate ? $this->personaDellAcconto($movimento) : null;
        if ($persona === null || $movimento->gestione_id === null) {
            return $vuoto;
        }
        $pagina = $accontiDellaPagina ?? $this->accontiDellaPagina((int) $movimento->condominio_id, [$movimento]);
        $gestione = (int) $movimento->gestione_id;

        return ['acconto_anagrafica_id' => $persona, 'senza_quote' => ! in_array($gestione, $pagina['con_quote'][$persona] ?? [], true),
            'acconto_saldo' => (int) ($pagina['saldi'][$persona][$gestione]['saldo'] ?? 0)] + $vuoto;
    }

    /**
     * Decisione 538, e per l'elenco degli incassi la 539 (5): chi ha pagato davvero, con la lettura del versamento degli eredi
     * ({@see \App\Services\Gestionale\Accessori\VersamentoDegliEredi::deiVersamenti()}, anche dopo lo storno). Il versamento di un erede sul debito ereditato
     * sta a giornale sulla rata del defunto con il legame all'erede (decisione 529): si legge come suo («Cecilia Angeli», sotto «erede, sul debito di Massimo
     * Bagnara»). Il versamento del defunto «per il debito degli eredi» resta del defunto, con sotto di chi è il debito che copre; il legame di ogni riga a un
     * erede non è un «Versato da». Senza lettura (nessuna coppia) la posizione, il ruolo e «Versato da», come sempre. Le righe dell'incasso con
     * `riferimento` caricate.
     *
     * @param array<string, mixed> $formattato {@see formatMovimentoForFrontend()}
     * @param array<string, mixed>|null $lettura
     * @return array{nome: string, sotto: ?string, versato_da: ?string}
     */
    public static function haPagato(ScritturaContabile $movimento, array $formattato, ?array $lettura): array
    {
        $pagante = (array) ($formattato['pagante'] ?? []);
        $posizione = (string) (($pagante['lista_completa'] ?? '') ?: 'Sconosciuto');
        if ($lettura === null) {
            return ['nome' => $posizione, 'sotto' => $pagante['ruolo'] ?? null, 'versato_da' => $pagante['versato_da'] ?? null];
        }
        if ($lettura['erede'] !== null) {
            return ['nome' => (string) $lettura['nome_erede'], 'sotto' => 'erede, sul debito di ' . $lettura['di'], 'versato_da' => null];
        }
        // Il defunto, «per il debito degli eredi»: chi ha versato è solo una persona legata che non è uno degli eredi coperti.
        $versatoDa = $movimento->righe
            ->first(fn ($r) => $r->riferimento_type === \App\Models\Anagrafica::class && $r->riferimento_id && ! in_array((int) $r->riferimento_id, $lettura['eredi'], true));

        return ['nome' => $posizione, 'sotto' => 'per il debito ereditato di ' . $lettura['nomi_eredi'], 'versato_da' => $versatoDa?->riferimento?->nome];
    }

    /**
     * Decisione 539 (4): a chi è intestata la ricevuta del versamento di un erede, quando non è l'erede che ha pagato (la scelta di serie): «Eredi di Massimo
     * Bagnara» o «Massimo Bagnara (il defunto)». Null di serie e per gli altri incassi.
     *
     * @param array<string, mixed>|null $lettura {@see \App\Services\Gestionale\Accessori\VersamentoDegliEredi::deiVersamenti()}
     */
    public static function ricevutaIntestataA(?array $lettura): ?string
    {
        if ($lettura === null || $lettura['erede'] === null) {
            return null;
        }

        return match ($lettura['intestatario']) {
            \App\Services\Gestionale\Accessori\VersamentoDegliEredi::RICEVUTA_AGLI_EREDI => 'Eredi di ' . $lettura['defunto'],
            \App\Services\Gestionale\Accessori\VersamentoDegliEredi::RICEVUTA_AL_DEFUNTO => $lettura['defunto'] . ' (il defunto)',
            default => null,
        };
    }

    /**
     * Recupera i dettagli delle rate (Zero Query, usa le relazioni caricate)
     */
    private function getDettagliRate(ScritturaContabile $movimento, ?int $versatoDaId = null, ?string $versatoDa = null): array
    {
        $dettagli = collect();

        // Quote pagate con contanti (scrittura padre)
        foreach ($movimento->quotePagate as $quota) {
            if ($quota->importo <= 0) continue; // salta saldo_iniziale

            $dettagli->push([
                // La rata e la sua gestione: due gestioni hanno tutte e due la «n. 1», e il numero da solo non le distingue.
                'rata_id'           => $quota->rata_id,
                'gestione'          => $quota->rata?->pianoRate?->gestione?->nome,
                'numero'            => $quota->rata->numero_rata ?? '-',
                'scadenza'          => $quota->rata->data_scadenza?->format('d/m/Y') ?? '-',
                // `etichetta` e non `interno ?? null`: il `??` non scatta su stringa vuota, quindi
                    // con l'interno facoltativo passava `''` e la schermata scriveva «Int. N/D»
                    // su un'unità che esiste e ha un nome (ripasso della .58).
                    'immobile'          => $quota->immobile?->etichetta,
                'importo_formatted' => MoneyHelper::format($quota->pivot->importo_pagato),
                'tipo'              => 'contanti', // icona banconota
                // Coda 167 (R6): la rata di chi ha versato che ha ricevuto la parte in più. `tipo` resta «contanti» — è
                // denaro entrato in cassa —, e il nome dice di chi è quel credito.
                'credito_di'        => $versatoDaId && (int) $quota->anagrafica_id === $versatoDaId ? $versatoDa : null,
            ]);
        }

        // Quote pagate con credito (scritture figlie storno_credito)
        foreach ($movimento->figlie as $figlia) {
            // tipo_movimento è castato all'enum TipoMovimentoContabile: il confronto
            // con la stringa era sempre falso (tipi diversi), quindi questo ramo non
            // scattava mai e le compensazioni a credito restavano invisibili sia in
            // lista che nel dettaglio incasso, per qualunque provenienza del credito.
            if ($figlia->tipo_movimento !== TipoMovimentoContabile::STORNO_CREDITO) continue;

            foreach ($figlia->quotePagate as $quota) {
                if ($quota->importo <= 0) continue;
                if ($quota->pivot->importo_pagato <= 0) continue;

                $dettagli->push([
                    'rata_id'           => $quota->rata_id,
                    'gestione'          => $quota->rata?->pianoRate?->gestione?->nome,
                    'numero'            => $quota->rata->numero_rata ?? '-',
                    'scadenza'          => $quota->rata->data_scadenza?->format('d/m/Y') ?? '-',
                    // `etichetta` e non `interno ?? null`: il `??` non scatta su stringa vuota, quindi
                    // con l'interno facoltativo passava `''` e la schermata scriveva «Int. N/D»
                    // su un'unità che esiste e ha un nome (ripasso della .58).
                    'immobile'          => $quota->immobile?->etichetta,
                    'importo_formatted' => MoneyHelper::format($quota->pivot->importo_pagato),
                    'tipo'              => 'credito', // icona monete
                ]);
            }
        }

        return $dettagli
            ->sortBy(fn($d) => $d['numero'])
            ->values()
            ->toArray();
    }

    /**
     * Determina il ruolo del pagante
     *
     * @param RigaScrittura|null $rigaPagantePrinc La riga contabile associata al pagante principale
     * @return string
     */
    private function getRuoloPagante(?RigaScrittura $rigaPagantePrinc): string
    {
        $ruoloPagante = 'Condòmino';

        // Nota: Questa query DB rimane perché dipende da una relazione complessa anagrafica-immobile
        // Ottimizzarla richiederebbe caricare tutte le relazioni immobiliari all'inizio.
        // Dato che è una query per riga (veloce, su indici), per ora è accettabile.
        if ($rigaPagantePrinc && $rigaPagantePrinc->anagrafica_id && $rigaPagantePrinc->immobile_id) {
            // Nessun filtro su `attivo`, come prima; B1 aggiunge solo l'ordine deterministico
            // (vedi `RisolutoreTitolari::ordinePreferenza()`).
            $ruoloDb = app(RisolutoreTitolari::class)->ordinePreferenza(
                DB::table('anagrafica_immobile')
                    ->where('anagrafica_id', $rigaPagantePrinc->anagrafica_id)
                    ->where('immobile_id', $rigaPagantePrinc->immobile_id)
            )->value('tipologia');

            if ($ruoloDb) {
                $ruoloPagante = ucfirst($ruoloDb);
            }
        }

        return $ruoloPagante;
    }

    /**
     * Ottiene la label del tipo di risorsa
     *
     * @param RigaScrittura|null $rigaCassa La riga contabile della cassa utilizzata
     * @return string
     */
    private function getTipoRisorsaLabel(?RigaScrittura $rigaCassa): string
    {
        if (!$rigaCassa || !$rigaCassa->cassa) {
            return 'N/D';
        }

        $labels = [
            'banca' => 'Conto Corrente',
            'contanti' => 'Cassa Contanti',
            'postale' => 'Conto Postale'
        ];

        return $labels[$rigaCassa->cassa->tipo] ?? ucfirst($rigaCassa->cassa->tipo);
    }
}
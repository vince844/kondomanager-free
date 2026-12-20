<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Dashboard;

use App\Actions\Gestionale\Movimenti\GeneraDelegheF24Action;
use App\Enums\StatoPagamentoFattura;
use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\Debiti\ElencoRateScadute;
use App\Services\Gestionale\Debiti\LetturaDebiti;
use App\Services\Gestionale\Debiti\SeiMesiPerAgire;
use App\Services\Gestionale\PlafondRitenuteService;
use App\Services\Treasury\DisponibilitaDiOggi;
use Illuminate\Support\Collection;

/**
 * Le cifre di un condominio per le schede «Statistiche» e «Monitoraggio» della dashboard dello studio, dalle letture del gestionale: nessun calcolo a parte.
 * Ogni lettura si fa una volta per condominio e per richiesta. Centesimi interi; il giorno è quello dell'amministratore ({@see DateHelper::oggiUtente()}).
 *
 * - **La riscossione**: l'emesso e il non pagato dalla lettura delle quote dei piani sul giornale ({@see LetturaDebiti::quoteDeiPiani()}), di tutti i piani e
 *   di tutti gli esercizi del condominio: emesso = le quote emesse meno la parte che una chiusura ha portato nel nuovo esercizio (lì si emette di nuovo, nella
 *   rata 0); riscosso = emesso meno il non pagato, cioè la parte delle quote già chiusa (un versamento oltre la quota non conta due volte). Lo scaduto e le
 *   persone con uno scaduto dall'elenco «Rate scadute» ({@see ElencoRateScadute}, con il debito ereditato): la stessa cifra e le stesse persone della pagina
 *   che il link apre. Una persona che deve in due condomini conta due volte, una per condominio.
 * - **La liquidità**: «Disponibile oggi» della tesoreria ({@see DisponibilitaDiOggi::perCondominio()}), cioè il denaro di oggi meno i fondi che non si
 *   possono usare.
 * - **I sei mesi** (art. 1129 c. 9 c.c.): le persone ancora da seguire con la data dei sei mesi già passata, dalla lista dello studio
 *   ({@see SeiMesiPerAgire::perLoStudio()}); e i rendiconti da portare in assemblea, con la regola dei 180 giorni dalla fine dell'esercizio.
 * - **Le ritenute**: le deleghe F24 aperte (il loro «totale a debito», come «Da versare» della pagina «Ritenute e F24») e le ritenute dei pagamenti non
 *   ancora in una delega, raggruppate per scadenza con le regole della legge, come «Aggiorna scadenze».
 * - **Le fatture**: quelle aperte o pagate in parte e non contestate, al loro residuo (il netto a pagare meno i pagamenti e le compensazioni), come la
 *   tesoreria.
 *
 * **La regola della morosità** è una sola, per le due schede ({@see statoMorosita()}).
 */
final class LetturaDelloStudio
{
    /** La riscossione sotto la quale un condominio è critico, e quella sotto la quale chiede attenzione (percentuali). */
    public const RISCOSSIONE_CRITICA_SOTTO = 50.0;

    public const RISCOSSIONE_ATTENZIONE_SOTTO = 75.0;

    /** Le persone con i sei mesi già passati da cui un condominio è critico (con almeno una chiede attenzione). */
    public const SEI_MESI_CRITICO_DA = 2;

    /** La liquidità sotto la quale un condominio chiede attenzione (sotto zero è critico). */
    public const LIQUIDITA_ATTENZIONE_SOTTO_CENTS = 150_000;

    /** I giorni delle fatture: in scadenza entro 15 giorni chiede attenzione, scaduta da più di 30 è critica. */
    public const FATTURE_ENTRO_GIORNI = 15;

    public const FATTURE_CRITICHE_OLTRE_GIORNI = 30;

    /** @var array<string, array<int, mixed>> */
    private array $letto = [];

    private ?string $oggi = null;

    public function __construct(
        private readonly LetturaDebiti $debiti,
        private readonly ElencoRateScadute $rateScadute,
        private readonly SeiMesiPerAgire $seiMesi,
        private readonly DisponibilitaDiOggi $disponibilita,
    ) {}

    /** Il giorno dell'amministratore, letto una volta: tutte le cifre di una richiesta sono dello stesso giorno. */
    public function oggi(): string
    {
        return $this->oggi ??= DateHelper::oggiUtente();
    }

    /**
     * @return array{emesso:int, incassato:int, residuo:int, tasso:float, insoluto:int, posizioni:int}
     */
    public function riscossione(Condominio $condominio): array
    {
        return $this->letto['riscossione'][(int) $condominio->id] ??= $this->leggiRiscossione($condominio);
    }

    /** @return array{cifra:int, ha_casse:bool} */
    public function liquidita(Condominio $condominio): array
    {
        return $this->letto['liquidita'][(int) $condominio->id] ??= (function () use ($condominio) {
            $d = $this->disponibilita->perCondominio($condominio, $this->oggi());

            return ['cifra' => (int) $d['cifra'], 'ha_casse' => $d['righe'] !== []];
        })();
    }

    /**
     * Le persone ancora da seguire con la data dei sei mesi già passata (contate una volta anche se sono in più righe), e i rendiconti da portare in
     * assemblea della lista dello studio (non approvati, con la data dei 180 giorni passata o entro 60 giorni).
     *
     * @return array{oltre:int, rendiconti: list<array<string, mixed>>, troppe: bool}
     */
    public function seiMesi(Condominio $condominio): array
    {
        return $this->letto['sei_mesi'][(int) $condominio->id] ??= (function () use ($condominio) {
            $l = $this->seiMesi->perLoStudio($condominio, $this->oggi());
            $persone = [];
            foreach ($l['righe'] as $riga) {
                if ($riga['colore'] !== 'passata') {
                    continue;
                }
                foreach ($riga['persone'] as $p) {
                    $persone[(int) $p['anagrafica_id']] = true;
                }
            }

            return ['oltre' => count($persone), 'rendiconti' => $l['rendiconti'], 'troppe' => $l['troppe'] !== null];
        })();
    }

    /**
     * Le deleghe F24 aperte, con il loro totale a debito, e le ritenute non ancora in una delega per scadenza. `cents` è tutto il da versare;
     * `scadute` e `scadute_cents` contano e sommano le sole voci con la scadenza prima di oggi.
     *
     * @return array{deleghe: list<array{id:int, data:?string, cents:int, stato:string}>, fuori: list<array{data:string, cents:int}>, cents:int, scadute:int, scadute_cents:int}
     */
    public function ritenute(Condominio $condominio): array
    {
        return $this->letto['ritenute'][(int) $condominio->id] ??= (function () use ($condominio) {
            $deleghe = DelegaF24::delCondominio((int) $condominio->id)->aperte()->orderBy('data_scadenza')->orderBy('id')
                ->get(['id', 'data_scadenza', 'totale_debito', 'stato'])
                ->map(fn (DelegaF24 $d) => ['id' => (int) $d->id, 'data' => $d->data_scadenza?->toDateString(), 'cents' => (int) $d->totale_debito,
                    'stato' => $d->stato instanceof \BackedEnum ? (string) $d->stato->value : (string) $d->stato])
                ->values()->all();
            $fuori = [];
            $scoperte = app(GeneraDelegheF24Action::class)->ritenuteDaVersare($condominio)->filter(fn ($r) => $r['data_pagamento'] !== null)->values();
            foreach ($scoperte->isEmpty() ? [] : app(PlafondRitenuteService::class)->raggruppaPerScadenza($scoperte->all()) as $gruppo) {
                if ((int) $gruppo['importo'] > 0) {
                    $fuori[] = ['data' => $gruppo['scadenza']->toDateString(), 'cents' => (int) $gruppo['importo']];
                }
            }
            $oggi = $this->oggi();
            $passate = [...array_filter($deleghe, fn ($d) => $d['data'] !== null && $d['data'] < $oggi), ...array_filter($fuori, fn ($f) => $f['data'] < $oggi)];

            return ['deleghe' => $deleghe, 'fuori' => $fuori, 'scadute' => count($passate), 'scadute_cents' => (int) array_sum(array_column($passate, 'cents')),
                'cents' => (int) array_sum(array_column($deleghe, 'cents')) + (int) array_sum(array_column($fuori, 'cents'))];
        })();
    }

    /**
     * Le fatture dei fornitori da pagare, al residuo: aperte o pagate in parte, non contestate, con una scadenza; senza le note di credito.
     *
     * @param  list<int>|null  $condomini
     * @return Collection<int, array{id:int, condominio_id:int, numero:string, fornitore:string, data:string, residuo:int, parziale:bool}>
     */
    public function fattureDaPagare(?array $condomini): Collection
    {
        return FatturaPassiva::query()
            ->withSum('allocazioniPagamento', 'importo_allocato')
            ->with('fornitore:id,ragione_sociale')
            ->when($condomini !== null, fn ($q) => $q->whereIn('condominio_id', $condomini ?: [0]))
            ->where('tipo_documento', 'fattura')
            ->whereIn('stato_pagamento', [StatoPagamentoFattura::APERTA->value, StatoPagamentoFattura::PARZIALE->value])
            ->where('stato_approvazione', '!=', 'contestata')
            ->whereNotNull('data_scadenza')
            ->orderBy('data_scadenza')->orderBy('id')
            ->get()
            ->map(fn (FatturaPassiva $f) => [
                'id' => (int) $f->id,
                'condominio_id' => (int) $f->condominio_id,
                'numero' => trim((string) ($f->numero_documento ?? '')),
                'fornitore' => (string) ($f->fornitore?->ragione_sociale ?? 'Fornitore'),
                'data' => $f->data_scadenza->toDateString(),
                'residuo' => (int) $f->netto_a_pagare - (int) ($f->allocazioni_pagamento_sum_importo_allocato ?? 0),
                'parziale' => ($f->stato_pagamento instanceof \BackedEnum ? $f->stato_pagamento->value : (string) $f->stato_pagamento) === StatoPagamentoFattura::PARZIALE->value,
            ])
            ->filter(fn (array $f) => $f['residuo'] > 0)
            ->values();
    }

    /**
     * La regola della morosità, una sola per «Statistiche» e «Monitoraggio»: critico con la riscossione sotto il 50% o con almeno due persone oltre i sei
     * mesi; attenzione con la riscossione sotto il 75% o con una persona oltre i sei mesi. Senza niente di emesso la riscossione non dice niente.
     *
     * @return 'critico'|'attenzione'|null
     */
    public static function statoMorosita(int $emesso, float $tasso, int $oltreSeiMesi): ?string
    {
        $conEmesso = $emesso > 0;
        if (($conEmesso && $tasso < self::RISCOSSIONE_CRITICA_SOTTO) || $oltreSeiMesi >= self::SEI_MESI_CRITICO_DA) {
            return 'critico';
        }
        if (($conEmesso && $tasso < self::RISCOSSIONE_ATTENZIONE_SOTTO) || $oltreSeiMesi > 0) {
            return 'attenzione';
        }

        return null;
    }

    /** @return array{emesso:int, incassato:int, residuo:int, tasso:float, insoluto:int, posizioni:int} */
    private function leggiRiscossione(Condominio $condominio): array
    {
        $cid = (int) $condominio->id;
        $piani = PianoRate::query()->where('condominio_id', $cid)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $emesso = 0;
        $residuo = 0;
        foreach ($piani === [] ? [] : $this->debiti->quoteDeiPiani($cid, $piani, $this->oggi()) as $perGestione) {
            foreach (['quote', 'pregresso'] as $parte) {
                $emesso += (int) $perGestione[$parte]['emesse'] - (int) $perGestione[$parte]['riportate'];
                $residuo += (int) $perGestione[$parte]['non_pagate'];
            }
        }
        $emesso = max(0, $emesso);
        $incassato = max(0, $emesso - $residuo);

        $insoluto = 0;
        $posizioni = 0;
        foreach ($this->rateScadute->righeABlocchi($condominio, $this->rateScadute->filtriNormalizzati(['alla' => $this->oggi()]), null, false, 250) as $blocco) {
            $insoluto += (int) $blocco->sum('importo');
            $posizioni += $blocco->count();
        }

        return [
            'emesso' => $emesso,
            'incassato' => $incassato,
            'residuo' => $residuo,
            'tasso' => $emesso > 0 ? round($incassato / $emesso * 100, 1) : 0.0,
            'insoluto' => $insoluto,
            'posizioni' => $posizioni,
        ];
    }
}

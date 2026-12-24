<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Dashboard;

use App\Enums\Assemblee\StatoAssemblea;
use App\Helpers\MoneyHelper;
use App\Models\Assemblee\Assemblea;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\User;
use App\Services\Assemblee\AccessoAlleAssemblee;
use App\Services\Gestionale\Debiti\SeiMesiPerAgire;
use Carbon\CarbonImmutable;

/**
 * La scheda «Monitoraggio» della dashboard dello studio: per ogni condominio le verifiche di cinque aree, con la gravità e il link al modulo del
 * gestionale. Le cifre vengono dalle letture del gestionale ({@see LetturaDelloStudio}); la forma è quella che la pagina legge
 * (`resources/js/lib/dashboard/scadenzeMonitoraggio.ts`). Centesimi interi; il giorno è quello dell'amministratore.
 *
 * Le soglie (ogni area le dice in `criterio`):
 * - **Liquidità** («Disponibile oggi» della tesoreria, con almeno una cassa): sotto zero critico; da zero a sotto € 1.500,00 attenzione.
 * - **Morosità** ({@see LetturaDelloStudio::statoMorosita()}, la stessa regola delle «Statistiche»): critico con la riscossione sotto il 50% o con almeno
 *   due persone oltre i sei mesi; attenzione sotto il 75% o con una persona oltre i sei mesi.
 * - **Fisco e F24** (le deleghe aperte e le ritenute non ancora in una delega): critico se una scadenza è passata, e fra parentesi la somma delle sole
 *   voci scadute; altrimenti attenzione, con tutto il da versare.
 * - **Fornitori** (le fatture al residuo): critico con una fattura scaduta da più di 30 giorni (il trentesimo giorno è ancora attenzione); attenzione con
 *   una scaduta o in scadenza entro 15 giorni.
 * - **Adempimenti**: il rendiconto di un esercizio finito e non approvato entro 180 giorni dalla fine ({@see SeiMesiPerAgire::dataDelRendiconto()}): critico
 *   dopo quella data, attenzione nei 60 giorni prima ({@see SeiMesiPerAgire::GIORNI_COMPITO}); a chi vede le assemblee, dopo il 30 giugno, «nessuna
 *   assemblea nell'anno» per un condominio con l'esercizio in corso e nessuna assemblea non annullata nell'anno (attenzione), solo se il condominio ha
 *   già un'assemblea nel programma, di qualunque anno e non annullata (decisione 1454 (2)): chi tiene le assemblee fuori dal programma non lo riceve.
 *
 * Nelle frasi, fra «€» e la cifra c'è uno spazio che non va a capo ({@see euro()}).
 */
final class StudioMonitoraggioService
{
    public const AREE = ['liquidita', 'morosita', 'f24', 'fornitori', 'adempimenti'];

    /** Le soglie di ogni area, scritte come la pagina le mostra. */
    public const CRITERI = [
        'liquidita' => "Disponibile oggi sotto €\u{00A0}0,00 (critico) o sotto €\u{00A0}1.500,00 (attenzione)",
        'morosita' => 'Riscossione sotto il 50% o due persone oltre i sei mesi (critico); sotto il 75% o una persona oltre i sei mesi (attenzione)',
        'f24' => 'Deleghe F24 o ritenute da versare: con una scadenza passata critico, altrimenti attenzione',
        'fornitori' => 'Fatture scadute da più di 30 giorni (critico), scadute o in scadenza entro 15 giorni (attenzione)',
        'adempimenti' => 'Rendiconto non approvato oltre i 180 giorni dalla fine dell\'esercizio (critico) o nei 60 giorni prima (attenzione); nessuna assemblea nell\'anno dopo il 30 giugno, dove le assemblee si tengono nel programma (attenzione)',
    ];

    public function __construct(private readonly LetturaDelloStudio $lettura) {}

    /**
     * @return array{riepilogo: array<string, int>, aree: list<array{key:string, condomini_count:int, critici_count:int, criterio:string}>, condomini: list<array<string, mixed>>}
     */
    public function calcola(?int $condominioId, ?User $chi): array
    {
        $oggiStr = $this->lettura->oggi();
        $oggi = CarbonImmutable::parse($oggiStr, 'UTC');
        $trentaGiorniFa = $oggi->subDays(LetturaDelloStudio::FATTURE_CRITICHE_OLTRE_GIORNI)->format('Y-m-d');
        $fra15 = $oggi->addDays(LetturaDelloStudio::FATTURE_ENTRO_GIORNI)->format('Y-m-d');
        $dopoIl30Giugno = $oggiStr > $oggi->format('Y').'-06-30';

        $condomini = Condominio::query()->when($condominioId !== null, fn ($q) => $q->whereKey($condominioId))
            ->withCount('immobili')->orderBy('nome')->get(['id', 'nome']);
        $ids = $condomini->pluck('id')->map(fn ($id) => (int) $id)->all();
        $fatture = $this->lettura->fattureDaPagare($ids)->filter(fn (array $f) => $f['data'] <= $fra15)->groupBy('condominio_id');

        // L'assemblea dell'anno, solo a chi vede le assemblee e solo dopo il 30 giugno; solo nei condomini che usano le assemblee del programma, cioè che
        // ne hanno almeno una non annullata, di qualunque anno (decisione 1454 (2)). Una query per tutti i condomini: per ognuno, se ne ha e se ne ha
        // nell'anno.
        $senzaAssemblea = [];
        if ($dopoIl30Giugno && AccessoAlleAssemblee::vede($chi) && $ids !== []) {
            $conEsercizio = Esercizio::query()->whereIn('condominio_id', $ids)->where('stato', Esercizio::IN_CORSO)->distinct()->pluck('condominio_id')
                ->map(fn ($id) => (int) $id)->all();
            $assemblee = Assemblea::query()->whereIn('condominio_id', $ids)
                ->where('stato', '!=', StatoAssemblea::ANNULLATA->value)
                ->groupBy('condominio_id')
                ->selectRaw('condominio_id, SUM(CASE WHEN data BETWEEN ? AND ? THEN 1 ELSE 0 END) as nell_anno',
                    [$oggi->startOfYear()->format('Y-m-d'), $oggi->endOfYear()->format('Y-m-d')])
                ->toBase()->get();
            $usanoLeAssemblee = $assemblee->pluck('condominio_id')->map(fn ($id) => (int) $id)->all();
            $conAssemblea = $assemblee->filter(fn ($r) => (int) $r->nell_anno > 0)->pluck('condominio_id')->map(fn ($id) => (int) $id)->all();
            $senzaAssemblea = array_fill_keys(array_diff(array_intersect($conEsercizio, $usanoLeAssemblee), $conAssemblea), true);
        }

        $aree = array_fill_keys(self::AREE, ['condomini_count' => 0, 'critici_count' => 0]);
        $conteggi = ['critico' => 0, 'attenzione' => 0, 'regolare' => 0];
        $verifiche = 0;
        $righe = [];

        foreach ($condomini as $condominio) {
            $cid = (int) $condominio->id;
            $anomalie = [];

            // 1. Liquidità
            $liq = $this->lettura->liquidita($condominio);
            if ($liq['ha_casse'] && $liq['cifra'] < 0) {
                // «Negativo» dice già il segno: la cifra senza il meno.
                $anomalie[] = $this->anomalia('liquidita', 'Liquidità', 'Saldo negativo '.self::euro(abs($liq['cifra'])), 'critico',
                    route('admin.gestionale.casse.index', ['condominio' => $cid]));
            } elseif ($liq['ha_casse'] && $liq['cifra'] < LetturaDelloStudio::LIQUIDITA_ATTENZIONE_SOTTO_CENTS) {
                $anomalie[] = $this->anomalia('liquidita', 'Liquidità', 'Disponibilità ridotta ('.self::euro($liq['cifra']).')', 'attenzione',
                    route('admin.gestionale.casse.index', ['condominio' => $cid]));
            }

            // 2. Morosità
            $r = $this->lettura->riscossione($condominio);
            $sm = $this->lettura->seiMesi($condominio);
            $gravita = LetturaDelloStudio::statoMorosita($r['emesso'], $r['tasso'], $sm['oltre']);
            if ($gravita !== null) {
                $parti = $r['emesso'] > 0 ? [round($r['tasso']).'% riscosso'] : [];
                $parti[] = $sm['oltre'] > 0
                    ? ($sm['oltre'] === 1 ? '1 persona oltre i sei mesi' : $sm['oltre'].' persone oltre i sei mesi')
                    : 'scaduto '.self::euro($r['insoluto']);
                $anomalie[] = $this->anomalia('morosita', 'Morosità', implode(' · ', $parti), $gravita,
                    route('admin.gestionale.rate-scadute.index', ['condominio' => $cid]));
            }

            // 3. Fisco e F24
            $rit = $this->lettura->ritenute($condominio);
            $quante = count($rit['deleghe']) + count($rit['fuori']);
            if ($quante > 0) {
                $url = route('admin.gestionale.f24.index', ['condominio' => $cid]);
                if ($rit['scadute'] > 0) {
                    // Fra parentesi solo le voci scadute, non tutto il da versare.
                    $testo = $rit['scadute'].' '.($rit['scadute'] === 1 ? 'scadenza passata' : 'scadenze passate').' ('.self::euro($rit['scadute_cents']).')';
                    $anomalie[] = $this->anomalia('f24', 'Fisco e F24', $testo, 'critico', $url);
                } else {
                    $date = array_filter([...array_column($rit['deleghe'], 'data'), ...array_column($rit['fuori'], 'data')]);
                    $prossima = $date === [] ? '' : ' · scad. '.CarbonImmutable::parse(min($date))->format('d/m');
                    $testo = $quante.' '.($quante === 1 ? 'versamento da fare' : 'versamenti da fare').' ('.self::euro($rit['cents']).$prossima.')';
                    $anomalie[] = $this->anomalia('f24', 'Fisco e F24', $testo, 'attenzione', $url);
                }
            }

            // 4. Fornitori, al residuo
            $sue = $fatture->get($cid, collect());
            if ($sue->isNotEmpty()) {
                $scadute = $sue->filter(fn ($f) => $f['data'] < $oggiStr);
                // «Da più di 30 giorni»: scaduta prima di trenta giorni fa. Al trentesimo giorno è ancora attenzione.
                $oltre30 = $scadute->filter(fn ($f) => $f['data'] < $trentaGiorniFa);
                $url = route('admin.gestionale.fatture.index', ['condominio' => $cid]);
                if ($scadute->isNotEmpty()) {
                    $n = $scadute->count();
                    $testo = $n.' '.($n === 1 ? 'fattura scaduta' : 'fatture scadute').' ('.self::euro((int) $scadute->sum('residuo')).')';
                    $anomalie[] = $this->anomalia('fornitori', 'Fornitori', $testo, $oltre30->isNotEmpty() ? 'critico' : 'attenzione', $url);
                } else {
                    $n = $sue->count();
                    $testo = $n.' '.($n === 1 ? 'fattura in scadenza' : 'fatture in scadenza').' entro 15 gg ('.self::euro((int) $sue->sum('residuo')).')';
                    $anomalie[] = $this->anomalia('fornitori', 'Fornitori', $testo, 'attenzione', $url);
                }
            }

            // 5. Il rendiconto entro 180 giorni, e l'assemblea dell'anno
            $rendiconto = collect($sm['rendiconti'])->first(fn ($x) => $x['stato'] !== 'approvata' && $x['giorni'] <= SeiMesiPerAgire::GIORNI_COMPITO);
            if ($rendiconto !== null) {
                $data = CarbonImmutable::parse($rendiconto['data'])->format('d/m/Y');
                $nome = (string) $rendiconto['esercizio']['nome'];
                $anomalie[] = $rendiconto['giorni'] < 0
                    ? $this->anomalia('adempimenti', 'Rendiconto', "Rendiconto «{$nome}» non approvato: i 180 giorni sono finiti il {$data}", 'critico', $rendiconto['url'])
                    : $this->anomalia('adempimenti', 'Rendiconto', "Rendiconto «{$nome}» da portare in assemblea entro il {$data}", 'attenzione', $rendiconto['url']);
            } elseif (isset($senzaAssemblea[$cid])) {
                $anomalie[] = $this->anomalia('adempimenti', 'Assemblee', 'Nessuna assemblea registrata nell’anno corrente', 'attenzione',
                    route('admin.gestionale.assemblee.index', ['condominio' => $cid]));
            }

            usort($anomalie, static fn (array $a, array $b) => ($a['gravita'] === 'critico' ? 0 : 1) <=> ($b['gravita'] === 'critico' ? 0 : 1));
            $stato = collect($anomalie)->contains('gravita', 'critico') ? 'critico' : ($anomalie !== [] ? 'attenzione' : 'regolare');
            $conteggi[$stato]++;
            $verifiche += count($anomalie);
            foreach (collect($anomalie)->groupBy('area') as $area => $diArea) {
                $aree[$area]['condomini_count']++;
                if ($diArea->contains('gravita', 'critico')) {
                    $aree[$area]['critici_count']++;
                }
            }

            $gestionaleUrl = route('admin.gestionale.index', ['condominio' => $cid]);
            $righe[] = [
                'id' => $cid,
                'nome' => (string) $condominio->nome,
                'unita' => (int) $condominio->immobili_count,
                'riscossione' => $r['emesso'] > 0 ? $r['tasso'] : 0.0,
                'emesso_cents' => $r['emesso'],
                'insoluto_cents' => $r['insoluto'],
                'liquidita_cents' => $liq['cifra'],
                'stato' => $stato,
                'anomalie' => $anomalie,
                'azione_principale' => $anomalie !== [] ? $this->azione($anomalie[0]) : ['label' => 'Gestionale', 'url' => $gestionaleUrl],
                'gestionale_url' => $gestionaleUrl,
            ];
        }

        $peso = ['critico' => 0, 'attenzione' => 1, 'regolare' => 2];
        usort($righe, static fn (array $a, array $b) => $peso[$a['stato']] <=> $peso[$b['stato']]
            ?: count($b['anomalie']) <=> count($a['anomalie'])
            ?: strcmp($a['nome'], $b['nome']));

        return [
            'riepilogo' => [
                'totale_condomini' => count($righe),
                'regolari' => $conteggi['regolare'],
                'attenzione' => $conteggi['attenzione'],
                'critici' => $conteggi['critico'],
                'verifiche_aperte' => $verifiche,
            ],
            'aree' => array_map(fn (string $k) => ['key' => $k] + $aree[$k] + ['criterio' => self::CRITERI[$k]], self::AREE),
            'condomini' => $righe,
        ];
    }

    /** Una cifra nelle frasi del Monitoraggio: come {@see MoneyHelper::format()}, con lo spazio che non va a capo fra «€» e la cifra. */
    private static function euro(int $cents): string
    {
        return str_replace('€ ', "€\u{00A0}", MoneyHelper::format($cents));
    }

    /** @return array{area:string, label:string, testo:string, gravita:string, url:string} */
    private function anomalia(string $area, string $label, string $testo, string $gravita, string $url): array
    {
        return ['area' => $area, 'label' => $label, 'testo' => $testo, 'gravita' => $gravita, 'url' => $url];
    }

    /** @return array{label:string, url:string} */
    private function azione(array $anomalia): array
    {
        $label = match ($anomalia['area']) {
            'liquidita' => 'Conti',
            'morosita' => 'Rate scadute',
            'f24' => 'Ritenute e F24',
            'fornitori' => 'Fatture',
            'adempimenti' => $anomalia['label'] === 'Rendiconto' ? 'Rendiconto' : 'Assemblee',
            default => 'Gestionale',
        };

        return ['label' => $label, 'url' => $anomalia['url']];
    }
}

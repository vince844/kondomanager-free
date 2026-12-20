<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Dashboard;

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\TipoMovimentoContabile;
use App\Helpers\DateHelper;
use App\Models\Assemblee\Assemblea;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Segnalazione;
use App\Models\User;
use App\Services\Assemblee\AccessoAlleAssemblee;
use App\Services\Gestionale\Inbox\CompitoDellaSegnalazione;
use App\Services\Gestionale\RegistroContabilitaService;
use Carbon\CarbonImmutable;

/**
 * La scheda «Statistiche» della dashboard dello studio: la riscossione, lo scaduto, la liquidità e le ritenute di ogni condominio, il grafico delle entrate
 * e delle uscite per mese, e l'operatività (fatture, segnalazioni, assemblee). Le cifre vengono dalle letture del gestionale ({@see LetturaDelloStudio});
 * la forma è quella che la pagina legge (`resources/js/lib/dashboard/statisticheStudio.ts`). Centesimi interi.
 *
 * - **Il grafico per mese** dal registro di contabilità ({@see RegistroContabilitaService::registro()}), esercizio per esercizio: le entrate e le uscite
 *   delle casse reali (banca e contanti), senza i giroconti fra le casse. Uno storno sta nel mese della sua registrazione e toglie dalla colonna del
 *   movimento che storna: un versamento stornato nello stesso mese non conta. I mesi sono quelli del giorno dell'amministratore.
 * - **Le assemblee** solo a chi le vede ({@see AccessoAlleAssemblee::vede()}): agli altri zero su zero, e `assemblee_visibili` lo dice.
 * - **Le segnalazioni** chiuse negli ultimi 30 giorni, con la regola della pagina delle segnalazioni ({@see CompitoDellaSegnalazione::chiVede()}).
 * - **Lo stato** di ogni condominio con la regola della morosità ({@see LetturaDelloStudio::statoMorosita()}), la stessa del «Monitoraggio».
 * - **Gli F24 da versare** (`f24_aperti_cents`) sommano le deleghe aperte e le ritenute non ancora in una delega; la seconda parte arriva anche da sola
 *   (`f24_fuori_delega_cents`, decisione 1454 (1)), con quanti condomini la hanno e, se è uno solo, la sua pagina «Ritenute e F24», dove «Aggiorna
 *   scadenze» la mette in una delega.
 */
final class StudioStatisticheService
{
    private const MESI_IT = [
        1 => 'gen', 2 => 'feb', 3 => 'mar', 4 => 'apr',
        5 => 'mag', 6 => 'giu', 7 => 'lug', 8 => 'ago',
        9 => 'set', 10 => 'ott', 11 => 'nov', 12 => 'dic',
    ];

    public function __construct(
        private readonly LetturaDelloStudio $lettura,
        private readonly RegistroContabilitaService $registro,
    ) {}

    /**
     * @return array{
     *   riepilogo: array{emesso_cents:int, incassato_cents:int, tasso_riscossione:float, insoluto_cents:int, posizioni_scadute:int,
     *     scadute_oltre_6_mesi:int, liquidita_cents:int, uscite_periodo_cents:int},
     *   serie_mensile: list<array{chiave:string, etichetta:string, incassi_cents:int, uscite_cents:int}>,
     *   condomini_salute: list<array<string, mixed>>,
     *   operativita: array<string, mixed>
     * }
     */
    public function calcola(?int $condominioId, int $mesi, ?User $chi): array
    {
        $oggi = CarbonImmutable::parse($this->lettura->oggi(), 'UTC');
        $condomini = Condominio::query()
            ->when($condominioId !== null, fn ($q) => $q->whereKey($condominioId))
            ->withCount('immobili')
            ->orderBy('nome')
            ->get(['id', 'nome']);

        $salute = [];
        $oltre = 0;
        $posizioni = 0;
        foreach ($condomini as $condominio) {
            $cid = (int) $condominio->id;
            $r = $this->lettura->riscossione($condominio);
            $sm = $this->lettura->seiMesi($condominio);
            $oltre += $sm['oltre'];
            $posizioni += $r['posizioni'];
            $morosita = LetturaDelloStudio::statoMorosita($r['emesso'], $r['tasso'], $sm['oltre']);
            $salute[] = [
                'id' => $cid,
                'nome' => (string) $condominio->nome,
                'unita' => (int) $condominio->immobili_count,
                'emesso_cents' => $r['emesso'],
                'incassato_cents' => $r['incassato'],
                'tasso_riscossione' => $r['tasso'],
                'insoluto_cents' => $r['insoluto'],
                'liquidita_cents' => $this->lettura->liquidita($condominio)['cifra'],
                'stato' => $r['emesso'] === 0 && $r['insoluto'] === 0 ? 'senza_dati' : ($morosita ?? 'in_linea'),
                'gestionale_url' => route('admin.gestionale.index', ['condominio' => $cid]),
                'rate_scadute_url' => route('admin.gestionale.rate-scadute.index', ['condominio' => $cid]),
                'casse_url' => route('admin.gestionale.casse.index', ['condominio' => $cid]),
            ];
        }

        $emesso = (int) array_sum(array_column($salute, 'emesso_cents'));
        $incassato = (int) array_sum(array_column($salute, 'incassato_cents'));
        $serie = $this->serieMensile($condomini->all(), $oggi, $mesi);

        return [
            'riepilogo' => [
                'emesso_cents' => $emesso,
                'incassato_cents' => $incassato,
                'tasso_riscossione' => $emesso > 0 ? round($incassato / $emesso * 100, 1) : 0.0,
                'insoluto_cents' => (int) array_sum(array_column($salute, 'insoluto_cents')),
                'posizioni_scadute' => $posizioni,
                'scadute_oltre_6_mesi' => $oltre,
                'liquidita_cents' => (int) array_sum(array_column($salute, 'liquidita_cents')),
                'uscite_periodo_cents' => (int) array_sum(array_column($serie, 'uscite_cents')),
            ],
            'serie_mensile' => $serie,
            'condomini_salute' => $salute,
            'operativita' => $this->operativita($condomini->all(), $condominioId, $oggi, $chi),
        ];
    }

    /**
     * Le entrate e le uscite per mese dal registro di contabilità, negli ultimi `$mesi` mesi (da 1 a 24) fino a oggi.
     *
     * @param  list<Condominio>  $condomini
     * @return list<array{chiave:string, etichetta:string, incassi_cents:int, uscite_cents:int}>
     */
    private function serieMensile(array $condomini, CarbonImmutable $oggi, int $mesi): array
    {
        $mesi = max(1, min(24, $mesi));
        $primoMese = $oggi->startOfMonth()->subMonthsNoOverflow($mesi - 1);
        $da = $primoMese->format('Y-m-d');
        $a = $oggi->format('Y-m-d');

        $secchi = [];
        for ($i = 0; $i < $mesi; $i++) {
            $d = $primoMese->addMonthsNoOverflow($i);
            $secchi[$d->format('Y-m')] = ['chiave' => $d->format('Y-m'), 'etichetta' => self::MESI_IT[(int) $d->format('n')], 'incassi_cents' => 0, 'uscite_cents' => 0];
        }

        $giroconti = [TipoMovimentoContabile::GIROCONTO->value, TipoMovimentoContabile::STORNO_GIROCONTO->value];
        $storni = [...TipoMovimentoContabile::storniDiScrittura(), TipoMovimentoContabile::RETTIFICA->value];
        foreach ($condomini as $condominio) {
            $esercizi = Esercizio::query()->where('condominio_id', $condominio->id)
                ->where(fn ($q) => $q->whereNull('data_fine')->orWhere('data_fine', '>=', $da))
                ->where(fn ($q) => $q->whereNull('data_inizio')->orWhere('data_inizio', '<=', $a))
                ->get();
            foreach ($esercizi as $esercizio) {
                foreach ($this->registro->registro($esercizio, ['data_da' => $da, 'data_a' => $a]) as $riga) {
                    $tipo = $riga['tipo_movimento'] instanceof \BackedEnum ? $riga['tipo_movimento']->value : (string) $riga['tipo_movimento'];
                    $chiave = substr((string) $riga['data'], 0, 7);
                    if (in_array($tipo, $giroconti, true) || ! isset($secchi[$chiave])) {
                        continue;
                    }
                    $entrata = (int) ($riga['entrata'] ?? 0);
                    $uscita = (int) ($riga['uscita'] ?? 0);
                    if (in_array($tipo, $storni, true)) {
                        // Lo storno inverte il movimento: l'uscita di uno storno toglie un'entrata, l'entrata di uno storno toglie un'uscita.
                        $secchi[$chiave]['incassi_cents'] -= $uscita;
                        $secchi[$chiave]['uscite_cents'] -= $entrata;
                    } else {
                        $secchi[$chiave]['incassi_cents'] += $entrata;
                        $secchi[$chiave]['uscite_cents'] += $uscita;
                    }
                }
            }
        }

        // Uno storno di un movimento del mese prima può portare un mese sotto zero: il grafico non disegna barre negative.
        return array_values(array_map(fn (array $m) => ['chiave' => $m['chiave'], 'etichetta' => $m['etichetta'],
            'incassi_cents' => max(0, $m['incassi_cents']), 'uscite_cents' => max(0, $m['uscite_cents'])], $secchi));
    }

    /**
     * @param  list<Condominio>  $condomini
     * @return array<string, mixed>
     */
    private function operativita(array $condomini, ?int $condominioId, CarbonImmutable $oggi, ?User $chi): array
    {
        $ids = array_map(fn (Condominio $c) => (int) $c->id, $condomini);
        $nomi = array_combine($ids, array_map(fn (Condominio $c) => (string) $c->nome, $condomini)) ?: [];

        // Le ritenute: le deleghe aperte e le ritenute non ancora in una delega, al loro totale; la parte fuori delega anche da sola, per condominio.
        $f24Cents = 0;
        $f24Count = 0;
        $fuoriDelega = [];
        $deleghe = [];
        foreach ($condomini as $condominio) {
            $r = $this->lettura->ritenute($condominio);
            $f24Cents += $r['cents'];
            $f24Count += count($r['deleghe']) + count($r['fuori']);
            $fuori = (int) array_sum(array_column($r['fuori'], 'cents'));
            if ($fuori > 0) {
                $fuoriDelega[(int) $condominio->id] = $fuori;
            }
            foreach ($r['deleghe'] as $d) {
                $deleghe[] = $d + ['condominio_id' => (int) $condominio->id];
            }
        }
        usort($deleghe, fn ($x, $y) => [$x['data'] ?? '9999-12-31', $x['id']] <=> [$y['data'] ?? '9999-12-31', $y['id']]);

        // Le fatture da pagare scadute o in scadenza entro 30 giorni, al residuo.
        $fra30 = $oggi->addDays(30)->format('Y-m-d');
        $fatture = $this->lettura->fattureDaPagare($ids)->filter(fn (array $f) => $f['data'] <= $fra30);

        // Le segnalazioni aperte negli ultimi 30 giorni (dalla mezzanotte di Roma) e quante sono chiuse, fra quelle che chi legge vede.
        $vedeSegnalazioni = CompitoDellaSegnalazione::chiVede($chi);
        $segnalazioni = Segnalazione::query()
            ->when($condominioId !== null, fn ($q) => $q->where('condominio_id', $condominioId))
            ->where('created_at', '>=', DateHelper::inizioDelGiorno($oggi->format('Y-m-d'), -30))
            ->when(is_int($vedeSegnalazioni), fn ($q) => $q->where('created_by', $vedeSegnalazioni));
        [$segTotali, $segChiuse] = $vedeSegnalazioni === CompitoDellaSegnalazione::NESSUNA
            ? [0, 0]
            : [(clone $segnalazioni)->count(), (clone $segnalazioni)->where('stato', 'chiusa')->count()];

        // Le assemblee dell'anno dell'amministratore, solo a chi le vede.
        $vedeAssemblee = AccessoAlleAssemblee::vede($chi);
        [$assTotali, $assTenute] = [0, 0];
        if ($vedeAssemblee) {
            $assemblee = Assemblea::query()->when($condominioId !== null, fn ($q) => $q->where('condominio_id', $condominioId))
                ->whereBetween('data', [$oggi->startOfYear()->format('Y-m-d'), $oggi->endOfYear()->format('Y-m-d')])
                ->where('stato', '!=', StatoAssemblea::ANNULLATA->value);
            $assTotali = (clone $assemblee)->count();
            $assTenute = (clone $assemblee)->whereIn('stato', [StatoAssemblea::CHIUSA->value, StatoAssemblea::REGISTRATA_A_MANO->value])->count();
        }

        return [
            'f24_aperti_cents' => $f24Cents,
            'f24_aperti_count' => $f24Count,
            'f24_fuori_delega_cents' => (int) array_sum($fuoriDelega),
            'f24_fuori_delega_condomini' => count($fuoriDelega),
            'f24_fuori_delega_url' => count($fuoriDelega) === 1 ? route('admin.gestionale.f24.index', ['condominio' => array_key_first($fuoriDelega)]) : null,
            'fatture_scadenza_30gg_cents' => (int) $fatture->sum('residuo'),
            'fatture_scadenza_30gg_count' => $fatture->count(),
            'segnalazioni_chiuse_30gg' => $segChiuse,
            'segnalazioni_totali_30gg' => $segTotali,
            'segnalazioni_visibili' => $vedeSegnalazioni !== CompitoDellaSegnalazione::NESSUNA,
            'assemblee_anno_tenute' => $assTenute,
            'assemblee_anno_totali' => $assTotali,
            'assemblee_visibili' => $vedeAssemblee,
            'prossime_f24' => array_map(fn (array $d) => [
                'id' => $d['id'],
                'condominio' => $nomi[$d['condominio_id']] ?? '',
                'data_scadenza' => $d['data'],
                'saldo_cents' => $d['cents'],
                'stato' => $d['stato'],
                'gestionale_url' => route('admin.gestionale.f24.show', ['condominio' => $d['condominio_id'], 'delega' => $d['id']]),
            ], array_slice($deleghe, 0, 4)),
        ];
    }
}

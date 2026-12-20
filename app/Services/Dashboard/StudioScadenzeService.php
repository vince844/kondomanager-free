<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Dashboard;

use App\Enums\Assemblee\StatoAssemblea;
use App\Models\Assemblee\Assemblea;
use App\Models\Condominio;
use App\Models\User;
use App\Services\Assemblee\AccessoAlleAssemblee;
use App\Services\Gestionale\Debiti\ElencoRateScadute;
use App\Services\RecurrenceService;
use Carbon\CarbonImmutable;

/**
 * La scheda «Scadenze» della dashboard dello studio: ciò che è scaduto e ciò che scade nei prossimi 30 giorni, da cinque fonti del gestionale, in ordine di
 * data. La forma è quella che la pagina legge (`resources/js/lib/dashboard/scadenzeMonitoraggio.ts`). Centesimi interi; il giorno è quello
 * dell'amministratore.
 *
 * - **Fornitori**: le fatture da pagare scadute o in scadenza entro 30 giorni, al residuo ({@see LetturaDelloStudio::fattureDaPagare()}).
 * - **F24**: le deleghe aperte al loro totale a debito, e le ritenute non ancora in una delega alla scadenza della legge ({@see LetturaDelloStudio::ritenute()}).
 * - **Rate**: le rate emesse e non pagate che scadono da oggi a 30 giorni, dall'elenco «Rate scadute», vista «In scadenza» ({@see ElencoRateScadute}): una
 *   voce per rata del piano, con quanto resta da incassare. Le rate già scadute stanno nell'elenco «Rate scadute», non qui: la vista «In scadenza» non le
 *   mostra.
 * - **Assemblee** da oggi a 30 giorni, non annullate e non ancora tenute: solo a chi vede le assemblee ({@see AccessoAlleAssemblee::vede()}).
 * - **Agenda**: gli eventi dei prossimi 30 giorni con le regole dell'agenda ({@see RecurrenceService::getEventsInNextDays()}: le sedute solo a chi vede le
 *   assemblee, l'ora come si legge a Roma), solo a chi apre l'agenda. Le sedute di un'assemblea (`meta.seduta_id`, scritte da `AgendaDellAssemblea`) non
 *   ci sono: l'assemblea arriva una volta, dalla fonte «Assemblee». Chi non vede le assemblee non riceve né le une né le altre.
 *
 * Il riepilogo conta tutte le voci; l'elenco le porta tutte.
 */
final class StudioScadenzeService
{
    public function __construct(
        private readonly LetturaDelloStudio $lettura,
        private readonly ElencoRateScadute $rateScadute,
        private readonly RecurrenceService $recurrenceService,
    ) {}

    /**
     * @return array{oggi:string, riepilogo: array<string, int>, voci: list<array<string, mixed>>}
     */
    public function calcola(?int $condominioId, bool $includiAgenda, ?User $chi): array
    {
        $oggiStr = $this->lettura->oggi();
        $oggi = CarbonImmutable::parse($oggiStr, 'UTC')->startOfDay();
        $fra7Str = $oggi->addDays(7)->format('Y-m-d');
        $fra30Str = $oggi->addDays(30)->format('Y-m-d');
        $condomini = Condominio::query()->when($condominioId !== null, fn ($q) => $q->whereKey($condominioId))->orderBy('nome')->get(['id', 'nome']);
        $nomi = $condomini->pluck('nome', 'id')->map(fn ($n) => (string) $n)->all();
        $voce = fn (array $v) => $this->voce($v, $oggi, $fra7Str);

        $voci = [];

        // 1. Le fatture da pagare, al residuo.
        foreach ($this->lettura->fattureDaPagare(array_keys($nomi))->filter(fn (array $f) => $f['data'] <= $fra30Str) as $f) {
            $voci[] = $voce([
                'id' => 'fattura-'.$f['id'], 'data' => $f['data'], 'tipo' => 'fornitori',
                'titolo' => $f['numero'] !== '' ? "Fattura {$f['numero']} · {$f['fornitore']}" : "Fattura {$f['fornitore']}",
                'dettaglio' => $f['parziale'] ? 'Pagamento parziale · saldo residuo' : 'Fattura fornitore da saldare',
                'condominio_id' => $f['condominio_id'], 'condominio' => $nomi[$f['condominio_id']] ?? '', 'importo_cents' => $f['residuo'], 'uscita' => true,
                'azione_label' => 'Fattura', 'url' => route('admin.gestionale.fatture.show', ['condominio' => $f['condominio_id'], 'fattura' => $f['id']]),
            ]);
        }

        foreach ($condomini as $condominio) {
            $cid = (int) $condominio->id;

            // 2. Le deleghe F24 aperte e le ritenute non ancora in una delega.
            $ritenute = $this->lettura->ritenute($condominio);
            foreach ($ritenute['deleghe'] as $d) {
                if ($d['data'] === null || $d['data'] > $fra30Str) {
                    continue;
                }
                $voci[] = $voce([
                    'id' => 'f24-'.$d['id'], 'data' => $d['data'], 'tipo' => 'f24', 'titolo' => 'Delega F24 ritenute fiscali',
                    'dettaglio' => $d['stato'] === 'bozza' ? 'Delega in bozza da confermare e versare' : 'Delega confermata da versare',
                    'condominio_id' => $cid, 'condominio' => $nomi[$cid] ?? '', 'importo_cents' => $d['cents'], 'uscita' => true,
                    'azione_label' => 'Ritenute e F24', 'url' => route('admin.gestionale.f24.show', ['condominio' => $cid, 'delega' => $d['id']]),
                ]);
            }
            foreach ($ritenute['fuori'] as $g) {
                if ($g['data'] > $fra30Str) {
                    continue;
                }
                $voci[] = $voce([
                    'id' => 'ritenute-'.$cid.'-'.$g['data'], 'data' => $g['data'], 'tipo' => 'f24', 'titolo' => 'Ritenute da versare',
                    'dettaglio' => 'Ritenute dei pagamenti non ancora in una delega',
                    'condominio_id' => $cid, 'condominio' => $nomi[$cid] ?? '', 'importo_cents' => $g['cents'], 'uscita' => true,
                    'azione_label' => 'Ritenute e F24', 'url' => route('admin.gestionale.f24.index', ['condominio' => $cid]),
                ]);
            }

            // 3. Le rate che scadono nei prossimi 30 giorni, con quanto resta da incassare: una voce per rata del piano.
            $perRata = [];
            $filtri = $this->rateScadute->filtriNormalizzati(['alla' => $oggiStr, 'vista' => ElencoRateScadute::VISTA_IN_SCADENZA, 'giorni' => 30]);
            foreach ($this->rateScadute->righeABlocchi($condominio, $filtri, null, false, 250) as $blocco) {
                foreach ($blocco as $riga) {
                    foreach ($riga['rate'] as $r) {
                        $k = ($r['piano_rate_id'] ?? 0).'|'.($r['numero_rata'] ?? 0).'|'.$r['scadenza'];
                        $perRata[$k] ??= ['data' => (string) $r['scadenza'], 'piano' => (string) ($r['piano'] ?? ''), 'numero' => (int) ($r['numero_rata'] ?? 0),
                            'rata_id' => (int) ($r['rata_id'] ?? 0), 'residuo' => 0, 'persone' => []];
                        $perRata[$k]['residuo'] += (int) $r['residuo'];
                        $perRata[$k]['persone'][(int) $riga['anagrafica_id']] = true;
                    }
                }
            }
            foreach ($perRata as $r) {
                $quante = count($r['persone']);
                $voci[] = $voce([
                    'id' => 'rata-'.$cid.'-'.$r['rata_id'].'-'.$r['data'], 'data' => $r['data'], 'tipo' => 'rate',
                    'titolo' => trim("Rata n. {$r['numero']}".($r['piano'] !== '' ? " · {$r['piano']}" : '')),
                    'dettaglio' => 'Da incassare · '.($quante === 1 ? '1 persona' : "{$quante} persone"),
                    'condominio_id' => $cid, 'condominio' => $nomi[$cid] ?? '', 'importo_cents' => $r['residuo'], 'uscita' => false,
                    'azione_label' => 'Rate in scadenza',
                    'url' => route('admin.gestionale.rate-scadute.index', ['condominio' => $cid, 'vista' => ElencoRateScadute::VISTA_IN_SCADENZA]),
                ]);
            }
        }

        // 4. Le assemblee dei prossimi 30 giorni, solo a chi le vede.
        $vedeLeAssemblee = AccessoAlleAssemblee::vede($chi);
        if ($vedeLeAssemblee) {
            $assemblee = Assemblea::query()
                ->whereIn('condominio_id', array_keys($nomi) ?: [0])
                ->whereNotNull('data')
                ->whereBetween('data', [$oggiStr, $fra30Str])
                ->whereNotIn('stato', [StatoAssemblea::ANNULLATA->value, StatoAssemblea::CHIUSA->value, StatoAssemblea::REGISTRATA_A_MANO->value])
                ->orderBy('data')->orderBy('id')
                ->get(['id', 'condominio_id', 'tipo', 'stato', 'data', 'luogo']);
            foreach ($assemblee as $a) {
                $statoLabel = $a->stato?->parola() ?? '';
                $luogo = trim((string) ($a->luogo ?? ''));
                $dettaglio = implode(' · ', array_filter([$statoLabel, $luogo], fn ($x) => $x !== ''));
                $voci[] = $voce([
                    'id' => 'assemblea-'.$a->id, 'data' => $a->data->format('Y-m-d'), 'tipo' => 'assemblee',
                    'titolo' => trim('Assemblea '.($a->tipo?->parola() ?? '')), 'dettaglio' => $dettaglio !== '' ? $dettaglio : 'Riunione programmata',
                    'condominio_id' => (int) $a->condominio_id, 'condominio' => $nomi[(int) $a->condominio_id] ?? '', 'importo_cents' => null, 'uscita' => false,
                    'azione_label' => 'Assemblea', 'url' => route('admin.gestionale.assemblee.show', ['condominio' => $a->condominio_id, 'assemblea' => $a->id]),
                ]);
            }
        }

        // 5. L'agenda dei prossimi 30 giorni, con le regole dell'agenda.
        if ($includiAgenda) {
            $filtri = ['exclude_type' => 'scadenza_rata_condomino'] + ($condominioId !== null ? ['condominio_id' => $condominioId] : []);
            foreach ($this->recurrenceService->getEventsInNextDays(days: 30, filters: $filtri) as $evento) {
                $quando = $evento->occurs_at ?? $evento->start_time;
                if ($quando === null) {
                    continue;
                }
                // Una seduta dell'assemblea: l'assemblea c'è già, dalla fonte «Assemblee». Altrimenti due convocazioni facevano tre voci.
                $meta = is_array($evento->meta ?? null) ? $evento->meta : (json_decode((string) ($evento->meta ?? ''), true) ?: []);
                if ($vedeLeAssemblee && ! empty($meta['seduta_id'])) {
                    continue;
                }
                // L'ora dell'agenda è scritta come si legge (`DateHelper::comeSiLegge()`): il giorno e l'ora si prendono così come sono.
                $istante = CarbonImmutable::parse($quando);
                $dataStr = $istante->format('Y-m-d');
                if ($dataStr < $oggiStr || $dataStr > $fra30Str) {
                    continue;
                }
                $condEvento = $evento->relationLoaded('condomini') ? $evento->condomini->first() : null;
                $ora = $istante->format('H:i');
                $voci[] = $voce([
                    'id' => 'evento-'.($evento->id ?? 0).'-'.$dataStr, 'data' => $dataStr, 'tipo' => 'agenda',
                    'titolo' => (string) ($evento->title ?? 'Appuntamento in agenda'),
                    'dettaglio' => $ora !== '00:00' ? "Appuntamento in agenda · ore {$ora}" : 'Appuntamento in agenda',
                    'condominio_id' => $condEvento ? (int) $condEvento->id : null, 'condominio' => $condEvento ? (string) $condEvento->nome : 'Studio',
                    'importo_cents' => null, 'uscita' => false, 'azione_label' => 'Agenda', 'url' => route('admin.eventi.index'),
                ]);
            }
        }

        usort($voci, static fn (array $a, array $b) => strcmp($a['data'], $b['data']) ?: strcmp($a['id'], $b['id']));

        $scadute = array_filter($voci, static fn (array $v) => $v['orizzonte'] === 'scadute');
        $uscite = array_filter($voci, static fn (array $v) => $v['uscita']);

        return [
            'oggi' => $oggiStr,
            'riepilogo' => [
                'scadute_count' => count($scadute),
                'scadute_cents' => (int) array_sum(array_map(static fn (array $v) => (int) ($v['importo_cents'] ?? 0), $scadute)),
                'prossimi_7gg_count' => count(array_filter($voci, static fn (array $v) => $v['orizzonte'] === '7gg')),
                'prossimi_30gg_count' => count(array_filter($voci, static fn (array $v) => $v['orizzonte'] !== 'scadute')),
                'uscite_previste_cents' => (int) array_sum(array_map(static fn (array $v) => (int) ($v['importo_cents'] ?? 0), $uscite)),
                'uscite_previste_count' => count($uscite),
            ],
            'voci' => $voci,
        ];
    }

    /** Una voce con l'orizzonte e i giorni da oggi (negativi per le scadute), dai giorni del calendario. */
    private function voce(array $v, CarbonImmutable $oggi, string $fra7Str): array
    {
        $delta = (int) $oggi->diffInDays(CarbonImmutable::parse($v['data'], 'UTC')->startOfDay(), false);

        return [
            'id' => $v['id'],
            'data' => $v['data'],
            'orizzonte' => $delta < 0 ? 'scadute' : ($v['data'] <= $fra7Str ? '7gg' : '30gg'),
            'giorni_delta' => $delta,
            'tipo' => $v['tipo'],
            'titolo' => $v['titolo'],
            'dettaglio' => $v['dettaglio'],
            'condominio_id' => $v['condominio_id'],
            'condominio' => $v['condominio'],
            'importo_cents' => $v['importo_cents'],
            'uscita' => $v['uscita'],
            'azione_label' => $v['azione_label'],
            'url' => $v['url'],
        ];
    }
}

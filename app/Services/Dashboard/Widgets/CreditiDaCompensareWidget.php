<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Dashboard\Widgets;

use App\Contracts\DashboardWidget;
use App\Services\Gestionale\AccontiDellePersone;
use App\Services\Gestionale\CreditoService;
use Illuminate\Support\Collection;

class CreditiDaCompensareWidget implements DashboardWidget
{
    private ?Collection $cache = null;

    private ?array $accontiCache = null;

    public function __construct(
        private readonly CreditoService $creditoService,
        private readonly AccontiDellePersone $acconti,
    ) {}

    public function key(): string
    {
        return 'crediti_da_compensare';
    }

    public function isVisible(int $condominioId): bool
    {
        // Nascosto se non c'è nessun credito da segnalare, come suggerito
        // dal contratto (stesso principio del Radar Salute Contabile).
        return $this->crediti($condominioId)->isNotEmpty() || $this->accontiDa($condominioId) !== [];
    }

    public function payload(int $condominioId): array
    {
        return [...$this->creditiInPayload($condominioId), ...$this->accontiInPayload($condominioId)];
    }

    /**
     * Gli acconti ancora da scalare (decisione 1311, Coda 1042), una riga per persona e gestione, dopo i crediti: chi ha versato senza avere ancora una
     * rata. Non c'è niente da compensare adesso (lo scalo lo propone l'emissione della prima rata): la riga porta all'estratto conto. Per l'acconto
     * dove la persona non ha quote (`senza_quote`, decisioni 1354 e 1358) la riga ha «Sposta…» e «Rimborsa…»: la pagina apre le due finestre con la
     * gestione e legge il resto dal server; `saldo` e `utile` (la parte che si può spostare) sono in centesimi.
     *
     * @return list<array<string, mixed>>
     */
    private function accontiInPayload(int $condominioId): array
    {
        $righe = $this->accontiDa($condominioId);
        if ($righe === []) {
            return [];
        }
        $nomi = \Illuminate\Support\Facades\DB::table('anagrafiche')->whereIn('id', array_unique(array_column($righe, 'anagrafica_id')))->pluck('nome', 'id');
        $unita = \Illuminate\Support\Facades\DB::table('immobili')->whereIn('id', array_filter(array_column($righe, 'immobile_id')))->pluck('nome', 'id');

        return array_map(fn (array $a) => [
            'chiave'                 => "acconto-{$a['anagrafica_id']}-{$a['gestione_id']}",
            'acconto'                => true,
            'anagrafica_id'          => $a['anagrafica_id'],
            'gestione_id'            => $a['gestione_id'],
            'gestione'               => $a['gestione'],
            'saldo'                  => $a['saldo'],
            'utile'                  => (int) ($a['utile'] ?? $a['saldo'] - ($a['anno_dopo'] ?? 0)),
            'senza_quote'            => (bool) ($a['senza_quote'] ?? false),
            'azionabile'             => false,
            'nome'                   => (string) ($nomi[$a['anagrafica_id']] ?? ''),
            'unita'                  => $a['immobile_id'] === null ? null : ($unita[$a['immobile_id']] ?? null),
            'totale_formatted'       => $a['saldo_formattato'],
            'compensabile_cents'     => 0,
            'compensabile_formatted' => \App\Helpers\MoneyHelper::format(0),
            'copre'                  => $a['frase'],
            'rata_bersaglio_id'      => null,
            'url'                    => route('admin.gestionale.movimenti-rate.create', ['condominio' => $condominioId, 'prefill_anagrafica_id' => $a['anagrafica_id']]),
            'url_estratto_conto'     => route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $condominioId, 'anagrafica' => $a['anagrafica_id']]),
        ], $righe);
    }

    /**
     * Gli acconti del condominio con le parole, una lettura per richiesta.
     *
     * @return list<array<string, mixed>>
     */
    private function accontiDa(int $condominioId): array
    {
        if ($this->accontiCache === null) {
            $this->accontiCache = [];
            foreach ($this->acconti->saldi($condominioId) as $anagraficaId => $perGestione) {
                foreach ($this->acconti->conLeParole($condominioId, $perGestione) as $riga) {
                    $this->accontiCache[] = ['anagrafica_id' => (int) $anagraficaId, 'immobile_id' => $perGestione[$riga['gestione_id']]['immobile_id'] ?? null] + $riga;
                }
            }
            usort($this->accontiCache, fn ($a, $b) => [$a['data'] ?? '9999', $a['anagrafica_id']] <=> [$b['data'] ?? '9999', $b['anagrafica_id']]);
        }

        return $this->accontiCache;
    }

    /** @return list<array<string, mixed>> */
    private function creditiInPayload(int $condominioId): array
    {
        return $this->crediti($condominioId)
            ->map(function ($c) use ($condominioId) {
                $comp = $c['compensabile'];
                $bersaglio = $comp['rate_coperte'][0] ?? null;

                // Il link porta la rata bersaglio, e **non** `intent_usa_credito`: quel
                // parametro dichiara una richiesta arrivata dal condòmino, e qui a muoversi è
                // l'amministratore di sua iniziativa. Scriverlo accenderebbe un avviso che
                // attribuisce a qualcun altro una decisione che non ha preso.
                $parametri = [
                    'condominio'            => $condominioId,
                    'prefill_anagrafica_id' => $c['anagrafica_id'],
                ];
                if ($bersaglio) {
                    $parametri['prefill_rata_id'] = $bersaglio['rata_id'];
                }

                // «Azionabile» non è «ha un bersaglio»: quando il credito sta su un'altra
                // gestione il consiglio non lo propone — per disegno, serve la scelta
                // dell'amministratore, decisione 30.11 — ma la frase gli dice che si può fare. Se la riga in
                // quel caso non fosse cliccabile, l'inviterebbe a un vicolo cieco.
                $azionabile = $comp['importo_cents'] > 0 || ($comp['debito_altrove_cents'] ?? 0) > 0;

                return [
                    'anagrafica_id'          => $c['anagrafica_id'],
                    'azionabile'             => $azionabile,
                    'nome'                   => $c['nome'],
                    'totale_formatted'       => $c['totale_formatted'],
                    'compensabile_cents'     => $comp['importo_cents'],
                    'compensabile_formatted' => $comp['importo_formatted'],
                    'copre'                  => $comp['frase'],
                    'rata_bersaglio_id'      => $bersaglio['rata_id'] ?? null,
                    'url'                    => route('admin.gestionale.movimenti-rate.create', $parametri),
                    // B2, S6: la seconda uscita della riga. Il rimborso vive nell'estratto conto della persona — è lì
                    // che sta il pulsante «Rimborsa il credito» — e per chi è uscito dal condominio è l'unica strada.
                    'url_estratto_conto'     => route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $condominioId, 'anagrafica' => $c['anagrafica_id']]),
                ];
            })
            ->values()
            ->toArray();
    }


    private function crediti(int $condominioId): Collection
    {
        // Memoizzato: isVisible() e payload() vengono chiamati entrambi sulla
        // stessa istanza per la stessa richiesta (WidgetManager::getPayloads).
        return $this->cache ??= $this->creditoService->perCondominio($condominioId);
    }
}

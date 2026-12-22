<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Comunicazioni;

use App\Enums\NotificationType;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\ComunicazioneLettura;
use App\Traits\FilterByNotificationPreference;
use Illuminate\Support\Collection;

/**
 * «Chiedi la presa visione» accesa modificando una comunicazione già in bacheca (1.13.0-beta.6, Coda 1251, decisione 1719): fra chi la vedeva già, chi
 * riceve «Comunicazione da confermare» e chi, con «Avvisa via mail», «Comunicazione aggiornata». Una sola email a testa.
 *
 * Il caso: lo studio accende la presa visione su «Lavori in cortile» e spunta anche «Avvisa via mail». Lucia, che non ha confermato, riceve «da
 * confermare» e basta; Ugo ha già confermato e riceve «aggiornata»; Ines ha spento «da confermare» e riceve «aggiornata»; chi l'ha scritta non la
 * conferma, e chi accende la presa visione lo sa già: nessuno dei due riceve «da confermare».
 */
final class ConfermaChiestaDopo
{
    use FilterByNotificationPreference;

    /**
     * @param  list<int>  $giaDestinatari  le anagrafiche che la vedevano già
     * @param  list<int>  $nuovi  le anagrafiche che la vedono da questa modifica: ricevono l'avviso «nuovo», che chiede già la conferma
     * @param  int|null  $chiModifica  l'account che ha salvato la modifica
     * @return array{da_confermare: list<int>, aggiornabili: list<int>}
     */
    public function dividi(Comunicazione $comunicazione, array $giaDestinatari, array $nuovi, ?int $chiModifica = null): array
    {
        $account = Anagrafica::query()->whereIn('id', [...$giaDestinatari, ...$nuovi])->pluck('user_id', 'id');
        // Un account può avere più anagrafiche: si guarda l'account, come `DestinatariDelPortale`.
        $nonDaChiedere = self::haConfermato($comunicazione)->push($comunicazione->created_by, $chiModifica)->merge($account->only($nuovi)->values())->filter()->unique();

        $daConfermare = array_values(array_filter($giaDestinatari, fn (int $id) => ! $nonDaChiedere->contains($account->get($id))));

        $ricevonoLaConferma = $this->filterByNotificationPreference(Anagrafica::query()->whereIn('id', [...$daConfermare, ...$nuovi]), NotificationType::COMMUNICATION_TO_CONFIRM->value)
            ->pluck('user_id')->filter()->unique();

        return [
            'da_confermare' => $daConfermare,
            'aggiornabili' => array_values(array_filter($giaDestinatari, fn (int $id) => ! $ricevonoLaConferma->contains($account->get($id)))),
        ];
    }

    /**
     * L'email parte dalla coda, anche minuti dopo: chi nel frattempo ha confermato non la riceve, e nemmeno chi lo studio ha tolto dai destinatari, che la
     * comunicazione non la vede più.
     *
     * @param  list<int>  $anagrafiche
     * @return list<int>
     */
    public static function chiLaRiceveAdesso(Comunicazione $comunicazione, array $anagrafiche): array
    {
        $confermate = self::haConfermato($comunicazione);
        $anagrafiche = array_values(array_intersect($anagrafiche, $comunicazione->anagraficheCheLaVedono()->map(fn ($id) => (int) $id)->all()));
        $account = Anagrafica::query()->whereIn('id', $anagrafiche)->pluck('user_id', 'id');

        return array_values(array_filter($anagrafiche, fn (int $id) => ! $confermate->contains($account->get($id))));
    }

    /** Gli account che hanno già dato la presa visione. @return Collection<int, int> */
    private static function haConfermato(Comunicazione $comunicazione): Collection
    {
        return ComunicazioneLettura::query()->where('comunicazione_id', $comunicazione->id)->whereNotNull('presa_visione_il')->pluck('user_id');
    }
}

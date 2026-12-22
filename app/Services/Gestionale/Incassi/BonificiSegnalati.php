<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Incassi;

use App\Enums\EventoTipo;
use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\RispostePromemoria;
use App\Support\Portale\BonificiInViaggio;
use App\Support\Portale\PosizioneDelPortale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * I bonifici segnalati dal portale e «Registra incasso» (1.13.0-beta.6, Coda 1244, decisione 1719). Sala segnala € 427,25 per la rata 2; lo studio apre
 * «Registra incasso» dalla pagina degli incassi, senza passare dal compito, e la pagina chiede se è quel bonifico.
 *
 *  - «Sì»: l'incasso chiude il compito, come da «Registra l'incasso» (`related_task_id`), e il portale è giusto subito;
 *  - «No»: il compito resta aperto e ricorda che quell'incasso è un altro versamento (`meta.altri_versamenti`): il portale non lo prende per il bonifico
 *    ({@see BonificiInViaggio}), e «Fatto» sul compito aspetta ancora l'incasso giusto.
 *
 * Senza risposta il portale guarda la cifra, il giorno e la gestione. L'acconto risponde come un incasso sulle rate.
 */
final class BonificiSegnalati
{
    /**
     * I bonifici ancora da registrare, per persona, dal più vecchio: la cifra in centesimi, il giorno di Roma della segnalazione, il primo giorno di pagamento
     * con cui un incasso può essere quello, le rate segnalate, la gestione che si paga a parte (0 per il palazzo) e, se un incasso con quella cifra è già nei
     * conti, il suo giorno: il compito è ancora aperto, ma il versamento che si registra adesso è probabilmente un altro.
     *
     * @return array<int, list<array{compito: int, importo: int, giorno: string, non_prima_del: string, rate: string, gestione: int, gia_arrivato: ?string}>>
     */
    public function perLaPagina(Condominio $condominio): array
    {
        $aperti = $this->aperti((int) $condominio->id)->with('anagrafiche:id')->orderBy('created_at')->orderBy('id')->get()
            ->filter(fn (Evento $c) => RispostePromemoria::eUnBonificoSegnalato($c) && BonificiInViaggio::importo($c) > 0 && $c->created_at !== null);
        $rateDelle = $aperti->mapWithKeys(fn (Evento $c) => [(int) $c->id => BonificiInViaggio::rateDelCompito($c)]);
        $rate = DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')->whereIn('rate.id', $rateDelle->flatten()->unique()->all() ?: [0])
            ->get(['rate.id', 'rate.numero_rata', 'piani_rate.nome'])->keyBy('id');
        $inViaggio = [];
        foreach ($aperti->flatMap(fn (Evento $c) => $c->anagrafiche->pluck('id'))->unique() as $persona) {
            $libro = PosizioneDelPortale::versamentiDalLibro((int) $condominio->id, (int) $persona, DateHelper::oggiUtente());
            $inViaggio[(int) $persona] = array_column(BonificiInViaggio::della((int) $persona, (int) $condominio->id, $libro, PosizioneDelPortale::gestioniAParte((int) $condominio->id)), null, 'compito');
        }
        $esito = [];
        foreach ($aperti as $c) {
            $giorno = DateHelper::istanteUtente($c->created_at, 'Y-m-d');
            foreach ($c->anagrafiche as $persona) {
                $esito[(int) $persona->id][] = [
                    'compito' => (int) $c->id,
                    'importo' => BonificiInViaggio::importo($c),
                    'giorno' => $giorno,
                    'non_prima_del' => BonificiInViaggio::nonPrimaDel($giorno),
                    'rate' => self::nomiDelleRate(collect($rateDelle[(int) $c->id])->map(fn (int $id) => $rate->get($id))->filter()->values()),
                    'gestione' => $inViaggio[(int) $persona->id][(int) $c->id]['gestione'] ?? 0,
                    'gia_arrivato' => $inViaggio[(int) $persona->id][(int) $c->id]['arrivato_il'] ?? null,
                ];
            }
        }

        return $esito;
    }

    /** «la rata 2 di «Preventivo 2026»», «le rate 1 e 2 di «Preventivo 2026»», «la rata 1 di «Ordinaria» e la rata 3 di «Lavori»». @param Collection<int, object> $rate */
    private static function nomiDelleRate(Collection $rate): string
    {
        $pezzi = $rate->groupBy('nome')->map(function (Collection $r, string $piano) {
            $numeri = $r->pluck('numero_rata')->map(fn ($n) => (string) $n)->all();

            return (count($numeri) === 1 ? 'la rata ' : 'le rate ') . self::elenco($numeri) . " di «{$piano}»";
        })->values()->all();

        return self::elenco($pezzi);
    }

    /** @param list<string> $voci */
    private static function elenco(array $voci): string
    {
        $ultima = array_pop($voci);

        return $voci === [] ? (string) $ultima : implode(', ', $voci) . ' e ' . $ultima;
    }

    /**
     * Lo studio ha detto che l'incasso non è nessuno di questi bonifici. Solo i compiti aperti di questo condominio e di questa persona: gli id arrivano dal
     * browser. Senza eventi: è un dato del programma, il compito non è cambiato.
     *
     * @param  list<int>  $compiti
     */
    public function eUnAltroVersamento(Condominio $condominio, int $paganteId, array $compiti, ScritturaContabile $incasso): void
    {
        if ($compiti === []) {
            return;
        }
        $this->aperti((int) $condominio->id)->whereKey($compiti)->whereHas('anagrafiche', fn ($q) => $q->where('anagrafiche.id', $paganteId))->get()
            ->filter(fn (Evento $c) => RispostePromemoria::eUnBonificoSegnalato($c))
            ->each(function (Evento $c) use ($incasso) {
                $c->forceFill(['meta' => ['altri_versamenti' => array_values(array_unique([...self::altriVersamenti($c), (int) $incasso->id]))] + $c->meta])->saveQuietly();
            });
    }

    /** Gli incassi che lo studio ha detto diversi dal bonifico del compito. @return list<int> */
    public static function altriVersamenti(Evento $compito): array
    {
        $ids = is_array($compito->meta) ? ($compito->meta['altri_versamenti'] ?? null) : null;

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    private function aperti(int $condominioId): \Illuminate\Database\Eloquent\Builder
    {
        return Evento::query()->where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->where('is_completed', false)
            ->whereHas('condomini', fn ($q) => $q->where('condomini.id', $condominioId));
    }
}

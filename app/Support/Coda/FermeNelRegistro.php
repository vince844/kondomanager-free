<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Coda;

use App\Models\Gestionale\RegistroInvio;
use App\Services\Coda\EmailFerme;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Le email ferme viste dalle schermate del registro degli invii (le ricevute, la pagina dell'incasso, le lettere, i fogli di conguaglio).
 *
 * La riga di un'email ferma resta «in coda» nel registro: queste schermate la leggono da {@see EmailFerme::righeDelRegistroFerme()} e la dicono a parte,
 * «Ferma dal 30/11: decidi nell'Action inbox», con il collegamento all'Action inbox del condominio che apre da sola la finestra delle email ferme
 * (`email_ferme` nell'indirizzo). Non la contano più fra quelle «in coda da più di un'ora»: lì il programma aspetta, qui aspetta chi lavora.
 *
 * Il giorno è quello in cui l'email era stata accodata (la ricevuta del 30/11), come il titolo del compito.
 */
final class FermeNelRegistro
{
    /**
     * Le righe del registro chieste che sono ferme: id della riga => il giorno (`Y-m-d`) e il collegamento.
     *
     * @param  list<int>  $ids
     * @return array<int, array{dal: ?string, url: string}>
     */
    public static function perRiga(array $ids, int $condominioId): array
    {
        $url = self::indirizzo($condominioId);

        return array_map(fn (array $f) => ['dal' => self::giorno($f['accodata_il']), 'url' => $url],
            EmailFerme::righeDelRegistroFerme(array_values(array_map('intval', $ids))));
    }

    /**
     * Divide le righe «in coda» di una schermata: quante sono in coda da più di un'ora senza essere ferme, e il riassunto delle ferme (null se non ce ne
     * sono). Si contano come conta la schermata, con `$chiave` (una ricevuta a due indirizzi è una, una lettera è una).
     *
     * @param  Collection<int, RegistroInvio>  $inCoda  le righe in coda da più di un'ora
     * @param  callable(RegistroInvio): mixed  $chiave
     * @return array{in_coda_da_tempo: int, ferme: ?array{quante: int, dal: ?string, url: string}}
     */
    public static function dividi(Collection $inCoda, int $condominioId, callable $chiave): array
    {
        $ferme = EmailFerme::righeDelRegistroFerme($inCoda->pluck('id')->map(fn ($id) => (int) $id)->all());
        [$sue, $altre] = $inCoda->partition(fn (RegistroInvio $r) => isset($ferme[(int) $r->id]));
        $dal = collect($ferme)->pluck('accodata_il')->filter()->min();

        return [
            'in_coda_da_tempo' => $altre->map($chiave)->unique()->count(),
            'ferme' => $sue->isEmpty() ? null : [
                'quante' => $sue->map($chiave)->unique()->count(),
                'dal' => self::giorno($dal),
                'url' => self::indirizzo($condominioId),
            ],
        ];
    }

    /** L'Action inbox del condominio, con la finestra delle email ferme da aprire. */
    public static function indirizzo(int $condominioId): string
    {
        return route('admin.inbox', ['condominio_id' => $condominioId, 'email_ferme' => $condominioId], false);
    }

    private static function giorno(?string $istante): ?string
    {
        return $istante === null ? null : Carbon::parse($istante)->setTimezone((string) config('app.user_timezone', 'Europe/Rome'))->format('Y-m-d');
    }
}

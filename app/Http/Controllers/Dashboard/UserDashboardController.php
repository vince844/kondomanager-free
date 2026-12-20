<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Dashboard;

use App\Helpers\DateHelper;
use App\Http\Controllers\Controller;
use App\Models\Immobile;
use App\Support\Portale\AgendaDelPortale;
use App\Support\Portale\AssembleeDelPortale;
use App\Support\Portale\CasaDelPortale;
use App\Support\Portale\DocumentiDelPortale;
use App\Support\Portale\PosizioneDelPortale;
use App\Support\Portale\TelaioDelPortale;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La Casa del portale (`portale/Casa`, 1.13.0-beta.5, tappa 11): la prima pagina del condòmino, nella forma `PaginaCasa` delle pagine nuove.
 *
 * Il server scrive il saluto, il sottotitolo e il telaio (i palazzi, il palazzo scelto, i numeri del menu: {@see TelaioDelPortale}). Dalla tappa 12 la
 * bacheca, le segnalazioni, l'agenda e i documenti del palazzo scelto e, in «Da fare per te», le conferme di lettura ({@see CasaDelPortale},
 * {@see AgendaDelPortale}, {@see DocumentiDelPortale}): un riquadro è `null` solo senza il permesso di quella parte (decisione 1493), e la pagina non
 * lo mostra. Dalla tappa 13 le cifre del palazzo scelto ({@see PosizioneDelPortale}): `situazione` con il riepilogo, `anno`, `ultimo_versamento`, la linea
 * del tempo `rate_grafico` (un punto per giorno di scadenza, decisione 1508, con il segno della rata del giorno che chiede più attenzione, 1555 (2)) e le
 * rate in «Da fare per te»; con l'interruttore del palazzo spento
 * `situazione` dice «spenta» e nessuna cifra parte. La prossima assemblea è quella in arrivo del palazzo scelto che la persona vede (tappa 15, {@see AssembleeDelPortale::perLaCasa()}), o `null`. Dalla tappa 14 (decisione 1521, Casa G) i quattro
 * riquadri sono le linguette di una scheda sola, e `linguette` porta il numero di ognuna, contato dal server ({@see CasaDelPortale::linguette()}).
 *
 * - `saluto`: «Buongiorno, » e la prima parola del nome dell'account (S1 della tappa 11).
 * - `sottotitolo`: il palazzo scelto, le unità attive della persona in quel palazzo («Scala B, interno 4 e Box 2», decisione 1474) e la qualifica
 *   («Proprietario e inquilino», 1475), separati da « · », come la pagina li scompone.
 */
class UserDashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        // La Casa mostra le cifre del palazzo scelto: i palazzi le leggono (tappa 13).
        TelaioDelPortale::conLeCifre($request);
        $palazzo = TelaioDelPortale::palazzoScelto($request);
        $lettura = $palazzo !== null && $palazzo['disponibile'] ? PosizioneDelPortale::lettura($request, (int) $palazzo['id']) : null;
        $bacheca = CasaDelPortale::bacheca($request);
        $segnalazioni = CasaDelPortale::segnalazioni($request);
        $agenda = AgendaDelPortale::perLaCasa($request);
        $documenti = DocumentiDelPortale::perLaCasa($request);

        return Inertia::render('portale/Casa', [
            'saluto' => 'Buongiorno, ' . Str::before(trim((string) $user->name) . ' ', ' '),
            'sottotitolo' => $this->sottotitolo($request, $palazzo),
            'palazzi' => TelaioDelPortale::palazzi($request),
            'scelto' => $palazzo['id'] ?? null,
            'da_fare' => CasaDelPortale::daFare($request),
            'situazione' => $palazzo,
            'anno' => $lettura['anno'] ?? null,
            'ultimo_versamento' => $lettura !== null ? PosizioneDelPortale::ultimoVersamento($lettura) : null,
            'rate_grafico' => $lettura !== null ? PosizioneDelPortale::rateDelGrafico($lettura) : [],
            'oggi' => DateHelper::oggiUtente(),
            'prossima_assemblea' => AssembleeDelPortale::perLaCasa($request),
            'bacheca' => $bacheca,
            'segnalazioni' => $segnalazioni,
            'agenda' => $agenda,
            'documenti' => $documenti,
            'linguette' => CasaDelPortale::linguette($request, $bacheca, $segnalazioni, $agenda, $documenti),
            'conteggi' => TelaioDelPortale::conteggi($request),
        ]);
    }

    /** «Condominio Via Roma 12 · Scala B, interno 4 e Box 2 · Proprietario e inquilino»; vuoto senza un palazzo. @param array<string, mixed>|null $palazzo */
    private function sottotitolo(Request $request, ?array $palazzo): string
    {
        if ($palazzo === null) {
            return '';
        }
        $unita = TelaioDelPortale::unitaAttive($request->user()->anagrafica, [(int) $palazzo['id']])
            ->map(fn (Immobile $i) => TelaioDelPortale::nomeUnita($i))->unique()->values()->all();

        return implode(' · ', array_filter([(string) $palazzo['nome'], TelaioDelPortale::unisci($unita), (string) ($palazzo['qualifica'] ?? '')]));
    }
}

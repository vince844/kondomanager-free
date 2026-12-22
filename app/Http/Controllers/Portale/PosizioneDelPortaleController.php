<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Portale;

use App\Exceptions\Gestionale\RicevutaNonEmettibileException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Portale\PalazziDelCondomino;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Gestionale\ScritturaContabile;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use App\Services\Gestionale\Ricevute\AvvisiCompensazione;
use App\Services\Gestionale\Ricevute\EmissioneRicevute;
use App\Services\PDF\PdfService;
use App\Support\Portale\PosizioneDelPortale;
use App\Support\Portale\TelaioDelPortale;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * «La mia posizione» del portale (1.13.0-beta.5, tappa 13; decisioni 338–363, 1497–1506): la pagina, la copia della ricevuta di un versamento,
 * l'avviso di compensazione (1.13.0-beta.6, Coda 1147) e l'estratto conto in PDF. Sempre e solo della persona collegata, nei suoi palazzi (`PalazziDelCondomino`), con «I condòmini vedono la loro
 * posizione» acceso nel palazzo (1505): altrimenti la pagina non ha cifre e la ricevuta e l'estratto non ci sono (404, come una cosa che non esiste).
 */
class PosizioneDelPortaleController extends Controller
{
    /**
     * La pagina (`PaginaPosizione`): il palazzo scelto (`?condominio=`, 404 se non è suo, lo controlla il telaio). A chi ha più palazzi la pagina dà il
     * menu del palazzo della Casa; la visione d'insieme in cima della decisione 1497 non c'è più (1533 (1)), e il server non la manda. Il vecchio
     * `?vista=tutti` non c'è più: chi l'ha salvato trova il palazzo scelto.
     */
    public function posizione(Request $request): InertiaResponse
    {
        TelaioDelPortale::conLeCifre($request);
        $palazzi = TelaioDelPortale::palazzi($request);
        $scelto = TelaioDelPortale::scelto($request);

        return Inertia::render('portale/posizione/Posizione', [
            'palazzi' => $palazzi,
            'scelto' => $scelto,
            'posizione' => $scelto !== null ? PosizioneDelPortale::posizione($request, $scelto) : null,
            'conteggi' => TelaioDelPortale::conteggi($request),
        ]);
    }

    /**
     * «Ricevuta» accanto a un versamento (decisione 1499): la copia della ricevuta già emessa dallo studio a nome della persona, con il numero
     * dell'originale e «Copia — l'originale è stato emesso il …», senza la fascia dell'anteprima. Come l'anteprima
     * non scrive il registro degli invii e non tocca l'originale (204). Con il bollo e la nota scelti all'emissione.
     */
    public function ricevuta(Request $request, string $incasso, EmissioneRicevute $emissione): Response
    {
        $anagrafica = $request->user()?->anagrafica;
        abort_unless($anagrafica !== null && ctype_digit($incasso), 404);
        $scrittura = ScritturaContabile::query()->whereKey((int) $incasso)->where('tipo_movimento', 'incasso_rata')->first();
        abort_if($scrittura === null, 404);
        $condominioId = (int) $scrittura->condominio_id;
        abort_unless(in_array($condominioId, PalazziDelCondomino::ids($request), true) && PosizioneDelPortale::accesa($condominioId), 404);
        $originale = RegistroInvio::query()->where('documentabile_type', ScritturaContabile::class)->where('documentabile_id', $scrittura->id)
            ->where('tipo', RegistroInvio::TIPO_RICEVUTA)->whereIn('stato', RegistroInvio::STATI_USCITI)->where('anagrafica_id', $anagrafica->id)
            ->orderBy('id')->first();
        abort_if($originale === null, 404);
        $dati = is_array($originale->dati) ? $originale->dati : [];
        $scelte = ['bollo_sopra' => $dati['bollo'] ?? null, 'bollo_sotto' => $dati['bollo'] ?? null, 'modo_bollo' => $dati['modo_bollo'] ?? null,
            'estremi_bollo' => $dati['estremi_bollo'] ?? null, 'nota' => $dati['nota'] ?? null, 'stampa_causale' => (bool) ($dati['stampa_causale'] ?? false)];
        try {
            $esito = $emissione->stampa(Condominio::findOrFail($condominioId), collect([$scrittura]), $scelte, null, 'persona', copia: true);
        } catch (RicevutaNonEmettibileException) {
            abort(404);
        }

        return response($esito['pdf'])
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $esito['nome'] . '"');
    }

    /**
     * L'avviso di compensazione di una compensazione fra i versamenti (1.13.0-beta.6, Coda 1147): lo stesso PDF che lo studio ha emesso a nome della
     * persona, dall'istantanea del registro degli invii (con il bollo e le cifre di allora), come la ricevuta: solo della persona, solo se lo studio l'ha
     * già emesso (stampato, inviato o spedito, {@see PosizioneDelPortale::AVVISO_EMESSO}), e solo con «I condòmini vedono la loro posizione» acceso.
     * Altrimenti 404, come una cosa che non esiste. Non scrive il registro. Il caso: Cecilia apre l'avviso delle rate A3, A4 e A5 (€ 1,09); Bruno, dello
     * stesso palazzo, con lo stesso indirizzo riceve 404.
     */
    public function avvisoDiCompensazione(Request $request, string $incasso, AvvisiCompensazione $avvisi): Response
    {
        $anagrafica = $request->user()?->anagrafica;
        abort_unless($anagrafica !== null && ctype_digit($incasso), 404);
        $scrittura = ScritturaContabile::query()->whereKey((int) $incasso)->where('tipo_movimento', 'incasso_rata')->first();
        abort_if($scrittura === null, 404);
        $condominioId = (int) $scrittura->condominio_id;
        abort_unless(in_array($condominioId, PalazziDelCondomino::ids($request), true) && PosizioneDelPortale::accesa($condominioId), 404);
        $originale = RegistroInvio::query()->where('documentabile_type', ScritturaContabile::class)->where('documentabile_id', $scrittura->id)
            ->where('tipo', RegistroInvio::TIPO_AVVISO_COMPENSAZIONE)->whereIn('stato', PosizioneDelPortale::AVVISO_EMESSO)->where('anagrafica_id', $anagrafica->id)
            ->orderBy('id')->first();
        $dati = is_array($originale?->dati) ? $originale->dati : null;
        abort_if($dati === null || empty($dati['avviso']), 404);
        $palazzo = Condominio::findOrFail($condominioId);
        $nome = PdfService::nomeFile('avviso-di-compensazione', (string) $palazzo->nome, (string) ($dati['incasso']['data'] ?? $scrittura->data_competenza?->format('Y-m-d')));

        return response($avvisi->rendi($palazzo, [$dati]))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $nome . '"');
    }

    /**
     * L'estratto conto in PDF del palazzo (decisione 1498): quello del core per l'esercizio della pagina, con le sole righe a nome della persona e
     * senza le parti dello studio ({@see EstrattoContoDellaPersona::pdf()}).
     */
    public function estrattoConto(Request $request, string $condominio, EstrattoContoDellaPersona $estratto): Response
    {
        $anagrafica = $request->user()?->anagrafica;
        abort_unless($anagrafica !== null && ctype_digit($condominio), 404);
        $id = (int) $condominio;
        abort_unless(in_array($id, PalazziDelCondomino::ids($request), true) && PosizioneDelPortale::accesa($id), 404);
        $esercizio = Esercizio::apertoPiuRecente($id) ?? Esercizio::query()->where('condominio_id', $id)->orderByDesc('data_inizio')->orderByDesc('id')->first();
        abort_if($esercizio === null, 404);
        $palazzo = Condominio::findOrFail($id);
        $nome = PdfService::nomeFile('estratto-conto', $palazzo->nome, $esercizio->data_inizio?->format('Y'), Str::slug($anagrafica->nome));

        return response($estratto->pdf($palazzo, $esercizio, $anagrafica, conLePartiDelloStudio: false))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $nome . '"');
    }
}

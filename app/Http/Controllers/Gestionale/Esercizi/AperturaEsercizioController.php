<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Esercizi;

use App\Exceptions\Gestionale\AperturaRifiutataException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gestionale\Esercizio\AperturaEsercizioRequest;
use App\Http\Resources\Condominio\CondominioResource;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\Esercizi\AperturaInBlocco;
use App\Services\Gestionale\Esercizi\RiepilogoDellApertura;
use App\Traits\HandleFlashMessages;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Apri il 2027» (1.13.0-beta.2, tappa 3): la pagina a passi e il clic. Il lavoro è di `AperturaDellEsercizio`; qui il ritorno, i flash e il rifiuto,
 * e lo scarico del riepilogo dell'apertura (1154, `RiepilogoDellApertura`).
 * Il permesso è quello delle altre pagine degli esercizi: le rotte stanno nel loro gruppo. L'indirizzo di «Nuovo esercizio» porta qui (decisione 1216).
 */
class AperturaEsercizioController extends Controller
{
    use HandleFlashMessages, HasCondomini, HasEsercizio;

    public function show(Request $request, Condominio $condominio): Response|RedirectResponse
    {
        try {
            $pagina = AperturaDellEsercizio::pagina($condominio);
        } catch (AperturaRifiutataException $e) {
            return $this->allElenco($condominio, $e);
        }

        $ritorno = self::ritorno($condominio, $request->query('ritorno'));

        return Inertia::render('gestionale/esercizi/AperturaEsercizio', [
            'condominio' => $condominio,
            'esercizio' => $this->getEsercizioCorrente($condominio),
            'condomini' => CondominioResource::collection($this->getCondomini()),
            'ritorno' => $ritorno,
            // Aperto dalla fila di «Apri gli esercizi» (Coda 990): gli aperti oggi, «aperti oggi: 1 di 6» (decisione 1200), e il prossimo, che la conferma dice.
            'fila' => $ritorno !== null && $ritorno === route(AperturaInBlocco::PAGINA_ROTTA, [], false) ? AperturaInBlocco::posto($request->user(), $condominio) : null,
        ] + $pagina);
    }

    public function store(AperturaEsercizioRequest $request, Condominio $condominio): RedirectResponse
    {
        try {
            $esito = AperturaDellEsercizio::apri($condominio, $request->validated());
        } catch (AperturaRifiutataException $e) {
            return $this->allElenco($condominio, $e);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Apertura del nuovo esercizio non riuscita', ['condominio_id' => $condominio->id, 'message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return back()->withErrors(['apertura' => 'L\'apertura non è riuscita e non è cambiato niente: l\'esercizio in corso è ancora quello di prima. Riprova; '
                . 'se succede di nuovo, il registro degli errori dice perché.']);
        }

        $ritorno = self::ritorno($condominio, $request->input('ritorno'));
        // Senza un in corso si è partiti dall'ultimo esercizio, che resta com'è (1219): «l'«Esercizio 2026» resta bloccato», e nel flash nessun terminato.
        $aperto = (string) $esito['nuovo']->nome;
        $resta = $esito['resta'];
        $terminato = $resta ? null : (string) $esito['uscente']->nome;
        $messaggio = $this->flashSuccess(ucfirst(AperturaDellEsercizio::nominato($aperto)) . ' è aperto; ' . AperturaDellEsercizio::nominato((string) $esito['uscente']->nome)
            . ($resta ? ' resta ' . Esercizio::statoInParole($esito['uscente']->stato) . '.' : ' è terminato.'));

        // Il ritorno dopo il clic: accanto alla frase, i due nomi in `esercizio_aperto`, per la pagina dove si torna (condivisi da `HandleInertiaRequests`),
        // l'indirizzo del riepilogo dell'apertura (1154), per «Scarica il riepilogo», e quello del nuovo piano rate (1170).
        return ($ritorno !== null ? redirect()->to($ritorno) : to_route('admin.gestionale.esercizi.index', $condominio))
            ->with($messaggio + ['esercizio_aperto' => ['aperto' => $aperto, 'terminato' => $terminato, 'condominio' => (string) $condominio->nome,
                'riepilogo' => RiepilogoDellApertura::indirizzo($condominio, $esito['nuovo']),
                // «Crea il piano rate del 2027» (1170): «Nuovo piano rate» già compilato; il wizard non crea mai il piano.
                'piano_rate' => AperturaDellEsercizio::indirizzoDelPianoRate($condominio, $esito['nuovo']),
                'anni' => AperturaDellEsercizio::etichettaDelPeriodo($esito['nuovo']->data_inizio->toDateString(), $esito['nuovo']->data_fine->toDateString())]]);
    }

    /**
     * Il riepilogo dell'apertura (1154), il PDF conservato con l'esercizio aperto: si apre nel browser. 404 per un esercizio senza riepilogo, o di un
     * altro condominio.
     */
    public function riepilogo(Condominio $condominio, Esercizio $esercizio, ArchivioDocumenti $archivio)
    {
        abort_unless((int) $esercizio->condominio_id === (int) $condominio->id, 404);
        $d = RiepilogoDellApertura::dellEsercizio($condominio, $esercizio);
        abort_if($d === null || ! $archivio->esiste($d->path), 404);

        return $archivio->apri($d->path, $d->nomeDiScaricamento(), (string) $d->mime_type);
    }

    /**
     * Il percorso a cui tornare dopo il clic: una pagina dello stesso condominio, `/admin/gestionale/{condominio}/…`, oppure, uguale al carattere, «Apri gli
     * esercizi» (`/admin/apri-gli-esercizi`), scritta come percorso (niente
     * indirizzo di un altro sito, niente `//`, niente `\`). Altrimenti null, e si torna all'elenco degli esercizi.
     *
     * Niente segmenti di punti nel percorso (scettico della tappa 3a, B1): il browser risolve `..` e `%2e%2e` e uscirebbe dal condominio. Il percorso,
     * fino al primo `?` o `#`, si guarda così com'è e decodificato fino a tre volte (`%252e%252e` è `%2e%2e` decodificato una volta): un segmento `.` o
     * `..`, un `\`, un `//` o un carattere di controllo in una qualunque delle forme, o più di tre codifiche, e il ritorno si scarta.
     */
    public static function ritorno(Condominio $condominio, mixed $ritorno): ?string
    {
        if (! is_string($ritorno) || $ritorno === '' || strlen($ritorno) > 2000) {
            return null;
        }
        // «Apri gli esercizi» (1109): la pagina dello studio, fuori da un condominio. Solo il suo percorso, uguale: niente domanda, niente frammento,
        // niente codifiche, niente altro sotto.
        if ($ritorno === route(AperturaInBlocco::PAGINA_ROTTA, [], false)) {
            return $ritorno;
        }
        $base = route('admin.gestionale.index', ['condominio' => $condominio->id], false) . '/';
        if (! str_starts_with($ritorno, $base) || str_contains($ritorno, '\\') || str_contains($ritorno, '//') || preg_match('/[\x00-\x1F\x7F]/', $ritorno) === 1) {
            return null;
        }
        $forma = preg_split('/[?#]/', $ritorno, 2)[0];
        for ($decodifiche = 0; ; $decodifiche++) {
            if (! str_starts_with($forma, $base) || str_contains($forma, '\\') || str_contains($forma, '//') || preg_match('/[\x00-\x1F\x7F]/', $forma) === 1
                || array_intersect(explode('/', $forma), ['.', '..']) !== []) {
                return null;
            }
            $decodificata = rawurldecode($forma);
            if ($decodificata === $forma) {
                return $ritorno;
            }
            if ($decodifiche === 3) {
                return null;
            }
            $forma = $decodificata;
        }
    }

    private function allElenco(Condominio $condominio, AperturaRifiutataException $e): RedirectResponse
    {
        $messaggio = $e->livello === 'info' ? $this->flashInfo($e->getMessage()) : $this->flashWarning($e->getMessage());

        return to_route('admin.gestionale.esercizi.index', $condominio)->with($messaggio);
    }
}

<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Dashboard;

use App\Helpers\FileHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Comunicazioni\ComunicazioneResource;
use App\Http\Resources\Documenti\DocumentoResource;
use App\Http\Resources\Evento\EventoResource;
use App\Http\Resources\Segnalazioni\SegnalazioneResource;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\Gestionale\DelegaF24;
use App\Models\Immobile;
use App\Models\Segnalazione;
use App\Services\Dashboard\LetturaDelloStudio;
use App\Services\Dashboard\StudioMonitoraggioService;
use App\Services\Dashboard\StudioScadenzeService;
use App\Services\Dashboard\StudioStatisticheService;
use App\Services\RecurrenceService;
use App\Support\Pianificatore\AvvisoDelPianificatore;
use App\Support\Pianificatore\SchedaDelPianificatore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La dashboard dello studio. In testa i conteggi (a tutti quelli del pannello); i blocchi delle ultime segnalazioni, comunicazioni e documenti e delle
 * scadenze, ognuno solo a chi apre il suo elenco (decisione 137); le schede «Statistiche», «Scadenze», «Monitoraggio» e «Pianificatore» e l'elenco
 * delle deleghe F24 aperte solo a chi vede i condomini (`view` sul condominio, «Visualizza condomini»): portano le cifre dei soldi. Una richiesta parziale
 * scritta a mano non le porta a chi non le vede: non sono fra le prop della risposta.
 *
 * Il condominio scelto (`?condominio=<id>`, dalla pagina) restringe le cifre e i blocchi a quel condominio: solo a chi vede i condomini, solo un numero
 * intero positivo di un condominio che c'è; altrimenti la pagina è di tutti i condomini e `condominio_scelto` è null.
 *
 * La barra delle schede la decide `vede_le_schede`, che arriva con la pagina; le cifre arrivano dopo. «Statistiche» e «Monitoraggio» sono differite nello
 * stesso gruppo: leggono gli stessi condomini, e nella stessa richiesta ogni condominio si legge una volta sola (la stessa {@see LetturaDelloStudio}).
 */
class DashboardController extends Controller
{
    /** Quante righe porta ogni blocco delle ultime segnalazioni, comunicazioni e documenti: quante ne mostra la pagina. */
    public const RIGHE_PER_BLOCCO = 5;

    public function __construct(
        private RecurrenceService $recurrenceService,
    ) {}

    public function __invoke(Request $request): Response
    {
        // Ogni blocco arriva solo a chi può aprire il suo elenco nel pannello (decisione 137), con la stessa domanda
        // dell'elenco: `view` sul modello vuoto per segnalazioni, comunicazioni e documenti (è ciò che l'elenco riceve
        // dalla rotta), `viewAny` per le scadenze. La pagina nasconde i riquadri di chi non ha il permesso, e i dati di un
        // blocco che non si apre non arrivano nemmeno alla pagina. Le cifre in testa sono conteggi e restano a tutti.
        $utente = $request->user();
        $puo = fn (string $abilita, object|string $modello): bool => Gate::forUser($utente)->allows($abilita, $modello);
        $puoVedereCondomini = $puo('view', new Condominio());

        $condominiLista = $puoVedereCondomini
            ? Condominio::query()->orderBy('nome')->get(['id', 'nome'])
                ->map(static fn (Condominio $c) => ['id' => (int) $c->id, 'nome' => (string) $c->nome])->values()->all()
            : [];
        $condominioScelto = $puoVedereCondomini ? self::condominioScelto($request->query('condominio')) : null;
        $nelCondominio = fn ($q) => $condominioScelto !== null ? $q->where('condominio_id', $condominioScelto) : $q;
        $neiCondomini = fn ($q) => $condominioScelto !== null ? $q->whereHas('condomini', fn ($c) => $c->where('condomini.id', $condominioScelto)) : $q;
        $filtriEventi = $condominioScelto !== null ? ['condominio_id' => $condominioScelto] : [];

        $documenti = $neiCondomini(Documento::query());
        $usati = (int) ((clone $documenti)->sum('file_size') ?? 0);
        $stats = [
            'total_condomini' => Condominio::count(),
            'total_unita' => $nelCondominio(Immobile::query())->count(),
            'segnalazioni_aperte' => $nelCondominio(Segnalazione::query()->whereIn('stato', ['aperta', 'in lavorazione']))->count(),
            'scadenze_imminenti' => $this->recurrenceService->getEventsInNextDays(days: 7, filters: $filtriEventi)->count(),
            'storage' => [
                'used_bytes' => $usati,
                'used_formatted' => FileHelper::formatBytes($usati, 2, true),
                'total_files' => (clone $documenti)->count(),
            ],
        ];

        $blocchi = [];

        if ($puo('view', new Segnalazione())) {
            // La card mostra la descrizione come testo: senza i tag dell'editor (`DescrizioneInTesto`).
            $blocchi['segnalazioni'] = SegnalazioneResource::raccoltaInTesto(
                $nelCondominio(Segnalazione::with(['createdBy.anagrafica', 'assignedTo', 'condominio', 'anagrafiche']))
                    ->limit(self::RIGHE_PER_BLOCCO)->latest()->get()
            );
        }

        if ($puo('view', new Comunicazione())) {
            $blocchi['comunicazioni'] = ComunicazioneResource::raccoltaInTesto(
                $neiCondomini(Comunicazione::with(['createdBy.anagrafica', 'condomini', 'anagrafiche']))
                    ->limit(self::RIGHE_PER_BLOCCO)->latest()->get()
            );
        }

        if ($puo('view', new Documento())) {
            $blocchi['documenti'] = DocumentoResource::collection(
                $neiCondomini(Documento::with(['createdBy.anagrafica', 'condomini', 'anagrafiche', 'categorie'])->whereNull('documentable_type'))
                    ->latest()->limit(self::RIGHE_PER_BLOCCO)->get()
            );
        }

        $puoVedereEventi = $puo('viewAny', Evento::class);
        if ($puoVedereEventi) {
            $events = $this->recurrenceService->getEventsInNextDays(
                days: 90,
                filters: ['exclude_type' => 'scadenza_rata_condomino'] + $filtriEventi,
                page: (int) $request->query('page', 1),
                perPage: 10,
            );

            $blocchi['eventi'] = Inertia::scroll(EventoResource::collection($events));
        }

        if ($puoVedereCondomini) {
            // La barra delle schede: arriva con la pagina, piccola, e la pagina la mostra subito; le cifre arrivano dopo, ognuna nel suo gruppo.
            $blocchi['vede_le_schede'] = true;
            // Una lettura dei condomini per richiesta, la stessa per le tre schede: il gruppo «monitoraggio» porta Statistiche e Monitoraggio insieme, e
            // ogni condominio si legge una volta sola. Per tutto lo studio sono le letture più lunghe della pagina: per questo non arrivano con la pagina.
            $lettura = null;
            $leggi = function () use (&$lettura): LetturaDelloStudio {
                return $lettura ??= app(LetturaDelloStudio::class);
            };
            $blocchi['statistiche'] = Inertia::defer(fn () => app(StudioStatisticheService::class, ['lettura' => $leggi()])
                ->calcola($condominioScelto, 12, $utente), 'monitoraggio');
            $blocchi['scadenze'] = Inertia::defer(fn () => app(StudioScadenzeService::class, ['lettura' => $leggi()])
                ->calcola($condominioScelto, $puoVedereEventi, $utente), 'scadenze');
            $blocchi['monitoraggio'] = Inertia::defer(fn () => app(StudioMonitoraggioService::class, ['lettura' => $leggi()])
                ->calcola($condominioScelto, $utente), 'monitoraggio');
            // La scheda «Pianificatore» (decisione 1053): il registro dei giri e i lavori uno per uno, differita (decisione 1058). Non dipende dal
            // condominio scelto; il messaggio d'errore e i link solo a chi gestisce le impostazioni generali (`SchedaDelPianificatore`).
            $blocchi['pianificatore_scheda'] = Inertia::defer(fn () => SchedaDelPianificatore::per($utente), 'pianificatore');
            // Le deleghe F24 aperte, cinque alla volta, al loro totale a debito («Da versare» della pagina «Ritenute e F24»).
            $blocchi['f24_aperti'] = Inertia::scroll(fn () => DelegaF24::query()->aperte()->with('condominio:id,nome')
                ->when($condominioScelto !== null, fn ($q) => $q->where('condominio_id', $condominioScelto))
                ->orderBy('data_scadenza')->orderBy('id')
                ->paginate(perPage: 5, columns: ['id', 'condominio_id', 'data_scadenza', 'totale_debito', 'stato'], pageName: 'f24_page')
                ->through(static fn (DelegaF24 $d) => [
                    'id' => (int) $d->id,
                    'condominio' => (string) ($d->condominio?->nome ?? ''),
                    'data_scadenza' => $d->data_scadenza?->format('Y-m-d'),
                    'saldo_cents' => (int) $d->totale_debito,
                    'stato' => $d->stato instanceof \BackedEnum ? (string) $d->stato->value : (string) $d->stato,
                    'gestionale_url' => route('admin.gestionale.f24.show', ['condominio' => $d->condominio_id, 'delega' => $d->id]),
                ]));
        }

        // Il pianificatore fermo o i lavori in attesa che non partono: l'avviso in cima alla pagina, a tutti quelli del pannello; il rimedio
        // con il pulsante solo a chi gestisce le impostazioni generali (`AvvisoDelPianificatore`). Con la barra delle schede è anche il badge della voce
        // «Pianificatore» (decisione 1053).
        $pianificatore = AvvisoDelPianificatore::per($utente);

        return Inertia::render('dashboard/Dashboard', [
            'stats' => $stats,
            'pianificatore' => $pianificatore,
            'condomini' => $condominiLista,
            'condominio_scelto' => $condominioScelto,
        ] + $blocchi);
    }

    /** Il condominio dell'indirizzo: un intero positivo scritto con le sole cifre, di un condominio che c'è; altrimenti nessuno. */
    private static function condominioScelto(mixed $chiesto): ?int
    {
        if (! is_string($chiesto) || ! ctype_digit($chiesto) || strlen($chiesto) > 18) {
            return null;
        }
        $id = (int) $chiesto;

        return $id > 0 && Condominio::query()->whereKey($id)->exists() ? $id : null;
    }
}

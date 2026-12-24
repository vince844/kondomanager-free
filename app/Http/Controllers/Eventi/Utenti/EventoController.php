<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Eventi\Utenti;

use App\Http\Controllers\Controller;
use App\Http\Requests\Evento\Utenti\CreateEventoRequest;
use App\Http\Requests\Evento\Utenti\EditEventoRequest;
use App\Http\Resources\Condominio\CondominioOptionsResource;
use App\Http\Resources\Portale\CondominioPortaleResource;
use App\Http\Resources\Evento\Categorie\CategoriaEventoResource;
use App\Http\Resources\Evento\EditEventoResource;
use App\Models\CategoriaEvento;
use App\Models\EccezioneEvento;
use App\Models\Evento;
use App\Models\RicorrenzaEvento;
use App\Services\EventoService;
use App\Traits\HandleFlashMessages;
use App\Traits\HasAnagrafica;
use App\Support\Portale\AgendaDelPortale;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Recurr\Rule;
use Recurr\Transformer\ArrayTransformer;
use Recurr\Transformer\ArrayTransformerConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class EventoController extends Controller
{
    use HasAnagrafica, HandleFlashMessages;

    public function __construct(
        private EventoService $eventoService
    ) {}

    /**
     * L'agenda del portale (1.13.0-beta.5, tappa 12): `portale/agenda/Agenda`, con le prop di {@see AgendaDelPortale}.
     */
    public function index(Request $request): Response
    {
        // L'elenco non riguarda un Evento preciso: si autorizza sulla classe (viewAny, cioè il solo
        // permesso VIEW_EVENTS). Fino alla 1.11.0-beta.38 questo metodo riceveva un Evento vuoto,
        // iniettato dal container perché la rotta resource non ha {evento}, e autorizzava 'view' su
        // quello: passava solo perché EventoPolicy::view guarda il solo permesso. La PR #48
        // proponeva di restringere view() al condominio in comune, e con un Evento vuoto l'agenda
        // sarebbe andata in 403. view() è rimasta com'era (giro di sicurezza della 1.11.0-beta.39),
        // ma questo elenco non deve dipendere da lei: è ristretto alla persona da AgendaDelPortale.
        Gate::authorize('viewAny', Evento::class);

        return Inertia::render('portale/agenda/Agenda', AgendaDelPortale::pagina($request));
    }

    /**
     * «Nel mio calendario» (`user.eventi.calendario`): il file `.ics` del palazzo scelto, con le stesse date dell'agenda, a giornata intera (P6).
     * Solo con la sessione, nessun indirizzo con un token; un palazzo non della persona è un 404 del telaio.
     */
    public function calendario(Request $request): HttpResponse
    {
        Gate::authorize('viewAny', Evento::class);
        // Con `?voce=` una sola data («Aggiungi al calendario» della scheda, tappa 14): una voce che la persona non vede è un 404.
        $testo = AgendaDelPortale::ics($request);
        abort_if($testo === null, 404);

        return response($testo, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . ($request->has('voce') ? 'appuntamento' : 'agenda-condominio') . '.ics"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Evento $evento): Response
    {
        Gate::authorize('create', $evento);

        $anagrafica = $this->getUserAnagrafica();
        $condomini = $anagrafica->condomini;

        return Inertia::render('eventi/user/EventiNew', [
            // Coda 260: i propri condomìni con id e nome, senza le note dell'amministratore.
            'condomini'   => CondominioPortaleResource::collection($condomini),
            'categorie'   => CategoriaEventoResource::collection(CategoriaEvento::all()),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateEventoRequest $request, Evento $evento): RedirectResponse
    {
        Gate::authorize('create', $evento);

        $validated = $request->validated();

        try {
            DB::beginTransaction();

            $evento = Evento::create([
                'title'        => $validated['title'],
                'description'  => $validated['description'] ?? null,
                'start_time'   => $validated['start_time'],
                'end_time'     => $validated['end_time'],
                'note'         => $validated['note'] ?? null,
                'created_by'   => $validated['created_by'],
                'category_id'  => $validated['category_id'] ?? null,
                'timezone'     => config('app.timezone'),
                'visibility'   => $validated['visibility'] ?? 'public',
                // Come dallo studio (decisione 1443 (4a)): senza, la colonna restava «da approvare» anche per chi ha «Approva scadenze in agenda».
                'is_approved'  => (bool) $validated['is_approved'],
            ]);

            if (!empty($validated['recurrence_frequency'])) {
                $rule = (new Rule())
                    ->setStartDate(new \DateTime($validated['start_time'], new \DateTimeZone(config('app.timezone'))))
                    ->setTimezone(config('app.timezone'))
                    ->setFreq(strtoupper($validated['recurrence_frequency']))
                    ->setInterval((int) ($validated['recurrence_interval'] ?? 1));

                $byDay = null;
                if (!empty($validated['recurrence_by_day'])) {
                    $byDay = is_array($validated['recurrence_by_day'])
                        ? $validated['recurrence_by_day']
                        : explode(',', $validated['recurrence_by_day']);
                    $rule->setByDay($byDay);
                }

                if (!empty($validated['recurrence_by_month_day'])) {
                    $rule->setByMonthDay([(int) $validated['recurrence_by_month_day']]);
                }

                if (!empty($validated['recurrence_until'])) {
                    $rule->setUntil(new \DateTime($validated['recurrence_until'], new \DateTimeZone(config('app.timezone'))));
                }

                $transformer = new ArrayTransformer();
                if ($validated['recurrence_frequency'] === 'monthly') {
                    $transformerConfig = new ArrayTransformerConfig();
                    $transformerConfig->enableLastDayOfMonthFix();
                    $transformer->setConfig($transformerConfig);
                }

                $transformer->transform($rule);

                $ricorrenza = RicorrenzaEvento::create([
                    'frequency'      => $validated['recurrence_frequency'],
                    'interval'       => $validated['recurrence_interval'] ?? 1,
                    'by_day'         => $byDay ?: null, // il cast `array` lo codifica già (Coda 925)
                    'by_month_day'   => $validated['recurrence_by_month_day'] ?? null,
                    'until'          => $validated['recurrence_until'] ?? null,
                    'type'           => 'rrule',
                    'rrule'          => $rule->getString(),
                    'timezone'       => config('app.timezone'),
                ]);

                $evento->update(['recurrence_id' => $ricorrenza->id]);
            }

            $evento->condomini()->sync($validated['condomini_ids'] ?? []);

            DB::commit();

            if($validated['is_approved']){
                return to_route('user.eventi.index')->with(
                    $this->flashSuccess(__('eventi.success_create_event'))
                );
            }else{
                return to_route('user.eventi.index')->with(
                    $this->flashInfo(__('eventi.success_create_event_in_moderation'))
                );
            }

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating agenda event: ' . $e->getMessage());
            return to_route('user.eventi.index')->with(
                $this->flashError(__('eventi.error_create_event'))
            );
        }
    }

    public function edit(Evento $evento, Request $request): Response
    {
        Gate::authorize('update', $evento);

        $request->validate([
            'mode'            => 'nullable|in:only_this,all',
            'occurrence_date' => 'nullable|date',
        ]);

        $mode = $request->query('mode', 'only_this');
        $occurrenceDate = $request->query('occurrence_date', null);

        $anagrafica = $this->getUserAnagrafica();
        $condomini = $anagrafica->condomini;

        $evento->loadMissing(['createdBy.anagrafica', 'condomini', 'ricorrenza', 'categoria']); 
        EventoService::apriSullaDataScelta($evento, $mode, $occurrenceDate);

        return Inertia::render('eventi/user/EventiEdit', [
            'evento'         => new EditEventoResource($evento),
            'condomini'      => CondominioOptionsResource::collection($condomini),
            'categorie'      => CategoriaEventoResource::collection(CategoriaEvento::all()),
            'mode'           => $mode,
            'occurrenceDate' => $occurrenceDate,
        ]);
    }

    public function update(EditEventoRequest $request, Evento $evento): RedirectResponse
    {
        Gate::authorize('update', $evento);

        $validated = $request->validated();
        $mode = $validated['mode'] ?? 'all';

        DB::beginTransaction();
        try {
            $wasRecurring = $evento->recurrence_id !== null;
            $willBeRecurring = !empty($validated['recurrence_frequency']);

            switch ($mode) {
                case 'only_this':
                    if (!$wasRecurring) {
                        if ($willBeRecurring) {
                            $this->eventoService->convertToRecurringEvent($evento, $validated);
                        } else {
                            $this->eventoService->updateSingleEvent($evento, $validated);
                        }
                    } else {
                        if (!isset($validated['occurrence_date'])) {
                            throw new \InvalidArgumentException("Occurrence date is required");
                        }
                        $this->eventoService->handleSingleOccurrenceUpdate($evento, $validated);
                    }
                    break;

                case 'all':
                    if ($wasRecurring && !$willBeRecurring) {
                        $this->eventoService->convertToSingleEvent($evento, $validated);
                    } elseif (!$wasRecurring && $willBeRecurring) {
                        $this->eventoService->convertToRecurringEvent($evento, $validated);
                    } elseif ($wasRecurring && $willBeRecurring) {
                        $this->eventoService->updateRecurringSeries($evento, $validated);
                    } else {
                        $this->eventoService->updateSingleEvent($evento, $validated);
                    }
                    break;

                default:
                    throw new \InvalidArgumentException("Invalid update mode");
            }

            DB::commit();

            return to_route('user.eventi.index')->with(
                $this->flashSuccess(__('eventi.success_update_event'))
            );

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Event update failed: {$e->getMessage()}");
            return back()->with(
                $this->flashError(__('eventi.error_update_event'))
            );
        }
    }

    public function destroy(Request $request, Evento $evento): RedirectResponse
    {
        Gate::authorize('delete', $evento);

        // Coda 1027 (decisione 1279): come nella rotta dell'amministratore, un compito rimandato non si cancella, si toglie il rinvio.
        if (($rinvio = app(\App\Services\Gestionale\RispostePromemoria::class)->togliIlRinvio($evento, $request->user())) !== null) {
            return back()->with($this->flashSuccess(\App\Services\Gestionale\RispostePromemoria::fraseDelRinvioTolto($rinvio)));
        }
        // La finestra prometteva solo il rinvio (`solo_rinvio`), e da un'altra pagina è già stato tolto: il compito non si elimina (B3 della tappa 2b).
        if ($request->boolean('solo_rinvio')) {
            return back()->with($this->flashWarning(\App\Services\Gestionale\RispostePromemoria::MESSAGGIO_RINVIO_NON_C_E_PIU));
        }

        $mode = $request->input('mode', 'only_this'); 

        if (!$evento->recurrence_id) {
            $evento->delete();
            return back()->with(
                $this->flashSuccess(__('eventi.success_delete_event'))
            );
        }

        // La data della ripetizione si valida come in `edit()`: una stringa che non è una data faceva fallire `new \DateTime()`
        // («Da questa in poi») o il cast `datetime` dell'eccezione («Solo questa data») con un errore 500.
        $request->validate(['occurrence_date' => 'nullable|date']);
        $occurrenceDate = $request->input('occurrence_date');

        if (in_array($mode, ['only_this', 'this_and_future']) && !$occurrenceDate) {
            abort(400, 'Missing occurrence_date for recurring event.');
        }

        switch ($mode) {
            case 'only_this':
                EccezioneEvento::create([
                    'recurrence_id'  => $evento->recurrence_id,
                    'evento_id'      => $evento->id,
                    'exception_date' => $occurrenceDate,
                    'is_deleted'     => true,
                    'override_data'  => null,
                ]);
                break;

            case 'this_and_future':
                DB::transaction(function () use ($evento, $occurrenceDate) {
                    $ricorrenza = $evento->ricorrenza;
                    if (!$ricorrenza) abort(400, 'No recurrence rule found for this event.');

                    $timezone = new \DateTimeZone(config('app.timezone') ?? 'UTC');
                    $occurrence = new \DateTime($occurrenceDate, $timezone);
                    $cutoff = (clone $occurrence)->modify('-1 second');
                    $eventStart = new \DateTime($evento->start_time, $timezone);
                    if ($cutoff < $eventStart) $cutoff = clone $eventStart;

                    $oldRule = new \Recurr\Rule($ricorrenza->rrule, $eventStart, null, config('app.timezone'));
                    $oldRule->setUntil($cutoff);

                    $ricorrenza->update([
                        'until' => $cutoff->format('Y-m-d H:i:s'),
                        'rrule' => $oldRule->getString(),
                    ]);

                    Evento::where('recurrence_id', $evento->recurrence_id)
                        ->where('start_time', '>=', $occurrence->format('Y-m-d H:i:s'))
                        ->delete();

                    $remainingEvents = Evento::where('recurrence_id', $evento->recurrence_id)->count();
                    if ($remainingEvents === 0) {
                        $ricorrenza->delete();
                        EccezioneEvento::where('recurrence_id', $evento->recurrence_id)->delete();
                    }
                });
                break;

            case 'all':
                DB::transaction(function () use ($evento) {
                    Evento::where('recurrence_id', $evento->recurrence_id)->delete();
                    $evento->ricorrenza()->delete();
                    EccezioneEvento::where('recurrence_id', $evento->recurrence_id)->delete();
                });
                break;

            default:
                abort(400, 'Invalid deletion mode.');
        }

        return back()->with(
            $this->flashSuccess(__('eventi.success_delete_event'))
        );
    }
}
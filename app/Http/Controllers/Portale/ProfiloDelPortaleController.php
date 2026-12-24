<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Portale;

use App\Helpers\DateHelper;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ConfermaPasswordRecente;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\Portale\RichiestaDalPortale;
use App\Models\QuotaTabella;
use App\Models\User;
use App\Services\Assemblee\Convocazione\MezzoDiConvocazione;
use App\Services\Assemblee\TabellaDiProprieta;
use App\Services\Portale\RichiesteDalPortale;
use App\Support\Accesso\CodiciDiRecupero;
use App\Support\Portale\AvvisiDelPortale;
use App\Support\Portale\TelaioDelPortale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Il profilo del condòmino nel portale (1.13.0-beta.5, tappa 11): «Il mio profilo», «Password e accesso», «Avvisi per email». Le pagine sono quelle di F
 * (`portale/profilo/*`) e parlano solo dell'account che chiede: nessun id nell'indirizzo, nessun dato di un'altra persona. Gli indirizzi delle richieste
 * arrivano come prop; i salvataggi sono quelli di sempre (`profile.update`, `password.update`, le rotte dei due fattori), più gli avvisi qui sotto e le
 * due richieste allo studio ({@see RichiesteDalPortaleController}).
 *
 * Fuori da `CheckHasAnagrafica`, come le impostazioni: l'account si apre anche senza anagrafica. Un collaboratore che apre questi indirizzi vede il suo
 * account e basta, senza le due richieste allo studio (decisione 1483).
 */
class ProfiloDelPortaleController extends Controller
{
    /** «Il mio profilo». */
    public function profilo(Request $request): Response
    {
        $utente = $request->user();
        $anagrafica = $utente->anagrafica;

        return Inertia::render('portale/profilo/Profilo', [
            'persona' => $this->persona($request),
            'schede' => $this->schede(),
            'raggiunge' => $this->raggiunge($utente, $anagrafica),
            'casa' => $this->casa($request, $anagrafica),
            'per_entrare' => ['nome' => (string) $utente->name, 'email' => (string) $utente->email, 'salva_url' => route('profile.update')],
            'sicurezza' => [
                'due_passaggi' => $utente->two_factor_confirmed_at !== null,
                // P20 della tappa 11: l'ultimo accesso registrato (`users.last_login_at`), all'ora italiana.
                'ultimo_accesso' => DateHelper::istanteUtente($utente->last_login_at, 'Y-m-d H:i'),
                'due_passaggi_href' => route('user.profilo.accesso', ['attiva' => 1]),
            ],
            // Le due richieste sono dei condòmini (1483): chi ha il pannello non ha i due pulsanti, e le rotte gli danno 403.
            'eliminazione' => RichiesteDalPortaleController::puoChiedere($utente) ? $this->eliminazione($utente) : null,
            'correzione' => RichiesteDalPortaleController::puoChiedere($utente) ? $this->correzione($utente) : null,
            'oggi' => DateHelper::oggiUtente(),
            'conteggi' => TelaioDelPortale::conteggi(),
        ]);
    }

    /**
     * «Password e accesso». `?attiva=1` (da «Attiva i due passaggi» della sicurezza) apre la finestra, se i due passaggi non sono già attivi.
     *
     * `no-store, private` (1.13.0-beta.6, Coda 1196), come la pagina «Sicurezza 2FA» dello studio: la finestra dei due passaggi mostra la chiave, il
     * QR e i codici di recupero, e chi torna indietro con il browser sullo stesso computer non deve ritrovare la pagina com'era.
     */
    public function accesso(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $utente = $request->user();
        $attiva = $utente->two_factor_confirmed_at !== null;

        $risposta = Inertia::render('portale/profilo/Accesso', [
            'persona' => $this->persona($request),
            'schede' => $this->schede(),
            'password_url' => route('password.update'),
            'minimo' => (int) (Password::defaults()->appliedRules()['min'] ?? 10),
            'due_passaggi' => [
                'attiva' => $attiva,
                'attiva_dal' => $attiva ? DateHelper::istanteUtente(Carbon::parse($utente->two_factor_confirmed_at), 'Y-m-d') : null,
                // Quanti ne restano, mai quali, come nella pagina dello studio: dopo due accessi con un codice ne restano sei (Coda 1272).
                'codici_rimasti' => $attiva ? CodiciDiRecupero::rimasti($utente) : 0,
                'password_recente' => ! ConfermaPasswordRecente::scaduta($request),
                'password_url' => route('password.confirm.store'),
                'prepara_url' => route('two-factor.enable'),
                'conferma_url' => route('two-factor.confirm'),
                'codici_url' => route('two-factor.regenerate-recovery-codes'),
                'disattiva_url' => route('two-factor.disable'),
            ],
            'apri_attivazione' => $request->boolean('attiva') && ! $attiva,
            'conteggi' => TelaioDelPortale::conteggi(),
        ])->toResponse($request);
        $risposta->headers->set('Cache-Control', 'no-store, private');

        return $risposta;
    }

    /** «Avvisi per email». */
    public function avvisi(Request $request): Response
    {
        return Inertia::render('portale/profilo/Avvisi', [
            'persona' => $this->persona($request),
            'schede' => $this->schede(),
            'avvisi' => AvvisiDelPortale::perLaPagina($request->user()),
            'conteggi' => TelaioDelPortale::conteggi(),
        ]);
    }

    /** Un interruttore (`{voce, acceso}`) o una scelta veloce (`{scelta}`). Una voce che la persona non vede è un 422. */
    public function cambiaGliAvvisi(Request $request): RedirectResponse
    {
        $utente = $request->user();
        if ($request->has('scelta')) {
            $scelta = $request->validate(['scelta' => ['required', Rule::in(['tutti', 'essenziale', 'nessuno'])]])['scelta'];
            AvvisiDelPortale::scegli($utente, $scelta);
        } else {
            $dati = $request->validate([
                'voce' => ['required', 'string', Rule::in(AvvisiDelPortale::vociVisibili($utente))],
                'acceso' => ['required', 'boolean'],
            ]);
            AvvisiDelPortale::cambiaLaVoce($utente, $dati['voce'], $request->boolean('acceso'));
        }

        return to_route('user.profilo.avvisi');
    }

    /** La persona in testa alle tre schede. @return array{nome: string, palazzi: list<array{qualifica: ?string, palazzo: string}>, nel_portale_dal: string} */
    private function persona(Request $request): array
    {
        $utente = $request->user();

        return [
            'nome' => (string) $utente->name,
            'palazzi' => array_map(fn (array $p) => ['qualifica' => $p['qualifica'], 'palazzo' => $p['nome']], TelaioDelPortale::palazzi($request)),
            'nel_portale_dal' => (string) DateHelper::istanteUtente($utente->created_at, 'Y-m-d'),
        ];
    }

    /** @return array{profilo: string, accesso: string, avvisi: string} */
    private function schede(): array
    {
        return ['profilo' => route('user.profilo'), 'accesso' => route('user.profilo.accesso'), 'avvisi' => route('user.profilo.avvisi')];
    }

    /**
     * «Come ti raggiunge lo studio». Le convocazioni con il mezzo del core: il mezzo «proposto» vale come scelto, senza mezzo `null` («Nessun mezzo»,
     * decisione 1476); l'indirizzo è la PEC per la PEC, l'indirizzo di casa per la raccomandata. Le rate: l'email e la secondaria dell'anagrafica, unite
     * con « e » (P15). Il portale: l'email dell'account (1477). La correzione è la richiesta della finestra (1480): nessun collegamento.
     *
     * @return array<string, mixed>
     */
    private function raggiunge(User $utente, ?Anagrafica $anagrafica): array
    {
        $mezzo = $anagrafica === null ? null : MezzoDiConvocazione::per($anagrafica->only(['pec', 'indirizzo', 'email', 'mezzo_convocazione', 'pec_comunicata_il']))['mezzo'];
        $indirizzo = match ($mezzo) {
            'pec' => trim((string) $anagrafica?->pec),
            'raccomandata' => trim((string) $anagrafica?->indirizzo),
            default => '',
        };
        $rate = array_values(array_filter([trim((string) $anagrafica?->email), trim((string) $anagrafica?->email_secondaria)]));

        return [
            'convocazioni' => ['mezzo' => $mezzo, 'indirizzo' => $indirizzo !== '' ? $indirizzo : null],
            'rate' => $rate === [] ? null : implode(' e ', array_unique($rate)),
            'portale' => (string) $utente->email,
            'correzione_href' => null,
        ];
    }

    /**
     * «La tua casa nel condominio»: per ogni palazzo con unità attive, le unità con il nome (1474), il tipo e il piano, la qualifica del legame, i
     * millesimi della tabella di proprietà e la quota sul totale (in percento, due decimali: sono millesimi, non denaro). `posizione_href` c'è solo
     * quando la pagina «La mia posizione» esiste (tappa 13; scelta 10).
     *
     * @return list<array<string, mixed>>
     */
    private function casa(Request $request, ?Anagrafica $anagrafica): array
    {
        $palazzi = TelaioDelPortale::palazzi($request);
        if ($palazzi === []) {
            return [];
        }
        $unitaPerPalazzo = TelaioDelPortale::unitaAttive($anagrafica, array_column($palazzi, 'id'))->groupBy(fn (Immobile $i) => (int) $i->condominio_id);
        $condomini = Condominio::query()->whereIn('id', $unitaPerPalazzo->keys()->all())->get()->keyBy('id');
        $casa = [];
        foreach ($palazzi as $palazzo) {
            $unita = $unitaPerPalazzo->get($palazzo['id']);
            if ($unita === null || $unita->isEmpty()) {
                continue;
            }
            $millesimi = $this->millesimi($condomini->get($palazzo['id']), $unita->pluck('id')->map(fn ($id) => (int) $id)->all());
            $casa[] = [
                'palazzo' => $palazzo,
                'unita' => $unita->groupBy('id')->map(function ($righe) use ($millesimi) {
                    /** @var Immobile $i */
                    $i = $righe->first();
                    $m = $millesimi['valori'][(int) $i->id] ?? null;

                    return [
                        'id' => (int) $i->id,
                        'nome' => TelaioDelPortale::nomeUnita($i),
                        'descrizione' => $this->descrizione($i),
                        'qualifica' => TelaioDelPortale::qualifica($righe->map(fn (Immobile $r) => (string) $r->pivot->tipologia)->all()),
                        'millesimi' => $m,
                        'quota' => $m !== null && $millesimi['totale'] > 0 ? round($m / $millesimi['totale'] * 100, 2) : null,
                    ];
                })->values()->all(),
                'posizione_href' => Route::has('user.posizione') ? route('user.posizione', ['condominio' => $palazzo['id']]) : null,
            ];
        }

        return $casa;
    }

    /**
     * I millesimi delle unità nella tabella di proprietà del palazzo, e il totale della tabella. Un'unità che non c'è, o è esclusa, non ha millesimi.
     *
     * @param  list<int>  $unita
     * @return array{valori: array<int, float>, totale: float}
     */
    private function millesimi(?Condominio $condominio, array $unita): array
    {
        $tabella = $condominio !== null ? TabellaDiProprieta::di($condominio) : null;
        if ($tabella === null) {
            return ['valori' => [], 'totale' => 0.0];
        }
        $quote = QuotaTabella::query()->where('tabella_id', $tabella->id)->where(fn ($q) => $q->whereNull('escluso')->orWhere('escluso', false))
            ->get(['immobile_id', 'valore']);

        return [
            'valori' => $quote->whereIn('immobile_id', $unita)->mapWithKeys(fn ($q) => [(int) $q->immobile_id => (float) $q->valore])->all(),
            'totale' => (float) $quote->sum(fn ($q) => (float) $q->valore),
        ];
    }

    /** I piani dal primo al decimo in parole, come li scrive la pagina di F («secondo piano»). */
    private const PIANI = [1 => 'primo', 2 => 'secondo', 3 => 'terzo', 4 => 'quarto', 5 => 'quinto', 6 => 'sesto', 7 => 'settimo', 8 => 'ottavo',
        9 => 'nono', 10 => 'decimo'];

    /**
     * «abitazione · secondo piano»: il tipo dell'unità e il piano, già scritti; `null` se mancano tutti e due. Il piano è testo libero: un numero
     * diventa «piano terra», «secondo piano» (fino al decimo) o «piano 12», «piano -1»; un testo («Rialzato», «2° piano») resta com'è scritto.
     */
    private function descrizione(Immobile $immobile): ?string
    {
        $tipo = trim((string) $immobile->tipologiaImmobile?->nome);
        $piano = trim((string) $immobile->piano);
        $piano = match (true) {
            $piano === '' => '',
            $piano === '0' => 'piano terra',
            ctype_digit($piano) && isset(self::PIANI[(int) $piano]) => self::PIANI[(int) $piano] . ' piano',
            ctype_digit($piano) || preg_match('/^-\d+$/', $piano) === 1 => 'piano ' . $piano,
            default => $piano,
        };
        $parti = array_values(array_filter([$tipo !== '' ? mb_strtolower(mb_substr($tipo, 0, 1)) . mb_substr($tipo, 1) : '', $piano]));

        return $parti === [] ? null : implode(' · ', $parti);
    }

    /** «Elimina l'account»: la richiesta in attesa, se c'è. @return array{manda_url: string, chiesta_il: ?string, annulla_url: ?string} */
    private function eliminazione(User $utente): array
    {
        $r = RichiesteDalPortale::inAttesa($utente, RichiestaDalPortale::ELIMINAZIONE);

        return [
            'manda_url' => route('user.profilo.eliminazione.store'),
            'chiesta_il' => $r !== null ? DateHelper::istanteUtente($r->created_at, 'Y-m-d') : null,
            'annulla_url' => $r !== null ? route('user.profilo.eliminazione.destroy') : null,
        ];
    }

    /** «Chiedi una correzione»: la richiesta aperta, se c'è. Nel core `simulazione` è sempre falso. @return array<string, mixed> */
    private function correzione(User $utente): array
    {
        $r = RichiesteDalPortale::inAttesa($utente, RichiestaDalPortale::CORREZIONE);

        return [
            'manda_url' => route('user.profilo.correzione.store'),
            'aperta' => $r === null ? null : [
                'chiesta_il' => (string) DateHelper::istanteUtente($r->created_at, 'Y-m-d'),
                'campi' => array_values((array) ($r->dati['campi'] ?? [])),
                'palazzo' => $r->condominio?->nome,
                'riepilogo' => RichiesteDalPortale::riepilogo($r),
                'annulla_url' => route('user.profilo.correzione.destroy'),
            ],
            'simulazione' => false,
        ];
    }
}

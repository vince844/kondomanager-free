<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Assemblee\Sala;

use App\Enums\Assemblee\ArrivoDellaDelega;
use App\Enums\Assemblee\EsitoSeduta;
use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Assemblee\StatoDelega;
use App\Enums\Role;
use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\DelegaDellAssemblea;
use App\Models\User;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Settings\AssembleeSettings;
use App\Settings\PrintSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Le deleghe dell'assemblea (R7; art. 67 c. 1 e 5 disp. att.).
 *
 * - **Dove nascono**: «Deleghe ricevute» nel passo «In sala» prima dell'assemblea (`carta_prima`, con la scansione facoltativa), o in sala (`in_sala`, un
 *   gesto), o dal portale (`portale`, {@see dalPortale()}, senza migrazioni: la firma e la richiesta vanno in `dati`).
 * - **Il quinto** si conta **nel momento in cui si segna**, sulle teste e sul valore della fotografia (provvisoria prima dell'apertura), e solo con più di
 *   venti teste: le teste che il delegato rappresenta per delega, senza la sua. Oltre il quinto la delega si rifiuta con l'articolo, oppure, con la scelta
 *   «Decide il presidente», passa con il suo motivo; prima della sala si segna e la decide il presidente all'apertura.
 * - **Mai all'amministratore**: il nome dello studio nelle stampe, o una persona con il ruolo di amministratore.
 * - **Una persona, una delega valida per assemblea**: una seconda sostituisce la prima, che resta «revocata».
 * - **All'apertura** le deleghe valide si ricontano con la fotografia della seduta: quella che ora porta il delegato oltre il quinto si rifiuta (o la decide
 *   il presidente).
 *
 * Ogni delega, anche rifiutata, è una riga del registro.
 */
final class DelegheDellAssemblea
{
    public const ARTICOLO = 'art. 67 c. 1 disp. att.';

    public const FRASE_AMMINISTRATORE = 'All\'amministratore non possono essere conferite deleghe (art. 67 c. 5 disp. att.).';

    public const ESTENSIONI_DELLA_SCANSIONE = ['pdf', 'jpg', 'jpeg', 'png'];

    public function __construct(private readonly FotografiaDellaSeduta $fotografie) {}

    /**
     * «Deleghe ricevute»: la delega su carta prima dell'assemblea. Dall'assemblea convocata fino alla chiusura.
     *
     * @param array{delegante_anagrafica_id: int, delegato: array{anagrafica_id?: ?int, nome?: ?string}, ricevuta_il?: ?string, punti?: ?list<int>,
     *     motivo?: ?string} $dati
     */
    public function ricevuta(Assemblea $assemblea, array $dati, User $utente, ?UploadedFile $scansione = null): DelegaDellAssemblea
    {
        if (! in_array($assemblea->stato, [StatoAssemblea::CONVOCATA, StatoAssemblea::IN_CORSO], true)) {
            throw ValidationException::withMessages(['delegante_anagrafica_id' => 'Le deleghe si segnano dalla prima spedizione della convocazione fino alla chiusura.']);
        }
        $ricevuta = (string) ($dati['ricevuta_il'] ?? DateHelper::oggiUtente());
        if ($ricevuta > DateHelper::oggiUtente()) {
            throw ValidationException::withMessages(['ricevuta_il' => 'Il giorno in cui lo studio l\'ha ricevuta non può essere dopo oggi.']);
        }

        return $this->registra($assemblea, $dati, ArrivoDellaDelega::CARTA_PRIMA, $utente, CarbonImmutable::now(), null, $ricevuta, $scansione, false);
    }

    /**
     * «Dai la delega» dal portale (1.13.0-beta.5, tappa 15): la delega del condòmino loggato, che delega **sé stesso** (`delegante_anagrafica_id` è la sua
     * anagrafica, scelta dal portale e mai dalla richiesta). Passa da {@see registra()} come le altre: la stessa fotografia, gli stessi controlli (il delegato
     * non è chi delega né l'amministratore, i punti sono dell'assemblea) e lo stesso quinto; oltre il quinto con «Rifiuta» nasce rifiutata, con «Decide il
     * presidente» resta da decidere all'apertura (senza un motivo: nessuno l'ha ancora accettata). La firma (`accesso` o `mano`, con la scansione) e la
     * richiesta com'è arrivata stanno in `dati`, senza migrazioni. La riga del registro dice «…, data dal portale il …»: l'autore è il condòmino.
     *
     * Si dà fino all'apertura della sala e fino al giorno della riunione, e solo se lo studio non l'ha spenta ({@see chiusaDalPortale()}); altrimenti
     * un errore sul campo `delega`.
     *
     * Con la firma `accesso` il PDF della delega ({@see DelegaInPdf::conLAccesso()}) nasce nello stesso gesto e si conserva fra i documenti dell'assemblea,
     * come la scansione di quella firmata a mano: lo storico resta nel gestionale anche se la delega si revoca o si sostituisce. Con «Solo firmate a mano»
     * accesa (`deleghe_solo_a_mano`, decisione 1541) la firma con l'accesso non passa. `$avvisi` dice a chi va l'email (`email_al_delegato`, l'indirizzo o
     * `null`) e l'account del delegato la cui voce «Aggiornamento delega» decide (`account_del_delegato`, decisione 1554 (2)), e resta in `dati`: l'email
     * parte dopo, a gesto chiuso, e la revoca rilegge la voce. Solo per la delega che vale da subito: rifiutata o da decidere dal presidente, al delegato
     * l'email non parte, e `dati.email_al_delegato` resta `null` (tappa 16, dopo la decisione 1554).
     *
     * @param array{delegante_anagrafica_id: int, delegato: array{anagrafica_id?: ?int, nome?: ?string}, punti?: ?list<int>} $dati
     * @param array<string, mixed> $richiesta come l'ha scritta la persona: `a_chi`, `tutti_i_punti`, i numeri dei punti
     * @param array{email_al_delegato?: ?string, account_del_delegato?: ?int} $avvisi
     */
    public function dalPortale(Assemblea $assemblea, array $dati, string $firma, array $richiesta, User $utente, ?UploadedFile $scansione = null,
        array $avvisi = []): DelegaDellAssemblea
    {
        $chiusa = self::chiusaDalPortale($assemblea);
        if ($chiusa !== null) {
            throw ValidationException::withMessages(['delega' => self::erroreDelPortale($chiusa)]);
        }
        if (! in_array($firma, ['accesso', 'mano'], true)) {
            throw ValidationException::withMessages(['firma' => __('portale.delega.errori.firma')]);
        }
        if ($firma === 'accesso' && $assemblea->deleghe_solo_a_mano) {
            throw ValidationException::withMessages(['firma' => __('portale.delega.errori.solo_a_mano')]);
        }

        // La sala si può aprire mentre la delega arriva: con la riga dell'assemblea bloccata si ricontrolla dentro la transazione, e l'apertura (che blocca
        // la stessa riga prima di ricontare le deleghe) aspetta, o arriva prima e la delega si ferma qui. Anche il quinto si conta a riga bloccata.
        return DB::transaction(function () use ($assemblea, $dati, $firma, $richiesta, $utente, $scansione, $avvisi) {
            $adesso = Assemblea::query()->whereKey($assemblea->id)->lockForUpdate()->firstOrFail();
            $chiusa = self::chiusaDalPortale($adesso);
            if ($chiusa !== null) {
                throw ValidationException::withMessages(['delega' => self::erroreDelPortale($chiusa)]);
            }

            if ($firma === 'accesso' && $adesso->deleghe_solo_a_mano) {
                throw ValidationException::withMessages(['firma' => __('portale.delega.errori.solo_a_mano')]);
            }
            $inPiu = ['firma' => $firma, 'richiesta' => $richiesta]
                + ($firma === 'accesso' ? ['accesso' => ['user_id' => (int) $utente->id, 'email' => (string) $utente->email]] : [])
                + ['email_al_delegato' => filled($avvisi['email_al_delegato'] ?? null) ? (string) $avvisi['email_al_delegato'] : null]
                + (filled($avvisi['account_del_delegato'] ?? null) ? ['account_del_delegato' => (int) $avvisi['account_del_delegato']] : []);
            $pdf = $firma === 'accesso'
                ? fn (DelegaDellAssemblea $d) => $d->update(['documento_id' => app(DelegaInPdf::class)->conserva($assemblea, $d, $utente)])
                : null;

            return $this->registra($assemblea, $dati, ArrivoDellaDelega::PORTALE, $utente, CarbonImmutable::now(), null, DateHelper::oggiUtente(), $scansione,
                false, $inPiu, $pdf);
        });
    }

    /**
     * Perché la delega non si può dare, cambiare né revocare dal portale; `null` se si può. Una regola sola, per la pagina e per il server, e la pagina dice la
     * frase del perché: `annullata`, `deserta`, `tenuta` (la sala è chiusa, o la riunione registrata a mano), `cominciata` (una seduta si è aperta e non è
     * andata deserta), `passata` (il giorno della riunione è passato senza sala), `spenta` (lo studio ha spento «Deleghe dal portale»); `chiusa` per uno
     * stato che non è «convocata» e non ha una frase sua.
     *
     * Una seduta aperta e poi dichiarata deserta dopo l'appello non chiude la delega: la prima deserta rimette l'assemblea «convocata» per la seconda, e la
     * delega per la seconda si dà ancora.
     */
    public static function chiusaDalPortale(Assemblea $assemblea): ?string
    {
        $giorno = $assemblea->data?->format('Y-m-d');
        $aperta = $assemblea->relationLoaded('sedute')
            ? $assemblea->sedute->contains(fn ($s) => $s->aperta_il !== null && $s->esito !== EsitoSeduta::DESERTA)
            : $assemblea->sedute()->whereNotNull('aperta_il')->where(fn ($q) => $q->whereNull('esito')->orWhere('esito', '!=', EsitoSeduta::DESERTA->value))->exists();

        return match (true) {
            $assemblea->stato === StatoAssemblea::ANNULLATA => 'annullata',
            $assemblea->stato === StatoAssemblea::DESERTA => 'deserta',
            in_array($assemblea->stato, [StatoAssemblea::CHIUSA, StatoAssemblea::REGISTRATA_A_MANO], true) => 'tenuta',
            $assemblea->stato === StatoAssemblea::IN_CORSO || $aperta => 'cominciata',
            $assemblea->stato !== StatoAssemblea::CONVOCATA => 'chiusa',
            $giorno !== null && $giorno < DateHelper::oggiUtente() => 'passata',
            ! $assemblea->deleghe_dal_portale => 'spenta',
            default => null,
        };
    }

    /** L'errore del portale per una delega chiusa: «solo su carta» se lo studio l'ha spenta, altrimenti «non si può più». */
    public static function erroreDelPortale(string $perche): string
    {
        return __('portale.delega.errori.' . ($perche === 'spenta' ? 'spenta' : 'chiusa'));
    }

    /** La delega segnata in sala: un gesto. */
    public function gestoInSala(GestoInArrivo $g): array
    {
        $seduta = StatiDellaSala::sedutaApertaDelGesto($g, false);
        $delega = $this->registra($g->assemblea, $g->dati, ArrivoDellaDelega::IN_SALA, $g->utente, $g->segnatoIl, $g->numero, $g->giorno(), null,
            $g->dalFoglio($seduta));

        return ['versione' => null, 'messaggio' => $delega->stato === StatoDelega::RIFIUTATA ? $delega->motivo : null, 'delega_id' => (int) $delega->id];
    }

    /** «Revoca»: la delega non vale più (il delegante la ritira), con il motivo. */
    public function revoca(Assemblea $assemblea, DelegaDellAssemblea $delega, string $motivo, User $utente, \DateTimeInterface $quando, bool $dalFoglio = false): void
    {
        abort_unless((int) $delega->assemblea_id === (int) $assemblea->id, 404);
        if ($delega->stato !== StatoDelega::VALIDA) {
            throw ValidationException::withMessages(['delega' => 'Si revoca solo una delega valida.']);
        }
        if (trim($motivo) === '') {
            throw ValidationException::withMessages(['motivo' => 'Scrivi perché la delega si revoca.']);
        }
        RegistroModifiche::durante(GestiDelRegistro::dellaSala($assemblea, 'delega di ' . $delega->delegante_nome . ' a ' . $delega->delegato_nome . ' revocata',
            $quando, $dalFoglio, trim($motivo), array_filter([$delega->delegante_anagrafica_id, $delega->delegato_anagrafica_id])),
            fn () => $delega->update(['stato' => StatoDelega::REVOCATA->value, 'revocata_il' => $quando, 'motivo' => trim($motivo)]));
    }

    public function revocaInSala(GestoInArrivo $g): array
    {
        $delega = DelegaDellAssemblea::query()->where('assemblea_id', $g->assemblea->id)->whereKey($g->id('delega_id'))->first()
            ?? throw ValidationException::withMessages(['gesto' => 'La delega non è di questa assemblea.']);
        $seduta = StatiDellaSala::sedutaApertaDelGesto($g, false);
        $this->revoca($g->assemblea, $delega, $g->testo('motivo'), $g->utente, $g->segnatoIl, $g->dalFoglio($seduta));

        return ['versione' => null, 'messaggio' => null];
    }

    /**
     * Il presidente decide una delega oltre il quinto (con «Decide il presidente»): la accetta o la rifiuta, sempre con il motivo. Accettata, conta da quel
     * momento (`decisa_il`): finché era da decidere non contava, né nella barra né nel voto.
     */
    public function decidi(GestoInArrivo $g): array
    {
        $delega = DelegaDellAssemblea::query()->where('assemblea_id', $g->assemblea->id)->whereKey($g->id('delega_id'))->first()
            ?? throw ValidationException::withMessages(['gesto' => 'La delega non è di questa assemblea.']);
        $motivo = $g->testo('motivo');
        if ($motivo === '') {
            throw ValidationException::withMessages(['gesto' => 'Scrivi il motivo della scelta del presidente.']);
        }
        if ($delega->stato !== StatoDelega::VALIDA) {
            throw ValidationException::withMessages(['gesto' => 'Si decide solo una delega ancora valida.']);
        }
        $accetta = (bool) $g->dato('accetta', false);
        $seduta = StatiDellaSala::sedutaApertaDelGesto($g, false);
        RegistroModifiche::durante(GestiDelRegistro::dellaSala($g->assemblea, 'delega di ' . $delega->delegante_nome . ' a ' . $delega->delegato_nome
            . ($accetta ? ' accettata dal presidente' : ' rifiutata dal presidente'), $g->segnatoIl, $g->dalFoglio($seduta), $motivo,
            array_filter([$delega->delegante_anagrafica_id, $delega->delegato_anagrafica_id])),
            fn () => $delega->update(['stato' => $accetta ? StatoDelega::VALIDA->value : StatoDelega::RIFIUTATA->value,
                'motivo' => ($accetta ? 'Accettata dal presidente: ' : 'Rifiutata dal presidente: ') . $motivo,
                'dati' => array_diff_key((array) $delega->dati, ['da_decidere' => true]) + ['decisa_il' => $g->segnatoIl->toIso8601ZuluString()]]));

        return ['versione' => null, 'messaggio' => null];
    }

    /**
     * All'apertura, con la fotografia della seduta: le deleghe valide si ricontano in ordine di arrivo, per delegato; quella che lo porta oltre il quinto si
     * rifiuta con l'articolo, o con «Decide il presidente» resta da decidere. Rende le frasi per il controllo dell'apertura; con `$perIlRegistro` (e
     * `$soloLeggi`) le frasi per il perché della riga dell'apertura e per il prospetto, una per delega: «Delega di … a … rifiutata: all'apertura, …».
     *
     * @param array<string, mixed> $fotografia
     * @return list<string>
     */
    public function allApertura(Assemblea $assemblea, array $fotografia, \DateTimeInterface $quando, bool $soloLeggi = false, bool $perIlRegistro = false): array
    {
        $frasi = [];
        $decide = ImpostazioniDellaSala::dellaFotografia($fotografia)['delega_oltre_il_quinto'] === AssembleeSettings::DECIDE_IL_PRESIDENTE;
        $perDelegato = DelegaDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('stato', StatoDelega::VALIDA->value)->orderBy('id')->get()
            ->groupBy(fn (DelegaDellAssemblea $d) => self::chiDelDelegato($d->delegato_anagrafica_id, $d->delegato_nome));
        foreach ($perDelegato as $deleghe) {
            $finora = [];
            foreach ($deleghe as $d) {
                $quinto = self::quintoDi($fotografia, [...$finora, (int) $d->delegante_anagrafica_id], $d->delegato_anagrafica_id);
                // Accettata dal presidente oltre il quinto (`delega_decidi`): la sua decisione resta, e non si chiede di nuovo.
                if (! $quinto['oltre'] || ($decide && isset($d->dati['decisa_il']))) {
                    $finora[] = (int) $d->delegante_anagrafica_id;
                    continue;
                }
                $frase = 'All\'apertura, con la fotografia della seduta, ' . $d->delegato_nome . ' rappresenterebbe ' . $quinto['frase'] . ': oltre un quinto '
                    . self::diChe($quinto) . ' (' . self::ARTICOLO . ').';
                $frasi[] = match (true) {
                    $perIlRegistro => 'Delega di ' . $d->delegante_nome . ' a ' . $d->delegato_nome . ($decide ? ' da decidere dal presidente: ' : ' rifiutata: ')
                        . lcfirst($frase),
                    $decide => $frase . ' Decide il presidente.',
                    default => $frase,
                };
                if ($soloLeggi) {
                    continue;
                }
                if ($decide) {
                    $d->update(['dati' => (array) $d->dati + ['da_decidere' => true, 'quinto_all_apertura' => $quinto]]);
                } else {
                    $d->update(['stato' => StatoDelega::RIFIUTATA->value, 'motivo' => $frase, 'dati' => (array) $d->dati + ['quinto_all_apertura' => $quinto]]);
                }
            }
        }

        return $frasi;
    }

    /**
     * Le deleghe rifiutate dal programma per il quinto che con i millesimi di adesso ci starebbero: la frase per chi ha appena cambiato la tabella del valore
     * dopo la convocazione (decisione 1754). Il caso: con «Box» la delega di Rossi a Neri portava 302,50 millesimi su 154,00 ammessi; con «Proprietà» sono
     * 65,00 su 200,00. Lo studio decide se registrarla di nuovo: il programma non la riaccetta da solo, perché nel frattempo Rossi può averne parlato con
     * altri. Quelle rifiutate dal presidente, e quelle di chi ha già un'altra delega valida, no.
     */
    public function fraseDelleRifiutate(Assemblea $assemblea): ?string
    {
        $deleghe = DelegaDellAssemblea::query()->where('assemblea_id', $assemblea->id)->orderBy('id')->get();
        $valide = $deleghe->where('stato', StatoDelega::VALIDA);
        $rifiutate = $deleghe->filter(fn (DelegaDellAssemblea $d) => $d->stato === StatoDelega::RIFIUTATA && ! isset($d->dati['decisa_il'])
            && ! $valide->contains('delegante_anagrafica_id', $d->delegante_anagrafica_id))->keyBy('delegante_anagrafica_id');
        if ($rifiutate->isEmpty()) {
            return null;
        }
        $fotografia = $this->fotografiaDiAdesso($assemblea);
        $portate = [];
        foreach ($valide as $d) {
            $portate[self::chiDelDelegato($d->delegato_anagrafica_id, $d->delegato_nome)][] = (int) $d->delegante_anagrafica_id;
        }
        $chi = [];
        foreach ($rifiutate as $d) {
            $delegato = self::chiDelDelegato($d->delegato_anagrafica_id, $d->delegato_nome);
            $sue = [...($portate[$delegato] ?? []), (int) $d->delegante_anagrafica_id];
            if (! self::quintoDi($fotografia, $sue, $d->delegato_anagrafica_id)['oltre']) {
                $portate[$delegato] = $sue;
                $chi[] = $d->delegante_nome . ' a ' . $d->delegato_nome;
            }
        }

        return match (count($chi)) {
            0 => null,
            1 => 'La delega di ' . $chi[0] . ' era stata rifiutata perché superava il quinto: con questa tabella ci sta. Se vale ancora, registrala di nuovo.',
            default => 'Queste deleghe erano state rifiutate perché superavano il quinto, e con questa tabella ci stanno: ' . implode('; ', $chi) . '. Se valgono ancora, registrale di nuovo.',
        };
    }

    /**
     * Il quinto di un delegato: le teste della costituzione che porta per delega (quelle dei deleganti dati), senza la sua, e il loro valore.
     *
     * @param array<string, mixed> $fotografia
     * @param list<int> $deleganti
     * @return array<string, mixed> il conto di {@see ContiDellaSala::quinto()}
     */
    public static function quintoDi(array $fotografia, array $deleganti, ?int $delegato): array
    {
        $teste = 0;
        $valore = 0;
        foreach ((array) $fotografia['costituzione']['teste'] as $t) {
            $persone = array_map('intval', $t['persone']);
            if ($delegato !== null && in_array($delegato, $persone, true)) {
                continue;
            }
            if (array_intersect($persone, $deleganti) !== []) {
                $teste++;
                $valore += (int) $t['millesimi'];
            }
        }

        return ContiDellaSala::quinto((int) $fotografia['costituzione']['totale_teste'], (int) $fotografia['costituzione']['totale_valore'], $teste, $valore);
    }

    /**
     * La delega, controllata e scritta con la sua riga: chi delega è una persona della fotografia, il delegato non è l'amministratore né chi delega, il quinto
     * al momento; la delega di prima della stessa persona si revoca quando questa è valida.
     *
     * @param array<string, mixed> $dati
     * @param array<string, mixed> $inPiu ciò che va in `dati` oltre al quinto: dal portale la firma e la richiesta
     */
    private function registra(Assemblea $assemblea, array $dati, ArrivoDellaDelega $arrivo, User $utente, \DateTimeInterface $quando, ?string $numero,
        string $ricevuta, ?UploadedFile $scansione, bool $dalFoglio, array $inPiu = [], ?\Closure $allaFine = null): DelegaDellAssemblea
    {
        $fotografia = $this->fotografiaDiAdesso($assemblea);
        $deleganteId = (int) ($dati['delegante_anagrafica_id'] ?? 0);
        $persone = (array) $fotografia['persone'];
        if (! isset($persone[$deleganteId])) {
            throw ValidationException::withMessages([$arrivo === ArrivoDellaDelega::IN_SALA ? 'gesto' : 'delegante_anagrafica_id' =>
                'Chi delega non è fra i condòmini di questa assemblea.']);
        }
        $deleganteNome = (string) $persone[$deleganteId]['nome'];
        $chiave = $arrivo === ArrivoDellaDelega::IN_SALA ? 'gesto' : 'delegato';
        $delegato = (array) ($dati['delegato'] ?? []);
        $delegatoId = isset($delegato['anagrafica_id']) && (int) $delegato['anagrafica_id'] > 0 ? (int) $delegato['anagrafica_id'] : null;
        $delegatoNome = $delegatoId !== null ? (string) (Anagrafica::query()->whereKey($delegatoId)->value('nome') ?? '') : trim((string) ($delegato['nome'] ?? ''));
        if ($delegatoNome === '') {
            throw ValidationException::withMessages([$chiave => 'Scrivi a chi è la delega: un condòmino, o il nome di una persona.']);
        }
        if ($delegatoId === $deleganteId) {
            throw ValidationException::withMessages([$chiave => 'Chi delega non può delegare sé stesso.']);
        }
        if (self::eLAmministratore($delegatoNome, $delegatoId)) {
            throw ValidationException::withMessages([$chiave => self::FRASE_AMMINISTRATORE]);
        }
        $punti = array_values(array_unique(array_map('intval', (array) ($dati['punti'] ?? []))));
        if ($punti !== [] && $assemblea->punti()->whereIn('id', $punti)->count() !== count($punti)) {
            throw ValidationException::withMessages([$chiave => 'I punti della delega non sono di questa assemblea.']);
        }
        $unita = [];
        foreach ((array) $fotografia['unita'] as $id => $u) {
            if (in_array($deleganteId, array_map(fn ($t) => (int) $t['anagrafica_id'], (array) $u['titolari']), true)) {
                $unita[] = (int) $id;
            }
        }
        sort($unita);

        // Il quinto con questa delega: le altre deleghe valide allo stesso delegato, senza quella di prima di chi delega (questa la sostituisce).
        $altre = DelegaDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('stato', StatoDelega::VALIDA->value)
            ->where('delegante_anagrafica_id', '!=', $deleganteId)->get()
            ->filter(fn ($d) => self::chiDelDelegato($d->delegato_anagrafica_id, $d->delegato_nome) === self::chiDelDelegato($delegatoId, $delegatoNome))
            ->pluck('delegante_anagrafica_id')->map(fn ($id) => (int) $id)->all();
        $quinto = self::quintoDi($fotografia, [...$altre, $deleganteId], $delegatoId);
        $motivo = trim((string) ($dati['motivo'] ?? ''));
        $stato = StatoDelega::VALIDA;
        $nota = null;
        $daDecidere = false;
        if ($quinto['oltre']) {
            $oltre = 'Con questa delega ' . $delegatoNome . ' rappresenterebbe ' . $quinto['frase'] . ': oltre un quinto ' . self::diChe($quinto) . ' (' . self::ARTICOLO . ').';
            if (ImpostazioniDellaSala::dellaFotografia($fotografia)['delega_oltre_il_quinto'] !== AssembleeSettings::DECIDE_IL_PRESIDENTE) {
                $stato = StatoDelega::RIFIUTATA;
                $nota = $oltre;
            } elseif ($motivo !== '') {
                $nota = 'Oltre un quinto ' . self::diChe($quinto) . ', accettata dal presidente: ' . $motivo;
            } elseif ($arrivo === ArrivoDellaDelega::IN_SALA) {
                throw ValidationException::withMessages(['gesto' => $oltre . ' Decide il presidente: scrivi il motivo per accettarla.']);
            } else {
                $daDecidere = true;
                $nota = $oltre . ' La decide il presidente all\'apertura.';
            }
        }
        // L'email al delegato parte solo per la delega che vale da subito ({@see \App\Support\Portale\AssembleeDelPortale}): non per quella rifiutata, né
        // per quella oltre il quinto da decidere dal presidente, che il delegato non conta in «Rappresenti anche» finché il presidente non la accetta. Allora
        // `dati` non tiene l'indirizzo, e il registro, la card, l'email allo studio e la revoca non dicono partita un'email che non è partita (tappa 16, dopo
        // la decisione 1554). Il caso: la sesta delega a Gallo Enzo supera il quinto con «Decide il presidente»; a Gallo non arriva niente, né poi il «non
        // vale più» se chi l'ha data la revoca.
        if (array_key_exists('email_al_delegato', $inPiu) && ($stato !== StatoDelega::VALIDA || $daDecidere)) {
            $inPiu['email_al_delegato'] = null;
            unset($inPiu['account_del_delegato']);
        }

        $frase = 'delega di ' . $deleganteNome . ' a ' . $delegatoNome . match (true) {
            $stato === StatoDelega::RIFIUTATA => ', rifiutata: oltre un quinto ' . self::diChe($quinto),
            $arrivo === ArrivoDellaDelega::IN_SALA => ', segnata in sala alle ' . CarbonImmutable::instance($quando)->setTimezone((string) config('app.user_timezone', 'Europe/Rome'))->format('H:i'),
            $arrivo === ArrivoDellaDelega::PORTALE => ', data dal portale il ' . CarbonImmutable::parse($ricevuta)->format('d/m/Y')
                . match ($inPiu['firma'] ?? null) {
                    'accesso' => ', firmata con l\'accesso',
                    'mano' => ', firmata a mano con il file caricato',
                    default => '',
                }
                . (filled($inPiu['email_al_delegato'] ?? null) ? ', email al delegato' : ''),
            default => ', ricevuta su carta il ' . CarbonImmutable::parse($ricevuta)->format('d/m/Y'),
        };

        return RegistroModifiche::durante(GestiDelRegistro::dellaSala($assemblea, $frase, $quando, $dalFoglio, $nota, array_filter([$deleganteId, $delegatoId])),
            function () use ($assemblea, $deleganteId, $deleganteNome, $unita, $delegatoId, $delegatoNome, $punti, $arrivo, $ricevuta, $quando, $stato, $nota,
                $quinto, $daDecidere, $numero, $utente, $scansione, $inPiu, $allaFine) {
                $delega = DelegaDellAssemblea::create([
                    'assemblea_id' => $assemblea->id, 'delegante_anagrafica_id' => $deleganteId, 'delegante_nome' => $deleganteNome, 'unita' => $unita,
                    'delegato_anagrafica_id' => $delegatoId, 'delegato_nome' => $delegatoNome, 'punti' => $punti === [] ? null : $punti,
                    'arrivata_come' => $arrivo->value, 'ricevuta_il' => $ricevuta, 'segnata_il' => $arrivo === ArrivoDellaDelega::IN_SALA ? $quando : null,
                    'stato' => $stato->value, 'motivo' => $nota, 'dati' => ['quinto' => $quinto] + ($daDecidere ? ['da_decidere' => true] : []) + $inPiu, 'gesto' => $numero,
                    'created_by' => $utente->id,
                ]);
                if ($scansione !== null) {
                    $delega->update(['documento_id' => $this->scansione($assemblea, $delega, $scansione, $utente)]);
                }
                if ($allaFine !== null) {
                    $allaFine($delega);
                }
                if ($stato === StatoDelega::VALIDA) {
                    foreach (DelegaDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('delegante_anagrafica_id', $deleganteId)
                        ->where('stato', StatoDelega::VALIDA->value)->where('id', '!=', $delega->id)->get() as $prima) {
                        $prima->update(['stato' => StatoDelega::REVOCATA->value, 'revocata_il' => $quando,
                            'motivo' => 'Sostituita dalla delega a ' . $delegatoNome . '.']);
                    }
                }

                return $delega->refresh();
            });
    }

    /** La fotografia per le deleghe: quella della seduta aperta, o la provvisoria. @return array<string, mixed> */
    private function fotografiaDiAdesso(Assemblea $assemblea): array
    {
        $aperta = StatiDellaSala::sedutaAperta($assemblea);

        return $aperta?->fotografia ?? $this->fotografie->provvisoria($assemblea);
    }

    /** La scansione della delega fra i documenti dell'assemblea, fuori dall'archivio e dal portale: PDF o immagine, al più 10 MB. */
    private function scansione(Assemblea $assemblea, DelegaDellAssemblea $delega, UploadedFile $file, User $utente): int
    {
        $estensione = mb_strtolower($file->getClientOriginalExtension());
        if (! in_array($estensione, self::ESTENSIONI_DELLA_SCANSIONE, true) || $file->getSize() > \App\Support\LimiteCaricamento::regolaMax(10.0) * 1024) {
            throw ValidationException::withMessages(['scansione' => 'La scansione della delega è un PDF o un\'immagine (pdf, jpg, png), al più 10 MB.']);
        }
        $percorso = app(ArchivioDocumenti::class)->salva($file);
        DB::afterRollBack(fn () => app(ArchivioDocumenti::class)->elimina($percorso));
        $documento = $assemblea->documenti()->create([
            'name' => 'Delega di ' . $delega->delegante_nome . ' a ' . $delega->delegato_nome, 'description' => 'La delega ricevuta per l\'assemblea',
            'path' => $percorso, 'mime_type' => (string) $file->getMimeType(), 'file_size' => (int) $file->getSize(), 'created_by' => $utente->id,
            'is_published' => false, 'is_approved' => true,
        ]);

        return (int) $documento->id;
    }

    /**
     * Il delegato come chiave, per il quinto quando la delega arriva e all'apertura, e per la delega sostituita del portale: l'anagrafica, o il nome scritto
     * con lo stesso confronto del nome dell'amministratore ({@see paroleDelNome()}: le parole in qualunque ordine, senza maiuscole né accenti). Decisione 1554
     * (5): cinque deleghe a «Luca Neri» e la sesta a «Neri Luca» o a «Lucà Neri» sono sei deleghe alla stessa persona, e la sesta supera il quinto. Un nome
     * senza lettere latine (in cinese, in ebraico) non ha parole: resta com'è scritto, in minuscolo e senza spazi doppi, perché non diventi un nome vuoto
     * uguale a tutti gli altri.
     */
    public static function chiDelDelegato(?int $anagraficaId, ?string $nome): string
    {
        if ($anagraficaId !== null) {
            return 'anagrafica:' . $anagraficaId;
        }
        $parole = self::paroleDelNome((string) $nome);

        return 'nome:' . ($parole !== '' ? $parole : self::normale((string) $nome));
    }

    /** «dei condòmini», «del valore», «dei condòmini e del valore». @param array<string, mixed> $quinto */
    private static function diChe(array $quinto): string
    {
        return match (true) {
            $quinto['oltre_teste'] && $quinto['oltre_valore'] => 'dei condòmini e del valore',
            $quinto['oltre_teste'] => 'dei condòmini',
            default => 'del valore',
        };
    }

    /**
     * Il delegato è l'amministratore: il nome dello studio nelle stampe, o una persona con il ruolo di amministratore (anche l'utente dell'anagrafica). Il nome
     * si confronta con le parole in qualunque ordine, senza maiuscole né accenti: l'utente è scritto «Andrea Costa», il convocato «Costa Andrea», e chi
     * scrive a mano può fare l'uno o l'altro.
     */
    public static function eLAmministratore(string $nome, ?int $anagraficaId): bool
    {
        $parole = self::paroleDelNome($nome);
        if ($parole === '') {
            return false;
        }
        $studio = self::paroleDelNome((string) app(PrintSettings::class)->studio_nome);
        if ($studio !== '' && $parole === $studio) {
            return true;
        }
        $amministratori = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::AMMINISTRATORE->value))->get(['id', 'name']);
        if ($amministratori->contains(fn (User $u) => self::paroleDelNome((string) $u->name) === $parole)) {
            return true;
        }
        $utente = $anagraficaId === null ? null : Anagrafica::query()->whereKey($anagraficaId)->value('user_id');

        return $utente !== null && $amministratori->contains('id', (int) $utente);
    }

    private static function normale(string $testo): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $testo)));
    }

    /** Le parole del nome in ordine alfabetico, senza accenti né maiuscole: «Costa Andrea» e «andrea  costà» sono la stessa persona. */
    private static function paroleDelNome(string $nome): string
    {
        $parole = array_filter(explode(' ', (string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($nome)))));
        sort($parole);

        return implode(' ', $parole);
    }
}

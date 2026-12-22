<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestionale\RispostaPromemoria;
use App\Models\User;
use App\Services\Gestionale\Inbox\CompitoDellaSegnalazione;
use App\Services\Gestionale\Inbox\CompitoDellErrore;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * La funzione sola che scrive le risposte dell'amministratore ai promemoria (la tabella `risposte_promemoria`): «Registra che hai agito», «Fatto», «Non serve»,
 * «Ricordamelo», «Riapri», «Mettilo in agenda». Le date non si scrivono mai (si calcolano a ogni lettura): qui c'è solo ciò che l'amministratore ha detto,
 * con il registro di ogni gesto nella forma di {@see RegistroDelGesto}. Lo scrive solo il server; un `registro` mandato dalla pagina non si legge.
 *
 * **Due amministratori insieme.** Ogni risposta si scrive in una transazione: prima la riga vuota con la sua chiave (`insertOrIgnore`: se c'è già non succede
 * niente), poi la lettura con il lucchetto, poi la scrittura. Senza la prima mossa, la prima volta la riga non c'è, il lucchetto non tiene niente e la seconda
 * richiesta finirebbe sull'indice unico. «Fatto» fa lo stesso per la riga dell'esercizio e per ogni persona, nella stessa transazione; il promemoria nell'agenda
 * si scrive nella stessa transazione della risposta, che tiene il suo id.
 *
 * **L'agenda.** «Ricordamelo» e «Mettilo in agenda» scrivono un evento nell'agenda del condominio ({@see InboxService::creaPromemoria()}), il giorno scelto alle
 * 09:00, scritte come le scrive il resto dell'agenda: l'ora così come si legge, «alle 09:00», d'inverno e d'estate. Una risposta ha un evento solo per tipo: una seconda volta si sposta lo stesso; se non c'è più, se ne
 * scrive uno nuovo. Il giorno vero lo dice l'evento (spostato nell'agenda, vale il giorno nuovo): `ricordami_il` è la copia del giorno scelto, per il registro.
 * Il promemoria del compito di una segnalazione non porta l'oggetto della segnalazione, che si legge solo aprendola: l'agenda dello studio la legge anche chi
 * non apre le segnalazioni ({@see TITOLO_DEL_PROMEMORIA_DELLA_SEGNALAZIONE}). Quello di un errore avvisato non porta il codice, il nome di chi ha avvisato
 * né la sua nota ({@see CompitoDellErrore::TITOLO_DEL_PROMEMORIA}).
 *
 * **I compiti dell'agenda** (le due Inbox): «Fatto» e «Non serve» chiudono l'evento come facevano «Completa» e «Rifiuta», e scrivono la risposta, riga
 * `compito` con il titolo e il tipo copiati al primo gesto (la risposta resta quando l'evento se ne va). «Ricordamelo» non chiude niente: sposta l'evento al
 * giorno scelto, o, per i tipi in cui il giorno è una scadenza, lo riscrive il programma o dice da quando il compito aspetta, scrive un promemoria a parte
 * ({@see COMPITI_CON_IL_PROMEMORIA_A_PARTE}). La regola che nasconde il compito
 * fino al giorno è {@see Evento::scopeCompitiAperti()}. Le chiusure da sole del programma non passano di qui, e restano come sono.
 */
final class RispostePromemoria
{
    public const COMPITO = 'compito';
    public const SEI_MESI = 'sei_mesi';
    public const RENDICONTO = 'rendiconto';
    public const PERSONA = 'persona';

    public const AGITO = 'agito';
    public const FATTO = 'fatto';
    public const NON_SERVE = 'non_serve';
    public const RICORDAMELO = 'ricordamelo';

    /** L'ora del promemoria nell'agenda, nel fuso dell'amministratore. */
    public const ORA_DEL_PROMEMORIA = '09:00';

    /** `argomento|condominio|esercizio|persona`, con `-` dove manca. */
    public static function chiave(string $argomento, ?int $condominio, ?int $esercizio, ?int $persona): string
    {
        return implode('|', [$argomento, $condominio ?? '-', $esercizio ?? '-', $persona ?? '-']);
    }

    public static function chiaveDelCompito(int $evento): string
    {
        return self::COMPITO . '|' . $evento;
    }

    /**
     * I tipi di compito in cui il giorno dell'evento è una scadenza (il pagamento di una fattura, l'F24) o lo riscrive il programma a ogni salvataggio della
     * fattura (la convocazione per lo sforo, la ratifica, la sopravvenienza, il deficit ereditato); i commenti e gli allegati, che tornano prima se ne arriva
     * uno nuovo e allora devono contare con il loro giorno (nel numero della barra, fra gli urgenti); la segnalazione di guasto, il bonifico segnalato e le email ferme, il cui
     * giorno dice da quando aspettano («aperta il», «segnalato il», i più vecchi prima): «Ricordamelo» lascia l'evento al suo giorno e scrive un promemoria a
     * parte. Per gli altri il giorno dell'evento è solo un promemoria, e si sposta. L'errore avvisato ha il promemoria a parte per un'altra ragione, e sta
     * in {@see promemoriaAParte()}: il compito porta il nome di chi ha avvisato e la sua nota, che legge solo chi ha «Gestisci impostazioni generali», e
     * spostato finirebbe nell'agenda dello studio, che legge anche chi non ce l'ha.
     */
    public const COMPITI_CON_IL_PROMEMORIA_A_PARTE = ['pagamento_fornitore', 'versamento_ritenuta', 'convocazione_urgenza', 'ratifica_sforo',
        'emissione_rata_sopravvenienza', 'pianifica_ripianamento_deficit', 'commento', 'allegato', 'segnalazione_guasto', 'verifica_pagamento', 'da_moderare', 'email_ferme'];

    /** I tipi con la scadenza: se il programma la anticipa, il compito torna quel giorno. */
    public const COMPITI_CON_LA_SCADENZA = ['pagamento_fornitore', 'versamento_ritenuta', 'convocazione_urgenza', 'ratifica_sforo',
        'emissione_rata_sopravvenienza', 'pianifica_ripianamento_deficit'];

    public const FRASE_SCADENZA_CAMBIATA = 'La scadenza è cambiata: il compito è tornato.';

    public const FRASE_RIAPERTO = 'Il programma l\'ha riaperto dopo il tuo «Ricordamelo»: il compito è tornato.';

    /** «Fatto» sul bonifico segnalato, finché la segnalazione è in verifica: il condòmino resterebbe «in verifica» per sempre. */
    public const FRASE_PRIMA_L_INCASSO = 'Prima registra l\'incasso con «Registra l\'incasso», o rifiuta la segnalazione con «Non serve».';

    /** I compiti che tornano prima del giorno quando arriva una cosa nuova, con le parole della riga. */
    public const COMPITI_CHE_TORNANO_PRIMA = ['commento' => 'un commento nuovo', 'allegato' => 'un allegato nuovo', 'da_moderare' => 'qualcosa di nuovo da moderare'];

    /** Il bonifico segnalato dal portale: «Non serve» è il rifiuto della segnalazione, che il condòmino legge. */
    public const BONIFICO_SEGNALATO = 'verifica_pagamento';

    public const FRASE_PROMEMORIA_TOLTO = 'Il promemoria nell\'agenda è stato tolto: il compito è tornato.';

    /** Il messaggio dopo «Elimina» sul compito rimandato dall'agenda (Coda 1027), con il giorno a cui torna al posto di `:giorno`. */
    public const MESSAGGIO_RINVIO_TOLTO = 'Ho tolto il rinvio: il compito è tornato in «Da fare», al :giorno.';

    /** Lo stesso messaggio quando il giorno del compito è stato cambiato dopo il rinvio: il giorno scelto dopo resta. */
    public const MESSAGGIO_RINVIO_TOLTO_GIORNO_CAMBIATO = 'Ho tolto il rinvio. Il giorno del compito l\'avevi cambiato dopo: resta il :giorno.';

    /** La finestra dell'agenda promette di togliere un rinvio (`solo_rinvio`) che intanto non c'è più: il compito non si elimina. */
    public const MESSAGGIO_RINVIO_NON_C_E_PIU = 'Il rinvio non c\'è più: il compito non è stato eliminato. Ricarica la pagina.';

    /**
     * Il titolo del promemoria di «Ricordamelo» sul compito di una segnalazione, con il nome del condominio al posto di `:condominio`. L'agenda dello studio
     * la legge anche chi non apre le segnalazioni: l'oggetto della segnalazione non ci va, si legge solo aprendola. Le parole stanno qui sole.
     */
    public const TITOLO_DEL_PROMEMORIA_DELLA_SEGNALAZIONE = 'Riprendi una segnalazione · :condominio';

    /** La descrizione di serie dello stesso promemoria: anche qui niente oggetto. */
    public const DESCRIZIONE_DEL_PROMEMORIA_DELLA_SEGNALAZIONE = 'La segnalazione resta in «Da fare» al suo giorno: si legge aprendola.';

    /** Il tipo del compito: la colonna, o `meta.type` per i compiti che i listener scrivono senza la colonna. */
    public static function tipoDelCompito(Evento $compito): string
    {
        return (string) ($compito->tipo?->value ?? $compito->meta['type'] ?? 'generic');
    }

    public static function promemoriaAParte(Evento $compito): bool
    {
        $tipo = self::tipoDelCompito($compito);

        return in_array($tipo, self::COMPITI_CON_IL_PROMEMORIA_A_PARTE, true) || $tipo === CompitoDellErrore::TIPO;
    }

    public static function eUnBonificoSegnalato(Evento $compito): bool
    {
        return self::tipoDelCompito($compito) === self::BONIFICO_SEGNALATO;
    }

    /**
     * «Fatto» su un compito dell'agenda: chiude l'evento come faceva «Completa» (`is_completed`, `completed_at`) e scrive la risposta con la nota, che qui è
     * facoltativa. Un promemoria a parte ancora nell'agenda si toglie.
     */
    public function fattoDelCompito(Evento $compito, ?string $nota, ?User $utente): RispostaPromemoria
    {
        $r = DB::transaction(function () use ($compito, $nota, $utente) {
            // Il registro delle modifiche: il compito chiuso da una persona è una sua riga, con il titolo copiato (il programma che chiude da solo no).
            if ($utente !== null) {
                RegistroModifiche::gesto(GestiDelRegistro::agenda($compito, 'Compito chiuso: fatto', self::notaPulita($nota)));
            }
            $r = $this->chiudiIlCompito($compito, self::FATTO, self::notaPulita($nota), $utente, []);
            // Sul bonifico segnalato la rata non resta «in verifica»: si riallinea alle quote, con l'incasso dopo la segnalazione se c'è.
            if (self::eUnBonificoSegnalato($compito)) {
                app(SegnalazioneDelBonifico::class)->chiusa($compito);
            }
            // Coda 679, R10: il memo e il suo compito sono una cosa sola, e la risposta passa dal memo.
            \App\Services\Assemblee\MemoriaDelCondominio::dopoLaRispostaDelCompito($compito, self::FATTO, ['nota' => self::notaPulita($nota)], $utente);
            \App\Services\Assemblee\Seguito\CoseDaFare::dopoLaRispostaDelCompito($compito, self::FATTO, ['nota' => self::notaPulita($nota)], $utente);
            // Le richieste dal profilo del portale (1.13.0-beta.5): la correzione fatta.
            \App\Services\Portale\RichiesteDalPortale::dopoLaRispostaDelCompito($compito, self::FATTO, ['nota' => self::notaPulita($nota)], $utente);

            return $r;
        });
        InboxService::clearAdminCache();

        return $r;
    }

    /**
     * «Non serve» su un compito dell'agenda, con il motivo: chiude l'evento come «Fatto». Sul bonifico segnalato dal portale è il rifiuto della segnalazione,
     * come faceva «Rifiuta»: sull'evento del condòmino collegato (`related_event_id`, e nessun altro; con più rate tutte quelle di `related_event_ids`)
     * lo stato `rejected`, il motivo e il giorno, che il portale mostra.
     */
    public function nonServeDelCompito(Evento $compito, string $motivo, ?User $utente): RispostaPromemoria
    {
        $r = DB::transaction(function () use ($compito, $motivo, $utente) {
            if ($utente !== null) {
                RegistroModifiche::gesto(GestiDelRegistro::agenda($compito, self::eUnBonificoSegnalato($compito) ? 'Segnalazione del bonifico rifiutata'
                    : 'Compito chiuso: non serve', self::notaPulita($motivo)));
            }
            $rifiutate = $this->rifiutaLaSegnalazione($compito, $motivo);
            $r = $this->chiudiIlCompito($compito, self::NON_SERVE, self::notaPulita($motivo), $utente, $rifiutate === [] ? []
                : ['segnalazione_rifiutata' => $rifiutate[0]] + (count($rifiutate) > 1 ? ['segnalazioni_rifiutate' => $rifiutate] : []));
            // R10: «Non serve più» dal menu del compito chiude anche il memo, con il motivo.
            \App\Services\Assemblee\MemoriaDelCondominio::dopoLaRispostaDelCompito($compito, self::NON_SERVE, ['motivo' => self::notaPulita($motivo)], $utente);
            \App\Services\Assemblee\Seguito\CoseDaFare::dopoLaRispostaDelCompito($compito, self::NON_SERVE, ['motivo' => self::notaPulita($motivo)], $utente);
            // La richiesta dal profilo del portale con la risposta dello studio: per l'eliminazione, l'email alla persona con il motivo.
            \App\Services\Portale\RichiesteDalPortale::dopoLaRispostaDelCompito($compito, self::NON_SERVE, ['motivo' => self::notaPulita($motivo)], $utente);

            return $r;
        });
        InboxService::clearAdminCache();

        return $r;
    }

    /**
     * «Ricordamelo il…» su un compito dell'agenda: non chiude niente. Il giorno va nell'agenda, alle 09:00 come si leggono nell'agenda: si sposta l'evento
     * (la stessa durata; il giorno di prima resta nel registro), o, per i tipi di {@see COMPITI_CON_IL_PROMEMORIA_A_PARTE}, si scrive un promemoria a parte,
     * uno per risposta. Per i commenti e gli allegati si tiene il giorno dell'ultimo aggiornamento e il contatore: uno nuovo fa tornare il compito prima.
     */
    public function ricordameloDelCompito(Evento $compito, string $giorno, ?string $nota, User $utente): RispostaPromemoria
    {
        $nota = self::notaPulita($nota);
        // Il registro delle modifiche: il compito spostato da una persona («Ricordamelo il…») è una sua riga.
        $r = DB::transaction(fn () => RegistroModifiche::durante(GestiDelRegistro::agenda($compito, 'Compito rimandato al ' . \Carbon\CarbonImmutable::parse($giorno)->format('d/m/Y'), $nota),
            fn () => $this->scriviDelCompito($compito, function (RispostaPromemoria $r) use ($compito, $giorno, $nota, $utente) {
            $dati = ['giorno' => $giorno];
            if (self::promemoriaAParte($compito)) {
                [$titolo, $diSerie] = self::titoloEDescrizioneDelPromemoria($compito, $r->condominio_id === null ? null : (int) $r->condominio_id);
                $evento = $this->eventoNelGiorno($r, 'promemoria_evento_id', $r->condominio_id, $giorno, $nota, $utente,
                    $titolo, route('admin.inbox', array_filter(['condominio_id' => $r->condominio_id])), $diSerie, ['compito_id' => $compito->id]);
            } else {
                $inizio = self::inizioDelGiorno($giorno);
                $durata = $compito->end_time === null ? 3600 : max(0, (int) $compito->start_time->diffInSeconds($compito->end_time, false));
                $dati['prima'] = $compito->start_time->copy()->utc()->format('Y-m-d H:i');
                $compito->update(['start_time' => $inizio, 'end_time' => $inizio->copy()->addSeconds($durata)]);
                $evento = $compito;
            }
            $dati['evento_id'] = $evento->id;
            // Ciò che fa tornare prima il compito: un arrivo dopo adesso (un commento, un allegato, o la riapertura da parte del programma, per ogni tipo),
            // per i compiti con la scadenza la scadenza di adesso.
            $tipo = self::tipoDelCompito($compito);
            $tornaPrima = ['aggiornato_il' => now()->utc()->format('Y-m-d H:i:s'),
                'scadenza' => in_array($tipo, self::COMPITI_CON_LA_SCADENZA, true) ? $compito->start_time?->copy()->utc()->format('Y-m-d H:i:s') : null];
            $r->fill(['stato' => self::RICORDAMELO, 'ricordami_il' => $giorno, 'promemoria_evento_id' => $evento->id, 'nota' => $nota, 'aggiornata_da' => $utente->id]);
            $r->dati = array_merge(array_diff_key((array) ($r->dati ?? []), ['contatore' => true]), ['ricordamelo' => $dati], $tornaPrima);
            $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], self::RICORDAMELO, (string) $nota, $utente, $dati)['registro'];
            // R10: «Ricordamelo» sposta anche il giorno del memo.
            \App\Services\Assemblee\MemoriaDelCondominio::dopoLaRispostaDelCompito($compito, self::RICORDAMELO, ['giorno' => $giorno], $utente);
            \App\Services\Assemblee\Seguito\CoseDaFare::dopoLaRispostaDelCompito($compito, self::RICORDAMELO, ['giorno' => $giorno], $utente);
        })));
        InboxService::clearAdminCache();

        return $r;
    }

    /**
     * Coda 1027: il compito rimandato da «Ricordamelo» che è lui stesso l'evento dell'agenda (i tipi senza il promemoria a parte) e aspetta
     * il suo giorno. Ogni strada che cancella un evento dell'agenda lo chiede qui prima: se è un rinvio non si cancella, si toglie. Null per un evento
     * qualunque, per un promemoria a parte (si cancella come prima, il compito torna per la chiave esterna) e per un compito già chiuso.
     */
    public static function rispostaDelRinvio(Evento $evento, bool $conLucchetto = false): ?RispostaPromemoria
    {
        if ($evento->is_completed || ! (($evento->meta ?? [])['requires_action'] ?? false)) {
            return null;
        }
        $q = RispostaPromemoria::where('argomento', self::COMPITO)->where('stato', self::RICORDAMELO)
            ->where('evento_id', $evento->id)->where('promemoria_evento_id', $evento->id);

        return ($conLucchetto ? $q->lockForUpdate() : $q)->first();
    }

    /**
     * Il giorno (e l'ora, in UTC come li scrive `dati.ricordamelo.prima`) che il compito aveva prima del primo rinvio di fila: le righe `ricordamelo` del
     * registro della risposta, dall'ultima indietro finché c'è un «Ricordamelo» (un «Rinvio tolto», un «Fatto» o un «Riapri» interrompono la fila); vale
     * la più vecchia della fila, perché `dati.ricordamelo.prima` tiene solo l'ultimo rinvio.
     */
    public static function giornoDiPrimaDelRinvio(RispostaPromemoria $r): ?string
    {
        $prima = null;
        foreach (array_reverse((array) ($r->registro ?? [])) as $riga) {
            if (($riga['tipo'] ?? null) !== self::RICORDAMELO) {
                break;
            }
            $prima = $riga['dati']['prima'] ?? $prima;
        }

        return $prima ?? ($r->dati['ricordamelo']['prima'] ?? null);
    }

    /**
     * Il giorno in cui resterebbe il compito se si togliesse il rinvio (`d/m/Y`) e se è un giorno che l'amministratore ha scelto dopo il rinvio: per la finestra
     * di conferma dell'agenda. Null se l'evento non è un rinvio.
     *
     * @return array{giorno: string, cambiato: bool}|null
     */
    public static function giornoDelRinvioTolto(Evento $evento): ?array
    {
        $r = self::rispostaDelRinvio($evento);
        if ($r === null) {
            return null;
        }
        [$inizio, $cambiato] = self::doveTornaIlRinvio($evento, $r);

        return $inizio === null ? null : ['giorno' => $inizio->format('d/m/Y'), 'cambiato' => $cambiato];
    }

    /**
     * Dove va il compito quando si toglie il rinvio: il giorno di prima del primo rinvio, solo se il compito è ancora al giorno del rinvio
     * (`dati.ricordamelo.giorno`). Se il giorno è stato cambiato dopo (dal passo 6 di un'assemblea, dall'agenda), il giorno scelto resta e si toglie solo il
     * segno del rinvio. Senza nessun «prima» scritto (una risposta fatta a mano) il compito resta al suo giorno.
     *
     * @return array{0: Carbon|null, 1: bool} L'inizio, e se è un giorno cambiato a mano dopo il rinvio.
     */
    private static function doveTornaIlRinvio(Evento $evento, RispostaPromemoria $r): array
    {
        $delRinvio = $r->dati['ricordamelo']['giorno'] ?? null;
        $cambiato = $delRinvio !== null && self::giornoDellEvento($evento) !== (string) $delRinvio;
        $prima = self::giornoDiPrimaDelRinvio($r);
        if ($cambiato || $prima === null) {
            return [$evento->start_time?->copy(), $cambiato];
        }

        return [self::dataDelRinvio($prima), false];
    }

    /** La frase dopo «Elimina» su un compito rimandato, con il giorno in cui resta. */
    public static function fraseDelRinvioTolto(array $rinvio): string
    {
        return strtr($rinvio['cambiato'] ? self::MESSAGGIO_RINVIO_TOLTO_GIORNO_CAMBIATO : self::MESSAGGIO_RINVIO_TOLTO, [':giorno' => $rinvio['giorno']]);
    }

    private static function dataDelRinvio(string $prima): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $prima, 'UTC')->setTimezone((string) config('app.timezone'));
    }

    /**
     * «Elimina» dall'agenda su un compito rimandato (Coda 1027): toglie solo il rinvio. Il compito torna al giorno di prima del primo rinvio, con la stessa
     * durata, aperto; la risposta resta «Ricordamelo» senza il promemoria, e la riga dice «Il promemoria nell'agenda è stato tolto: il compito è tornato.»
     * ({@see perCheETornato()}). Il memo e la cosa da fare di una delibera tornano al giorno di prima anche loro. Un registro `rinvio_tolto` per la risposta e
     * una riga del registro delle modifiche per la persona. Se il giorno del compito è stato cambiato dopo il rinvio, il giorno scelto resta e si toglie solo
     * il segno del rinvio ({@see doveTornaIlRinvio()}). Rende il giorno in cui il compito resta (`d/m/Y`) e se l'aveva cambiato la persona, o null se l'evento
     * non è un rinvio (non scrive niente).
     *
     * @return array{giorno: string, cambiato: bool}|null
     */
    public function togliIlRinvio(Evento $evento, ?User $utente): ?array
    {
        $giorno = DB::transaction(function () use ($evento, $utente): ?array {
            $r = self::rispostaDelRinvio($evento, true);
            if ($r === null) {
                return null;
            }
            [$inizio, $cambiato] = self::doveTornaIlRinvio($evento, $r);
            $dal = self::giornoDellEvento($evento);
            $durata = $evento->end_time === null ? 3600 : max(0, (int) $evento->start_time->diffInSeconds($evento->end_time, false));
            $parole = $cambiato ? 'Rinvio tolto: il compito resta al ' . $inizio->format('d/m/Y') : 'Rinvio tolto: il compito torna al ' . $inizio->format('d/m/Y');
            RegistroModifiche::durante(GestiDelRegistro::agenda($evento, $parole), function () use ($evento, $r, $inizio, $durata, $dal, $utente) {
                $evento->update(['start_time' => $inizio, 'end_time' => $inizio->copy()->addSeconds($durata)]);
                $r->promemoria_evento_id = null;
                $r->aggiornata_da = $utente?->id;
                $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], 'rinvio_tolto', '', $utente,
                    ['giorno' => $inizio->format('Y-m-d'), 'dal' => $dal])['registro'];
                $r->save();
                // Il memo e la cosa da fare di una delibera hanno il loro giorno: tornano a quello di prima.
                \App\Services\Assemblee\MemoriaDelCondominio::dopoLaRispostaDelCompito($evento, self::RICORDAMELO, ['giorno' => $inizio->format('Y-m-d')], $utente);
                \App\Services\Assemblee\Seguito\CoseDaFare::dopoLaRispostaDelCompito($evento, self::RICORDAMELO, ['giorno' => $inizio->format('Y-m-d')], $utente);
            });

            return ['giorno' => $inizio->format('d/m/Y'), 'cambiato' => $cambiato];
        });
        InboxService::clearAdminCache();

        return $giorno;
    }

    /**
     * Il titolo e la descrizione di serie del promemoria a parte: «Ricordamelo: » con il titolo del compito; per il compito di una segnalazione
     * {@see TITOLO_DEL_PROMEMORIA_DELLA_SEGNALAZIONE}, con il nome del condominio, perché l'agenda la legge anche chi non apre le segnalazioni; per quello di
     * un errore avvisato {@see CompitoDellErrore::TITOLO_DEL_PROMEMORIA}, perché la legge anche chi non ha «Gestisci impostazioni generali».
     *
     * @return array{0: string, 1: string}
     */
    private static function titoloEDescrizioneDelPromemoria(Evento $compito, ?int $condominioId): array
    {
        if (self::tipoDelCompito($compito) === CompitoDellErrore::TIPO) {
            return [CompitoDellErrore::TITOLO_DEL_PROMEMORIA, CompitoDellErrore::DESCRIZIONE_DEL_PROMEMORIA];
        }
        if (self::tipoDelCompito($compito) === CompitoDellaSegnalazione::TIPO) {
            $nome = $condominioId === null ? '' : (string) Condominio::whereKey($condominioId)->value('nome');
            // Senza il nome (un compito senza condominio) il titolo si ferma prima del separatore.
            $titolo = strtr(self::TITOLO_DEL_PROMEMORIA_DELLA_SEGNALAZIONE, [':condominio' => $nome]);
            $titolo = $nome !== '' ? $titolo : (string) preg_replace('/[\s·]+$/u', '', $titolo);

            return [Str::limit($titolo, 250, '…'), self::DESCRIZIONE_DEL_PROMEMORIA_DELLA_SEGNALAZIONE];
        }

        return [Str::limit('Ricordamelo: ' . $compito->title, 250, '…'), 'Il compito «' . $compito->title . '» tiene il suo giorno: lo trovi in «Da fare».'];
    }

    /**
     * Per la riga di ogni compito delle due Inbox: la risposta (perché il compito è tornato prima del giorno, il registro, il più recente prima) e se
     * «Ricordamelo» scrive un promemoria a parte. Due letture per la pagina, non una per compito.
     *
     * @param iterable<Evento> $compiti
     * @return array<int, array{risposta: array{tornato: ?string, registro: list<array<string, mixed>>}|null, promemoria_a_parte: bool}>
     */
    public static function perLeRighe(iterable $compiti): array
    {
        $compiti = collect($compiti);
        $risposte = $compiti->isEmpty() ? collect() : RispostaPromemoria::where('argomento', self::COMPITO)
            ->whereIn('evento_id', $compiti->pluck('id')->all())->get()->keyBy('evento_id');
        $promemoria = $risposte->pluck('promemoria_evento_id')->filter()->values();
        $ci = $promemoria->isEmpty() ? [] : array_flip(Evento::whereIn('id', $promemoria->all())->pluck('id')->all());
        // Le segnalazioni dei bonifici: finché sono in verifica, «Fatto» è spento. Con più rate (la cifra unica) basta una ancora in verifica, fra
        // quelle che sono ancora della segnalazione ({@see SegnalazioneDelBonifico::dellaSegnalazione()}): una rata passata a un'altra segnalazione non
        // tiene spento «Fatto» di questa.
        $segnalazioni = $compiti->filter(fn ($c) => self::eUnBonificoSegnalato($c))->flatMap(fn ($c) => SegnalazioneDelBonifico::idDelleRate($c))->unique()->values();
        $rateDelleSegnalazioni = $segnalazioni->isEmpty() ? collect() : Evento::whereIn('id', $segnalazioni->all())->get(['id', 'meta'])->keyBy('id');
        $righe = [];
        foreach ($compiti as $compito) {
            $r = $risposte->get($compito->id);
            $inVerifica = collect(self::eUnBonificoSegnalato($compito) ? SegnalazioneDelBonifico::idDelleRate($compito) : [])
                ->map(fn (int $id) => $rateDelleSegnalazioni->get($id))->filter()
                ->contains(fn (Evento $rata) => SegnalazioneDelBonifico::dellaSegnalazione($rata, (int) $compito->id) && ($rata->meta['status'] ?? null) === 'reported');
            $righe[$compito->id] = [
                'risposta' => $r === null ? null : [
                    'tornato' => self::perCheETornato($r, $compito, $r->promemoria_evento_id !== null && isset($ci[$r->promemoria_evento_id])),
                    'registro' => RegistroDelGesto::perLaPagina($r->registro ?? []),
                ],
                'promemoria_a_parte' => self::promemoriaAParte($compito),
                // La scadenza, nel giorno dell'amministratore, per la riga della finestra di «Ricordamelo» quando il giorno scelto viene dopo.
                'scadenza' => in_array(self::tipoDelCompito($compito), self::COMPITI_CON_LA_SCADENZA, true)
                    ? $compito->start_time?->format('Y-m-d') : null,
                'fatto_spento' => self::eUnBonificoSegnalato($compito) && $inVerifica
                    && app(SegnalazioneDelBonifico::class)->fattoSpento($compito) ? self::FRASE_PRIMA_L_INCASSO
                    // La richiesta di eliminare un account dal portale (1.13.0-beta.5): niente «Fatto», il controller lo rifiuta.
                    : (self::tipoDelCompito($compito) === \App\Services\Gestionale\Inbox\CompitoDellaRichiestaDelPortale::TIPO_ELIMINAZIONE
                        ? \App\Services\Gestionale\Inbox\CompitoDellaRichiestaDelPortale::FATTO_SPENTO : null),
            ];
        }

        return $righe;
    }

    /** La frase della riga quando il compito è tornato prima del giorno del «Ricordamelo»; null altrimenti. La stessa regola di {@see Evento::scopeCompitiAperti()}. */
    private static function perCheETornato(RispostaPromemoria $r, Evento $compito, bool $promemoriaCe): ?string
    {
        if ($r->stato !== self::RICORDAMELO) {
            return null;
        }
        if (! $promemoriaCe) {
            return self::FRASE_PROMEMORIA_TOLTO;
        }
        $cosa = self::COMPITI_CHE_TORNANO_PRIMA[self::tipoDelCompito($compito)] ?? null;
        $il = $r->dati['aggiornato_il'] ?? null;
        $arrivo = $compito->meta['ultimo_arrivo'] ?? null;
        $riaperto = $compito->meta['riaperto_il'] ?? null;
        if ($il !== null && $riaperto !== null && (string) $riaperto > $il && (string) $riaperto === (string) $arrivo) {
            return self::FRASE_RIAPERTO;
        }
        if ($cosa !== null && $il !== null && $arrivo !== null && (string) $arrivo > $il) {
            return 'È arrivato ' . $cosa . ' dopo il tuo «Ricordamelo»: il compito è tornato.';
        }
        $scadenza = $r->dati['scadenza'] ?? null;
        $inizio = $compito->start_time?->copy()->utc();
        if ($scadenza !== null && $inizio !== null && $inizio->format('Y-m-d H:i:s') !== $scadenza
            && $inizio->lt(self::inizioDiDomani())) {
            return self::FRASE_SCADENZA_CAMBIATA;
        }

        return null;
    }

    /**
     * Le risposte di un condominio per gli argomenti dati, per chiave, con gli eventi dell'agenda legati (`promemoria`, `agenda`) già letti.
     *
     * @param list<string> $argomenti
     * @return Collection<string, RispostaPromemoria>
     */
    public function delCondominio(int $condominioId, array $argomenti = [self::SEI_MESI, self::RENDICONTO]): Collection
    {
        return RispostaPromemoria::with(['promemoria:id,start_time', 'agenda:id,start_time'])
            ->where('condominio_id', $condominioId)->whereIn('argomento', $argomenti)->get()->keyBy('chiave');
    }

    /** Il giorno di un evento nel calendario dell'amministratore; null se l'evento non c'è più. */
    public static function giornoDellEvento(?Evento $evento): ?string
    {
        // L'agenda tiene l'ora così come si legge: il giorno è quello scritto, senza cambiare fuso.
        return $evento?->start_time?->format('Y-m-d');
    }

    /**
     * «Registra che hai agito» per una persona nella riga di un esercizio: il giorno dichiarato, la nota, e nei dati la cifra e le rate di oggi con il giorno
     * della registrazione (`registrato_il`), per sapere dopo se la persona torna.
     *
     * @param array{cifra: int, chiavi: list<string>} $riga
     * @param array<string, mixed> $altro
     */
    public function agito(Condominio $condominio, int $esercizioId, int $personaId, string $giorno, string $nota, ?User $utente, array $riga, array $altro = []): RispostaPromemoria
    {
        return DB::transaction(function () use ($condominio, $esercizioId, $personaId, $giorno, $nota, $utente, $riga, $altro) {
            $r = $this->agitoDentro($condominio, $esercizioId, $personaId, $giorno, $nota, $utente, $riga, $altro);
            self::nelRegistro($r, $utente, 'Compito chiuso: azione registrata il ' . \Carbon\CarbonImmutable::parse($giorno)->format('d/m/Y'), $nota);

            return $r;
        });
    }

    /**
     * «Fatto» sulla riga di un esercizio: una riga `fatto` per la riga, con le persone, e «hai agito» per ognuna (`da = fatto`), in una transazione. Per il
     * rendiconto la riga sola, senza persone.
     *
     * @param array<int, array{cifra: int, chiavi: list<string>}> $persone
     */
    public function fatto(Condominio $condominio, string $argomento, int $esercizioId, array $persone, string $giorno, string $nota, ?User $utente): RispostaPromemoria
    {
        return DB::transaction(function () use ($condominio, $argomento, $esercizioId, $persone, $giorno, $nota, $utente) {
            $riga = $this->scrivi(self::chiave($argomento, (int) $condominio->id, $esercizioId, null),
                ['condominio_id' => $condominio->id, 'argomento' => $argomento, 'esercizio_id' => $esercizioId],
                function (RispostaPromemoria $r) use ($persone, $giorno, $nota, $utente) {
                    $dati = ['giorno' => $giorno, 'persone' => array_map('intval', array_keys($persone))];
                    $tolto = $this->togliPromemoria($r);
                    $r->fill(['stato' => self::FATTO, 'giorno' => $giorno, 'nota' => $nota, 'dati' => $dati, 'aggiornata_da' => $utente?->id]);
                    $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], self::FATTO, $nota, $utente,
                        $dati + ($tolto === null ? [] : ['promemoria_tolto' => $tolto]))['registro'];
                });
            foreach ($persone as $id => $datiPersona) {
                $this->agitoDentro($condominio, $esercizioId, (int) $id, $giorno, $nota, $utente, $datiPersona, ['da' => self::FATTO]);
            }
            $quante = count($persone);
            self::nelRegistro($riga, $utente, 'Compito chiuso: fatto' . ($quante === 0 ? '' : ' per ' . ($quante === 1 ? '1 persona' : $quante . ' persone')), $nota,
                array_keys($persone));

            return $riga;
        });
    }

    /**
     * «Non serve» sulla riga di un esercizio, con il motivo; nei dati le persone aperte di quel giorno: se ne compare una nuova, il compito torna.
     *
     * @param array<string, mixed> $dati
     */
    public function nonServe(Condominio $condominio, string $argomento, int $esercizioId, string $motivo, ?User $utente, array $dati): RispostaPromemoria
    {
        return DB::transaction(fn () => self::nelRegistro($this->scrivi(self::chiave($argomento, (int) $condominio->id, $esercizioId, null),
            ['condominio_id' => $condominio->id, 'argomento' => $argomento, 'esercizio_id' => $esercizioId],
            function (RispostaPromemoria $r) use ($motivo, $utente, $dati) {
                $tolto = $this->togliPromemoria($r);
                $r->fill(['stato' => self::NON_SERVE, 'nota' => $motivo, 'dati' => $dati, 'aggiornata_da' => $utente?->id]);
                $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], self::NON_SERVE, $motivo, $utente,
                    $dati + ($tolto === null ? [] : ['promemoria_tolto' => $tolto]))['registro'];
            }), $utente, 'Compito chiuso: non serve', $motivo));
    }

    /**
     * «Ricordamelo il…» sulla riga di un esercizio: il giorno va nell'agenda del condominio, come un promemoria che riporta alla riga. Un secondo «Ricordamelo»
     * sposta lo stesso evento; se non c'è più, ne scrive uno nuovo.
     */
    public function ricordamelo(Condominio $condominio, string $argomento, int $esercizioId, string $giorno, ?string $nota, User $utente, string $titolo, string $ritorno): RispostaPromemoria
    {
        return DB::transaction(fn () => self::nelRegistro($this->scrivi(self::chiave($argomento, (int) $condominio->id, $esercizioId, null),
            ['condominio_id' => $condominio->id, 'argomento' => $argomento, 'esercizio_id' => $esercizioId],
            function (RispostaPromemoria $r) use ($condominio, $giorno, $nota, $utente, $titolo, $ritorno) {
                $evento = $this->eventoNelGiorno($r, 'promemoria_evento_id', (int) $condominio->id, $giorno, $nota, $utente, $titolo, $ritorno);
                $dati = ['giorno' => $giorno, 'evento_id' => $evento->id];
                $r->fill(['stato' => self::RICORDAMELO, 'ricordami_il' => $giorno, 'promemoria_evento_id' => $evento->id, 'nota' => $nota, 'aggiornata_da' => $utente->id]);
                $r->dati = array_merge((array) ($r->dati ?? []), ['ricordamelo' => $dati]);
                $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], self::RICORDAMELO, (string) $nota, $utente, $dati)['registro'];
            }), $utente, 'Compito rimandato al ' . \Carbon\CarbonImmutable::parse($giorno)->format('d/m/Y'), $nota));
    }

    /** «Mettilo in agenda» per il rendiconto: un evento nell'agenda del condominio, uno solo; non chiude il compito e non cambia lo stato. */
    public function inAgenda(Condominio $condominio, int $esercizioId, string $giorno, ?string $nota, User $utente, string $titolo, string $ritorno): RispostaPromemoria
    {
        return DB::transaction(fn () => self::nelRegistro($this->scrivi(self::chiave(self::RENDICONTO, (int) $condominio->id, $esercizioId, null),
            ['condominio_id' => $condominio->id, 'argomento' => self::RENDICONTO, 'esercizio_id' => $esercizioId],
            function (RispostaPromemoria $r) use ($condominio, $giorno, $nota, $utente, $titolo, $ritorno) {
                $evento = $this->eventoNelGiorno($r, 'agenda_evento_id', (int) $condominio->id, $giorno, $nota, $utente, $titolo, $ritorno);
                $r->fill(['agenda_evento_id' => $evento->id, 'aggiornata_da' => $utente->id]);
                $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], 'in_agenda', (string) $nota, $utente,
                    ['giorno' => $giorno, 'evento_id' => $evento->id])['registro'];
            }), $utente, 'Messo in agenda per il ' . \Carbon\CarbonImmutable::parse($giorno)->format('d/m/Y'), $nota));
    }

    /**
     * Il fascicolo per il legale di una persona, preparato oggi: sulla riga della persona (argomento `persona`, senza esercizio) il giorno, l'ultimo
     * fascicolo nei dati, e una riga `fascicolo` nel registro con ciò che il legale ha ricevuto (i file e lo stato delle impronte, le mancanze, le cifre, ciò
     * che è stato tolto). `$documenti` lega alla riga l'indice e il prospetto di quel giorno e rende i loro id, che la riga del registro tiene. Lo stato non
     * cambia: il fascicolo non chiude niente. Dentro la transazione di chi chiama, o in una sua.
     *
     * @param array<string, mixed> $dati
     * @param \Closure(RispostaPromemoria): list<int> $documenti
     */
    public function fascicolo(Condominio $condominio, int $personaId, string $giorno, ?User $utente, array $dati, \Closure $documenti): RispostaPromemoria
    {
        return DB::transaction(fn () => $this->scrivi(self::chiave(self::PERSONA, (int) $condominio->id, null, $personaId),
            ['condominio_id' => $condominio->id, 'argomento' => self::PERSONA, 'anagrafica_id' => $personaId],
            function (RispostaPromemoria $r) use ($giorno, $utente, $dati, $documenti) {
                $ids = $documenti($r);
                $r->fill(['giorno' => $giorno, 'aggiornata_da' => $utente?->id]);
                $r->dati = array_merge((array) ($r->dati ?? []), ['fascicolo' => ['giorno' => $giorno, 'utente' => (string) ($utente?->name ?? ''), 'cifra' => $dati['cifra'] ?? null,
                    'tolti' => $dati['tolti'] ?? null, 'documenti' => $ids]]);
                $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], 'fascicolo', '', $utente, $dati + ['documenti' => $ids])['registro'];
            }));
    }

    /**
     * «Riapri»: toglie lo stato e lascia la riga nel registro. Sulla riga di un esercizio chiusa da «Fatto» riapre anche le persone di quel «Fatto» (le loro
     * righe «hai agito» con `da = fatto` dello stesso giorno): chi ha registrato a parte resta chiuso. Un promemoria ancora nell'agenda si toglie. Dove non c'è
     * una risposta non scrive niente, e rende null.
     *
     * @return array{risposta: RispostaPromemoria, persone: int}|null
     */
    public function riapri(Condominio $condominio, string $argomento, int $esercizioId, ?int $personaId, ?User $utente): ?array
    {
        $chiave = self::chiave($argomento, (int) $condominio->id, $esercizioId, $personaId);
        if (! RispostaPromemoria::where('chiave', $chiave)->exists()) {
            return null;
        }

        return DB::transaction(function () use ($condominio, $argomento, $esercizioId, $personaId, $utente, $chiave) {
            $prima = null;
            $r = $this->scrivi($chiave, ['condominio_id' => $condominio->id, 'argomento' => $argomento, 'esercizio_id' => $esercizioId, 'anagrafica_id' => $personaId],
                function (RispostaPromemoria $r) use ($utente, &$prima) {
                    $prima = $r->stato;
                    $tolto = $this->togliPromemoria($r);
                    $r->fill(['stato' => null, 'aggiornata_da' => $utente?->id]);
                    $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], 'riapri', '', $utente,
                        ['prima' => $prima] + ($tolto === null ? [] : ['promemoria_tolto' => $tolto]))['registro'];
                });
            $riaperte = [];
            if ($prima === self::FATTO && $personaId === null && $argomento === self::SEI_MESI) {
                $giorno = (string) ($r->dati['giorno'] ?? '');
                foreach ((array) ($r->dati['persone'] ?? []) as $id) {
                    $p = RispostaPromemoria::where('chiave', self::chiave(self::SEI_MESI, (int) $condominio->id, $esercizioId, (int) $id))->lockForUpdate()->first();
                    if ($p === null || $p->stato !== self::AGITO || ($p->dati['da'] ?? null) !== self::FATTO || $p->giorno?->format('Y-m-d') !== $giorno) {
                        continue;
                    }
                    $p->fill(['stato' => null, 'aggiornata_da' => $utente?->id]);
                    $p->registro = RegistroDelGesto::registra(['registro' => $p->registro ?? []], 'riapri', '', $utente, ['prima' => self::AGITO, 'da' => self::FATTO])['registro'];
                    $p->save();
                    $riaperte[] = (int) $id;
                }
            }
            $quante = count($riaperte);
            self::nelRegistro($r, $utente, 'Compito riaperto' . ($quante === 0 ? '' : ': ' . ($quante === 1 ? '1 persona torna' : $quante . ' persone tornano')
                . ' nel riquadro'), null, $riaperte);

            return ['risposta' => $r, 'persone' => $quante];
        });
    }

    /**
     * Il promemoria di «Ricordamelo» si toglie dall'agenda quando la risposta chiude o riapre la riga: il giorno non serve più, e nell'agenda resterebbe il
     * promemoria di un compito chiuso. Rende il giorno del promemoria tolto (per il registro), o null se non c'era.
     */
    private function togliPromemoria(RispostaPromemoria $r): ?string
    {
        if ($r->promemoria_evento_id === null) {
            return null;
        }
        $evento = Evento::find($r->promemoria_evento_id);
        $giorno = self::giornoDellEvento($evento);
        $r->promemoria_evento_id = null;
        // Il compito spostato è il suo promemoria: resta nell'agenda al giorno scelto, e non c'è niente da togliere.
        if ($evento !== null && (int) $evento->id === (int) $r->evento_id) {
            return null;
        }
        $evento?->delete();

        return $giorno;
    }

    /**
     * Il programma chiude un compito da solo, con la frase nella risposta («Chiuso: il punto è nell'ordine del giorno del 15/12/2026», «Chiuso dalla delibera
     * del 15/12/2026, punto 3»): come «Fatto», senza una persona, e quindi senza una riga del registro delle modifiche (547 (2) del registro delle decisioni). Un compito già
     * chiuso resta com'è.
     */
    public function chiudiDalProgramma(Evento $compito, string $frase): ?RispostaPromemoria
    {
        if ($compito->is_completed) {
            return null;
        }
        $r = DB::transaction(fn () => $this->chiudiIlCompito($compito, self::FATTO, $frase, null, ['dal_programma' => true]));
        InboxService::clearAdminCache();

        return $r;
    }

    /**
     * Il programma riapre un compito, perché la ragione della chiusura non c'è più (Coda 947: lo storno annullato, la fattura di nuovo da pagare, un
     * pagamento modificato o stornato; dopo lo storno di un pagamento anche il «Fatto» dell'amministratore, registro, n. 1047 (1)). Toglie lo stato e
     * scrive la frase nel registro, come «Riapri»; il modello segna l'arrivo ({@see Evento::booted()}). Un compito aperto resta com'è e rende null.
     */
    public function riapriDalProgramma(Evento $compito, string $frase): ?RispostaPromemoria
    {
        if (! $compito->is_completed) {
            return null;
        }
        $r = DB::transaction(function () use ($compito, $frase) {
            $r = $this->scriviDelCompito($compito, function (RispostaPromemoria $r) use ($frase) {
                $prima = $r->stato;
                $r->fill(['stato' => null, 'aggiornata_da' => null]);
                $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], 'riapri', $frase, null,
                    ['dal_programma' => true, 'prima' => $prima])['registro'];
            });
            $compito->update(['is_completed' => false, 'completed_at' => null]);

            return $r;
        });
        InboxService::clearAdminCache();

        return $r;
    }

    /** Chiude il compito con la risposta, dentro una transazione già aperta. */
    private function chiudiIlCompito(Evento $compito, string $stato, ?string $nota, ?User $utente, array $dati): RispostaPromemoria
    {
        $r = $this->scriviDelCompito($compito, function (RispostaPromemoria $r) use ($stato, $nota, $utente, $dati) {
            $tolto = $this->togliPromemoria($r);
            $r->fill(['stato' => $stato, 'nota' => $nota, 'aggiornata_da' => $utente?->id]);
            $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], $stato, (string) $nota, $utente,
                $dati + ($tolto === null ? [] : ['promemoria_tolto' => $tolto]))['registro'];
        });
        $compito->update(['is_completed' => true, 'completed_at' => now()]);

        return $r;
    }

    /**
     * Il rifiuto del bonifico segnalato, come lo scriveva «Rifiuta»: sugli eventi del condòmino collegati al compito. Con più rate (la cifra unica,
     * 1.13.0-beta.6) il rifiuto vale per tutte le rate della segnalazione (`related_event_ids`), con lo stesso motivo, e l'avviso parte una volta: Mario
     * Rossi ha segnalato la rata 1 e la R3, lo studio risponde «Non serve: il bonifico non c'è sull'estratto conto», e tutte e due tornano «Da rivedere».
     * Una rata che nel frattempo è stata pagata non si tocca, e nemmeno una che è passata a un'altra segnalazione ({@see SegnalazioneDelBonifico::rateSegnalate()}):
     * il suo bonifico nuovo nessuno l'ha ancora guardato. Rende gli id delle rate rifiutate, vuoto se il compito non ne ha.
     *
     * @return list<int>
     */
    private function rifiutaLaSegnalazione(Evento $compito, string $motivo): array
    {
        $rate = SegnalazioneDelBonifico::rateSegnalate($compito);
        // Più rate le ha la segnalazione, anche se una è passata a un'altra: la rata che resta, se è pagata, non si tocca.
        $piu = count(SegnalazioneDelBonifico::idDelleRate($compito)) > 1;
        $rifiutate = collect();
        foreach ($rate as $evento) {
            $meta = $evento->meta ?? [];
            if ($piu && ($meta['status'] ?? null) === 'paid') {
                continue;
            }
            $meta['status'] = 'rejected';
            $meta['rejection_reason'] = $motivo;
            $meta['rejected_at'] = now()->toIso8601String();
            $evento->update(['meta' => $meta]);
            $rifiutate->push($evento);
        }
        // «Bonifico rivisto» (1.13.0-beta.5): il rifiuto, con il motivo, alle persone della rata; una volta per la segnalazione.
        if ($rifiutate->isNotEmpty() && self::eUnBonificoSegnalato($compito)) {
            \App\Support\Portale\AvvisoDelBonifico::mandaPerLeRate($rifiutate, \App\Notifications\Portale\BonificoRivistoNotification::RIFIUTATO, $motivo);
        }

        return $rifiutate->map(fn (Evento $e) => (int) $e->id)->values()->all();
    }

    /** La riga della risposta di un compito: il condominio, il titolo e il tipo copiati al primo gesto. */
    private function scriviDelCompito(Evento $compito, \Closure $gesto): RispostaPromemoria
    {
        // Una risposta con questa chiave e senza l'evento è di un compito che non c'è più (la potatura, «Emettere rata» all'emissione): un compito nuovo che
        // riprende il suo id (su MySQL 5.7 il contatore riparte da MAX(id) + 1 dopo un riavvio) non la eredita. Le si cambia la chiave, e resta con il suo titolo.
        $vecchia = RispostaPromemoria::where('chiave', self::chiaveDelCompito((int) $compito->id))->whereNull('evento_id')->lockForUpdate()->first();
        if ($vecchia !== null) {
            $vecchia->update(['chiave' => self::chiaveDelCompito((int) $compito->id) . '|' . $vecchia->id]);
        }

        return $this->scrivi(self::chiaveDelCompito((int) $compito->id), [
            'condominio_id' => $compito->condomini()->value('condomini.id'),
            'argomento' => self::COMPITO,
            'evento_id' => $compito->id,
            'titolo' => Str::limit((string) $compito->title, 250, '…'),
            'tipo_compito' => Str::limit(self::tipoDelCompito($compito), 60, ''),
        ], $gesto);
    }

    /** Una nota vuota non è una nota. */
    private static function notaPulita(?string $nota): ?string
    {
        $nota = trim((string) $nota);

        return $nota === '' ? null : $nota;
    }

    /** «Hai agito» dentro una transazione già aperta. */
    private function agitoDentro(Condominio $condominio, int $esercizioId, int $personaId, string $giorno, string $nota, ?User $utente, array $riga, array $altro): RispostaPromemoria
    {
        return $this->scrivi(self::chiave(self::SEI_MESI, (int) $condominio->id, $esercizioId, $personaId),
            ['condominio_id' => $condominio->id, 'argomento' => self::SEI_MESI, 'esercizio_id' => $esercizioId, 'anagrafica_id' => $personaId],
            function (RispostaPromemoria $r) use ($giorno, $nota, $utente, $riga, $altro) {
                $dati = ['cifra' => (int) $riga['cifra'], 'chiavi' => array_values($riga['chiavi']), 'registrato_il' => DateHelper::oggiUtente()] + $altro;
                $r->fill(['stato' => self::AGITO, 'giorno' => $giorno, 'nota' => $nota, 'dati' => $dati, 'aggiornata_da' => $utente?->id]);
                $r->registro = RegistroDelGesto::registra(['registro' => $r->registro ?? []], self::AGITO, $nota, $utente, ['giorno' => $giorno] + $dati)['registro'];
            });
    }

    /**
     * Il registro delle modifiche (Coda 679, i gesti delle persone sull'agenda e sui compiti): la risposta di una persona a un compito del riquadro è una
     * riga sua, con il nome del compito, nella transazione della risposta. Il programma che risponde da solo no. Rende la risposta.
     *
     * @param list<int>|array<int, int> $persone
     */
    private static function nelRegistro(RispostaPromemoria $r, ?User $utente, string $riepilogo, ?string $perche, array $persone = []): RispostaPromemoria
    {
        if ($utente !== null) {
            RegistroModifiche::gesto(GestiDelRegistro::compitoDelRiquadro($r, $riepilogo, self::notaPulita($perche), $persone));
        }

        return $r;
    }

    /** La riga con la sua chiave, scritta sotto il lucchetto: prima la riga vuota se non c'è, poi la lettura, poi il gesto. */
    private function scrivi(string $chiave, array $base, \Closure $gesto): RispostaPromemoria
    {
        DB::table('risposte_promemoria')->insertOrIgnore([$base + ['chiave' => $chiave, 'created_at' => now(), 'updated_at' => now()]]);
        $r = RispostaPromemoria::where('chiave', $chiave)->lockForUpdate()->firstOrFail();
        $gesto($r);
        $r->save();

        return $r;
    }

    /**
     * L'evento della risposta in quella colonna, spostato al giorno; se non c'è più, uno nuovo. La descrizione è la nota, o la frase di serie.
     *
     * @param array<string, mixed> $contesto
     */
    private function eventoNelGiorno(RispostaPromemoria $r, string $colonna, ?int $condominioId, string $giorno, ?string $nota, User $utente, string $titolo, string $ritorno,
        string $descrizioneDiSerie = 'Dal riquadro «Sei mesi per agire» della dashboard del condominio.', array $contesto = []): Evento
    {
        $inizio = self::inizioDelGiorno($giorno);
        $evento = $r->{$colonna} === null ? null : Evento::find($r->{$colonna});
        $descrizione = trim((string) $nota) !== '' ? trim((string) $nota) : $descrizioneDiSerie;
        if ($evento !== null) {
            $evento->update(['start_time' => $inizio, 'end_time' => $inizio->copy()->addHour(), 'title' => $titolo, 'description' => $descrizione]);

            return $evento;
        }

        return InboxService::creaPromemoria($titolo, $descrizione, $inizio, (int) $utente->id, $condominioId, $ritorno, ['risposta_id' => $r->id] + $contesto);
    }

    /**
     * Le 09:00 del giorno, scritte come le scrive il resto dell'agenda (`InboxService` per i compiti delle rate, gli eventi scritti a mano): l'ora così come si
     * legge, senza la conversione da Roma, che d'inverno la sposterebbe di un'ora e d'estate di due.
     */
    private static function inizioDelGiorno(string $giorno): Carbon
    {
        return Carbon::parse($giorno . ' ' . self::ORA_DEL_PROMEMORIA, (string) config('app.timezone'));
    }

    /**
     * La mezzanotte di domani nel giorno dell'amministratore, nella forma in cui l'agenda scrive le ore (così come si leggono): da lì in poi un giorno non è
     * ancora arrivato. La regola dei compiti in attesa la usa per il giorno del promemoria e per la scadenza.
     */
    public static function inizioDiDomani(): Carbon
    {
        return Carbon::parse(Carbon::now(self::fuso())->addDay()->toDateString() . ' 00:00:00', (string) config('app.timezone'));
    }

    private static function fuso(): string
    {
        return (string) config('app.user_timezone', 'Europe/Rome');
    }
}

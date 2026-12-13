<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import\Livelli;

use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\ImportBatchItem;
use App\Services\CondominioService;
use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Services\Gestionale\Esercizi\CreazioneDellEsercizio;
use App\Services\Import\AnnoImportato;
use App\Services\Gestionale\CreazioneDellaGestione;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Services\Import\Canonical\CanonicalEsercizio;
use App\Services\Import\EsitoCommit;
use App\Services\Import\ImportContext;
use App\Services\Import\LivelloImport;
use App\Services\Import\PrerequisitoMancante;
use App\Services\Import\Rilievo;

/**
 * Livello 2 — l'esercizio di gestione.
 *
 * Dipende dal condominio, ed è il primo posto in cui il **gate di integrità** (§10.6) ha
 * qualcosa da fare. La verifica non guarda il file: guarda se il condominio **esiste davvero in
 * archivio**. È la versione in miniatura del difetto che il concorrente mostra nel proprio
 * video — fatture importate mentre il piano dei conti non aveva i conti che quelle fatture
 * richiedono — e la ragione per cui questo metodo interroga il database e non il contesto di
 * lettura.
 */
final class LivelloEsercizi implements LivelloImport
{
    public const CHIAVE = 'esercizi';

    /**
     * La chiave con cui questo livello dichiara **quale gestione** ha usato.
     *
     * Non è un livello dell'importazione — è un'informazione che serve a quello dei saldi, che
     * altrimenti sceglie da sé la gestione più vecchia agganciata all'esercizio.
     */
    public const GESTIONE = 'esercizi:gestione';

    /**
     * L'esercizio che riceve i saldi quando l'anno importato non è in corso (1.13.0-beta.2, tappa 4a; decisioni 1081, 1104): l'esercizio in corso del
     * condominio. Non c'è se l'anno importato è l'esercizio in corso, o se il condominio non ne ha uno.
     */
    public const SALDI_IN = 'esercizi:saldi_in';

    /** La gestione ordinaria dell'esercizio in corso, su cui poggiano i saldi di {@see self::SALDI_IN}. */
    public const GESTIONE_SALDI = 'esercizi:gestione_saldi';

    public function chiave(): string
    {
        return self::CHIAVE;
    }

    public function etichetta(): string
    {
        return 'Esercizi';
    }

    public function dipendeDa(): array
    {
        return [LivelloCondominio::CHIAVE];
    }

    public function verificaPrerequisiti(ImportContext $ctx): array
    {
        $mancanti = [];

        $condominio = $ctx->risolto(LivelloCondominio::CHIAVE);

        // Non basta che il livello precedente dica di essere andato bene: si controlla che la
        // riga esista **adesso**, a database. È la differenza fra «il file lo dichiara» e «il
        // sistema ce l'ha», ed è tutto il senso del gate.
        if (! $condominio instanceof Condominio || ! Condominio::whereKey($condominio->getKey())->exists()) {
            $mancanti[] = new PrerequisitoMancante(
                'esercizi.condominio_mancante',
                'L\'esercizio non può entrare: il condominio a cui appartiene non è ancora in archivio.',
                'Importa prima il livello «Condominio». Se l\'hai saltato, ricomincia da lì: '
                .'un esercizio senza condominio non è collegabile a niente.',
            );
        }

        if (! $ctx->canonico(self::CHIAVE) instanceof CanonicalEsercizio) {
            $mancanti[] = new PrerequisitoMancante(
                'esercizi.dati_assenti',
                'Nessuno dei file caricati dichiara il periodo dell\'esercizio.',
                'Serve una stampa con la testata completa, che riporti la riga «Periodo: … - …». '
                .'In alternativa crea l\'esercizio a mano: le date non si possono dedurre dall\'anno.',
                // Un file che non c'è non è un'incoerenza: è una scelta di chi importa.
                bloccante: false,
            );
        }

        return $mancanti;
    }

    public function commit(ImportContext $ctx): EsitoCommit
    {
        /** @var CanonicalEsercizio $dati */
        $dati = $ctx->canonico(self::CHIAVE);
        /** @var Condominio $condominio */
        $condominio = $ctx->risolto(LivelloCondominio::CHIAVE);

        if ($dati->eStraordinario()) {
            return $this->commitStraordinario($ctx, $dati, $condominio);
        }

        $esistente = Esercizio::where('condominio_id', $condominio->id)
            ->whereDate('data_inizio', $dati->dataInizio->toDateString())
            ->whereDate('data_fine', $dati->dataFine->toDateString())
            ->first();

        if ($esistente !== null) {
            return $this->risolviDuplicato($ctx, $dati, $esistente);
        }

        // `esercizi` ha un indice unico su `(condominio_id, nome)` — verificato sia su MySQL
        // sia sullo schema dei test. Un esercizio con la stessa etichetta ma **date diverse**
        // non è un duplicato: è un conflitto, e non è risolvibile da noi.
        //
        // «Salta» sarebbe la scelta peggiore possibile: userebbe un esercizio che copre un
        // periodo diverso da quello del file, e i saldi finirebbero nell'anno sbagliato senza
        // che niente lo segnali. Quindi si blocca e si chiede all'amministratore di decidere
        // sul **file**, dove l'informazione giusta ce l'ha lui.
        $omonimo = Esercizio::where('condominio_id', $condominio->id)
            ->where('nome', $dati->etichetta)
            ->first();

        if ($omonimo !== null) {
            return EsitoCommit::bloccato(Rilievo::errore(
                'esercizi.nome_gia_usato',
                sprintf(
                    'Esiste già un esercizio «%s» su questo condominio, ma copre un periodo diverso: '
                    .'dal %s al %s, mentre il file dice dal %s al %s.',
                    $dati->etichetta,
                    $omonimo->data_inizio->format('d/m/Y'),
                    $omonimo->data_fine->format('d/m/Y'),
                    $dati->dataInizio->format('d/m/Y'),
                    $dati->dataFine->format('d/m/Y'),
                ),
                'Due esercizi dello stesso condominio non possono avere lo stesso nome. Controlla '
                .'quale dei due periodi è quello giusto: se è quello del file, correggi l\'esercizio '
                .'già in archivio; se è quello in archivio, l\'importazione di questo non serve.',
            ));
        }

        // Che cosa diventa l'anno del file (1123): terminato, o bloccato, se viene prima dell'esercizio in corso; rifiutato se viene dopo, perché un
        // esercizio dopo quello in corso nasce solo dall'apertura (1125). Un anno che si accavalla a un esercizio approvato o bloccato si rifiuta (1121).
        $anno = AnnoImportato::per($condominio, $dati);
        if ($anno->rifiuto !== null) {
            return EsitoCommit::bloccato(Rilievo::errore('esercizi.da_aprire', (string) $anno->fraseDelRifiuto(), $anno->rimedioDelRifiuto()));
        }
        if (($inCorsoToccato = $anno->sovrappostoAllInCorso()) !== null) {
            return EsitoCommit::bloccato(Rilievo::errore('esercizi.sovrapposto_in_corso', $anno->fraseDellaSovrapposizioneInCorso($inCorsoToccato),
$anno->rimedioDellaSovrapposizioneInCorso($inCorsoToccato)));
        }
        if (($chiuso = $anno->sovrappostoAChiuso()) !== null) {
            return EsitoCommit::bloccato(Rilievo::errore('esercizi.sovrapposto_chiuso', $anno->fraseDellaSovrapposizione($chiuso),
                'Su quei giorni non si scrive più: controlla il periodo del file, o l\'esercizio già in archivio.'));
        }

        // Calcolate **prima** della creazione: dopo, l'esercizio appena scritto combacerebbe
        // con sé stesso e ogni import segnalerebbe una sovrapposizione inesistente.
        $avvisi = $this->sovrapposizioni($condominio, $dati);
        if ($anno->nasceNonInCorso() && ($frase = $anno->frase()) !== null) {
            $avvisi[] = Rilievo::avviso('esercizi.nasce_terminato', $frase);
        }

        // La porta sola degli esercizi (tappa 4a): lo stato lo sceglie la funzione dalle date, e un secondo esercizio in corso non nasce mai. Nasce
        // insieme alla gestione ordinaria e glielo aggancia: un esercizio senza gestione non ha dove appoggiare i saldi, e i saldi sono il livello
        // subito dopo.
        try {
            $nato = app(CreazioneDellEsercizio::class)->crea($condominio, [
                'nome' => $dati->etichetta,
                'descrizione' => $dati->tipo ? ucfirst($dati->tipo) : null,
                'data_inizio' => $dati->dataInizio->toDateString(),
                'data_fine' => $dati->dataFine->toDateString(),
            ], annoPassato: true);
        } catch (EsercizioDaAprireException $e) {
            return EsitoCommit::bloccato(Rilievo::errore('esercizi.da_aprire', $e->getMessage()));
        }
        $esercizio = $nato->esercizio;
        $gestione = $nato->gestione;

        $this->destinazioneDeiSaldi($ctx, $condominio, $esercizio);
        $ctx->risolvi(self::CHIAVE, $esercizio);
        // Quale gestione: `LivelloSaldi` prendeva la più vecchia agganciata all'esercizio
        // (`orderBy('id')`), che con due gestioni è quasi sempre quella sbagliata.
        $ctx->risolvi(self::GESTIONE, $gestione);
        $ctx->registra(self::CHIAVE, ImportBatchItem::AZIONE_CREATO, $esercizio);

        return new EsitoCommit(creati: 1, avvisi: $avvisi);
    }

    /**
     * Un esercizio **straordinario** non è un anno contabile nuovo: è una gestione.
     *
     * ⚠️ **Verificato sullo schema Firebird di Domustudio, non dedotto.** Là l'esercizio è una
     * riga di `TCONDOMINI` con `DATAAPERTURA`/`DATACHIUSURA` proprie e una colonna booleana
     * `STRAORDINARIO`; il legame con l'ordinario è `CONDGENID`, cioè **lo stesso condominio**.
     * Da noi lo stesso concetto è una gestione `straordinaria`, che ha date proprie e un legame
     * molti-a-molti con gli esercizi — un fondo lavori pluriennale ci sta dentro per costruzione.
     *
     * **Perché non si crea un secondo esercizio**, che è quello che succedeva prima: sarebbe un
     * secondo esercizio **aperto** sullo stesso condominio, sullo stesso periodo: le pagine tengono «al più uno aperto», e con due
     * aperti `HasEsercizio::getEsercizioCorrente()` prende il più recente (Coda 646, decisione 707 (4)), che qui sarebbe lo
     * straordinario, con le date dell'ordinario. Misurato
     * prima della correzione: due esercizi accavallati e **una sola** gestione ordinaria
     * agganciata a entrambi, con la parola «Straordinario» finita in una descrizione testuale.
     *
     * Se un esercizio che copre quel periodo non c'è — capita importando prima lo straordinario —
     * si ricade sul percorso normale: senza un esercizio la gestione non ha dove appendersi.
     */
    private function commitStraordinario(ImportContext $ctx, CanonicalEsercizio $dati, Condominio $condominio): EsitoCommit
    {
        $ospite = Esercizio::where('condominio_id', $condominio->id)
            ->whereDate('data_inizio', '<=', $dati->dataFine->toDateString())
            ->whereDate('data_fine', '>=', $dati->dataInizio->toDateString())
            // A parità di sovrapposizione vince quello aperto: è quello su cui si sta lavorando.
            ->orderByRaw("CASE WHEN stato = 'aperto' THEN 0 ELSE 1 END")
            ->orderBy('data_inizio', 'desc')
            ->first();

        if ($ospite === null) {
            return EsitoCommit::bloccato(Rilievo::errore(
                'esercizi.straordinario_senza_ordinario',
                sprintf(
                    'Questo è un esercizio straordinario (%s – %s), ma su questo condominio non '
                    .'c\'è nessun esercizio che copra quel periodo.',
                    $dati->dataInizio->format('d/m/Y'),
                    $dati->dataFine->format('d/m/Y'),
                ),
                'Uno straordinario è una gestione dentro un esercizio, non un esercizio a sé: '
                .'importa prima l\'esercizio ordinario dello stesso periodo — oppure aprilo a mano '
                .'dal condominio — e ricarica questo file.',
            ));
        }

        // Una gestione per ogni straordinario, riconosciuta dal periodo (Coda 1040, decisione 1324). Prima si prendeva la prima straordinaria del
        // condominio (`gestioneDaAgganciare`): il secondo straordinario finiva nella gestione del primo, con il nome e le date del primo, e i suoi saldi
        // trovavano ogni posto già occupato.
        $nome = $this->nomeDelloStraordinario($dati);
        $gestione = $this->gestioneDelloStraordinario($condominio, $dati, $nome);
        $nuova = $gestione === null;

        if ($nuova) {
            // Il nome è quello scritto nel file, e `gestioni` ha un indice unico su (condominio, nome): una gestione con quel nome e un periodo
            // diverso è un conflitto, come per gli esercizi (`esercizi.nome_gia_usato`). Usarla vorrebbe dire mettere i saldi in un periodo che
            // non è quello del file; inventare un altro nome, scegliere al posto di chi conosce le delibere.
            $omonima = $condominio->gestioni()->where('nome', $nome)->first();
            if ($omonima !== null) {
                return EsitoCommit::bloccato(Rilievo::errore(
                    'esercizi.gestione_nome_gia_usato',
                    sprintf(
                        'Esiste già una gestione «%s» su questo condominio, ma copre un periodo diverso: %s, mentre il file dice dal %s al %s.',
                        $omonima->nome,
                        $this->periodoDellaGestione($omonima),
                        $dati->dataInizio->format('d/m/Y'),
                        $dati->dataFine->format('d/m/Y'),
                    ),
                    'Due gestioni dello stesso condominio non possono avere lo stesso nome. Se è lo stesso straordinario, correggi le date della '
                    .'gestione già in archivio e ricarica il file; se sono due straordinari diversi, cambia il nome di quella in archivio.',
                ));
            }

            // Le date sono quelle **dello straordinario**, non dell'esercizio che lo ospita: è la ragione per cui `gestioni` ha date proprie. Nasce
            // come dalla pagina «Nuova gestione»: attiva, agganciata all'ospite con il suo periodo dentro l'esercizio, con la riga nel registro.
            $gestione = CreazioneDellaGestione::crea($condominio, $ospite, [
                'nome' => $nome,
                'descrizione' => 'Esercizio straordinario importato',
                'tipo' => 'straordinaria',
                'data_inizio' => $dati->dataInizio->toDateString(),
                'data_fine' => $dati->dataFine->toDateString(),
            ]);
        } elseif (! $gestione->esercizi()->whereKey($ospite->id)->exists()) {
            $periodo = ['attiva' => true] + CreazioneDellaGestione::periodoNellEsercizio($gestione, $ospite);
            RegistroModifiche::legame($gestione, 'esercizi', 'Esercizi', function () use ($gestione, $ospite, $periodo) {
                $gestione->esercizi()->syncWithoutDetaching([$ospite->id => $periodo]);
            });
        }

        $ctx->risolvi(self::CHIAVE, $ospite);
        $ctx->risolvi(self::GESTIONE, $gestione);
        $ctx->registra(self::CHIAVE, ImportBatchItem::AZIONE_SALTATO, $ospite);

        // L'ospite non è in corso (terminato o bloccato) e il condominio ha un esercizio in corso: i saldi dello straordinario entrano lì (1081, 1104), e la
        // gestione straordinaria si aggancia anche all'in corso, come fa il clic dell'apertura (1161).
        $inCorso = $ospite->inCorso() ? null : Esercizio::apertoPiuRecente((int) $condominio->id);
        if ($inCorso !== null && (int) $inCorso->id !== (int) $ospite->id) {
            $periodo = ['attiva' => true] + CreazioneDellaGestione::periodoNellEsercizio($gestione, $inCorso);
            RegistroModifiche::legame($gestione, 'esercizi', 'Esercizi', function () use ($gestione, $inCorso, $periodo) {
                $gestione->esercizi()->syncWithoutDetaching([$inCorso->id => $periodo]);
            });
            $ctx->risolvi(self::SALDI_IN, $inCorso);
            $ctx->risolvi(self::GESTIONE_SALDI, $gestione);
        }

        $rimedio = 'Da noi ordinario e straordinario sono due gestioni dentro lo stesso esercizio, mentre '
            .'nel tuo gestionale sono due esercizi distinti. Controlla che le spese siano finite '
            .'nella gestione giusta: la separazione è quella che il rendiconto deve mostrare.';

        // Riconosciuta dal periodo con un nome diverso da quello del file: lo stesso straordinario ricaricato (rinominato da una parte o dall'altra),
        // o un secondo straordinario con le stesse date. Si dice con i due nomi, e con la strada per il secondo caso.
        $altroNome = ! $nuova && $gestione->nome !== $nome;
        if ($altroNome) {
            $rimedio = sprintf('Se «%s» è un altro straordinario con le stesse date, crea una gestione straordinaria «%s» dal %s al %s e ricarica '
                .'il file: con due gestioni dello stesso periodo uso quella che ha il nome del file.', $nome, $nome,
                $dati->dataInizio->format('d/m/Y'), $dati->dataFine->format('d/m/Y'));
        }

        return new EsitoCommit(saltati: 1, avvisi: [Rilievo::avviso(
            'esercizio.straordinario_in_gestione_dedicata',
            match (true) {
                $nuova => sprintf('Il file è dell\'esercizio straordinario «%s»: l\'ho messo in una gestione straordinaria nuova con lo stesso nome, '
                    .'dal %s al %s, dentro l\'esercizio %s.', $nome, $dati->dataInizio->format('d/m/Y'), $dati->dataFine->format('d/m/Y'), $ospite->nome),
                $altroNome => sprintf('Il file è dell\'esercizio straordinario «%s», dal %s al %s: in archivio c\'è già la gestione straordinaria «%s» '
                    .'con le stesse date, e l\'ho messo lì, dentro l\'esercizio %s.', $nome, $dati->dataInizio->format('d/m/Y'),
                    $dati->dataFine->format('d/m/Y'), $gestione->nome, $ospite->nome),
                default => sprintf('Il file è dell\'esercizio straordinario «%s»: la sua gestione, con le stesse date, era già in archivio, e l\'ho '
                    .'messo lì, dentro l\'esercizio %s.', $nome, $ospite->nome),
            },
            $rimedio,
        )]);
    }

    /**
     * La gestione straordinaria dello stesso periodo del file (Coda 1040, decisione 1324): stesse date vuol dire lo stesso straordinario, cioè lo
     * stesso file ricaricato. Con più d'una sullo stesso periodo vince quella con il nome del file, poi l'attiva, poi la più vecchia. Null se non
     * c'è: lo straordinario è nuovo, e ha una gestione sua.
     */
    private function gestioneDelloStraordinario(Condominio $condominio, CanonicalEsercizio $dati, string $nome): ?\App\Models\Gestione
    {
        return $condominio->gestioni()
            ->where('tipo', 'straordinaria')
            ->whereDate('data_inizio', $dati->dataInizio->toDateString())
            ->whereDate('data_fine', $dati->dataFine->toDateString())
            ->orderByRaw('CASE WHEN nome = ? THEN 0 ELSE 1 END', [$nome])
            ->orderByDesc('attiva')
            ->orderBy('id')
            ->first();
    }

    /**
     * Il nome della gestione: quello scritto nel file («Esercizio straordinario "TETTO 2026"»). Una testata con le virgolette vuote non ne ha uno, e
     * allora lo dicono le date, come l'etichetta di un esercizio senza nome (`BannerParser`).
     */
    private function nomeDelloStraordinario(CanonicalEsercizio $dati): string
    {
        $scritto = trim($dati->etichetta);

        return $scritto !== '' ? $scritto : sprintf('Straordinario dal %s al %s', $dati->dataInizio->format('d/m/Y'), $dati->dataFine->format('d/m/Y'));
    }

    /** Il periodo di una gestione in parole, per il conflitto del nome: una data che manca è un confine aperto. */
    private function periodoDellaGestione(\App\Models\Gestione $gestione): string
    {
        return match (true) {
            $gestione->data_inizio !== null && $gestione->data_fine !== null => sprintf('dal %s al %s', $gestione->data_inizio->format('d/m/Y'),
                $gestione->data_fine->format('d/m/Y')),
            $gestione->data_inizio !== null => sprintf('dal %s, senza una data di fine', $gestione->data_inizio->format('d/m/Y')),
            $gestione->data_fine !== null => sprintf('fino al %s, senza una data di inizio', $gestione->data_fine->format('d/m/Y')),
            default => 'senza date',
        };
    }

    private function risolviDuplicato(ImportContext $ctx, CanonicalEsercizio $dati, Esercizio $esistente): EsitoCommit
    {
        $decisione = $ctx->decisione(self::CHIAVE.':'.$dati->etichetta);

        if ($decisione === null) {
            return EsitoCommit::inAttesaDiDecisione(Rilievo::daDecidere(
                'esercizi.duplicato',
                sprintf(
                    'Esiste già un esercizio con lo stesso periodo (%s – %s): «%s».',
                    $dati->dataInizio->format('d/m/Y'),
                    $dati->dataFine->format('d/m/Y'),
                    $esistente->nome,
                ),
                'Scegli «salta» per usare quello che c\'è già — è quasi sempre la scelta giusta, '
                .'perché due esercizi sullo stesso periodo sdoppierebbero i saldi.',
                chiaveDecisione: self::CHIAVE.':'.$dati->etichetta,
            ));
        }

        // ⚠️ **La gestione va garantita anche qui, non solo quando l'esercizio è nuovo.**
        //
        // `LivelloSaldi` si ferma con `saldi.gestione_mancante` se l'esercizio non ha una
        // gestione a cui appoggiare il pregresso, e fino al 29/08/2026 questo ramo — quello di
        // «l'esercizio esiste già», che è **sempre** quello della destinazione scelta a mano —
        // non ne creava nessuna. Un esercizio nato dal middleware `EnsureCondominioHasEsercizio`
        // non ne ha, quindi l'importazione arrivava fino ai saldi e lì moriva.
        //
        // **Dal file non può arrivare**, e non è una lacuna del nostro lettore: Danea non ha le
        // gestioni come le abbiamo noi. Verificato sui riparti veri — c'è **una sola** colonna
        // «Totale gestione», e la testata dice «Esercizio *ordinario*»: la distinzione fra
        // ordinario e straordinario, lì, sta sull'esercizio, non su gestioni parallele dentro
        // l'esercizio.
        //
        // Quindi si fa quello che fa il prodotto quando crea un condominio da sé
        // (`CondominioService:41`): la gestione ordinaria predefinita. Non è inventare un dato,
        // è portare l'archivio nello stato che l'applicazione produce sempre — come
        // `ensureDefaultConti` per il piano dei conti, un livello più su. La chiamata è
        // idempotente: riusa la gestione ordinaria se c'è e si limita ad agganciarla.
        $gestione = app(CondominioService::class)->createDefaultGestione($esistente->condominio, $esistente);

        $ctx->risolvi(self::CHIAVE, $esistente);
        $ctx->risolvi(self::GESTIONE, $gestione);
        $ctx->registra(self::CHIAVE, ImportBatchItem::AZIONE_SALTATO, $esistente);

        $this->destinazioneDeiSaldi($ctx, $esistente->condominio, $esistente);

        // Anno già in archivio e non in corso: la verifica lo ha detto, e il rapporto lo ricorda (dove vanno i saldi).
        $frase = AnnoImportato::per($esistente->condominio, $dati)->frase();

        return new EsitoCommit(saltati: 1, avvisi: $frase === null ? [] : [Rilievo::avviso('esercizi.nasce_terminato', $frase)]);
    }

    /**
     * Dove vanno i saldi del foglio (1081, 1104): un anno che non è in corso non riceve saldi nuovi, quindi entrano nell'esercizio in corso del
     * condominio, sulla sua gestione ordinaria; `LivelloSaldi` scrive su quello l'anno importato come esercizio d'origine. Con l'anno importato in
     * corso, o senza un esercizio in corso, non cambia niente.
     */
    private function destinazioneDeiSaldi(ImportContext $ctx, Condominio $condominio, Esercizio $esercizio): void
    {
        if ($esercizio->inCorso()) {
            return;
        }
        $inCorso = Esercizio::apertoPiuRecente((int) $condominio->id);
        if ($inCorso === null || (int) $inCorso->id === (int) $esercizio->id) {
            return;
        }
        // N2: i saldi entrano nell'in corso solo se comincia il giorno dopo la fine dell'anno e l'anno non ha già i suoi saldi; altrimenti si contano due volte.
        if (AnnoImportato::ostacoloAiSaldi((int) $condominio->id, $esercizio->data_fine->toDateString(), $esercizio, $inCorso) !== null) {
            return;
        }

        // La gestione ordinaria dell'in corso: quella che sceglierebbe il clic dell'apertura (la prima attiva del condominio, `gestioneDaAgganciare`) se è
        // agganciata all'in corso; altrimenti la prima ordinaria agganciata, attive prima; altrimenti ne nasce una.
        $servizio = app(CondominioService::class);
        $scelta = $servizio->gestioneDaAgganciare($condominio);
        $gestione = $scelta !== null && $scelta->esercizi()->whereKey($inCorso->id)->exists() ? $scelta
            : ($inCorso->gestioni()->where('tipo', 'ordinaria')->orderByDesc('gestioni.attiva')->orderBy('gestioni.id')->first()
                ?? $servizio->createDefaultGestione($condominio, $inCorso));

        $ctx->risolvi(self::SALDI_IN, $inCorso);
        $ctx->risolvi(self::GESTIONE_SALDI, $gestione);
    }

    /**
     * Un esercizio che si accavalla a uno esistente senza coincidere.
     *
     * Non blocca — il dominio può avere ragioni che non conosciamo — ma va **detto**: due
     * periodi sovrapposti sullo stesso condominio sono quasi sempre il segno di un export
     * fatto con il filtro di date sbagliato, e ci si accorge solo quando i riparti non tornano.
     *
     * @return list<Rilievo>
     */
    private function sovrapposizioni(Condominio $condominio, CanonicalEsercizio $dati): array
    {
        $sovrapposto = Esercizio::where('condominio_id', $condominio->id)
            ->whereDate('data_inizio', '<=', $dati->dataFine->toDateString())
            ->whereDate('data_fine', '>=', $dati->dataInizio->toDateString())
            ->first();

        if ($sovrapposto === null) {
            return [];
        }

        return [Rilievo::avviso(
            'esercizi.sovrapposto',
            sprintf(
                'Il periodo %s – %s si accavalla con l\'esercizio «%s» già presente.',
                $dati->dataInizio->format('d/m/Y'),
                $dati->dataFine->format('d/m/Y'),
                $sovrapposto->nome,
            ),
            'Lo importo lo stesso. Controlla che la stampa non sia stata esportata con un filtro '
            .'di date diverso da quello dell\'esercizio.',
        )];
    }
}

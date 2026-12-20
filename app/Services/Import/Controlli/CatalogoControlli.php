<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import\Controlli;

use App\Models\Anagrafica;
use App\Services\Import\Controlli\Verificatori\CodiceFiscaleDelCondominio;
use App\Services\Import\Controlli\Verificatori\CodiciFiscaliDeiSoggetti;
use App\Services\Import\Controlli\Verificatori\TabelleCollegateAiCapitoli;
use App\Services\Import\Controlli\Verificatori\TitolaritaDeiSaldi;
use App\Services\Import\Controlli\Verificatori\UnitaConTitolare;
use App\Services\Import\ImportVerificaService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Cosa sappiamo su ciascun codice di avviso: dove si va a sistemarlo, e chi risponde da solo alla
 * domanda «è a posto adesso?».
 *
 * ## L'unico cancello
 *
 * Ogni codice passa **di qui**, e la regola di forma è: **o un verificatore, o un `perche`
 * scritto**. Il ramo di default non fa sparire un codice nuovo in silenzio — lo fa fallire il
 * test di esaustività. È l'unica difesa contro il decadimento: senza, il prossimo livello
 * aggiunge un avviso e la lista ricomincia a essere una todolist che mente.
 *
 * ## Perché alcuni restano a mano *di proposito*
 *
 * `soggetto.recapito_gia_usato` è l'esempio da tenere a mente. Una query sulle anagrafiche del
 * lotto senza email risponderebbe a una domanda **diversa** da quella che ha generato l'avviso:
 * quale persona ha perso il recapito, il rilievo non lo dice. Inventare la query darebbe un
 * verde falso, che è peggio di una spunta a mano.
 */
final class CatalogoControlli
{
    /** Il piano dei conti è di un esercizio: l'indirizzo vuole anche quello aperto. */
    private const PIANI_CONTI = 'admin.gestionale.esercizi.piani-conti.index';

    /** Anche le gestioni sono di un esercizio. */
    private const GESTIONI = 'admin.gestionale.esercizi.gestioni.index';

    /** Le persone stanno nell'elenco di tutto lo studio: si apre già filtrato sul condominio. */
    private const ANAGRAFICHE = 'admin.anagrafiche.index';

    /**
     * Codice → cosa ne sappiamo.
     *
     * @return array<string, VoceCatalogo>
     */
    public static function voci(): array
    {
        $immobili = 'admin.gestionale.immobili.index';
        $saldi = 'admin.gestionale.saldi.index';
        $tabelle = 'admin.gestionale.tabelle.index';
        $struttura = 'admin.gestionale.struttura.index';

        return [
            // ── Verificabili: il sistema riguarda e chiude da solo ──
            'tabelle.non_collegate_ai_capitoli' => new VoceCatalogo(
                verificatore: TabelleCollegateAiCapitoli::class,
                rotta: $tabelle,
                etichettaAzione: 'Vai alle tabelle',
            ),
            'titolarita.unita_senza_titolare' => new VoceCatalogo(
                verificatore: UnitaConTitolare::class,
                rotta: $immobili,
                etichettaAzione: 'Assegna i titolari',
            ),
            'saldi.titolarita_non_corrispondente' => new VoceCatalogo(
                verificatore: TitolaritaDeiSaldi::class,
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
            ),
            'condominio.cf_mancante' => new VoceCatalogo(
                verificatore: CodiceFiscaleDelCondominio::class,
                rotta: $struttura,
                etichettaAzione: 'Completa i dati del condominio',
            ),
            'condominio.cf_malformato' => new VoceCatalogo(
                verificatore: CodiceFiscaleDelCondominio::class,
                rotta: $struttura,
                etichettaAzione: 'Correggi il codice fiscale',
            ),
            'soggetto.cf_mancante' => new VoceCatalogo(
                verificatore: CodiciFiscaliDeiSoggetti::class,
                rotta: self::ANAGRAFICHE,
                etichettaAzione: 'Vai alle anagrafiche',
            ),

            // ── A mano, e ognuno dice perché ──
            'saldi.quadratura_non_verificabile' => new VoceCatalogo(
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Il confronto è con l\'ultimo rendiconto approvato, che è un documento fuori '
                    .'da Kondomanager: solo tu puoi dire se torna.',
            ),
            'riparto.totale_assente' => new VoceCatalogo(
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Il file non portava il totale di controllo, quindi non c\'è niente con cui '
                    .'ricontrollare da soli.',
            ),
            'riparto.titolarita_cambiata_in_corso_anno' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'L\'importazione non porta i passaggi di proprietà: se una spesa va divisa '
                    .'pro-rata fra vecchio e nuovo titolare, la si divide registrando il passaggio '
                    .'dalla scheda dell\'unità («Registra passaggio») — e nessuna query può '
                    .'stabilire da sola se serviva.',
            ),
            'riparto.saldi_di_titolari_cessati' => new VoceCatalogo(
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Se quel debito vada chiesto al vecchio proprietario o al nuovo è una '
                    .'valutazione giuridica, non una query.',
            ),
            'saldi.righe_fuse_su_una_posizione' => new VoceCatalogo(
                nota: true,
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Due righe del file riguardavano la stessa persona sulla stessa unità e le '
                    .'ho sommate: in archivio una posizione per esercizio è tutto quello che c\'è. '
                    .'Se le due cifre erano due cose distinte da tenere separate — un conguaglio e '
                    .'una morosità — la strada non è il saldo di apertura ma un movimento, e quale '
                    .'delle due sia lo sai solo tu.',
            ),
            'saldi.esercizio_origine_non_trovato' => new VoceCatalogo(
                rotta: $saldi,
                etichettaAzione: 'Dichiara l\'origine dai saldi',
                perche: 'Il foglio scriveva un esercizio che fra quelli del condominio non c\'è, e '
                    .'quei saldi sono entrati con l\'origine non dichiarata. Quale esercizio '
                    .'intendesse chi ha compilato il foglio lo sai tu: se è più vecchio del primo, '
                    .'dichiara «prima del primo esercizio»; altrimenti crea l\'esercizio e dichiara '
                    .'l\'origine dalla pagina dei saldi.',
            ),
            'saldi.da_nome_diviso' => new VoceCatalogo(
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Il riparto intesta la posizione alle due persone insieme e non dice in che '
                    .'proporzione dividerla: spezzarla a metà sarebbe inventare una ripartizione '
                    .'su denaro altrui.',
            ),
            'saldi.soggetto_da_nome_composto' => new VoceCatalogo(
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Se le due persone in una cella sola vadano divise, e in che proporzione, '
                    .'lo sai solo tu.',
            ),
            'esercizio.straordinario_in_gestione_dedicata' => new VoceCatalogo(
                rotta: self::GESTIONI,
                etichettaAzione: 'Vai alle gestioni',
                perche: 'La gestione straordinaria è stata creata e le spese ci sono finite dentro, '
                    .'ma se quella separazione corrisponda a come è stato deliberato lo sai solo tu: '
                    .'il file dichiara «straordinario», non quale delibera ci sta sotto.',
            ),
                        'capitoli.spese_personali_non_importate' => new VoceCatalogo(
                nota: true,
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Non c\'è niente da rimettere a posto: quelle spese sono già dentro i saldi '
                    .'di apertura di chi le deve. La voce resta per dire dove sono finite, perché '
                    .'chi confronta il bilancio vecchio con l\'archivio nuovo le cercherebbe fra i '
                    .'capitoli e non le troverebbe.',
            ),
            'capitoli.senza_preventivo' => new VoceCatalogo(
                rotta: self::PIANI_CONTI,
                etichettaAzione: 'Vai al piano dei conti',
                perche: 'Quanto chiedere ai condòmini quest\'anno lo decide l\'assemblea, non il '
                    .'consuntivo dell\'anno scorso: nessuna query può scrivere un preventivo al posto '
                    .'di chi lo delibera.',
            ),
            'capitoli.senza_voci' => new VoceCatalogo(
                rotta: self::PIANI_CONTI,
                etichettaAzione: 'Vai al piano dei conti',
                perche: 'Se quel capitolo serva davvero, e con quali voci sotto, lo sa solo chi '
                    .'gestisce il condominio: il file lo porta senza contenuto, e un contenitore '
                    .'vuoto non si può né preventivare né ripartire.',
            ),
            'bilancio.non_quadra' => new VoceCatalogo(
                rotta: self::PIANI_CONTI,
                etichettaAzione: 'Vai al piano dei conti',
                perche: 'La differenza è fra i numeri del file e il totale che il file stesso '
                    .'dichiara: solo chi ha quella stampa in mano può dire quale dei due è giusto.',
            ),
            'capitolo.non_quadra' => new VoceCatalogo(
                rotta: self::PIANI_CONTI,
                etichettaAzione: 'Vai al piano dei conti',
                perche: 'Come sopra, ma su un capitolo solo. Gli importi di un consuntivo non entrano '
                    .'in archivio come preventivo, quindi la differenza non sposta nessun numero: '
                    .'resta però un segnale che quella stampa va guardata.',
            ),
                        'tabella.parziale' => new VoceCatalogo(
                nota: true,
                rotta: $tabelle,
                etichettaAzione: 'Vai alle tabelle',
                perche: 'Una tabella parziale è un modo normale di ripartire: solo tu sai se quelle '
                    .'unità dovevano parteciparvi.',
            ),
            'tabella.colonne_omonime' => new VoceCatalogo(
                rotta: $tabelle,
                etichettaAzione: 'Vai alle tabelle',
                perche: 'Due colonne del file dei millesimi si chiamavano uguale: sono entrate tutte e due, la seconda con «(2)» '
                    .'dopo il nome. Come chiamarle per distinguerle lo decidi tu.',
            ),
            'tabella.parti_uguali' => new VoceCatalogo(
                nota: true,
                rotta: $tabelle,
                etichettaAzione: 'Vai alle tabelle',
                perche: 'Ripartire in parti uguali può essere voluto: nessuna query può distinguerlo '
                    .'da un millesimo sbagliato.',
            ),
            'soggetto.recapito_gia_usato' => new VoceCatalogo(
                rotta: self::ANAGRAFICHE,
                etichettaAzione: 'Vai alle anagrafiche',
                perche: 'Quale delle due persone debba tenere quel recapito il file non lo dice, e '
                    .'una query risponderebbe a una domanda diversa.',
            ),
            // Coda ㉔: la reimportazione ha trovato l'unità già intestata e non ha toccato niente.
            // Non è ricontrollabile da sola — «chi possiede cosa» ha due versioni e sceglierne
            // una al posto dell'amministratore è esattamente ciò che questa correzione evita.
            'titolarita.conflitto_con_archivio' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'Il file e l\'archivio non concordano su chi è collegato a quell\'unità, e '
                    .'quale delle due versioni sia quella giusta lo sai solo tu.',
            ),
            // Coda 599 (1.12.0-beta.14): nel file alcune persone dello stesso ruolo hanno quote che fanno già 100 e altre non ne hanno; l'unità non è
            // entrata. Non è ricontrollabile da sola: quale quota spetti a chi non ce l'ha lo dice l'atto.
            'titolarita.quote_senza_resto' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'Il file dava già 100 ad alcune persone e niente alle altre: quale quota spetti a chi non ce l\'ha lo dice solo l\'atto.',
            ),
            'titolarita.quota_solo_nelle_note' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'La quota sta scritta a parole nelle note del file: interpretarla al posto '
                    .'tuo significherebbe indovinare su chi paga cosa.',
            ),
            'unita.interno_dedotto' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'L\'interno l\'abbiamo dedotto dal progressivo: è quasi sempre giusto, e '
                    .'quel «quasi» lo verifichi solo tu guardando la targa.',
            ),
            // Coda 822: due righe del file con la stessa palazzina e lo stesso interno, tenute distinte. Quale nome dare a ognuna lo sa l'amministratore.
            'unita.interno_ripetuto' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'Nel file sono unità diverse con lo stesso interno: come chiamarle per distinguerle lo sai tu.',
            ),
            // Una riga del file può essere più di una unità (stessa palazzina, stesso interno, descrizione che non decide): l'importazione si ferma.
            'unita.ambigua' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'Due unità hanno la stessa palazzina e lo stesso interno, e il file non dice quale delle due è: sceglierne una al posto tuo '
                    .'metterebbe millesimi e persone sull\'unità sbagliata.',
            ),
            'unita.tipologia_non_mappata' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'Il tipo scritto da Danea non corrisponde a nessuna delle nostre tipologie: '
                    .'sceglierne una al posto tuo cambierebbe come l\'unità viene trattata.',
            ),
            'condominio.nome_corrotto' => new VoceCatalogo(
                rotta: $struttura,
                etichettaAzione: 'Correggi il nome',
                perche: 'Il nome arriva con caratteri illeggibili: come si scriva davvero lo sai tu.',
            ),
            'esercizi.sovrapposto' => new VoceCatalogo(
                rotta: 'admin.gestionale.index',
                etichettaAzione: 'Vai al condominio',
                perche: 'Due esercizi che si accavallano possono avere una ragione contabile che il '
                    .'file non racconta.',
            ),
            'esercizi.nasce_terminato' => new VoceCatalogo(
                nota: true,
                rotta: 'admin.gestionale.index',
                etichettaAzione: 'Vai al condominio',
                perche: 'Non c\'è niente da rimettere a posto: un anno passato nasce terminato e i suoi saldi entrano nell\'esercizio in corso, '
                    .'con l\'anno importato come origine. La voce resta per dire dove sono finiti, perché chi cerca i saldi nell\'anno importato '
                    .'non li troverebbe.',
            ),
            'saldi.posto_occupato_nell_in_corso' => new VoceCatalogo(
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Quale delle due cifre sia quella giusta, il saldo che c\'era già nell\'esercizio in corso o quello del file di un anno passato, '
                    .'lo decide chi conosce la posizione: il programma non sceglie fra due importi di una persona.',
            ),
            'saldi.posto_gia_occupato' => new VoceCatalogo(
                rotta: $saldi,
                etichettaAzione: 'Vai ai saldi',
                perche: 'Quale delle due cifre sia quella giusta, il saldo già in archivio o quello del file caricato di nuovo, lo decide chi conosce '
                    .'la posizione: il programma non sceglie fra due importi di una persona.',
            ),
            'capitoli.nell_anno_in_corso' => new VoceCatalogo(
                rotta: self::PIANI_CONTI,
                etichettaAzione: 'Vai al piano dei conti',
                perche: 'Il piano dei conti è della gestione, la stessa dell\'esercizio in corso: le voci nuove ci compaiono a zero, e il preventivo '
                    .'di quell\'esercizio non è cambiato. Se ti servono, la cifra la scrive chi lo delibera.',
            ),
            'soggetti.non_ricavabili_da_questo_report' => new VoceCatalogo(
                nota: true,
                perche: 'Il file caricato non conteneva le persone: la strada è un altro export, non '
                    .'una correzione in archivio.',
            ),

            // ── Il modello compilato a mano ─────────────────────────────────────────────────
            //
            // Nessuno di questi ha un verificatore, e non per pigrizia: sono tutti giudizi su un
            // file che non esiste più. Una query sull'archivio direbbe com'è andata a finire, non
            // se ciò che si è scritto era quello che l'amministratore intendeva — che è
            // esattamente la domanda che questi avvisi pongono.
            // 1.12.0-beta.14 (Coda 769): i campi dell'anagrafica del modello Excel. Il valore è rimasto fuori dall'archivio, e quale sia quello giusto sta nel file.
            'modello.recapito_non_valido' => new VoceCatalogo(
                rotta: self::ANAGRAFICHE,
                etichettaAzione: 'Vai alle anagrafiche',
                perche: 'Un indirizzo di posta scritto male non è entrato: quello giusto lo sai solo tu guardando il file, e va scritto sulla scheda della persona.',
            ),
            'modello.recapito_ripetuto' => new VoceCatalogo(
                rotta: self::ANAGRAFICHE,
                etichettaAzione: 'Vai alle anagrafiche',
                perche: 'La seconda email era uguale alla prima ed è entrata una volta sola: se la persona ne ha una seconda vera, la conosci solo tu.',
            ),
            'modello.mezzo_sconosciuto' => new VoceCatalogo(
                rotta: self::ANAGRAFICHE,
                etichettaAzione: 'Vai alle anagrafiche',
                perche: 'Il mezzo di convocazione scritto non era uno dei quattro: è rimasto vuoto e il programma lo propone dai dati della persona. Se volevi un mezzo preciso, lo scegli sulla scheda.',
            ),
            'modello.data_non_valida' => new VoceCatalogo(
                rotta: self::ANAGRAFICHE,
                etichettaAzione: 'Vai alle anagrafiche',
                perche: 'Una data scritta male o impossibile non è entrata: quella giusta sta nel file e la scrivi sulla scheda della persona.',
            ),
            'modello.documento_sconosciuto' => new VoceCatalogo(
                rotta: self::ANAGRAFICHE,
                etichettaAzione: 'Vai alle anagrafiche',
                perche: 'Il tipo di documento scritto non era passaporto né carta d\'identità: è rimasto vuoto, il numero è entrato. Il tipo giusto lo scegli sulla scheda.',
            ),
            'modello.contatti_diversi' => new VoceCatalogo(
                rotta: self::ANAGRAFICHE,
                etichettaAzione: 'Vai alle anagrafiche',
                perche: 'La stessa persona era scritta su più righe con contatti diversi: è entrato il primo valore non vuoto, e quale fosse quello giusto lo dice solo il file.',
            ),
            'modello.unita_ripetuta' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'La stessa sigla compariva due volte nel foglio: se erano due unità diverse '
                    .'ne è entrata una sola, e quale delle due manchi lo sai solo tu guardando il file.',
            ),
            'modello.sigla_scritta_diversa' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'Le righe si sono collegate lo stesso, ignorando spazi e maiuscole: non c\'è '
                    .'niente di rotto in archivio. Resta però il file da uniformare prima di un '
                    .'secondo caricamento, e quel file è sul tuo computer.',
            ),
            'modello.ruolo_assente' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'Dove il ruolo mancava abbiamo scritto «proprietario», che è il caso più '
                    .'frequente ma non è indifferente: a un inquilino non spettano le spese '
                    .'straordinarie. Chi sia davvero il titolare lo dice solo il tuo archivio vecchio.',
            ),
            'modello.quote_non_fanno_cento' => new VoceCatalogo(
                rotta: $immobili,
                etichettaAzione: 'Vai alle unità',
                perche: 'Una somma diversa da 100 può essere giusta — un usufrutto accanto a una '
                    .'nuda proprietà — oppure due comproprietari copiati male: la differenza fra i '
                    .'due casi non sta nei numeri, sta nell\'atto.',
            ),
            'modello.totale_di_controllo_diverso' => new VoceCatalogo(
                rotta: $tabelle,
                etichettaAzione: 'Vai alle tabelle',
                perche: 'La somma delle righe non corrisponde al totale scritto in fondo al foglio. '
                    .'Di solito è una riga persa mentre si copiava, ma può anche essere il totale a '
                    .'essere sbagliato: entrambi li ha scritti la stessa mano.',
            ),
            'modello.tabelle_omonime' => new VoceCatalogo(
                rotta: $tabelle,
                etichettaAzione: 'Vai alle tabelle',
                perche: 'Due colonne del foglio si chiamavano uguale: sono entrate tutte e due, la seconda con «(2)» '
                    .'dopo il nome. Come chiamarle per distinguerle lo decidi tu.',
            ),
            'modello.foglio_non_riconosciuto' => new VoceCatalogo(
                perche: 'Un foglio del file non l\'ho letto perché non capisco a cosa corrisponda. '
                    .'Se erano appunti tuoi non c\'è niente da fare; se erano dati, la strada è '
                    .'rinominare il foglio come nel modello vuoto e ricaricare il file — non una '
                    .'correzione in archivio.',
            ),
            'modello.tabelle_senza_nome' => new VoceCatalogo(
                rotta: $tabelle,
                etichettaAzione: 'Vai alle tabelle',
                perche: 'Il foglio delle tabelle non aveva nessuna colonna intestata, quindi non è '
                    .'entrata nessuna tabella: si rimedia ricaricando il file compilato, non '
                    .'correggendo l\'archivio.',
            ),
        ];
    }

    public static function per(string $codice): VoceCatalogo
    {
        return self::voci()[$codice] ?? new VoceCatalogo(
            perche: 'Non ancora classificata: spuntala quando l\'hai guardata.',
        );
    }

    /**
     * L'indirizzo dove si va a sistemare — o `null`.
     *
     * `Route::has()` davanti perché **meglio nessun pulsante che un pulsante verso un 404**: è
     * già successo con «Vai al condominio» nella schermata di esito, costruito a mano senza
     * accorgersi che le rotte del gestionale vivono sotto `admin`.
     */
    public static function destinazione(string $codice, int $condominioId): ?array
    {
        $voce = self::per($codice);

        if ($voce->rotta === null || ! Route::has($voce->rotta)) {
            return null;
        }

        if ($voce->rotta === self::ANAGRAFICHE) {
            // Chi lavora sul condominio può non avere il permesso sull'elenco delle persone: le raggiunge dalle unità, e il pulsante lo dice.
            return Gate::allows('viewAny', Anagrafica::class)
                ? ['etichetta' => $voce->etichettaAzione ?? 'Vai', 'url' => route(self::ANAGRAFICHE, ['condominio_id' => [$condominioId]])]
                : ['etichetta' => 'Vai alle unità', 'url' => route('admin.gestionale.immobili.index', $condominioId)];
        }

        $dove = [$condominioId];

        if (in_array($voce->rotta, [self::PIANI_CONTI, self::GESTIONI], true)) {
            $esercizio = ImportVerificaService::esercizioApertoDi($condominioId);

            if ($esercizio === null) {
                return null;
            }

            $dove[] = $esercizio->id;
        }

        return [
            'etichetta' => $voce->etichettaAzione ?? 'Vai',
            'url' => route($voce->rotta, $dove),
        ];
    }
}

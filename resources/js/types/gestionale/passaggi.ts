// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Registra passaggio» (1.11.0-beta.31, B2 del progetto sul subentro): i tipi che la pagina, il
 * pannello «Cosa cambierà» e lo storico ricevono dal server.
 *
 * Il pannello **non calcola nulla**: ogni frase e ogni importo arrivano da
 * `App\Services\Subentro\AnteprimaPassaggio` (`POST …/passaggi/anteprima`). Qui c'è solo la forma.
 */

export type TipoPassaggio = 'vendita' | 'inizio_locazione' | 'fine_locazione' | 'usufrutto' | 'successione';

/**
 * L'arretrato del defunto nella successione (1.11.0-beta.44, decisione 65): agli eredi per quota, con righe di saldo, o a suo nome
 * («eredi di …»). `eredi` e `righe` solo agli eredi; `resta` solo a nome del defunto.
 */
export interface ArretratoDelDefunto {
  scelta: 'eredi' | 'defunto';
  legato: boolean;
  resta: number;
  resta_formattato: string;
  /** A nome del defunto: la sua posizione senza la coppia, e la sua frase — con la rinuncia la coppia non si scrive (rilievo X8). */
  resta_senza_conguaglio?: number;
  resta_senza_conguaglio_formattato?: string;
  frase_senza_conguaglio?: string | null;
  /** 1.11.0-beta.48 (rilievo R1): con la scelta sul conguaglio da fare, le due cifre — senza conguaglio e se lo scrivi. */
  frase_da_scegliere?: string | null;
  eredi: { anagrafica_id: number; nome: string; quota: number; importo: number; importo_formattato: string }[];
  totale: number;
  frase: string | null;
  /** Decisione 448: gli interessi e le spese del defunto con un pagamento segnalato dal portale e non verificato; `passa` se l'amministratore li dà agli eredi. */
  accessori_segnalati?: AccessorioSegnalato[];
  /**
   * Decisione 454: gli accordi di rientro del defunto che la successione chiude, con `in_regola` se reggevano il giorno prima del decesso; la scelta per
   * gli interessi del defunto (di serie `in_regola`) e la sua frase. Senza accordi le chiavi non ci sono.
   */
  accordi_del_defunto?: AccordoDelDefunto[];
  accordo_del_defunto?: SceltaAccordoDelDefunto;
  frase_accordo_del_defunto?: string;
  /**
   * Decisione 483: gli interessi del defunto dopo il decesso, con tutte e due le strade: la scelta che vale (di serie quella della strada) e la sua frase,
   * scritta dal server.
   */
  interessi_del_defunto?: SceltaInteressiDelDefunto;
  frase_interessi_del_defunto?: string;
  // Decisione 494 (2): con l'arretrato agli eredi, gli interessi degli eredi: le scelte che valgono, le otto voci e il riassunto.
  interessi_eredi?: Record<string, boolean>;
  interessi_eredi_propri?: Record<string, boolean> | null;
  /** Le regole del condominio: la successione tiene solo le scelte diverse da queste (seconda prova della beta.12). */
  interessi_eredi_condominio?: Record<import('@/lib/gestionale/addebiti/interessiDegliEredi').SceltaDegliEredi, boolean>;
  interessi_eredi_voci?: import('@/lib/gestionale/addebiti/interessiDegliEredi').VoceInteressiEredi[];
  frase_interessi_eredi?: string;
}

/** L'accordo di rientro del defunto che la successione chiude (decisione 454). */
export interface AccordoDelDefunto {
  id: number;
  data_accordo: string;
  in_regola: boolean;
}

/** Per gli interessi del defunto: l'accordo resta in regola fino al decesso (di serie) o vale come una decadenza. */
export type SceltaAccordoDelDefunto = 'in_regola' | 'decadenza';

/** Decisione 483: gli interessi del defunto dopo il decesso «si fermano al decesso» o «continuano a suo nome». */
export type SceltaInteressiDelDefunto = 'al_decesso' | 'continuano';

/** Un interesse o una spesa del defunto con un pagamento segnalato dal portale e non ancora verificato (decisione 448). */
export interface AccessorioSegnalato {
  quota_id: number;
  causale: string;
  aperto: number;
  aperto_formattato: string;
  passa: boolean;
}
export type SottotipoUsufrutto = 'costituzione' | 'estinzione';

/** Una riga di titolarità in corso, come «Registra passaggio» la propone in «Chi esce». */
export interface TitolareAttuale {
  /** L'id della riga di `anagrafica_immobile`, non della persona. */
  id: number;
  /** Il codice fiscale c'è solo nei titolari di oggi: le righe della locazione e dell'estinzione non lo portano. */
  anagrafica: { id: number; nome: string; codice_fiscale?: string | null };
  tipologia: string;
  quota: number | string;
  data_inizio: string | null;
  data_fine: string | null;
}

export interface PersonaDelCondominio {
  id: number;
  nome: string;
  codice_fiscale: string | null;
  indirizzo: string | null;
}

export interface PertinenzaCollegata {
  id: number;
  nome: string;
  etichetta: string;
  titolari: { nome: string | null; tipologia: string }[];
}

export interface RataEmessa {
  /** L'unità della quota, quando il passaggio ne tocca più d'una; `null` con una sola. */
  unita?: string | null;
  rata: number;
  scadenza: string;
  importo: number;
  importo_formattato: string;
  intestatario: string;
  piano: string;
  natura: string;
}

/** Il conguaglio delle quote emesse a chi esce (D9), calcolato da `ConguaglioPassaggio`: lo stesso che la registrazione scrive. */
export interface ConguaglioDati {
  stato: 'calcolato';
  anagrafica_uscente_id: number;
  anagrafica_entrante_id: number | null;
  quote: {
    rata_quote_id: number; immobile_id: number; immobile_nome: string; piano_rate_id: number; piano: string;
    gestione_id: number; gestione: string | null; natura: 'ordinaria' | 'straordinaria';
    rata: number; scadenza: string; importo: number; importo_formattato: string;
    quota_pura: number; pregresso: number; gradino: string | null; periodo: { dal: string; al: string }[] | null;
    giorni_uscente: number | null; giorni_entrante: number | null; giorni_periodo: number | null;
    uscente: number; entrante: number; entrante_formattato: string; non_risolta: boolean; esclusa: boolean;
  }[];
  per_gestione: {
    gestione_id: number; gestione: string | null; immobile_id: number; immobile_nome: string;
    natura: 'ordinaria' | 'straordinaria'; gradino: string[]; periodo: { dal: string; al: string }[] | null;
    /** Sull'ordinaria, voci dichiarate accanto ad altre: la competenza si legge voce per voce (R5 della Fase 1-bis). */
    voce_per_voce?: boolean;
    quote: number; quota_pura: number; pregressi: number;
    giorni_uscente: number | null; giorni_entrante: number | null; giorni_periodo: number | null;
    importo: number; importo_formattato: string; non_risolte: number; escluse: number; esercizio_id: number | null;
    /** Fra le non risolte, quelle ferme perché la parte che passa non si separa (quote della 1.7.x, catene di passaggi). */
    non_separabili?: number;
    /** Decisione 35 (beta.42): fra le non risolte, le quote di un predecessore che il suo passaggio non ha fatto passare. */
    mai_passate?: number;
    /** Decisione 25 (B3a): la parte di chi entra sull'intero piano, e il preventivo delle bozze che passano a lui. `importo` è la differenza. */
    importo_lordo: number; importo_lordo_formattato: string;
    bozze_passate: number; bozze_passate_importo: number; bozze_passate_formattato: string;
    /**
     * Coda 245 (1.11.0-beta.55): la regola del gruppo alla fine di una locazione — `piano` dove la locazione continua con un coinquilino, `giorni`
     * altrove — e, con la regola del piano, la sua fotografia (le parti per persona, voce per voce: la stessa di `conguaglio.piano` nel registro).
     */
    regola?: 'piano' | 'giorni' | null;
    piano?: Record<string, unknown> | null;
  }[];
  /** Una per (gestione, unità), solo se ≠ 0: è ciò che finisce in `saldi`. */
  /** Chi entra sta dentro la coppia: con più nudi proprietari all'estinzione dell'usufrutto ogni coppia ha il suo (S8-30). */
  coppie: { gestione_id: number; gestione: string | null; immobile_id: number; esercizio_id: number | null; importo: number; importo_formattato?: string; anagrafica_entrante_id?: number; entrante_nome?: string; regola?: 'piano' }[];
  /**
   * Coda 245 (1.11.0-beta.55): alla fine di una locazione, la regola delle coppie: tutte della regola del piano, nessuna, o alcune (l'unità e il box);
   * `piano_coppia` e `misto_coppia` quando la regola del piano lascia fuori una parte (il resto: la fine di chi restava dopo un'altra fine, il conduttore
   * senza quote; o i giorni che non copre nessuno, che restano a chi esce).
   */
  regola?: 'piano' | 'piano_coppia' | 'giorni' | 'misto' | 'misto_coppia';
  totale_entrante: number;
  totale_entrante_formattato: string;
  /** Con le bozze che passano la coppia può rovesciarsi: il verso lo dice il segno di `totale_entrante`. */
  totale_entrante_assoluto_formattato: string;
  /** Decisione 25 (B3a): le bozze che passano a chi entra, riepilogate per piano. */
  riassegnazione: { piano_rate_id: number; piano: string; n: number; quote: number; dal: string; al: string; preventivo: number; preventivo_formattato: string; pregresso: number }[];
  pregressi: number;
  non_risolte: { piano: string; motivo: string }[];
  frasi: string[];
}

/** La risposta di `POST …/passaggi/anteprima`. */
export interface AnteprimaPassaggioDati {
  /**
   * Decisione 57 (1.11.0-beta.43, D2): all'estinzione, i nudi che tornano pieni (righe di `anagrafica_immobile`) e da dove
   * viene la scelta: tutti i nudi, il registro del passaggio da cui l'usufrutto è nato, l'amministratore, il consolidamento di
   * legge, o tutti ciascuno per la sua quota (decisione 62). `consolida`: riga → la quota che torna piena, quando non è tutta la
   * riga. `null` negli altri passaggi. Quando il programma si ferma (decisione 61) l'anteprima torna 422 sulla chiave `estinzione`.
   */
  nudi: { da: 'tutti' | 'registro' | 'scelta' | 'consolidamento' | 'per_quota'; righe: number[]; consolida: Record<string, number> } | null;
  riferimento: {
    uscente_fino_al: string | null;
    entrante_dal: string;
    frase: string;
    /** Decisione 1113: la data dell'atto quando è in un esercizio approvato o bloccato e nei conti il passaggio vale dal primo giorno del primo esercizio dopo che non lo è (1407). */
    data_atto?: string | null;
    frase_atto?: string | null;
    /** 1.13.0-beta.2: lo stato dell'esercizio dell'atto (`approvato`, `bloccato`, un `chiuso` rimasto), per il badge accanto alla frase. */
    stato_atto?: string | null;
  };
  anagrafica: {
    frasi: string[];
    pertinenze: string[];
  };
  rate: {
    /** `nessuno` quando non c'è chi esce o non ha quote emesse; `calcolato` quando il conguaglio è stato calcolato (S5). */
    stato: 'nessuno' | 'calcolato';
    /** Le quote emesse **a chi esce**: quelle che il conguaglio riguarda. */
    emesse: RataEmessa[];
    piani_distinti: number;
    totale_emesso: number;
    totale_emesso_formattato: string;
    /** Le quote degli altri titolari dell'unità: restano a chi le ha ricevute, si contano soltanto. */
    altre: { quote: number; intestatari: string[] };
    morosita: { importo: number; importo_formattato: string; intestatario: string | null } | null;
    /** `null` quando non c'è niente da conguagliare: il pannello non mostra mai zero al suo posto. */
    conguaglio: ConguaglioDati | null;
    /**
     * 1.11.0-beta.51, §6.3: la frase «Ricalcola prima il piano…» quando il conguaglio che si scrive prenderebbe un piano da ricalcolare prima;
     * `null` altrimenti. L'anteprima risponde comunque, perché la via d'uscita sta nel pannello (la casella della rinuncia, o «Non scriverlo»);
     * la registrazione si rifiuta finché l'avviso c'è.
     */
    piano_da_ricalcolare?: string | null;
    /** Solo nella successione (1.11.0-beta.44). */
    arretrato?: ArretratoDelDefunto | null;
    /** Decisioni 1143 e 1146: la successione con il decesso in un esercizio che non cambia più, e le spese di quell'anno dopo il decesso. */
    spese_dopo_il_decesso?: SpeseDopoIlDecesso | null;
    /** Coda 1008: la vendita con l'atto in un esercizio che non cambia più, e i giorni di quell'anno dopo l'atto. */
    giorni_dell_anno_chiuso?: GiorniDellAnnoChiuso | null;
    frasi: string[];
    /** 1.11.0-beta.48 (rilievo R2): quando il conguaglio della successione si sceglie, le frasi del calcolo, che valgono solo se si scrive. */
    frasi_del_conguaglio?: string[];
    /**
     * Decisione 77 (1.11.0-beta.50): il conguaglio si sceglie (successione e legato, fine di una locazione), la stessa regola che la
     * registrazione pretende. Il modulo la ricalcola con `sceltaConguaglioDelPassaggio`, che dice lo stesso.
     */
    scelta_del_conguaglio?: boolean;
    /** R10 della Fase 1-bis della .50: nel cambio d'inquilino, i piani che il prospetto degli oneri accessori lascerà fuori (la 1.10). */
    prospetto_esclude?: string[];
    /**
     * Coda 245: gli stessi piani unità per unità. Sull'anello di una fine con la regola del piano il prospetto legge il piano della 1.10 per l'appartamento, e con il
     * box spuntato lo lascia fuori per il box: la voce «Non scriverlo» dice dove.
     */
    prospetto_esclude_dove?: { piano: string; unita: string }[];
    /**
     * Giro stretto della .50 (G5): nel cambio d'inquilino, i piani su cui il passaggio che ha dato i giorni a chi esce è stato regolato fra
     * le parti (decisione 83.3): con «Non scriverlo» per i giorni di quell'accordo il prospetto non fa rimborsare nessuno, e il rimborso si regola fra le parti.
     */
    prospetto_regolato?: string[];
  };
  obbligati: { frasi: string[]; copia_autentica_mancante: boolean };
  invarianti: { frasi: string[] };
  /**
   * Il cancello (1) della decisione 14. `motivi` chiedono la spunta; `informazioni` (beta.38, decisione del 29/09/2026) sono
   * le quote che il passaggio non tocca — restano per legge a chi le ha, o la parte di chi entra è zero (decisione 28.8 c) —
   * e si mostrano senza spunta.
   */
  // `avvisi` (rilievo T4 della .43): le informazioni senza spunta che non riguardano quote, come la frase della decisione 58.
  cancello: { richiesto: boolean; motivi: string[]; informazioni?: string[]; avvisi?: string[] };
  /** Decisioni 31.5 e 31.6 (beta.41): chi paga l'ordinaria dal giorno dell'atto, alla costituzione e alla riserva d'usufrutto. */
  ordinaria: OrdinariaDopoAtto;
  /** La spesa che l'amministratore ha dato nel piano a chi esce («chi indico io»): il riquadro della scelta. Vuoto se non ce n'è. */
  spese_assegnate?: SpesaAssegnata[];
}

/**
 * Alla costituzione e alla riserva d'usufrutto l'amministratore sceglie chi paga l'ordinaria dal giorno dell'atto:
 * `usufruttuario`, secondo la regola di legge (art. 1004 c.c.), o `voce` (come dice ogni voce). Con la legge le `voci` sul
 * «Proprietario» delle gestioni ordinarie passano all'«Usufruttuario», salvo quelle a cui si toglie la spunta.
 */
export interface OrdinariaDopoAtto {
  applicabile: boolean;
  scelta: 'usufruttuario' | 'voce' | null;
  usufruttuario: string | null;
  nudo: string | null;
  voci: VoceDaSpostare[];
  /** Le conseguenze della scelta, scritte dal server. */
  frasi: string[];
  /** Le frasi delle voci bloccate, con il rimedio vero per il piano che le blocca: il riquadro del lucchetto le mostra. */
  frasi_bloccate: string[];
  /** Decisione 33: gli usufrutti della gestione nati con la scelta opposta, anche finiti, e cosa la scelta cambia per i loro giorni. */
  frasi_altri_usufrutti: string[];
  /** L'impronta dell'elenco delle voci mostrato: la registrazione la confronta con quello di adesso (rilievo S1). */
  impronta: string | null;
  /** All'estinzione, la scelta dell'usufrutto che si chiude, ereditata dal passaggio da cui era nato (rilievo D4). */
  ereditata: { scelta: 'voce'; subentro_id: number; decorrenza: string } | null;
}

export interface VoceDaSpostare {
  /** L'associazione voce × tabella: è l'id che va in `voci_da_tenere`. */
  id: number;
  conto_id: number;
  conto: string;
  /** Spesa o entrata: un'entrata che è un frutto civile passa all'«Usufruttuario» per l'art. 984 c.c. Assente nel pannello di una versione di prima: vale una spesa. */
  tipo?: 'spesa' | 'entrata';
  tabella: string;
  gestione: string;
  /** La parte della voce sul «Proprietario», in percentuale. */
  percentuale: number;
  /** Decisione 31.8: compresa in un piano approvato, la sua ripartizione è bloccata e non si sposta. */
  bloccata: boolean;
  /** Perché: un piano con la voce fra i capitoli (`piano`), o un piano senza capitoli della gestione (`piano_globale`, 31.9). */
  bloccata_da: 'piano' | 'piano_globale' | null;
  /** I piani che la bloccano: se hanno rate a giornale e se vengono da fatture decidono il rimedio. */
  piani_bloccanti?: { id: number; nome: string; a_giornale: boolean; da_fatture: boolean }[];
  spostata: boolean;
  /** Le altre unità della tabella con un usufruttuario: per loro cambia chi paga. */
  altre_unita: {
    immobile_id: number;
    immobile: string;
    usufruttuari: string;
    nudi: string;
    /** Quanto l'ultimo piano della gestione ha dato al nudo proprietario su questa voce; `null` se non c'è un piano. */
    importo: number | null;
    importo_formattato: string | null;
  }[];
}

/**
 * Tappa 7 della 1.12.0-beta.14 (decisione 705): più persone che escono in un passaggio solo. La risposta di `POST …/passaggi/anteprima` con `righe_uscenti`
 * (§1.9 di `docs/riferimenti/beta14_1_12_lavori/tappa7_progetto.md`): il server registra in prova i passaggi uno dopo l'altro e li toglie, e manda le cifre che si
 * scriveranno. Una parte per persona che esce, con il suo pannello intero; chi resta obbligato e le teste una volta sola; il cancello raggruppato per persona.
 */
export interface AnteprimaGruppoParte {
  riga_id: number;
  anagrafica_id: number;
  nome: string;
  /** La quota della riga che esce, in percentuale. */
  quota: number | string;
  pertinenze: string[];
  anteprima: AnteprimaPassaggioDati;
}

export interface AnteprimaGruppoDati {
  insieme: true;
  /** L'impronta dei numeri del pannello: la registrazione la rimanda, e il server si ferma se nel frattempo è cambiata. */
  impronta: string;
  riferimento: AnteprimaPassaggioDati['riferimento'];
  anagrafica: AnteprimaPassaggioDati['anagrafica'];
  parti: AnteprimaGruppoParte[];
  /** Il riquadro «In tutto»: quello che arriva a chi entra. `frase` è la frase intera, scritta dal server. */
  totale: {
    quota_che_esce: number | string;
    conguaglio_entrante: number;
    conguaglio_entrante_formattato: string;
    bozze: number;
    frase: string;
  };
  obbligati: AnteprimaPassaggioDati['obbligati'];
  invarianti: AnteprimaPassaggioDati['invarianti'];
  /** Come oggi, quella del primo passaggio. */
  ordinaria: OrdinariaDopoAtto;
  /** Le spese date nel piano a ciascuna persona che esce, una dopo l'altra. */
  spese_assegnate?: SpesaAssegnata[];
  cancello: {
    richiesto: boolean;
    gruppi: { nome: string; motivi: string[] }[];
    informazioni: string[];
    avvisi: string[];
  };
}

/** La risposta dell'anteprima: una persona che esce, o un insieme. */
export type AnteprimaRisposta = AnteprimaPassaggioDati | AnteprimaGruppoDati;

/** Come va, dopo l'atto, la spesa data a una persona nel piano: resta tutta a chi esce, per giorni, passa tutta a chi entra, due importi a mano. */
export type SceltaSpesaAssegnata = 'resta' | 'giorni' | 'passa' | 'a_mano';

/** Le due cifre di una strada, in centesimi e scritte. */
export interface CifreDellaSpesa { uscente: number; entrante: number; uscente_formattato: string; entrante_formattato: string; giorni_uscente?: number; giorni_entrante?: number }

/**
 * Una spesa del riquadro (`SpeseAssegnateNelPassaggio::elenco` con la scelta di adesso): la parte di chi esce, le cifre delle strade calcolate dal server, la
 * cifra che va nella coppia e le frasi di «Cosa cambierà».
 */
export interface SpesaAssegnata {
  riga_fattura_id: number;
  descrizione: string;
  importo: number;
  importo_formattato: string;
  parte: number;
  parte_formattata: string;
  fattura_del: string;
  piano: string;
  uscente: string;
  entrante: string;
  riserva: boolean;
  consigliata: SceltaSpesaAssegnata;
  scelte: Record<'resta' | 'giorni' | 'passa', CifreDellaSpesa>;
  scelta: SceltaSpesaAssegnata;
  nota: string | null;
  nella_coppia: number;
  nella_coppia_formattato: string;
  frasi: string[];
}

/** Ciò che il modulo manda per una spesa: la scelta, i due importi in euro come li scrive l'amministratore (solo a mano) e la nota. */
export interface SceltaSpesaDelModulo { scelta: SceltaSpesaAssegnata; importo_uscente: string; importo_entrante: string; nota: string }

export function eAnteprimaGruppo(d: AnteprimaRisposta | null | undefined): d is AnteprimaGruppoDati {
  return !!d && (d as AnteprimaGruppoDati).insieme === true;
}

/** Le quote (percentuali) sommate al centesimo di punto, in centesimi di punto interi: 33,34 + 33,33 = 6667. */
export function sommaQuoteCentesimi(quote: (number | string)[]): number {
  return quote.reduce<number>((tot, q) => tot + Math.round(Number(q) * 100), 0);
}

/** La somma come la vuole il server (`quota`, con il punto): «100», «66.67». */
export function sommaQuoteComeStringa(quote: (number | string)[]): string {
  return String(sommaQuoteCentesimi(quote) / 100);
}

const RUOLO_COME_DIRITTO: Record<string, string> = {
  proprietario: 'la proprietà piena',
  nuda_proprietario: 'la nuda proprietà',
  usufruttuario: "l'usufrutto",
};

/** «due», «tre», … fino a dieci, poi la cifra: come `AnteprimaPassaggioRequest::quanti()`. */
const QUANTI: Record<number, string> = { 2: 'due', 3: 'tre', 4: 'quattro', 5: 'cinque', 6: 'sei', 7: 'sette', 8: 'otto', 9: 'nove', 10: 'dieci' };

/**
 * Chi esce insieme ha lo stesso ruolo (il server lo ripete). Con ruoli diversi, la frase con la strada, la stessa del server
 * (`AnteprimaPassaggioRequest::controllaLInsieme`): «Chi esce insieme deve avere lo stesso ruolo: Cecilia Angeli ha la proprietà piena, Marta Acciaioli la
 * nuda proprietà. Registra due passaggi, uno per persona.» Senza il genere. `null` se i ruoli sono lo stesso.
 */
export function erroreRuoliDiversi(righe: { nome: string; tipologia: string }[]): string | null {
  if (righe.length < 2 || righe.every((r) => r.tipologia === righe[0].tipologia)) return null;
  const elenco = righe.map((r, i) => `${r.nome} ${i === 0 ? 'ha ' : ''}${RUOLO_COME_DIRITTO[r.tipologia] ?? r.tipologia}`).join(', ');

  return `Chi esce insieme deve avere lo stesso ruolo: ${elenco}. Registra ${QUANTI[righe.length] ?? String(righe.length)} passaggi, uno per persona.`;
}

/** Una riga dello storico «Chi ha avuto questa unità» (`StoricoTitolarita`). */
export interface RigaStorico {
  id: number;
  anagrafica: { id: number | null; nome: string | null; codice_fiscale: string | null };
  tipologia: string;
  diritto: string;
  quota: number | string;
  attivo: boolean;
  data_inizio: string | null;
  data_fine: string | null;
  in_corso: boolean;
  futuro: boolean;
  /** «dal 3 marzo 2019 al 30 aprile 2026», «dal 1 maggio 2026 · in corso». */
  periodo: string;
  /** «7 anni», «8 mesi», «20 giorni». */
  durata: string | null;
  note: string | null;
  /** Chiusa a mano: nessun passaggio l'ha scritta o chiusa, non continua una riga della stessa persona e non è di un erede. Solo allora si corregge da qui. */
  correggibile?: boolean;
  /** La pagina di modifica della riga («Correggi questa riga»), solo se `correggibile`. */
  url_correggi?: string | null;
  /** Per una riga di proprietà a quota 0: i giorni del suo periodo in cui nessuno paga per l'unità; zero altrove. */
  giorni_scoperti?: number;
  subentro: {
    tipo_passaggio: string;
    /** Lo stesso di `PassaggioRegistrato.sottotipo`: la riga si chiama come il suo passaggio (testi T7 della beta.38). */
    sottotipo: 'costituzione' | 'estinzione' | 'riserva_usufrutto' | 'legato' | null;
    decorrenza: string | null;
    estremi_titolo: string | null;
    copia_autentica_il: string | null;
    ruolo_nel_passaggio: 'uscente' | 'entrante' | 'continuazione';
    /** Il PDF del titolo allegato al passaggio, se c'è (solo per l'amministratore). */
    documento_url: string | null;
    /** Compilata se l'amministratore ha rinunciato al conguaglio proposto. */
    nota_conguaglio: string | null;
    /** Decisione 72 (1.11.0-beta.48): nella successione il conguaglio non è stato scritto, con o senza nota. */
    conguaglio_non_scritto?: boolean;
  } | null;
}

/** Una riga di proprietà chiusa a quota 0 che un altro proprietario segue (`RigheAQuotaZero`): nei suoi giorni nessuno paga per l'unità. */
export interface RigaAQuotaZero {
  riga_id: number;
  immobile_id: number;
  unita: string;
  anagrafica_id: number;
  persona: string;
  tipologia: string;
  dal: string | null;
  al: string;
  /** «1 gen 2026 – 15 set 2026». */
  periodo: string;
  giorni: number;
  /** Lo storico dell'unità, dove «Correggi questa riga» apre la modifica. */
  url_storico: string;
}

/** Un passaggio registrato (`subentri`, S6): il vademecum «chi resta obbligato» ricalcolato dai fatti. */
export interface PassaggioRegistrato {
  id: number;
  tipo_passaggio: 'vendita' | 'inizio_locazione' | 'fine_locazione' | 'usufrutto' | string;
  /** Costituzione o estinzione dell'usufrutto; nella vendita, la riserva d'usufrutto (beta.38); nella successione, il legato (beta.44). */
  sottotipo: 'costituzione' | 'estinzione' | 'riserva_usufrutto' | 'legato' | null;
  /** All'estinzione, l'usufrutto si è accresciuto agli altri usufruttuari (1.11.0-beta.44). */
  accrescimento?: boolean;
  /** Nella successione, l'arretrato del defunto come il passaggio l'ha scritto (1.11.0-beta.44). */
  arretrato?: { scelta: 'eredi' | 'defunto' | null; frase: string | null } | null;
  /**
   * Decisione 77 (3), 1.11.0-beta.50: la fermata dopo «Scrivi il conguaglio» (la parte dei giorni dopo l'uscita che il passaggio non ha
   * spostato) e, all'inizio di una locazione, quanto ne resta da regolare; dal registro del passaggio.
   */
  fermate?: string[];
  decorrenza: string | null;
  /** «dal 1 maggio 2026», «dall'8 luglio 2026»: con la preposizione. */
  decorrenza_a_parole: string | null;
  /** Decisione 1113: la data dell'atto in un esercizio che non cambia più, e la frase che la dice con la decorrenza nei conti. */
  data_atto?: string | null;
  frase_atto?: string | null;
  registrato_il: string | null;
  uscente: string | null;
  entrante: string | null;
  estremi_titolo: string | null;
  copia_autentica_il: string | null;
  /** Con l'articolo: «il 20 dicembre 2026», «l'8 luglio 2026». */
  copia_autentica_a_parole: string | null;
  /** Vendita senza copia autentica: la frase «finché non la ricevi» è accesa e si può registrare la data. */
  copia_autentica_attesa: boolean;
  documento_url: string | null;
  pertinenze: string[];
  conguaglio: {
    stato: 'proposto' | 'rinunciato' | 'non_scritto' | 'annullato' | 'nessuno';
    importo: number;
    importo_formattato: string;
    applicato: boolean;
    nota: string | null;
    nota_annullamento: string | null;
    annullato_il: string | null;
    /** Coda 245 (1.11.0-beta.55): alla fine di una locazione con «Non scriverlo», le cifre che le parti si regolano fra loro (dal registro); null altrimenti. */
    fra_le_parti?: string | null;
    /** Con l'arretrato agli eredi il conguaglio da solo non si annulla: coppia e arretrato fanno un conto solo (1.11.0-beta.44). */
    annullabile?: boolean;
    /** Se una successione con l'arretrato agli eredi ha letto la coppia (1.11.0-beta.55): perché non si annulla e la strada, al posto del comando; null altrimenti. */
    motivo?: string | null;
    /**
     * Con più persone che entrano, la riga di ciascuna («€ 316,71 a credito di Anna»); vuoto con una sola (1.11.0-beta.44). Alla fine di
     * una locazione senza un nuovo inquilino anche con una sola: chi paga al posto dell'inquilino (Fase 1-bis della .50, R11).
     */
    per_entrante?: string[];
    /** Decisione 83.2 (1.11.0-beta.50): prima di confermare «Annulla il conguaglio», le fermate dei passaggi dopo su questa coppia. */
    avvisi?: string[];
  };
  /** Le frasi del vademecum, senza imperativi né futuro. */
  obbligati: string[];
  /**
   * Chi paga l'ordinaria dal giorno dell'atto (decisioni 31.5–31.7), dal registro del passaggio; `null` se il passaggio non
   * ne parla (vendita piena, locazione, passaggi anteriori alla beta.41). Con la legge, `voci` sono le voci spostate con i
   * coefficienti di prima e di dopo.
   */
  ordinaria: { scelta: 'usufruttuario' | 'voce'; testo: string; voci: string[] } | null;
  nota: string | null;
  /** «Perché lo registri così», la nota del cancello del passaggio. */
  nota_cancello?: string | null;
  /** 1.11.0-beta.37: un passaggio annullato resta nello storico, annullato. */
  annullato: boolean;
  annullato_il: string | null;
  /** Chi l'ha annullato (decisione 27.4); dal registro se l'utente non c'è più. */
  annullato_da: string | null;
  nota_annullamento: string | null;
  /**
   * La stessa regola del server (`AnnullaPassaggioAction::motivoBlocco`): se no, perché; se sì, che cosa torna come prima
   * (`effetti`, solo ciò che il passaggio ha toccato) e che cosa resta da fare (`avvisi`).
   */
  annullabile: { si: boolean; motivo: string | null; avvisi: string[]; effetti: string[] };
  /**
   * Tappa 7 (decisione 705): se il passaggio è uno di un insieme registrato insieme, la scheda è una sola, con le persone che escono; i campi di sopra restano
   * sul primo per chi non conosce l'insieme. `null` (o assente) per un passaggio da solo.
   */
  insieme?: PassaggioInsieme | null;
}

/** Il passaggio di una persona dentro un insieme: i campi di una voce dello storico che servono a leggerla e a annullarne il conguaglio. */
export interface PassaggioDellInsieme {
  id: number;
  uscente: string | null;
  quota: number | string;
  conguaglio: PassaggioRegistrato['conguaglio'];
  /** Le fermate dopo «Scrivi» della persona: stanno qui, non in cima alla voce (`StoricoTitolarita::voceDellInsieme`). */
  fermate?: string[];
}

export interface PassaggioInsieme {
  passaggi: PassaggioDellInsieme[];
  /**
   * La quota di chi entra dopo tutti i passaggi, in percentuale (`StoricoTitolarita::quotaDiChiEntra`): il terzo fratello che aveva già il 33,33 % ha il
   * 100 %, non la somma delle parti (66,67 %). `null` (o assente, in uno storico di prima) se il server non la sa: allora la somma.
   */
  quota_entrante?: number | null;
}

export interface StoricoTitolaritaDati {
  /** I passaggi registrati (`subentri`); con ripiego alle righe chiuse solo per lo storico pre-beta.31. */
  passaggi: number;
  /** I passaggi annullati, che restano nello storico (Coda 1247). */
  annullati?: number;
  /** Le righe con una data di fine, qualunque ne sia l'origine. */
  periodi_chiusi?: number;
  /** Coda 1247: i giorni fra un titolare e l'altro in cui l'unità non ha nessuno con un diritto reale, con la frase del server. */
  giorni_senza_titolare?: { dal: string; al: string; giorni: number; frase: string }[];
  righe: RigaStorico[];
  gruppi: { diritto: string; righe: RigaStorico[] }[];
  /** I passaggi registrati sull'unità, uno per passaggio, dal più recente (S6). */
  subentri?: PassaggioRegistrato[];
}

/** Le due scelte del riquadro «Il 2025 dell'ordinaria resta a …» (Coda 1008). */
export type SceltaGiorniDellAnnoChiuso = 'restano' | 'pareggia';

/**
 * Coda 1008 (decisioni 1231 (1) e 1352 (3)): la vendita con l'atto in un esercizio approvato o bloccato. La base sono le spese approvate dell'unità nel
 * rendiconto di quell'anno; «Restano» (la proposta) non scrive niente, «Pareggia i giorni» scrive nei saldi dell'in corso una coppia con l'anno chiuso come origine.
 * Le frasi le scrive il server; la nota («Perché», facoltativa) la scrive l'amministratore e va nel registro.
 */
export interface GiorniDellAnnoChiuso {
  scelta: SceltaGiorniDellAnnoChiuso;
  titolo: string;
  /** Il titolo della sezione di «Cosa cambierà»: «I giorni del 2025». */
  titolo_pannello: string;
  importo: number;
  importo_formattato: string;
  spese: number;
  spese_formattate: string;
  atto: string;
  /** `totale_giorni`: i giorni di chi vende in quell'anno, null se diversi per unità; `giorni_dell_anno` quelli dell'anno intero (Coda 1100). */
  esercizi: { id: number; nome: string; stato: string; giorni: number; totale_giorni: number | null; giorni_dell_anno?: number; spese: number; importo: number }[];
  esercizio_in_corso: string | null;
  frase: string;
  etichetta_restano: string;
  frase_restano: string;
  etichetta_pareggia: string;
  frase_pareggia: string;
  titolo_saldi: string;
  origine: string;
  righe: { anagrafica_id: number; nome: string; importo: number; importo_formattato: string; segno: 'credito' | 'debito' }[];
  frase_solo_ordinaria: string;
  frase_cosa_cambia: string;
  nota: string | null;
  /** Il cassetto delle spese una per una (decisione 1352 (3) ampliata): null se le spese non si leggono una per una e la base è la riga del rendiconto. */
  /** Perché le spese una per una non ci sono (note di credito, somma che non torna), quando la cifra è divisa a giorni sul totale. */
  spese_ripiego?: string | null;
  spese_titolo?: string | null;
  spese_frase?: string;
  spese_totale?: number;
  spese_totale_formattato?: string;
  righe_spese?: SpesaDellAnnoChiuso[];
  /** Gli id delle spese messe «alla data», verificati dal server. */
  alla_data?: number[];
}

export interface SpesaDellAnnoChiuso {
  id: number;
  gestione_id: number;
  immobile_id: number;
  conto_id: number;
  voce: string;
  gruppo: string;
  data: string;
  descrizione: string;
  importo: number;
  quota: number;
  quota_formattata: string;
  modo: 'giorni' | 'alla_data';
  di_chi_compra: number;
  di_chi_compra_formattato: string;
  /** «prima dell'atto: di Paola Galli» o «dopo l'atto: di Luca Neri», solo per le spese «alla data». */
  dove: string | null;
}

/** Le due scelte del riquadro «Le spese del 2026 dopo il decesso» (decisione 1146). */
export type SceltaSpeseDopoIlDecesso = 'restano' | 'agli_eredi';

/**
 * Decisioni 1143 e 1146 (1.13.0-beta.2): la successione registrata dopo l'approvazione dell'anno della morte. La cifra è quella che il conguaglio
 * della stessa successione registrata in tempo darebbe agli eredi; «Restano» (la proposta) non scrive niente, «Passano agli eredi» scrive un conguaglio nei
 * saldi dell'esercizio in corso.
 */
export interface SpeseDopoIlDecesso {
  scelta: SceltaSpeseDopoIlDecesso;
  titolo: string;
  importo: number;
  importo_formattato: string;
  dal: string;
  al: string;
  esercizi: { id: number; nome: string; stato: string }[];
  esercizio_in_corso: string | null;
  per_erede: { anagrafica_id: number; nome: string; importo: number; importo_formattato: string }[];
  frase: string;
  etichetta_restano: string;
  frase_restano: string;
  etichetta_agli_eredi: string;
  /** Falso senza un esercizio in corso (decisione 1407: un terminato dopo il decesso e nessun aperto): la scelta è spenta, e la frase dice di aprirlo. */
  agli_eredi_possibile?: boolean;
  frase_agli_eredi: string;
  frase_cosa_cambia: string;
}

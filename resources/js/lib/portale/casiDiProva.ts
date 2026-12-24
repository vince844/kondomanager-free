// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I casi di prova del portale: compone le props delle pagine da `posizione.casi.json`, `casa.casi.json`,
 * `assemblee.casi.json`, `segnalazioni.casi.json` e `profilo.casi.json`, nello stesso modo della rotta di anteprima. Serve ai test; le pagine
 * non lo importano.
 */

import dati from './posizione.casi.json';
import datiDellaCasa from './casa.casi.json';
import datiDelleAssemblee from './assemblee.casi.json';
import datiDelleSegnalazioni from './segnalazioni.casi.json';
import datiDelProfilo from './profilo.casi.json';
import datiDellaBacheca from './bacheca.casi.json';
import type {
    AllegatoDellaComunicazione,
    AnnoDellElenco,
    AvvisoNelProfilo,
    ComeTiRaggiunge,
    ComunicazioneNellaBacheca,
    DiscussioneDellaComunicazione,
    FiltroDellaBacheca,
    GruppoDegliAvvisi,
    LetturaDellaComunicazione,
    PaginaAccesso,
    PaginaAvvisi,
    PaginaBacheca,
    PaginaBenvenuto,
    PaginaComunicazione,
    PaginaProfilo,
    PersonaDelProfilo,
    SceltaDegliAvvisi,
    SchedeDelProfilo,
    SegnalazioneGiaScritta,
    UnitaNelProfilo,
    VoceDegliAvvisi,
    AssembleaInArrivo,
    AssembleaNelPortale,
    CondominoDelegabile,
    ConteggiDelMenu,
    CosaDaFare,
    FiltriDelleSegnalazioni,
    PassiDellaSegnalazione,
    EsitoDelPunto,
    NuovaSegnalazione,
    PaginaAssemblea,
    PaginaAssemblee,
    PaginaCasa,
    PaginaPosizione,
    PaginaSegnalazione,
    PaginaSegnalazioni,
    PalazzoDelPortale,
    PosizioneDelPalazzo,
    PosizioneNellaDashboard,
    PromemoriaDellaRata,
    RataDellaPersona,
    SegnalazioneNellElenco,
    SegnalazioneNelPortale,
} from '@/types/portale';

type Caso = { palazzi: number[]; scelto: number | null };
type Dati = {
    palazzi: Record<string, PalazzoDelPortale>;
    posizioni: Record<string, Omit<PosizioneDelPalazzo, 'palazzo'>>;
    casi: Record<string, Caso>;
};
type PalazzoDellaCasa = Pick<PaginaCasa, 'sottotitolo' | 'anno' | 'ultimo_versamento' | 'rate_grafico' | 'prossima_assemblea' | 'bacheca' | 'segnalazioni' | 'agenda' | 'documenti' | 'linguette'>;
type CasoDellaCasa = { saluto: string; da_fare: CosaDaFare[]; conteggi: ConteggiDelMenu };
type DatiDellaCasa = {
    oggi: string;
    palazzi: Record<string, PalazzoDellaCasa>;
    casi: Record<string, CasoDellaCasa>;
};

type DelegabileDiProva = CondominoDelegabile & { pieno: boolean };
type DatiDelleAssemblee = {
    palazzi: Record<string, { nome: string; in_arrivo: AssembleaInArrivo[]; anni: AnnoDellElenco[]; delegabili: DelegabileDiProva[] }>;
    assemblee: Record<string, { palazzo: number; assemblea: AssembleaNelPortale }>;
};
type DatiDelleSegnalazioni = {
    oggi: string;
    palazzi: Record<string, { nuova: Omit<NuovaSegnalazione, 'manda_url' | 'palazzo'> | null }>;
    segnalazioni: Record<string, { palazzo: number; elenco: SegnalazioneNellElenco; scheda: SegnalazioneNelPortale }>;
};

const DATI = dati as unknown as Dati;
const CASA = datiDellaCasa as unknown as DatiDellaCasa;
const ASSEMBLEE = datiDelleAssemblee as unknown as DatiDelleAssemblee;
const SEGNALAZIONI = datiDelleSegnalazioni as unknown as DatiDelleSegnalazioni;

type CasoDelProfilo = {
    raggiunge: Omit<ComeTiRaggiunge, 'portale' | 'correzione_href'>;
    sicurezza: { due_passaggi: boolean; ultimo_accesso: string | null };
    avvisi: { gruppi: GruppoDegliAvvisi[]; accese: VoceDegliAvvisi[] };
    gia_scritta: SegnalazioneGiaScritta;
    /** Il giorno di una richiesta di eliminare l'account già mandata (decisione 709), o `null`. */
    eliminazione: string | null;
    /** Il giorno in cui la persona ha attivato i due passaggi (compito 8), o `null`. */
    due_passaggi_dal: string | null;
};
type DatiDelProfilo = {
    oggi: string;
    persona: { nome: string; email: string; nel_portale_dal: string };
    voci: Record<GruppoDegliAvvisi, VoceDegliAvvisi[]>;
    essenziale: VoceDegliAvvisi[];
    unita: Record<string, UnitaNelProfilo[]>;
    casi: Record<string, CasoDelProfilo>;
    benvenuto: Pick<PaginaBenvenuto, 'nome_breve' | 'email' | 'scrivi_url' | 'dati'>;
};
const PROFILO = datiDelProfilo as unknown as DatiDelProfilo;

type RigaBachecaBase = Omit<ComunicazioneNellaBacheca, 'da_confermare' | 'nuova' | 'palazzi'>;
type SchedaBachecaBase = {
    comunicazione: PaginaComunicazione['comunicazione'];
    allegati: AllegatoDellaComunicazione[];
    chiedi_presa_visione: boolean;
    destinatari: PaginaComunicazione['destinatari'];
    discussione: DiscussioneDellaComunicazione | null;
};
type VoceBachecaDiProva = {
    palazzi_ids: number[];
    riga: RigaBachecaBase;
    scheda: SchedaBachecaBase;
};
type CasoDellaBacheca = {
    registra_aperture: boolean;
    nuova_href: string | null;
    palazzi: Record<string, number[]>;
    letture: Record<string, LetturaDellaComunicazione>;
};
type DatiDellaBacheca = {
    oggi: string;
    per_pagina: number;
    comunicazioni: Record<string, VoceBachecaDiProva>;
    casi: Record<string, CasoDellaBacheca>;
};
const BACHECA = datiDellaBacheca as unknown as DatiDellaBacheca;

export const NOMI_DEI_CASI = Object.keys(DATI.casi);

/** Una copia dei dati, così un test può cambiarli senza toccare gli altri. */
const copia = <T>(valore: T): T => JSON.parse(JSON.stringify(valore)) as T;

function casoDiProva(nome: string): Caso {
    const caso = DATI.casi[nome];
    if (!caso) {
        throw new Error(`Caso di prova sconosciuto: ${nome}`);
    }

    return caso;
}

export function palazzoDiProva(id: number): PalazzoDelPortale {
    return copia(DATI.palazzi[String(id)]);
}

export function posizioneDiProva(id: number): PosizioneDelPalazzo | null {
    const posizione = DATI.posizioni[String(id)];

    // La linea delle scadenze è quella della Casa dello stesso palazzo: il server le scrive con la stessa funzione.
    return posizione ? { palazzo: palazzoDiProva(id), ...copia(posizione), rate_grafico: copia(CASA.palazzi[String(id)]?.rate_grafico ?? []) } : null;
}

/** I numeri del menu per un caso: sono gli stessi in tutte le pagine del portale. */
export function conteggiDelCaso(nome: string): ConteggiDelMenu {
    casoDiProva(nome);

    return copia(CASA.casi[nome].conteggi);
}

/**
 * Le props di «La mia posizione» per un caso. `scelto` omesso: il palazzo che il caso sceglie di serie; con più
 * palazzi, dalla tappa 14, il primo dell'elenco, come il server. La visione d'insieme c'è quando i palazzi sono più d'uno.
 */
export function paginaDelCaso(nome: string, scelto?: number | null): PaginaPosizione {
    const caso = casoDiProva(nome);
    const id = scelto === undefined ? caso.scelto : scelto;

    return {
        palazzi: caso.palazzi.map(palazzoDiProva),
        scelto: id,
        posizione: id === null ? null : posizioneDiProva(id),
        conteggi: conteggiDelCaso(nome),
    };
}

/** Le righe della Casa per un palazzo di prova (il sottotitolo, il grafico, l'assemblea, la bacheca…). */
export function casaDelPalazzo(id: number): PalazzoDellaCasa {
    const palazzo = CASA.palazzi[String(id)];
    if (!palazzo) {
        throw new Error(`Palazzo di prova senza la Casa: ${id}`);
    }

    return copia(palazzo);
}

/**
 * Le props della Casa per un caso. `scelto` omesso: il primo palazzo del caso. «Da fare per te» è del caso (tutti i
 * palazzi); il resto è del palazzo scelto.
 */
export function casaDelCaso(nome: string, scelto?: number | null): PaginaCasa {
    const caso = casoDiProva(nome);
    const id = scelto === undefined ? (caso.palazzi[0] ?? null) : scelto;
    const casa = CASA.casi[nome];
    const delPalazzo = id === null ? null : casaDelPalazzo(id);

    return {
        saluto: casa.saluto,
        sottotitolo: delPalazzo?.sottotitolo ?? '',
        palazzi: caso.palazzi.map(palazzoDiProva),
        scelto: id,
        da_fare: copia(casa.da_fare),
        situazione: id === null ? null : palazzoDiProva(id),
        anno: delPalazzo?.anno ?? null,
        ultimo_versamento: delPalazzo?.ultimo_versamento ?? null,
        rate_grafico: delPalazzo?.rate_grafico ?? [],
        oggi: CASA.oggi,
        prossima_assemblea: delPalazzo?.prossima_assemblea ?? null,
        bacheca: delPalazzo ? delPalazzo.bacheca : null,
        segnalazioni: delPalazzo ? delPalazzo.segnalazioni : null,
        agenda: delPalazzo ? delPalazzo.agenda : null,
        documenti: delPalazzo ? delPalazzo.documenti : null,
        linguette: delPalazzo ? copia(delPalazzo.linguette) : { bacheca: null, segnalazioni: null, agenda: null, documenti: null },
        conteggi: copia(casa.conteggi),
    };
}

/** La prop `posizione` della dashboard per un caso. */
export function dashboardDelCaso(nome: string): PosizioneNellaDashboard {
    return { palazzi: paginaDelCaso(nome).palazzi };
}

/** Tutte le rate di un palazzo di prova, unità dopo unità. */
export function rateDiProva(palazzo: number): RataDellaPersona[] {
    return (posizioneDiProva(palazzo)?.unita ?? []).flatMap((unita) => unita.rate);
}

/** Una riga di prova per la sua chiave («4-11»: la rata 4 dell'unità 11). */
export function rataDiProva(palazzo: number, riga: string): RataDellaPersona {
    const rata = rateDiProva(palazzo).find((r) => r.id === riga);
    if (!rata) {
        throw new Error(`Riga di prova sconosciuta: ${riga} nel palazzo ${palazzo}`);
    }

    return rata;
}

/** Il promemoria di una riga di prova, o `null` se la riga non ne ha uno. */
export function promemoriaDiProva(palazzo: number, riga: string): PromemoriaDellaRata | null {
    return rataDiProva(palazzo, riga).promemoria;
}

/** I promemoria di prova, una volta sola ciascuno (le righe della stessa rata portano lo stesso). */
export function tuttiIPromemoriaDiProva(): PromemoriaDellaRata[] {
    const visti = new Map<number, PromemoriaDellaRata>();
    for (const id of Object.keys(DATI.posizioni)) {
        for (const rata of rateDiProva(Number(id))) {
            if (rata.promemoria && !visti.has(rata.promemoria.id)) {
                visti.set(rata.promemoria.id, rata.promemoria);
            }
        }
    }

    return [...visti.values()];
}

/** Le cose da fare di un caso che aprono la finestra della rata, con il loro promemoria. */
export function promemoriaDellaCasa(nome: string): { cosa: CosaDaFare; promemoria: PromemoriaDellaRata }[] {
    return casaDelCaso(nome).da_fare.flatMap((cosa) =>
        cosa.azioni.filter((azione) => azione.promemoria !== null).map((azione) => ({ cosa, promemoria: azione.promemoria as PromemoriaDellaRata })),
    );
}

/*
 * Le assemblee (compito 2).
 */

/** Gli id delle assemblee di prova e delle segnalazioni di prova. */
export const ID_DELLE_ASSEMBLEE = Object.keys(ASSEMBLEE.assemblee).map(Number);
export const ID_DELLE_SEGNALAZIONI = Object.keys(SEGNALAZIONI.segnalazioni).map(Number);

/** Le props dell'elenco «Assemblee» per un caso. `scelto` omesso: il primo palazzo del caso. */
export function elencoDelCaso(nome: string, scelto?: number | null): PaginaAssemblee {
    const caso = casoDiProva(nome);
    const id = scelto === undefined ? (caso.palazzi[0] ?? null) : scelto;
    const palazzo = id === null ? null : ASSEMBLEE.palazzi[String(id)];

    return {
        palazzi: caso.palazzi.map(palazzoDiProva),
        scelto: id,
        palazzo: palazzo?.nome ?? null,
        filtri: { filtro: 'tutte', cerca: '', ordine: 'recenti' },
        numeri: {
            in_arrivo: (palazzo?.in_arrivo ?? []).length,
            chiuse: (palazzo?.anni ?? []).reduce((somma, anno) => somma + anno.assemblee.length, 0),
            tutte: (palazzo?.in_arrivo ?? []).length + (palazzo?.anni ?? []).reduce((somma, anno) => somma + anno.assemblee.length, 0),
        },
        in_arrivo: copia(palazzo?.in_arrivo ?? []),
        anni: copia(palazzo?.anni ?? []),
        oggi: CASA.oggi,
        conteggi: conteggiDelCaso(nome),
    };
}

/** Un'assemblea di prova, così com'è nei dati. */
export function assembleaDiProva(id: number): AssembleaNelPortale {
    const voce = ASSEMBLEE.assemblee[String(id)];
    if (!voce) {
        throw new Error(`Assemblea di prova sconosciuta: ${id}`);
    }

    return copia(voce.assemblea);
}

/** Il palazzo di un'assemblea di prova. */
export function palazzoDellAssemblea(id: number): number {
    assembleaDiProva(id);

    return ASSEMBLEE.assemblee[String(id)].palazzo;
}

/**
 * Le props della pagina di un'assemblea. `apriLaDelega`: come quando si arriva da «Dai la delega» di un'altra pagina.
 * `caso`: il caso da cui prendere i numeri del menu.
 */
export function paginaDellAssemblea(id: number, { apriLaDelega = false, caso = 'con_assemblea' }: { apriLaDelega?: boolean; caso?: string } = {}): PaginaAssemblea {
    const palazzo = palazzoDellAssemblea(id);

    return {
        assemblea: assembleaDiProva(id),
        palazzo: ASSEMBLEE.palazzi[String(palazzo)].nome,
        elenco_href: `/user/assemblee?condominio=${palazzo}`,
        apri_la_delega: apriLaDelega,
        oggi: CASA.oggi,
        conteggi: conteggiDelCaso(caso),
    };
}

/** Come risponde la ricerca dei condòmini a cui dare la delega: almeno tre lettere del cognome; solo id, nome e scala. */
export function delegabiliDiProva(assemblea: number, cerca: string): CondominoDelegabile[] {
    const testo = cerca.trim().toLowerCase();
    if (testo.length < 3) {
        return [];
    }

    return ASSEMBLEE.palazzi[String(palazzoDellAssemblea(assemblea))].delegabili
        .filter((c) => c.nome.toLowerCase().split(' ').slice(1).join(' ').startsWith(testo))
        .map(({ id, nome, scala }) => ({ id, nome, scala }));
}

/*
 * Le segnalazioni (compito 5).
 */

/** La voce di una segnalazione di prova: il palazzo, la riga dell'elenco e la scheda. */
function voceDellaSegnalazione(id: number): DatiDelleSegnalazioni['segnalazioni'][string] {
    const voce = SEGNALAZIONI.segnalazioni[String(id)];
    if (!voce) {
        throw new Error(`Segnalazione di prova sconosciuta: ${id}`);
    }

    return voce;
}

/** Il giorno del mondo dei dati di prova: «oggi» della colonna «Aggiornata». */
export const OGGI_DELLE_SEGNALAZIONI = SEGNALAZIONI.oggi;

/** La riga dell'elenco di una segnalazione di prova, così com'è nei dati. */
export function segnalazioneNellElenco(id: number): SegnalazioneNellElenco {
    return copia(voceDellaSegnalazione(id).elenco);
}

/** Il palazzo di una segnalazione di prova. */
export function palazzoDellaSegnalazione(id: number): number {
    return voceDellaSegnalazione(id).palazzo;
}

/** Le props della scheda di una segnalazione di prova. `caso`: il caso da cui prendere i numeri del menu. */
export function paginaDellaSegnalazione(id: number, caso = 'con_assemblea'): PaginaSegnalazione {
    const voce = voceDellaSegnalazione(id);

    return {
        segnalazione: copia(voce.scheda),
        palazzo: DATI.palazzi[String(voce.palazzo)].nome,
        elenco_href: `/user/segnalazioni?condominio=${voce.palazzo}${voce.scheda.tua ? '' : '&scheda=palazzo'}`,
        oggi: SEGNALAZIONI.oggi,
        conteggi: conteggiDelCaso(caso),
    };
}

/** «Nuova segnalazione» per un palazzo: `null` se la persona non ne può fare. */
export function nuovaDelPalazzo(id: number): NuovaSegnalazione | null {
    const nuova = SEGNALAZIONI.palazzi[String(id)]?.nuova ?? null;

    return nuova === null ? null : { manda_url: `/user/segnalazioni?condominio=${id}`, palazzo: DATI.palazzi[String(id)].nome, ...nuova };
}

/**
 * Le props dell'elenco delle segnalazioni per un caso, come le compone l'anteprima: la scheda («tue» o «palazzo»), lo stato
 * (`aperte` = aperte e in lavorazione), la ricerca nel titolo e nella descrizione; dalla più aggiornata. `scelto` omesso: il
 * primo palazzo del caso.
 */
export function elencoDelleSegnalazioni(
    nome: string,
    {
        scelto,
        apriLaNuova = false,
        giaScritta = null,
        ...chiesti
    }: Partial<FiltriDelleSegnalazioni> & { scelto?: number | null; apriLaNuova?: boolean; giaScritta?: SegnalazioneGiaScritta | null } = {},
): PaginaSegnalazioni {
    const caso = casoDiProva(nome);
    const id = scelto === undefined ? (caso.palazzi[0] ?? null) : scelto;
    const filtri: FiltriDelleSegnalazioni = { scheda: 'tue', stato: 'tutte', cerca: '', ordine: 'recenti', ...chiesti };
    const testo = filtri.cerca.trim().toLowerCase();
    const delPalazzo = Object.values(SEGNALAZIONI.segnalazioni).filter(
        (v) => v.palazzo === id && (testo === '' || `${v.scheda.titolo} ${v.scheda.descrizione}`.toLowerCase().includes(testo)),
    );
    const dellaScheda = (scheda: FiltriDelleSegnalazioni['scheda']) =>
        delPalazzo.filter((v) => (scheda === 'tue' ? v.scheda.tua : !v.scheda.tua && v.scheda.chi_la_vede === 'palazzo'));
    // Le caselle della tappa 14: «Aperte» solo le aperte; «Più recenti» per giorno della segnalazione.
    const nellaCasella = (stato: FiltriDelleSegnalazioni['stato'], v: (typeof delPalazzo)[number]) =>
        stato === 'tutte' ||
        (stato === 'aperte' && v.scheda.stato === 'aperta') ||
        (stato === 'in_lavorazione' && v.scheda.stato === 'in_lavorazione') ||
        (stato === 'risolte' && v.scheda.stato === 'chiusa');
    const passiDi = (v: (typeof delPalazzo)[number]): PassiDellaSegnalazione => {
        const tappe = v.scheda.tappe;
        const assemblea = [...tappe].reverse().find((t) => t.tipo === 'portata_in_assemblea' || t.tipo === 'deliberata');

        return {
            presa_in_carico: tappe.find((t) => t.tipo === 'presa_in_carico')?.giorno ?? null,
            chiusa: tappe.find((t) => t.tipo === 'chiusa')?.giorno ?? null,
            assemblea: assemblea ? { punto: Number(assemblea.punto), esito: (assemblea.esito ?? null) as EsitoDelPunto | null } : null,
        };
    };
    const righe = dellaScheda(filtri.scheda)
        .filter((v) => nellaCasella(filtri.stato, v))
        .map((v) => ({ ...copia(v.elenco), passi: passiDi(v) }))
        .sort((a, b) => (filtri.ordine === 'vecchie' ? a.giorno.localeCompare(b.giorno) || a.id - b.id : b.giorno.localeCompare(a.giorno) || b.id - a.id));

    return {
        palazzi: caso.palazzi.map(palazzoDiProva),
        scelto: id,
        palazzo: id === null ? null : DATI.palazzi[String(id)].nome,
        filtri,
        numeri: {
            tue: dellaScheda('tue').length,
            palazzo: dellaScheda('palazzo').length,
            tutte: dellaScheda(filtri.scheda).length,
            aperte: dellaScheda(filtri.scheda).filter((v) => nellaCasella('aperte', v)).length,
            in_lavorazione: dellaScheda(filtri.scheda).filter((v) => nellaCasella('in_lavorazione', v)).length,
            risolte: dellaScheda(filtri.scheda).filter((v) => nellaCasella('risolte', v)).length,
        },
        segnalazioni: righe,
        nuova: id === null ? null : nuovaDelPalazzo(id),
        apri_la_nuova: apriLaNuova,
        gia_scritta: apriLaNuova ? giaScritta : null,
        oggi: SEGNALAZIONI.oggi,
        conteggi: conteggiDelCaso(nome),
    };
}

/*
 * Il profilo, gli avvisi e la pagina di benvenuto (compito 7).
 */

export const OGGI_DEL_PROFILO = PROFILO.oggi;

function casoDelProfilo(nome: string): CasoDelProfilo {
    casoDiProva(nome);

    return PROFILO.casi[nome];
}

/** Le tre schede, come pagine. */
export function schedeDelProfilo(): SchedeDelProfilo {
    return { profilo: '/user/profilo', accesso: '/user/profilo/accesso', avvisi: '/user/profilo/avvisi' };
}

/** La persona in testa alle schede, con tutti i suoi palazzi. */
export function personaDelCaso(nome: string): PersonaDelProfilo {
    return {
        nome: PROFILO.persona.nome,
        palazzi: casoDiProva(nome).palazzi.map((id) => ({ qualifica: DATI.palazzi[String(id)].qualifica, palazzo: DATI.palazzi[String(id)].nome })),
        nel_portale_dal: PROFILO.persona.nel_portale_dal,
    };
}

/** La segnalazione già scritta di «Chiedi una correzione», per un caso. */
export function giaScrittaDelCaso(nome: string): SegnalazioneGiaScritta {
    return copia(casoDelProfilo(nome).gia_scritta);
}

/** Le props di «Il mio profilo» per un caso. */
export function profiloDelCaso(nome: string): PaginaProfilo {
    const caso = casoDiProva(nome);
    const delCaso = casoDelProfilo(nome);
    const conLaNuova = caso.palazzi.find((id) => (SEGNALAZIONI.palazzi[String(id)]?.nuova ?? null) !== null) ?? null;

    return {
        persona: personaDelCaso(nome),
        schede: schedeDelProfilo(),
        raggiunge: {
            ...copia(delCaso.raggiunge),
            portale: PROFILO.persona.email,
            correzione_href: conLaNuova === null ? null : `/user/segnalazioni/create?condominio=${conLaNuova}&correzione=1`,
        },
        casa: caso.palazzi
            .filter((id) => (PROFILO.unita[String(id)] ?? []).length > 0)
            .map((id) => ({ palazzo: palazzoDiProva(id), unita: copia(PROFILO.unita[String(id)]), posizione_href: `/user/posizione?condominio=${id}` })),
        per_entrare: { nome: PROFILO.persona.nome, email: PROFILO.persona.email, salva_url: '/user/profilo' },
        sicurezza: { ...copia(delCaso.sicurezza), due_passaggi_href: '/user/profilo/accesso?attiva=1' },
        eliminazione: {
            manda_url: '/user/profilo/eliminazione',
            chiesta_il: delCaso.eliminazione,
            annulla_url: delCaso.eliminazione === null ? null : '/user/profilo/eliminazione',
        },
        oggi: PROFILO.oggi,
        conteggi: conteggiDelCaso(nome),
    };
}

/** Le props di «Password e accesso» per un caso. */
export function accessoDelCaso(nome: string): PaginaAccesso {
    return {
        persona: personaDelCaso(nome),
        schede: schedeDelProfilo(),
        password_url: '/user/profilo/password',
        minimo: 10,
        due_passaggi: {
            attiva: casoDelProfilo(nome).sicurezza.due_passaggi,
            attiva_dal: casoDelProfilo(nome).due_passaggi_dal,
            codici_rimasti: casoDelProfilo(nome).sicurezza.due_passaggi ? 8 : 0,
            password_recente: false,
            password_url: '/user/profilo/due-passaggi/password',
            prepara_url: '/user/profilo/due-passaggi/prepara',
            conferma_url: '/user/profilo/due-passaggi/conferma',
            codici_url: '/user/profilo/due-passaggi/codici',
            disattiva_url: '/user/profilo/due-passaggi',
        },
        apri_attivazione: false,
        conteggi: conteggiDelCaso(nome),
    };
}

/** La scelta veloce che corrisponde alle voci accese, come la decide il server. */
export function sceltaDelleVoci(voci: ReadonlyArray<AvvisoNelProfilo>): SceltaDegliAvvisi {
    if (voci.every((v) => v.acceso)) {
        return 'tutti';
    }

    if (voci.every((v) => !v.acceso)) {
        return 'nessuno';
    }

    return voci.every((v) => v.acceso === PROFILO.essenziale.includes(v.voce)) ? 'essenziale' : 'su_misura';
}

/** Le props di «Avvisi per email» per un caso; `accese` cambia le voci accese (come dopo un interruttore). */
export function avvisiDelCaso(nome: string, accese?: ReadonlyArray<VoceDegliAvvisi>): PaginaAvvisi {
    const delCaso = casoDelProfilo(nome);
    const sono = accese ?? delCaso.avvisi.accese;
    const gruppi = delCaso.avvisi.gruppi.map((gruppo) => ({
        gruppo,
        voci: PROFILO.voci[gruppo].map((voce) => ({ voce, acceso: sono.includes(voce) })),
    }));

    return {
        persona: personaDelCaso(nome),
        schede: schedeDelProfilo(),
        avvisi: {
            scelta: sceltaDelleVoci(gruppi.flatMap((g) => g.voci)),
            gruppi,
            email: PROFILO.persona.email,
            cambia_url: '/user/profilo/avvisi',
        },
        conteggi: conteggiDelCaso(nome),
    };
}

/** Le voci dell'essenziale (del server: non arrivano al browser). */
export const VOCI_DELL_ESSENZIALE: ReadonlyArray<VoceDegliAvvisi> = PROFILO.essenziale;

/** Le props della pagina di benvenuto. */
export function benvenutoDiProva(): PaginaBenvenuto {
    return {
        ...copia(PROFILO.benvenuto),
        salva_url: '/user/anagrafiche',
        salvati_il: null,
        invito_per: [],
        scollegato_da: [],
        agenda_href: '/user/eventi',
        conteggi: { assemblee: 0, documenti: 0 },
    };
}

/*
 * La Bacheca del portale (compito 4).
 */

export const OGGI_DELLA_BACHECA = BACHECA.oggi;
export const ID_DELLE_COMUNICAZIONI = Object.keys(BACHECA.comunicazioni).map(Number);

function letturaDellaComunicazione(caso: CasoDellaBacheca, id: number): LetturaDellaComunicazione {
    const lettura = caso.letture[String(id)];

    return lettura ? copia(lettura) : { apertura: null, puo_confermare: false, presa_visione: null };
}

function palazziVisibiliDellaComunicazione(voce: VoceBachecaDiProva, palazziDelCaso: number[], scelto: number): string[] {
    const inComune = voce.palazzi_ids.filter((id) => palazziDelCaso.includes(id));
    const effettivi = inComune.length > 0 ? inComune : [scelto];

    return effettivi.map((id) => DATI.palazzi[String(id)].nome);
}

function rigaBachecaPerCaso(
    id: number,
    caso: CasoDellaBacheca,
    palazziDelCaso: number[],
    scelto: number,
): ComunicazioneNellaBacheca {
    const voce = BACHECA.comunicazioni[String(id)];
    if (!voce) {
        throw new Error(`Comunicazione di prova sconosciuta: ${id}`);
    }
    const lettura = letturaDellaComunicazione(caso, id);
    const daConfermare = voce.scheda.chiedi_presa_visione && lettura.puo_confermare && lettura.presa_visione === null;
    const nuova = caso.registra_aperture ? lettura.apertura === null : null;

    return {
        ...copia(voce.riga),
        da_confermare: daConfermare,
        nuova,
        palazzi: palazziVisibiliDellaComunicazione(voce, palazziDelCaso, scelto),
    };
}

/**
 * Le props della Bacheca per un caso, come le compone l'anteprima: in evidenza in testa, poi dalla più recente,
 * dieci per pagina con «Mostra le precedenti», filtri `tutte|da_confermare|nuove` e ricerca su titolo e testo.
 */
export function bachecaDelCaso(
    nome: string,
    {
        condominio,
        filtro: filtroChiesto = 'tutte',
        cerca: cercaChiesta = '',
        pagina = 1,
        priorita = null,
        ordine = 'recenti',
    }: {
        condominio?: number | null;
        filtro?: FiltroDellaBacheca;
        cerca?: string;
        pagina?: number;
        priorita?: PaginaBacheca['priorita'];
        ordine?: PaginaBacheca['ordine'];
    } = {},
): PaginaBacheca {
    const caso = casoDiProva(nome);
    const dellaBacheca = BACHECA.casi[nome];
    const scelto = condominio === undefined ? (caso.palazzi[0] ?? null) : condominio;
    const filtro: FiltroDellaBacheca =
        filtroChiesto === 'nuove' && !dellaBacheca.registra_aperture ? 'tutte' : filtroChiesto;
    const cerca = cercaChiesta.trim();
    const testo = cerca.toLowerCase();

    const idDelPalazzo = scelto === null ? [] : (dellaBacheca.palazzi[String(scelto)] ?? []);
    const tutte: ComunicazioneNellaBacheca[] = idDelPalazzo
        .map((id) => rigaBachecaPerCaso(id, dellaBacheca, caso.palazzi, scelto!))
        .sort((a, b) =>
            Number(b.in_evidenza) - Number(a.in_evidenza) ||
            (ordine === 'vecchie' ? a.giorno.localeCompare(b.giorno) || a.id - b.id : b.giorno.localeCompare(a.giorno) || b.id - a.id),
        );

    const conteggi = {
        tutte: tutte.length,
        da_confermare: tutte.filter((c) => c.da_confermare).length,
        nuove: dellaBacheca.registra_aperture ? tutte.filter((c) => c.nuova === true).length : null,
        urgenti: tutte.filter((c) => c.priorita === 'urgente').length,
    };

    const filtrate = tutte.filter((riga) => {
        if (filtro === 'da_confermare' && !riga.da_confermare) {
            return false;
        }
        if (filtro === 'nuove' && riga.nuova !== true) {
            return false;
        }
        if (priorita !== null && riga.priorita !== priorita) {
            return false;
        }
        if (testo !== '') {
            const scheda = BACHECA.comunicazioni[String(riga.id)].scheda.comunicazione;

            return `${riga.titolo} ${scheda.testo}`.toLowerCase().includes(testo);
        }

        return true;
    });

    const limite = Math.max(1, pagina) * BACHECA.per_pagina;
    const visibili = filtrate.slice(0, limite);
    let precedentiUrl: string | null = null;
    if (filtrate.length > visibili.length) {
        const params = new URLSearchParams();
        if (scelto !== null) {
            params.set('condominio', String(scelto));
        }
        if (filtro !== 'tutte') {
            params.set('filtro', filtro);
        }
        if (cerca !== '') {
            params.set('cerca', cerca);
        }
        params.set('pagina_precedenti', String(Math.max(1, pagina) + 1));
        precedentiUrl = `/user/comunicazioni?${params.toString()}`;
    }

    return {
        palazzi: caso.palazzi.map(palazzoDiProva),
        scelto,
        registra_aperture: dellaBacheca.registra_aperture,
        filtro,
        cerca,
        priorita,
        ordine,
        conteggi,
        comunicazioni: visibili,
        precedenti_url: precedentiUrl,
        avvisi_href: '/user/profilo/avvisi',
        nuova_href: dellaBacheca.nuova_href,
        conteggi_menu: conteggiDelCaso(nome),
    };
}

/** Le props della scheda di una comunicazione per un caso (solo comunicazioni dei palazzi del caso). */
export function comunicazioneDelCaso(nome: string, id: number): PaginaComunicazione {
    const caso = casoDiProva(nome);
    const dellaBacheca = BACHECA.casi[nome];
    const palazzoId = caso.palazzi.find((p) => (dellaBacheca.palazzi[String(p)] ?? []).includes(id));
    if (palazzoId === undefined) {
        throw new Error(`La comunicazione ${id} non appartiene al caso ${nome}`);
    }
    const voce = BACHECA.comunicazioni[String(id)];
    const scheda = copia(voce.scheda);
    const lettura = letturaDellaComunicazione(dellaBacheca, id);
    const palazzi = palazziVisibiliDellaComunicazione(voce, caso.palazzi, palazzoId);
    const nomePalazzo = DATI.palazzi[String(palazzoId)].nome;

    return {
        comunicazione: {
            ...scheda.comunicazione,
            palazzo: nomePalazzo,
        },
        allegati: scheda.allegati,
        chiedi_presa_visione: scheda.chiedi_presa_visione,
        lettura,
        presa_visione_url: scheda.chiedi_presa_visione && lettura.puo_confermare ? `/user/comunicazioni/${id}/presa-visione` : null,
        destinatari: {
            ...scheda.destinatari,
            palazzi,
        },
        registra_aperture: dellaBacheca.registra_aperture,
        discussione: scheda.discussione,
        bacheca_href: `/user/comunicazioni?condominio=${palazzoId}`,
        // I casi sono condòmini senza i permessi in più: «Modifica» non c'è (tappa 16).
        modifica_href: null,
        oggi: BACHECA.oggi,
        conteggi_menu: conteggiDelCaso(nome),
    };
}

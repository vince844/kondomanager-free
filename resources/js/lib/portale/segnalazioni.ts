// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { TONI_PRIORITA_DEL_LAVORO, TONI_STATO_DEL_LAVORO } from '@/lib/cardElenco';
import { type TonoDellaCasa, etichettaInvio } from '@/lib/portale/casa';
import { badge, giornoDelPiede, type BadgeDellaScheda, type PassoDelPiede } from '@/lib/portale/elenco';
import { etichettaNonUscita } from '@/lib/portale/nonAncoraUscito';
import type {
    DoveDellaSegnalazione,
    FiltriDelleSegnalazioni,
    InterventoFissato,
    PrioritaDellaSegnalazione,
    ProssimoPasso,
    SegnalazioneDaMandare,
    SegnalazioneNellElenco,
    StatoDellaSegnalazione,
    TappaDellaSegnalazione,
} from '@/types/portale';

export function tonoDellaPriorita(priorita: PrioritaDellaSegnalazione): TonoDellaCasa | 'critico' {
    switch (priorita) {
        case 'bassa':
            return 'neutro';
        case 'media':
            return 'informazione';
        case 'alta':
            return 'attenzione';
        case 'urgente':
            return 'critico';
    }
}

export function classiDelPallinoPriorita(priorita: PrioritaDellaSegnalazione): string {
    switch (priorita) {
        case 'bassa':
            return 'bg-slate-400 dark:bg-neutral-500';
        case 'media':
            return 'bg-sky-500 dark:bg-sky-400';
        case 'alta':
            return 'bg-amber-500 dark:bg-amber-400';
        case 'urgente':
            return 'bg-rose-500 dark:bg-rose-400';
    }
}

export interface ParametriFiltroSegnalazioni {
    condominio?: number;
    scheda: FiltriDelleSegnalazioni['scheda'];
    stato: FiltriDelleSegnalazioni['stato'];
    cerca?: string;
    ordine?: 'vecchie';
}

function primaMaiuscola(testo: string): string {
    if (!testo) {
        return testo;
    }

    return testo.charAt(0).toUpperCase() + testo.slice(1);
}

export function giornoCorto(giorno: string | null | undefined, oggi: string): string {
    if (!giorno) {
        return '';
    }

    const soloGiorno = giorno.trim().split(' ')[0];
    const parti = soloGiorno.split('-');
    if (parti.length !== 3) {
        return soloGiorno;
    }

    const [anno, mese, g] = parti;
    const annoOggi = oggi.trim().split(' ')[0].split('-')[0];

    return anno === annoOggi ? `${g}/${mese}` : `${g}/${mese}/${anno}`;
}

export function aggiornataIl(giorno: string, oggi: string): string {
    const soloGiorno = giorno.trim().split(' ')[0];
    const soloOggi = oggi.trim().split(' ')[0];

    if (soloGiorno === soloOggi) {
        return trans('portale.segnalazioni.oggi');
    }

    return giornoCorto(giorno, oggi);
}

export function oraBreve(ora: string | null | undefined): string {
    if (!ora) {
        return '';
    }

    const pulita = ora.trim();
    const parti = pulita.split(':');
    if (parti.length < 2) {
        return pulita;
    }

    const oreNumero = Number(parti[0]);
    if (Number.isNaN(oreNumero)) {
        return pulita;
    }

    const ore = String(oreNumero);
    const minuti = parti[1];

    return minuti === '00' ? ore : `${ore}:${minuti}`;
}

export function doveBreve(dove: DoveDellaSegnalazione | null | undefined, altro?: string | null): string {
    if (dove === 'altro') {
        // Con «Altro» il testo scritto da chi segnala («locale caldaia»); senza testo niente (decisione 1601).
        return altro?.trim() ?? '';
    }
    if (!dove) {
        return '';
    }

    return trans(`portale.segnalazioni.dove_breve.${dove}`);
}

export function testoDelSommario(
    riga: Pick<SegnalazioneNellElenco, 'giorno' | 'autore' | 'mittente' | 'dove'> & { dove_altro?: string | null },
    oggi: string,
): string {
    const mittente = riga.autore ?? riga.mittente ?? null;
    const base = mittente
        ? etichettaInvio(mittente, riga.giorno, oggi)
        : trans('portale.segnalazioni.dal', { giorno: giornoCorto(riga.giorno, oggi) });
    const luogo = doveBreve(riga.dove, riga.dove_altro);

    return luogo ? `${base} · ${luogo}` : base;
}

export function testoDelPunto(
    intervento: InterventoFissato | null,
    ultimaTappa: TappaDellaSegnalazione,
    oggi: string,
): string {
    if (intervento) {
        const giorno = giornoCorto(intervento.giorno, oggi);
        const ora = oraBreve(intervento.ora);

        if (intervento.chi) {
            const frase = ora
                ? trans('portale.segnalazioni.punto.intervento_chi', { chi: intervento.chi, giorno, ora })
                : trans('portale.segnalazioni.punto.intervento_chi_senza_ora', { chi: intervento.chi, giorno });

            return primaMaiuscola(frase);
        }

        return ora
            ? trans('portale.segnalazioni.punto.intervento', { giorno, ora })
            : trans('portale.segnalazioni.punto.intervento_senza_ora', { giorno });
    }

    switch (ultimaTappa.tipo) {
        case 'segnalata':
            return trans('portale.segnalazioni.punto.segnalata');
        case 'presa_in_carico':
            return trans('portale.segnalazioni.punto.presa_in_carico');
        case 'lavori_ordinati':
            return trans('portale.segnalazioni.punto.lavori_ordinati', {
                giorno: giornoCorto(ultimaTappa.giorno, oggi),
            });
        case 'chiusa':
            return trans('portale.segnalazioni.punto.chiusa', {
                giorno: giornoCorto(ultimaTappa.giorno, oggi),
            });
        case 'portata_in_assemblea':
            if (ultimaTappa.assemblea) {
                return trans('portale.segnalazioni.punto.portata_in_assemblea', {
                    punto: ultimaTappa.punto ?? '',
                    giorno: giornoCorto(ultimaTappa.assemblea.giorno, oggi),
                });
            }

            return trans('portale.com_e_andata.tappe.portata_in_assemblea', {
                punto: ultimaTappa.punto ?? '',
            });
        case 'deliberata': {
            const esito = ultimaTappa.esito ? trans(`portale.assemblee.esiti_testo.${ultimaTappa.esito}`) : '';

            return trans('portale.segnalazioni.punto.deliberata', {
                giorno: giornoCorto(ultimaTappa.giorno, oggi),
                esito,
            });
        }
    }
}

export function testoDelProssimo(prossimo: ProssimoPasso, oggi: string): string {
    const giorno = giornoCorto(prossimo.giorno, oggi);

    if (prossimo.tipo === 'assemblea') {
        return trans('portale.segnalazioni.scheda.prossimo_assemblea', { giorno });
    }

    const ora = oraBreve(prossimo.ora);

    return ora
        ? trans('portale.segnalazioni.scheda.prossimo_intervento', { giorno, ora })
        : trans('portale.segnalazioni.scheda.prossimo_intervento_senza_ora', { giorno });
}

export function siglaDi(nome: string | null | undefined): string {
    if (!nome) {
        return '';
    }

    return nome
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((parola) => parola.charAt(0).toUpperCase())
        .join('');
}

export function parametriDelFiltro(scelto: number | null, filtri: FiltriDelleSegnalazioni): ParametriFiltroSegnalazioni {
    const parametri: ParametriFiltroSegnalazioni = {
        ...(scelto !== null ? { condominio: scelto } : {}),
        scheda: filtri.scheda,
        stato: filtri.stato,
    };

    const cerca = filtri.cerca.trim();
    if (cerca !== '') {
        parametri.cerca = cerca;
    }
    if (filtri.ordine === 'vecchie') {
        parametri.ordine = 'vecchie';
    }

    return parametri;
}

/** Lo stato come badge nella pagina della segnalazione, con il pallino e i colori dell'elenco e dello studio (decisione 1533). */
export function badgeDelloStato(stato: StatoDellaSegnalazione): BadgeDellaScheda {
    const tono = TONI_STATO_DEL_LAVORO[stato] ?? TONI_STATO_DEL_LAVORO.aperta;

    return { chiave: 'stato', testo: trans(`portale.segnalazioni.stati.${stato}`), classi: tono.classi, pallino: tono.pallino };
}

/** La priorità come badge, con il pallino (decisione 706) e i colori dello studio (decisione 1533). */
export function badgeDellaPriorita(priorita: PrioritaDellaSegnalazione): BadgeDellaScheda {
    return {
        chiave: 'priorita',
        testo: trans(`portale.segnalazioni.priorita.${priorita}`),
        classi: TONI_PRIORITA_DEL_LAVORO[priorita] ?? TONI_PRIORITA_DEL_LAVORO.media,
        pallino: classiDelPallinoPriorita(priorita),
    };
}

/** «Da approvare» o «Non pubblicata» in ambra, per primo, su una tua segnalazione che il condominio non vede ancora; nessuno per le altre. */
export function badgeNonUscita(stato: SegnalazioneNellElenco['non_uscita']): BadgeDellaScheda[] {
    const testo = etichettaNonUscita(stato);

    return testo ? [badge('non_uscita', testo, 'ambra', true)] : [];
}

/**
 * I badge della scheda nell'elenco (tappa 14): lo stato con il pallino (verde aperta, ambra in lavorazione, grigio risolta), la priorità con i
 * colori della card dello studio, poi il luogo come etichetta grigia (scelta 5).
 */
export function badgeDellaSegnalazione(voce: Pick<SegnalazioneNellElenco, 'stato' | 'priorita' | 'dove' | 'dove_altro' | 'non_uscita'>): BadgeDellaScheda[] {
    const stato = TONI_STATO_DEL_LAVORO[voce.stato] ?? TONI_STATO_DEL_LAVORO.aperta;
    const elenco: BadgeDellaScheda[] = [
        ...badgeNonUscita(voce.non_uscita),
        { chiave: 'stato', testo: trans(`portale.segnalazioni.stati.${voce.stato}`), classi: stato.classi, pallino: stato.pallino },
        { chiave: 'priorita', testo: trans(`portale.segnalazioni.priorita.${voce.priorita}`), classi: TONI_PRIORITA_DEL_LAVORO[voce.priorita] ?? TONI_PRIORITA_DEL_LAVORO.media },
    ];
    if (voce.dove) {
        const testo = voce.dove === 'altro' ? voce.dove_altro?.trim() : '';
        const luogo = badge('dove', testo || trans(`portale.segnalazioni.dove.${voce.dove}`), 'etichetta');
        // Il testo libero di «Altro» può arrivare a 60 caratteri: il badge lo tronca con i puntini e il testo intero sta nel `title`.
        elenco.push(testo ? { ...luogo, classi: `${luogo.classi} max-w-[11rem]`, titolo: testo } : luogo);
    }

    return elenco;
}

/**
 * I tre passi del piede (decisione 1488): «Inviata il 17/12» (o «Inviata da Luigi Verdi il 17/12» per quelle del condominio), «Presa in
 * carico», «Risolta», con il loro giorno quando c'è. Una segnalazione presa in carico o chiusa prima delle colonne nuove ha il passo fatto,
 * senza giorno.
 */
export function passiDellaSegnalazione(
    voce: Pick<SegnalazioneNellElenco, 'giorno' | 'stato' | 'autore' | 'passi'>,
    oggi: string,
): PassoDelPiede[] {
    const giorno = giornoDelPiede(voce.giorno, oggi);
    const nome = voce.autore?.trim() || null;
    const presaIl = voce.passi?.presa_in_carico ?? null;
    const chiusaIl = voce.passi?.chiusa ?? null;

    return [
        {
            chiave: 'inviata',
            testo: nome ? trans('portale.segnalazioni.passi.inviata_da', { nome, giorno }) : trans('portale.segnalazioni.passi.inviata', { giorno }),
            nome,
            fatto: true,
        },
        {
            chiave: 'presa_in_carico',
            testo: presaIl
                ? trans('portale.segnalazioni.passi.presa_in_carico_il', { giorno: giornoDelPiede(presaIl, oggi) })
                : trans('portale.segnalazioni.passi.presa_in_carico'),
            fatto: voce.stato !== 'aperta' || presaIl !== null,
        },
        {
            chiave: 'risolta',
            testo:
                voce.stato === 'chiusa' && chiusaIl
                    ? trans('portale.segnalazioni.passi.risolta_il', { giorno: giornoDelPiede(chiusaIl, oggi) })
                    : trans('portale.segnalazioni.passi.risolta'),
            fatto: voce.stato === 'chiusa',
        },
    ];
}

/** Sotto il titolo, quando è passata dall'assemblea (scelta 4): «Approvata, punto 4», o «In assemblea, punto 4» prima del voto. */
export function testoDellAssemblea(voce: Pick<SegnalazioneNellElenco, 'passi'>): string | null {
    const assemblea = voce.passi?.assemblea;
    if (!assemblea) {
        return null;
    }

    return assemblea.esito
        ? trans('portale.segnalazioni.esito_punto', { esito: trans(`portale.assemblee.esiti.${assemblea.esito}`), punto: assemblea.punto })
        : trans('portale.segnalazioni.in_assemblea', { punto: assemblea.punto });
}

/** A destra nel piede: «3 commenti · 2 allegati», o «Nessun commento o allegato». Gli allegati sono foto e PDF: il conto non dice «foto». */
export function numeriDellaSegnalazione(voce: Pick<SegnalazioneNellElenco, 'foto' | 'commenti'>): string[] {
    const numeri = [
        voce.commenti > 0 ? transChoice('portale.segnalazioni.commenti', voce.commenti) : null,
        voce.foto > 0 ? transChoice('portale.segnalazioni.foto', voce.foto) : null,
    ].filter((testo): testo is string => testo !== null);

    return numeri.length > 0 ? numeri : [trans('portale.elenco.nessun_commento')];
}

export function mandaLaSegnalazione(url: string, dati: SegnalazioneDaMandare, opzioni: VisitOptions = {}): void {
    const { allegati, ...senzaAllegati } = dati;
    const haFoto = allegati.length > 0;
    const corpo = haFoto ? { ...senzaAllegati, allegati } : senzaAllegati;

    router.post(url, corpo as never, {
        preserveScroll: true,
        forceFormData: haFoto,
        ...opzioni,
    });
}

export function mandaIlCommento(url: string, corpo: string, opzioni: VisitOptions = {}): void {
    router.post(
        url,
        { corpo: corpo.trim() },
        {
            preserveScroll: true,
            only: ['segnalazione', 'flash'],
            ...opzioni,
        },
    );
}

export function eliminaIlCommento(url: string, opzioni: VisitOptions = {}): void {
    router.delete(url, {
        preserveScroll: true,
        only: ['segnalazione', 'flash'],
        ...opzioni,
    });
}

export function modificaIlCommento(url: string, corpo: string, opzioni: VisitOptions = {}): void {
    router.patch(
        url,
        { corpo: corpo.trim() },
        {
            preserveScroll: true,
            only: ['segnalazione', 'flash'],
            ...opzioni,
        },
    );
}

export function eliminaIlFile(url: string, opzioni: VisitOptions = {}): void {
    router.delete(url, {
        preserveScroll: true,
        only: ['segnalazione', 'flash'],
        ...opzioni,
    });
}

/** Un file scelto che non si può aggiungere: perché pesa troppo o perché non è una foto né un PDF. */
export interface FileRifiutato {
    nome: string;
    motivo: 'peso' | 'formato';
    peso: number;
}

/**
 * I file scelti che si possono mandare e quelli no (Coda 1238), con le stesse regole di chi li riceve. Il caso: Giulia sceglie un PDF da 22 MB, e prima
 * la pagina restava uguale, senza una parola. Così il PDF non parte nemmeno, e le foto scelte insieme si aggiungono lo stesso.
 */
export function divideIFile(file: File[], regole: { limite_byte?: number; formati?: string[] }): { buoni: File[]; rifiutati: FileRifiutato[] } {
    const buoni: File[] = [];
    const rifiutati: FileRifiutato[] = [];
    for (const voce of file) {
        const estensione = voce.name.includes('.') ? voce.name.split('.').pop()!.toLowerCase() : '';
        if (regole.formati && !regole.formati.includes(estensione)) {
            rifiutati.push({ nome: voce.name, motivo: 'formato', peso: voce.size });
        } else if (regole.limite_byte !== undefined && voce.size > regole.limite_byte) {
            rifiutati.push({ nome: voce.name, motivo: 'peso', peso: voce.size });
        } else {
            buoni.push(voce);
        }
    }

    return { buoni, rifiutati };
}

export function aggiungiLeFoto(url: string, file: File[], opzioni: VisitOptions = {}): void {
    router.post(
        url,
        { allegati: file } as never,
        {
            preserveScroll: true,
            forceFormData: true,
            only: ['segnalazione', 'flash'],
            ...opzioni,
        },
    );
}

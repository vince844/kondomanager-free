// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test, vi } from 'vitest';
import { azioneDellaRata, badgeDellaVoce, etichettaDelMese, giornoNellaFrase, gruppiDellAgenda, parametriDellAgenda, testoDellaVoce } from '@/lib/portale/agenda';
import type { VoceDellAgenda } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) =>
        valori ? `${chiave} ${JSON.stringify(valori)}` : chiave,
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
}));

function voceDiProva(parziale: Partial<VoceDellAgenda>): VoceDellAgenda {
    return {
        id: 'ag-1',
        tipo: 'condominio',
        giorno: '2026-11-27',
        mese: '2026-11',
        giorno_numero: '27',
        mese_corto: 'NOV',
        settimana: 'ven',
        titolo: 'Chiusura acqua',
        dettaglio: 'dalle 9 alle 13',
        importo: null,
        stato_rata: null,
        href: null,
        azione: null,
        promemoria: null,
        segnalabile: false,
        orario: '',
        descrizione: '',
        unita: '',
        posizione_href: null,
        calendario_url: null,
        ...parziale,
    };
}

describe('logica pura dell’Agenda', () => {
    test('raggruppa le voci per mese mantenendo l’ordine e mettendo la maiuscola al titolo', () => {
        const gruppi = gruppiDellAgenda([
            voceDiProva({ id: 'a', giorno: '2026-11-27', mese: '2026-11' }),
            voceDiProva({ id: 'b', giorno: '2026-11-30', mese: '2026-11' }),
            voceDiProva({ id: 'c', giorno: '2026-12-15', mese: '2026-12' }),
        ]);

        expect(gruppi.map((g) => g.chiave)).toEqual(['2026-11', '2026-12']);
        expect(gruppi[0].voci.map((v) => v.id)).toEqual(['a', 'b']);
        expect(gruppi[1].voci.map((v) => v.id)).toEqual(['c']);
        expect(etichettaDelMese('2026-11')).toMatch(/^[A-Z]/);
    });

    test('i badge (bozza A): «La tua rata» grigia e lo stato; «Pagata» verde; una data «Il condominio»', () => {
        const testi = (v: Partial<VoceDellAgenda>) => badgeDellaVoce(voceDiProva(v)).map((b) => [b.chiave, b.testo, b.classi.split(' ').find((c) => c.startsWith('bg-'))]);
        expect(testi({})).toEqual([['tipo', 'portale.agenda.categorie.condominio', 'bg-slate-100']]);
        // Un evento scritto da te che aspetta lo studio: il segno in ambra, per primo.
        expect(testi({ non_uscita: 'da_approvare' })).toEqual([
            ['stato', 'portale.agenda.non_uscita.da_approvare', 'bg-amber-50'],
            ['tipo', 'portale.agenda.categorie.condominio', 'bg-slate-100'],
        ]);
        expect(testi({ tipo: 'rata', importo: 31200, stato_rata: 'scaduta' })).toEqual([
            ['tipo', 'portale.agenda.categorie.rata', 'bg-slate-100'],
            ['stato', 'portale.agenda.stati_rata.scaduta', 'bg-red-50'],
        ]);
        expect(testi({ tipo: 'rata', importo: 31200, stato_rata: 'rifiutata' })[1][2]).toBe('bg-amber-50');
        expect(testi({ tipo: 'rata', importo: 31200, stato_rata: 'non_emessa' })[1][2]).toBe('bg-slate-100');
        // Da pagare: solo «La tua rata»; pagata (lo stato manca, l'importo c'è): «Pagata» verde; con le cifre spente nessuno stato.
        expect(testi({ tipo: 'rata', importo: 31200, stato_rata: 'da_pagare' })).toHaveLength(1);
        expect(testi({ tipo: 'rata', importo: 31200, stato_rata: null })[1]).toEqual(['stato', 'portale.agenda.stati_rata.pagata', 'bg-emerald-50']);
        expect(testi({ tipo: 'rata', importo: null, stato_rata: null })).toHaveLength(1);
        // Niente viola: nessun badge dell'agenda lo usa.
        expect(badgeDellaVoce(voceDiProva({ tipo: 'assemblea' }))[0].classi).not.toMatch(/violet|indigo|purple|fuchsia/);
    });

    test('l\'azione della rata (scelta 7): il bonifico se segnalabile, «Segnala di nuovo» se rifiutato, «Come pagare» per le altre da pagare', () => {
        const promemoria = { id: 7 } as VoceDellAgenda['promemoria'];
        const rata = (v: Partial<VoceDellAgenda>) => azioneDellaRata(voceDiProva({ tipo: 'rata', importo: 100, promemoria, posizione_href: '/user/posizione?condominio=6', ...v }));
        expect(rata({ stato_rata: 'da_pagare', segnalabile: true })).toBe('bonifico');
        expect(rata({ stato_rata: 'rifiutata', segnalabile: true })).toBe('segnala_di_nuovo');
        expect(rata({ stato_rata: 'scaduta', segnalabile: false })).toBe('come_pagare');
        expect(rata({ stato_rata: 'in_verifica', segnalabile: false })).toBeNull();
        expect(rata({ stato_rata: 'non_emessa', segnalabile: false })).toBeNull();
        expect(rata({ stato_rata: null, segnalabile: false })).toBeNull();
        expect(rata({ stato_rata: 'scaduta', segnalabile: false, posizione_href: null })).toBeNull();
        expect(azioneDellaRata(voceDiProva({ segnalabile: true, promemoria }))).toBeNull();
    });

    test('il testo sotto il titolo: la descrizione della data, o il dettaglio; della rata il dettaglio', () => {
        expect(testoDellaVoce(voceDiProva({ descrizione: 'Lavaggio delle scale', dettaglio: 'dalle 9' }))).toBe('Lavaggio delle scale');
        expect(testoDellaVoce(voceDiProva({ descrizione: '  ', dettaglio: 'dalle 9' }))).toBe('dalle 9');
        expect(testoDellaVoce(voceDiProva({ tipo: 'rata', descrizione: 'x', dettaglio: 'Interno 1A' }))).toBe('Interno 1A');
    });

    test('compone solo i parametri non di partenza: «Prossimi», «Dalla più vicina», due mesi', () => {
        expect(parametriDellAgenda({ condominio: null, filtro: 'prossimi', cerca: '  ', ordine: 'vicina', mostraTuttiMesi: false })).toEqual({});
        expect(parametriDellAgenda({ condominio: 6, filtro: 'rate', cerca: ' pulizia ', ordine: 'lontana', mostraTuttiMesi: true })).toEqual({
            condominio: 6,
            filtro: 'rate',
            cerca: 'pulizia',
            ordine: 'lontana',
            mesi: 'tutti',
        });
    });
});

describe('giornoNellaFrase: il giorno di «Solo quella di …»', () => {
    test('nelle quattro lingue, senza anno e senza maiuscola forzata, dal giorno della voce o dalla data con l\'ora', () => {
        expect(giornoNellaFrase('2027-01-22', 'it')).toBe('venerdì 22 gennaio');
        expect(giornoNellaFrase('2027-01-22', 'en')).toBe('Friday, January 22');
        expect(giornoNellaFrase('2027-01-22', 'es')).toBe('viernes, 22 de enero');
        expect(giornoNellaFrase('2027-01-22', 'pt')).toBe('sexta-feira, 22 de janeiro');
        // Senza fuso: l'ultimo giorno dell'anno resta quello.
        expect(giornoNellaFrase('2026-12-31 23:30:00', 'it')).toBe('giovedì 31 dicembre');
        expect(giornoNellaFrase('non è una data', 'it')).toBe('non è una data');
    });
});

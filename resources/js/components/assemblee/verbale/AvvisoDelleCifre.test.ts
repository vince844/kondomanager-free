// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le cifre del verbale contate come le conta il server (Code 1402 e 1403): i casi di `tests/Fixtures/verbale/cifre_della_sala.json` sono gli avvisi che
 * `CifreDellaSala` manda davvero (li controlla `CifreDellaSalaInComuneTest`), e qui passano dalla pagina: «Rimetti» cambia quella cifra e nessun'altra, e
 * senza una cifra da rimettere il pulsante non c'è e c'è «Aggiorna le parti segnate». L'ora del cambio della sala è quella del server, «21:20».
 */
import { mount } from '@vue/test-utils';
import { describe, expect, test } from 'vitest';
import casi from '../../../../../tests/Fixtures/verbale/cifre_della_sala.json';
import AvvisoDelleCifre from './AvvisoDelleCifre.vue';
import { rimettiLaCifra } from '@/lib/assemblee/verbale/pagina';
import { blocchi, datiDellaSala, documento, paragrafo, valida, type NodoDelVerbale } from '@/lib/assemblee/verbale/struttura';
import type { CifraCheNonTorna } from '@/types/verbale';

const CHIAVE = 'voto:12';

/** Il verbale con la parte del caso: ogni riga è un paragrafo, i pezzi pari sono in grassetto. Prima e dopo ci sono le stesse cifre, fuori dalla parte. */
function verbaleCon(righe: string[][], cifra: string | null): NodoDelVerbale {
    const parte: NodoDelVerbale = { type: 'datiDellaSala', attrs: { chiave: CHIAVE, originale: '' }, content: righe.map((pezzi) => ({ type: 'paragraph',
        content: pezzi.map((text, i) => (i % 2 ? { type: 'text', text, marks: [{ type: 'bold' }] } : { type: 'text', text })) })) as NodoDelVerbale[] };
    return documento([paragrafo(`Prima ${cifra}.`), datiDellaSala('voto:11', [`Un altro punto: ${cifra}.`]), parte, paragrafo(`Dopo ${cifra}.`)]);
}
const cifraDa = (a: { occorrenza: number; nel_testo: string | null; adesso: string | null; rimetti: string | null }): CifraCheNonTorna => ({ chiave: CHIAVE, punto: 4,
    votazione_id: 12, frase: `Nel punto 4 il verbale dice «${a.nel_testo ?? '—'}», i voti registrati dicono ${a.adesso ?? '—'}.`, vai_al_voto: 'Vai al voto del punto 4', ...a });
const avviso = (props: Record<string, unknown>) => mount(AvvisoDelleCifre, { props: { cifre: [], salaCambiata: null, puoGestire: true, urlDellaSala: '/sala', ...props } });

describe('«Rimetti» conta le cifre come il server', () => {
    test.each(casi.casi.filter((c) => c.avviso?.rimetti))('$nome', (caso) => {
        const prima = verbaleCon(caso.nel_verbale, caso.avviso!.nel_testo);
        const dopo = rimettiLaCifra(prima, cifraDa(caso.avviso!));
        expect(blocchi(dopo)[CHIAVE]).toBe(caso.dopo);
        // Il resto del verbale non cambia, e il testo che esce si salva.
        expect(dopo.content!.filter((n) => n.attrs?.chiave !== CHIAVE)).toEqual(prima.content!.filter((n) => n.attrs?.chiave !== CHIAVE));
        expect(valida(dopo).ok).toBe(true);
        const w = avviso({ cifre: [cifraDa(caso.avviso!)] });
        expect(w.get('[data-testid="rimetti"]').text()).toBe(caso.avviso!.rimetti);
        expect(w.find('[data-testid="aggiorna-le-parti"]').exists()).toBe(false);
    });

    test.each(casi.casi.filter((c) => c.avviso && !c.avviso.rimetti))('$nome', async (caso) => {
        const prima = verbaleCon(caso.nel_verbale, caso.avviso!.nel_testo);
        expect(rimettiLaCifra(prima, cifraDa(caso.avviso!))).toBe(prima);
        const w = avviso({ cifre: [cifraDa(caso.avviso!)] });
        expect(w.find('[data-testid="rimetti"]').exists()).toBe(false);
        expect(w.text()).toContain('«Aggiorna le parti segnate» rifà la parte con i dati della sala');
        expect(w.text()).not.toMatch(/null|rimetti la cifra/);
        await w.get('[data-testid="aggiorna-le-parti"]').trigger('click');
        expect(w.emitted('aggiorna')).toHaveLength(1);
        expect(w.emitted('rimetti')).toBeUndefined();
    });

    test('la cifra non è più quella dell\'avviso, o la parte non c\'è: il verbale resta lo stesso, non una copia', () => {
        const doc = verbaleCon([['Favorevoli 506,40.']], '496,40');
        const c = cifraDa({ occorrenza: 0, nel_testo: '496,40', adesso: '506,40', rimetti: 'Rimetti 506,40' });
        expect(rimettiLaCifra(doc, c)).toBe(doc);
        expect(rimettiLaCifra(verbaleCon([['Favorevoli 496,40.']], '1'), { ...c, chiave: 'voto:99' })).toEqual(verbaleCon([['Favorevoli 496,40.']], '1'));
    });

    test('la parte copiata due volte nel testo: il server legge l\'ultima, e «Rimetti» cambia quella', () => {
        const parte = (t: string) => ({ ...datiDellaSala(CHIAVE, [t]) });
        const doc = documento([parte('Favorevoli 506,40.'), parte('Favorevoli 496,40.')]);
        const dopo = rimettiLaCifra(doc, cifraDa({ occorrenza: 0, nel_testo: '496,40', adesso: '506,40', rimetti: 'Rimetti 506,40' }));
        expect(JSON.stringify(dopo.content)).not.toContain('"text":"Favorevoli 496,40."');
        expect(dopo.content![0]).toBe(doc.content![0]);
    });
});

describe('l\'avviso si disegna sempre', () => {
    test('«I dati della sala sono cambiati alle 21:20», con l\'ora com\'è nel server, e anche senza un\'ora', async () => {
        const w = avviso({ salaCambiata: casi.sala_cambiata });
        expect(w.get('[data-testid="sala-cambiata"]').text()).toContain('I dati della sala sono cambiati alle 21:20: aggiorna le parti segnate.');
        await w.get('[data-testid="aggiorna-le-parti"]').trigger('click');
        expect(w.emitted('aggiorna')).toHaveLength(1);
        expect(avviso({ salaCambiata: { alle: null } }).text()).toContain('I dati della sala sono cambiati: aggiorna le parti segnate.');
    });

    test('la sala è cambiata e una cifra non torna: non dice che l\'ha cambiata chi legge, e «Aggiorna le parti segnate» c\'è una volta sola', () => {
        const w = avviso({ salaCambiata: casi.sala_cambiata, cifre: [cifraDa({ occorrenza: 1, nel_testo: '12', adesso: '506,40', rimetti: null })] });
        expect(w.text()).not.toContain('Hai cambiato una cifra');
        expect(w.get('[data-testid="cifra-che-non-torna"]').text()).toContain('Una cifra del verbale non torna con i dati della sala.');
        expect(w.findAll('[data-testid="aggiorna-le-parti"]')).toHaveLength(1);
    });

    test('manca una parte dei voti: lo dice, con «Aggiorna le parti segnate» e senza «Vai al voto»', async () => {
        const w = avviso({ cifre: [{ chiave: CHIAVE, punto: 4, votazione_id: 12, occorrenza: null, nel_testo: null, adesso: null, rimetti: null, vai_al_voto: null,
            frase: 'Nel punto 4 manca la parte con i voti: «Aggiorna le parti segnate» la rimette.' }] });
        expect(w.text()).toContain('Manca una parte dei dati della sala.');
        expect(w.text()).not.toMatch(/Hai cambiato una cifra|rimetti la cifra|Vai al voto/);
        expect(w.find('[data-testid="rimetti"]').exists()).toBe(false);
        await w.get('[data-testid="aggiorna-le-parti"]').trigger('click');
        expect(w.emitted('aggiorna')).toHaveLength(1);
    });

    test('una cifra della costituzione: non parla di voti', () => {
        const w = avviso({ cifre: [{ ...cifraDa({ occorrenza: 0, nel_testo: '12', adesso: '11', rimetti: 'Rimetti 11' }), chiave: 'costituzione:2', punto: null, votazione_id: null,
            vai_al_voto: null, frase: 'Nella costituzione il verbale dice «12», la sala dice 11.' }] });
        expect(w.text()).toContain('rimetti la cifra della sala.');
        expect(w.text()).not.toMatch(/correggi il voto|Vai al voto/);
    });

    test('chi legge soltanto vede gli avvisi, senza i pulsanti che scrivono', () => {
        const w = avviso({ puoGestire: false, salaCambiata: casi.sala_cambiata, cifre: [cifraDa({ occorrenza: 0, nel_testo: '4', adesso: '5', rimetti: 'Rimetti 5' }),
            cifraDa({ occorrenza: 1, nel_testo: '4', adesso: null, rimetti: null })] });
        expect(w.findAll('button')).toHaveLength(0);
        expect(w.findAll('[data-testid="cifra-che-non-torna"]')).toHaveLength(2);
        expect(w.text()).toContain('I dati della sala sono cambiati alle 21:20.');
        expect(w.text()).not.toMatch(/Hai cambiato|Aggiorna le parti|aggiorna le parti|rimetti|Si rifanno/);
    });
});

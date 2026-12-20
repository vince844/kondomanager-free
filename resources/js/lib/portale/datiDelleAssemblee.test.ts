// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dati di prova delle assemblee (compito 2): `assemblee.casi.json` è coerente con sé stesso e con la Casa. È una prova
 * del core, verde prima del codice del compito: dice che i dati che le pagine ricevono raccontano una storia sola (la riga
 * dell'elenco e la pagina della stessa assemblea dicono le stesse cose; ogni collegamento della Casa verso un'assemblea o
 * una segnalazione porta a una pagina dell'anteprima).
 */

import { describe, expect, test } from 'vitest';
import casa from './casa.casi.json';
import { ID_DELLE_ASSEMBLEE, ID_DELLE_SEGNALAZIONI, NOMI_DEI_CASI, assembleaDiProva, delegabiliDiProva, elencoDelCaso, paginaDellAssemblea, paginaDellaSegnalazione, palazzoDellAssemblea } from './casiDiProva';

describe('le assemblee', () => {
    test('ce ne sono in ogni stato, con e senza la delega', () => {
        const stati = ID_DELLE_ASSEMBLEE.map((id) => assembleaDiProva(id).stato);
        expect(new Set(stati)).toEqual(new Set(['convocata', 'tenuta', 'chiusa', 'annullata']));
        const deleghe = ID_DELLE_ASSEMBLEE.map((id) => assembleaDiProva(id).delega?.stato ?? null);
        expect(deleghe).toContain('non_data');
        expect(deleghe).toContain('non_accettata');
        expect(ID_DELLE_ASSEMBLEE.some((id) => assembleaDiProva(id).deleghe_ricevute.length > 0)).toBe(true);
    });

    test('ogni stato porta i suoi riquadri, e solo quelli; i passi dicono dov\'è', () => {
        for (const id of ID_DELLE_ASSEMBLEE) {
            const a = assembleaDiProva(id);
            const dopo = a.stato === 'tenuta' || a.stato === 'chiusa';
            expect(a.passi[0].chiave, `${id}: il primo passo`).toBe('convocata');
            expect(a.passi[0].fatto, `${id}: convocata è fatta`).toBe(true);
            expect(a.passi.map((p) => p.chiave), `${id}: i passi`).toEqual(
                a.stato === 'annullata' ? ['convocata', 'annullata'] : a.stato === 'deserta' ? ['convocata', 'deserta'] : ['convocata', 'svolta', 'verbale'],
            );
            expect(a.passi.find((p) => p.chiave === 'svolta')?.fatto ?? false, `${id}: svolta`).toBe(dopo);
            expect(a.passi.find((p) => p.chiave === 'verbale')?.fatto ?? false, `${id}: verbale`).toBe(a.stato === 'chiusa');
            expect(a.verbale !== null, `${id}: il verbale`).toBe(a.stato === 'chiusa');
            expect(a.delibere !== null && a.come_c_eri !== null, `${id}: le delibere e com'eri`).toBe(a.stato === 'chiusa');
            expect(a.tenuta_in !== null, `${id}: tenuta in`).toBe(dopo);
            expect(a.annullata_il !== null, `${id}: annullata il`).toBe(a.stato === 'annullata');
            if (a.stato !== 'convocata') {
                expect(a.delega, `${id}: la delega solo prima`).toBeNull();
                expect(a.deleghe_ricevute, `${id}`).toEqual([]);
            }
            // «Tu»: prima lo stato della delega, dopo com'era dal verbale nel portale; senza verbale niente.
            if (a.stato === 'convocata') {
                expect(a.tu?.come, `${id}`).toBe({ non_data: 'non_data', ricevuta: 'delega', non_accettata: 'non_accettata' }[a.delega!.stato]);
            } else {
                expect(a.tu === null, `${id}`).toBe(a.stato !== 'chiusa');
            }
        }
    });

    test('le delibere sono i punti dell\'ordine del giorno, con gli stessi titoli; com\'eri torna con il voto', () => {
        for (const id of ID_DELLE_ASSEMBLEE) {
            const a = assembleaDiProva(id);
            if (a.delibere === null) {
                continue;
            }
            expect(a.delibere.map((d) => [d.numero, d.titolo])).toEqual(a.punti.map((p) => [p.numero, p.titolo]));
            const c = a.come_c_eri!;
            expect(c.punti_votati, `${id}: i punti votati`).toBe(a.delibere.filter((d) => d.esito !== 'senza_voto' && d.esito !== 'rinviata').length);
            expect(c.punti_presente, `${id}: a quanti c'era`).toBe(a.delibere.filter((d) => d.voto !== null).length);
            expect(a.tu?.come, `${id}: tu`).toBe(c.presenza);
        }
    });

    test('la riga dell\'elenco e la pagina della stessa assemblea dicono le stesse cose', () => {
        for (const nome of NOMI_DEI_CASI) {
            for (const scelto of elencoDelCaso(nome).palazzi.map((p) => p.id)) {
                const elenco = elencoDelCaso(nome, scelto);
                expect(elenco.numeri.tutte).toBe(elenco.numeri.in_arrivo + elenco.numeri.chiuse);
                for (const x of elenco.in_arrivo) {
                    const a = assembleaDiProva(x.id);
                    expect(palazzoDellAssemblea(x.id)).toBe(scelto);
                    expect([x.tipo, x.giorno, x.punti.length, x.tu, x.passi, x.href]).toEqual([a.tipo, a.giorno, a.punti.length, a.tu, a.passi, `/user/assemblee/${x.id}`]);
                    expect(a.stato).toBe('convocata');
                    expect(x.puo_delegare).toBe(a.delega?.modificabile ?? false);
                    expect(x.delega_href).toBe(x.puo_delegare ? `${x.href}?delega=1` : null);
                }
                for (const anno of elenco.anni) {
                    for (const x of anno.assemblee) {
                        const a = assembleaDiProva(x.id);
                        expect(palazzoDellAssemblea(x.id)).toBe(scelto);
                        expect(x.giorno.slice(0, 4)).toBe(anno.anno);
                        expect([x.tipo, x.stato, x.giorno, x.punti, x.tenuta_in, x.passi]).toEqual([a.tipo, a.stato, a.giorno, a.punti.length, a.tenuta_in, a.passi]);
                        expect(x.tu, `${x.id}`).toEqual(a.stato === 'chiusa' ? a.tu : null);
                    }
                }
            }
        }
    });

    test('la pagina dell\'assemblea ha il nome del palazzo e l\'elenco del suo palazzo', () => {
        const pagina = paginaDellAssemblea(990801);
        expect(pagina.palazzo).toBe('Condominio Via Roma 12');
        expect(pagina.elenco_href).toBe('/user/assemblee?condominio=6');
        expect(pagina.apri_la_delega).toBe(false);
        expect(paginaDellAssemblea(990801, { apriLaDelega: true }).apri_la_delega).toBe(true);
    });

    test('la ricerca dei condòmini restituisce id, nome e scala dopo tre lettere del cognome, mai «pieno»', () => {
        expect(delegabiliDiProva(990801, 'Bi')).toEqual([]);
        expect(delegabiliDiProva(990801, 'Bian')).toEqual([
            { id: 990861, nome: 'Lucia Bianchi', scala: 'scala A' },
            { id: 990862, nome: 'Paolo Bianco', scala: 'scala B' },
        ]);
        expect(delegabiliDiProva(990801, 'esp').map((c) => c.nome)).toEqual(['Giulia Esposito']);
    });
});

describe('le segnalazioni', () => {
    test('una segnalazione portata in assemblea porta a un\'assemblea che ha quel punto, nato da lei', () => {
        for (const id of ID_DELLE_SEGNALAZIONI) {
            const { segnalazione } = paginaDellaSegnalazione(id);
            for (const t of segnalazione.tappe.filter((x) => x.tipo === 'portata_in_assemblea')) {
                const idAssemblea = Number(t.assemblea!.href.split('/').pop());
                const punto = assembleaDiProva(idAssemblea).punti.find((p) => p.numero === t.punto)!;
                expect(punto.segnalazione?.id, `${id}`).toBe(id);
                expect(punto.segnalazione?.titolo).toBe(segnalazione.titolo);
            }
            expect(segnalazione.tappe[0].tipo).toBe('segnalata');
            expect(segnalazione.tappe.map((t) => t.giorno)).toEqual([...segnalazione.tappe.map((t) => t.giorno)].sort());
        }
    });

    test('c\'è una segnalazione con tutta la strada, fino ai lavori ordinati e alla chiusura', () => {
        const tipi = paginaDellaSegnalazione(990936).segnalazione.tappe.map((t) => t.tipo);
        expect(tipi).toEqual(['segnalata', 'presa_in_carico', 'portata_in_assemblea', 'deliberata', 'lavori_ordinati', 'chiusa']);
    });
});

describe('i collegamenti della Casa', () => {
    test('ogni collegamento della Casa a un\'assemblea o a una segnalazione porta a una pagina dell\'anteprima', () => {
        const testo = JSON.stringify(casa);
        const assemblee = [...testo.matchAll(/"\/user\/assemblee\/(\d+)(\?delega=1)?"/g)].map((m) => Number(m[1]));
        const segnalazioni = [...testo.matchAll(/"\/user\/segnalazioni\/(\d+)"/g)].map((m) => Number(m[1]));
        expect(assemblee.length).toBeGreaterThan(0);
        for (const id of assemblee) {
            expect(ID_DELLE_ASSEMBLEE, `assemblea ${id}`).toContain(id);
        }
        for (const id of segnalazioni) {
            expect(ID_DELLE_SEGNALAZIONI, `segnalazione ${id}`).toContain(id);
        }
        expect(testo).not.toMatch(/\/verbale"/);
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dati di prova delle segnalazioni (compito 5) sono coerenti: la riga dell'elenco dice le stesse cose della scheda, la
 * strada è in ordine, le segnalazioni degli altri non portano niente di privato, e i casi che le pagine devono mostrare ci
 * sono tutti. È una prova del core, verde prima del codice del compito.
 */

import { describe, expect, test } from 'vitest';
import datiDellaCasa from './casa.casi.json';
import datiDelleSegnalazioni from './segnalazioni.casi.json';
import { elencoDelleSegnalazioni, ID_DELLE_SEGNALAZIONI, nuovaDelPalazzo, paginaDellaSegnalazione, segnalazioneNellElenco } from './casiDiProva';
import type { SegnalazioneNelPortale } from '@/types/portale';

const DOVE = ['ingresso', 'scale', 'ascensore', 'cortile', 'tetto_facciata', 'box_cantine', 'casa_mia', 'altro'];
const schede = (): SegnalazioneNelPortale[] => ID_DELLE_SEGNALAZIONI.map((id) => paginaDellaSegnalazione(id).segnalazione);

describe('la riga e la scheda', () => {
    test('la riga dell\'elenco dice le stesse cose della scheda', () => {
        for (const id of ID_DELLE_SEGNALAZIONI) {
            const riga = segnalazioneNellElenco(id);
            const s = paginaDellaSegnalazione(id).segnalazione;
            expect(riga, `${id}`).toMatchObject({ id, titolo: s.titolo, stato: s.stato, priorita: s.priorita, giorno: s.giorno, dove: s.dove, autore: s.autore, href: `/user/segnalazioni/${id}` });
            expect(riga.foto, `${id}`).toBe(s.foto.length);
            expect(riga.commenti, `${id}`).toBe((s.commenti?.elenco ?? []).filter((c) => !c.in_attesa).length);
            expect(riga.ultima_tappa, `${id}`).toEqual(s.tappe[s.tappe.length - 1]);
            expect(riga.aggiornata >= riga.giorno, `${id}`).toBe(true);
        }
    });

    test('la strada parte da «segnalata», in ordine di giorno; lo stato segue la strada', () => {
        for (const s of schede()) {
            expect(s.tappe[0].tipo, `${s.id}`).toBe('segnalata');
            expect(s.tappe[0].giorno).toBe(s.giorno);
            expect(s.tappe.map((t) => t.giorno)).toEqual([...s.tappe.map((t) => t.giorno)].sort());
            expect(s.stato === 'chiusa', `${s.id}`).toBe(s.tappe[s.tappe.length - 1].tipo === 'chiusa');
        }
    });

    test('il prossimo passo segue l\'assemblea in arrivo o l\'intervento fissato', () => {
        for (const id of ID_DELLE_SEGNALAZIONI) {
            const s = paginaDellaSegnalazione(id).segnalazione;
            const intervento = segnalazioneNellElenco(id).intervento;
            if (intervento !== null) {
                expect(s.prossimo, `${id}`).toEqual({ tipo: 'intervento', giorno: intervento.giorno, ora: intervento.ora });
            } else if (s.prossimo !== null) {
                const portata = s.tappe.find((t) => t.tipo === 'portata_in_assemblea');
                expect(s.prossimo, `${id}`).toEqual({ tipo: 'assemblea', giorno: portata?.assemblea?.giorno, ora: null });
            }
        }
    });

    test('le foto: «Aggiungi una foto» solo sulle aperte, con le rimaste fino al massimo del palazzo', () => {
        for (const id of ID_DELLE_SEGNALAZIONI) {
            const { segnalazione: s } = paginaDellaSegnalazione(id);
            if (s.stato === 'chiusa') {
                expect(s.aggiungi_foto, `${id}`).toBeNull();
            }
            if (s.aggiungi_foto !== null) {
                expect(s.aggiungi_foto.carica_url).toBe(`/user/segnalazioni/${id}/allegati`);
                expect(s.aggiungi_foto.rimaste).toBeGreaterThan(0);
            }
            for (const f of s.foto) {
                expect(f.tipo === 'pdf', `${id}`).toBe(f.anteprima_url === null);
                expect(f.in_attesa && !f.tua, `${id}: una foto in attesa è solo della persona`).toBe(false);
                // Giro di correzioni 1: «Elimina» solo sui tuoi file; il giorno in cui è stato caricato, non prima della segnalazione.
                expect(f.elimina_url !== null, `${f.id}`).toBe(f.tua);
                expect(f.caricata_il >= s.giorno, `${f.id}`).toBe(true);
                expect(f.tua && !s.tua, `${f.id}: nelle segnalazioni degli altri i file non sono tuoi`).toBe(false);
            }
            if (s.aggiungi_foto !== null) {
                expect(s.aggiungi_foto.limite).toBe('10 MB');
            }
        }
    });
});

describe('le persone', () => {
    test('le tue senza l\'autore; quelle degli altri solo se le vede tutto il palazzo', () => {
        for (const s of schede()) {
            if (s.tua) {
                expect(s.autore, `${s.id}`).toBeNull();
            } else {
                expect(s.chi_la_vede, `${s.id}`).toBe('palazzo');
            }
            expect(DOVE.includes(s.dove ?? 'altro'), `${s.id}`).toBe(true);
        }
    });

    test('i commenti: lo studio senza nome; «Elimina» e «in attesa» solo sui tuoi', () => {
        for (const s of schede()) {
            for (const c of s.commenti?.elenco ?? []) {
                if (c.dallo_studio) {
                    expect(c.autore, `${c.id}`).toBeNull();
                    expect(c.scala).toBeNull();
                } else {
                    expect(c.autore, `${c.id}`).not.toBeNull();
                }
                expect(c.elimina_url !== null, `${c.id}`).toBe(c.tuo);
                expect(c.modifica_url !== null, `${c.id}: «Modifica» solo sui tuoi, con il permesso`).toBe(c.tuo);
                expect(c.in_attesa && !c.tuo, `${c.id}`).toBe(false);
            }
            expect(s.commenti?.chiusi === true && s.commenti.manda_url !== null, `${s.id}`).toBe(false);
        }
    });
});

describe('i casi che le pagine devono mostrare', () => {
    test('ci sono tutti', () => {
        const tutte = schede();
        const righe = ID_DELLE_SEGNALAZIONI.map(segnalazioneNellElenco);
        expect(new Set(tutte.map((s) => s.stato))).toEqual(new Set(['aperta', 'in_lavorazione', 'chiusa']));
        expect(new Set(tutte.map((s) => s.chi_la_vede))).toEqual(new Set(['palazzo', 'palazzo_dopo', 'studio']));
        expect(new Set(tutte.map((s) => s.priorita))).toEqual(new Set(['bassa', 'media', 'alta', 'urgente']));
        expect(righe.some((r) => r.intervento?.ora !== null && r.intervento?.chi)).toBe(true);
        expect(righe.some((r) => r.intervento !== null && r.intervento.ora === null)).toBe(true);
        expect(tutte.some((s) => !s.tua && s.autore === null)).toBe(true);
        expect(tutte.some((s) => s.commenti?.chiusi)).toBe(true);
        expect(tutte.some((s) => s.commenti?.moderati && s.commenti.elenco.some((c) => c.in_attesa))).toBe(true);
        expect(tutte.some((s) => s.foto.some((f) => f.in_attesa))).toBe(true);
        expect(tutte.some((s) => s.foto.some((f) => f.tipo === 'pdf'))).toBe(true);
        expect(tutte.some((s) => s.foto.some((f) => f.tipo === 'pdf' && f.tua))).toBe(true);
        expect(tutte.some((s) => s.seguita_da !== null)).toBe(true);
        expect(tutte.some((s) => s.dove === null)).toBe(true);
        expect(tutte.some((s) => s.descrizione.includes('\n'))).toBe(true);
        expect(tutte.some((s) => s.tappe.some((t) => t.tipo === 'deliberata'))).toBe(true);
    });

    test('l\'elenco di Via Roma 12 (tappa 14): «Le tue», tutte, dal giorno più recente; le caselle; i passi; la finestra', () => {
        const pagina = elencoDelleSegnalazioni('con_assemblea');
        expect(pagina.filtri).toEqual({ scheda: 'tue', stato: 'tutte', cerca: '', ordine: 'recenti' });
        expect(pagina.segnalazioni.map((s) => s.id)).toEqual([990937, 990935, 990934, 990933, 990936]);
        expect(pagina.numeri).toEqual({ tue: 5, palazzo: 4, tutte: 5, aperte: 1, in_lavorazione: 2, risolte: 2 });
        expect(elencoDelleSegnalazioni('con_assemblea', { stato: 'aperte' }).segnalazioni.map((s) => s.id)).toEqual([990937]);
        expect(elencoDelleSegnalazioni('con_assemblea', { ordine: 'vecchie' }).segnalazioni.map((s) => s.id)).toEqual([990936, 990933, 990934, 990935, 990937]);
        // I passi vengono da «Com'è andata»: la presa in carico, la chiusura, l'ultimo punto d'assemblea.
        expect(pagina.segnalazioni.find((s) => s.id === 990936)?.passi).toEqual({ presa_in_carico: '2026-02-12', chiusa: '2026-04-20', assemblea: { punto: 3, esito: 'approvata' } });
        expect(pagina.segnalazioni.find((s) => s.id === 990937)?.passi).toEqual({ presa_in_carico: null, chiusa: null, assemblea: null });
        expect(pagina.nuova).toEqual({ manda_url: '/user/segnalazioni?condominio=6', palazzo: 'Condominio Via Roma 12', massimo_foto: 5, approvazione: true });
        expect(elencoDelleSegnalazioni('con_assemblea', { scheda: 'palazzo', stato: 'tutte' }).segnalazioni.map((s) => s.id)).toEqual([990941, 990938, 990939, 990940]);
        expect(elencoDelleSegnalazioni('con_assemblea', { stato: 'tutte', cerca: 'CANCELLO' }).segnalazioni.map((s) => s.id)).toEqual([990936]);
        expect(nuovaDelPalazzo(3)).toBeNull();
        expect(elencoDelleSegnalazioni('tutti').segnalazioni).toEqual([]);
    });

    test('le segnalazioni della Casa ci sono, con lo stesso titolo e lo stesso stato', () => {
        const palazzi = (datiDellaCasa as { palazzi: Record<string, { segnalazioni: { id: number; titolo: string; stato: string }[] | null }> }).palazzi;
        for (const palazzo of Object.values(palazzi)) {
            for (const voce of palazzo.segnalazioni ?? []) {
                const s = paginaDellaSegnalazione(voce.id).segnalazione;
                expect(s.titolo, `${voce.id}`).toBe(voce.titolo);
                expect(s.stato, `${voce.id}`).toBe(voce.stato);
            }
        }
        expect((datiDelleSegnalazioni as { oggi: string }).oggi).toBe('2026-11-22');
    });
});

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il profilo (compito 7, fase 1): le regole di `resources/js/lib/portale/profilo.ts`. Funzioni pure che compongono le frasi
 * della persona, dell'ultimo accesso, dei mezzi, del piede della casa e degli avvisi, più le sei richieste: «Salva» del nome e
 * dell'email, «Cambia la password», un interruttore o una scelta veloce degli avvisi, la richiesta di eliminare l'account e il
 * suo annullamento (giro di correzioni 1, decisione 709: non si elimina più subito), «Salva i miei dati». Le richieste vanno agli
 * indirizzi ricevuti nei dati, con il `router` di Inertia.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { router } from '@inertiajs/core';
import { avvisiDelCaso, palazzoDiProva, personaDelCaso } from '@/lib/portale/casiDiProva';
import { useCurrencyFormatter } from '@/composables/useCurrencyFormatter';
import type { PalazzoDelPortale } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
}));

const {
    annullaLaRichiesta,
    badgeDelMezzo,
    cambiaGliAvvisi,
    cambiaLaPassword,
    classiDellInterruttore,
    classiDellaBarra,
    chiediDiEliminare,
    larghezzaDellaBarra,
    meseEAnno,
    oraSenzaZero,
    piedeDellaCasa,
    quantiAccesi,
    salvaIMieiDati,
    salvaPerEntrare,
    sottotitoloDellaPersona,
    testoDellUltimoAccesso,
} = await import('./profilo');

const { euro } = useCurrencyFormatter();
const OGGI = '2026-11-22';
const DAL = 'portale.persona.dal {"mese":"portale.persona.mesi.marzo 2025"}';

describe('la persona', () => {
    test('il mese e l\'anno: il nome del mese tradotto, poi l\'anno', () => {
        expect(meseEAnno('2025-03-14')).toBe('portale.persona.mesi.marzo 2025');
        expect(meseEAnno('2026-01-31')).toBe('portale.persona.mesi.gennaio 2026');
        expect(meseEAnno('2026-12-01')).toBe('portale.persona.mesi.dicembre 2026');
    });

    test('la riga sotto il nome: ogni palazzo con la qualifica, poi da quando è nel portale, separati da « · »', () => {
        expect(sottotitoloDellaPersona(personaDelCaso('con_assemblea'))).toBe(
            `portale.persona.nel_palazzo {"qualifica":"Proprietario","palazzo":"Condominio Via Roma 12"} · ${DAL}`,
        );
        expect(sottotitoloDellaPersona(personaDelCaso('due_palazzi'))).toBe(
            'portale.persona.nel_palazzo {"qualifica":"Proprietario","palazzo":"Condominio dei Tigli"} · '
                + `portale.persona.nel_palazzo {"qualifica":"Inquilino","palazzo":"Condominio delle Magnolie"} · ${DAL}`,
        );
        // Senza la qualifica, il solo nome del palazzo.
        expect(sottotitoloDellaPersona(personaDelCaso('senza_piano'))).toBe(`Condominio dei Pini · ${DAL}`);
    });

    test('senza palazzi resta «Nel portale dal …», con la prima lettera maiuscola', () => {
        expect(sottotitoloDellaPersona({ ...personaDelCaso('con_assemblea'), palazzi: [] })).toBe(`P${DAL.slice(1)}`);
    });
});

describe('l\'ultimo accesso', () => {
    test('l\'ora senza lo zero davanti, i minuti sempre', () => {
        expect(oraSenzaZero('09:05')).toBe('9:05');
        expect(oraSenzaZero('18:12')).toBe('18:12');
        expect(oraSenzaZero('00:30')).toBe('0:30');
    });

    test('oggi, un altro giorno dell\'anno, un altro anno; niente se non è registrato', () => {
        expect(testoDellUltimoAccesso('2026-11-22 18:12', OGGI)).toBe('portale.persona.sicurezza.oggi_alle {"ora":"18:12"}');
        expect(testoDellUltimoAccesso('2026-11-20 09:05', OGGI)).toBe('portale.persona.sicurezza.il_alle {"giorno":"20/11","ora":"9:05"}');
        expect(testoDellUltimoAccesso('2025-12-30 21:40', OGGI)).toBe('portale.persona.sicurezza.il_alle {"giorno":"30/12/2025","ora":"21:40"}');
        expect(testoDellUltimoAccesso(null, OGGI)).toBe('');
    });
});

describe('come ti raggiunge lo studio', () => {
    test('il badge del mezzo: la PEC viola, come nella bozza; gli altri grigi', () => {
        expect(badgeDelMezzo('pec')).toEqual({ testo: 'portale.persona.raggiunge.mezzi.pec', tono: 'assemblea' });
        expect(badgeDelMezzo('raccomandata')).toEqual({ testo: 'portale.persona.raggiunge.mezzi.raccomandata', tono: 'neutro' });
        expect(badgeDelMezzo('a_mano')).toEqual({ testo: 'portale.persona.raggiunge.mezzi.a_mano', tono: 'neutro' });
        expect(badgeDelMezzo('fax')).toEqual({ testo: 'portale.persona.raggiunge.mezzi.fax', tono: 'neutro' });
    });
});

describe('la tua casa', () => {
    test('il piede: quanto resta da pagare, ambra, e la prossima rata con il giorno', () => {
        expect(piedeDellaCasa(palazzoDiProva(6), OGGI)).toEqual({
            badge: `portale.persona.casa.da_pagare ${JSON.stringify({ importo: euro(31200) })}`,
            tono: 'attenzione',
            riga: 'portale.persona.casa.prossima {"numero":4,"giorno":"31/12"}',
        });
    });

    test('con qualcosa di scaduto il badge è rosso e la riga dice quanto è scaduto', () => {
        expect(piedeDellaCasa(palazzoDiProva(2), OGGI)).toEqual({
            badge: `portale.persona.casa.da_pagare ${JSON.stringify({ importo: euro(97000) })}`,
            tono: 'critico',
            riga: `portale.persona.casa.scaduto ${JSON.stringify({ importo: euro(67000) })}`,
        });
    });

    test('niente da pagare: «Sei in regola», verde, senza riga; senza cifre, niente', () => {
        expect(piedeDellaCasa(palazzoDiProva(7), OGGI)).toEqual({ badge: 'portale.riepilogo.in_regola', tono: 'positivo', riga: '' });
        expect(piedeDellaCasa(palazzoDiProva(3), OGGI)).toEqual({ badge: null, tono: 'neutro', riga: '' });
        expect(piedeDellaCasa(palazzoDiProva(4), OGGI)).toEqual({ badge: null, tono: 'neutro', riga: '' });
    });

    test('la prossima rata senza scadenza ha solo il numero', () => {
        const palazzo = palazzoDiProva(6) as PalazzoDelPortale & { riepilogo: NonNullable<PalazzoDelPortale['riepilogo']> };
        palazzo.riepilogo.prossima_rata = { ...palazzo.riepilogo.prossima_rata!, scadenza: null };

        expect(piedeDellaCasa(palazzo, OGGI).riga).toBe('portale.persona.casa.prossima_senza_giorno {"numero":4}');
    });

    test('la barra è la quota vera sul totale della tabella, in percento dal server, almeno l\'1% perché si veda; senza millesimi è vuota', () => {
        expect(larghezzaDellaBarra(3.85)).toBe('3.85%');
        expect(larghezzaDellaBarra(50)).toBe('50%');
        expect(larghezzaDellaBarra(3.575)).toBe('3.58%');
        expect(larghezzaDellaBarra(0.42)).toBe('1%');
        expect(larghezzaDellaBarra(null)).toBe('0%');
        // Il colore della barra, verde come nella bozza, sta qui e non nel componente.
        expect(classiDellaBarra()).toBe('bg-emerald-500');
    });
});

describe('gli avvisi', () => {
    test('quanti sono accesi su quanti (contare non è un calcolo)', () => {
        expect(quantiAccesi(avvisiDelCaso('con_assemblea').avvisi.gruppi)).toEqual({ accese: 7, totale: 10 });
        expect(quantiAccesi(avvisiDelCaso('scaduto').avvisi.gruppi)).toEqual({ accese: 3, totale: 7 });
        expect(quantiAccesi([])).toEqual({ accese: 0, totale: 0 });
    });

    test('l\'interruttore acceso è scuro (chiaro in tema scuro); spento è grigio (i colori stanno qui, non nei componenti)', () => {
        expect(classiDellInterruttore(true)).toContain('bg-slate-900');
        expect(classiDellInterruttore(true)).toContain('dark:bg-neutral-100');
        expect(classiDellInterruttore(false)).not.toContain('bg-slate-900');
        expect(classiDellInterruttore(false)).toContain('bg-slate-200');
        expect(classiDellInterruttore(false)).toContain('dark:bg-neutral-700');
    });
});

describe('le richieste', () => {
    let spie: Record<'post' | 'put' | 'patch' | 'delete', ReturnType<typeof vi.spyOn>>;
    beforeEach(() => {
        spie = {
            post: vi.spyOn(router, 'post').mockImplementation(() => undefined as never),
            put: vi.spyOn(router, 'put').mockImplementation(() => undefined as never),
            patch: vi.spyOn(router, 'patch').mockImplementation(() => undefined as never),
            delete: vi.spyOn(router, 'delete').mockImplementation(() => undefined as never),
        };
    });
    afterEach(() => vi.restoreAllMocks());
    const fine = () => undefined;

    test('«Salva»: il nome e l\'email senza spazi ai lati; la password solo se è scritta; chiede indietro la persona', () => {
        salvaPerEntrare('/u/profilo', { name: ' Mario Rossi ', email: ' mario@esempio.it ', current_password: '' }, { onFinish: fine });
        expect(spie.patch).toHaveBeenCalledWith('/u/profilo', { name: 'Mario Rossi', email: 'mario@esempio.it' },
            { preserveScroll: true, only: ['persona', 'raggiunge', 'per_entrare', 'flash'], onFinish: fine });

        salvaPerEntrare('/u/profilo', { name: 'Mario Rossi', email: 'nuova@esempio.it', current_password: ' segreta ' });
        expect(spie.patch).toHaveBeenLastCalledWith('/u/profilo', { name: 'Mario Rossi', email: 'nuova@esempio.it', current_password: ' segreta ' },
            { preserveScroll: true, only: ['persona', 'raggiunge', 'per_entrare', 'flash'] });
    });

    test('«Cambia la password»: i tre campi come sono', () => {
        const dati = { current_password: ' a ', password: 'una frase lunga', password_confirmation: 'una frase lunga' };
        cambiaLaPassword('/u/password', dati, { onSuccess: fine });

        expect(spie.put).toHaveBeenCalledWith('/u/password', dati, { preserveScroll: true, onSuccess: fine });
    });

    test('un interruttore o una scelta veloce: chiede indietro solo gli avvisi', () => {
        cambiaGliAvvisi('/u/avvisi', { voce: 'verbale', acceso: true }, { onFinish: fine });
        expect(spie.patch).toHaveBeenCalledWith('/u/avvisi', { voce: 'verbale', acceso: true },
            { preserveScroll: true, preserveState: true, only: ['avvisi', 'flash'], onFinish: fine });

        cambiaGliAvvisi('/u/avvisi', { scelta: 'essenziale' });
        expect(spie.patch).toHaveBeenLastCalledWith('/u/avvisi', { scelta: 'essenziale' }, { preserveScroll: true, preserveState: true, only: ['avvisi', 'flash'] });
    });

    test('«Elimina l\'account» manda la richiesta allo studio con la password, e chiede indietro solo la richiesta', () => {
        chiediDiEliminare('/u/eliminazione', 'segreta', { onError: fine });

        expect(spie.post).toHaveBeenCalledWith('/u/eliminazione', { password: 'segreta' }, { preserveScroll: true, only: ['eliminazione', 'flash'], onError: fine });
        expect(spie.delete).not.toHaveBeenCalled();
    });

    test('«Annulla la richiesta»: la richiesta si toglie, e torna indietro solo la richiesta', () => {
        annullaLaRichiesta('/u/eliminazione', { onFinish: fine });

        expect(spie.delete).toHaveBeenCalledWith('/u/eliminazione', { preserveScroll: true, only: ['eliminazione', 'flash'], onFinish: fine });
    });

    test('«Salva i miei dati»: i testi senza spazi ai lati, un campo vuoto diventa null; chiede indietro i dati', () => {
        salvaIMieiDati('/u/benvenuto', {
            nome: ' Mario Rossi ', indirizzo: ' Via Roma 1, Milano ', codice_fiscale: ' RSSMRA80A01H501U ', cellulare: '  ', pec: '', tipologia_documento: 'id_card',
            numero_documento: null, scadenza_documento: '2030-05-31',
        }, { onFinish: fine });

        expect(spie.post).toHaveBeenCalledWith('/u/benvenuto', {
            nome: 'Mario Rossi', indirizzo: 'Via Roma 1, Milano', codice_fiscale: 'RSSMRA80A01H501U', cellulare: null, pec: null, tipologia_documento: 'id_card',
            numero_documento: null, scadenza_documento: '2030-05-31',
        }, { preserveScroll: true, only: ['dati', 'salvati_il', 'flash'], onFinish: fine });
    });
});

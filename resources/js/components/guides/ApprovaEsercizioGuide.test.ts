// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida di «Approva il …» dopo i ritocchi della tappa 5: le schede in alto sono solo parole su una riga (`grid-cols-4`, come le altre guide), c'è la scheda
 * «Le scelte» con una sezione per carta, e la guida si apre sulla scheda e sulla sezione che la pagina chiede e scorre fino a lei.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';

import Guida from './ApprovaEsercizioGuide.vue';

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; vi.useRealTimers(); });

async function apri(props: Record<string, unknown> = {}) {
    w = mount(Guida, { props: { open: true, ...props } as never, attachTo: document.body });
    await nextTick();
    await nextTick();

    return w;
}
const corpo = () => (document.body.querySelector('[data-testid="guida-approva-esercizio"]')?.textContent ?? '').replace(/\s+/g, ' ');
const schede = () => [...document.body.querySelectorAll('[role="tab"]')];

describe('le schede', () => {
    test('sono quattro, solo parole, su una riga: «I passi», «Le scelte», «La strada», «I gesti», senza icone dentro', async () => {
        await apri();

        expect(schede().map((t) => t.textContent!.trim())).toEqual(['I passi', 'Le scelte', 'La strada', 'I gesti']);
        expect(schede().every((t) => t.querySelector('svg') === null)).toBe(true);
        const lista = document.body.querySelector('[role="tablist"]')!;
        expect(lista.className).toContain('grid');
        expect(lista.className).toContain('grid-cols-4');
        expect(lista.className).toContain('w-full');
    });

    test('senza una richiesta si apre sui passi; le altre schede ci sono a un clic', async () => {
        await apri();

        expect(corpo()).toContain('1 · La delibera');
        expect(corpo()).not.toContain('Il caso.');
    });
});

describe('«Le scelte»', () => {
    test('le registrazioni dopo l\'approvazione, poi una sezione per carta, nell\'ordine: riparto, fondi, inquilino, rate mai emesse, gestione, accordo, acconti, unità compensate, saldo, rate non pagate', async () => {
        await apri({ scheda: 'scelte' });
        const sezioni = [...document.body.querySelectorAll('[data-sezione]')].map((s) => s.getAttribute('data-sezione'));

        expect(sezioni).toEqual(['registrazioni_dopo', 'riparto', 'fondi', 'inquilino', 'rate_mai_emesse', 'gestione', 'accordo', 'acconti', 'compensa', 'saldo', 'rate_non_pagate']);
    });

    test('le unità della stessa persona (Coda 1057): le tre scelte, l\'esempio delle cifre e chi non compare', async () => {
        await apri({ scheda: 'scelte' });
        const s = document.body.querySelector('[data-sezione="compensa"]')!;

        expect([...s.querySelectorAll('[data-scelta]')].map((x) => x.getAttribute('data-scelta'))).toEqual(['Per unità', 'Compensa', 'Fra gestioni']);
        expect(s.textContent).toContain('Se Rossi ha detto quale debito pagare, scrivi le cifre');
        expect(s.textContent).toContain('art. 1135 n. 3 c.c.');
        expect(s.textContent).toContain('Non compaiono: chi ha il credito da proprietario e il debito da inquilino');
        expect(s.textContent).not.toContain('la legge dice in proporzione');
    });

    test('«Gli acconti dove non ci sono quote»: il caso, le due scelte, il «Dove la ritrovi» e l\'attenzione su «Annulla»', async () => {
        await apri({ scheda: 'scelte' });
        const s = document.body.querySelector('[data-sezione="acconti"]')!;

        expect([...s.querySelectorAll('[data-scelta]')].map((x) => x.getAttribute('data-scelta'))).toEqual(['Nel conguaglio', 'Resta un acconto']);
        expect(s.textContent).toContain('nessuna rata l\'ha scalato');
        expect(s.textContent).toContain('Dove la ritrovi: nei saldi iniziali del nuovo esercizio');
        expect(s.textContent).toContain('Attenzione: se l\'acconto passato è già stato scalato, spostato o rimborsato');
        expect(s.textContent).toContain('Tutti nel conguaglio');
    });

    test('«Le registrazioni dopo l\'approvazione»: il caso, che cosa succede, tre strade e l\'attenzione sullo storno', async () => {
        await apri({ scheda: 'scelte' });
        const s = document.body.querySelector('[data-sezione="registrazioni_dopo"]')!;

        expect(s.querySelector('[data-testid="che-cosa-succede"]')?.textContent).toContain('Riporti da esercizi precedenti');
        expect([...s.querySelectorAll('[data-scelta]')].map((x) => x.getAttribute('data-scelta'))).toEqual(['Va bene così', 'È di un altro anno, o è sbagliata', 'Una versione nuova del rendiconto']);
        expect(s.textContent).toContain('se è pagata, si storna prima il pagamento');
    });

    test('ogni sezione dice il caso, e ogni scelta che cosa fa e quando; dove serve dove la ritrovi, il rimborso e l\'attenzione', async () => {
        await apri({ scheda: 'scelte' });
        const t = corpo();

        expect(t).toContain('Il caso. Un inquilino ha una parte del consuntivo');
        for (const nome of ['Rimborsa', 'Al condominio', 'Non rimborsa', 'Due importi', 'Nel conguaglio', 'Emettile adesso', 'Restano sulle loro rate', 'Vanno nel saldo', 'Riporta il conguaglio', 'Aspetta il riparto',
            'Riallinea i fondi', 'Sull\'ordinaria', 'Su una gestione sua', 'Restano sull\'accordo', 'Tieni il saldo scritto', 'Sostituiscilo con il riporto']) expect(t).toContain(nome);
        expect(t).toContain('Che cosa fa: la chiede al proprietario, nel suo saldo.');
        expect(t).toContain('Quando: il caso di tutti i giorni.');
        expect(t).toContain('Il rimborso dove si fa: nel programma non c\'è un pulsante');
        expect(t).toContain('Dove la ritrovi: nei saldi iniziali del nuovo esercizio');
        expect(t).toContain('Attenzione: interessi e solleciti già addebitati restano sulla rata vecchia.');
        expect(t).toContain('Esempio: la parte di Verdi è € 90,00. Con «Due importi» scrivi € 50,00');
        expect(t).toContain('art. 63 disp. att. c.c.');
    });
});

describe('si apre dove la pagina chiede', () => {
    test('«Come funziona» di una carta: la scheda «Le scelte» e la sezione evidenziata, e scorre fino a lei', async () => {
        const scorri = vi.fn();
        (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = scorri;
        await apri({ scheda: 'scelte', sezione: 'rate_mai_emesse' });
        await new Promise((r) => setTimeout(r, 150));

        expect(schede().find((t) => t.getAttribute('data-state') === 'active')!.textContent!.trim()).toBe('Le scelte');
        const sezione = document.body.querySelector('[data-sezione="rate_mai_emesse"]')!;
        expect(sezione.className).toContain('border-neutral-950');
        expect(scorri).toHaveBeenCalledTimes(1);
        expect(scorri.mock.contexts[0]).toBe(sezione);
    });

    test('chiusa e riaperta sulla stessa sezione, scorre di nuovo; riaperta senza sezione, torna ai passi', async () => {
        const scorri = vi.fn();
        (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = scorri;
        await apri({ scheda: 'scelte', sezione: 'saldo' });
        await new Promise((r) => setTimeout(r, 150));
        await w!.setProps({ open: false });
        await w!.setProps({ open: true });
        await new Promise((r) => setTimeout(r, 150));
        expect(scorri).toHaveBeenCalledTimes(2);

        await w!.setProps({ open: false });
        await w!.setProps({ open: true, scheda: 'passi', sezione: null });
        await nextTick();
        await nextTick();
        expect(corpo()).toContain('1 · La delibera');
    });
});

describe('«Le stampe della chiusura» nella scheda «I gesti»', () => {
    test('dice che cosa sono, dove si trovano e il filtro di chi riceve la stampa del riporto', async () => {
        await apri({ scheda: 'gesti' });
        const s = document.body.querySelector('[data-sezione="stampe_chiusura"]')!;
        const t = (s.textContent ?? '').replace(/\s+/g, ' ');

        expect(t).toContain('Le stampe della chiusura');
        for (const nome of ['Riepilogo della chiusura', 'Stampa del riporto', 'Rate non pagate']) expect(t).toContain(nome);
        expect(t).toContain('Nell\'elenco degli esercizi, sotto il nome dell\'anno');
        expect(corpo()).toContain('Manda la stampa del riporto');
        expect(corpo()).toContain('chi ha qualcosa che passa, tutti, chi è a debito, chi è a credito, chi ha un indirizzo');
    });
});

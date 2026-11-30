// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 188 (con la 885): al primo caricamento si leggevano le chiavi al posto del testo (`auth.header.forgot_password.title`, e «Ricordami» come
 * `auth.label.login.remember` per un lettore di schermo). La pagina si montava prima che il file della lingua fosse arrivato; ciò che si leggeva una volta
 * sola restava una chiave. Ora si monta quando la lingua è arrivata (`onLoad`), e se non arriva si monta lo stesso dopo una breve attesa.
 *
 * La prova usa `laravel-vue-i18n` vero, con un file della lingua finto che arriva tardi o non arriva.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { createApp, defineComponent, h, type App } from 'vue';
import { i18nVue, reset, trans } from 'laravel-vue-i18n';
import { montaDopoLaLingua } from './montaDopoLaLingua';

const ITALIANO = { 'auth.header.login.title': 'Accedi', 'auth.label.login.remember': 'Ricordami' };

/** Come il modulo dell'accesso: il titolo si legge una volta sola nello script, l'etichetta nel modello. */
/** Una funzione, non una costante del modulo: qui `trans()` nello script è proprio ciò che la prova imita. */
function Accesso() {
    return defineComponent({
        setup() {
            const titolo = trans('auth.header.login.title');

            return () => h('form', [h('h1', titolo), h('label', trans('auth.label.login.remember'))]);
        },
    });
}

const app: App[] = [];
afterEach(() => {
    app.splice(0).forEach((a) => a.unmount());
    reset();
    document.body.innerHTML = '';
    vi.useRealTimers();
});

const aspetta = (ms: number) => new Promise((r) => setTimeout(r, ms));
const fileInRitardo = (ms: number) => async () => {
    await aspetta(ms);

    return { default: ITALIANO };
};

/** Come `app.ts`: l'applicazione si prepara, e si monta quando lo dice la lingua (o la riserva). */
function avvia(resolve: () => Promise<unknown>, riserva?: number) {
    const el = document.createElement('div');
    document.body.append(el);
    const a = createApp(Accesso());
    const monta = vi.fn(() => { a.mount(el); app.push(a); });
    const quandoArrivaLaLingua = montaDopoLaLingua(monta, riserva);
    a.use(i18nVue, { lang: 'it', resolve, onLoad: quandoArrivaLaLingua });

    return { el, monta };
}

describe('la pagina si monta quando la lingua è arrivata', () => {
    test('con il file della lingua che arriva tardi, il primo disegno ha il testo italiano e mai la chiave', async () => {
        const { el, monta } = avvia(fileInRitardo(50));
        // Finché la lingua non c'è, niente: né testo né chiavi.
        await aspetta(10);
        expect(el.textContent).toBe('');

        await vi.waitFor(() => expect(monta).toHaveBeenCalled());
        expect(el.textContent).toBe('AccediRicordami');
    });

    test('se il file della lingua non arriva, dopo la riserva la pagina si monta lo stesso', async () => {
        const { el, monta } = avvia(() => new Promise(() => {}), 80);
        await aspetta(20);
        expect(monta).not.toHaveBeenCalled();

        await vi.waitFor(() => expect(monta).toHaveBeenCalled());
        expect(el.querySelector('form')).not.toBeNull();
    });

    test('si monta una volta sola, anche se la lingua arriva dopo la riserva', async () => {
        const { monta } = avvia(fileInRitardo(60), 20);
        await aspetta(150);

        expect(monta).toHaveBeenCalledTimes(1);
    });

    test('la riserva di serie è di tre secondi', async () => {
        vi.useFakeTimers();
        const monta = vi.fn();
        montaDopoLaLingua(monta);
        vi.advanceTimersByTime(2999);
        expect(monta).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1);
        expect(monta).toHaveBeenCalledTimes(1);
    });
});

describe('l\'applicazione', () => {
    test('si monta con la lingua, e il cambio di lingua si segue solo dopo il montaggio', () => {
        const app = readFileSync(join(__dirname, '..', 'app.ts'), 'utf8');

        expect(app).toContain('montaDopoLaLingua(');
        expect(app).toMatch(/onLoad:\s*\w+/);
        // `usePage()` ha le proprietà solo dopo il montaggio: il `watch` sta dentro la funzione che monta.
        expect(app.indexOf('app.mount(el)')).toBeGreaterThan(app.indexOf('montaDopoLaLingua(() =>'));
        expect(app.indexOf('usePage().props.locale,')).toBeGreaterThan(app.indexOf('app.mount(el)'));
        expect(app.indexOf('usePage().props.locale,')).toBeLessThan(app.indexOf('.use(i18nVue'));
        expect(app.indexOf('registraTracciamentoNavigazione();')).toBeLessThan(app.indexOf('montaDopoLaLingua(() =>'));
    });
});

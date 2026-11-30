// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La schermata di conferma dell'aggiornamento del database.
 *
 * Questi test esistono per un difetto preciso, quello della beta.31: partendo da una
 * 1.9.x il pulsante «Aggiorna il database» restava disabilitato per sempre, e nessun
 * aggiornamento poteva partire. Il sistema riporta su questa schermata a ogni accesso
 * finché l'aggiornamento non è completato, quindi l'amministratore restava murato fuori
 * dal proprio gestionale.
 *
 * La causa non stava nella logica ma nel *template*: la casella di conferma che sblocca
 * il pulsante era renderizzata dentro `v-if="canBackup"`, cioè proprio nel ramo che con
 * una 1.9.x non esiste. Un test sulla sola proprietà calcolata sarebbe passato anche col
 * codice rotto — per questo qui il componente viene montato davvero.
 *
 * La nota della beta.31 dichiarava questo come limite noto: «il progetto non ha un runner
 * di test JavaScript […] l'adozione di Vitest è rimandata a dopo il rilascio». Vitest è
 * arrivato con la beta.35, e il limite si chiude qui.
 */

import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import Confirm from './Confirm.vue';

const axiosPost = vi.hoisted(() => vi.fn());
const formPost = vi.hoisted(() => vi.fn());
vi.mock('axios', () => ({ default: { post: axiosPost } }));
vi.mock('@inertiajs/vue3', async (originale) => ({
    ...(await originale<typeof import('@inertiajs/vue3')>()),
    useForm: () => ({ post: formPost }),
}));

// Ziggy espone `route()` come globale dell'applicazione: nel template Vue lo risolve
// sul contesto del componente, quindi non basta assegnarlo su `globalThis`.
const mocks = { route: (name: string) => `/${name}` };

/**
 * Il componente monta l'intero kit UI (Card, Alert, Switch, Checkbox…). Qui interessa
 * solo il pulsante primario, quindi i wrapper vengono sostituiti da stub trasparenti che
 * conservano l'unica cosa che conta: `disabled` che arriva fino a un <button> vero.
 *
 * Gli stub NON toccano `v-if`/`v-else`: la struttura condizionale del template — che è
 * dove viveva il difetto — resta quella reale.
 */
const stubs = {
    Card: { template: '<div><slot /></div>' },
    CardHeader: { template: '<div><slot /></div>' },
    CardTitle: { template: '<div><slot /></div>' },
    CardDescription: { template: '<div><slot /></div>' },
    CardContent: { template: '<div><slot /></div>' },
    CardFooter: { template: '<div><slot /></div>' },
    Alert: { template: '<div><slot /></div>' },
    AlertTitle: { template: '<div><slot /></div>' },
    AlertDescription: { template: '<div><slot /></div>' },
    Badge: { template: '<span><slot /></span>' },
    Link: { template: '<a><slot /></a>' },
    Button: {
        props: ['disabled'],
        template: '<button :disabled="disabled"><slot /></button>',
    },
    Switch: {
        props: ['modelValue'],
        emits: ['update:modelValue'],
        template: '<input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)" />',
    },
    Checkbox: {
        props: ['modelValue'],
        emits: ['update:modelValue'],
        template: '<input type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)" />',
    },
};

function render(props: Record<string, unknown>) {
    return mount(Confirm, {
        props: {
            currentVersion: '1.9.1',
            newVersion: '1.10.0-beta.35',
            needsUpgrade: true,
            canBackup: false,
            errors: {},
            ...props,
        },
        global: { stubs, mocks },
    });
}

const primaryButton = (wrapper: ReturnType<typeof render>) => wrapper.get('button');

describe('aggiornamento da una versione senza infrastruttura di backup (1.9.x)', () => {
    /**
     * L'invariante che conta più di tutte, gemella di quella già presidiata lato server
     * in `PreUpgradeBackupTest`: l'uscita deve esistere sempre.
     */
    test('il pulsante «Aggiorna il database» è attivo senza dover confermare nulla', () => {
        const wrapper = render({ canBackup: false });

        expect(primaryButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    test('la pagina chiede una copia del database dal pannello hosting', () => {
        const wrapper = render({ canBackup: false });

        expect(wrapper.text()).toContain('fai una copia del database');
    });

    /**
     * Il cuore della regressione: con `canBackup` falso la casella di conferma non è
     * renderizzata affatto. Finché il pulsante dipendeva da lei, dipendeva da un valore
     * che nessuno poteva più cambiare.
     */
    test('la casella «confermo di procedere senza backup» non è nemmeno renderizzata', () => {
        const wrapper = render({ canBackup: false });

        expect(wrapper.text()).not.toContain('senza');
        expect(wrapper.findAll('input[type="checkbox"]')).toHaveLength(0);
    });
});

describe('aggiornamento da una 1.10 o successiva (backup disponibile)', () => {
    test('il backup è attivo di default e si può procedere', () => {
        const wrapper = render({ canBackup: true, currentVersion: '1.10.0' });

        expect(primaryButton(wrapper).attributes('disabled')).toBeUndefined();
    });

    /**
     * L'attrito voluto: chi rinuncia al backup deve dirlo esplicitamente. È il
     * comportamento che la correzione della beta.31 non doveva perdere per strada.
     */
    test('disattivando il backup il pulsante si blocca finché non si conferma', async () => {
        const wrapper = render({ canBackup: true, currentVersion: '1.10.0' });
        const [backupSwitch] = wrapper.findAll('input[type="checkbox"]');

        await backupSwitch.setValue(false);

        expect(primaryButton(wrapper).attributes('disabled')).toBeDefined();

        const checkboxes = wrapper.findAll('input[type="checkbox"]');
        expect(checkboxes).toHaveLength(2);
        await checkboxes[1].setValue(true);

        expect(primaryButton(wrapper).attributes('disabled')).toBeUndefined();
    });
});

describe('quando non c è nulla da aggiornare', () => {
    test('il pulsante primario lascia il posto al ritorno in dashboard', () => {
        const wrapper = render({ needsUpgrade: false, canBackup: true });

        expect(wrapper.text()).toContain('Non ci sono aggiornamenti del database pendenti');
        expect(wrapper.text()).not.toContain('Aggiorna il database');
    });
});

/**
 * L'istruzione sull'ordine del ripristino, che a video non si raggiunge.
 *
 * Il blocco compare solo quando `errors.msg` è valorizzato, cioè **dopo un aggiornamento
 * fallito**. Sull'ambiente di sviluppo non lo si raggiunge senza rompere davvero un
 * aggiornamento, e forzare le props di Inertia da console non funziona dopo l'idratazione.
 * Montare il componente è l'unico modo onesto di guardarlo: deterministico, e resta nella suite
 * invece di essere un'ispezione fatta una volta.
 *
 * Perché conta: fino alla 1.11.0-beta.2 il messaggio diceva soltanto «puoi ripristinarlo dalla
 * pagina Gestione backups». Seguito alla lettera dopo una migrazione fallita, quel consiglio non
 * ripara niente — rimette il database e il ripristino riesegue le migrazioni, cioè rilancia lo
 * stesso guasto. L'ordine giusto è: **prima i file indietro, poi il database.**
 *
 * ## Cosa questi test NON coprono
 *
 * - **Non provano che l'ordine funzioni**, solo che venga detto. Che dopo il rollback dei file il
 *   ripristino accetti l'archivio è coperto da `ManifestVersioneDelloSchemaTest`.
 * - **Non guardano il rendering in scuro.** L'`<Alert variant="destructive">` usa i token del
 *   tema (`alert/index.ts:19`, con `dark:border-destructive`), verificato sul codice e non a video.
 */
describe("il messaggio dopo un aggiornamento fallito", () => {
    test("dice di rimettere prima i file e solo dopo ripristinare", () => {
        const wrapper = render({ canBackup: true, errors: { msg: 'Migrazione fallita.' } });

        const testo = wrapper.text();

        expect(testo).toContain('Migrazione fallita.');
        expect(testo).toContain('rimetti prima i file della versione precedente');
        expect(testo).toContain('solo dopo ripristina il');
    });

    test("spiega PERCHE l ordine conta, invece di darlo come istruzione da seguire a memoria", () => {
        const wrapper = render({ canBackup: true, errors: { msg: 'Migrazione fallita.' } });

        // Senza il perché, alla prima fretta si salta il passaggio.
        expect(wrapper.text()).toContain('le migrazioni vengono rieseguite');
    });

    test("senza backup non promette un ripristino che non si puo fare", () => {
        const wrapper = render({ canBackup: false, errors: { msg: 'Migrazione fallita.' } });

        const testo = wrapper.text();

        expect(testo).toContain('Migrazione fallita.');
        expect(testo).not.toContain('rimetti prima i file della versione precedente');
    });

    test("distingue un errore che si ripete da un interruzione, che invece si riprende", () => {
        // L'invariante gemella sta in UpgradeMigrationsRerunTest: le migrazioni SONO
        // rieseguibili, quindi «premi di nuovo» resta vero per un'interruzione. Il testo
        // nuovo aggiunge il caso in cui ripremere non basta, senza contraddire quello.
        const wrapper = render({ canBackup: true });

        const testo = wrapper.text();

        expect(testo).toContain('riprende da dove si era interrotto');
        expect(testo).toContain("non è un'interruzione");
    });
});

/**
 * Coda 400 — il backup di sicurezza che non può partire, perché la cartella dei suoi temporanei non si crea, risulta
 * fallito al primo passo con la sua ragione (`PreUpgradeBackupTest`): la pagina la mostra, e le migrazioni non partono.
 */
describe('il backup di sicurezza che fallisce al primo passo', () => {
    test('Coda 400 — la pagina mostra la ragione del backup fallito e non avvia l\'aggiornamento', async () => {
        axiosPost.mockReset();
        formPost.mockReset();
        // Il codice dello script chiama `route()` come globale di Ziggy, non dal contesto del template.
        (globalThis as Record<string, unknown>).route = mocks.route;
        axiosPost
            .mockResolvedValueOnce({ data: { backup: { uuid: 'b-1', status: 'pending', percent: 0, error: null } } })
            .mockResolvedValueOnce({ data: { backup: { uuid: 'b-1', status: 'failed', percent: 0, error: 'mkdir(): Permission denied' } } });
        const wrapper = render({ canBackup: true, currentVersion: '1.10.0' });

        await primaryButton(wrapper).trigger('click');
        await flushPromises();

        expect(axiosPost).toHaveBeenCalledTimes(2);
        expect(wrapper.text()).toContain('mkdir(): Permission denied');
        expect(formPost).not.toHaveBeenCalled();
        expect(primaryButton(wrapper).attributes('disabled')).toBeUndefined();
    });
});

/** Coda 760 (2): dove l'aggiornamento è dal pannello, la conferma dice che gli altri vedono la pagina di attesa; altrove non lo promette. */
describe('la pagina di attesa durante l\'aggiornamento', () => {
    const frase = 'Fino alla fine dell\'aggiornamento condòmini e collaboratori vedono una pagina di attesa.';

    test('con l\'aggiornamento dal pannello la conferma lo dice', () => {
        expect(render({ paginaDiAttesa: true }).text()).toContain(frase);
    });

    test('senza, la conferma non lo promette', () => {
        expect(render({ paginaDiAttesa: false }).text()).not.toContain('pagina di attesa');
    });

    test('a database già allineato non c\'è niente da dire', () => {
        expect(render({ paginaDiAttesa: true, needsUpgrade: false }).text()).not.toContain('pagina di attesa');
    });
});

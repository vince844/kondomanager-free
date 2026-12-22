// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 404 — le quattro chiamate della pagina della 2FA, a conferma scaduta, aprono la finestra della
 * conferma della password e, dopo la conferma, rifanno la stessa chiamata.
 *
 * La pagina si apre solo con la password ridigitata da poco, ma resta aperta: dopo quindici minuti le chiamate
 * ricevono un 423. Con la Coda 261 la pagina lasciava il posto alla schermata della conferma, e la finestra
 * aperta e il codice a sei cifre digitato andavano persi; ora la finestra della conferma si apre sopra la
 * pagina e la chiamata riparte da sola, con lo stesso corpo. Un errore diverso (il codice sbagliato alla
 * conferma) resta un errore della pagina.
 */

import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';

const visit = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    router: { visit },
    usePage: () => ({ props: { csrf_token: 'gettone' } }),
}));

vi.mock('laravel-vue-i18n', () => ({ trans: (chiave: string) => chiave }));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const { useTwoFactorAuth } = await import('./useTwoFactorAuth');
const { annullaConferma, confermaPasswordAperta, confermaRiuscita } = await import('./useConfermaPassword');

type Composable = ReturnType<typeof useTwoFactorAuth>;

function risposta(stato: number, corpo: Record<string, unknown> = {}) {
    return { ok: stato >= 200 && stato < 300, status: stato, statusText: '', json: async () => corpo };
}

const CONFERMA_RICHIESTA = { message: 'conferma', conferma_password: true };

// Ognuna delle quattro chiamate: come si fa partire, che cosa risponde il server a conferma data, che cosa cambia nella pagina.
const chiamate: [string, boolean, (c: Composable) => Promise<void>, Record<string, unknown>, (c: Composable) => void][] = [
    ['enable', false, (c) => c.enable(), { qrCode: '<svg />', secret: 'SEGRETO' }, (c) => {
        expect(c.qrCodeSvg.value).toBe('<svg />');
        expect(c.secretKey.value).toBe('SEGRETO');
    }],
    ['confirm', false, (c) => { c.passcode.value = '123456'; return c.confirm(); }, { status: 'ok', recovery_codes: ['nuovo-codice', 'altro-codice'] }, (c) => {
        expect(c.confirmed.value).toBe(true);
        expect(c.recoveryCodesList.value).toEqual(['nuovo-codice', 'altro-codice']);
        expect(c.codiciRimasti.value).toBe(2);
        expect(c.passcode.value).toBe('');
    }],
    ['regenerateRecoveryCodes', true, (c) => c.regenerateRecoveryCodes(), { recovery_codes: ['rigenerato'] }, (c) => {
        expect(c.recoveryCodesList.value).toEqual(['rigenerato']);
        expect(c.codiciRimasti.value).toBe(1);
    }],
    ['disable', true, (c) => c.disable(), {}, (c) => {
        expect(c.confirmed.value).toBe(false);
        expect(c.recoveryCodesList.value).toEqual([]);
        expect(c.codiciRimasti.value).toBe(0);
    }],
];

describe('useTwoFactorAuth', () => {
    beforeEach(() => {
        visit.mockClear();
        annullaConferma();
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    test.each(chiamate)('Coda 404 — %s con il 423 apre la finestra della conferma, senza lasciare la pagina e senza cambiarla', async (_nome, iniziaConfermata, chiama) => {
        globalThis.fetch = vi.fn(async () => risposta(423, CONFERMA_RICHIESTA)) as unknown as typeof fetch;
        const c = useTwoFactorAuth(iniziaConfermata, 8);

        await chiama(c);

        expect(confermaPasswordAperta.value).toBe(true);
        expect(visit).not.toHaveBeenCalled();
        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
        // Niente è cambiato nella pagina: la 2FA è com'era, i codici rimasti sono quelli di prima e nessun codice è in pagina.
        expect(c.confirmed.value).toBe(iniziaConfermata);
        expect(c.codiciRimasti.value).toBe(8);
        expect(c.recoveryCodesList.value).toEqual([]);
    });

    test.each(chiamate)('Coda 404 — %s, dopo la conferma, rifà la stessa chiamata con lo stesso corpo', async (_nome, iniziaConfermata, chiama, rispostaGiusta, verifica) => {
        globalThis.fetch = vi.fn()
            .mockResolvedValueOnce(risposta(423, CONFERMA_RICHIESTA))
            .mockResolvedValueOnce(risposta(200, rispostaGiusta)) as unknown as typeof fetch;
        const c = useTwoFactorAuth(iniziaConfermata, 8);
        await chiama(c);

        confermaRiuscita();
        await flushPromises();

        const [prima, dopo] = vi.mocked(globalThis.fetch).mock.calls;
        expect(vi.mocked(globalThis.fetch)).toHaveBeenCalledTimes(2);
        expect(dopo).toEqual(prima);
        expect(confermaPasswordAperta.value).toBe(false);
        verifica(c);
    });

    test('Coda 404 — con «Annulla» la chiamata non riparte, e il codice a sei cifre resta dov\'era', async () => {
        globalThis.fetch = vi.fn(async () => risposta(423, CONFERMA_RICHIESTA)) as unknown as typeof fetch;
        const c = useTwoFactorAuth(false, 0);
        c.passcode.value = '123456';
        await c.confirm();

        annullaConferma();
        confermaRiuscita();
        await flushPromises();

        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
        expect(c.passcode.value).toBe('123456');
    });

    test('Coda 404 — con «Annulla» nella finestra della password la modale dell\'attivazione si chiude, senza QR vuoto', async () => {
        globalThis.fetch = vi.fn(async () => risposta(423, CONFERMA_RICHIESTA)) as unknown as typeof fetch;
        const c = useTwoFactorAuth(false, 0);

        c.showModal.value = true;
        await flushPromises();
        expect(confermaPasswordAperta.value).toBe(true);
        expect(c.showModal.value).toBe(true);

        annullaConferma();
        await flushPromises();

        // Chi annulla la conferma rinuncia ad attivare la 2FA: non resta una modale senza QR da chiudere a mano.
        expect(c.showModal.value).toBe(false);
        expect(c.qrCodeSvg.value).toBe('');
        expect(confermaPasswordAperta.value).toBe(false);
        expect(globalThis.fetch).toHaveBeenCalledTimes(1);
    });

    test('Coda 404 — con la password giusta la modale dell\'attivazione resta aperta e mostra il QR', async () => {
        globalThis.fetch = vi.fn()
            .mockResolvedValueOnce(risposta(423, CONFERMA_RICHIESTA))
            .mockResolvedValueOnce(risposta(200, { qrCode: '<svg />', secret: 'SEGRETO' })) as unknown as typeof fetch;
        const c = useTwoFactorAuth(false, 0);
        c.showModal.value = true;
        await flushPromises();

        confermaRiuscita();
        await flushPromises();

        expect(c.showModal.value).toBe(true);
        expect(c.qrCodeSvg.value).toBe('<svg />');
        expect(c.secretKey.value).toBe('SEGRETO');
    });

    test('Coda 404 — riaprendo la modale dopo «Annulla» la chiamata dell\'attivazione riparte da capo', async () => {
        globalThis.fetch = vi.fn()
            .mockResolvedValueOnce(risposta(423, CONFERMA_RICHIESTA))
            .mockResolvedValueOnce(risposta(200, { qrCode: '<svg />', secret: 'SEGRETO' })) as unknown as typeof fetch;
        const c = useTwoFactorAuth(false, 0);
        c.showModal.value = true;
        await flushPromises();
        annullaConferma();
        await flushPromises();

        c.showModal.value = true;
        await flushPromises();

        expect(globalThis.fetch).toHaveBeenCalledTimes(2);
        expect(c.qrCodeSvg.value).toBe('<svg />');
        expect(c.secretKey.value).toBe('SEGRETO');
        expect(c.showModal.value).toBe(true);
    });

    test.each(chiamate.slice(1))('Coda 404 — %s con «Annulla» non tocca la modale: il codice e i pulsanti restano com\'erano', async (_nome, iniziaConfermata, chiama) => {
        globalThis.fetch = vi.fn(async () => risposta(423, CONFERMA_RICHIESTA)) as unknown as typeof fetch;
        const c = useTwoFactorAuth(iniziaConfermata, 8);
        c.showModal.value = true;
        c.verifyStep.value = true;
        await flushPromises();
        await chiama(c);

        annullaConferma();
        await flushPromises();

        expect(c.showModal.value).toBe(true);
        expect(c.verifyStep.value).toBe(true);
        expect(c.codiciRimasti.value).toBe(8);
        expect(c.recoveryCodesList.value).toEqual([]);
    });

    test('Coda 404 — alla conferma rifatta un codice nel frattempo scaduto è un errore della pagina, come sempre', async () => {
        globalThis.fetch = vi.fn()
            .mockResolvedValueOnce(risposta(423, CONFERMA_RICHIESTA))
            .mockResolvedValueOnce(risposta(422, { message: 'codice non valido' })) as unknown as typeof fetch;
        const c = useTwoFactorAuth(false, 0);
        c.passcode.value = '123456';
        await c.confirm();

        confermaRiuscita();
        await flushPromises();

        expect(c.error.value).toBe('codice non valido');
        expect(confermaPasswordAperta.value).toBe(false);
    });

    test('Coda 261 — un codice sbagliato alla conferma resta un errore della pagina, senza aprire la finestra della password', async () => {
        globalThis.fetch = vi.fn(async () => risposta(422, { message: 'codice non valido' })) as unknown as typeof fetch;
        const c = useTwoFactorAuth(false, 0);
        c.passcode.value = '123456';

        await c.confirm();

        expect(visit).not.toHaveBeenCalled();
        expect(confermaPasswordAperta.value).toBe(false);
        expect(c.error.value).toBe('codice non valido');
    });
});

describe('Coda 1184 — i codici di recupero si vedono una volta', () => {
    beforeEach(() => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    test('all\'apertura la pagina ha solo il numero dei codici rimasti, nessun codice e niente da «mostrare»', () => {
        const c = useTwoFactorAuth(true, 8);

        expect(c.codiciRimasti.value).toBe(8);
        expect(c.recoveryCodesList.value).toEqual([]);
        expect('showingRecoveryCodes' in c).toBe(false);
    });

    test('i codici arrivano solo dalla risposta di «Nuovi codici di recupero», e il numero diventa il loro', async () => {
        globalThis.fetch = vi.fn(async () => risposta(200, { recovery_codes: ['uno', 'due', 'tre'] })) as unknown as typeof fetch;
        const c = useTwoFactorAuth(true, 1);

        await c.regenerateRecoveryCodes();

        expect(c.recoveryCodesList.value).toEqual(['uno', 'due', 'tre']);
        expect(c.codiciRimasti.value).toBe(3);
    });
});

describe('copia negli appunti, memoria della pagina e stato della richiesta', () => {
    beforeEach(() => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    test('senza gli appunti del browser (pagina in http su un indirizzo della rete) la copia non lancia e non dice «copiata»', async () => {
        Object.defineProperty(navigator, 'clipboard', { value: undefined, configurable: true });
        const c = useTwoFactorAuth(true, 8);

        await expect(c.copyToClipboard('ABC')).resolves.toBe(false);
        expect(c.copied.value).toBe(false);
    });

    test('se il browser rifiuta la copia, non dice «copiata»; se la accetta sì', async () => {
        const writeText = vi.fn().mockRejectedValueOnce(new Error('negato')).mockResolvedValueOnce(undefined);
        Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
        const c = useTwoFactorAuth(true, 8);

        await expect(c.copyToClipboard('ABC')).resolves.toBe(false);
        expect(c.copied.value).toBe(false);
        await expect(c.copyToClipboard('ABC')).resolves.toBe(true);
        expect(c.copied.value).toBe(true);
        expect(writeText).toHaveBeenLastCalledWith('ABC');
    });

    test('«dimentica» toglie codici, chiave e QR, chiude la finestra e torna al passo 1', () => {
        const c = useTwoFactorAuth(true, 8);
        c.recoveryCodesList.value = ['uno', 'due'];
        c.secretKey.value = 'SEGRETO';
        c.qrCodeSvg.value = 'QR';
        c.showModal.value = true;
        c.verifyStep.value = true;
        c.passcode.value = '123';

        c.dimentica();

        expect(c.recoveryCodesList.value).toEqual([]);
        expect(c.secretKey.value).toBe('');
        expect(c.qrCodeSvg.value).toBe('');
        expect(c.showModal.value).toBe(false);
        expect(c.verifyStep.value).toBe(false);
        expect(c.passcode.value).toBe('');
    });

    test('«Nuovi codici di recupero»: in corso finché la richiesta non risponde; se fallisce (non per la password) lo segna, e il clic dopo lo toglie', async () => {
        let rispondi!: (r: unknown) => void;
        globalThis.fetch = vi.fn(() => new Promise((fine) => { rispondi = fine; })) as unknown as typeof fetch;
        const c = useTwoFactorAuth(true, 8);

        const chiamata = c.regenerateRecoveryCodes();
        expect(c.rigenerazioneInCorso.value).toBe(true);
        rispondi(risposta(500));
        await chiamata;
        expect(c.rigenerazioneInCorso.value).toBe(false);
        expect(c.rigenerazioneFallita.value).toBe(true);
        expect(c.codiciRimasti.value).toBe(8);

        globalThis.fetch = vi.fn(async () => risposta(200, { recovery_codes: ['nuovo'] })) as unknown as typeof fetch;
        await c.regenerateRecoveryCodes();
        expect(c.rigenerazioneFallita.value).toBe(false);
    });

    test('con la password scaduta (423) non è un fallimento: si apre la finestra della password', async () => {
        globalThis.fetch = vi.fn(async () => risposta(423, CONFERMA_RICHIESTA)) as unknown as typeof fetch;
        const c = useTwoFactorAuth(true, 8);

        await c.regenerateRecoveryCodes();

        expect(c.rigenerazioneFallita.value).toBe(false);
        expect(confermaPasswordAperta.value).toBe(true);
    });
});

describe('Coda 412 (g) — il doppio clic non manda due volte', () => {
    beforeEach(() => {
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    test.each([
        ['regenerateRecoveryCodes', (c: Composable) => c.regenerateRecoveryCodes()],
        ['disable', (c: Composable) => c.disable()],
    ])('%s: due volte di fila, una richiesta sola; finita la prima, si può rifare', async (_nome, chiama) => {
        let rispondi!: () => void;
        globalThis.fetch = vi.fn(() => new Promise((fine) => { rispondi = () => fine(risposta(200, { recovery_codes: ['nuovo'] })); })) as unknown as typeof fetch;
        const c = useTwoFactorAuth(true, 8);

        const prima = chiama(c);
        const seconda = chiama(c);
        expect(globalThis.fetch).toHaveBeenCalledTimes(1);

        rispondi();
        await Promise.all([prima, seconda]);

        const terza = chiama(c);
        rispondi();
        await terza;
        expect(globalThis.fetch).toHaveBeenCalledTimes(2);
    });
});

describe('Coda 412 (g) — la pagina «Sicurezza 2FA»', () => {
    const pagina = readFileSync('resources/js/pages/settings/TwoFactor.vue', 'utf8');

    test('dopo il distintivo «attiva» non resta un «=»', () => {
        expect(pagina).not.toMatch(/two_factor\.enabled'\) \}\}=/);
    });

    test('nessun paragrafo dentro un paragrafo', () => {
        let aperti = 0;
        for (const [tag] of pagina.matchAll(/<p[\s>]|<\/p>/g)) {
            aperti += tag === '</p>' ? -1 : 1;
            expect(aperti).toBeLessThanOrEqual(1);
        }
    });
});

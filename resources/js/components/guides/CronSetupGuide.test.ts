// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida di «Automazione cloud», nel cassetto di lato.
 *
 * - Spiega a schema che cosa fa il pianificatore, chi lo fa girare e le tre card in alto, con le parole della pagina.
 * - Parole semplici: niente «demone», «background», «cron jobs» o «scheduler» sciolti, niente paragrafi lunghi, niente testo sotto i 12 px.
 * - Le frasi sui fatti portano nel sorgente la riga di codice che le prova (`<!-- prova: file:riga «testo» -->`).
 * - Nella grafica nuova: in bianco e nero, niente carattere a spaziatura fissa, i comandi da incollare con «Copia» accanto (risposta di Vincenzo),
 *   «Usare la pagina», e l'interruttore con il nome nuovo della pagina.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const leggi = (file: string) => readFileSync(resolve(process.cwd(), file), 'utf8');

/** Le traduzioni vere del file italiano, per la sezione che viene da lì. */
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => {
        const nome = chiave.split('.').pop()!;
        const trovata = new RegExp(`'${nome}' => '((?:[^'\\\\]|\\\\.)*)'`).exec(readFileSync(resolve(process.cwd(), 'lang/it/impostazioni.php'), 'utf8'));

        return trovata ? trovata[1].replace(/\\'/g, '\'') : chiave;
    },
}));

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Guida = (await import('./CronSetupGuide.vue')).default;
const sorgente = leggi('resources/js/components/guides/CronSetupGuide.vue');
const visibile = sorgente.replace(/<!--[\s\S]*?-->/g, ' ');

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; document.body.innerHTML = ''; });

async function apri() {
    w = mount(Guida, { attachTo: document.body, props: { open: true } });
    await flushPromises();

    return (document.body.textContent ?? '').replace(/\s+/g, ' ');
}

describe('la guida di «Automazione cloud»', () => {
    test('le tre sezioni a schema: che cosa fa, chi lo fa girare, le card', async () => {
        const t = await apri();
        for (const parte of ['Guida: automazione cloud', 'Che cosa fa il pianificatore', 'Chi lo fa girare', 'Le tre card in alto', 'Come si imposta']) {
            expect(t).toContain(parte);
        }
        const voci = [...document.body.querySelectorAll('[data-testid="che-cosa-fa"] li')].map((li) => li.textContent!.trim());
        expect(voci.length).toBe(5);
        expect(voci).toContain('Pubblica le comunicazioni programmate');
        for (const parte of ['con il cron del server', 'con cron-job.org', 'con il pianificatore interno', 'Pianificatore', 'Lavori in attesa', 'Email ferme', '10 minuti', '15 minuti', '3 giorni']) {
            expect(t, parte).toContain(parte);
        }
    });

    test('parole semplici, niente paragrafi lunghi, niente testo sotto i 12 px', () => {
        // Il menu di cPanel si cita come è scritto a video.
        const senzaNomi = visibile.replace(/«Cron jobs»/g, ' ');
        expect(senzaNomi).not.toMatch(/\bdemone\b|background|scheduler\b|cron jobs?\b|mutex/i);
        const paragrafi = [...visibile.matchAll(/<p\b[^>]*>([\s\S]*?)<\/p>/g)].map((m) => m[1].replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim());
        expect(paragrafi.filter((p) => p.length > 170)).toEqual([]);
        expect(visibile).not.toMatch(/text-\[(?:[0-9]|1[01])px\]/);
    });

    test('non indica più cose che la pagina non ha; l\'interruttore con il nome che ha a video', async () => {
        expect(await apri()).toContain('Accendi «Fai partire i lavori da cron-job.org» e copia l\'indirizzo segreto con «Copia».');
        expect(visibile).not.toContain('Processo Cron');
        expect(visibile).not.toMatch(/Abilita scheduler esterno|Webhook URL|Sicurezza IP/);
        // Il nome viene dal file di lingua, come nella pagina e nel passo dell'installazione.
        expect(sorgente).toContain('trans(\'impostazioni.dialogs.enable_external_scheduler_title\')');
        expect(leggi('resources/js/pages/impostazioni/impostazioniCron.vue')).toContain('{{ trans(\'impostazioni.dialogs.enable_external_scheduler_title\') }}</label>');
    });

    test('in bianco e nero, senza spaziatura fissa; i comandi di prima, ognuno con «Copia»', () => {
        expect(visibile).not.toMatch(/\b(?:bg|text|border)-(?:indigo|blue|amber|red|green|emerald|orange)-/);
        expect(visibile).not.toMatch(/font-mono|<code\b/);
        expect(visibile.match(/<ComandoDaCopiare /g)?.length).toBe(6);
        for (const comando of [
            '/usr/local/bin/php /home/tuosito/public_html/artisan schedule:run >> /dev/null 2>&1',
            '/usr/local/bin/php /home/tuosito/public_html/artisan queue:work --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1',
            'SCHEDULE_QUEUE_WORKER=false',
            'cd /var/www/vhosts/tuodominio.it/httpdocs && /opt/plesk/php/8.4/bin/php artisan optimize:clear',
            'cd /var/www/vhosts/tuodominio.it/httpdocs && /opt/plesk/php/8.4/bin/php artisan schedule:run >> /dev/null 2>&1',
        ]) expect(sorgente, comando).toContain(`'${comando}'`);
    });

    test('si apre dall\'inizio, non sulle schede di «Come si imposta»', () => {
        expect(sorgente).toMatch(/<SheetContent [^>]*@open-auto-focus\.prevent/);
    });

    test('«Usare la pagina»: le card, l\'interruttore, spento, «Copia», «Nuova chiave», solo cron-job.org, il pianificatore interno, chi l\'ha cambiato', async () => {
        await apri();
        const voci = [...document.body.querySelectorAll('[data-testid="guida-usare-la-pagina"] li')].map((li) => li.textContent!.replace(/\s+/g, ' ').trim());
        expect(voci.map((v) => v.split(':')[0])).toEqual(['Le card', 'L\'interruttore', 'Spento', '«Copia»', '«Nuova chiave»', 'Solo cron-job.org', 'Pianificatore interno', 'Chi l\'ha cambiato']);
        expect(voci[1]).toContain('non c\'è un «Salva»');
        expect(voci[7]).toContain('«Storia» delle impostazioni generali');
    });

    test('ogni riga di prova c\'è', () => {
        const tutte = sorgente.match(/<!-- prova:/g) ?? [];
        const prove = [...sorgente.matchAll(/<!-- prova: ([^\s:]+):(\d+) «([^»]+)» -->/g)];
        expect(prove.length).toBeGreaterThanOrEqual(10);
        expect(prove.length).toBe(tutte.length);
        const mancanti = prove.filter(([, file, riga, pezzo]) => !(leggi(file).split('\n')[Number(riga) - 1] ?? '').replace(/\\'/g, '\'').includes(pezzo))
            .map(([, file, riga, pezzo]) => `${file}:${riga} «${pezzo}»`);
        expect(mancanti).toEqual([]);
    });
});

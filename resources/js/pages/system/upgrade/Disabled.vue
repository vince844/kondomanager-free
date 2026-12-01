<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina degli aggiornamenti quando l'aggiornamento dal pannello è spento, con il testo giusto per l'installazione (`reason` dal server):
 * - `manual_installation`: la procedura manuale, a passi;
 * - `immagine` (Docker), con la versione nuova trovata dal controllo giornaliero: «È uscita la X» e come si cambia l'immagine;
 * - `immagine` senza novità: come si aggiorna, senza dire «sei aggiornato» (il controllo può non aver ancora girato);
 * - `gestita`: gli aggiornamenti li fa chi gestisce l'installazione, non c'è niente da fare;
 * - `sorgenti`: una copia presa con git, che si aggiorna dal terminale con il comando del README (la stessa catena: sono due copie, una prova
 *   controlla che coincidano).
 */
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import { Button } from '@/components/ui/button';
import { Box, Check, Copy, Download, Info, ShieldCheck, Terminal } from 'lucide-vue-next';

const props = defineProps<{
    reason: 'manual_installation' | 'immagine' | 'gestita' | 'sorgenti' | string;
    message?: string;
    versione_nuova?: string | null;
}>();

const page = usePage();
const versione = computed(() => String((page.props as Record<string, unknown>).version ?? ''));

const caso = computed(() => {
    if (props.reason === 'gestita') return 'gestita';
    if (props.reason === 'sorgenti') return 'sorgenti';
    if (props.reason === 'immagine') return props.versione_nuova ? 'immagine_nuova' : 'immagine';
    return 'manuale';
});

const testa = computed(() => ({
    manuale: { titolo: 'Aggiornamenti automatici non disponibili', sotto: 'Questa installazione si aggiorna a mano', icona: Download },
    immagine_nuova: { titolo: `È uscita la ${props.versione_nuova}`, sotto: "Qui si aggiorna cambiando l'immagine", icona: Box },
    immagine: { titolo: "Si aggiorna cambiando l'immagine", sotto: 'Una volta al giorno il programma controlla se è uscita una versione nuova', icona: Box },
    gestita: { titolo: "Gli aggiornamenti li fa chi gestisce l'installazione", sotto: 'Non devi fare niente', icona: ShieldCheck },
    sorgenti: { titolo: 'Questa installazione si aggiorna dal terminale', sotto: 'È una copia dei sorgenti presa con git', icona: Terminal },
})[caso.value]);

// Ogni passo: il testo, con una parte in grassetto dove serve.
const passi = computed<{ prima: string; grassetto?: string; dopo?: string }[]>(() => {
    if (caso.value === 'manuale') {
        return [
            { prima: 'Scarica il file ', grassetto: 'index.php', dopo: ' dal sito ufficiale di KondoManager.' },
            { prima: 'Caricalo nella cartella principale del sito, via FTP o dal gestore dei file.' },
            { prima: 'Apri ', grassetto: 'tuodominio.com/index.php', dopo: '.' },
            { prima: 'Premi «Aggiorna ora» e non chiudere la pagina: i file vengono sostituiti.' },
            { prima: 'Si apre la pagina di conferma (se serve, accedi come amministratore): premi ', grassetto: 'Aggiorna il database', dopo: '.' },
        ];
    }
    if (caso.value === 'immagine_nuova') {
        return [{ prima: "Scarica l'immagine nuova." }, { prima: 'Ricrea il contenitore: i dati restano nel database e nei volumi.' }];
    }
    if (caso.value === 'sorgenti') {
        return [{ prima: 'Apri il terminale nella cartella del programma.' }, { prima: 'Lancia il comando di aggiornamento del README.' }];
    }
    return [];
});

// Il comando del README («Aggiornamento, in un comando solo»), riga per riga come è scritto là.
const comando = [
    'git pull origin main \\',
    ' && composer install --no-dev --optimize-autoloader \\',
    ' && npm install \\',
    ' && npm run build \\',
    ' && php artisan config:clear \\',
    ' && php artisan kondomanager:aggiorna \\',
    ' && php artisan optimize:clear \\',
    ' && php artisan storage:link \\',
    ' && php artisan queue:restart \\',
    ' && echo "OK - aggiornamento completato"',
].join('\n');

const copiato = ref(false);

/** Gli appunti del browser, o il ripiego su un indirizzo http della rete dello studio. */
async function copiaIlComando() {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(comando);
        } else {
            const area = document.createElement('textarea');
            area.value = comando;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            document.body.removeChild(area);
        }
        copiato.value = true;
        setTimeout(() => (copiato.value = false), 2000);
    } catch {
        copiato.value = false;
    }
}

const badge = 'inline-flex items-center rounded-md border border-slate-200 bg-slate-50 px-2 py-px text-xs font-medium text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300';
</script>

<template>
    <Head title="Aggiornamenti" />

    <div class="min-h-screen bg-slate-50 px-4 py-12 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
        <div class="mx-auto w-full max-w-[560px]">
            <div class="overflow-hidden rounded-[14px] border border-slate-200 bg-white shadow-xl shadow-slate-900/5 dark:border-slate-800 dark:bg-slate-900" :data-testid="'aggiornamenti-' + caso">
                <div class="flex items-start gap-3 border-b border-slate-100 px-[22px] pt-[18px] pb-3.5 dark:border-slate-800">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[9px] bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900">
                        <component :is="testa.icona" class="h-4 w-4" />
                    </span>
                    <div>
                        <h1 class="text-[17px] font-semibold" data-testid="titolo">{{ testa.titolo }}</h1>
                        <p class="mt-0.5 text-[13px] text-slate-500 dark:text-slate-400">{{ testa.sotto }}</p>
                    </div>
                </div>

                <div class="flex flex-col gap-3.5 px-[22px] py-4">
                    <div class="flex flex-wrap items-center gap-2 text-[13px]">
                        <template v-if="caso === 'immagine_nuova'">
                            Installata <span :class="badge">{{ versione }}</span>
                            <span class="text-slate-400">→</span>
                            Nuova <span :class="badge" class="border-slate-900 text-slate-900 dark:border-slate-100 dark:text-slate-100">{{ versione_nuova }}</span>
                        </template>
                        <template v-else>
                            Versione installata <span :class="badge">{{ versione }}</span>
                        </template>
                    </div>

                    <ol v-if="passi.length" class="flex flex-col gap-2" data-testid="passi">
                        <li v-for="(passo, i) in passi" :key="i" class="grid grid-cols-[22px_minmax(0,1fr)] gap-2.5 text-[13px]">
                            <span class="flex h-[22px] w-[22px] items-center justify-center rounded-md bg-slate-900 text-xs font-bold text-white dark:bg-slate-100 dark:text-slate-900">{{ i + 1 }}</span>
                            <span class="pt-0.5">{{ passo.prima }}<b v-if="passo.grassetto">{{ passo.grassetto }}</b>{{ passo.dopo }}</span>
                        </li>
                    </ol>

                    <div v-if="caso === 'sorgenti'" class="overflow-hidden rounded-[10px] border border-slate-200 dark:border-slate-800">
                        <pre
                            class="max-w-full overflow-x-auto bg-slate-50 px-3 py-2.5 text-xs leading-relaxed text-slate-700 dark:bg-slate-950/40 dark:text-slate-300"
                            data-testid="comando"
                        >{{ comando }}</pre>
                        <div class="flex justify-end border-t border-slate-200 px-3 py-2 dark:border-slate-800">
                            <Button type="button" variant="outline" size="sm" data-testid="copia-comando" @click="copiaIlComando">
                                <Check v-if="copiato" class="size-3.5" />
                                <Copy v-else class="size-3.5" />
                                {{ copiato ? 'Copiato' : 'Copia il comando' }}
                            </Button>
                        </div>
                    </div>

                    <div v-if="caso === 'immagine_nuova'" class="flex items-start gap-2.5 rounded-[10px] border border-sky-200 bg-sky-50 px-3 py-2.5 text-[13px] text-sky-900 dark:border-sky-900 dark:bg-sky-950/30 dark:text-sky-200">
                        <Info class="mt-0.5 h-4 w-4 shrink-0" />
                        <span>I comandi sono nella guida Docker del tuo sistema.</span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-[22px] py-3 dark:border-slate-800 dark:bg-slate-950/40">
                    <Button as-child variant="outline" size="sm">
                        <Link :href="route('admin.dashboard')">Torna alla dashboard</Link>
                    </Button>
                </div>
            </div>

            <!-- La nota di licenza sotto il riquadro, piccola, come un piè di pagina. -->
            <NotaDiLicenza class="mt-4" />
        </div>
    </div>
</template>

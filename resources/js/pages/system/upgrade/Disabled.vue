<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina degli aggiornamenti quando l'aggiornamento dal pannello è spento, nella cornice delle impostazioni come `Index.vue` (le card con la
 * versione installata, quella nuova quando si conosce e come si aggiorna; sotto, un riquadro con il da farsi), con il testo giusto per
 * l'installazione (`reason` dal server):
 * - `manual_installation`: la procedura manuale, a passi;
 * - `immagine` (Docker), con la versione nuova trovata dal controllo giornaliero: «È uscita la X» e come si cambia l'immagine;
 * - `immagine` senza novità: come si aggiorna, senza dire «sei aggiornato» (il controllo può non aver ancora girato);
 * - `gestita`: gli aggiornamenti li fa chi gestisce l'installazione, non c'è niente da fare;
 * - `sorgenti`: una copia presa con git, che si aggiorna dal terminale con il comando del README (la stessa catena: sono due copie, una prova
 *   controlla che coincidano).
 */
import { computed, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { Box, Check, Copy, Download, Info, ShieldCheck, Terminal } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import IntestazioneAggiornamenti from '@/components/aggiornamento/IntestazioneAggiornamenti.vue';
import AggiornamentoGuide from '@/components/guides/AggiornamentoGuide.vue';
import { AVVISO, PULSANTE_CHIARO, RIGA, RIQUADRO, SPIEGAZIONE_RIGA, TITOLO_RIGA } from '@/components/impostazioni/caselle/classi';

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

// `come` e `icona` vanno nella card «Come si aggiorna»; `titolo` e `sotto` nella testa del riquadro.
const testa = computed(() => ({
    manuale: { titolo: 'Aggiornamenti automatici non disponibili', sotto: 'Questa installazione si aggiorna a mano', come: 'A mano', icona: Download },
    immagine_nuova: { titolo: `È uscita la ${props.versione_nuova}`, sotto: "Qui si aggiorna cambiando l'immagine", come: "Cambiando l'immagine", icona: Box },
    immagine: { titolo: "Si aggiorna cambiando l'immagine", sotto: 'Una volta al giorno il programma controlla se è uscita una versione nuova', come: "Cambiando l'immagine", icona: Box },
    gestita: { titolo: "Gli aggiornamenti li fa chi gestisce l'installazione", sotto: 'Non devi fare niente', come: 'Da chi la gestisce', icona: ShieldCheck },
    sorgenti: { titolo: 'Questa installazione si aggiorna dal terminale', sotto: 'È una copia dei sorgenti presa con git', come: 'Dal terminale', icona: Terminal },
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
const guidaAperta = ref(false);

/** Il riquadro ha un corpo sotto la testa solo dove c'è da fare: i passi, il comando, il rimando alla guida Docker. */
const conCorpo = computed(() => passi.value.length > 0 || caso.value === 'sorgenti' || caso.value === 'immagine_nuova');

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
</script>

<template>
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <Head title="Aggiornamenti" />

        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6" :data-testid="'aggiornamenti-' + caso">
            <!-- La versione nuova ha la sua card solo dove il programma la conosce: il contenitore con il controllo giornaliero. -->
            <IntestazioneAggiornamenti
                :installata="versione"
                :nuova="caso === 'immagine_nuova' ? versione_nuova : undefined"
                :come="testa.come"
                :icona-del-come="testa.icona"
                @guida="guidaAperta = true"
            />

            <section :class="RIQUADRO" data-testid="riquadro-aggiornamento">
                <div class="px-4 py-3 md:px-5">
                    <h2 :class="TITOLO_RIGA" data-testid="titolo">{{ testa.titolo }}</h2>
                    <p :class="['mt-0.5', SPIEGAZIONE_RIGA]">{{ testa.sotto }}</p>
                </div>

                <div v-if="conCorpo" :class="[RIGA, 'space-y-3 border-t border-border']">
                    <ol v-if="passi.length" class="flex flex-col gap-2" data-testid="passi">
                        <li v-for="(passo, i) in passi" :key="i" class="grid grid-cols-[22px_minmax(0,1fr)] gap-2.5 text-[13px] text-foreground">
                            <span class="flex size-[22px] items-center justify-center rounded-md bg-neutral-950 text-xs font-bold text-white dark:bg-white dark:text-neutral-950">{{ i + 1 }}</span>
                            <span class="pt-0.5">{{ passo.prima }}<b v-if="passo.grassetto">{{ passo.grassetto }}</b>{{ passo.dopo }}</span>
                        </li>
                    </ol>

                    <div v-if="caso === 'sorgenti'" class="overflow-hidden rounded-lg border border-border">
                        <pre
                            class="max-w-full overflow-x-auto bg-muted/40 px-3 py-2.5 text-xs leading-relaxed text-foreground"
                            data-testid="comando"
                        >{{ comando }}</pre>
                        <div class="flex justify-end border-t border-border bg-card px-3 py-2">
                            <button type="button" :class="PULSANTE_CHIARO" data-testid="copia-comando" @click="copiaIlComando">
                                <Check v-if="copiato" class="size-3.5 shrink-0" aria-hidden="true" />
                                <Copy v-else class="size-3.5 shrink-0" aria-hidden="true" />
                                {{ copiato ? 'Copiato' : 'Copia il comando' }}
                            </button>
                        </div>
                    </div>

                    <p v-if="caso === 'immagine_nuova'" :class="AVVISO">
                        <Info class="mt-px size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <span>I comandi sono nella guida Docker del tuo sistema.</span>
                    </p>
                </div>
            </section>
        </div>

        <AggiornamentoGuide v-model:open="guidaAperta" />
    </AppLayout>
</template>

<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La guida a cassetto della pagina «Esercizi contabili» (1.13.0-beta.2, Coda 989; decisione 1194), con le tre schede della bozza approvata:
 *
 * - **Gli stati:** in corso, terminato, approvato e bloccato, e che lo stato non si cambia a mano (`Esercizio.php`, gli stati; 1096 per la correzione);
 * - **Fine anno:** i cinque passi del wizard, il pulsante che si accende dal giorno dopo la fine (`AperturaDellEsercizio::pulsante`), nessun controllo
 *   che ferma, niente nel giornale (1082), «Apri gli esercizi» per più condomini;
 * - **Dopo il clic:** il riepilogo dell'apertura (1154), «Le stampe della chiusura» (1185), «Crea il piano rate del …» (1170), le dispense dei sei mesi (art. 1129 c. 9 c.c.).
 *
 * L'anno è quello vero del pulsante dell'apertura («2026/2027» in un anno a cavallo); senza un esercizio in corso la guida dice «il pulsante dell'apertura».
 * Se uno di questi comportamenti cambia, la guida si corregge insieme (e la sua prova, `EserciziGuide.test.ts`).
 */
import { computed } from 'vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { BADGE, GRIGIO, VERDE } from '@/lib/gestionale/esercizi/graficaNuova';
import { CalendarPlus, CalendarRange, CircleCheck, FileText, ListChecks, TriangleAlert } from 'lucide-vue-next';

/** `anno`: l'anno del pulsante dell'apertura; `annoDelPiano`: subito dopo il clic, l'anno appena aperto (il pulsante dell'apertura dice già il prossimo). */
const props = defineProps<{ open: boolean; anno?: string | null; annoDelPiano?: string | null }>();
defineEmits(['update:open']);

/** Un pezzo di frase: testo, o un badge. */
type Parte = string | { badge: string; classi: string };
type Frase = string | Parte[];
const parti = (f: Frase): Parte[] => (typeof f === 'string' ? [f] : f);

interface Sezione { titolo: string; icona: unknown; frasi: Frase[] }

const SCHEDE = computed<Array<{ chiave: 'stati' | 'fine' | 'dopo'; nome: string; sezioni: Sezione[] }>>(() => {
    const apri = props.anno ? `«Apri il ${props.anno}»` : 'Il pulsante dell\'apertura';
    const annoDelPiano = props.annoDelPiano ?? props.anno;
    const piano = annoDelPiano ? `«Crea il piano rate del ${annoDelPiano}»` : '«Crea il piano rate del nuovo esercizio»';

    return [
        {
            chiave: 'stati',
            nome: 'Gli stati',
            sezioni: [
                { titolo: 'Che cosa vuol dire', icona: CircleCheck, frasi: [
                    [{ badge: 'In corso', classi: VERDE }, ' riceve ciò che è datato nel suo periodo; uno solo per condominio.'],
                    [{ badge: 'Terminato', classi: GRIGIO }, ' riceve ancora ciò che è datato nel suo periodo, fino alla chiusura dell\'esercizio.'],
                    [{ badge: 'Approvato', classi: GRIGIO }, ' ', { badge: 'Bloccato', classi: GRIGIO }, ' in sola lettura: una correzione va nell\'in corso, al suo primo giorno.'],
                ] },
                // La 1226 e la Coda 1200: come cambia lo stato, letto nel codice (l'apertura termina l'uscente; «Registra l'approvazione» del rendiconto non cambia lo
                // stato, lo cambia «Approva il …»; «Blocca» ferma un approvato, `ChiusuraDellEsercizio::blocca`).
                { titolo: 'Come cambia lo stato', icona: TriangleAlert, frasi: [
                    'Lo stato non si cambia a mano: lo cambiano i passaggi dell\'anno.',
                    [{ badge: 'In corso', classi: VERDE }, ' → ', { badge: 'Terminato', classi: GRIGIO }, ' con «Apri il …», dal giorno dopo la fine dell\'anno: il nuovo diventa in corso.'],
                    [{ badge: 'Terminato', classi: GRIGIO }, ' → ', { badge: 'Approvato', classi: GRIGIO }, ' con «Approva il …», dopo la delibera dell\'assemblea. «Registra l\'approvazione» del rendiconto da sola non cambia lo stato.'],
                    [{ badge: 'Approvato', classi: GRIGIO }, ' → ', { badge: 'Bloccato', classi: GRIGIO }, ' con «Blocca», quando sono passati i trenta giorni per impugnare. Bloccati sono anche gli esercizi chiusi con le versioni di prima e finiti da più di 180 giorni.'],
                ] },
            ],
        },
        {
            chiave: 'fine',
            nome: 'Fine anno',
            sezioni: [
                { titolo: 'I cinque passi', icona: ListChecks, frasi: ['1 Controlli · 2 Le date · 3 Le gestioni · 4 Il preventivo · 5 Conferma'] },
                { titolo: 'Che cosa succede', icona: CalendarPlus, frasi: [
                    `${apri} si accende dal giorno dopo la fine dell'anno; prima dice da quando.`,
                    'Nessun controllo ferma l\'apertura.',
                    'L\'apertura non scrive nel giornale.',
                    'Più condomini, uno dopo l\'altro: «Apri gli esercizi» nell\'elenco dei condomini.',
                ] },
            ],
        },
        {
            chiave: 'dopo',
            nome: 'Dopo il clic',
            sezioni: [
                { titolo: 'Che cosa trovi', icona: FileText, frasi: [
                    '«Riepilogo dell\'apertura», sotto il nome del nuovo: il PDF di com\'erano le cose al clic.',
                    `${piano}, subito dopo il clic: già compilato, nasce con «Salva il piano».`,
                    '«Le stampe della chiusura», sotto il nome dell\'anno approvato: riepilogo della chiusura, stampa del riporto, fascicolo della versione e rate non pagate; si aprono in una scheda nuova.',
                    '«Approva il …» e la strada della chiusura sopra la tabella: dopo la delibera dell\'assemblea l\'esercizio diventa approvato e il conguaglio va nel nuovo; «Blocca» lo ferma per sempre.',
                    '«Dispense dei sei mesi»: la delibera che dispensa dall\'agire contro chi non paga entro sei mesi dalla fine dell\'esercizio (art. 1129 c. 9 c.c.).',
                ] },
            ],
        },
    ];
});
</script>

<template>
    <Sheet :open="open" @update:open="$emit('update:open', $event)">
        <SheetContent class="w-full overflow-y-auto p-0 sm:w-[460px] sm:max-w-[460px]" data-testid="guida-esercizi">
            <div class="px-5 py-7">
                <SheetHeader class="mb-5">
                    <div class="mb-2 flex items-center gap-3">
                        <div class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300">
                            <CalendarRange class="h-5 w-5" />
                        </div>
                        <SheetTitle class="text-lg font-bold tracking-tight">Guida: gli esercizi</SheetTitle>
                    </div>
                    <SheetDescription class="text-[13px] text-slate-600 dark:text-slate-400">
                        Gli stati di un esercizio, come si apre il nuovo a fine anno e che cosa trovi dopo il clic.
                    </SheetDescription>
                </SheetHeader>

                <Tabs default-value="stati" class="w-full">
                    <TabsList class="mb-4 grid h-auto w-full grid-cols-3">
                        <TabsTrigger v-for="s in SCHEDE" :key="s.chiave" :value="s.chiave">{{ s.nome }}</TabsTrigger>
                    </TabsList>

                    <TabsContent v-for="s in SCHEDE" :key="s.chiave" :value="s.chiave" class="space-y-3 text-[13px] text-slate-700 dark:text-slate-300" :data-scheda="s.chiave">
                        <section v-for="z in s.sezioni" :key="z.titolo" class="rounded-lg border border-slate-200 p-3 dark:border-slate-800" :data-sezione="z.titolo">
                            <h3 class="mb-1.5 flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-400">
                                <component :is="z.icona" class="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />{{ z.titolo }}
                            </h3>
                            <ul class="ml-4 list-disc space-y-1">
                                <li v-for="(f, i) in z.frasi" :key="i" class="leading-snug">
                                    <template v-for="(p, j) in parti(f)" :key="j">
                                        <span v-if="typeof p !== 'string'" :class="[BADGE, p.classi]">{{ p.badge }}</span>
                                        <template v-else>{{ p }}</template>
                                    </template>
                                </li>
                            </ul>
                        </section>
                    </TabsContent>
                </Tabs>
            </div>
        </SheetContent>
    </Sheet>
</template>

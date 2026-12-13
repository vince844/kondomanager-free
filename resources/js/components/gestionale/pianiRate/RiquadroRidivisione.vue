<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Ridividi con il preventivo del nuovo anno» (Coda 1009, tappa 7, decisioni 1233 (4), 1214 e 1352 (4); bozze 1 e 2): sulla pagina del piano, sotto la riga
 * dell'esercizio, il riquadro che dice perché il piano è rimasto nell'anno vecchio con le rate nel nuovo, e la finestra che mostra le cifre di prima e di dopo.
 * Il gesto è uno solo, `ridividi_href`: cambia l'esercizio del piano e lo ricalcola, in una transazione; il server rifiuta se è emessa una rata o c'è un incasso.
 * Il riquadro non c'è se il piano non ha niente da ridividere (`ridivisione` nullo).
 *
 * Decisione 1365 (1): la finestra tiene le cifre di quando si è aperta e il clic rimanda la loro `impronta`. Se nel frattempo sono cambiate il server non scrive
 * e la sua frase compare qui; la pagina si ricarica sotto con le cifre nuove, ma la finestra resta su quelle che si sono viste finché non si riapre.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { GitCompareArrows, LoaderCircle, Scale, Users } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { CONTENUTO_LARGO, CORPO, GRUPPO, TITOLO_GRUPPO, AIUTO, PIEDE, RIEPILOGO, PULSANTI, TESTA, ARANCIO } from '@/components/assemblee/verbale/finestra';
import { condominiCambiano, differenza, fraseDelTotale, fraseDelleCifre, pulsante, sottotitolo, titoloDelRiquadro, type Ridivisione } from '@/lib/gestionale/pianiRate/ridivisione';

const props = defineProps<{ ridivisione: Ridivisione; ridividiHref: string; euro: (centesimi: number) => string }>();

const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-border';
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

const aperta = ref(false);
const nota = ref('');
const inCorso = ref(false);
const errore = ref<string | null>(null);
const mostrata = shallowRef<Ridivisione>(props.ridivisione);

watch(aperta, (v) => { if (v) { mostrata.value = props.ridivisione; nota.value = ''; errore.value = null; } });

const titolo = computed(() => titoloDelRiquadro(props.ridivisione));
const cifre = computed(() => fraseDelleCifre(props.ridivisione, props.euro));

function ridividi() {
    inCorso.value = true;
    errore.value = null;
    router.post(props.ridividiHref, { nota: nota.value.trim() === '' ? null : nota.value.trim(), impronta: mostrata.value.impronta }, {
        preserveScroll: true,
        onError: (e) => { errore.value = Object.values(e)[0] ?? 'Non è stato possibile ridividere il piano.'; },
        onSuccess: () => { aperta.value = false; },
        onFinish: () => { inCorso.value = false; },
    });
}
</script>

<template>
    <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm dark:border-slate-800 dark:bg-slate-950" data-testid="riquadro-ridivisione">
        <div class="flex flex-wrap items-start gap-3">
            <GitCompareArrows class="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" aria-hidden="true" />
            <div class="min-w-[240px] flex-1 space-y-1.5">
                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100" data-testid="ridivisione-titolo">{{ titolo }}</p>
                <p class="rounded-md bg-slate-100 px-2.5 py-1.5 text-xs leading-snug text-slate-600 dark:bg-slate-900 dark:text-slate-300" data-testid="ridivisione-cifre">{{ cifre }}</p>
            </div>
            <button type="button" :class="PULSANTE_CHIARO" data-testid="apri-ridivisione" @click="aperta = true">Ridividi con il preventivo {{ ridivisione.nuovo.anno }}</button>
        </div>
    </div>

    <Dialog :open="aperta" @update:open="(v: boolean) => { if (!inCorso) aperta = v; }">
        <DialogContent :class="CONTENUTO_LARGO" data-testid="finestra-ridivisione">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Ridividi con il preventivo {{ mostrata.nuovo.anno }}</DialogTitle>
                <DialogDescription class="text-xs" data-testid="ridivisione-sottotitolo">{{ sottotitolo(mostrata) }}</DialogDescription>
            </DialogHeader>
            <div :class="CORPO">
                <div v-for="c in mostrata.capitoli" :key="c.id" :class="GRUPPO" :data-capitolo="c.id">
                    <p :class="TITOLO_GRUPPO" class="flex items-center gap-1.5"><Scale class="size-3.5" aria-hidden="true" />{{ c.nome }}: come si divide fra le sottovoci</p>
                    <table class="w-full text-xs tabular-nums">
                        <thead><tr class="text-left text-muted-foreground">
                            <th class="py-1 pr-2 font-medium">Sottovoce</th><th class="py-1 pr-2 text-right font-medium">Oggi</th><th class="py-1 text-right font-medium">Ridivisa</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="s in c.sottovoci" :key="s.id" class="border-t border-border" data-testid="sottovoce-ridivisa">
                                <td class="py-1.5 pr-2">{{ s.nome }}<span v-if="s.tabelle" class="text-muted-foreground"> · {{ s.tabelle }}</span></td>
                                <td class="py-1.5 pr-2 text-right">{{ euro(s.oggi) }}</td>
                                <td class="py-1.5 text-right font-medium">{{ euro(s.dopo) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO" class="flex items-center gap-1.5"><Users class="size-3.5" aria-hidden="true" />Per condòmino, sul piano intero</p>
                    <table class="w-full text-xs tabular-nums" data-testid="persone-ridivise">
                        <thead><tr class="text-left text-muted-foreground">
                            <th class="py-1 pr-2 font-medium">Condòmino</th><th class="py-1 pr-2 text-right font-medium">Oggi</th><th class="py-1 pr-2 text-right font-medium">Ridiviso</th><th class="py-1 text-right font-medium">Per rata</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="p in mostrata.persone" :key="p.id" class="border-t border-border" :data-persona="p.id">
                                <td class="py-1.5 pr-2">{{ p.nome }}</td>
                                <td class="py-1.5 pr-2 text-right">{{ euro(p.oggi) }}</td>
                                <td class="py-1.5 pr-2 text-right"><span class="font-medium">{{ euro(p.dopo) }}</span> <span class="text-muted-foreground">{{ differenza(p.dopo - p.oggi, euro) }}</span></td>
                                <td class="py-1.5 text-right">{{ p.per_rata === null ? '—' : euro(p.per_rata) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p :class="AIUTO" data-testid="ridivisione-totale">{{ fraseDelTotale(mostrata, euro) }}</p>
                </div>

                <div :class="GRUPPO">
                    <label class="grid gap-1 text-xs text-muted-foreground">Perché (facoltativa)
                        <Textarea v-model="nota" rows="2" maxlength="500" placeholder="Es. l'assemblea ha approvato il preventivo 2026" aria-label="Perché" data-testid="ridivisione-nota" />
                    </label>
                    <p :class="AIUTO">Resta nella storia del piano, con le cifre di prima e di dopo.</p>
                    <p v-if="errore" :class="ARANCIO" role="alert" data-testid="ridivisione-errore">{{ errore }}</p>
                </div>
            </div>
            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="ridivisione-riepilogo">{{ condominiCambiano(mostrata) }}</p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_CHIARO" :disabled="inCorso" data-azione="annulla-ridivisione" @click="aperta = false">Annulla</button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="inCorso" data-azione="ridividi" @click="ridividi">
                        <LoaderCircle v-if="inCorso" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" /><GitCompareArrows v-else class="size-3.5 shrink-0" aria-hidden="true" />{{ pulsante(mostrata) }}
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>

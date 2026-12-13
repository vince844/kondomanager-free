<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Prepara il piano della differenza» (1.13.0-beta.3, tappa 7, Coda 962, decisione 1352 (1)): le voci salite con la differenza, le rate non ancora emesse
 * alle stesse scadenze, e per ogni condòmino la differenza, la rata nuova e la rata di oggi (le cifre le dà il motore sul server, in una prova che si annulla).
 * Il nome si scrive; «Crea il piano» manda il nome e l'impronta di ciò che la finestra mostra, e il server ricalcola tutto: il piano nasce da approvare, come gli
 * altri, e la pagina porta al piano nuovo.
 *
 * Decisione 1365 (1): se dopo l'apertura è cambiato qualcosa (un'altra rata emessa, il preventivo, i millesimi) il server non crea niente e la sua frase compare
 * qui. La finestra tiene ciò che ha mostrato all'apertura: dopo il rifiuto la pagina si ricarica senza la lettura della finestra, e si rivede solo riaprendola.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { CONTENUTO_LARGO, CORPO, GRUPPO, PIEDE, PULSANTI, TESTA, ARANCIO } from '@/components/assemblee/verbale/finestra';
import { euro as euroIntero } from '@/lib/gestionale/fatture/fatturaRettificata';
import { giornoItaliano } from '@/lib/giorno';

export interface FinestraDifferenza {
    nome: string;
    anno: string;
    piano: { id: number; nome: string };
    voci: Array<{ id: number; nome: string; capitolo: string | null; differenza: number; preventivo: number; chiesto: number }>;
    totale: number;
    rate: { numero: number; dal: string; al: string };
    persone: Array<{ nome: string; differenza: number; per_rata: number; di_oggi: number; da: number }>;
    ultima_diversa: boolean;
    errore: string | null;
    da_mese?: string;
    /** L'impronta di ciò che la finestra mostra, fatta dal server: il clic la rimanda (null se la prova del motore non è riuscita). */
    impronta: string | null;
}

const props = defineProps<{ open: boolean; dati: FinestraDifferenza | null; href: string }>();
const emit = defineEmits<{ (e: 'update:open', aperta: boolean): void }>();

const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50';
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50';

const euro = (c: number) => euroIntero(c);
const nome = ref('');
const inCorso = ref(false);
const errore = ref<string | null>(null);
const mostrati = shallowRef<FinestraDifferenza | null>(null);

function prendi() {
    mostrati.value = props.dati;
    nome.value = props.dati?.nome ?? '';
    errore.value = null;
    inCorso.value = false;
}
watch(() => props.open, (aperta) => { if (aperta) prendi(); }, { immediate: true });
// Aperta prima che arrivi la lettura: la prende appena c'è.
watch(() => props.dati, (d) => { if (props.open && mostrati.value === null && d) prendi(); });

const rate = computed(() => mostrati.value?.rate.numero ?? 0);
const fraseDelPiede = computed(() => mostrati.value
    ? `${euro(mostrati.value.totale)} in ${rate.value} ${rate.value === 1 ? 'rata' : 'rate'}. Il piano nasce da approvare, come gli altri.` : '');

function crea() {
    const dati = mostrati.value;
    if (!dati || inCorso.value || nome.value.trim() === '' || dati.errore) return;
    inCorso.value = true;
    errore.value = null;
    router.post(props.href, { nome: nome.value.trim(), impronta: dati.impronta, piano_id: dati.piano.id }, {
        onError: (e) => { errore.value = Object.values(e)[0] as string; },
        onFinish: () => { inCorso.value = false; },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="(v: boolean) => { if (!inCorso) emit('update:open', v); }">
        <DialogContent :class="CONTENUTO_LARGO" data-testid="finestra-piano-della-differenza">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Prepara il piano della differenza</DialogTitle>
                <DialogDescription class="text-xs">Un piano sulle rate che mancano, per la differenza delle voci salite.</DialogDescription>
            </DialogHeader>
            <div v-if="mostrati" :class="CORPO">
                <div :class="GRUPPO">
                    <label class="grid gap-1 text-xs text-muted-foreground">Nome del piano
                        <input v-model="nome" type="text" maxlength="255" class="h-[30px] rounded-lg border border-neutral-300 bg-card px-2.5 text-[13px] text-foreground" aria-label="Nome del piano" data-testid="nome-del-piano">
                    </label>
                    <p v-if="errore" class="text-xs text-red-600" role="alert" data-testid="errore-differenza">{{ errore }}</p>
                    <p v-if="mostrati.errore" :class="ARANCIO" role="alert"><span>{{ mostrati.errore }}</span></p>
                </div>
                <div :class="GRUPPO">
                    <p class="text-xs font-semibold text-muted-foreground">Le voci salite</p>
                    <table class="w-full text-xs" data-testid="voci-salite">
                        <tbody>
                            <tr v-for="v in mostrati.voci" :key="v.id" class="border-t border-border tabular-nums first:border-t-0">
                                <td class="py-1.5 pr-2 break-words">{{ v.nome }}<span v-if="v.capitolo" class="text-muted-foreground"> · {{ v.capitolo }}</span></td>
                                <td class="py-1.5 text-right">+ {{ euro(v.differenza) }}</td>
                            </tr>
                            <tr class="border-t border-border font-semibold tabular-nums"><td class="py-1.5 pr-2">Totale</td><td class="py-1.5 text-right" data-testid="totale-differenza">{{ euro(mostrati.totale) }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <div :class="GRUPPO">
                    <p class="text-xs font-semibold text-muted-foreground">Le rate</p>
                    <p class="text-xs text-foreground" data-testid="rate-della-differenza">
                        {{ rate }} {{ rate === 1 ? 'rata' : 'rate' }}, le non ancora emesse di «{{ mostrati.piano.nome }}», alle stesse scadenze: dal {{ giornoItaliano(mostrati.rate.dal) }} al {{ giornoItaliano(mostrati.rate.al) }}.
                    </p>
                </div>
                <div v-if="mostrati.persone.length" :class="GRUPPO">
                    <p class="text-xs font-semibold text-muted-foreground">Che cosa cambia per ogni condòmino</p>
                    <!-- Telefono: un condòmino per blocco; da sm in su la tabella. -->
                    <div class="sm:hidden" data-testid="persone-della-differenza-telefono">
                        <div v-for="p in mostrati.persone" :key="`t-${p.nome}`" class="space-y-0.5 border-t border-border py-2 text-xs tabular-nums">
                            <p class="flex justify-between gap-3"><span class="font-medium">{{ p.nome }}</span><span>differenza {{ euro(p.differenza) }}</span></p>
                            <p class="flex justify-between gap-3 text-muted-foreground"><span>Da {{ mostrati.da_mese }}</span><span>{{ euro(p.di_oggi) }} + {{ euro(p.per_rata) }} = <strong class="text-foreground">{{ euro(p.da) }}</strong></span></p>
                        </div>
                    </div>
                    <div class="hidden overflow-x-auto sm:block">
                        <table class="w-full min-w-[460px] text-xs" data-testid="persone-della-differenza">
                            <thead><tr class="text-left text-muted-foreground">
                                <th class="py-1 pr-2 font-medium">Condòmino</th><th class="py-1 pr-2 text-right font-medium">Differenza</th>
                                <th class="py-1 pr-2 text-right font-medium">Per rata</th><th class="py-1 pr-2 text-right font-medium">Rata di oggi</th><th class="py-1 text-right font-medium">Da {{ mostrati.da_mese }}</th>
                            </tr></thead>
                            <tbody>
                                <tr v-for="p in mostrati.persone" :key="p.nome" class="border-t border-border tabular-nums">
                                    <td class="py-1.5 pr-2 break-words">{{ p.nome }}</td><td class="py-1.5 pr-2 text-right">{{ euro(p.differenza) }}</td>
                                    <td class="py-1.5 pr-2 text-right">{{ euro(p.per_rata) }}</td><td class="py-1.5 pr-2 text-right">{{ euro(p.di_oggi) }}</td><td class="py-1.5 text-right font-medium">{{ euro(p.da) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-if="mostrati.ultima_diversa" class="text-[11px] text-muted-foreground">Le prime rate possono avere un centesimo in più: il totale quadra.</p>
                </div>
            </div>
            <div :class="PIEDE">
                <p class="min-w-[120px] flex-1 text-[13px] text-muted-foreground tabular-nums" data-testid="riepilogo-differenza">{{ fraseDelPiede }}</p>
                <div :class="PULSANTI">
                    <button type="button" :class="PULSANTE_CHIARO" :disabled="inCorso" data-azione="annulla-differenza" @click="emit('update:open', false)">Annulla</button>
                    <button type="button" :class="PULSANTE_NERO" :disabled="inCorso || !mostrati || !!mostrati.errore || nome.trim() === ''" data-azione="crea-il-piano" @click="crea">
                        <LoaderCircle v-if="inCorso" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />Crea il piano
                    </button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>

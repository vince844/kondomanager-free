<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La finestra «Aggiungi a un condominio» / «Togli da un condominio» dell'elenco delle anagrafiche (decisione 943, la bozza
 * approvata): il condominio dal menu con la ricerca, poi l'anteprima di chi entra o esce e di chi resta com'è, e il
 * riquadro azzurro con ciò che cambia nel portale. I condomini, le unità e chi ha ancora quote o saldi (Coda 1125) arrivano
 * dal server quando la finestra si apre (prop `Inertia::optional` dell'elenco); i conti dell'anteprima sono in
 * `lib/anagrafiche/azioniInBlocco.ts`.
 */
import { computed, ref, watch } from 'vue';
import { Check, Info, X } from 'lucide-vue-next';
import MenuFiltroSelect from '@/components/MenuFiltroSelect.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    anteprimaAggiungi,
    anteprimaTogli,
    elencoNomi,
    opzioniAggiungi,
    opzioniTogli,
    type PersonaScelta,
    type UnitaInCorso,
} from '@/lib/anagrafiche/azioniInBlocco';
import { ICONA, PULSANTE_CHIARO } from '@/lib/finestre/pulsanti';

const props = defineProps<{
    open: boolean;
    tipo: 'aggiungi' | 'togli';
    persone: PersonaScelta[];
    // `null` finché il server non li ha mandati.
    condomini: Array<{ id: number; nome: string }> | null;
    unita: UnitaInCorso[] | null;
    // Le coppie persona–condominio con quote o saldi (Coda 1125); `null` finché il server non le ha mandate.
    quoteOSaldi: UnitaInCorso[] | null;
    inCorso: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:open', aperta: boolean): void;
    (e: 'conferma', condominioId: number): void;
}>();

const scelta = ref<string | null>(null);

watch(
    () => [props.open, props.tipo] as const,
    ([aperta]) => {
        if (aperta) scelta.value = null;
    },
);

const aggiungi = computed(() => props.tipo === 'aggiungi');
const quante = computed(() => props.persone.length);
const persone = computed(() => `${quante.value} ${quante.value === 1 ? 'persona' : 'persone'}`);
const caricamento = computed(() => (aggiungi.value ? props.condomini === null : props.unita === null || props.quoteOSaldi === null));

function anteprimaDelTogli(id: number) {
    return anteprimaTogli(props.persone, id, props.unita ?? [], props.quoteOSaldi ?? []);
}

const opzioni = computed(() => (aggiungi.value ? opzioniAggiungi(props.persone, props.condomini ?? []) : opzioniTogli(props.persone)));
const condominioId = computed(() => (scelta.value ? Number(scelta.value) : null));

interface Gruppo {
    chiave: string;
    pallino: string;
    titolo: string;
    nomi: string;
    motivo?: string;
}

const gruppi = computed<Gruppo[]>(() => {
    const id = condominioId.value;
    if (id === null) return [];
    const nomi = (lista: PersonaScelta[]) => elencoNomi(lista.map((p) => p.nome));
    const lista: Array<Gruppo & { n: number }> = [];
    if (aggiungi.value) {
        const a = anteprimaAggiungi(props.persone, id);
        lista.push({ chiave: 'entrano', n: a.entrano.length, pallino: 'bg-emerald-500', titolo: `Entra${a.entrano.length === 1 ? '' : 'no'} ${a.entrano.length}`, nomi: nomi(a.entrano) });
        lista.push({
            chiave: 'gia',
            n: a.gia.length,
            pallino: 'bg-slate-400',
            titolo: a.gia.length === 1 ? "C'è già 1" : `Ci sono già ${a.gia.length}`,
            nomi: nomi(a.gia),
            motivo: a.gia.length === 1 ? "resta com'è" : 'restano come sono',
        });
    } else {
        const t = anteprimaDelTogli(id);
        lista.push({ chiave: 'escono', n: t.escono.length, pallino: 'bg-emerald-500', titolo: `Esc${t.escono.length === 1 ? 'e' : 'ono'} ${t.escono.length}`, nomi: nomi(t.escono) });
        lista.push({
            chiave: 'restano',
            n: t.restano.length,
            pallino: 'bg-amber-500',
            titolo: `Resta${t.restano.length === 1 ? '' : 'no'} ${t.restano.length}`,
            nomi: nomi(t.restano),
            motivo: t.restano.length === 1 ? 'ha unità in questo condominio' : 'hanno unità in questo condominio',
        });
        lista.push({
            chiave: 'con_dati',
            n: t.conDati.length,
            pallino: 'bg-amber-500',
            titolo: `Resta${t.conDati.length === 1 ? '' : 'no'} ${t.conDati.length}`,
            nomi: nomi(t.conDati),
            motivo: t.conDati.length === 1 ? 'ha ancora quote o saldi in questo condominio' : 'hanno ancora quote o saldi in questo condominio',
        });
        lista.push({
            chiave: 'fuori',
            n: t.fuori.length,
            pallino: 'bg-slate-400',
            titolo: `Non c'entra${t.fuori.length === 1 ? '' : 'no'} ${t.fuori.length}`,
            nomi: nomi(t.fuori),
            motivo: 'non sono in questo condominio',
        });
    }
    return lista.filter((g) => g.n > 0);
});

const daFare = computed(() => {
    const id = condominioId.value;
    if (id === null) return 0;
    return aggiungi.value ? anteprimaAggiungi(props.persone, id).entrano.length : anteprimaDelTogli(id).escono.length;
});

function conferma(): void {
    if (condominioId.value === null || daFare.value === 0 || props.inCorso) return;
    emit('conferma', condominioId.value);
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent data-finestra-condominio-blocco :data-tipo="tipo" class="sm:max-w-lg">
            <DialogHeader class="text-left">
                <DialogTitle>{{ aggiungi ? `Aggiungi ${persone} a un condominio` : `Togli ${persone} da un condominio` }}</DialogTitle>
                <DialogDescription>
                    {{ aggiungi ? 'Le persone tengono i condomini che hanno già.' : 'Solo chi lì non ha unità, quote o saldi; chi li ha resta.' }}
                </DialogDescription>
            </DialogHeader>

            <div>
                <label for="condominio-blocco" class="mb-1.5 block text-xs font-semibold text-foreground">Condominio</label>
                <MenuFiltroSelect
                    id="condominio-blocco"
                    v-model="scelta"
                    :options="opzioni"
                    :loading="caricamento"
                    placeholder="Scegli un condominio"
                    placeholder-ricerca="Cerca un condominio…"
                    testo-vuoto="Nessun condominio trovato"
                    aria-label="Scegli un condominio"
                    :clearable="false"
                    altezza-media
                />
            </div>

            <div v-if="gruppi.length > 0" data-anteprima-blocco class="space-y-2.5 rounded-lg border border-border bg-muted/40 p-3">
                <div v-for="g in gruppi" :key="g.chiave" :data-gruppo="g.chiave">
                    <p class="flex items-center gap-2 text-xs font-semibold text-foreground">
                        <span class="size-1.5 shrink-0 rounded-full" :class="g.pallino" aria-hidden="true" />
                        {{ g.titolo }}
                    </p>
                    <p class="mt-0.5 pl-3.5 text-[13px] leading-snug text-muted-foreground">{{ g.nomi }}{{ g.motivo ? `: ${g.motivo}` : '' }}</p>
                </div>
            </div>

            <div class="flex gap-2 rounded-lg border border-sky-200 bg-sky-50 p-3 text-[13px] leading-snug text-sky-800 dark:border-sky-800/70 dark:bg-sky-950/35 dark:text-sky-300">
                <Info class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                <p v-if="aggiungi">
                    Nel portale, chi ha l'accesso vede da subito ciò che lo studio pubblica per questo condominio: comunicazioni, segnalazioni,
                    documenti e agenda. Le unità non cambiano. La «Storia» di ogni persona registra l'aggiunta.
                </p>
                <p v-else>
                    Nel portale, chi ha l'accesso non vede più ciò che lo studio pubblica per questo condominio. Le unità si tolgono solo con un
                    passaggio di proprietà. La «Storia» di ogni persona registra la modifica.
                </p>
            </div>

            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    data-conferma-blocco
                    :disabled="daFare === 0 || inCorso"
                    class="inline-flex h-[30px] cursor-pointer items-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
                    @click="conferma"
                >
                    <Check class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ aggiungi ? 'Aggiungi' : 'Togli' }}{{ daFare > 0 ? ` ${daFare}` : '' }}</span>
                </button>
                <button
                    type="button"
                    data-annulla-blocco
                    :class="PULSANTE_CHIARO"
                    @click="emit('update:open', false)"
                >
                    <X :class="ICONA" aria-hidden="true" />
                    <span>Annulla</span>
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>

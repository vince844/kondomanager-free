<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il riquadro «Spese che hai assegnato tu a chi vende»: la spesa di una sola unità che l'amministratore ha dato nel piano a chi esce («chi indico io»), e
 * come va dopo l'atto. Quattro strade, con «Resta» già scelta e consigliata: resta tutta a chi esce, si divide per giorni, passa tutta a chi entra, due
 * importi a mano (la somma deve fare la parte di chi esce). Sotto, la nota facoltativa del perché.
 *
 * Il riquadro non calcola niente: le cifre di ogni strada le scrive il server (`SpeseAssegnateNelPassaggio::elenco`), e la somma dei due importi la controlla
 * lui. Qui si sceglie e si scrive.
 */
import { computed } from 'vue';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import InputError from '@/components/InputError.vue';
import type { SceltaSpesaAssegnata, SceltaSpesaDelModulo, SpesaAssegnata } from '@/types/gestionale/passaggi';

const props = defineProps<{
    spese: SpesaAssegnata[];
    modelValue: Record<number, SceltaSpesaDelModulo>;
    /** Vendita o donazione: «a chi vende», «dopo la vendita»; nell'usufrutto «a chi esce», «dopo l'atto». */
    vendita: boolean;
    errori?: Record<string, string | undefined>;
}>();
const emit = defineEmits<{ (e: 'update:modelValue', v: Record<number, SceltaSpesaDelModulo>): void }>();

const vuota = (s: SpesaAssegnata): SceltaSpesaDelModulo => ({ scelta: s.scelta ?? 'resta', importo_uscente: '', importo_entrante: '', nota: s.nota ?? '' });
const di = (s: SpesaAssegnata): SceltaSpesaDelModulo => props.modelValue[s.riga_fattura_id] ?? vuota(s);
function cambia(s: SpesaAssegnata, campo: keyof SceltaSpesaDelModulo, valore: string) {
    emit('update:modelValue', { ...props.modelValue, [s.riga_fattura_id]: { ...di(s), [campo]: valore } });
}

const uscenti = computed(() => [...new Set(props.spese.map((s) => s.uscente))]);
const titolo = computed(() => props.vendita ? 'Spese che hai assegnato tu a chi vende' : 'Spese che hai assegnato tu a chi esce');
const descrizione = computed(() => {
    const chi = uscenti.value.join(' e ');
    const una = props.spese.length === 1;
    return `Nel piano rate hai dato a ${chi} ${una ? 'una spesa' : 'delle spese'} di una sola unità. Scegli come ${una ? 'va' : 'vanno'} dopo ${props.vendita ? 'la vendita' : 'l\'atto'}.`;
});

interface Strada { valore: SceltaSpesaAssegnata; nome: string; cifre: string | null }
function strade(s: SpesaAssegnata): Strada[] {
    const g = s.scelte.giorni;
    return [
        { valore: 'resta', nome: `Resta tutta a ${s.uscente}`, cifre: `${s.uscente} ${s.scelte.resta.uscente_formattato} · ${s.entrante} ${s.scelte.resta.entrante_formattato}` },
        { valore: 'giorni', nome: 'Si divide per giorni', cifre: `${s.uscente} ${g.uscente_formattato} (${g.giorni_uscente} giorni) · ${s.entrante} ${g.entrante_formattato} (${g.giorni_entrante} giorni)` },
        { valore: 'passa', nome: `Passa tutta a ${s.entrante}`, cifre: `${s.uscente} ${s.scelte.passa.uscente_formattato} · ${s.entrante} ${s.scelte.passa.entrante_formattato}` },
        { valore: 'a_mano', nome: 'Due importi a mano', cifre: `La somma deve fare ${s.parte_formattata}.` },
    ];
}
const errore = (s: SpesaAssegnata) => props.errori?.[`spese_assegnate.${s.riga_fattura_id}`] ?? null;
</script>

<template>
    <Card v-if="spese.length" class="border-dashed shadow-sm bg-slate-50/50 dark:bg-slate-900/20" data-testid="spese-assegnate">
        <CardHeader class="pb-3 border-b border-dashed mb-4">
            <CardTitle class="text-base font-semibold text-slate-800 dark:text-slate-200">{{ titolo }}</CardTitle>
            <CardDescription>{{ descrizione }}</CardDescription>
        </CardHeader>
        <CardContent class="space-y-6">
            <div v-for="s in spese" :key="s.riga_fattura_id" class="space-y-3" :data-testid="`spesa-assegnata-${s.riga_fattura_id}`">
                <p class="text-sm text-slate-800 dark:text-slate-200">
                    <span class="font-semibold">{{ s.descrizione }} · {{ s.importo_formattato }}</span>
                    <span class="ml-1.5 text-slate-500 dark:text-slate-400">fattura del {{ s.fattura_del }} · piano «{{ s.piano }}»</span>
                </p>
                <p v-if="s.parte !== s.importo" class="text-xs text-slate-500 dark:text-slate-400">La parte di {{ s.uscente }} è {{ s.parte_formattata }}: si sceglie come va questa.</p>

                <div class="space-y-2" role="radiogroup" :aria-label="`Come va la spesa ${s.descrizione}`">
                    <label v-for="st in strade(s)" :key="st.valore"
                        class="flex items-start gap-3 rounded-lg border p-3 cursor-pointer transition-all"
                        :class="di(s).scelta === st.valore
                            ? 'bg-white border-slate-900 ring-1 ring-slate-900 dark:bg-slate-950 dark:border-slate-200 dark:ring-slate-200'
                            : 'bg-white border-slate-200 hover:bg-slate-50 dark:bg-slate-950 dark:border-slate-700 dark:hover:bg-slate-900'"
                        :data-testid="`strada-${st.valore}`">
                        <input type="radio" :name="`spesa-${s.riga_fattura_id}`" :value="st.valore" :checked="di(s).scelta === st.valore"
                            class="w-4 h-4 mt-0.5 accent-slate-900 dark:accent-slate-200"
                            @change="cambia(s, 'scelta', st.valore)" />
                        <span class="min-w-0 flex-1 space-y-1">
                            <span class="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-900 dark:text-slate-100">
                                {{ st.nome }}
                                <span v-if="st.valore === s.consigliata" class="rounded-md border border-slate-300 px-1.5 py-0.5 text-xs font-medium text-slate-700 dark:border-slate-600 dark:text-slate-300">Consigliata</span>
                            </span>
                            <span class="block text-[13px] text-slate-600 dark:text-slate-400" data-testid="cifre">{{ st.cifre }}</span>
                            <span v-if="st.valore === 'a_mano'" class="flex flex-wrap items-center gap-x-4 gap-y-2 pt-1">
                                <span class="flex items-center gap-2 text-[13px] text-slate-700 dark:text-slate-300">
                                    {{ s.uscente }}
                                    <Input :model-value="di(s).importo_uscente" inputmode="decimal" placeholder="€ 0,00" class="h-8 w-28 text-sm" data-testid="importo-uscente"
                                        @focus="di(s).scelta !== 'a_mano' && cambia(s, 'scelta', 'a_mano')"
                                        @update:model-value="(v) => cambia(s, 'importo_uscente', String(v))" />
                                </span>
                                <span class="flex items-center gap-2 text-[13px] text-slate-700 dark:text-slate-300">
                                    {{ s.entrante }}
                                    <Input :model-value="di(s).importo_entrante" inputmode="decimal" placeholder="€ 0,00" class="h-8 w-28 text-sm" data-testid="importo-entrante"
                                        @focus="di(s).scelta !== 'a_mano' && cambia(s, 'scelta', 'a_mano')"
                                        @update:model-value="(v) => cambia(s, 'importo_entrante', String(v))" />
                                </span>
                            </span>
                        </span>
                    </label>
                </div>
                <InputError :message="errore(s) ?? undefined" />

                <p v-if="s.riserva" class="text-xs leading-relaxed text-slate-600 dark:text-slate-400" data-testid="nota-riserva">
                    Con la riserva d'usufrutto l'ordinaria spetta per legge all'usufruttuario (art. 1004 c.c.), e verso il condominio i due rispondono insieme
                    (art. 67 disp. att. c.c.). Fra loro possono decidere diversamente: il programma consiglia «Resta».
                </p>

                <div class="space-y-1.5">
                    <label :for="`nota-spesa-${s.riga_fattura_id}`" class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                        Perché questa scelta <span class="font-normal text-slate-400">(facoltativo)</span>
                    </label>
                    <Textarea :id="`nota-spesa-${s.riga_fattura_id}`" :model-value="di(s).nota" rows="2" maxlength="2000" class="text-sm" data-testid="nota-spesa"
                        @update:model-value="(v) => cambia(s, 'nota', String(v))" />
                    <p class="text-xs text-slate-500 dark:text-slate-400">Resta scritta nel passaggio e nel registro delle modifiche, con chi l'ha scritta e quando.</p>
                </div>
            </div>
        </CardContent>
    </Card>
</template>

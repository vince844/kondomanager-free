<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modifica comunicazione» del condòmino con i permessi in più, nella forma di «Modifica comunicazione» dello studio (decisione 1547 (3)):
 * in alto «‹ Bacheca» e «Guida», i campi in riquadri, «Salva» e «Annulla» in fondo. I campi sono quelli di prima
 * (`UpdateUserComunicazioneRequest`): l'oggetto, il testo, i condomini, la priorità, «In evidenza» e «Privata». Gli allegati si
 * aggiungono dalla pagina della comunicazione, come prima.
 */
import { computed, onMounted, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import InputError from '@/components/InputError.vue';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
import MenuFiltroMultiSelect, { type OpzioneMultiSelect } from '@/components/MenuFiltroMultiSelect.vue';
import AvvisoDelPortale from '@/components/portale/telaio/AvvisoDelPortale.vue';
import BarraDelDettaglio from '@/components/portale/dettaglio/BarraDelDettaglio.vue';
import BarreDelModulo from '@/components/portale/moduli/BarreDelModulo.vue';
import GuidaDelModulo from '@/components/portale/moduli/GuidaDelModulo.vue';
import SezioneDelModulo from '@/components/portale/moduli/SezioneDelModulo.vue';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { usePermission } from '@/composables/permissions';
import { usePuliziaErrori } from '@/composables/usePuliziaErrori';
import { priorityConstants } from '@/lib/comunicazioni/constants';
import { CAMPO, CAMPO_ERRATO, CAMPO_LUNGO } from '@/lib/moduli/campi';
import { PUNTO_DELLA_PRIORITA } from '@/lib/portale/moduli';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { Comunicazione } from '@/types/comunicazioni';

defineOptions({ name: 'ComunicazioniEditDelCondomino' });

/** Un condominio del menu: dal server arriva come `{ value, label }` (`CondominioOptionsResource`). */
type CondominioDelMenu = { value?: number | string; label?: string; id?: number; nome?: string };

const props = defineProps<{
    comunicazione: Comunicazione;
    condomini: CondominioDelMenu[];
}>();

const { generateRoute } = usePermission();

const form = useForm({
    subject: props.comunicazione?.subject ?? '',
    description: props.comunicazione?.description ?? '',
    priority: props.comunicazione?.priority ?? '',
    condomini_ids: props.comunicazione?.condomini?.options?.map((c) => c.value) ?? [],
    is_featured: !!props.comunicazione?.is_featured,
    is_private: !!props.comunicazione?.is_private,
});

onMounted(() => {
    form.condomini_ids = props.comunicazione?.condomini?.options?.map((c) => c.value) ?? [];
});

const guidaAperta = ref(false);
const elenco = computed(() => route(generateRoute('comunicazioni.index')));

const opzioniCondomini = computed<OpzioneMultiSelect[]>(() =>
    (props.condomini ?? []).map((c) => ({ value: Number(c.value ?? c.id), label: String(c.label ?? c.nome ?? '') })),
);

const opzioniPriorita = computed<OpzioneFiltroSelect[]>(() =>
    [...priorityConstants].reverse().map((p) => ({ value: p.value, label: p.label, dot: PUNTO_DELLA_PRIORITA[p.value] })),
);

// Il messaggio se ne va quando il campo cambia, non quando riceve il cursore: il salto al primo errore ce lo porta, e lo avrebbe cancellato.
usePuliziaErrori(form);

function cambiaPriorita(valore: string | null): void {
    if (valore) form.priority = valore;
}

function cambiaCondomini(valori: Array<string | number>): void {
    form.condomini_ids = valori.map((v) => Number(v));
}

const submit = () => {
    form.put(route(generateRoute('comunicazioni.update'), { id: props.comunicazione.id }), {
        preserveScroll: true,
        onError: (errori) => {
            scorriAlPrimoErrore(errori);
        },
    });
};
</script>

<template>
    <Head :title="trans('comunicazioni.header.edit_communication_head')" />

    <PortaleLayout>
        <AvvisoDelPortale />

        <form class="space-y-5 pb-24 lg:pb-0" novalidate @submit.prevent="submit">
            <h1 class="sr-only">{{ trans('comunicazioni.header.edit_communication_title') }}</h1>

            <BarraDelDettaglio :torna-href="elenco" :torna-testo="trans('portale.bacheca.azioni.torna')" torna-azione="bacheca" @guida="guidaAperta = true" />

            <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-[minmax(0,2fr)_minmax(0,340px)]">
                <div class="min-w-0 space-y-4">
                    <SezioneDelModulo :titolo="trans('portale.moduli.comunicazione.sezione')" :nota="trans('portale.moduli.obbligatori')">
                        <div class="space-y-1.5">
                            <label for="subject" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('comunicazioni.label.subject') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <Input
                                id="subject"
                                v-model="form.subject"
                                :class="[CAMPO, form.errors.subject ? CAMPO_ERRATO : '']"
                                :placeholder="trans('comunicazioni.placeholder.subject')"
                            />
                            <InputError :message="form.errors.subject" />
                        </div>

                        <div class="space-y-1.5">
                            <label for="description" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('comunicazioni.label.description') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <Textarea
                                id="description"
                                v-model="form.description"
                                :class="[CAMPO_LUNGO, 'min-h-[12rem]', form.errors.description ? CAMPO_ERRATO : '']"
                                :placeholder="trans('comunicazioni.placeholder.description')"
                            />
                            <InputError :message="form.errors.description" />
                        </div>
                    </SezioneDelModulo>
                </div>

                <div class="min-w-0 space-y-4">
                    <SezioneDelModulo :titolo="trans('comunicazioni.label.buildings')">
                        <div class="space-y-1.5">
                            <label for="condomini_ids" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('comunicazioni.label.buildings') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <MenuFiltroMultiSelect
                                id="condomini_ids"
                                :model-value="form.condomini_ids"
                                :options="opzioniCondomini"
                                :placeholder="trans('comunicazioni.placeholder.buildings')"
                                :placeholder-ricerca="trans('portale.moduli.cerca')"
                                :testo-vuoto="trans('comunicazioni.table.no_results')"
                                :etichetta-singolare="trans('portale.moduli.condominio_scelto')"
                                :etichetta-plurale="trans('portale.moduli.condomini_scelti')"
                                :errore="Boolean(form.errors.condomini_ids)"
                                @update:model-value="cambiaCondomini"
                            />
                            <InputError :message="form.errors.condomini_ids" />
                        </div>
                    </SezioneDelModulo>

                    <SezioneDelModulo :titolo="trans('portale.moduli.comunicazione.opzioni')">
                        <div class="space-y-1.5">
                            <div class="flex min-h-[20px] items-center gap-1.5">
                                <label for="priority" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                    <span>{{ trans('comunicazioni.label.priority') }}</span>
                                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </label>
                                <SuggerimentoDellaI :testo="trans('comunicazioni.tooltip.priority')" />
                            </div>
                            <MenuFiltroSelect
                                id="priority"
                                :model-value="form.priority || null"
                                :options="opzioniPriorita"
                                :placeholder="trans('comunicazioni.placeholder.priority')"
                                :searchable="false"
                                :clearable="false"
                                altezza-media
                                :errore="Boolean(form.errors.priority)"
                                @update:model-value="cambiaPriorita"
                            />
                            <InputError :message="form.errors.priority" />
                        </div>

                        <div class="divide-y divide-border/60 border-t border-border/70">
                            <div class="flex items-start justify-between gap-3 py-3.5">
                                <label for="is_featured" class="cursor-pointer">
                                    <span class="block text-[13px] font-medium text-foreground">{{ trans('comunicazioni.label.featured') }}</span>
                                    <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ trans('comunicazioni.tooltip.featured') }}</span>
                                </label>
                                <Switch id="is_featured" v-model="form.is_featured" size="sm" class="mt-0.5 shrink-0" />
                            </div>

                            <div class="flex items-start justify-between gap-3 pt-3.5">
                                <label for="is_private" class="cursor-pointer">
                                    <span class="block text-[13px] font-medium text-foreground">{{ trans('comunicazioni.label.private') }}</span>
                                    <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ trans('comunicazioni.tooltip.private') }}</span>
                                </label>
                                <Switch id="is_private" v-model="form.is_private" size="sm" class="mt-0.5 shrink-0" />
                            </div>
                        </div>
                    </SezioneDelModulo>
                </div>
            </div>

            <BarreDelModulo
                :in-corso="form.processing"
                :errori="form.hasErrors"
                :annulla-href="elenco"
                :salva="trans('portale.moduli.salva')"
                :annulla="trans('portale.moduli.annulla')"
            />
        </form>

        <GuidaDelModulo :open="guidaAperta" famiglia="comunicazione" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>

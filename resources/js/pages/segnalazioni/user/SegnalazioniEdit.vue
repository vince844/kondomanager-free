<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modifica segnalazione» del condòmino con i permessi in più, nella forma di «Modifica segnalazione» dello studio (decisione 1547 (3)):
 * in alto «‹ Segnalazioni» e «Guida», i campi in riquadri, «Salva» e «Annulla» in fondo. I campi sono quelli di prima
 * (`UserCreateSegnalazioneRequest`): l'oggetto, la descrizione, la priorità, lo stato, il condominio e «Privata». Le foto si aggiungono
 * dalla pagina della segnalazione.
 */
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PortaleLayout from '@/layouts/PortaleLayout.vue';
import InputError from '@/components/InputError.vue';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import MenuFiltroSelect, { type OpzioneFiltroSelect } from '@/components/MenuFiltroSelect.vue';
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
import { CAMPO, CAMPO_ERRATO, CAMPO_LUNGO } from '@/lib/moduli/campi';
import { PUNTO_DELLA_PRIORITA, PUNTO_DELLO_STATO } from '@/lib/portale/moduli';
import { priorityConstants, statoConstants } from '@/lib/segnalazioni/constants';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { Segnalazione } from '@/types/segnalazioni';

defineOptions({ name: 'SegnalazioniEditDelCondomino' });

/** Un condominio del menu: dal server arriva come `{ value, label }` (`CondominioOptionsResource`). */
type CondominioDelMenu = { value?: number | string; label?: string; id?: number; nome?: string };

const props = defineProps<{
    condomini: CondominioDelMenu[];
    segnalazione: Segnalazione;
}>();

const { generateRoute } = usePermission();

const form = useForm({
    subject: props.segnalazione?.subject,
    description: props.segnalazione?.description,
    priority: props.segnalazione?.priority,
    stato: props.segnalazione?.stato,
    condominio_id: props.segnalazione?.condominio?.option?.value,
    is_private: !!props.segnalazione?.is_private,
});

watch(
    () => props.segnalazione,
    (newSegnalazione) => {
        // Anche dopo un errore la pagina torna dal server, e un «creata 5 minuti fa» cambiato basta a far scattare questa copia: chi ha
        // già scritto qualcosa non deve ritrovarsi i dati di prima.
        if (form.isDirty) return;
        form.subject = newSegnalazione.subject;
        form.description = newSegnalazione.description;
        form.priority = newSegnalazione.priority;
        form.stato = newSegnalazione.stato;
        form.condominio_id = newSegnalazione.condominio?.option?.value;
        form.is_private = !!newSegnalazione.is_private;
        // Da qui si riparte: senza, questi dati sembrerebbero scritti a mano e l'aggiornamento dopo non passerebbe.
        form.defaults();
    },
);

const guidaAperta = ref(false);
const elenco = computed(() => route(generateRoute('segnalazioni.index')));

const opzioniPriorita = computed<OpzioneFiltroSelect[]>(() =>
    [...priorityConstants].reverse().map((p) => ({ value: p.value, label: p.label, dot: PUNTO_DELLA_PRIORITA[p.value] })),
);

const opzioniStato = computed<OpzioneFiltroSelect[]>(() =>
    statoConstants.map((s) => ({ value: s.value, label: s.label, dot: PUNTO_DELLO_STATO[s.value] })),
);

const opzioniCondomini = computed<OpzioneFiltroSelect[]>(() =>
    (props.condomini ?? []).map((c) => ({ value: String(c.value ?? c.id), label: String(c.label ?? c.nome ?? '') })),
);

// Il messaggio se ne va quando il campo cambia, non quando riceve il cursore: il salto al primo errore ce lo porta, e lo avrebbe cancellato.
usePuliziaErrori(form);

function cambiaPriorita(valore: string | null): void {
    if (valore) form.priority = valore as typeof form.priority;
}

function cambiaStato(valore: string | null): void {
    if (valore) form.stato = valore as typeof form.stato;
}

function cambiaCondominio(valore: string | null): void {
    if (valore) form.condominio_id = Number(valore) as typeof form.condominio_id;
}

const submit = () => {
    form.put(route(generateRoute('segnalazioni.update'), { id: props.segnalazione.id }), {
        preserveScroll: true,
        onError: (errori) => {
            scorriAlPrimoErrore(errori);
        },
    });
};
</script>

<template>
    <Head :title="trans('segnalazioni.header.edit_ticket_head')" />

    <PortaleLayout>
        <AvvisoDelPortale />

        <form class="space-y-5 pb-24 lg:pb-0" novalidate @submit.prevent="submit">
            <h1 class="sr-only">{{ trans('segnalazioni.header.edit_ticket_title') }}</h1>

            <BarraDelDettaglio :torna-href="elenco" :torna-testo="trans('portale.segnalazioni.titolo')" torna-azione="elenco" @guida="guidaAperta = true" />

            <div class="grid grid-cols-1 items-start gap-5 md:grid-cols-[minmax(0,2fr)_minmax(0,340px)]">
                <div class="min-w-0 space-y-4">
                    <SezioneDelModulo :titolo="trans('portale.moduli.segnalazione.sezione')" :nota="trans('portale.moduli.obbligatori')">
                        <div class="space-y-1.5">
                            <label for="subject" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('segnalazioni.label.object') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <Input
                                id="subject"
                                v-model="form.subject"
                                :class="[CAMPO, form.errors.subject ? CAMPO_ERRATO : '']"
                                :placeholder="trans('segnalazioni.placeholder.object')"
                            />
                            <InputError :message="form.errors.subject" />
                        </div>

                        <div class="space-y-1.5">
                            <label for="description" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('segnalazioni.label.description') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <Textarea
                                id="description"
                                v-model="form.description"
                                :class="[CAMPO_LUNGO, 'min-h-[12rem]', form.errors.description ? CAMPO_ERRATO : '']"
                                :placeholder="trans('segnalazioni.placeholder.description')"
                            />
                            <InputError :message="form.errors.description" />
                        </div>
                    </SezioneDelModulo>
                </div>

                <div class="min-w-0 space-y-4">
                    <SezioneDelModulo :titolo="trans('portale.moduli.segnalazione.stato')">
                        <div class="space-y-1.5">
                            <div class="flex min-h-[20px] items-center gap-1.5">
                                <label for="stato" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                    <span>{{ trans('segnalazioni.label.status') }}</span>
                                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </label>
                                <SuggerimentoDellaI :testo="trans('segnalazioni.tooltip.status')" />
                            </div>
                            <MenuFiltroSelect
                                id="stato"
                                :model-value="form.stato || null"
                                :options="opzioniStato"
                                :placeholder="trans('segnalazioni.placeholder.status')"
                                :searchable="false"
                                :clearable="false"
                                altezza-media
                                :errore="Boolean(form.errors.stato)"
                                @update:model-value="cambiaStato"
                            />
                            <InputError :message="form.errors.stato" />
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex min-h-[20px] items-center gap-1.5">
                                <label for="priority" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                    <span>{{ trans('segnalazioni.label.priority') }}</span>
                                    <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                                </label>
                                <SuggerimentoDellaI :testo="trans('segnalazioni.tooltip.priority')" />
                            </div>
                            <MenuFiltroSelect
                                id="priority"
                                :model-value="form.priority || null"
                                :options="opzioniPriorita"
                                :placeholder="trans('segnalazioni.placeholder.priority')"
                                :searchable="false"
                                :clearable="false"
                                altezza-media
                                :errore="Boolean(form.errors.priority)"
                                @update:model-value="cambiaPriorita"
                            />
                            <InputError :message="form.errors.priority" />
                        </div>
                    </SezioneDelModulo>

                    <SezioneDelModulo :titolo="trans('segnalazioni.label.building')">
                        <div class="space-y-1.5">
                            <label for="condominio_id" class="inline-flex items-center gap-1 text-xs font-semibold text-foreground">
                                <span>{{ trans('segnalazioni.label.building') }}</span>
                                <span class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
                            </label>
                            <MenuFiltroSelect
                                id="condominio_id"
                                :model-value="form.condominio_id != null ? String(form.condominio_id) : null"
                                :options="opzioniCondomini"
                                :placeholder="trans('segnalazioni.placeholder.building')"
                                :placeholder-ricerca="trans('portale.moduli.cerca')"
                                :testo-vuoto="trans('segnalazioni.table.no_results')"
                                :clearable="false"
                                altezza-media
                                :errore="Boolean(form.errors.condominio_id)"
                                @update:model-value="cambiaCondominio"
                            />
                            <InputError :message="form.errors.condominio_id" />
                        </div>

                        <div class="flex items-start justify-between gap-3 border-t border-border/70 pt-3.5">
                            <label for="is_private" class="cursor-pointer">
                                <span class="block text-[13px] font-medium text-foreground">{{ trans('segnalazioni.label.private') }}</span>
                                <span class="mt-0.5 block text-xs leading-snug text-muted-foreground">{{ trans('segnalazioni.tooltip.private') }}</span>
                            </label>
                            <Switch id="is_private" v-model="form.is_private" size="sm" class="mt-0.5 shrink-0" />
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

        <GuidaDelModulo :open="guidaAperta" famiglia="segnalazione" @update:open="guidaAperta = $event" />
    </PortaleLayout>
</template>

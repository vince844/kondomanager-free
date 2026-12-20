<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed, toRef, watch } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Check, Info, LoaderCircle } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import Alert from '@/components/Alert.vue';
import { Card, CardContent, CardFooter } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { usePermission } from '@/composables/permissions';
import TelaioSecondoIlRuolo from '@/layouts/TelaioSecondoIlRuolo.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { raggruppaNotifiche, type PreferenzaNotifica } from '@/lib/settings/profilo';
import type { Flash } from '@/types/flash';
import { ICONA, PULSANTE_CHIARO, PULSANTE_SCURO } from '@/lib/finestre/pulsanti';

const { generateRoute } = usePermission();

const page = usePage<{ flash?: { message?: Flash } }>();
const flashMessage = computed(() => page.props.flash?.message);

const props = defineProps<{
    preferences: PreferenzaNotifica[];
}>();

const preferences = toRef(props, 'preferences');

const form = useForm({
    preferences: preferences.value.map((pref) => ({
        type: pref.type,
        enabled: pref.enabled,
    })),
});

watch(preferences, (newPrefs) => {
    form.preferences = newPrefs.map((pref) => ({
        type: pref.type,
        enabled: pref.enabled,
    }));
});

function updateEnabled(type: string, value: boolean) {
    const target = form.preferences.find((pref) => pref.type === type);
    if (target) target.enabled = value;
}

function statoDi(type: string): boolean {
    return form.preferences.find((p) => p.type === type)?.enabled ?? false;
}

/**
 * Quante ne sono accese, per dire all'utente cosa sta guardando prima che clicchi.
 *
 * ⚠️ Si conta su `form.preferences`, non sulla prop: dopo un «attiva tutte» il numero deve
 * cambiare subito, altrimenti il pulsante sembra non aver fatto niente e si clicca due volte.
 */
const attive = computed(() => form.preferences.filter((p) => p.enabled).length);
const totali = computed(() => form.preferences.length);

const haModifiche = computed(() =>
    preferences.value.some((pref) => statoDi(pref.type) !== pref.enabled),
);

const gruppi = computed(() => raggruppaNotifiche(preferences.value));

function attiveNelGruppo(voci: readonly PreferenzaNotifica[]): number {
    return voci.filter((v) => statoDi(v.type)).length;
}

/**
 * Accende o spegne tutto in un colpo.
 *
 * ⚠️ **Cambia solo il modulo, non salva.** La pagina ha un pulsante «Salva preferenze» esplicito, e
 * un'azione che scrivesse a database di nascosto sarebbe l'unica della schermata a comportarsi
 * così: chi clicca per sbaglio deve poter uscire senza aver cambiato niente.
 *
 * ⚠️ Tocca **solo le preferenze che l'utente vede davvero**, perché itera quelle del modulo — che
 * il server ha già filtrato per permesso. Un fornitore non accende con questo pulsante notifiche
 * che nella sua pagina non compaiono.
 */
function impostaTutte(valore: boolean) {
    form.preferences.forEach((pref) => {
        pref.enabled = valore;
    });
}

function submit() {
    form.put(route(generateRoute('settings.notifications.update')), {
        preserveScroll: true,
    });
}
</script>

<template>
    <TelaioSecondoIlRuolo sfondo="grigio">
        <Head :title="trans('settings.notifications.title')" />

        <SettingsLayout contentClass="w-full">
            <div v-if="flashMessage" class="mb-4">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <div class="flex flex-col space-y-4">
                <div
                    v-if="preferences.length === 0"
                    class="rounded-xl border border-border bg-card p-6 text-sm text-muted-foreground"
                >
                    {{ trans('settings.notifications.empty') }}
                </div>

                <!--
                    ⚠️ Contratto protetto (`Notifications.test.ts`):
                    i primi due `<button>` del componente devono essere «Attiva tutte» e «Disattiva tutte»
                    e nessuno dei due deve salvare automaticamente; il terzo è «Salva preferenze».
                -->
                <form v-else class="space-y-4" @submit.prevent="submit">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-medium text-foreground tabular-nums">
                                {{ trans('settings.notifications.counter', { attive: attive, totali: totali }) }}
                            </p>
                            <span
                                v-if="haModifiche"
                                class="inline-flex items-center rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-300"
                            >
                                Modifiche non salvate
                            </span>
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="button" :class="PULSANTE_CHIARO" :disabled="attive === totali" @click="impostaTutte(true)">
                                {{ trans('settings.notifications.enable_all') }}
                            </button>
                            <button type="button" :class="PULSANTE_CHIARO" :disabled="attive === 0" @click="impostaTutte(false)">
                                {{ trans('settings.notifications.disable_all') }}
                            </button>
                        </div>
                    </div>

                    <!-- Variante N2: card impilate per tipologia (zero gap verticali), 2 colonne dentro ogni card, switch neri a destra -->
                    <div class="flex flex-col gap-4">
                        <Card
                            v-for="gruppo in gruppi"
                            :key="gruppo.chiave"
                            :data-gruppo-notifiche="gruppo.chiave"
                            class="min-w-0 gap-0 overflow-hidden rounded-xl border border-border bg-card py-0 shadow-none"
                        >
                            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-[18px] py-3.5 dark:border-slate-800">
                                <div class="min-w-0">
                                    <h3 class="text-[15px] font-semibold text-foreground">
                                        {{ gruppo.titolo }}
                                    </h3>
                                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                                        {{ gruppo.descrizione }}
                                    </p>
                                </div>
                                <span class="inline-flex shrink-0 items-center rounded-md border border-border bg-muted/50 px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums">
                                    {{ attiveNelGruppo(gruppo.voci) }}/{{ gruppo.voci.length }}
                                </span>
                            </div>

                            <CardContent class="grid grid-cols-1 p-0 lg:grid-cols-2">
                                <div
                                    v-for="(pref, indice) in gruppo.voci"
                                    :key="pref.type"
                                    class="flex items-center justify-between gap-4 border-slate-100 px-[18px] py-3.5 dark:border-slate-800"
                                    :class="[
                                        indice > 0 ? 'border-t' : '',
                                        indice === 1 ? 'lg:border-t-0' : '',
                                        indice % 2 === 0 ? 'lg:border-r' : '',
                                    ]"
                                >
                                    <div class="min-w-0 flex-1">
                                        <Label class="block text-sm font-medium leading-snug text-foreground">
                                            {{ pref.label }}
                                        </Label>
                                        <p v-if="pref.description" class="mt-0.5 text-[13px] text-muted-foreground">
                                            {{ pref.description }}
                                        </p>
                                    </div>

                                    <Switch
                                        :aria-label="pref.label"
                                        class="h-5 w-9 shrink-0 data-[state=checked]:bg-neutral-950 data-[state=unchecked]:bg-slate-200 dark:data-[state=checked]:bg-white dark:data-[state=unchecked]:bg-slate-700 [&>span]:size-4 [&>span]:bg-white [&>span]:shadow-xs [&>span[data-state=checked]]:translate-x-4 dark:[&>span[data-state=checked]]:bg-neutral-950"
                                        :model-value="statoDi(pref.type)"
                                        @update:modelValue="(val) => updateEnabled(pref.type, val)"
                                    />
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    <div class="flex items-start gap-2.5 rounded-xl border border-border bg-muted/40 px-4 py-3 text-xs text-muted-foreground">
                        <Info class="mt-0.5 size-4 shrink-0 text-foreground" aria-hidden="true" />
                        <p>
                            Le notifiche elencate dipendono dai permessi assegnati al tuo account. Gli avvisi di sicurezza (cambio email, password e verifica in due passaggi) vengono sempre inviati.
                        </p>
                    </div>

                    <Card class="rounded-xl border border-border bg-card py-0 shadow-none">
                        <CardFooter class="flex flex-wrap items-center justify-between gap-3 px-[18px] py-3">
                            <span class="text-xs text-muted-foreground">
                                «{{ trans('settings.notifications.enable_all') }}» e «{{ trans('settings.notifications.disable_all') }}» aggiornano solo il modulo: le scelte si applicano al salvataggio.
                            </span>
                            <button type="submit" data-azione="salva-notifiche" :class="PULSANTE_SCURO" :disabled="form.processing">
                                <LoaderCircle v-if="form.processing" :class="[ICONA, 'animate-spin']" aria-hidden="true" />
                                <Check v-else :class="ICONA" aria-hidden="true" />
                                <span>{{ trans('settings.notifications.save') }}</span>
                            </button>
                        </CardFooter>
                    </Card>
                </form>
            </div>
        </SettingsLayout>
    </TelaioSecondoIlRuolo>
</template>

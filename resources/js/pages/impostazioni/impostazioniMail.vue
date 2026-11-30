<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Configurazione email»: le caselle dello studio (decisione 572) in due schede, «La posta dello studio» e «La casella PEC». In alto le tre card (la posta, la
 * PEC, gli invii del mese con «Apri lo storico»): lo stato di ogni casella si dice lì, e le prime due card aprono la loro scheda. Nella scheda il modulo è già in
 * vista, con la barra «Prova l'invio» e «Salva» in fondo. Le due schede restano montate: ciò che si è scritto in una non si perde passando all'altra.
 *
 * Le caselle in più si aggiungeranno come schede (proposta 3); oggi non c'è un pulsante «Aggiungi». La vede e la cambia solo l'amministratore.
 * Sotto le caselle, «I promemoria per email»: «Promemoria per email delle convocazioni da spedire», che si cambia da solo, al clic.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Mail, MailCheck, Send } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import PageHeaderGuide from '@/components/PageHeaderGuide.vue';
import MailSetupGuide from '@/components/guides/MailSetupGuide.vue';
import CasellaDellaPosta from '@/components/impostazioni/caselle/CasellaDellaPosta.vue';
import CasellaPecDelloStudio from '@/components/impostazioni/caselle/CasellaPecDelloStudio.vue';
import PromemoriaDelleConvocazioni from '@/components/impostazioni/caselle/PromemoriaDelleConvocazioni.vue';
import { classiValore } from '@/components/impostazioni/caselle/aiuti';
import type { CasellaDellaPosta as Posta, CasellaPecDelloStudio as Pec, ImpostazioniDellaPosta, InviiDelMese,
    PromemoriaDelleConvocazioni as Promemoria } from '@/components/impostazioni/caselle/tipi';

const props = defineProps<{
    settings: ImpostazioniDellaPosta;
    mail_host_env?: string | null;
    password_set?: boolean;
    /** La password salvata c'è ma non si decifra più (Coda 760). */
    password_illeggibile?: boolean;
    caselle: { posta: Posta; pec: Pec };
    invii: InviiDelMese;
    /** «Prima imposta la casella PEC dello studio» porta qui sulla scheda della PEC. */
    apri?: 'posta' | 'pec' | null;
    /** «Promemoria per email delle convocazioni da spedire», sotto le caselle. */
    promemoria?: Promemoria | null;
}>();

const page = usePage();
const flashMessage = computed(() => (page.props as { flash?: { message?: { message: string; type: string } } }).flash?.message);
const emailDiChiEntra = computed(() => (page.props as { auth?: { user?: { email?: string } } }).auth?.user?.email ?? '');

const guidaAperta = ref(false);
type Scheda = 'posta' | 'pec';
const scheda = ref<Scheda>(props.apri === 'pec' ? 'pec' : 'posta');
watch(() => props.apri, (apri) => { if (apri) scheda.value = apri; });
/** La card in alto apre la sua scheda; al telefono le schede stanno sotto, e si portano in vista. */
async function apriScheda(quale: Scheda) {
    scheda.value = quale;
    await nextTick();
    document.getElementById('le-schede')?.scrollIntoView?.({ block: 'nearest' });
}
const linguetta = (attiva: boolean) => ['min-h-9 flex-1 rounded-md px-1.5 py-1 text-[13px] leading-tight font-medium sm:flex-none sm:px-3 sm:text-sm', attiva
    ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-white' : 'text-slate-600 dark:text-slate-400'];
const cardCliccabile = 'rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-left hover:border-slate-300 hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-slate-400 focus-visible:outline-none dark:border-slate-800 dark:bg-slate-950 dark:hover:border-slate-700 dark:hover:bg-slate-900';

const breadcrumbs = computed(() => [
    { title: trans('impostazioni.label.settings'), href: '/impostazioni' },
    { title: trans('impostazioni.header.mail_settings_title'), href: '/impostazioni/mail' },
]);
</script>

<template>
    <AppLayout :breadcrumbs="[]">
        <Head :title="trans('impostazioni.header.mail_settings_title')" />

        <div class="space-y-5 px-4 py-6">
            <PageHeaderGuide
                :storia="{ tipo: 'impostazioni_posta' }"
                :page-title="trans('impostazioni.header.mail_settings_title')"
                :page-subtitle="trans('impostazioni.header.mail_settings_description')"
                :guides="[]"
                :breadcrumbs="breadcrumbs"
                back-url="/impostazioni"
                :back-text="trans('impostazioni.label.settings')"
                has-text-guide
                text-guide-title="Guida"
                una-fila
                @open-text-guide="guidaAperta = true"
            />

            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <!-- Le tre card: la posta, la PEC, gli invii del mese (proposta 12). Lo stato delle caselle si dice qui, e le due card aprono la loro scheda. -->
            <div class="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                <button type="button" :class="cardCliccabile" data-testid="card-posta" @click="apriScheda('posta')">
                    <span class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400"><Mail class="h-3.5 w-3.5" /> La posta dello studio</span>
                    <span class="mt-1 block text-lg font-bold md:text-xl" :class="classiValore(caselle.posta.stato)">{{ caselle.posta.card.valore }}</span>
                    <span class="mt-0.5 block text-xs text-slate-500 [overflow-wrap:anywhere] dark:text-slate-400">{{ caselle.posta.card.sotto }}</span>
                </button>
                <button type="button" :class="cardCliccabile" data-testid="card-pec" @click="apriScheda('pec')">
                    <span class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400"><MailCheck class="h-3.5 w-3.5" /> La casella PEC</span>
                    <span class="mt-1 block text-lg font-bold md:text-xl" :class="classiValore(caselle.pec.stato)">{{ caselle.pec.card.valore }}</span>
                    <span class="mt-0.5 block text-xs text-slate-500 [overflow-wrap:anywhere] dark:text-slate-400">{{ caselle.pec.card.sotto }}</span>
                </button>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-3.5 dark:border-slate-800 dark:bg-slate-950" data-testid="card-invii">
                    <p class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400"><Send class="h-3.5 w-3.5" /> {{ invii.titolo }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums text-slate-900 md:text-xl dark:text-slate-100">{{ invii.valore }}</p>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        {{ invii.sotto }} ·
                        <Link :href="invii.url" class="text-slate-700 underline underline-offset-2 hover:text-slate-900 dark:text-slate-300 dark:hover:text-white">Apri lo storico</Link>
                    </p>
                </div>
            </div>

            <!-- Le caselle dello studio, una scheda per volta. Niente `overflow-hidden`: la barra in fondo alla scheda deve potersi fermare in fondo allo schermo. -->
            <div class="rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-950" data-testid="elenco-caselle">
                <div id="le-schede" class="border-b border-slate-100 px-4 py-3 sm:px-5 dark:border-slate-800">
                    <div class="flex gap-1 rounded-lg bg-slate-100 p-1 sm:w-fit dark:bg-slate-900" role="tablist" aria-label="Le caselle dello studio">
                        <button id="scheda-posta" type="button" role="tab" :aria-selected="scheda === 'posta'" aria-controls="pannello-posta" :class="linguetta(scheda === 'posta')"
                            data-testid="scheda-posta" @click="scheda = 'posta'">La posta dello studio</button>
                        <button id="scheda-pec" type="button" role="tab" :aria-selected="scheda === 'pec'" aria-controls="pannello-pec" :class="linguetta(scheda === 'pec')"
                            data-testid="scheda-pec" @click="scheda = 'pec'">La casella PEC</button>
                    </div>
                </div>
                <div v-show="scheda === 'posta'" id="pannello-posta" role="tabpanel" aria-labelledby="scheda-posta">
                    <CasellaDellaPosta :settings="settings" :password-set="password_set" :casella="caselle.posta"
                        :password-illeggibile="password_illeggibile" :destinatario-di-serie="emailDiChiEntra" />
                </div>
                <div v-show="scheda === 'pec'" id="pannello-pec" role="tabpanel" aria-labelledby="scheda-pec">
                    <CasellaPecDelloStudio :casella="caselle.pec" />
                </div>
            </div>

            <PromemoriaDelleConvocazioni v-if="promemoria" :promemoria="promemoria" />
        </div>

        <MailSetupGuide v-model:open="guidaAperta" />
    </AppLayout>
</template>

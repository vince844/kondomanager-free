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
 *
 * Nella grafica nuova, come le impostazioni generali e le stampe: in alto «‹ Impostazioni», «Storia» e «Guida» nera per ultima; le card nel riquadro
 * bianco, con lo stato nel suo colore; le due schede come linguette sottolineate in testa al riquadro delle caselle.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { BookOpen, ChevronLeft, ChevronRight, Mail, MailCheck, Send } from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import Alert from '@/components/Alert.vue';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import MailSetupGuide from '@/components/guides/MailSetupGuide.vue';
import CasellaDellaPosta from '@/components/impostazioni/caselle/CasellaDellaPosta.vue';
import CasellaPecDelloStudio from '@/components/impostazioni/caselle/CasellaPecDelloStudio.vue';
import PromemoriaDelleConvocazioni from '@/components/impostazioni/caselle/PromemoriaDelleConvocazioni.vue';
import { classiValore } from '@/components/impostazioni/caselle/aiuti';
import { PULSANTE_CHIARO, PULSANTE_NERO, RIQUADRO } from '@/components/impostazioni/caselle/classi';
import type { CasellaDellaPosta as Posta, CasellaPecDelloStudio as Pec, ImpostazioniDellaPosta, InviiDelMese,
    PromemoriaDelleConvocazioni as Promemoria } from '@/components/impostazioni/caselle/tipi';
import { vSfumaAiBordi } from '@/lib/sfumaAiBordi';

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
/** Le linguette delle due caselle, sottolineate come le schede delle altre pagine della grafica nuova. */
const linguetta = (attiva: boolean) => ['inline-flex h-[42px] shrink-0 items-center gap-1.5 border-b-2 px-2.5 text-[13px] whitespace-nowrap transition-colors sm:h-11 sm:gap-2 sm:px-3', attiva
    ? 'border-foreground font-semibold text-foreground' : 'border-transparent font-medium text-muted-foreground hover:text-foreground'];
/** Le card della posta e della PEC aprono la loro scheda. */
const cardCliccabile = [RIQUADRO, 'group min-w-0 cursor-pointer px-4 py-3.5 text-left transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'];
</script>

<template>
    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <Head :title="trans('impostazioni.header.mail_settings_title')" />

        <div class="mx-auto w-full max-w-7xl space-y-5 px-4 pt-4 pb-8 sm:px-6 md:pt-6">
            <h1 class="sr-only">{{ trans('impostazioni.header.mail_settings_title') }}</h1>

            <!-- In alto: «‹ Impostazioni» a sinistra; «Storia» e «Guida» nera, per ultima, a destra. -->
            <div class="flex flex-wrap items-center justify-between gap-2">
                <Link href="/impostazioni" data-azione="impostazioni" :class="PULSANTE_CHIARO">
                    <ChevronLeft class="size-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ trans('impostazioni.label.settings') }}</span>
                </Link>
                <div
                    class="sm:min-h-[38px] flex flex-wrap items-center justify-end gap-2 [&_button[data-testid='pulsante-storia']]:h-[30px] [&_button[data-testid='pulsante-storia']]:rounded-lg [&_button[data-testid='pulsante-storia']]:border-neutral-300 [&_button[data-testid='pulsante-storia']]:dark:border-neutral-700 [&_button[data-testid='pulsante-storia']]:dark:bg-neutral-800 [&_button[data-testid='pulsante-storia']]:dark:hover:bg-neutral-700 [&_button[data-testid='pulsante-storia']]:bg-card [&_button[data-testid='pulsante-storia']]:px-2.5 [&_button[data-testid='pulsante-storia']]:text-xs [&_button[data-testid='pulsante-storia']]:font-semibold [&_button[data-testid='pulsante-storia']]:text-foreground [&_button[data-testid='pulsante-storia']]:shadow-2xs [&_button[data-testid='pulsante-storia']]:hover:bg-muted/70"
                >
                    <StoriaDellaScheda tipo="impostazioni_posta" />
                    <button type="button" data-azione="guida" :class="PULSANTE_NERO" @click="guidaAperta = true">
                        <BookOpen class="size-3.5 shrink-0" aria-hidden="true" />
                        <span>Guida</span>
                    </button>
                </div>
            </div>

            <div v-if="flashMessage">
                <Alert :message="flashMessage.message" :type="flashMessage.type" />
            </div>

            <!-- Le tre card: la posta, la PEC, gli invii del mese (proposta 12). Lo stato delle caselle si dice qui, nel suo colore e con la parola; le due card aprono la loro scheda. -->
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3" data-testid="card-posta-e-pec">
                <button type="button" :class="cardCliccabile" data-testid="card-posta" @click="apriScheda('posta')">
                    <span class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                        <Mail class="size-3.5 shrink-0" aria-hidden="true" /> La posta dello studio
                        <ChevronRight class="ml-auto size-3.5 shrink-0 opacity-0 transition-opacity group-hover:opacity-100 pointer-coarse:opacity-100" aria-hidden="true" />
                    </span>
                    <span class="mt-1 block truncate text-lg font-semibold" :class="classiValore(caselle.posta.stato)">{{ caselle.posta.card.valore }}</span>
                    <span class="block text-[13px] leading-snug text-muted-foreground [overflow-wrap:anywhere]">{{ caselle.posta.card.sotto }}</span>
                </button>
                <button type="button" :class="cardCliccabile" data-testid="card-pec" @click="apriScheda('pec')">
                    <span class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                        <MailCheck class="size-3.5 shrink-0" aria-hidden="true" /> La casella PEC
                        <ChevronRight class="ml-auto size-3.5 shrink-0 opacity-0 transition-opacity group-hover:opacity-100 pointer-coarse:opacity-100" aria-hidden="true" />
                    </span>
                    <span class="mt-1 block truncate text-lg font-semibold" :class="classiValore(caselle.pec.stato)">{{ caselle.pec.card.valore }}</span>
                    <span class="block text-[13px] leading-snug text-muted-foreground [overflow-wrap:anywhere]">{{ caselle.pec.card.sotto }}</span>
                </button>
                <div :class="[RIQUADRO, 'min-w-0 px-4 py-3.5']" data-testid="card-invii">
                    <p class="flex items-center gap-1.5 text-xs font-medium text-muted-foreground"><Send class="size-3.5 shrink-0" aria-hidden="true" /> {{ invii.titolo }}</p>
                    <p class="mt-1 text-lg font-semibold text-foreground tabular-nums">{{ invii.valore }}</p>
                    <p class="text-[13px] leading-snug text-muted-foreground">
                        {{ invii.sotto }} ·
                        <Link :href="invii.url" class="font-medium text-foreground underline underline-offset-2 hover:no-underline">Apri lo storico</Link>
                    </p>
                </div>
            </div>

            <!-- Le caselle dello studio, una scheda per volta. Niente `overflow-hidden`: la barra in fondo alla scheda deve potersi fermare in fondo allo schermo. -->
            <section :class="RIQUADRO" data-testid="elenco-caselle">
                <div id="le-schede" class="border-b border-border px-2 sm:px-3">
                    <div v-sfuma-ai-bordi class="flex flex-nowrap items-stretch gap-1 overflow-x-auto" role="tablist" aria-label="Le caselle dello studio">
                        <button id="scheda-posta" type="button" role="tab" :aria-selected="scheda === 'posta'" aria-controls="pannello-posta" :class="linguetta(scheda === 'posta')"
                            data-testid="scheda-posta" @click="scheda = 'posta'"><Mail class="size-4 shrink-0" aria-hidden="true" /> La posta dello studio</button>
                        <button id="scheda-pec" type="button" role="tab" :aria-selected="scheda === 'pec'" aria-controls="pannello-pec" :class="linguetta(scheda === 'pec')"
                            data-testid="scheda-pec" @click="scheda = 'pec'"><MailCheck class="size-4 shrink-0" aria-hidden="true" /> La casella PEC</button>
                    </div>
                </div>
                <div v-show="scheda === 'posta'" id="pannello-posta" role="tabpanel" aria-labelledby="scheda-posta">
                    <CasellaDellaPosta :settings="settings" :password-set="password_set" :casella="caselle.posta"
                        :password-illeggibile="password_illeggibile" :destinatario-di-serie="emailDiChiEntra" />
                </div>
                <div v-show="scheda === 'pec'" id="pannello-pec" role="tabpanel" aria-labelledby="scheda-pec">
                    <CasellaPecDelloStudio :casella="caselle.pec" />
                </div>
            </section>

            <PromemoriaDelleConvocazioni v-if="promemoria" :promemoria="promemoria" />
        </div>

        <MailSetupGuide v-model:open="guidaAperta" />
    </AppLayout>
</template>

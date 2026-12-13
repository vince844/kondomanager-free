<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Manda la stampa del riporto» (1.13.0-beta.3), dalla strada della chiusura: la pagina di ogni condòmino, in PDF, per email. La finestra ha un gruppo per ciò che
 * si sceglie: chi la riceve (un menu con quante persone ha ogni scelta, e gli indirizzi: la primaria e la secondaria proposte, la PEC se si spunta), il
 * messaggio (l'oggetto e il testo, con i campi [nome], [condominio] ed [esercizio]) e l'anteprima. L'anteprima dice chi riceve a quali indirizzi, chi non ne ha
 * uno e il suo foglio da scaricare, il tetto e il messaggio della prima persona. «Invia» manda le persone viste e rimaste; dopo un invio riuscito il pulsante si
 * spegne fino a una nuova anteprima, e «Invia le altre» manda chi resta oltre il tetto. «Scarica il PDF» dà la pagina di chi è nella scelta.
 *
 * Finché ci sono saldi del riporto che nessun piano ha preso, in testa lo dice: il foglio non può scrivere la rata e la scadenza.
 *
 * Le rotte arrivano dalla strada ({@link IndirizziDellaStampaDelRiporto}); la strada apre la finestra con {@link apri}.
 */
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import vSelect from 'vue-select';
import { AlertTriangle } from 'lucide-vue-next';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import {
    AIUTO, ARANCIO, CONTENUTO_LARGO, CORPO, GRUPPO, menuFuoriDallaFinestra, PIEDE, PULSANTI, restaSeNelMenu, RIEPILOGO, TESTA, TITOLO_GRUPPO,
} from '@/components/assemblee/verbale/finestra';
import { AVVISO_PEC, TIPI_INDIRIZZO, frasePerErrore } from '@/lib/gestionale/incassi/ricevute';
import {
    AIUTO_DELLA_SCELTA, FRASE_CAMPI, FRASE_CONSERVATO, FRASE_FATTO, FRASE_FISSA, SCELTE_DI_CHI_RICEVE, avvisoDeiSaldiSenzaPiano, email, fraseDellErroreDiInvio, indirizzoDelPdf,
    partonoOra, persone as quantePersone, testoEsito, testoTetto, testoUltimoInvio, voceDelMenu,
    type ChiRiceve, type Conteggi, type IndirizziDellaStampaDelRiporto, type UltimoInvioDellaStampa,
} from '@/lib/gestionale/esercizi/invioDellaStampaDelRiporto';

const props = defineProps<{ indirizzi: IndirizziDellaStampaDelRiporto }>();

const PULSANTE_CHIARO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-50 dark:border-border';
const PULSANTE_NERO = 'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
const CAMPO = 'h-9 text-sm';

interface Opzioni {
    oggetto: string; oggetto_di_serie: string; testo_di_serie: string; indirizzi: string[]; conteggi: Conteggi; saldi_senza_piano: number; quando_senza_piano: string;
    senza_server_posta: boolean; tetto_messaggi: number | null; tetto_fogli: number;
}
interface PersonaDellAnteprima {
    id: number; nome: string; indirizzi: Array<{ tipo: string; indirizzo: string }>; senza_email: boolean; solo_pec: boolean; ultimo: UltimoInvioDellaStampa | null;
}
interface Anteprima {
    persone: PersonaDellAnteprima[]; messaggi: number; senza_indirizzo: string[]; partono: { persone: number; messaggi: number };
    tetto_messaggi: number | null; tetto_fogli: number; conteggi: Conteggi;
    esempio: { persona: string; oggetto: string; saluto: string; righe: string[]; chiusura: string } | null; senza_server_posta: boolean;
}

const tipiIndirizzo = ['email', 'email_secondaria', 'pec'];

const aperta = ref(false);
const opzioni = ref<Opzioni | null>(null);
const chi = ref<ChiRiceve>('con_riporto');
const oggetto = ref('');
const testo = ref('');
const testoToccato = ref(false);
const indirizzi = ref<string[]>(['email', 'email_secondaria']);
const anteprima = ref<Anteprima | null>(null);
const escluse = ref<number[]>([]);
const errore = ref<string | null>(null);
const esito = ref<string[]>([]);
const inCorso = ref(false);
/** Un invio è riuscito: il pulsante si spegne finché non si rifà l'anteprima. */
const fatto = ref(false);
const restanti = ref<number[] | null>(null);
/** Il numero dell'ultima anteprima chiesta: una risposta arrivata dopo un cambio delle scelte si scarta. */
let numeroAnteprima = 0;

/** Le scelte sono cambiate: l'anteprima di prima non vale più, e quella in arrivo nemmeno. */
function invalida() {
    anteprima.value = null;
    numeroAnteprima++;
}

const conteggi = computed<Conteggi | null>(() => anteprima.value?.conteggi ?? opzioni.value?.conteggi ?? null);
interface VoceDelMenu { valore: ChiRiceve; nome: string }
const vociDelMenu = computed<VoceDelMenu[]>(() => SCELTE_DI_CHI_RICEVE.map((s) => ({ valore: s.valore, nome: voceDelMenu(s, conteggi.value) })));

async function apri() {
    aperta.value = true;
    invalida();
    fatto.value = false;
    escluse.value = [];
    errore.value = null;
    esito.value = [];
    restanti.value = null;
    chi.value = 'con_riporto';
    try {
        const r = (await axios.get(props.indirizzi.opzioni)).data as Opzioni;
        opzioni.value = r;
        oggetto.value = r.oggetto;
        testo.value = r.testo_di_serie;
        testoToccato.value = false;
        indirizzi.value = r.indirizzi;
    } catch (e) {
        opzioni.value = null;
        errore.value = frasePerErrore(e, 'Le opzioni dell\'invio non si sono caricate. Riprova.');
    }
}

function scegliChi(valore: ChiRiceve) {
    chi.value = valore;
    invalida();
}
const ripartiDalTestoDelProgramma = () => {
    testo.value = opzioni.value?.testo_di_serie ?? '';
    testoToccato.value = false;
    invalida();
};
const alternaIndirizzo = (t: string) => {
    indirizzi.value = indirizzi.value.includes(t) ? indirizzi.value.filter((x) => x !== t) : [...indirizzi.value, t];
    invalida();
};
// Chi chiude e riapre la finestra riparte da capo.
watch(aperta, (v) => {
    if (!v) {
        invalida();
    }
});

const scelte = () => ({ chi: chi.value, indirizzi: indirizzi.value, oggetto: oggetto.value, testo: testo.value });

async function chiediAnteprima() {
    errore.value = null;
    esito.value = [];
    inCorso.value = true;
    const numero = ++numeroAnteprima;
    try {
        const r = (await axios.post(props.indirizzi.anteprima, scelte())).data as Anteprima;
        if (numero !== numeroAnteprima) {
            return;
        }
        anteprima.value = r;
        fatto.value = false;
        escluse.value = [];
        restanti.value = null;
    } catch (e) {
        errore.value = frasePerErrore(e, 'L\'anteprima non è riuscita. Riprova.');
    } finally {
        inCorso.value = false;
    }
}

const personeAnteprima = computed(() => anteprima.value?.persone ?? []);
const conIndirizzo = computed(() => personeAnteprima.value.filter((p) => !p.senza_email && !escluse.value.includes(p.id)));
/** Quelle che partono con questo clic: le rimaste, dentro il tetto, a persone intere (la regola del server). */
const partono = computed(() => (anteprima.value
    ? partonoOra(conIndirizzo.value.map((p) => ({ messaggi: p.indirizzi.length })), anteprima.value.tetto_messaggi, anteprima.value.tetto_fogli)
    : { persone: 0, messaggi: 0 }));
const messaggiDaInviare = computed(() => conIndirizzo.value.reduce((n, p) => n + p.indirizzi.length, 0));
const alterna = (id: number) => {
    escluse.value = escluse.value.includes(id) ? escluse.value.filter((x) => x !== id) : [...escluse.value, id];
};
const tetto = computed(() => (anteprima.value
    ? testoTetto({ messaggi: messaggiDaInviare.value, partono: partono.value, tetto_messaggi: anteprima.value.tetto_messaggi, tetto_fogli: anteprima.value.tetto_fogli })
    : null));
const riepilogo = computed(() => {
    if (!anteprima.value) {
        return '';
    }

    return indirizzi.value.length === 0 ? 'Nessun indirizzo scelto.' : `${email(messaggiDaInviare.value)} a ${quantePersone(conIndirizzo.value.length)}.`;
});
const hrefDelPdf = computed(() => indirizzoDelPdf(props.indirizzi.pdf, chi.value));
const hrefDiUnaPersona = (id: number) => indirizzoDelPdf(props.indirizzi.pdf, chi.value, id);

async function invia(soloLe?: number[]) {
    errore.value = null;
    inCorso.value = true;
    try {
        const r = (await axios.post(props.indirizzi.invia, {
            ...scelte(),
            // Le persone viste nell'anteprima e rimaste: chi entra nella scelta dopo non riceve niente. E, a parte, tutte quelle dell'anteprima.
            viste: soloLe ?? conIndirizzo.value.map((p) => p.id),
            in_anteprima: personeAnteprima.value.map((p) => p.id),
        })).data;
        restanti.value = r.restanti?.persone ?? null;
        esito.value = [...testoEsito(r), FRASE_FATTO];
        fatto.value = true;
        // La strada si rilegge: «Annulla l'approvazione» deve sapere a chi la stampa è appena partita, senza ricaricare la pagina.
        router.reload({ only: ['strada_chiusura'], preserveScroll: true } as any);
    } catch (e) {
        // Senza una risposta, o con il server caduto a metà, le stampe possono essere partite: la frase dice di guardare prima di riprovare.
        errore.value = fraseDellErroreDiInvio(e);
    } finally {
        inCorso.value = false;
    }
}

defineExpose({ apri });
</script>

<template>
    <Dialog :open="aperta" @update:open="(v: boolean) => (aperta = v)">
        <DialogContent :class="CONTENUTO_LARGO" data-testid="finestra-stampa-del-riporto" @open-auto-focus.prevent @interact-outside="restaSeNelMenu">
            <DialogHeader :class="TESTA">
                <DialogTitle class="text-base">Manda la stampa del riporto</DialogTitle>
                <DialogDescription class="text-xs">La pagina di ogni condòmino, in PDF, agli indirizzi spuntati qui sotto: che cosa passa nel nuovo esercizio, con l'anno da cui viene.</DialogDescription>
            </DialogHeader>

            <div v-if="opzioni" :class="CORPO">
                <div v-if="opzioni.saldi_senza_piano > 0 || opzioni.senza_server_posta" :class="GRUPPO">
                    <p v-if="opzioni.saldi_senza_piano > 0" :class="ARANCIO" data-testid="saldi-senza-piano">
                        <AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ avvisoDeiSaldiSenzaPiano(opzioni.quando_senza_piano) }}
                    </p>
                    <p v-if="opzioni.senza_server_posta" :class="ARANCIO" data-testid="senza-server">
                        <AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />Nessun server di posta configurato: le stampe non partono per email. Configuralo nelle impostazioni della posta; intanto puoi scaricarle.
                    </p>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Chi la riceve</p>
                    <div class="menu-campo min-w-0 text-sm" data-testid="chi-riceve">
                        <v-select input-id="chi-riceve-la-stampa" :options="vociDelMenu" label="nome" :model-value="chi" :reduce="(v: VoceDelMenu) => v.valore" :clearable="false" :searchable="false"
                            append-to-body :calculate-position="menuFuoriDallaFinestra" class="w-full min-w-0 [&_[class*=dropdown-toggle]]:min-h-9!" @update:model-value="scegliChi" />
                    </div>
                    <p :class="AIUTO" data-testid="aiuto-della-scelta">{{ AIUTO_DELLA_SCELTA[chi] }}</p>
                    <fieldset class="space-y-1.5">
                        <legend :class="AIUTO">Agli indirizzi</legend>
                        <div class="flex flex-wrap gap-3 text-xs">
                            <label v-for="t in tipiIndirizzo" :key="t" class="flex items-center gap-1.5" :data-indirizzo="t">
                                <Checkbox :model-value="indirizzi.includes(t)" @update:model-value="alternaIndirizzo(t)" /> {{ TIPI_INDIRIZZO[t] }}
                            </label>
                        </div>
                        <p v-if="indirizzi.includes('pec')" :class="AIUTO" data-testid="avviso-pec">{{ AVVISO_PEC }}</p>
                    </fieldset>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Il messaggio</p>
                    <div class="space-y-1">
                        <label :class="AIUTO" for="oggetto-della-stampa">Oggetto</label>
                        <Input id="oggetto-della-stampa" v-model="oggetto" maxlength="200" :class="CAMPO" data-testid="oggetto" @update:model-value="invalida()" />
                    </div>
                    <div class="space-y-1">
                        <label :class="AIUTO" for="testo-della-stampa">Testo</label>
                        <Textarea id="testo-della-stampa" v-model="testo" rows="4" data-testid="testo" @update:model-value="testoToccato = true; invalida()" />
                    </div>
                    <p :class="AIUTO">{{ FRASE_CAMPI }}</p>
                    <p :class="AIUTO" data-testid="frase-fissa">{{ FRASE_FISSA }}</p>
                    <button v-if="testoToccato" type="button" :class="PULSANTE_CHIARO" data-testid="riparti" @click="ripartiDalTestoDelProgramma">Riparti dal testo del programma</button>
                </div>

                <div :class="GRUPPO">
                    <p :class="TITOLO_GRUPPO">Anteprima</p>
                    <div>
                        <button type="button" :class="PULSANTE_CHIARO" :disabled="inCorso" data-testid="anteprima" @click="chiediAnteprima">Anteprima: chi riceve la stampa</button>
                    </div>

                    <div v-if="anteprima" class="space-y-2.5" data-testid="anteprima-persone">
                        <p class="text-xs text-foreground" data-testid="conteggi">{{ indirizzi.length === 0 ? 'Nessun indirizzo scelto: spunta almeno un indirizzo.' : riepilogo }}</p>
                        <!-- Chi resta senza un indirizzo fra quelli scelti: un riquadro con i nomi e che cosa fare. -->
                        <div v-if="anteprima.senza_indirizzo.length" :class="ARANCIO" data-testid="senza-indirizzo-riquadro">
                            <AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />
                            <div class="min-w-0">
                                <p class="font-semibold">Senza un indirizzo fra quelli scelti: {{ anteprima.senza_indirizzo.join(', ') }}.</p>
                                <p>{{ anteprima.senza_indirizzo.length === 1 ? 'Il suo foglio si scarica dalla sua riga, qui sotto.' : 'I loro fogli si scaricano dalle loro righe, qui sotto.' }}</p>
                            </div>
                        </div>
                        <p v-if="tetto" :class="ARANCIO" data-testid="tetto"><AlertTriangle class="mt-px h-3.5 w-3.5 shrink-0" />{{ tetto }}</p>
                        <p :class="AIUTO">{{ FRASE_CONSERVATO }}</p>

                        <!-- Il messaggio della prima persona, con i campi riempiti -->
                        <div v-if="anteprima.esempio" class="space-y-1 rounded-lg border border-neutral-300 p-2.5 text-xs dark:border-border" data-testid="esempio">
                            <p><span class="text-muted-foreground">Oggetto:</span> {{ anteprima.esempio.oggetto }}</p>
                            <p>{{ anteprima.esempio.saluto }}</p>
                            <p v-for="(r, i) in anteprima.esempio.righe" :key="i">{{ r }}</p>
                            <p>{{ anteprima.esempio.chiusura }}</p>
                            <p class="text-muted-foreground">In allegato la pagina di {{ anteprima.esempio.persona }}, in PDF.</p>
                        </div>

                        <table v-if="personeAnteprima.length" class="w-full text-xs">
                            <thead class="text-muted-foreground">
                                <tr><th class="w-px whitespace-nowrap p-1 text-left font-medium">Nell'invio</th><th class="p-1 text-left font-medium">Persona</th><th class="p-1 text-left font-medium">Indirizzi</th></tr>
                            </thead>
                            <tbody>
                                <!-- L'ultimo invio sta sotto, largo quanto nome e indirizzi: al telefono la colonna del nome è stretta, e la frase andava a capo parola per parola. -->
                                <template v-for="p in personeAnteprima" :key="p.id">
                                    <tr class="border-t border-border align-top" data-testid="persona-anteprima">
                                        <td class="p-1"><Checkbox v-if="!p.senza_email" :model-value="!escluse.includes(p.id)" :aria-label="`Togli ${p.nome}`" @update:model-value="alterna(p.id)" /></td>
                                        <td class="min-w-[6rem] p-1">{{ p.nome }}</td>
                                        <td class="p-1 [overflow-wrap:anywhere]">
                                            <span v-if="p.indirizzi.length">{{ p.indirizzi.map((i) => i.indirizzo).join(', ') }}</span>
                                            <span v-else class="text-amber-800 dark:text-amber-300" data-testid="senza-indirizzo">
                                                {{ p.solo_pec ? 'Ha solo la PEC: spuntala, o' : 'Nessun indirizzo fra quelli scelti:' }}
                                                <a :href="hrefDiUnaPersona(p.id)" target="_blank" class="underline decoration-dotted underline-offset-4">scarica il suo foglio</a>.
                                            </span>
                                        </td>
                                    </tr>
                                    <tr v-if="testoUltimoInvio(p.ultimo)">
                                        <td></td>
                                        <td colspan="2" class="px-1 pb-1 text-[11px] text-muted-foreground" data-testid="ultimo-invio">{{ testoUltimoInvio(p.ultimo) }}</td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <p v-else :class="AIUTO" data-testid="nessuna-persona">Nessuna persona in questa scelta.</p>
                        <p v-if="anteprima.senza_server_posta" :class="AIUTO">Nessun server di posta configurato: le stampe non partono per email.</p>
                    </div>

                    <p v-for="(riga, i) in esito" :key="i" class="text-xs text-emerald-800 dark:text-emerald-300" data-testid="esito">{{ riga }}</p>
                    <p v-if="errore" class="text-xs text-red-700 dark:text-red-400" data-testid="errore">{{ errore }}</p>
                </div>
            </div>
            <div v-else :class="CORPO">
                <p v-if="errore" class="py-4 text-xs text-red-700 dark:text-red-400" data-testid="errore">{{ errore }}</p>
            </div>

            <div :class="PIEDE">
                <p :class="RIEPILOGO" data-testid="riepilogo">{{ riepilogo }}</p>
                <div :class="PULSANTI">
                    <a v-if="opzioni" :href="hrefDelPdf" target="_blank" :class="PULSANTE_CHIARO" data-testid="scarica-il-pdf">Scarica il PDF</a>
                    <button v-if="restanti?.length" type="button" :class="PULSANTE_CHIARO" :disabled="inCorso" data-testid="invia-le-altre" @click="invia(restanti)">Invia le altre</button>
                    <button v-if="anteprima" type="button" :class="PULSANTE_NERO" :disabled="inCorso || fatto || partono.messaggi === 0" data-testid="invia" @click="invia()">Invia {{ email(partono.messaggi) }}</button>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>

<style src="vue-select/dist/vue-select.css"></style>

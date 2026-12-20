// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import type { ModoSerie } from '@/components/eventi/FinestraSerieEvento.vue';
import { usePermission } from '@/composables/permissions';
import { useConfermaEliminazione } from '@/composables/useConfermaEliminazione';
import { chiLoVede } from '@/lib/eventi/agenda';
import { dopoEliminazione } from '@/lib/eventi/calendario';
import type { RigaAgendaStudio } from '@/types/eventi';

/**
 * La data di una ripetizione, come la confronta il server con le date della serie.
 */
export const dataDellaRipetizione = (evento: RigaAgendaStudio): string | null =>
    evento.occurs ? (typeof evento.occurs === 'string' ? evento.occurs : evento.occurs.toISOString()) : null;

/** Il rinvio di un compito rimandato con «Ricordamelo» (Coda 1027), come lo manda il server in ogni riga. */
type Rinvio = NonNullable<RigaAgendaStudio['rinvio_del_compito']>;

/** La frase della conferma per un compito rimandato: le parole dell'elenco di prima (`DataTableRowActions.vue`), con il giorno a cui il compito torna. */
export const testoDelRinvio = (rinvio: Rinvio): string =>
    rinvio.cambiato
        ? `Questo è un compito rimandato con «Ricordamelo». Eliminarlo toglie solo il rinvio: il giorno del compito l'hai cambiato dopo, e il compito resta in «Da fare» al ${rinvio.torna_il}.`
        : `Questo è un compito rimandato con «Ricordamelo». Eliminarlo toglie solo il rinvio: il compito torna in «Da fare», al ${rinvio.torna_il}.`;

/**
 * Un evento che il portale non mostra: quello che la card dice «Solo lo studio». Per lui la conferma dice «dall’agenda», non «e dal portale».
 */
export const soloLoStudio = (evento: RigaAgendaStudio): boolean => {
    const vede = chiLoVede(evento.visibility, (evento.anagrafiche ?? []).length);
    return vede === 'studio' || vede === 'nessuno';
};

/**
 * La conferma di «Elimina» in blocco (Coda 1027): per i compiti rimandati con «Ricordamelo» si toglie solo il rinvio, e la finestra lo dice. Un compito solo
 * ha la finestra della card; senza compiti rimandati restano le parole di sempre.
 */
export function confermaEliminaInBlocco(scelte: RigaAgendaStudio[]): { titolo: string; testo: string; pulsante: string; variante: 'default' | 'destructive' } {
    const n = scelte.length;
    const rinvii = scelte.filter((e) => e.rinvio_del_compito);
    const r = rinvii.length;
    const eventi = n - r;

    if (r === 1 && n === 1) {
        return { titolo: 'Togliere il rinvio di questo compito?', testo: testoDelRinvio(rinvii[0].rinvio_del_compito as Rinvio), pulsante: 'Togli il rinvio', variante: 'default' };
    }
    if (r > 0 && eventi === 0) {
        return {
            titolo: `Togliere il rinvio di ${r} compiti?`,
            testo: 'Sono compiti rimandati con «Ricordamelo». Eliminarli toglie solo il rinvio: i compiti tornano in «Da fare».',
            pulsante: 'Togli il rinvio',
            variante: 'default',
        };
    }

    const titolo = n === 1 ? 'Eliminare 1 evento?' : `Eliminare ${n} eventi?`;
    // «e dal portale» solo se almeno un evento scelto il portale lo mostra.
    const dove = scelte.filter((e) => !e.rinvio_del_compito).every(soloLoStudio) ? 'dall’agenda' : 'dall’agenda e dal portale';
    if (r === 0) {
        const testo = n === 1 ? `Sparisce ${dove}. Non si annulla.` : `Spariscono ${dove}. Non si annulla.`;
        return { titolo, testo, pulsante: `Elimina ${n}`, variante: 'destructive' };
    }
    const quali = eventi === 1 ? '1 evento sparisce' : `${eventi} eventi spariscono`;
    const compiti = r === 1 ? '1 compito rimandato' : `${r} compiti rimandati`;
    return {
        titolo,
        testo: `${quali} ${dove}. Non si annulla. Per ${compiti} con «Ricordamelo» si toglie solo il rinvio: ${r === 1 ? 'torna' : 'tornano'} in «Da fare».`,
        pulsante: `Elimina ${n}`,
        variante: 'destructive',
    };
}

/**
 * Ciò che si fa su un evento dell'agenda dello studio: modificarlo, approvarlo, eliminarlo, aprire le persone di una rata. È lo stesso nell'elenco e nel
 * calendario (Coda 1055). Le finestre (`FinestraSerieEvento`, `ConfirmDialog`, `CassettoPersoneRata`) le monta la pagina, con lo stato che esce di qui.
 *
 * - Un evento che si ripete chiede prima quale data.
 * - Approvare ed eliminare si vedono subito (`optimistic` di Inertia) e la pagina si rilegge da sé; se il server dice di no, tutto torna com'era.
 * - Un compito rimandato con «Ricordamelo» (Coda 1027): «Elimina» toglie solo il rinvio e il compito torna nell'Action inbox. La finestra lo dice con le
 *   parole dell'elenco di prima, la richiesta porta `solo_rinvio` (se intanto il rinvio non c'è più il server non elimina il compito), e la riga resta
 *   finché il server non risponde: sparisce subito solo ciò che si elimina davvero.
 * - Dopo un'eliminazione si rilegge anche `inbox_count`, il numero dell'Action inbox nella barra: un compito che torna lo cambia.
 *
 * @param ricarico le prop da rileggere dopo un'azione. ⚠️ Con `flash`: senza, l'esito non compare.
 * @param tag la cache dei precaricamenti della pagina, che dopo un'azione non vale più.
 */
export function useAzioniEvento(ricarico: string[], tag: string) {
    const { generateRoute } = usePermission();

    const ricaricoDopoElimina = [...ricarico, 'inbox_count'];

    /** Come si manda un'azione: cambia subito le righe della pagina, senza toccare l'indirizzo né la posizione. */
    const subito = (cambia: (righe: RigaAgendaStudio[]) => RigaAgendaStudio[], only: string[] = ricarico) => ({
        preserveScroll: true,
        preserveState: true,
        preserveUrl: true,
        showProgress: false,
        only,
        invalidateCacheTags: [tag],
        optimistic: (pagina: Record<string, unknown>) => ({ eventi: cambia((pagina.eventi as RigaAgendaStudio[] | undefined) ?? []) }),
    });

    const serie = ref<{ evento: RigaAgendaStudio; azione: 'modifica' | 'elimina' } | null>(null);
    const serieAperta = ref(false);

    function chiediDellaSerie(evento: RigaAgendaStudio, azione: 'modifica' | 'elimina'): void {
        serie.value = { evento, azione };
        serieAperta.value = true;
    }

    function modifica(evento: RigaAgendaStudio): void {
        if (evento.recurrence_id) {
            chiediDellaSerie(evento, 'modifica');
            return;
        }
        router.visit(route(generateRoute('eventi.edit'), { evento: evento.id }));
    }

    function alternaApprovazione(evento: RigaAgendaStudio): void {
        router.put(
            route(generateRoute('eventi.toggle-approval'), { evento: evento.id }),
            {},
            subito((righe) => righe.map((riga) => (riga.id === evento.id ? { ...riga, is_approved: !evento.is_approved } : riga))),
        );
    }

    const eliminazione = useConfermaEliminazione<RigaAgendaStudio>();

    function elimina(evento: RigaAgendaStudio): void {
        if (evento.recurrence_id) {
            chiediDellaSerie(evento, 'elimina');
            return;
        }
        eliminazione.chiedi(evento);
    }

    const rinvio = computed(() => eliminazione.daEliminare.value?.rinvio_del_compito ?? null);

    const titoloEliminazione = computed(() => {
        if (rinvio.value) return 'Togliere il rinvio di questo compito?';
        return eliminazione.daEliminare.value ? `Eliminare «${eliminazione.daEliminare.value.title}»?` : 'Eliminare l’evento?';
    });
    const testoEliminazione = computed(() => {
        if (rinvio.value) return testoDelRinvio(rinvio.value);
        const evento = eliminazione.daEliminare.value;
        return evento && soloLoStudio(evento)
            ? 'L’evento sparisce dall’agenda. Non si può annullare.'
            : 'L’evento sparisce dall’agenda e dal portale. Non si può annullare.';
    });
    const pulsanteEliminazione = computed(() => (rinvio.value ? 'Togli il rinvio' : 'Elimina'));
    const varianteEliminazione = computed(() => (rinvio.value ? 'default' : 'destructive'));

    function confermaEliminazione(): void {
        if (eliminazione.daEliminare.value?.rinvio_del_compito) {
            // Si toglie solo il rinvio: la riga resta finché il server non risponde, e la rilettura dice se c'è ancora.
            eliminazione.conferma((evento) => {
                router.delete(route(generateRoute('eventi.destroy'), { evento: evento.id }), {
                    data: { solo_rinvio: 1 },
                    preserveScroll: true,
                    preserveState: true,
                    preserveUrl: true,
                    showProgress: false,
                    only: ricaricoDopoElimina,
                    invalidateCacheTags: [tag],
                    onFinish: () => eliminazione.conclusa(),
                });
            });
            return;
        }
        eliminazione.conferma((evento) => {
            router.delete(route(generateRoute('eventi.destroy'), { evento: evento.id }), subito((righe) => dopoEliminazione(righe, evento), ricaricoDopoElimina));
        });
        // La riga è già sparita: la finestra non ha niente da aspettare.
        eliminazione.conclusa();
    }

    function confermaSerie(modo: ModoSerie): void {
        const scelta = serie.value;
        if (!scelta) return;
        const occurrence_date = dataDellaRipetizione(scelta.evento);
        serieAperta.value = false;

        if (scelta.azione === 'modifica') {
            router.visit(route(generateRoute('eventi.edit'), { evento: scelta.evento.id }), { data: { mode: modo, occurrence_date } });
            return;
        }

        router.delete(route(generateRoute('eventi.destroy'), { evento: scelta.evento.id }), {
            data: { mode: modo, occurrence_date },
            ...subito((righe) => dopoEliminazione(righe, scelta.evento, modo), ricaricoDopoElimina),
        });
    }

    // Le persone di una rata raggruppata, nel cassetto a destra (come le persone del palazzo nei condomini).
    const cassettoPersoneAperto = ref(false);
    const rataDelCassetto = ref<RigaAgendaStudio | null>(null);

    function apriPersone(evento: RigaAgendaStudio): void {
        rataDelCassetto.value = evento;
        cassettoPersoneAperto.value = true;
    }

    return {
        serie, serieAperta, modifica, alternaApprovazione, eliminazione, elimina, titoloEliminazione, testoEliminazione, pulsanteEliminazione,
        varianteEliminazione, confermaEliminazione, confermaSerie, cassettoPersoneAperto, rataDelCassetto, apriPersone,
    };
}

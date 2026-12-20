// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { trans, transChoice } from 'laravel-vue-i18n';
import type { TonoDellaCasa } from '@/lib/portale/casa';
import { badge, giornoDelPiede, type BadgeDellaScheda, type PassoDelPiede } from '@/lib/portale/elenco';
import { giornoInItaliano } from '@/lib/portale/posizione';
import type {
    AssembleaNelPortale,
    ComeCEri,
    Convocazione,
    ConvocazioneDellaPersona,
    DeliberaDelPunto,
    EsitoDelPunto,
    EsitoDellaDelibera,
    FiltriDelleAssemblee,
    PassoDellAssemblea,
    PercheLaDelegaNonSiCambia,
    PresenzaDellaPersona,
    StatoAssembleaNelPortale,
    StatoDelSeguitoNelPortale,
    StatoDellaDelega,
    TappaDellaSegnalazione,
    TipoAssembleaNelPortale,
    TuNellAssemblea,
} from '@/types/portale';

export type TonoDelPortale = TonoDellaCasa | 'critico';

export function tonoDellAssemblea(stato: StatoAssembleaNelPortale): TonoDelPortale {
    switch (stato) {
        case 'convocata':
            return 'assemblea';
        case 'tenuta':
            return 'informazione';
        case 'annullata':
            return 'critico';
        case 'deserta':
        case 'chiusa':
        default:
            return 'neutro';
    }
}

/** Il tono dell'esito: approvata in verde, respinta in rosso; rinviata, senza voto, annullata e revocata spenti. */
export function tonoDellEsito(esito: EsitoDelPunto | EsitoDellaDelibera): TonoDelPortale {
    switch (esito) {
        case 'approvata':
        case 'approvata_con_modifiche':
            return 'positivo';
        case 'respinta':
            return 'critico';
        case 'rinviata':
        case 'senza_voto':
        case 'annullata':
        case 'revocata':
        default:
            return 'neutro';
    }
}

export function tonoDelSeguito(stato: StatoDelSeguitoNelPortale): TonoDellaCasa {
    switch (stato) {
        case 'eseguita':
            return 'positivo';
        case 'in_corso':
            return 'attenzione';
        case 'da_eseguire':
        default:
            return 'neutro';
    }
}

export function tonoDellaDelega(stato: StatoDellaDelega): TonoDellaCasa {
    switch (stato) {
        case 'ricevuta':
            return 'positivo';
        case 'non_accettata':
            return 'avviso';
        case 'non_data':
        default:
            return 'neutro';
    }
}

export function tonoDellaPresenza(presenza: PresenzaDellaPersona): TonoDellaCasa {
    switch (presenza) {
        case 'in_sala':
        case 'in_collegamento':
            return 'positivo';
        case 'per_delega':
            return 'assemblea';
        case 'assente':
        default:
            return 'neutro';
    }
}

export function classiDelPasso(stato: 'fatto' | 'ora' | 'dopo'): { cerchio: string; linea: string } {
    switch (stato) {
        case 'fatto':
            return {
                cerchio: 'bg-emerald-500 border-emerald-500 text-white dark:bg-emerald-500 dark:border-emerald-500 dark:text-white',
                linea: 'bg-emerald-500 dark:bg-emerald-500',
            };
        case 'ora':
            return {
                cerchio: 'bg-card border-foreground text-foreground dark:bg-neutral-900 dark:border-neutral-50 dark:text-neutral-50',
                linea: 'bg-emerald-500 dark:bg-emerald-500',
            };
        case 'dopo':
        default:
            return {
                cerchio: 'bg-card border-border text-muted-foreground dark:bg-neutral-900 dark:border-neutral-800 dark:text-neutral-400',
                linea: 'bg-border dark:bg-neutral-800',
            };
    }
}

export function giornoBreve(data: string | null | undefined): string {
    if (!data) {
        return '';
    }
    const soloGiorno = data.trim().split(' ')[0];
    const parti = soloGiorno.split('-');
    if (parti.length === 3) {
        const [, mese, giorno] = parti;
        return `${giorno}/${mese}`;
    }

    return soloGiorno;
}

export function oraDi(data: string | null | undefined): string {
    if (!data) {
        return '';
    }
    const parti = data.trim().split(' ');

    return parti.length >= 2 ? parti[1] : '';
}

export function millesimiInItaliano(n: number): string {
    const intero = Number.isInteger(n);

    return n.toLocaleString('it-IT', {
        minimumFractionDigits: intero ? 0 : 2,
        maximumFractionDigits: intero ? 0 : 2,
        useGrouping: 'always',
    });
}

export function puntiInBreve(numeri: ReadonlyArray<number>, congiunzione: string): string {
    const ordinati = Array.from(new Set(numeri)).sort((a, b) => a - b);
    if (ordinati.length === 0) {
        return '';
    }

    const pezzi: string[] = [];
    let i = 0;
    while (i < ordinati.length) {
        let j = i;
        while (j + 1 < ordinati.length && ordinati[j + 1] === ordinati[j] + 1) {
            j += 1;
        }
        const lunghezza = j - i + 1;
        if (lunghezza >= 4) {
            pezzi.push(`${ordinati[i]}–${ordinati[j]}`);
        } else {
            for (let k = i; k <= j; k += 1) {
                pezzi.push(String(ordinati[k]));
            }
        }
        i = j + 1;
    }

    if (pezzi.length === 1) {
        return pezzi[0];
    }

    return `${pezzi.slice(0, -1).join(', ')} ${congiunzione} ${pezzi[pezzi.length - 1]}`;
}

export function titoloDellAssemblea(tipo: TipoAssembleaNelPortale, giorno: string): string {
    return trans('portale.assemblee.del_giorno', {
        tipo: trans(`portale.assemblee.tipi.${tipo}`),
        giorno: giornoInItaliano(giorno),
    });
}

export function titoloNellElenco(tipo: TipoAssembleaNelPortale, giorno: string): string {
    return trans('portale.assemblee.del_giorno', {
        tipo: trans(`portale.assemblee.tipi_brevi.${tipo}`),
        giorno: giornoInItaliano(giorno),
    });
}

export function testoDelVoto(delibera: DeliberaDelPunto): string | null {
    if (delibera.esito === 'senza_voto') {
        return null;
    }
    if (delibera.voto !== null) {
        return trans(
            delibera.per_delega
                ? `portale.assemblee.voti.delegato_${delibera.voto}`
                : `portale.assemblee.voti.${delibera.voto}`,
        );
    }
    if (delibera.assente) {
        return trans('portale.assemblee.voti.assente');
    }

    return null;
}

export function rigaDellaDelibera(delibera: DeliberaDelPunto): string | null {
    const voto = testoDelVoto(delibera);
    if (voto === null) {
        return null;
    }

    return delibera.nota ? `${voto} · ${delibera.nota}` : voto;
}

export function testoDellaPresenza(comeCEri: ComeCEri): { badge: string; inSala: string; aiVoti: string } {
    const badge = trans(`portale.assemblee.come_c_eri.badge.${comeCEri.presenza}`);
    let inSala: string;
    switch (comeCEri.presenza) {
        case 'in_sala':
        case 'in_collegamento':
            inSala = trans(`portale.assemblee.come_c_eri.valori.${comeCEri.presenza}`, {
                ora: comeCEri.dalle ?? '',
            });
            break;
        case 'per_delega':
            inSala = trans('portale.assemblee.come_c_eri.valori.per_delega', {
                delegato: comeCEri.delegato ?? '',
            });
            break;
        case 'assente':
        default:
            inSala = trans('portale.assemblee.come_c_eri.valori.assente');
            break;
    }

    let aiVoti: string;
    if (comeCEri.punti_presente <= 0 || comeCEri.presenza === 'assente') {
        aiVoti = trans('portale.assemblee.come_c_eri.ai_voti_nessuno');
    } else if (comeCEri.punti_presente >= comeCEri.punti_votati) {
        aiVoti = transChoice('portale.assemblee.come_c_eri.ai_voti_tutti', comeCEri.punti_votati);
    } else {
        aiVoti = trans('portale.assemblee.come_c_eri.ai_voti_alcuni', {
            presente: comeCEri.punti_presente,
            count: comeCEri.punti_votati,
        });
    }

    return { badge, inSala, aiVoti };
}

export function puntiDellaDelega(punti: ReadonlyArray<number> | null, totale: number): string {
    if (punti === null) {
        return transChoice('portale.delega.tutti_i_punti', totale);
    }
    const unici = Array.from(new Set(punti));

    return transChoice('portale.delega.alcuni_punti', unici.length, {
        punti: puntiInBreve(unici, trans('portale.delega.congiunzione')),
    });
}

export function testoDellaTappa(
    tappa: TappaDellaSegnalazione,
    tua: boolean,
): { titolo: string; testo: string | null } {
    switch (tappa.tipo) {
        case 'segnalata':
            return {
                titolo: trans(tua ? 'portale.com_e_andata.tappe.segnalata_tua' : 'portale.com_e_andata.tappe.segnalata'),
                testo:
                    tappa.foto && tappa.foto > 0
                        ? transChoice('portale.com_e_andata.foto', tappa.foto)
                        : trans('portale.com_e_andata.sottotitoli.segnalata'),
            };
        case 'presa_in_carico':
            return {
                titolo: trans('portale.com_e_andata.tappe.presa_in_carico'),
                testo: tappa.nota || trans('portale.com_e_andata.sottotitoli.presa_in_carico'),
            };
        case 'portata_in_assemblea':
            return {
                titolo: trans('portale.com_e_andata.tappe.portata_in_assemblea', { punto: tappa.punto ?? '' }),
                testo: tappa.assemblea
                    ? trans('portale.assemblee.del_giorno', {
                          tipo: trans(`portale.assemblee.tipi.${tappa.assemblea.tipo}`),
                          giorno: giornoBreve(tappa.assemblea.giorno),
                      })
                    : null,
            };
        case 'deliberata': {
            const esito = tappa.esito ? trans(`portale.assemblee.esiti_testo.${tappa.esito}`) : '';
            return {
                titolo: trans('portale.com_e_andata.tappe.deliberata', { esito }),
                testo:
                    tappa.nota ||
                    trans('portale.com_e_andata.sottotitoli.deliberata', { punto: tappa.punto ?? '' }),
            };
        }
        case 'lavori_ordinati':
            return {
                titolo: trans('portale.com_e_andata.tappe.lavori_ordinati'),
                testo: tappa.nota || trans('portale.com_e_andata.sottotitoli.lavori_ordinati'),
            };
        case 'chiusa':
            return {
                titolo: trans('portale.com_e_andata.tappe.chiusa'),
                testo: tappa.nota || trans('portale.com_e_andata.sottotitoli.chiusa'),
            };
    }
}

/*
 * Le assemblee nell'elenco e nella pagina (tappa 15): i badge, i passi nel piede, la riga «Tu», le righe sotto il titolo.
 */

/** Il badge dello stato: «Convocata» azzurro, «Chiusa», «Svolta» e «Deserta» in ardesia, «Annullata» rosso, tutti col pallino (decisione 1515: niente viola). */
export function badgeDelloStatoDellAssemblea(stato: StatoAssembleaNelPortale): BadgeDellaScheda {
    const colore = stato === 'convocata' ? 'azzurro' : stato === 'annullata' ? 'rosso' : 'grigio';

    return badge('stato', trans(`portale.assemblee.stati.${stato}`), colore, true);
}

/** Il badge del tipo: etichetta in ardesia, senza pallino. */
export function badgeDelTipoDellAssemblea(tipo: TipoAssembleaNelPortale): BadgeDellaScheda {
    return badge('tipo', trans(`portale.assemblee.tipi_brevi.${tipo}`), 'etichetta');
}

/** I passi nel piede: «Convocata il 20/11 → Svolta → Verbale registrato»; il passo da fare non ha il giorno. */
export function passiDelPiedeDellAssemblea(passi: ReadonlyArray<PassoDellAssemblea>, oggi: string): PassoDelPiede[] {
    return passi.map((passo) => {
        const giorno = passo.fatto && passo.giorno ? giornoDelPiede(passo.giorno, oggi) : null;

        return {
            chiave: passo.chiave,
            testo: giorno
                ? trans(`portale.assemblee.piede.${passo.chiave}_il`, { giorno })
                : trans(`portale.assemblee.piede.${passo.chiave}`),
            fatto: passo.fatto,
        };
    });
}

/** La riga «Tu: …» del piede in pezzi, con il nome del delegato in grassetto: «Tu: per delega a **Lucia Bianchi**». */
export function pezziDelTu(tu: TuNellAssemblea): { testo: string; grassetto: boolean }[] {
    const delegato = tu.delegato?.trim() ?? '';
    const frase = trans(`portale.assemblee.tu_piede.${tu.come}`, { delegato });
    const dove = delegato !== '' ? frase.indexOf(delegato) : -1;
    if (dove < 0) {
        return [{ testo: frase, grassetto: false }];
    }

    return [
        { testo: frase.slice(0, dove), grassetto: false },
        { testo: delegato, grassetto: true },
        { testo: frase.slice(dove + delegato.length), grassetto: false },
    ].filter((pezzo) => pezzo.testo !== '');
}

/** «8 punti all'ordine del giorno». */
export function puntiAllOrdineDelGiorno(quanti: number): string {
    return transChoice('portale.assemblee.punti_odg', quanti, { count: quanti });
}

/** «convocazione per PEC consegnata il 20/11/2026 alle 10:42»; senza la consegna «spedita il …»; `null` senza l'invio registrato. */
export function rigaDellaConvocazione(convocazione: ConvocazioneDellaPersona | null): string | null {
    if (!convocazione) {
        return null;
    }
    const mezzo = trans(`portale.assemblee.mezzi.${convocazione.mezzo}`);
    if (convocazione.consegnata_il) {
        const giorno = giornoInItaliano(convocazione.consegnata_il);

        return convocazione.consegnata_alle
            ? trans('portale.assemblee.riga.consegnata_alle', { mezzo, giorno, ora: convocazione.consegnata_alle })
            : trans('portale.assemblee.riga.consegnata_il', { mezzo, giorno });
    }

    return trans('portale.assemblee.riga.spedita', { mezzo, giorno: giornoInItaliano(convocazione.spedita) });
}

/** La riga sotto il titolo di un'assemblea in arrivo: i punti e la convocazione. */
export function rigaDellInArrivo(punti: number, convocazione: ConvocazioneDellaPersona | null): string {
    const convocata = rigaDellaConvocazione(convocazione);

    return convocata ? `${puntiAllOrdineDelGiorno(punti)} · ${convocata}` : puntiAllOrdineDelGiorno(punti);
}

/** La riga sotto il titolo delle altre: «3 punti all'ordine del giorno · tenuta in seconda convocazione». */
export function rigaDellAltra(a: { stato: StatoAssembleaNelPortale; punti: number; tenuta_in: 'prima' | 'seconda' | null; prima_deserta: boolean }): string {
    const pezzi = [puntiAllOrdineDelGiorno(a.punti)];
    if (a.stato === 'annullata') {
        pezzi.push(trans('portale.assemblee.riga.annullata'));
    } else if (a.stato === 'deserta') {
        pezzi.push(trans('portale.assemblee.riga.deserta'));
    } else if (a.tenuta_in) {
        pezzi.push(
            a.prima_deserta && a.tenuta_in === 'seconda'
                ? trans('portale.assemblee.riga.prima_deserta_tenuta_seconda')
                : trans(`portale.assemblee.riga.tenuta_${a.tenuta_in}`),
        );
    } else if (a.stato === 'convocata') {
        pezzi.push(trans('portale.assemblee.riga.non_aperta'));
    }

    return pezzi.join(' · ');
}

/** «lunedì 14/12/2026»: il giorno della settimana, calcolato dalla data senza spostamenti di fuso. */
export function giornoConSettimana(giorno: string): string {
    const [anno, mese, g] = giorno.trim().split(' ')[0].split('-').map(Number);
    if (!anno || !mese || !g) {
        return giornoInItaliano(giorno);
    }
    const settimana = new Date(Date.UTC(anno, mese - 1, g)).getUTCDay();

    return `${trans(`portale.assemblee.settimana.${settimana}`)} ${giornoInItaliano(giorno)}`;
}

/** «ore 8:00»: l'ora senza lo zero davanti. */
export function oraDellaConvocazione(ora: string): string {
    return trans('portale.assemblee.ore', { ora: ora.replace(/^0(\d)/, '$1') });
}

/** «lunedì 14/12/2026, ore 8:00». */
export function quandoDellaConvocazione(convocazione: Convocazione): string {
    return `${giornoConSettimana(convocazione.giorno)}, ${oraDellaConvocazione(convocazione.ora)}`;
}

/** La stringa dei parametri dell'elenco: solo ciò che non è di serie (`tutte`, `recenti`, senza ricerca). */
export function parametriDelleAssemblee(scelto: number | null, filtri: FiltriDelleAssemblee): Record<string, string | number> {
    const parametri: Record<string, string | number> = {};
    if (scelto !== null) {
        parametri.condominio = scelto;
    }
    if (filtri.filtro !== 'tutte') {
        parametri.filtro = filtri.filtro;
    }
    if (filtri.cerca.trim() !== '') {
        parametri.cerca = filtri.cerca.trim();
    }
    if (filtri.ordine !== 'recenti') {
        parametri.ordine = filtri.ordine;
    }

    return parametri;
}

/** La delega si può dare, cambiare o revocare: c'è la sezione della delega e il server dice che è modificabile. */
export function siPuoDelegare(a: Pick<AssembleaNelPortale, 'stato' | 'delega'>): boolean {
    return a.stato === 'convocata' && a.delega !== null && a.delega.modificabile;
}

/** Il pulsante della delega: «Cambia la delega» quando c'è già una delega ricevuta, altrimenti «Dai la delega». */
export function chiaveDelPulsanteDellaDelega(a: Pick<AssembleaNelPortale, 'delega'>): 'portale.delega.cambia' | 'portale.assemblee.dai_la_delega' {
    return a.delega?.stato === 'ricevuta' ? 'portale.delega.cambia' : 'portale.assemblee.dai_la_delega';
}

/** Il badge dell'esito di un punto: approvata verde, respinta rossa, le altre in ardesia (anche l'annullata e la revocata); senza il pallino. */
export function badgeDellEsito(esito: EsitoDellaDelibera): BadgeDellaScheda {
    const colore = tonoDellEsito(esito) === 'positivo' ? 'verde' : tonoDellEsito(esito) === 'critico' ? 'rosso' : 'grigio';

    return badge('esito', trans(`portale.assemblee.esiti.${esito}`), colore);
}

/**
 * Il badge dello stato della delega nel suo riquadro: non data in ardesia, data in verde, non accettata in ambra. Per un'assemblea annullata la delega
 * data non serve più: in ardesia con «Non serve più», non nel verde di una delega che vale.
 */
export function badgeDellaDelega(stato: StatoDellaDelega, chiusa: PercheLaDelegaNonSiCambia | null = null): BadgeDellaScheda {
    if (chiusa === 'annullata' && stato !== 'non_data') {
        return badge('stato', trans('portale.delega.stati.annullata'), 'grigio', true);
    }
    const colore = stato === 'ricevuta' ? 'verde' : stato === 'non_accettata' ? 'ambra' : 'grigio';

    return badge('stato', trans(`portale.delega.stati.${stato}`), colore, true);
}

/** La frase sotto la delega che non si cambia più: il perché che manda il server; senza, la frase generale. */
export function fraseDellaDelegaChiusa(chiusa: PercheLaDelegaNonSiCambia | null): string {
    return trans(`portale.delega.chiusa.${chiusa ?? 'chiusa'}`);
}

/**
 * La frase che dice qual è la convocazione che vale (decisione 640): quella arrivata col suo mezzo, che il portale non sostituisce. Cambia con lo
 * stato; senza l'invio registrato dice solo che vale quella che arriva per PEC, raccomandata o a mano.
 */
export function avvisoDellAssemblea(a: Pick<AssembleaNelPortale, 'stato' | 'convocazione' | 'annullata_il'>): string {
    const aiuta = trans('portale.assemblee.avviso_aiuta');
    if (a.stato === 'annullata') {
        return `${aiuta} ${trans('portale.assemblee.avviso_annullata', { giorno: giornoInItaliano(a.annullata_il) })}`;
    }
    if (a.stato === 'deserta') {
        return `${aiuta} ${trans('portale.assemblee.avviso_deserta')}`;
    }
    if (a.stato === 'tenuta') {
        return `${aiuta} ${trans('portale.assemblee.avviso_tenuta')}`;
    }
    if (!a.convocazione) {
        return `${aiuta} ${trans('portale.assemblee.avviso_senza_invio')}`;
    }
    const vale = trans('portale.assemblee.avviso_vale', {
        mezzo: trans(`portale.assemblee.mezzi.${a.convocazione.mezzo}`),
        giorno: giornoInItaliano(a.convocazione.consegnata_il ?? a.convocazione.spedita),
    });

    return `${aiuta} ${vale}${a.convocazione.avviso_url ? trans('portale.assemblee.avviso_riscarica') : '.'}`;
}

/** Vero quando la prima convocazione è andata deserta e si è tenuta la seconda. */
export function primaDeserta(a: Pick<AssembleaNelPortale, 'prima' | 'tenuta_in'>): boolean {
    return a.prima !== null && a.tenuta_in === 'seconda';
}

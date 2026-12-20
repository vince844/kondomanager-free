<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Portale;

use App\Models\Assemblee\Assemblea;
use App\Services\Assemblee\Sala\DelegheDellAssemblea;
use App\Support\LimiteCaricamento;
use App\Support\Portale\AssembleeDelPortale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * «Dai la delega» della finestra del portale (1.13.0-beta.5, tappa 15): ciò che manda la finestra di `portale/assemblee/Assemblea`. A chi (`a_chi`: un
 * condòmino scelto dalla ricerca, con `condomino_id`, o un'altra persona, con `nome` e `cognome`), per quali punti (`tutti_i_punti`, o i **numeri** dei punti
 * in `punti`), come firma (`firma`: con l'accesso, o a mano con il file). Chi delega non arriva dal modulo: è la persona collegata. I controlli che dipendono
 * dall'assemblea (chi si può scegliere, i punti che vede, se la delega è ancora aperta) li fa {@see \App\Support\Portale\AssembleeDelPortale::dai()}.
 *
 * Gli errori hanno le parole di `portale.delega.errori.*` e stanno sui campi del contratto.
 */
class DelegaDalPortaleRequest extends FormRequest
{
    /**
     * Chi è collegato, su un'assemblea che vede: altrimenti 404 prima di leggere il corpo, così un'assemblea che non vede risponde come una che non
     * esiste, anche a una richiesta vuota.
     */
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }
        $assemblea = $this->route('assemblea');
        abort_unless($assemblea instanceof Assemblea, 404);
        AssembleeDelPortale::trovaVisibile($this->user(), $assemblea);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'a_chi' => ['required', Rule::in(['condomino', 'altra'])],
            'condomino_id' => ['required_if:a_chi,condomino', 'nullable', 'integer', 'min:1'],
            'nome' => ['required_if:a_chi,altra', 'nullable', 'string', 'max:120'],
            'cognome' => ['required_if:a_chi,altra', 'nullable', 'string', 'max:120'],
            'email' => ['exclude_unless:a_chi,altra', 'nullable', 'email:rfc', 'max:190'],
            'tutti_i_punti' => ['required', 'boolean'],
            'punti' => ['exclude_if:tutti_i_punti,true', 'required', 'array', 'min:1'],
            'punti.*' => ['integer', 'min:1'],
            'firma' => ['required', Rule::in(['accesso', 'mano'])],
            'file' => ['exclude_unless:firma,mano', 'required', 'file', 'mimes:' . implode(',', DelegheDellAssemblea::ESTENSIONI_DELLA_SCANSIONE),
                'max:' . LimiteCaricamento::regolaMax(10.0)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $errore = fn (string $chiave) => __('portale.delega.errori.' . $chiave);

        return [
            'a_chi.*' => $errore('condomino'),
            'condomino_id.*' => $errore('condomino'),
            'nome.*' => $errore('nome'),
            'cognome.*' => $errore('nome'),
            'email.*' => $errore('email'),
            'tutti_i_punti.*' => $errore('generico'),
            'punti.*' => $errore('punti'),
            'firma.*' => $errore('firma'),
            'file.*' => $errore('file'),
        ];
    }
}

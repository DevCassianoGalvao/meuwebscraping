<?php
/*
 * Campos de um cartão. Usado dentro de um x-for do Alpine com "c" (cartão) no escopo.
 * $lista é a expressão Alpine com os campos a mostrar.
 */
$lista ??= "c.campos.filter((f) => f.tipo !== 'switch')";
?>
<div class="grid gap-4 sm:grid-cols-2">
    <template x-for="f in <?= e($lista) ?>" :key="c.id + f.nome">
        <div :class="f.largo && 'sm:col-span-2'">
            <!-- Segredo: depois de salvo aparece mascarado -->
            <template x-if="f.tipo === 'segredo'">
                <div class="label">
                    <span x-text="f.rotulo"></span>
                    <div class="flex gap-2" x-show="f.mascara && !f.trocando">
                        <span class="input flex items-center font-mono tracking-wider text-muted" data-mascara x-text="f.mascara"></span>
                        <button type="button" class="btn btn-ghost" @click="f.trocando = true">Trocar</button>
                        <button type="button" class="btn btn-quiet !text-danger" x-show="typeof removerSegredo === 'function'" @click="removerSegredo(c, f)" :aria-label="'Remover ' + f.rotulo">Remover</button>
                    </div>
                    <div class="flex gap-2" x-show="!f.mascara || f.trocando">
                        <input type="password" class="input" autocomplete="new-password" placeholder="Cole aqui" :name="c.id + '_' + f.nome" :aria-label="f.rotulo" x-model="f.valor">
                        <button type="button" class="btn btn-quiet" x-show="f.trocando" @click="f.trocando = false; f.valor = ''">Cancelar</button>
                    </div>
                </div>
            </template>
            <template x-if="f.tipo === 'lista'">
                <label class="label">
                    <span x-text="f.rotulo"></span>
                    <select class="input" x-model="f.valor">
                        <template x-for="o in f.opcoes" :key="o.valor"><option :value="o.valor" :selected="o.valor === f.valor" x-text="o.rotulo"></option></template>
                    </select>
                </label>
            </template>
            <template x-if="f.tipo === 'area'">
                <label class="label"><span x-text="f.rotulo"></span><textarea class="input min-h-24" x-model="f.valor"></textarea></label>
            </template>
            <template x-if="!['segredo', 'lista', 'area'].includes(f.tipo)">
                <label class="label">
                    <span x-text="f.rotulo"></span>
                    <input class="input" x-model="f.valor"
                           :type="({ number: 'number', time: 'time', date: 'date', email: 'email' })[f.tipo] || 'text'"
                           :step="f.passo || null" :min="f.min ?? null" :max="f.max ?? null"
                           :inputmode="['digitos', 'telefone'].includes(f.tipo) ? 'numeric' : null">
                </label>
            </template>
            <p class="mt-1 text-xs text-danger" role="alert" x-show="erros[f.nome]" x-text="erros[f.nome]"></p>
            <p class="mt-1 text-xs text-muted" x-show="f.ajuda" x-text="f.ajuda"></p>
        </div>
    </template>
</div>

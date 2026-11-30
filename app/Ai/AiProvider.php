<?php

declare(strict_types=1);

namespace App\Ai;

/** Quem escreve a estratégia e as mensagens de um lead. */
interface AiProvider
{
    /** Gravado em strategies.provider: template, api ou mcp. */
    public function name(): string;

    /**
     * @param array{
     *   empresa: array<string,mixed>,
     *   sinais: list<array{codigo:string, pontos:int, evidencia:string}>,
     *   playbook: array<string,mixed>|null,
     *   perfil: array<string,?string>,
     *   exemplos?: list<array{canal:string, assunto:?string, texto:string}>,
     *   anterior?: array<string,mixed>|null
     * } $lead
     * @param array{instrucao?:string, modelo?:string, tempo_limite?:float} $options
     * @return array{oferta_principal:string, resumo_para_voce:string, angulo:string, whatsapp:string,
     *               email_assunto:string, email_corpo:string, followups:list<array{dia:int, canal:string, texto:string}>,
     *               objecoes_provaveis:list<string>, fatos_citados:list<string>, confianca:float, modelo?:string}
     * @throws AiException
     */
    public function write(array $lead, array $options = []): array;
}

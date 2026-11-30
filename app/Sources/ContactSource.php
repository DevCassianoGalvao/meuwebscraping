<?php

declare(strict_types=1);

namespace App\Sources;

interface ContactSource
{
    /**
     * Visita o endereço da empresa e devolve contatos e a saúde do site.
     *
     * @return array{url:string, tipo:string, alcancado:bool, bloqueado_robots:bool, https:?bool, viewport:?bool,
     *               copyright:?int, tem_whatsapp:bool, emails:list<string>, whatsapps:list<string>,
     *               instagram:?string, facebook:?string, linktree:?string, paginas:list<string>}
     */
    public function inspect(string $url): array;
}

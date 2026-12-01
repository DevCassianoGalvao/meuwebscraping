<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Services\StrategyWriter;

final class SalvarMensagens extends Tool
{
    public const NAME = 'salvar_mensagens';
    public const GROUP = 'mensagens';
    public const WRITES = true;
    public const DESCRIPTION = 'Grava como rascunho o WhatsApp, o e-mail e os follow-ups de um lead. O sistema confere fatos, tamanhos e preço; se recusar, corrija e salve de novo.';

    public function properties(): array
    {
        return [
            'id' => self::leadId(),
            'whatsapp' => self::str('Mensagem de WhatsApp, até 600 caracteres: cumprimento com "tudo bem?", apresentação, o que viu e onde, uma pergunta sobre conhecer o trabalho e a oferta do portfólio'),
            'email_assunto' => self::str('Assunto do e-mail, até 60 caracteres'),
            'email_corpo' => self::str('Corpo do e-mail em texto simples, até 120 palavras'),
            'fatos_citados' => self::list('Fatos usados, copiados exatamente de fatos_disponiveis (no máximo 2)'),
            'oferta_principal' => self::str('Oferta principal'),
            'angulo' => self::str('Ideia central da abordagem'),
            'resumo_para_voce' => self::str('2 a 3 frases com o diagnóstico, para o Cassiano'),
            'objecoes_provaveis' => self::list('Objeções prováveis'),
            'followups' => ['type' => 'array', 'description' => 'Follow-ups dos dias 3 e 7', 'items' => ['type' => 'object', 'properties' => [
                'dia' => ['type' => 'integer', 'enum' => [3, 7]], 'canal' => ['type' => 'string', 'enum' => ['whatsapp', 'email']], 'texto' => ['type' => 'string'],
            ], 'required' => ['dia', 'canal', 'texto']]],
            'confianca' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1, 'description' => 'Sua confiança de 0 a 1'],
        ];
    }

    public function required(): array
    {
        return ['id', 'whatsapp', 'email_assunto', 'email_corpo', 'fatos_citados', 'oferta_principal', 'angulo', 'resumo_para_voce', 'confianca'];
    }

    public function run(array $args): array
    {
        $id = (int) $args['id'];
        $confidence = $this->c->get(StrategyWriter::class)->saveExternal($id, $args);
        $note = $confidence < 0.6 ? ' Marcado para revisar com atenção.' : '';

        return ["Mensagens do lead {$id} salvas como rascunho.{$note}", ['id' => $id, 'confianca' => $confidence]];
    }
}

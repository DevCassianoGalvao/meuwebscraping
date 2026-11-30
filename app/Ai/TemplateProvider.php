<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * Mensagens sem IA, por playbook. Segue as mesmas regras do prompt: no máximo dois fatos, todos
 * presentes no banco; primeira pessoa; sem preço nem promessa; uma pergunta no fim; saída no e-mail.
 */
final class TemplateProvider implements AiProvider
{
    private const MAX_WHATSAPP = 600;

    /** @param array<string, array{nicho:string, ideia:string}> $templates config/templates.php */
    public function __construct(private readonly array $templates)
    {
    }

    public function name(): string
    {
        return 'template';
    }

    public function write(array $lead, array $options = []): array
    {
        $company = $lead['empresa'];
        $playbook = $lead['playbook'];
        $text = $this->templates[$playbook['slug'] ?? ''] ?? $this->templates['padrao'];
        $name = trim((string) ($lead['perfil']['nome'] ?? '')) ?: 'Cassiano Galvão';
        $signature = trim((string) ($lead['perfil']['assinatura'] ?? '')) ?: $name;
        $business = self::shortName((string) $company['nome']);

        [$facts, $sentence] = self::facts($company, $lead['sinais']);
        $opening = $sentence === ''
            // Sem artigo antes do nome: "a Consultório" e "o Clínica" soariam errado.
            ? "Encontrei {$business} no Google Maps."
            : "Encontrei {$business} no Google Maps e vi que {$sentence}.";
        $question = "Faz sentido eu te mandar 2 exemplos que fiz para {$text['nicho']}?";
        $who = "Sou o {$name}, faço design e desenvolvimento e cuido de tudo pessoalmente.";

        $whatsapp = "Oi! {$who} {$opening} {$text['ideia']} {$question}";
        if (mb_strlen($whatsapp) > self::MAX_WHATSAPP) {
            $whatsapp = "Oi! {$who} {$opening} {$question}";
        }

        $subject = mb_substr("Uma ideia para {$business}", 0, 60);
        $body = "Oi, tudo bem?\n\n{$who}\n\n{$opening} {$text['ideia']}\n\n{$question}\n\n{$signature}\n\n"
            . 'Se não fizer sentido, me avisa que não envio mais.';

        $offer = (string) ($playbook['oferta_principal'] ?? 'Site');

        return [
            'oferta_principal' => $offer,
            'resumo_para_voce' => $facts === []
                ? 'Sem um fato forte para citar: revise a abordagem antes de enviar.'
                : 'Texto de modelo com base em: ' . implode('; ', $facts) . '.',
            'angulo' => $text['ideia'],
            'whatsapp' => $whatsapp,
            'email_assunto' => $subject,
            'email_corpo' => $body,
            'followups' => [
                ['dia' => 3, 'canal' => 'whatsapp', 'texto' => "Oi! Passando só para saber se posso te mandar os 2 exemplos que comentei."],
                ['dia' => 7, 'canal' => 'email', 'texto' => "Oi! Separei um exemplo do meu portfólio para {$text['nicho']}. Posso te enviar?\n\n{$signature}\n\nSe não fizer sentido, me avisa que não envio mais."],
            ],
            'objecoes_provaveis' => json_decode((string) ($playbook['objecoes_json'] ?? '[]'), true) ?: [],
            'fatos_citados' => $facts,
            // Abaixo de 0,6 o lead aparece como "revisar com atenção".
            'confianca' => $sentence === '' || $playbook === null ? 0.5 : 0.7,
        ];
    }

    /**
     * Até dois fatos que podem ser ditos ao cliente. Pontos fracos de reputação nunca entram.
     *
     * @param array<string,mixed> $company
     * @param list<array{codigo:string, pontos:int, evidencia:string}> $signals
     * @return array{0:list<string>, 1:string} fatos (como estão no banco) e a frase para a mensagem
     */
    private static function facts(array $company, array $signals): array
    {
        $facts = [];
        $parts = [];

        $rating = (float) ($company['nota'] ?? 0);
        $reviews = (int) ($company['avaliacoes'] ?? 0);
        if ($rating >= 4.3 && $reviews >= 15) {
            $value = number_format($rating, 1, ',', '');
            $facts[] = "nota {$value} com {$reviews} avaliações";
            $parts[] = "vocês têm nota {$value} com {$reviews} avaliações";
        }

        $byCode = array_column($signals, 'evidencia', 'codigo');
        $phrases = [
            'sem_site' => 'ainda não encontrei um site',
            'site_e_rede_social' => 'o link do site no Google leva para uma rede social',
            'site_fraco' => self::siteProblem((string) ($byCode['site_fraco'] ?? '')),
            'sem_botao_whatsapp' => 'o site não tem um link direto para o WhatsApp',
            'instagram_parado' => 'o Instagram está há um tempo sem post novo',
            'empresa_nova' => 'a empresa abriu há pouco tempo',
        ];
        foreach ($phrases as $code => $phrase) {
            if (isset($byCode[$code]) && $phrase !== null) {
                $facts[] = $byCode[$code];
                $parts[] = $phrase;
                break;
            }
        }

        return [$facts, implode(count($parts) === 2 && str_starts_with($parts[1], 'ainda') ? ', mas ' : ' e ', $parts)];
    }

    private static function siteProblem(string $evidence): ?string
    {
        return match (true) {
            str_contains($evidence, 'sem HTTPS') => 'o site abre sem o cadeado de segurança',
            str_contains($evidence, 'meta viewport') => 'o site não se ajusta à tela do celular',
            str_contains($evidence, 'PageSpeed') => 'o site demora para abrir no celular',
            str_contains($evidence, 'copyright') => 'o rodapé do site mostra um ano antigo',
            default => null,
        };
    }

    /** "Clínica Sorriso - Dentista em Nova Friburgo | Implantes" vira "Clínica Sorriso". */
    private static function shortName(string $name): string
    {
        $short = trim((string) preg_split('/\s+[-–|•]\s+|\s*\|\s*|\s*\(/u', $name)[0]);

        return mb_substr($short !== '' ? $short : $name, 0, 60);
    }
}

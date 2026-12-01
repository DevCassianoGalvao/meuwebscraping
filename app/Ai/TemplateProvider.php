<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * Mensagens sem IA, por playbook. Primeiro contato leve: cumprimenta, pergunta se a pessoa está
 * bem, se apresenta, conta o que viu (dizendo onde viu) e pergunta se ela quer conhecer o trabalho.
 * Nunca promete "exemplos do nicho": oferece o portfólio. Sem preço, sem promessa, só fatos do banco.
 */
final class TemplateProvider implements AiProvider
{
    private const MAX_WHATSAPP = 600;
    public const INTRO = 'sou web designer e desenvolvo sites, criativos para redes sociais, sistemas e automações com inteligência artificial';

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
        $firstName = explode(' ', $name)[0];
        $signature = trim((string) ($lead['perfil']['assinatura'] ?? '')) ?: $name;
        $intro = rtrim(trim((string) ($lead['perfil']['apresentacao'] ?? '')) ?: self::INTRO, '.');
        $business = self::shortName((string) $company['nome']);
        $title = self::addressing((string) $company['nome']);

        $greeting = $title === null ? 'Olá, tudo bem?' : "Olá, {$title}, tudo bem?";
        $who = "Meu nome é {$firstName}, {$intro}.";
        [$facts, $observation, $question] = self::observation($company, $lead['sinais']);
        $portfolio = 'Posso te apresentar meu portfólio.';

        $whatsapp = "{$greeting} {$who} {$observation} {$question} {$portfolio}";
        if (mb_strlen($whatsapp) > self::MAX_WHATSAPP) {
            $whatsapp = "{$greeting} {$who} {$observation} {$question}";
        }

        $subject = mb_substr("{$firstName}, web designer · {$business}", 0, 60);
        $body = "{$greeting}\n\n{$who}\n\n{$observation} {$question} {$portfolio}\n\n{$signature}\n\n"
            . PromptBuilder::OPT_OUT;
        $hello = $title === null ? 'Olá, tudo bem?' : "Olá, {$title}, tudo bem?";

        return [
            'oferta_principal' => (string) ($playbook['oferta_principal'] ?? 'Site'),
            'resumo_para_voce' => $facts === []
                ? 'Sem um fato forte para citar: revise a abordagem antes de enviar.'
                : 'Texto de modelo com base em: ' . implode('; ', $facts) . '.',
            'angulo' => $text['ideia'],
            'whatsapp' => $whatsapp,
            'email_assunto' => $subject,
            'email_corpo' => $body,
            'followups' => [
                ['dia' => 3, 'canal' => 'whatsapp', 'texto' => "{$hello} Passando só para saber se você viu minha mensagem. Se tiver interesse, te apresento meu portfólio sem compromisso."],
                ['dia' => 7, 'canal' => 'email', 'texto' => "{$hello}\n\nTe escrevi há alguns dias. Se fizer sentido conhecer meu trabalho com {$text['nicho']}, é só responder este e-mail que te apresento o portfólio.\n\n{$signature}\n\n" . PromptBuilder::OPT_OUT],
            ],
            'objecoes_provaveis' => json_decode((string) ($playbook['objecoes_json'] ?? '[]'), true) ?: [],
            'fatos_citados' => $facts,
            // Abaixo de 0,6 o lead aparece como "revisar com atenção".
            'confianca' => $facts === [] || $playbook === null ? 0.5 : 0.7,
        ];
    }

    /**
     * "Dra. Amanda Guimarães" vira "Dra. Amanda". Empresa sem título de pessoa: null (só "Olá, tudo bem?").
     */
    public static function addressing(string $name): ?string
    {
        if (!preg_match('/^\s*(dra|dr|doutora|doutor)\.?\s+(\p{Lu}[\p{L}\'-]+)/iu', $name, $m)) {
            return null;
        }
        $title = in_array(mb_strtolower($m[1]), ['dra', 'doutora'], true) ? 'Dra.' : 'Dr.';

        return $title . " " . mb_convert_case($m[2], MB_CASE_TITLE);
    }

    /**
     * Um fato, dito do jeito de conversa e com a fonte ("no seu perfil do Google", "no seu Instagram"),
     * e a pergunta que combina com ele. Fraquezas de reputação nunca entram.
     *
     * @param array<string,mixed> $company
     * @param list<array{codigo:string, pontos:int, evidencia:string}> $signals
     * @return array{0:list<string>, 1:string, 2:string} fatos citados, observação e pergunta
     */
    private static function observation(array $company, array $signals): array
    {
        $byCode = array_column($signals, 'evidencia', 'codigo');
        $instagram = ($company['fonte'] ?? '') === 'instagram';
        $where = $instagram ? 'no seu Instagram' : 'no seu perfil do Google';
        $interest = 'Se ainda não tiver, teria interesse em conhecer meu trabalho?';

        if (isset($byCode['sem_site'])) {
            return [[$byCode['sem_site']], "Vi {$where} que você ainda não tem um site e queria saber se já tem um.", $interest];
        }
        if (isset($byCode['site_e_rede_social'])) {
            $link = $instagram ? 'o link da bio do seu Instagram' : 'o link de site do seu perfil no Google';

            return [[$byCode['site_e_rede_social']], "Vi que {$link} leva para uma rede social e queria saber se você já tem um site próprio.", $interest];
        }
        if (isset($byCode['site_fraco']) && ($problem = self::siteProblem($byCode['site_fraco'])) !== null) {
            return [[$byCode['site_fraco']], "Dei uma olhada no seu site e vi que ele {$problem}.", 'Teria interesse em conhecer meu trabalho?'];
        }
        if (isset($byCode['instagram_parado'])) {
            return [[$byCode['instagram_parado']], 'Vi que o seu Instagram está há um tempo sem post novo.', 'Teria interesse em conhecer meu trabalho com criativos para redes sociais?'];
        }
        if (isset($byCode['sem_botao_whatsapp'])) {
            return [[$byCode['sem_botao_whatsapp']], 'Dei uma olhada no seu site e não encontrei um botão direto para o WhatsApp.', 'Teria interesse em conhecer meu trabalho?'];
        }
        if (isset($byCode['empresa_nova'])) {
            return [[$byCode['empresa_nova']], 'Vi que a sua empresa abriu há pouco tempo, parabéns!', 'Teria interesse em conhecer meu trabalho para começar já sendo encontrado na internet?'];
        }

        return [[], 'Encontrei você ' . ($instagram ? 'no Instagram' : 'no Google') . '.', 'Teria interesse em conhecer meu trabalho?'];
    }

    private static function siteProblem(string $evidence): ?string
    {
        return match (true) {
            str_contains($evidence, 'sem HTTPS') => 'abre sem o cadeado de segurança',
            str_contains($evidence, 'meta viewport') => 'não se ajusta bem à tela do celular',
            str_contains($evidence, 'PageSpeed') => 'demora para abrir no celular',
            str_contains($evidence, 'copyright') => 'mostra um ano antigo no rodapé',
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

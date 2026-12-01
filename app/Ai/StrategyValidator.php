<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * Confere a resposta da IA antes de ela virar rascunho. O que quebra uma regra dura é recusado;
 * o que só parece suspeito baixa a confiança, para você revisar com atenção.
 */
final class StrategyValidator
{
    private const REVIEW = 0.5;

    /**
     * @param array<mixed> $data
     * @param array<string,mixed> $lead
     * @return array<string,mixed> estratégia limpa
     * @throws AiException
     */
    public static function validate(array $data, array $lead): array
    {
        $text = static function (string $key, int $max) use ($data): string {
            $value = $data[$key] ?? null;
            if (!is_string($value) || trim($value) === '') {
                throw new AiException("A resposta veio sem o campo {$key}.", true);
            }
            $value = trim(str_replace("\r\n", "\n", $value));
            if (mb_strlen($value) > $max) {
                throw new AiException("O campo {$key} passou de {$max} caracteres.", true);
            }

            return $value;
        };
        $strings = static fn (mixed $value) => is_array($value)
            ? array_values(array_filter(array_map(static fn ($v) => is_string($v) ? trim($v) : '', $value)))
            : [];

        $whatsapp = $text('whatsapp', 600);
        $subject = $text('email_assunto', 60);
        $body = $text('email_corpo', 2000);

        if (!str_contains($body, PromptBuilder::OPT_OUT)) {
            $body .= "\n\n" . PromptBuilder::OPT_OUT;
        }
        $name = trim((string) ($lead['perfil']['nome'] ?? ''));
        if ($name !== '' && !str_contains(mb_strtolower($body), mb_strtolower($name))) {
            $signature = trim((string) ($lead['perfil']['assinatura'] ?? '')) ?: $name;
            $body = str_replace(PromptBuilder::OPT_OUT, "{$signature}\n\n" . PromptBuilder::OPT_OUT, $body);
        }
        // 120 palavras de texto; a assinatura e a linha de saída têm folga própria.
        if (self::words($body) > 170) {
            throw new AiException('O e-mail passou do limite de palavras.', true);
        }

        $available = array_map(self::fold(...), Facts::available($lead['empresa'], $lead['sinais']));
        $cited = $strings($data['fatos_citados'] ?? []);
        if (count($cited) > 2) {
            throw new AiException('A resposta citou mais de dois fatos.', true);
        }
        foreach ($cited as $fact) {
            if (!in_array(self::fold($fact), $available, true)) {
                throw new AiException('A resposta citou um fato que não está nas evidências.', true);
            }
        }

        $all = "{$whatsapp}\n{$subject}\n{$body}";
        if (preg_match('/R\$|US\$|\breais\b/iu', $all)) {
            throw new AiException('A resposta falou de preço.', true);
        }

        $followups = [];
        foreach (is_array($data['followups'] ?? null) ? $data['followups'] : [] as $f) {
            if (is_array($f) && in_array($f['dia'] ?? null, [3, 7], true) && is_string($f['texto'] ?? null)) {
                $followups[$f['dia']] = [
                    'dia' => $f['dia'],
                    'canal' => ($f['canal'] ?? '') === 'email' ? 'email' : 'whatsapp',
                    'texto' => mb_substr(trim($f['texto']), 0, 1500),
                ];
            }
        }
        ksort($followups);

        $confidence = is_numeric($data['confianca'] ?? null) ? max(0.0, min(1.0, (float) $data['confianca'])) : self::REVIEW;
        $suspicious = self::unknownNumbers($all, $lead) !== []
            || self::claimsWrongCity($all, $lead)
            // O "tudo bem?" do cumprimento não conta como pergunta.
            || substr_count((string) preg_replace('/tudo bem\?/iu', '', $whatsapp), '?') !== 1
            || preg_match('#https?://|www\.#i', $whatsapp);
        if ($suspicious) {
            $confidence = min($confidence, self::REVIEW);
        }

        return [
            'oferta_principal' => mb_substr($text('oferta_principal', 200), 0, 60),
            'resumo_para_voce' => $text('resumo_para_voce', 1000),
            'angulo' => $text('angulo', 500),
            'whatsapp' => $whatsapp,
            'email_assunto' => $subject,
            'email_corpo' => $body,
            'followups' => array_values($followups),
            'objecoes_provaveis' => array_slice($strings($data['objecoes_provaveis'] ?? []), 0, 5),
            'fatos_citados' => $cited,
            'confianca' => round($confidence, 2),
        ];
    }

    /**
     * Números na mensagem que não vêm dos dados: sinal de fato inventado.
     *
     * @param array<string,mixed> $lead
     * @return list<string>
     */
    private static function unknownNumbers(string $message, array $lead): array
    {
        $known = implode(' ', Facts::available($lead['empresa'], $lead['sinais']))
            . ' ' . $lead['empresa']['nome'] . ' ' . implode(' ', array_map('strval', $lead['perfil']));
        preg_match_all('/\d+(?:[.,]\d+)?/', $known, $k);
        preg_match_all('/\d+(?:[.,]\d+)?/', $message, $m);

        // "2 exemplos", "24 horas" e "3D" são conversa, não fato sobre a empresa.
        return array_values(array_diff($m[0], $k[0], ['1', '2', '3', '24']));
    }

    /**
     * "Aqui em X" / "sou de X" sobre quem escreve, sem que X seja a cidade informada no perfil e
     * a mesma do lead: afirmação que pode ser falsa.
     *
     * @param array<string,mixed> $lead
     */
    private static function claimsWrongCity(string $message, array $lead): bool
    {
        if (!preg_match_all('/\b(?:aqui (?:em|na|no)|sou (?:de|da|do)|moro (?:em|na|no)|trabalho (?:em|na|no))\s+(\p{Lu}[\p{L}]+(?:\s+(?:de |do |da )?\p{Lu}[\p{L}]+)*)/u', $message, $m)) {
            return false;
        }
        $fold = static fn (string $t) => (string) preg_replace('/[^a-z]/', '', strtr(mb_strtolower($t), [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
        ]));
        $mine = $fold((string) ($lead['perfil']['cidade'] ?? ''));
        $theirs = $fold((string) ($lead['empresa']['cidade'] ?? ''));
        foreach ($m[1] as $place) {
            if ($mine === '' || $fold($place) !== $mine || $mine !== $theirs) {
                return true;
            }
        }

        return false;
    }

    private static function words(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    private static function fold(string $text): string
    {
        return rtrim(mb_strtolower(trim($text)), ' .');
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Link;

/** Lead score = Necessidade (40) + Capacidade (25) + Encaixe (20) + Contato (15). */
final class Scoring
{
    /** @param array<string,mixed> $rules */
    public function __construct(private readonly array $rules)
    {
    }

    /**
     * @param array<string,mixed> $company
     * @param list<array{pontos:int}> $signals
     * @param array<string,mixed>|null $playbook
     * @param array<string, array<string,mixed>> $social
     * @return array{necessidade:int, capacidade:int, encaixe:int, contato:int, total:int, faixa:string}
     */
    public function score(array $company, array $signals, ?array $playbook, array $social): array
    {
        $limits = $this->rules['limiares'];
        $need = min((int) $limits['teto_necessidade'], array_sum(array_column($signals, 'pontos')));
        $capacity = $this->capacity($company, $social);
        $fit = max(0, min(20, (int) ($playbook['prioridade'] ?? $limits['encaixe_sem_playbook'])));
        $contact = $this->contact($company);
        $total = min(100, $need + $capacity + $fit + $contact);

        return [
            'necessidade' => $need,
            'capacidade' => $capacity,
            'encaixe' => $fit,
            'contato' => $contact,
            'total' => $total,
            'faixa' => $total >= $limits['faixa_a'] ? 'A' : ($total >= $limits['faixa_b'] ? 'B' : 'C'),
        ];
    }

    /**
     * Sinais de verba: volume de avaliações, seguidores, porte e anúncios ativos.
     *
     * @param array<string,mixed> $company
     * @param array<string, array<string,mixed>> $social
     */
    private function capacity(array $company, array $social): int
    {
        $tier = static function (int $value, array $table): int {
            foreach ($table as $minimum => $points) {
                if ($value >= $minimum) {
                    return $points;
                }
            }

            return 0;
        };

        $points = $tier((int) ($company['avaliacoes'] ?? 0), [200 => 12, 100 => 10, 50 => 7, 15 => 4, 1 => 2]);
        $followers = max(0, ...array_values(array_map(static fn (array $p) => (int) ($p['seguidores'] ?? 0), $social)) ?: [0]);
        // Um "seguidor" de anúncios não existe: a linha meta_ads não tem seguidores.
        $points += $tier($followers, [10000 => 8, 3000 => 6, 1000 => 4, 1 => 2]);
        $points += match (mb_strtoupper((string) ($company['porte'] ?? ''))) {
            'EPP', 'DEMAIS', 'MÉDIO', 'GRANDE' => 8,
            'ME' => 5,
            'MEI' => 2,
            default => 0,
        };
        // Quem anuncia na Meta tem verba (Biblioteca de Anúncios).
        if (isset($social['meta_ads'])) {
            $points += 8;
        }

        return min(25, $points);
    }

    /** @param array<string,mixed> $company celular +10, e-mail do domínio +5, só fixo +3 */
    private function contact(array $company): int
    {
        $points = 0;
        if (!empty($company['telefone_celular'])) {
            $points += 10;
        } elseif (!empty($company['telefone_normalizado'])) {
            $points += 3;
        }
        $email = (string) ($company['email'] ?? '');
        $domain = (string) ($company['dominio'] ?? '');
        if ($email !== '' && $domain !== '' && Link::host(substr((string) strrchr($email, '@'), 1)) === $domain
            && empty($company['email_provavel_contador'])) {
            $points += 5;
        }

        // Achado no Instagram sem outro contato: ainda dá para abordar pela DM.
        if ($points === 0 && ($company['fonte'] ?? '') === 'instagram' && !empty($company['instagram'])) {
            $points = 3;
        }

        return min(15, $points);
    }
}

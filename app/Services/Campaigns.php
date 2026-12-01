<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CampaignRepository;
use App\Repositories\PlaybookRepository;

/** Campanhas: o alvo da rotina diária. */
final class Campaigns
{
    private const STATES = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR',
        'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

    public function __construct(
        private readonly CampaignRepository $campaigns,
        private readonly AuditLogRepository $audit,
        private readonly PlaybookRepository $playbooks,
    ) {
    }

    public function count(): int
    {
        return $this->campaigns->count();
    }

    /**
     * Cria (sem id) ou edita. Uma campanha nova nasce pausada, a menos que venha "ativa".
     *
     * @param array<string,mixed> $input
     */
    public function save(array $input, ?int $id = null): int
    {
        $text = static fn (string $key) => trim(is_scalar($input[$key] ?? null) ? (string) $input[$key] : '');
        $list = static fn (string $key) => array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[,\n]/', mb_substr($text($key), 0, 3000)) ?: []),
            static fn (string $item) => $item !== '',
        )));
        $int = static fn (string $key, int $default, int $min, int $max) => filter_var(
            $input[$key] ?? $default,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => $min, 'max_range' => $max]],
        );

        $name = $text('nome');
        $terms = $list('termos');
        $city = $text('cidade');
        $uf = mb_strtoupper($text('uf'));
        $days = array_values(array_unique(array_filter(
            array_map('intval', (array) ($input['dias'] ?? [1, 2, 3, 4, 5])),
            static fn (int $d) => $d >= 1 && $d <= 5,
        )));
        sort($days);
        $minimum = $int('nota_minima', 50, 0, 100);
        $perDay = $int('leads_por_dia', 30, 1, 120);
        $minReviews = $int('min_avaliacoes', 0, 0, 100000);
        $playbook = (int) ($input['playbook_id'] ?? 0);
        $cnae = mb_substr(preg_replace('/[^\d\/.-]/', '', $text('cnae')), 0, 20);

        $errors = [];
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['nome'] = 'Informe um nome de até 120 caracteres.';
        }
        if ($terms === [] || count($terms) > 10) {
            $errors['termos'] = 'Informe ao menos um termo de busca (no máximo 10).';
        }
        if ($city === '' || mb_strlen($city) > 120) {
            $errors['cidade'] = 'Informe a cidade.';
        }
        if (!in_array($uf, self::STATES, true)) {
            $errors['uf'] = 'UF inválida.';
        }
        if ($days === []) {
            $errors['dias'] = 'Escolha ao menos um dia da semana.';
        }
        if ($minimum === false) {
            $errors['nota_minima'] = 'A nota mínima vai de 0 a 100.';
        }
        if ($perDay === false) {
            $errors['leads_por_dia'] = 'Use de 1 a 120 leads por dia.';
        }
        if ($minReviews === false) {
            $errors['min_avaliacoes'] = 'Informe um número.';
        }
        if ($playbook > 0 && !$this->playbooks->exists($playbook)) {
            $errors['playbook_id'] = 'Playbook não encontrado.';
        }
        $sources = null;
        if (array_key_exists('fontes', $input)) {
            $sources = array_values(array_intersect(CampaignRunner::SOURCES, (array) $input['fontes']));
            if (array_intersect(['maps', 'instagram_busca', 'tiktok', 'cnpj'], $sources) === []) {
                $errors['fontes'] = 'Ligue ao menos uma fonte que encontra leads (Maps, Instagram, TikTok ou CNPJ).';
            }
            if (in_array('cnpj', $sources, true) && $cnae === '') {
                $errors['cnae'] = 'Informe o CNAE (ou o começo dele, ex.: 8630) para o radar de CNPJ.';
            }
        }
        if ($id !== null && $this->campaigns->find($id) === null) {
            $errors['id'] = 'Campanha não encontrada.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $json = static fn (array $v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $data = [
            'nome' => $name,
            'termos_json' => $json($terms),
            'cidade' => $city,
            'uf' => $uf,
            'cnae' => $cnae !== '' ? $cnae : null,
            'bairros_json' => $json($list('bairros')),
            'playbook_id' => $playbook ?: null,
            'filtros_json' => $json([
                'sem_site' => filter_var($input['sem_site'] ?? false, FILTER_VALIDATE_BOOL),
                'so_celular' => filter_var($input['so_celular'] ?? false, FILTER_VALIDATE_BOOL),
                'min_avaliacoes' => $minReviews,
                'excluir' => $list('excluir'),
                'instagram_so_cidade' => filter_var($input['instagram_so_cidade'] ?? true, FILTER_VALIDATE_BOOL),
            ]),
            'nota_minima' => $minimum,
            'leads_por_dia' => $perDay,
            'dias_semana' => implode(',', $days),
            'status' => filter_var($input['ativa'] ?? false, FILTER_VALIDATE_BOOL) ? 'ativa' : 'pausada',
        ];

        // Quem não informa as fontes (atalhos e edições parciais) mantém o que já havia.
        if ($sources !== null) {
            $data['fontes_json'] = $json($sources);
        }

        if ($id === null) {
            $id = $this->campaigns->insert($data + ['bairros_varridos_json' => '[]']);
            $this->audit->add('painel', 'campanhas.criar', ['id' => $id], 'ok');
        } else {
            $this->campaigns->update($id, $data);
            $this->audit->add('painel', 'campanhas.editar', ['id' => $id], 'ok');
        }

        return $id;
    }

    /** @param array<string,mixed> $input */
    public function create(array $input): int
    {
        return $this->save($input);
    }

    public function setActive(int $id, bool $active): void
    {
        $this->require($id);
        $this->campaigns->update($id, ['status' => $active ? 'ativa' : 'pausada']);
        $this->audit->add('painel', $active ? 'campanhas.ativar' : 'campanhas.pausar', ['id' => $id], 'ok');
    }

    /** A cópia nasce pausada, sem bairros (são de outra cidade). */
    public function duplicate(int $id, string $city): int
    {
        $source = $this->require($id);
        $city = trim($city);
        if ($city === '' || mb_strlen($city) > 120) {
            throw new ValidationException(['cidade' => 'Informe a nova cidade.']);
        }
        $name = str_contains($source['nome'], $source['cidade'])
            ? str_replace($source['cidade'], $city, $source['nome'])
            : "{$source['nome']} · {$city}";

        $copy = array_intersect_key($source, array_flip(['termos_json', 'uf', 'cnae', 'playbook_id', 'filtros_json', 'fontes_json', 'nota_minima', 'leads_por_dia', 'dias_semana']));
        $newId = $this->campaigns->insert($copy + [
            'nome' => mb_substr($name, 0, 120), 'cidade' => $city, 'status' => 'pausada',
            'bairros_json' => '[]', 'bairros_varridos_json' => '[]',
        ]);
        $this->audit->add('painel', 'campanhas.duplicar', ['id' => $id, 'nova' => $newId], 'ok');

        return $newId;
    }

    /** Libera todos os bairros para serem buscados de novo. */
    public function resetSweep(int $id): void
    {
        $this->require($id);
        $this->campaigns->update($id, ['bairros_varridos_json' => '[]']);
        $this->audit->add('painel', 'campanhas.recomecar', ['id' => $id], 'ok');
    }

    /** @return array<string,mixed> */
    private function require(int $id): array
    {
        return $this->campaigns->find($id) ?? throw new ValidationException(['id' => 'Campanha não encontrada.']);
    }
}

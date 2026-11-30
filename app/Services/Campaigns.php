<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\CampaignRepository;

/** Por enquanto só a criação da primeira campanha; a tela completa vem no prompt 6. */
final class Campaigns
{
    public function __construct(
        private readonly CampaignRepository $campaigns,
        private readonly AuditLogRepository $audit,
    ) {
    }

    public function count(): int
    {
        return $this->campaigns->count();
    }

    /**
     * A campanha nasce pausada (padrão da tabela): nada é coletado sem você ativar.
     *
     * @param array<string,mixed> $input
     */
    public function create(array $input): int
    {
        $text = static fn (string $key) => trim(is_scalar($input[$key] ?? null) ? (string) $input[$key] : '');
        $list = static fn (string $key) => array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[,\n]/', mb_substr($text($key), 0, 3000)) ?: []),
            static fn (string $item) => $item !== '',
        )));

        $name = $text('nome');
        $terms = $list('termos');
        $city = $text('cidade');
        $uf = mb_strtoupper($text('uf'));

        $errors = [];
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['nome'] = 'Informe um nome de até 120 caracteres.';
        }
        if ($terms === []) {
            $errors['termos'] = 'Informe ao menos um termo de busca.';
        }
        if ($city === '' || mb_strlen($city) > 120) {
            $errors['cidade'] = 'Informe a cidade.';
        }
        $states = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR',
            'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];
        if (!in_array($uf, $states, true)) {
            $errors['uf'] = 'UF inválida.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $json = static fn (array $v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $id = $this->campaigns->insert([
            'nome' => $name,
            'termos_json' => $json($terms),
            'cidade' => $city,
            'uf' => $uf,
            'bairros_json' => $json($list('bairros')),
            'bairros_varridos_json' => $json([]),
        ]);
        $this->audit->add('painel', 'campanhas.criar', ['id' => $id], 'ok');

        return $id;
    }
}

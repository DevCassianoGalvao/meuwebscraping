<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use App\Repositories\PlaybookRepository;

/** Listas viram JSON no banco e texto na tela: vírgula para códigos, ponto e vírgula para frases. */
final class Playbooks
{
    private const LISTS = [
        'cnae_prefixos' => ',',
        'palavras_chave' => ',',
        'upsells_json' => ';',
        'dores_json' => ';',
        'objecoes_json' => ';',
    ];

    public function __construct(
        private readonly PlaybookRepository $playbooks,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return array_map(static function (array $row): array {
            foreach (self::LISTS as $column => $separator) {
                $items = json_decode((string) ($row[$column] ?? '[]'), true) ?: [];
                $row[$column] = implode($separator . ' ', $items);
            }

            return [
                'id' => (int) $row['id'],
                'prioridade' => (int) $row['prioridade'],
                'ativo' => (bool) $row['ativo'],
                'oferta_principal' => (string) $row['oferta_principal'],
                'tom' => (string) $row['tom'],
                'nome' => $row['nome'],
            ] + array_intersect_key($row, self::LISTS);
        }, $this->playbooks->all());
    }

    /** @param array<string,mixed> $input */
    public function save(array $input): int
    {
        $text = static fn (string $key) => trim(is_scalar($input[$key] ?? null) ? (string) $input[$key] : '');
        $errors = [];

        $name = $text('nome');
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['nome'] = 'Informe um nome de até 120 caracteres.';
        }
        $offer = $text('oferta_principal');
        if ($offer === '' || mb_strlen($offer) > 60) {
            $errors['oferta_principal'] = 'Informe a oferta principal em até 60 caracteres.';
        }
        $priority = filter_var($input['prioridade'] ?? 10, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 20]]);
        if ($priority === false) {
            $errors['prioridade'] = 'A prioridade vai de 0 a 20.';
        }
        $id = (int) ($input['id'] ?? 0);
        if ($id > 0 && !$this->playbooks->exists($id)) {
            $errors['id'] = 'Playbook não encontrado.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $data = [
            'nome' => $name,
            'prioridade' => $priority,
            'oferta_principal' => $offer,
            'tom' => mb_substr($text('tom'), 0, 5000),
            'ativo' => filter_var($input['ativo'] ?? true, FILTER_VALIDATE_BOOL) ? 1 : 0,
        ];
        foreach (self::LISTS as $column => $separator) {
            $items = array_values(array_filter(
                array_map('trim', preg_split('/' . $separator . '|\R/', mb_substr($text($column), 0, 5000)) ?: []),
                static fn (string $item) => $item !== '',
            ));
            $data[$column] = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        if ($id > 0) {
            $this->playbooks->update($id, $data);
        } else {
            $id = $this->playbooks->insert($this->uniqueSlug($name), $data);
        }
        $this->audit->add('painel', 'playbooks.salvar', ['id' => $id], 'ok');

        return $id;
    }

    public static function slug(string $name): string
    {
        $map = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c'];
        $ascii = strtr(mb_strtolower($name), $map);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');

        return substr($slug, 0, 50) ?: 'playbook';
    }

    private function uniqueSlug(string $name): string
    {
        $base = self::slug($name);
        $slug = $base;
        for ($n = 2; $this->playbooks->slugExists($slug); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}

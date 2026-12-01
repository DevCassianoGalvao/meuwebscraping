<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use PDO;

/** Pesos dos sinais e limiares do score, editáveis em Configurações. Salvar recalcula as notas. */
final class ScoreSettings
{
    /** Limiares que aparecem na tela, com o rótulo e a faixa aceita. */
    public const THRESHOLDS = [
        'faixa_a' => ['Score mínimo da faixa A', 1, 100],
        'faixa_b' => ['Score mínimo da faixa B', 1, 100],
        'instagram_parado_dias' => ['Instagram parado após (dias sem post)', 1, 365],
        'empresa_nova_dias' => ['Empresa nova até (dias de CNPJ)', 1, 365],
        'nota_minima' => ['Reputação baixa: nota do Google abaixo de', 1, 5],
        'avaliacoes_minimas' => ['Reputação baixa: menos avaliações que', 0, 1000],
        'alto_volume_avaliacoes' => ['Alto volume: mais avaliações que', 1, 10000],
        'pagespeed_mobile_minimo' => ['Site fraco: PageSpeed no celular abaixo de', 1, 100],
        'copyright_antigo_anos' => ['Site fraco: rodapé com ano de pelo menos (anos atrás)', 1, 20],
    ];

    /** @param array<string,mixed> $defaults config/diagnosis.php */
    public function __construct(
        private readonly Settings $settings,
        private readonly PDO $pdo,
        private readonly AuditLogRepository $audit,
        private readonly array $defaults,
    ) {
    }

    /** @return array{pesos:array<string,int>, limiares:array<string,float|int>, padrao:array<string,mixed>, rotulos:array<string,string>} */
    public function state(): array
    {
        $weights = array_replace($this->defaults['pesos'], (array) $this->settings->getJson('score.pesos', []));
        $limits = array_replace($this->defaults['limiares'], (array) $this->settings->getJson('score.limiares', []));

        return [
            'pesos' => array_map('intval', $weights),
            'limiares' => array_intersect_key($limits, self::THRESHOLDS),
            'padrao' => ['pesos' => $this->defaults['pesos'], 'limiares' => array_intersect_key($this->defaults['limiares'], self::THRESHOLDS)],
            'rotulos' => array_map(static fn (array $t) => $t[0], self::THRESHOLDS),
        ];
    }

    /**
     * @param array<string,mixed> $weights
     * @param array<string,mixed> $limits
     * @return int quantos leads vão ter a nota recalculada
     */
    public function save(array $weights, array $limits): int
    {
        $errors = [];
        $cleanWeights = [];
        foreach (array_keys($this->defaults['pesos']) as $code) {
            $value = filter_var($weights[$code] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 40]]);
            if ($value === false) {
                $errors["peso_{$code}"] = 'Use de 0 a 40.';
            }
            $cleanWeights[$code] = (int) $value;
        }
        $cleanLimits = [];
        foreach (self::THRESHOLDS as $key => [, $min, $max]) {
            $value = filter_var($limits[$key] ?? null, FILTER_VALIDATE_FLOAT);
            if ($value === false || $value < $min || $value > $max) {
                $errors["limiar_{$key}"] = "Use de {$min} a {$max}.";
            }
            $cleanLimits[$key] = $key === 'nota_minima' ? round((float) $value, 1) : (int) $value;
        }
        if (($cleanLimits['faixa_b'] ?? 0) >= ($cleanLimits['faixa_a'] ?? 0)) {
            $errors['limiar_faixa_b'] = 'A faixa B precisa começar abaixo da faixa A.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->settings->setJson('score.pesos', $cleanWeights);
        $this->settings->setJson('score.limiares', $cleanLimits);
        $this->audit->add('painel', 'score.salvar', [], 'ok');

        return $this->recalculate();
    }

    /** Reavalia todos os leads ativos, em segundo plano. */
    public function recalculate(): int
    {
        // Um job por empresa; o worker processa aos poucos.
        return (int) $this->pdo->exec(
            "INSERT INTO jobs (tipo, payload_json, prioridade, max_tentativas, executar_em)
             SELECT 'diagnose', JSON_OBJECT('company_id', c.id), 9, 2, NOW() FROM companies c
             WHERE c.anonimizado_em IS NULL
               AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.tipo = 'diagnose' AND j.status = 'pendente'
                               AND CAST(JSON_UNQUOTE(JSON_EXTRACT(j.payload_json, '$.company_id')) AS UNSIGNED) = c.id)"
        );
    }
}

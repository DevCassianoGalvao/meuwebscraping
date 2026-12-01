<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\AuditLogRepository;
use PDO;

/**
 * LGPD: guarda só o necessário, pelo tempo necessário (docs/LGPD.md).
 *  - dado bruto das fontes: apagado após 90 dias;
 *  - lead sem resposta há 12 meses: anonimizado (some nome, contatos, textos e perfis).
 * A lista de supressão nunca é apagada: é ela que garante o "não me contate".
 */
final class Retention
{
    public const RAW_DAYS = 90;
    public const ANONYMIZE_MONTHS = 12;
    private const KEY = 'lgpd.ultima_limpeza';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Settings $settings,
        private readonly AuditLogRepository $audit,
    ) {
    }

    /** Uma vez por dia. @return string|null resumo para o log do cron */
    public function daily(string $today): ?string
    {
        if ($this->settings->get(self::KEY) === $today) {
            return null;
        }
        $this->settings->set(self::KEY, $today);
        [$raw, $anonymized] = $this->run();
        if ($raw === 0 && $anonymized === 0) {
            return null;
        }
        $this->audit->add('cron', 'lgpd.limpeza', ['brutos' => $raw, 'anonimizados' => $anonymized], 'ok');

        return "LGPD: {$raw} dado(s) bruto(s) apagado(s), {$anonymized} lead(s) anonimizado(s)";
    }

    /** @return array{0:int, 1:int} dados brutos apagados e leads anonimizados */
    public function run(): array
    {
        $raw = (int) $this->pdo->exec('DELETE FROM raw_payloads WHERE created_at < NOW() - INTERVAL ' . self::RAW_DAYS . ' DAY');

        $ids = $this->pdo->query(
            "SELECT c.id FROM companies c LEFT JOIN pipeline p ON p.company_id = c.id
             WHERE c.anonimizado_em IS NULL AND c.created_at < NOW() - INTERVAL " . self::ANONYMIZE_MONTHS . " MONTH
               AND COALESCE(p.etapa, 'novo') IN ('novo', 'abordado', 'perdido')
               AND NOT EXISTS (SELECT 1 FROM lead_events e WHERE e.company_id = c.id AND e.tipo = 'respondeu')
               AND NOT EXISTS (SELECT 1 FROM outreach o WHERE o.company_id = c.id AND o.enviado_em >= NOW() - INTERVAL " . self::ANONYMIZE_MONTHS . " MONTH)
             LIMIT 500"
        )->fetchAll(PDO::FETCH_COLUMN);

        foreach (array_map('intval', $ids) as $id) {
            $this->pdo->beginTransaction();
            try {
                $this->pdo->prepare(
                    "UPDATE companies SET nome = 'Lead anonimizado', nome_fantasia = NULL, cnpj = NULL, endereco = NULL, telefone = NULL,
                        telefone_normalizado = NULL, telefone_celular = NULL, email = NULL, website = NULL, dominio = NULL, instagram = NULL,
                        tiktok = NULL, maps_url = NULL, place_id = NULL, anonimizado_em = NOW() WHERE id = ?"
                )->execute([$id]);
                foreach (['social_profiles', 'raw_payloads', 'strategies', 'daily_queue'] as $table) {
                    $this->pdo->prepare("DELETE FROM {$table} WHERE company_id = ?")->execute([$id]);
                }
                $this->pdo->prepare("UPDATE outreach SET destino = NULL, assunto = NULL, corpo = NULL WHERE company_id = ?")->execute([$id]);
                $this->pdo->prepare("UPDATE pipeline SET notas = NULL WHERE company_id = ?")->execute([$id]);
                $this->pdo->prepare("DELETE FROM lead_events WHERE company_id = ? AND tipo = 'nota'")->execute([$id]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }

        return [$raw, count($ids)];
    }
}

<?php

declare(strict_types=1);

// Roda uma busca real no Google Maps de ponta a ponta e salva o resultado como fixture.
// Gasta crédito da Apify (a estimativa aparece antes de confirmar).
//
//   php bin/coleta-teste.php                      dentista, Nova Friburgo, 20 lugares
//   php bin/coleta-teste.php "advogado" "Petrópolis" RJ 10
//   Opções: --sim (não pergunta), --sem-anonimizar (grava os dados reais; não envie ao Git)
use App\Core\Lock;
use App\Repositories\CollectionRepository;
use App\Services\Jobs\Worker;
use App\Services\Searches;
use App\Services\ValidationException;
use App\Sources\FixtureSanitizer;
use App\Sources\GoogleMapsSearch;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

/** @var App\Core\Container $container */
$container = require dirname(__DIR__) . '/app/bootstrap.php';

$args = array_values(array_filter(array_slice($argv, 1), static fn (string $a) => !str_starts_with($a, '--')));
$term = $args[0] ?? 'dentista';
$city = $args[1] ?? 'Nova Friburgo';
$uf = $args[2] ?? 'RJ';
$limit = (int) ($args[3] ?? 20);
$raw = in_array('--sem-anonimizar', $argv, true);

$estimate = $container->get(GoogleMapsSearch::class)->estimateUsd($limit);
echo "Busca: {$term} em {$city}/{$uf}, até {$limit} lugares. Custo estimado: US$ " . number_format($estimate, 2) . ".\n";
if (!in_array('--sim', $argv, true)) {
    echo 'Continuar? [s/N] ';
    if (mb_strtolower(trim((string) fgets(STDIN))) !== 's') {
        exit("Cancelado.\n");
    }
}

try {
    $id = $container->get(Searches::class)->createMaps($term, $city, $uf, $limit);
} catch (ValidationException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$collection = $container->get(CollectionRepository::class);
$worker = $container->get(Worker::class);
$last = '';
for ($deadline = time() + 900; time() < $deadline; sleep(5)) {
    $lock = Lock::acquire(BASE_PATH . '/storage/locks', 'worker');
    if ($lock !== null) {
        $worker->run($container->get('config')['worker_limite_segundos']);
        $lock->release();
    }
    $search = $collection->search($id);
    if ($search['status'] !== $last) {
        $last = $search['status'];
        echo date('H:i:s') . "  {$last}\n";
    }
    if (in_array($last, ['pronto', 'falhou', 'bloqueada'], true)) {
        break;
    }
    // Se o job de início ainda está em espera por erro, mostra o motivo.
    if ($last === 'pendente') {
        $stmt = $container->get(PDO::class)->prepare(
            "SELECT ultimo_erro FROM jobs WHERE tipo = 'apify.start'
             AND CAST(JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.search_id')) AS UNSIGNED) = :id"
        );
        $stmt->bindValue('id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $error = $stmt->fetchColumn();
        if ($error) {
            fwrite(STDERR, "Erro: {$error}\n");
            exit(1);
        }
    }
}

$search = $collection->search($id);
$items = $collection->rawPayloadsOfSearch($id);
echo count($items) . ' itens. Custo real registrado: US$ ' . number_format((float) $search['custo_usd'], 4) . ".\n";

if ($search['status'] !== 'pronto' || $items === []) {
    $error = $container->get(PDO::class)->query(
        'SELECT ultimo_erro FROM jobs WHERE ultimo_erro IS NOT NULL ORDER BY updated_at DESC, id DESC LIMIT 1'
    )->fetchColumn();
    fwrite(STDERR, "A busca terminou como '{$search['status']}'. " . ($error ?: '') . "\n");
    exit(1);
}

// Contatos do site e diagnóstico: processa o que a importação enfileirou.
echo "Visitando sites e diagnosticando...
";
$pdo = $container->get(PDO::class);
for ($deadline = time() + 600; time() < $deadline; sleep(1)) {
    $pending = (int) $pdo->query(
        "SELECT COUNT(*) FROM jobs WHERE tipo IN ('enrich.contacts', 'diagnose') AND status = 'pendente' AND executar_em <= NOW()"
    )->fetchColumn();
    if ($pending === 0) {
        break;
    }
    $lock = Lock::acquire(BASE_PATH . '/storage/locks', 'worker');
    if ($lock !== null) {
        $worker->run($container->get('config')['worker_limite_segundos']);
        $lock->release();
    }
}

$stmt = $pdo->prepare(
    'SELECT c.nome, s.faixa, s.total, GROUP_CONCAT(DISTINCT g.codigo ORDER BY g.pontos DESC SEPARATOR ", ") AS sinais
     FROM raw_payloads p
     JOIN apify_runs r ON r.id = p.apify_run_id
     JOIN companies c ON c.id = p.company_id
     JOIN scores s ON s.company_id = c.id
     LEFT JOIN signals g ON g.company_id = c.id
     WHERE r.search_id = :id GROUP BY c.id, c.nome, s.faixa, s.total ORDER BY s.total DESC'
);
$stmt->execute(['id' => $id]);
echo "
Faixa Pontos Empresa / sinais
";
foreach ($stmt->fetchAll() as $row) {
    printf("  %s    %3d   %s
             %s
", $row['faixa'], $row['total'], $row['nome'], $row['sinais'] ?: '-');
}
echo "
";

$file = BASE_PATH . '/tests/fixtures/google-maps-' . ($raw ? 'bruto.local' : 'real') . '.json';
file_put_contents($file, json_encode(
    $raw ? $items : FixtureSanitizer::sanitize($items),
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
) . "\n");
echo 'Fixture salva em tests/fixtures/' . basename($file) . ($raw ? " (dados reais, ignorada pelo Git).\n" : " (anonimizada).\n");

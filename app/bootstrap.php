<?php

declare(strict_types=1);

use App\Ai\AnthropicConnectionTest;
use App\Ai\ClaudeApiProvider;
use App\Ai\ClaudeClient;
use App\Ai\TemplateProvider;
use App\Ai\UsageLedger;
use App\Core\Auth;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\Lock;
use App\Mcp\LeadView;
use App\Mcp\McpEndpoint;
use App\Mcp\McpRepository;
use App\Mcp\OAuth;
use App\Repositories\AuditLogRepository;
use App\Repositories\CampaignRepository;
use App\Repositories\CollectionRepository;
use App\Repositories\CompanyRepository;
use App\Repositories\DailyRepository;
use App\Repositories\EmailRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\McpTokenRepository;
use App\Repositories\PdoAuditLogRepository;
use App\Repositories\PdoMcpTokenRepository;
use App\Repositories\PdoSettingsRepository;
use App\Repositories\PdoSuppressionRepository;
use App\Repositories\PdoUsageLedger;
use App\Repositories\PlaybookRepository;
use App\Repositories\ReportRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SuppressionRepository;
use App\Repositories\UserRepository;
use App\Services\Apify\ApifyApi;
use App\Services\Apify\ApifyBudget;
use App\Services\Apify\ApifyClient;
use App\Services\Apify\SpendLedger;
use App\Services\ApifyWebhook;
use App\Services\CampaignRunner;
use App\Services\Campaigns;
use App\Services\Connection\McpStatusTest;
use App\Services\Connection\ProfilePreviewTest;
use App\Services\Connection\SmtpConnectionTest;
use App\Services\Crypto;
use App\Services\DailyRoutine;
use App\Services\Diagnosis;
use App\Services\EmailDispatcher;
use App\Services\EmailQueue;
use App\Services\FollowUps;
use App\Services\ForcedRun;
use App\Services\Jobs\ApifyImportJob;
use App\Services\Jobs\ApifyPollJob;
use App\Services\Jobs\ApifyStartJob;
use App\Services\Jobs\DiagnoseJob;
use App\Services\Jobs\EnrichCnpjJob;
use App\Services\Jobs\EnrichContactsJob;
use App\Services\Jobs\EnrichInstagramJob;
use App\Services\Jobs\InstagramBatch;
use App\Services\Jobs\PageSpeedJob;
use App\Services\Jobs\JobQueue;
use App\Services\Jobs\PdoJobQueue;
use App\Services\Jobs\StrategyJob;
use App\Services\Jobs\Worker;
use App\Services\InstagramProfiles;
use App\Services\LeadActions;
use App\Services\LeadImporter;
use App\Services\LoginThrottle;
use App\Services\Mail\MailTransport;
use App\Services\Mail\PhpMailerTransport;
use App\Services\McpTokens;
use App\Services\Playbooks;
use App\Services\QueueBuilder;
use App\Services\Retention;
use App\Services\ScoreSettings;
use App\Services\Scoring;
use App\Services\Searches;
use App\Services\Settings;
use App\Services\SettingsCards;
use App\Services\StrategyWriter;
use App\Services\Suppression;
use App\Sources\ApifyConnectionTest;
use App\Sources\BrasilApi;
use App\Sources\CnpjKind;
use App\Sources\MetaAdsKind;
use App\Sources\OptionalApify;
use App\Sources\TikTokKind;
use App\Sources\ContactSource;
use App\Sources\GoogleMapsSearch;
use App\Sources\GoogleMapsSource;
use App\Sources\InstagramApify;
use App\Sources\InstagramProfileKind;
use App\Sources\InstagramSearchKind;
use App\Sources\MapsKind;
use App\Sources\MetaConnectionTest;
use App\Sources\MetaInstagram;
use App\Sources\PageSpeed;
use App\Sources\Web\PageFetcher;
use App\Sources\Web\SafePageFetcher;
use App\Sources\WebsiteContacts;
use App\Support\Link;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

Env::load(BASE_PATH);

$config = require BASE_PATH . '/config/app.php';
$debug = Env::get('APP_ENV') === 'local';

date_default_timezone_set($config['timezone']);
error_reporting(E_ALL);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');

$c = new Container();

$c->set('config', static fn () => $config);
$c->set('debug', static fn () => $debug);
$c->set(PDO::class, static fn () => Database::connect());
$c->set(Crypto::class, static fn () => Crypto::fromAppKey(Env::required('APP_KEY')));

$c->set(SettingsRepository::class, static fn (Container $c) => new PdoSettingsRepository($c->get(PDO::class)));
$c->set(Settings::class, static fn (Container $c) => new Settings($c->get(SettingsRepository::class), $c->get(Crypto::class)));

$c->set(UserRepository::class, static fn (Container $c) => new UserRepository($c->get(PDO::class)));
$c->set(Auth::class, static fn (Container $c) => new Auth($c->get(UserRepository::class)));
$c->set(LoginThrottle::class, static fn (Container $c) => new LoginThrottle(
    new LoginAttemptRepository($c->get(PDO::class)),
    $config['login_max_falhas'],
    $config['login_janela_minutos'],
));

$c->set(AuditLogRepository::class, static fn (Container $c) => new PdoAuditLogRepository($c->get(PDO::class)));
$c->set(McpTokenRepository::class, static fn (Container $c) => new PdoMcpTokenRepository($c->get(PDO::class)));
$c->set(SuppressionRepository::class, static fn (Container $c) => new PdoSuppressionRepository($c->get(PDO::class)));

$c->set(McpTokens::class, static fn (Container $c) => new McpTokens($c->get(McpTokenRepository::class), $c->get(AuditLogRepository::class)));
$c->set(Suppression::class, static fn (Container $c) => new Suppression($c->get(SuppressionRepository::class), $c->get(AuditLogRepository::class)));
$c->set(Playbooks::class, static fn (Container $c) => new Playbooks(new PlaybookRepository($c->get(PDO::class)), $c->get(AuditLogRepository::class)));
$c->set(CampaignRepository::class, static fn (Container $c) => new CampaignRepository($c->get(PDO::class)));
$c->set(PlaybookRepository::class, static fn (Container $c) => new PlaybookRepository($c->get(PDO::class)));
$c->set(Campaigns::class, static fn (Container $c) => new Campaigns(
    $c->get(CampaignRepository::class), $c->get(AuditLogRepository::class), $c->get(PlaybookRepository::class),
));
$c->set(SettingsCards::class, static fn (Container $c) => new SettingsCards(
    $c->get(Settings::class),
    $c->get(AuditLogRepository::class),
    $c->get(McpTokens::class),
    require BASE_PATH . '/config/settings.php',
));

// Chamadas feitas por uma tela têm tempo curto; erros HTTP são tratados por quem chama.
$c->set(ClientInterface::class, static fn () => new Client(['timeout' => 25, 'connect_timeout' => 8, 'http_errors' => false]));

// Um teste de conexão por cartão de Configurações.
$c->set('teste.ia', static fn (Container $c) => new AnthropicConnectionTest($c->get(ClientInterface::class), $c->get(SettingsCards::class)));
$c->set('teste.coleta', static fn (Container $c) => new ApifyConnectionTest($c->get(ClientInterface::class), $c->get(SettingsCards::class)));
$c->set('teste.instagram', static fn (Container $c) => new MetaConnectionTest($c->get(ClientInterface::class), $c->get(SettingsCards::class)));
$c->set('teste.email', static fn (Container $c) => new SmtpConnectionTest(new PhpMailerTransport(), $c->get(SettingsCards::class)));
$c->set('teste.perfil', static fn (Container $c) => new ProfilePreviewTest($c->get(SettingsCards::class)));
$c->set('teste.mcp', static fn (Container $c) => new McpStatusTest($c->get(McpTokens::class), $c->get(AuditLogRepository::class)));

// Coleta: Apify, buscas e fila.
$c->set('apify.config', static fn () => require BASE_PATH . '/config/apify.php');
$c->set(CollectionRepository::class, static fn (Container $c) => new CollectionRepository($c->get(PDO::class)));
$c->set(JobQueue::class, static fn (Container $c) => new PdoJobQueue($c->get(PDO::class)));
$c->set(ApifyApi::class, static fn (Container $c) => new ApifyClient(
    // Mais curto que o das telas: cada job precisa caber na fatia do worker.
    new Client(['timeout' => 20, 'connect_timeout' => 8]),
    $c->get(Settings::class),
));
$c->set(ApifyBudget::class, static fn (Container $c) => new ApifyBudget(
    $c->get(ApifyApi::class), $c->get(CollectionRepository::class), $c->get(SettingsCards::class),
));
$c->set(GoogleMapsSearch::class, static fn (Container $c) => new GoogleMapsSearch($c->get('apify.config')['google_maps']));
$c->set(InstagramApify::class, static fn (Container $c) => new InstagramApify($c->get('apify.config')['instagram']));
$c->set(Searches::class, static fn (Container $c) => new Searches(
    $c->get(CollectionRepository::class), $c->get(JobQueue::class), $c->get(GoogleMapsSearch::class), $c->get(InstagramApify::class),
));
// Instagram: perfis pela Meta, com a Apify de reserva.
$c->set(MetaInstagram::class, static fn (Container $c) => new MetaInstagram($c->get(ClientInterface::class), $c->get(SettingsCards::class)));
$c->set(InstagramProfiles::class, static fn (Container $c) => new InstagramProfiles(
    $c->get(CompanyRepository::class), $c->get(JobQueue::class), $c->get(Link::class),
));
$c->set(InstagramBatch::class, static fn (Container $c) => new InstagramBatch(
    $c->get(CampaignRepository::class), $c->get(CompanyRepository::class), $c->get(Searches::class),
    $c->get(MetaInstagram::class), $c->get(SettingsCards::class), $c->get(JobQueue::class),
));
$c->set(BrasilApi::class, static fn () => new BrasilApi(new Client(['http_errors' => false])));
$c->set(OptionalApify::class, static fn (Container $c) => new OptionalApify($c->get('apify.config')['opcionais']));
// Um por searches.tipo.
$c->set('apify.kinds', static fn (Container $c) => [
    'maps' => new MapsKind(
        $c->get(GoogleMapsSearch::class), new GoogleMapsSource($c->get(Link::class)), $c->get(LeadImporter::class), $c->get(InstagramBatch::class),
    ),
    'instagram' => new InstagramSearchKind(
        $c->get(InstagramApify::class), $c->get(LeadImporter::class), $c->get(CompanyRepository::class), $c->get(Link::class),
    ),
    'instagram_perfil' => new InstagramProfileKind(
        $c->get(InstagramApify::class), $c->get(InstagramProfiles::class), $c->get(CompanyRepository::class),
    ),
    'tiktok' => new TikTokKind($c->get(OptionalApify::class), $c->get(LeadImporter::class), $c->get(CompanyRepository::class), $c->get(Link::class)),
    'anuncios' => new MetaAdsKind($c->get(OptionalApify::class), $c->get(CompanyRepository::class), $c->get(JobQueue::class)),
    'cnpj' => new CnpjKind($c->get(OptionalApify::class), $c->get(LeadImporter::class), $c->get(JobQueue::class)),
]);
$c->set(ApifyWebhook::class, static fn (Container $c) => new ApifyWebhook(
    $c->get(SettingsCards::class), $c->get(Settings::class), $c->get(CollectionRepository::class), $c->get(JobQueue::class),
));
// Leads: importação, contatos do site, diagnóstico e score.
$c->set('diagnosis.rules', static function (Container $c): array {
    $rules = require BASE_PATH . '/config/diagnosis.php';
    foreach (['pesos', 'limiares'] as $group) {
        $rules[$group] = array_replace($rules[$group], (array) $c->get(Settings::class)->getJson("score.{$group}", []));
    }

    return $rules;
});
$c->set(Link::class, static function (): Link {
    $rules = require BASE_PATH . '/config/diagnosis.php';

    return new Link($rules['dominios_sociais'], $rules['dominios_compartilhados']);
});
$c->set(CompanyRepository::class, static fn (Container $c) => new CompanyRepository($c->get(PDO::class)));
$c->set(LeadImporter::class, static fn (Container $c) => new LeadImporter($c->get(CompanyRepository::class), $c->get(JobQueue::class)));
$c->set(PageFetcher::class, static fn () => new SafePageFetcher(new Client()));
$c->set(ContactSource::class, static fn (Container $c) => new WebsiteContacts($c->get(PageFetcher::class), $c->get(Link::class)));

$c->set(Worker::class, static fn (Container $c) => new Worker($c->get(JobQueue::class), [
    'apify.start' => static fn () => new ApifyStartJob(
        $c->get(CollectionRepository::class), $c->get(ApifyApi::class), $c->get(ApifyBudget::class),
        $c->get('apify.kinds'), $c->get(ApifyWebhook::class), $c->get(JobQueue::class),
        $c->get(Settings::class), $c->get('apify.config'),
    ),
    'apify.poll' => static fn () => new ApifyPollJob(
        $c->get(CollectionRepository::class), $c->get(ApifyApi::class), $c->get(JobQueue::class), $c->get('apify.config'),
    ),
    'apify.import' => static fn () => new ApifyImportJob(
        $c->get(CollectionRepository::class), $c->get(ApifyApi::class), $c->get(JobQueue::class), $c->get('apify.config'),
        $c->get('apify.kinds'),
    ),
    'instagram.batch' => static fn () => $c->get(InstagramBatch::class),
    'enrich.cnpj' => static fn () => new EnrichCnpjJob(
        $c->get(CompanyRepository::class), $c->get(BrasilApi::class), $c->get(JobQueue::class),
    ),
    'enrich.pagespeed' => static fn () => new PageSpeedJob(
        $c->get(CompanyRepository::class), $c->get(PageSpeed::class), $c->get(JobQueue::class),
    ),
    'enrich.instagram' => static fn () => new EnrichInstagramJob(
        $c->get(CompanyRepository::class), $c->get(MetaInstagram::class), $c->get(InstagramProfiles::class),
    ),
    'ai.strategy' => static fn () => new StrategyJob($c->get(StrategyWriter::class)),
    'enrich.contacts' => static fn () => new EnrichContactsJob(
        $c->get(CompanyRepository::class), $c->get(ContactSource::class), $c->get(JobQueue::class),
    ),
    'diagnose' => static fn () => new DiagnoseJob(
        $c->get(CompanyRepository::class),
        new Diagnosis($c->get('diagnosis.rules'), $c->get(Link::class)),
        new Scoring($c->get('diagnosis.rules')),
    ),
]));

// Fila do dia, campanhas e rotina.
$c->set(SpendLedger::class, static fn (Container $c) => $c->get(CollectionRepository::class));
$c->set(MailTransport::class, static fn () => new PhpMailerTransport());
$c->set(DailyRepository::class, static fn (Container $c) => new DailyRepository($c->get(PDO::class)));
// Mensagens: API da Anthropic, com o modelo do playbook de reserva.
$c->set(UsageLedger::class, static fn (Container $c) => new PdoUsageLedger($c->get(PDO::class)));
$c->set(ClaudeClient::class, static fn (Container $c) => new ClaudeClient(
    new Client(), $c->get(SettingsCards::class), $c->get(UsageLedger::class), require BASE_PATH . '/config/models.php',
));
$c->set(ClaudeApiProvider::class, static fn (Container $c) => new ClaudeApiProvider($c->get(ClaudeClient::class)));
$c->set(TemplateProvider::class, static fn () => new TemplateProvider(require BASE_PATH . '/config/templates.php'));
$c->set(StrategyWriter::class, static fn (Container $c) => new StrategyWriter(
    $c->get(DailyRepository::class), $c->get(CompanyRepository::class), $c->get(SettingsCards::class),
    $c->get(ClaudeClient::class), $c->get(ClaudeApiProvider::class), $c->get(TemplateProvider::class),
));
$c->set(QueueBuilder::class, static fn (Container $c) => new QueueBuilder(
    $c->get(DailyRepository::class), $c->get(StrategyWriter::class), $c->get(JobQueue::class), $c->get(SettingsCards::class),
));
$c->set(LeadActions::class, static fn (Container $c) => new LeadActions(
    $c->get(DailyRepository::class), $c->get(CompanyRepository::class), $c->get(Suppression::class), $c->get(AuditLogRepository::class),
));
$c->set(CampaignRunner::class, static fn (Container $c) => new CampaignRunner(
    $c->get(CampaignRepository::class), $c->get(Searches::class), $c->get(GoogleMapsSearch::class),
    $c->get(SpendLedger::class), $c->get(SettingsCards::class), $c->get(AuditLogRepository::class), $c->get(InstagramApify::class),
    $c->get(OptionalApify::class),
));
$c->set(DailyRoutine::class, static fn (Container $c) => new DailyRoutine(
    $c->get(CampaignRepository::class), $c->get(CampaignRunner::class), $c->get(QueueBuilder::class),
    $c->get(DailyRepository::class), $c->get(Settings::class), $c->get(SettingsCards::class),
    $c->get(MailTransport::class), $c->get(AuditLogRepository::class), $c->get(StrategyWriter::class), $c->get(JobQueue::class),
));

// Rodada forçada pela tela: usa a mesma trava do cron para não processar em dobro.
$c->set(ForcedRun::class, static fn (Container $c) => new ForcedRun(
    $c->get(CampaignRepository::class), $c->get(CampaignRunner::class), $c->get(QueueBuilder::class),
    $c->get(DailyRepository::class), $c->get(Settings::class), $c->get(StrategyWriter::class),
    $c->get(JobQueue::class), $c->get(AuditLogRepository::class),
    static function () use ($c): bool {
        $lock = Lock::acquire(BASE_PATH . '/storage/locks', 'worker');
        if ($lock === null) {
            return false;
        }
        try {
            $c->get(Worker::class)->run($c->get('config')['rodada_forcada_segundos'], 'tela');
        } finally {
            $lock->release();
        }

        return true;
    },
));

$c->set(PageSpeed::class, static fn (Container $c) => new PageSpeed(new Client(['http_errors' => false]), $c->get(SettingsCards::class)));

// Score editável e LGPD.
$c->set(ScoreSettings::class, static fn (Container $c) => new ScoreSettings(
    $c->get(Settings::class), $c->get(PDO::class), $c->get(AuditLogRepository::class), require BASE_PATH . '/config/diagnosis.php',
));
$c->set(Retention::class, static fn (Container $c) => new Retention($c->get(PDO::class), $c->get(Settings::class), $c->get(AuditLogRepository::class)));

// E-mail, relatórios e conector MCP.
$c->set(EmailRepository::class, static fn (Container $c) => new EmailRepository($c->get(PDO::class)));
$c->set(ReportRepository::class, static fn (Container $c) => new ReportRepository($c->get(PDO::class)));
$c->set(EmailQueue::class, static fn (Container $c) => new EmailQueue(
    $c->get(EmailRepository::class), $c->get(DailyRepository::class), $c->get(CompanyRepository::class), $c->get(AuditLogRepository::class),
    $c->get(SettingsCards::class), $c->get(LeadActions::class),
));
$c->set(EmailDispatcher::class, static fn (Container $c) => new EmailDispatcher(
    $c->get(EmailRepository::class), $c->get(DailyRepository::class), $c->get(SettingsCards::class), $c->get(Settings::class),
    $c->get(MailTransport::class), $c->get(LeadActions::class), $c->get(Suppression::class), $c->get(AuditLogRepository::class),
));
$c->set(FollowUps::class, static fn (Container $c) => new FollowUps(
    $c->get(ReportRepository::class), $c->get(DailyRepository::class), $c->get(CompanyRepository::class),
    $c->get(LeadActions::class), $c->get(EmailQueue::class),
));
$c->set(McpRepository::class, static fn (Container $c) => new McpRepository($c->get(PDO::class)));
$c->set(OAuth::class, static fn (Container $c) => new OAuth($c->get(McpRepository::class), $c->get(AuditLogRepository::class)));
$c->set(LeadView::class, static fn (Container $c) => new LeadView(
    $c->get(DailyRepository::class), $c->get(CompanyRepository::class), $c->get(CampaignRepository::class),
    $c->get(CampaignRunner::class), $c->get(ReportRepository::class), $c->get(SettingsCards::class),
));
$c->set(McpEndpoint::class, static fn (Container $c) => new McpEndpoint($c, require BASE_PATH . '/config/mcp_tools.php'));

return $c;
